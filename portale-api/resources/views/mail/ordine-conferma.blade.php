@component('mail::message')
# {{ __('Conferma ordine :numero', ['numero' => $ordine->numero]) }}

{{ __('Gentile :nome,', ['nome' => $ordine->cliente_nome]) }}

{{ __('abbiamo ricevuto il vostro ordine del :data.', ['data' => \App\Support\Formato::data($ordine->data_ordine)]) }}

@component('mail::table')
| | |
|---|---:|
| {{ __('Subtotale') }} | {{ \App\Support\Formato::eur($ordine->subtotale) }} |
| {{ __('Spese spedizione') }} | {{ $ordine->spedizioneDaDefinire() ? __('da definire') : \App\Support\Formato::eur($ordine->spese_spedizione) }} |
| {{ __('IVA') }} ({{ number_format($ordine->iva_perc, 0) }}%) | {{ \App\Support\Formato::eur($ordine->iva_importo) }} |
| **{{ __('Totale') }}** | **{{ \App\Support\Formato::eur($ordine->totale) }}** |
@endcomponent

@if ($ordine->puoRichiederePagamento())
{{ __('Pagherai con carta quando l’ordine programmato sarà disponibile. Riceverai un’email con il link al portale.') }}
@endif

{{ __('Il dettaglio completo è nel PDF allegato.') }}

{{ __('Grazie,') }}
{{ config('app.name') }}
@endcomponent
