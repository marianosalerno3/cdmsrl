<?php

namespace App\Mail;

use App\Models\OrdineB2B;
use App\Services\OrderDocumentService;
use App\Support\Formato;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Conferma d'ordine al cliente, con il PDF in allegato: nella lingua del cliente (vedi ConfermaOrdineCliente). */
class OrdineConfermaMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public OrdineB2B $ordine) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Conferma ordine :numero', ['numero' => $this->ordine->numero]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.ordine-conferma', with: [
            'ordine' => $this->ordine,
        ]);
    }

    public function attachments(): array
    {
        $doc = app(OrderDocumentService::class);
        // il PDF segue la lingua della mail anche se l'allegato viene generato altrove
        $lingua = $this->locale ?? app()->getLocale();

        return [
            Attachment::fromData(
                fn () => Formato::inLingua($lingua, fn () => $doc->pdf($this->ordine)->output()),
                $doc->filename($this->ordine),
            )->withMime('application/pdf'),
        ];
    }
}
