@component('mail::message')
# {{ __('Benvenuto, :nome', ['nome' => $cliente->denominazione]) }}

{{ __('La tua registrazione è stata approvata. Ora puoi accedere al portale B2B con l\'email e la password scelte in fase di registrazione, consultare il catalogo con il tuo listino e inviare i tuoi ordini.') }}

@component('mail::button', ['url' => $portaleUrl])
{{ __('Accedi al portale') }}
@endcomponent

{{ __('Per qualsiasi dubbio rispondi a questa email.') }}
@endcomponent
