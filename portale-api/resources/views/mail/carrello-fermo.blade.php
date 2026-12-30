@component('mail::message')
# {{ __('Il tuo carrello ti aspetta') }}

{{ __('Gentile :nome,', ['nome' => $cliente->denominazione]) }}

{{ __('hai lasciato dei prodotti nel carrello del portale B2B. Li abbiamo tenuti da parte: puoi riprendere da dove avevi lasciato e completare l\'ordine.') }}

@component('mail::table')
| {{ __('Prodotto') }} | {{ __('Qtà') }} | {{ __('Importo') }} |
|:---|---:|---:|
@foreach ($carrello->righe as $riga)
| {{ $riga['nome'] ?? $riga['codice'] ?? __('Articolo') }}{{ ! empty($riga['taglia']) ? ' · '.$riga['taglia'] : '' }}{{ ! empty($riga['colore']) ? ' · '.$riga['colore'] : '' }} | {{ $riga['quantita'] }} | {{ \App\Support\Formato::eur($riga['prezzo'] * $riga['quantita']) }} |
@endforeach
| **{{ __('Totale merce (IVA esclusa)') }}** | | **{{ \App\Support\Formato::eur($carrello->totale) }}** |
@endcomponent

@component('mail::button', ['url' => $carrelloUrl])
{{ __('Riprendi il carrello') }}
@endcomponent

{{ __('Disponibilità e prezzi possono cambiare: nel carrello trovi sempre i valori aggiornati.') }}

{{ __('Grazie,') }}
{{ config('app.name') }}

<small>{{ __('Ricevi questa email perché hai acconsentito alle comunicazioni commerciali.') }} <a href="{{ $annullaUrl }}">{{ __('Non voglio più riceverle') }}</a>.</small>
@endcomponent
