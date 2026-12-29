@component('mail::message')
# {{ __('Pagamento ordine :numero', ['numero' => $ordine->numero]) }}

{{ __('Gentile :nome,', ['nome' => $ordine->cliente_nome]) }}

{{ __('Il tuo ordine programmato è pronto. Accedi al portale per pagare :importo con carta. Il totale comprende la spedizione e l’eventuale IVA.', ['importo' => \App\Support\Formato::eur($ordine->totale)]) }}

@component('mail::button', ['url' => $url])
{{ __('Paga con carta') }}
@endcomponent

{{ config('app.name') }}
@endcomponent
