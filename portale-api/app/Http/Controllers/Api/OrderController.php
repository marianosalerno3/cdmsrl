<?php

namespace App\Http\Controllers\Api;

use App\Enums\Impegno;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Models\AppConfig;
use App\Models\Carrello;
use App\Models\Cliente;
use App\Models\OrdineB2B;
use App\Models\VarianteProdotto;
use App\Services\ConfermaOrdineCliente;
use App\Services\PriceService;
use App\Services\StripeService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        private readonly PriceService $prices,
        private readonly StripeService $stripe,
    ) {}

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $utente = $request->user();
        $daCliente = $utente instanceof Cliente;

        $clienteId = $daCliente ? $utente->id : $request->validated('cliente_id');

        $ordini = DB::transaction(function () use ($request, $utente, $clienteId, $daCliente) {
            // Serializza gli invii e i salvataggi tardivi dello stesso cliente.
            $cliente = Cliente::lockForUpdate()->findOrFail($clienteId);
            $agente = $daCliente ? $cliente->agente : $utente;
            abort_unless($daCliente || $cliente->agente_id === $agente->id, 403, __('Cliente non nel portafoglio agente.'));
            $estero = $cliente->isEstero();
            $listino = $cliente->listinoEffettivo();
            $metodoScelto = PaymentMethod::from($request->validated('metodo_pagamento'));
            if ($estero && $metodoScelto !== PaymentMethod::Stripe) {
                throw ValidationException::withMessages(['metodo_pagamento' => __('Per i clienti esteri è consentito solo il pagamento con carta.')]);
            }
            if (! $estero && ! in_array($metodoScelto->value, AppConfig::payload()['metodi_pagamento'], true)) {
                throw ValidationException::withMessages(['metodo_pagamento' => __('Metodo di pagamento non disponibile.')]);
            }
            abort_if($daCliente && $metodoScelto === PaymentMethod::Contrassegno && ! $cliente->contrassegno_abilitato,
                422, __('Il pagamento in contrassegno non è abilitato per il tuo account.'));
            $righeInput = collect($request->validated('righe'))->groupBy('variante_id');
            $invio = $request->validated('invio_id');
            $hash = hash('sha256', json_encode([
                $daCliente, $agente?->id, $request->validated('metodo_pagamento'),
                $request->validated('note_agente'), $request->validated('indirizzo_spedizione'),
                $righeInput->map->sum('quantita')->sortKeys(),
            ], JSON_THROW_ON_ERROR));
            $precedenti = OrdineB2B::withTrashed()->where('cliente_id', $cliente->id);
            if (! $invio) {
                // Compatibilità con i carrelli già aperti prima dell'aggiornamento.
                $invio = (clone $precedenti)->where('invio_hash', $hash)->whereNull('deleted_at')
                    ->where(fn ($q) => $q->where('created_at', '>=', now()->subSeconds(30))
                        ->orWhere(fn ($q) => $q->whereNotNull('pagamento_scade_at')
                            ->whereNull('pagato_at')->where('stato', OrderStatus::Ricevuto)))
                    ->latest()->value('invio_id') ?? (string) Str::uuid();
            }
            $esistenti = $precedenti->where('invio_id', $invio)->orderBy('programmato')->get();
            if ($esistenti->isNotEmpty()) {
                abort_if($esistenti->contains(fn ($o) => $o->invio_hash !== $hash || $o->trashed()
                    || $o->stato === OrderStatus::Annullato), 409, __('Carrello già inviato. Controlla gli ordini in dashboard.'));

                return $esistenti;
            }

            $varianti = VarianteProdotto::with(['prodotto', 'taglia', 'colore'])
                ->whereIn('id', $righeInput->keys())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $gruppi = ['pronto' => [], 'programmato' => []];
            $errori = [];
            foreach ($righeInput as $id => $righeVariante) {
                /** @var VarianteProdotto $v */
                $v = $varianti->get($id);
                if (! $v?->prodotto) {
                    $errori["disponibilita.$id"] = __('Variante non più disponibile. Rimuovila dal carrello.');
                    continue;
                }

                $quantita = $righeVariante->sum('quantita');
                $programmato = $v->prodotto->isProgrammato();
                if (! $programmato && $quantita > $v->quantita) {
                    $errori["disponibilita.$id"] = __(':articolo — pezzi richiesti: :richiesti, disponibili: :disponibili.', [
                        'articolo' => implode(' / ', array_filter([$v->prodotto->codice, $v->taglia?->nome, $v->colore?->nome, $v->sku])),
                        'richiesti' => $quantita,
                        'disponibili' => max(0, $v->quantita),
                    ]);
                    continue;
                }

                $prezzo = $this->prices->forVariant($v, $listino);
                $gruppi[$programmato ? 'programmato' : 'pronto'][] = [
                    'variante_prodotto_id' => $v->id,
                    'impegno' => $programmato ? null : Impegno::Locale,
                    'prodotto_codice' => $v->prodotto->codice,
                    'prodotto_nome' => $v->prodotto->nome,
                    'taglia' => $v->taglia?->nome,
                    'colore' => $v->colore?->nome,
                    'sku' => $v->sku,
                    'quantita' => $quantita,
                    'prezzo_unitario' => $prezzo,
                    'totale_riga' => round($prezzo * $quantita, 2),
                ];
            }

            if ($errori) {
                throw ValidationException::withMessages($errori);
            }

            // Il programmato verrà prodotto in seguito. Solo il pronto impegna il magazzino.
            foreach ($gruppi['pronto'] as $riga) {
                $variante = $varianti[$riga['variante_prodotto_id']];
                $variante->disponibile_winmino ??= $variante->quantita;
                $variante->quantita -= $riga['quantita'];
                $variante->save();
            }

            $ordini = collect();

            foreach ($gruppi as $tipo => $righe) {
                if ($righe === []) {
                    continue;
                }
                $programmato = $tipo === 'programmato';
                // Il programmato estero si paga con carta solo quando il commerciale lo rende disponibile.
                $metodo = $programmato && ! $estero && $metodoScelto === PaymentMethod::Stripe ? PaymentMethod::Bonifico : $metodoScelto;
                $spedizione = $this->prices->shippingFor(round(collect($righe)->sum('totale_riga'), 2), $programmato, $estero);
                // IVA del cliente (es. 0% reverse charge, impostata dal backoffice all'approvazione); vuota = aliquota standard
                $totali = $this->prices->totals($righe, $spedizione, $cliente->iva_perc);

                $ordine = OrdineB2B::create([
                    'invio_id' => $invio,
                    'invio_hash' => $hash,
                    'pagamento_scade_at' => ! $programmato && $metodo === PaymentMethod::Stripe
                        ? now()->addMinutes(config('portale.checkout_minutes')) : null,
                    'agente_id' => $agente?->id,
                    'cliente_id' => $cliente->id,
                    'da_cliente' => $daCliente,
                    'cliente_nome' => $cliente->denominazione,
                    'cliente_email' => $cliente->email,
                    'cliente_telefono' => $cliente->telefono,
                    'indirizzo_spedizione' => $request->validated('indirizzo_spedizione') ?: $cliente->indirizzoCompleto(),
                    'stato' => OrderStatus::Ricevuto,
                    'metodo_pagamento' => $metodo,
                    'listino_applicato' => $listino,
                    'programmato' => $programmato,
                    'note_agente' => $request->validated('note_agente'),
                    ...$totali,
                ]);

                $ordine->righe()->createMany($righe);
                $ordini->push($ordine);
            }

            Carrello::where('cliente_id', $cliente->id)
                ->when($request->validated('invio_id'), fn ($q) => $q->where(
                    fn ($q) => $q->whereNull('invio_id')->orWhere('invio_id', $invio)
                ))->delete();

            return $ordini;
        });

        foreach ($ordini as $ordine) {
            app(ConfermaOrdineCliente::class)->notifica($ordine);
        }

        // `data` è l'ordine da pagare per primo (il pronto, se c'è); `orders` li elenca tutti
        $ordini = $ordini->map(fn ($o) => $o->fresh('righe'));

        return response()->json([
            'message' => $ordini->count() > 1 ? __('Ordini inviati con successo!') : __('Ordine inviato con successo!'),
            'data' => $this->serialize($ordini->first()),
            'orders' => $ordini->map(fn ($o) => $this->serialize($o))->values(),
        ], 201);
    }

    public function show(Request $request, OrdineB2B $ordine): JsonResponse
    {
        $this->authorizeOrder($request, $ordine);

        $programmato = $ordine->invio_id && ! $ordine->programmato
            ? $request->user()->ordini()->where('cliente_id', $ordine->cliente_id)
                ->where('invio_id', $ordine->invio_id)->where('programmato', true)
                ->where('stato', '!=', OrderStatus::Annullato)->with('righe')->first()
            : null;

        return response()->json([
            'data' => $this->serialize($ordine->load('righe')),
            'numero_programmato' => $programmato?->numero,
            'programmato' => $programmato ? $this->serialize($programmato) : null,
        ]);
    }

    public function update(Request $request, OrdineB2B $ordine): JsonResponse
    {
        $this->authorizeOrder($request, $ordine);
        abort_if($ordine->isPagato(), 422, __('Ordine già pagato, non modificabile.'));

        $data = $request->validate([
            'note_agente' => ['nullable', 'string', 'max:2000'],
            'indirizzo_spedizione' => ['nullable', 'string', 'max:500'],
        ]);

        $ordine->update($data);

        return response()->json(['data' => $this->serialize($ordine->fresh('righe'))]);
    }

    public function destroy(Request $request, OrdineB2B $ordine): JsonResponse
    {
        $this->authorizeOrder($request, $ordine);
        DB::transaction(function () use ($ordine) {
            $ordine = OrdineB2B::lockForUpdate()->findOrFail($ordine->id);
            abort_if($ordine->isPagato(), 422, __('Ordine già pagato, non annullabile.'));
            abort_if($ordine->attendeCarta() && $ordine->stripe_session_id, 409, __('Pagamento in corso. Attendi la scadenza della sessione.'));

            // La gestione degli impegni è condivisa con il pannello e i rimborsi.
            $ordine->update(['stato' => OrderStatus::Annullato]);
            $ordine->delete();
        });

        return response()->json(['message' => __('Ordine annullato.')]);
    }

    /** GET /api/orders/{ordine}/pdf/v2 */
    public function pdf(Request $request, OrdineB2B $ordine)
    {
        $this->authorizeOrder($request, $ordine);
        $ordine->load('righe', 'cliente', 'agente');

        $pdf = Pdf::loadView('pdf.order', ['ordine' => $ordine])->setPaper('a4');

        return $pdf->download("{$ordine->numero}.pdf");
    }

    /** POST /api/orders/{ordine}/checkout-session */
    public function checkoutSession(Request $request, OrdineB2B $ordine): JsonResponse
    {
        $this->authorizeOrder($request, $ordine);
        abort_unless($ordine->metodo_pagamento === PaymentMethod::Stripe, 422, __('Metodo di pagamento non Stripe.'));

        return response()->json($this->stripe->checkout($ordine));
    }

    /** POST /api/orders/{ordine}/verify-stripe-payment */
    public function verifyStripePayment(Request $request, OrdineB2B $ordine): JsonResponse
    {
        $this->authorizeOrder($request, $ordine);
        $sessionId = $request->validate(['session_id' => ['required', 'string']])['session_id'];

        $paid = $this->stripe->confirmSession($ordine, $sessionId);

        return response()->json([
            'paid' => $paid,
            'data' => $this->serialize($ordine->fresh('righe')),
        ]);
    }

    /** POST /api/stripe/webhook */
    public function stripeWebhook(Request $request): JsonResponse
    {
        $this->stripe->handleWebhook($request);

        return response()->json(['received' => true]);
    }

    // ---------------------------------------------------------------------

    private function authorizeOrder(Request $request, OrdineB2B $ordine): void
    {
        $user = $request->user();

        // il cliente vede/gestisce solo i propri ordini; l'agente quelli che gli sono attribuiti
        $ok = $user instanceof Cliente
            ? $ordine->cliente_id === $user->id
            : $ordine->agente_id === $user->id;

        abort_unless($ok, 403);
    }

    private function serialize(OrdineB2B $ordine): array
    {
        return [
            'id' => $ordine->id,
            'numero' => $ordine->numero,
            'stato' => $ordine->stato->value,
            'metodo_pagamento' => $ordine->metodo_pagamento?->value,
            'subtotale' => (float) $ordine->subtotale,
            'spese_spedizione' => (float) $ordine->spese_spedizione,
            'iva_perc' => (float) $ordine->iva_perc,
            'iva_importo' => (float) $ordine->iva_importo,
            'totale' => (float) $ordine->totale,
            'totale_pezzi' => $ordine->totale_pezzi,
            'data_ordine' => $ordine->data_ordine?->toDateString(),
            'pagato' => $ordine->isPagato(),
            'pagamento_scade_at' => $ordine->pagamento_scade_at?->toISOString(),
            'pagamento_richiesto_at' => $ordine->pagamento_richiesto_at?->toISOString(),
            'programmato' => (bool) $ordine->programmato,
            'righe' => $ordine->righe->map(fn ($r) => [
                'prodotto' => $r->prodotto_nome,
                'codice' => $r->prodotto_codice,
                'taglia' => $r->taglia,
                'colore' => $r->colore,
                'quantita' => $r->quantita,
                'prezzo_unitario' => (float) $r->prezzo_unitario,
                'totale_riga' => (float) $r->totale_riga,
            ])->values(),
        ];
    }
}
