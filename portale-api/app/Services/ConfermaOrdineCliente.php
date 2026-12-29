<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Mail\NuovoOrdineBackofficeMail;
use App\Mail\OrdineConfermaMail;
use App\Models\OrdineB2B;
use Illuminate\Support\Facades\Mail;

/**
 * Email di conferma ordine al cliente, in automatico.
 *  - bonifico, contrassegno…: alla creazione dell'ordine
 *  - carta (Stripe): quando il pagamento risulta incassato
 *
 * Si invia una sola volta: il ritorno dal pagamento e il webhook di Stripe arrivano quasi insieme,
 * e solo chi riesce a valorizzare `email_conferma_inviata_at` manda la mail.
 */
class ConfermaOrdineCliente
{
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
