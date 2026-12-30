<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Mail\NuovoOrdineBackofficeMail;
use App\Mail\OrdineConfermaMail;
use App\Mail\PagamentoProgrammatoMail;
use App\Models\OrdineB2B;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Email di conferma ordine al cliente, in automatico.
 *  - bonifico, contrassegno…: alla creazione dell'ordine
 *  - carta sul pronto: all'incasso. Programmato estero: alla creazione, con saldo alla disponibilità.
 *
 * Si invia una sola volta: il ritorno dal pagamento e il webhook di Stripe arrivano quasi insieme,
 * e solo chi riesce a valorizzare `email_conferma_inviata_at` manda la mail.
 */
class ConfermaOrdineCliente
{
    public function richiediPagamento(OrdineB2B $ordine): void
    {
        DB::transaction(function () use ($ordine) {
            $ordine = OrdineB2B::b2b()->lockForUpdate()->findOrFail($ordine->id);
            if (! $ordine->puoRichiederePagamento()) {
                throw ValidationException::withMessages(['ordine' => 'Richiesta già inviata o ordine non pagabile.']);
            }
            if (! filter_var($ordine->cliente_email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['cliente_email' => 'Inserisci un indirizzo email valido nell’ordine.']);
            }

            $ordine->pagamento_richiesto_at = now();
            $ordine->saveOrFail();
            Mail::to($ordine->cliente_email)->locale($ordine->cliente?->linguaPortale() ?? 'it')
                ->queue((new PagamentoProgrammatoMail($ordine))->afterCommit());
        });
    }

    public function notifica(OrdineB2B $ordine): void
    {
        if ($ordine->attendeCarta() || $ordine->stato === OrderStatus::Annullato) {
            return;
        }

        $destinatari = array_filter(array_map('trim', explode(',', (string) config('portale.backoffice_email'))));
        // Per lo storico il backoffice era già stato avvisato alla creazione.
        if ($ordine->invio_id && $destinatari && OrdineB2B::whereKey($ordine->id)->whereNull('email_backoffice_at')
            ->update(['email_backoffice_at' => now()])) {
            Mail::to($destinatari)->queue(new NuovoOrdineBackofficeMail($ordine));
        }
        $this->invia($ordine);
    }

    public function invia(OrdineB2B $ordine): bool
    {
        if (blank($ordine->cliente_email) || $ordine->attendeCarta() || $ordine->stato === OrderStatus::Annullato) {
            return false;
        }

        $presaInCarico = OrdineB2B::whereKey($ordine->getKey())
            ->whereNull('email_conferma_inviata_at')
            ->update(['email_conferma_inviata_at' => now()]) === 1;

        if (! $presaInCarico) {
            return false;
        }

        // nella lingua scelta dal cliente (it | en)
        Mail::to($ordine->cliente_email)
            ->locale($ordine->cliente?->linguaPortale() ?? 'it')
            ->queue(new OrdineConfermaMail($ordine));

        return true;
    }
}
