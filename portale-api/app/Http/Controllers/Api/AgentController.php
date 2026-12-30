<?php

namespace App\Http\Controllers\Api;

use App\Enums\RichiestaStato;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Stagione;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgentController extends Controller
{
    /**
     * GET /api/agent/customers — portafoglio clienti dell'agente autenticato.
     * Per un cliente loggato l'elenco contiene soltanto lui stesso (così la SPA lo seleziona in automatico).
     */
    public function customers(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof Cliente) {
            return response()->json(['data' => [$this->customerRow($user)]]);
        }

        $clienti = $user->clienti()
            ->where('attivo', true)
            ->where('stato_richiesta', RichiestaStato::Approvato)
            ->orderBy('ragione_sociale')
            ->get()
            ->map(fn (Cliente $c) => $this->customerRow($c));

        return response()->json(['data' => $clienti]);
    }

    /** GET /api/agent/orders — ordini dell'agente, oppure i propri ordini se l'utente è un cliente. */
    public function orders(Request $request): JsonResponse
    {
        $user = $request->user();

        // Agente::ordini() e Cliente::ordini() hanno la stessa forma: l'utente vede solo i propri ordini.
        $base = $user->ordini()->b2b()->perStagione($request->string('season')->toString());
        // Il riepilogo copre l'intera selezione. Lo storico mostra anche annullati e pagamenti da completare.
        $lordo = (clone $base)->ordinato()->sum('totale');
        $ordini = $base
            ->with('cliente')
            ->orderByRaw("CASE WHEN pagamento_richiesto_at IS NOT NULL AND pagato_at IS NULL AND stato <> 'annullato' THEN 0 ELSE 1 END")
            ->latest('data_ordine')
            ->latest('created_at')
            ->paginate(20)
            ->withQueryString();

        return response()->json($ordini->toArray() + ['lordo_ordinato' => round((float) $lordo, 2)]);
    }

    private function customerRow(Cliente $c): array
    {
        return [
            'id' => $c->id,
            'denominazione' => $c->denominazione,
            'partita_iva' => $c->partita_iva,
            'listino' => $c->listinoEffettivo()->value,
            'contrassegno_abilitato' => ! $c->isEstero() && $c->contrassegno_abilitato,
            'indirizzo' => $c->indirizzoCompleto(),
            // La sede del cliente determina il pagamento e la spedizione, il backoffice assegna l'IVA.
            'nazione' => strtoupper((string) ($c->nazione ?: 'IT')),
            'estero' => $c->isEstero(),
            'iva_perc' => $c->iva_perc,   // null = aliquota standard
        ];
    }

    /** GET /api/agent/seasons */
    public function seasons(): JsonResponse
    {
        return response()->json([
            'data' => Stagione::where('attiva', true)
                ->orderByDesc('ordine')->orderBy('codice')
                ->get(['codice', 'nome']),
        ]);
    }

    /** POST /api/clients — l'agente propone un nuovo cliente (stato "in attesa"). */
    public function storeClientRequest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ragione_sociale' => ['required', 'string', 'max:255'],
            'partita_iva' => ['required', 'string', 'max:20'],
            'codice_fiscale' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'indirizzo' => ['nullable', 'string', 'max:255'],
            'cap' => ['nullable', 'string', 'max:16'],
            'citta' => ['nullable', 'string', 'max:120'],
            'provincia' => ['nullable', 'string', 'max:60'],
            'nazione' => ['nullable', 'string', Rule::in(config('paesi.elenco'))],
            'lingua' => ['nullable', 'string', 'in:it,en'], // lingua di email e documenti del cliente
        ]);

        $cliente = $request->user()->clienti()->create([
            ...$data,
            'nazione' => strtoupper($data['nazione'] ?? 'IT') ?: 'IT',
            'lingua' => $data['lingua'] ?? 'it',
            'tipo' => 'b2b',
            'stato_richiesta' => RichiestaStato::InAttesa,
            'attivo' => false,
        ]);

        return response()->json([
            'message' => __('Richiesta cliente inviata con successo!'),
            'data' => ['id' => $cliente->id],
        ], 201);
    }
}
