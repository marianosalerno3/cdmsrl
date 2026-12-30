<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\OrdineB2B;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Wrapper Stripe Checkout per i pagamenti carta B2B.
 * Le credenziali arrivano da App\Settings\IntegrationSettings (pannello) con
 * fallback su config/integrations.php.
 */
class StripeService
{
    private ?StripeClient $client = null;

    /**
     * Creato solo quando serve: senza chiave Stripe configurata gli ordini con altri metodi
     * di pagamento (bonifico, contrassegno…) devono comunque funzionare.
     */
    private function client(): StripeClient
    {
        return $this->client ??= new StripeClient($this->secret());
    }

    private function secret(): string
    {
        return (string) (settings_integration('stripe_secret') ?: config('integrations.stripe.secret'));
    }

    private function webhookSecret(): string
    {
        return (string) (settings_integration('stripe_webhook_secret') ?: config('integrations.stripe.webhook_secret'));
    }

    private function createCheckoutSession(OrdineB2B $ordine): Session
    {
        $spa = rtrim((string) config('portale.spa_url'), '/');

        return $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'client_reference_id' => $ordine->id,
            'customer_email' => $ordine->cliente_email,
            'line_items' => [[
                'price_data' => [
                    'currency' => 'eur',
                    'product_data' => ['name' => "Ordine {$ordine->numero}"],
                    'unit_amount' => (int) round($ordine->totale * 100),
                ],
                'quantity' => 1,
            ]],
            'metadata' => ['ordine_id' => $ordine->id, 'numero' => $ordine->numero],
            'success_url' => "{$spa}/cart?stripe=success&order={$ordine->id}&session_id={CHECKOUT_SESSION_ID}",
            'cancel_url' => "{$spa}/cart?stripe=cancel&order={$ordine->id}",
        ], ['idempotency_key' => 'b2b-checkout-'.$ordine->id.($ordine->stripe_session_id ? '-'.hash('sha256', $ordine->stripe_session_id) : '')]);
    }

    /** Il lock serializza le richieste simultanee, la chiave Stripe copre un timeout della creazione. */
    public function checkout(OrdineB2B $ordine): array
    {
        $session = DB::transaction(function () use ($ordine) {
            $ordine = OrdineB2B::lockForUpdate()->findOrFail($ordine->id);
            abort_unless($ordine->pagabileConCarta(), 409, __('Questo ordine non è più pagabile.'));
            if ($ordine->stripe_session_id) {
                $precedente = $this->client()->checkout->sessions->retrieve($ordine->stripe_session_id);
                $this->verifica($ordine, $precedente);
                // La scadenza della sessione Stripe non annulla un programmato. Rinnova solo se non incassato.
                if (! $ordine->programmato || $precedente->status !== 'expired' || $precedente->payment_status !== 'unpaid') {
                    return $precedente;
                }
            }

            $session = $this->createCheckoutSession($ordine);
            $ordine->update(['stripe_session_id' => $session->id]);
            $this->verifica($ordine, $session);

            return $session;
        });

        $ordine->refresh();
        $this->verifica($ordine, $session);
        if ($session->status !== 'open' || $session->payment_status !== 'unpaid') {
            $this->applica($ordine, $session);
            abort(409, __('Questo ordine non è più pagabile.'));
        }
        abort_unless($ordine->pagabileConCarta() && filled($session->url),
            409, __('Questo ordine non è più pagabile.'));

        return ['url' => $session->url, 'session_id' => $session->id];
    }

    private function verifica(OrdineB2B $ordine, Session $session): void
    {
        abort_unless($ordine->metodo_pagamento === PaymentMethod::Stripe && (! $ordine->programmato || $ordine->pagamento_richiesto_at)
            && filled($ordine->stripe_session_id) && $session->id === $ordine->stripe_session_id
            && $session->mode === 'payment' && $session->client_reference_id === $ordine->id
            && ($session->metadata->ordine_id ?? null) === $ordine->id
            && $session->currency === 'eur' && $session->amount_total === (int) round($ordine->totale * 100),
            422, __('Il pagamento non corrisponde all’ordine.'));
    }

    public function confirmSession(OrdineB2B $ordine, string $sessionId): bool
    {
        abort_unless($ordine->stripe_session_id === $sessionId && $ordine->metodo_pagamento === PaymentMethod::Stripe,
            422, __('Il pagamento non corrisponde all’ordine.'));

        return $this->applica($ordine, $this->client()->checkout->sessions->retrieve($sessionId));
    }

    /** Un solo percorso per webhook firmato, ritorno dal checkout e controllo periodico. */
    private function applica(OrdineB2B $ordine, Session $session): bool
    {
        $pagato = DB::transaction(function () use ($ordine, $session) {
            $ordine = OrdineB2B::lockForUpdate()->findOrFail($ordine->id);
            $this->verifica($ordine, $session);
            if ($ordine->stato === OrderStatus::Annullato || $ordine->isRimborsatoTotalmente()) {
                return false;
            }
            if ($ordine->isPagato()) {
                return $session->payment_status === 'paid' && $ordine->stripe_payment_intent === $session->payment_intent;
            }
            if ($session->status === 'expired' && $session->payment_status === 'unpaid') {
                $this->annullaScaduto($ordine);

                return false;
            }
            if ($session->status !== 'complete' || $session->payment_status !== 'paid' || blank($session->payment_intent)) {
                return false;
            }

            $ordine->pagato_at = now();
            $ordine->stripe_payment_intent = $session->payment_intent;
            if ($ordine->stato === OrderStatus::Ricevuto) {
                $ordine->stato = OrderStatus::ConfermatoCliente;
            }
            $ordine->save();

            return true;
        });

        if ($pagato) {
            app(ConfermaOrdineCliente::class)->notifica($ordine->refresh());
        }

        return $pagato;
    }

    private function annullaScaduto(OrdineB2B $ordine): void
    {
        if (! $ordine->programmato && $ordine->attendeCarta() && $ordine->stato === OrderStatus::Ricevuto
            && $ordine->pagamento_scade_at && ! $ordine->impegno_registrato_at) {
            $ordine->update(['stato' => OrderStatus::Annullato]);
        }
    }

    public function controllaScadenza(OrdineB2B $ordine): void
    {
        if (! $ordine->attendeCarta() || ! $ordine->pagamento_scade_at || $ordine->pagamento_scade_at->isFuture()) {
            return;
        }
        if (! $ordine->stripe_session_id) {
            DB::transaction(function () use ($ordine) {
                $attuale = OrdineB2B::lockForUpdate()->find($ordine->id);
                if ($attuale && ! $attuale->stripe_session_id) {
                    $this->annullaScaduto($attuale);
                }
            });

            return;
        }

        // Il termine parte dall'ordine, anche se la sessione viene aperta più tardi.
        // Un errore di rete o un pagamento in elaborazione non libera la merce.
        $sessions = $this->client()->checkout->sessions;
        $session = $sessions->retrieve($ordine->stripe_session_id);
        $this->verifica($ordine, $session);
        if ($session->status === 'open' && $session->payment_status === 'unpaid') {
            try {
                $session = $sessions->expire($session->id);
            } catch (ApiErrorException) {
                // Il cliente potrebbe aver pagato tra la lettura e la richiesta di chiusura.
                $session = $sessions->retrieve($ordine->stripe_session_id);
                if ($session->status === 'open') {
                    throw new \RuntimeException('Sessione Stripe ancora aperta per '.$ordine->numero);
                }
            }
        }
        $this->applica($ordine, $session);
    }

    public function handleWebhook(Request $request): void
    {
        $secret = $this->webhookSecret();
        abort_if(blank($secret), 503);
        try {
            $event = Webhook::constructEvent($request->getContent(), $request->header('Stripe-Signature', ''), $secret);
        } catch (\Stripe\Exception\SignatureVerificationException|\UnexpectedValueException) {
            abort(400);
        }

        if (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.expired'], true)) {
            $session = $event->data->object;
            abort_unless($session instanceof Session && filled($session->id), 400);
            $ordine = OrdineB2B::where('stripe_session_id', $session->id)->first();
            if ($ordine) {
                $this->applica($ordine, $session);
            }
        }

        // rimborso fatto dalla dashboard di Stripe: lo riportiamo sull'ordine
        if ($event->type === 'charge.refunded') {
            $charge = $event->data->object;
            $ordine = $charge->payment_intent
                ? OrdineB2B::where('stripe_payment_intent', $charge->payment_intent)->first()
                : null;
            if ($ordine) {
                $this->registraRimborso($ordine, ((int) $charge->amount_refunded) / 100);
            }
        }
    }

    /**
     * Segna sull'ordine quanto Stripe ha restituito. Con un rimborso totale l'ordine passa ad "Annullato",
     * a meno che sia già partito (spedito/consegnato): in quel caso lo stato lo decide chi lo gestisce.
     */
    public function registraRimborso(OrdineB2B $ordine, float $importo): void
    {
        if ($importo <= 0) {
            return;
        }

        $ordine->forceFill([
            'rimborsato_importo' => round($importo, 2),
            'rimborsato_at' => $ordine->rimborsato_at ?? now(),
        ]);

        if ($ordine->isRimborsatoTotalmente()
            && ! in_array($ordine->stato, [OrderStatus::Spedito, OrderStatus::Consegnato], true)) {
            $ordine->stato = OrderStatus::Annullato;
        }

        $ordine->saveOrFail();
    }

    /**
     * Rete di sicurezza e recupero: chiede a Stripe quali ordini pagati con carta sono stati rimborsati
     * (utile per i rimborsi fatti prima che il portale li ascoltasse, o se il webhook non è arrivato).
     *
     * @return int numero di ordini aggiornati
     */
    public function sincronizzaRimborsi(): int
    {
        $aggiornati = 0;

        OrdineB2B::whereNotNull('stripe_payment_intent')
            ->whereNotNull('pagato_at')
            ->whereNull('rimborsato_at')
            ->each(function (OrdineB2B $ordine) use (&$aggiornati) {
                $intent = $this->client()->paymentIntents->retrieve($ordine->stripe_payment_intent, ['expand' => ['latest_charge']]);
                $rimborsato = ((int) ($intent->latest_charge->amount_refunded ?? 0)) / 100;

                if ($rimborsato > 0) {
                    $this->registraRimborso($ordine, $rimborsato);
                    $aggiornati++;
                }
            });

        return $aggiornati;
    }
}
