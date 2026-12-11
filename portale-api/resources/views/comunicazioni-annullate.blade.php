<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Comunicazioni annullate') }}</title>
    <style>
        body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f5f5f4;font-family:system-ui,sans-serif;color:#18181b}
        main{max-width:440px;margin:24px;padding:32px;background:#fff;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
        h1{margin:0 0 12px;font-size:20px}p{margin:0;line-height:1.6;color:#52525b}
    </style>
</head>
<body>
<main>
    <h1>{{ __('Non riceverai più le nostre comunicazioni') }}</h1>
    <p>{{ __('Abbiamo annullato l\'invio delle email commerciali a :email. Continuerai a ricevere le email necessarie al servizio, come le conferme degli ordini. Puoi tornare a iscriverti scrivendo al backoffice.', ['email' => $cliente->email]) }}</p>
</main>
</body>
</html>
