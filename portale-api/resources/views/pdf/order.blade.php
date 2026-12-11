@php /** @var \App\Models\OrdineB2B $ordine */ @endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
    h1 { font-size: 18px; margin: 0 0 2px; }
    .muted { color: #666; }
    .row { width: 100%; }
    table { width: 100%; border-collapse: collapse; margin-top: 14px; }
    th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #ddd; }
    th { background: #f4f4f5; text-transform: uppercase; font-size: 9px; letter-spacing: .04em; }
    td.num, th.num { text-align: right; }
    .totali { margin-top: 12px; float: right; width: 45%; }
    .totali td { border: 0; padding: 3px 8px; }
    .totali .grand td { border-top: 2px solid #111; font-weight: bold; font-size: 13px; }
</style>
</head>
<body>
    <table class="row"><tr>
        <td style="border:0;">
            <h1>{{ config('app.name') }}</h1>
            <div class="muted">{{ __('Conferma d\'ordine') }}</div>
        </td>
        <td style="border:0; text-align:right;">
            <strong>{{ $ordine->numero }}</strong><br>
            <span class="muted">{{ \App\Support\Formato::data($ordine->data_ordine) }}</span>
        </td>
    </tr></table>

    <table class="row" style="margin-top:10px;"><tr>
        <td style="border:0; width:50%; vertical-align:top;">
            <strong>{{ __('Cliente') }}</strong><br>
            {{ $ordine->cliente_nome }}<br>
            {{ $ordine->cliente_email }}<br>
            {{ $ordine->cliente_telefono }}
        </td>
        <td style="border:0; width:50%; vertical-align:top;">
            <strong>{{ __('Spedizione') }}</strong><br>
            {{ $ordine->indirizzo_spedizione }}<br>
            <span class="muted">{{ __('Agente:') }}</span> {{ $ordine->agente?->nome }}<br>
            <span class="muted">{{ __('Pagamento:') }}</span> {{ __($ordine->metodo_pagamento?->getLabel() ?? '') }}
        </td>
    </tr></table>

    <table>
        <thead>
        <tr>
            <th>{{ __('Codice') }}</th><th>{{ __('Prodotto') }}</th><th>{{ __('Taglia') }}</th><th>{{ __('Colore') }}</th>
            <th class="num">{{ __('Q.tà') }}</th><th class="num">{{ __('Prezzo') }}</th><th class="num">{{ __('Totale') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($ordine->righe as $r)
            <tr>
                <td>{{ $r->prodotto_codice }}</td>
                <td>{{ $r->prodotto_nome }}</td>
                <td>{{ $r->taglia }}</td>
                <td>{{ $r->colore }}</td>
                <td class="num">{{ $r->quantita }}</td>
                <td class="num">{{ \App\Support\Formato::eur($r->prezzo_unitario) }}</td>
                <td class="num">{{ \App\Support\Formato::eur($r->totale_riga) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totali">
        <tr><td>{{ __('Subtotale') }}</td><td class="num">{{ \App\Support\Formato::eur($ordine->subtotale) }}</td></tr>
        <tr><td>{{ __('Spese spedizione') }}</td><td class="num">@if($ordine->programmato || $ordine->cliente?->isEstero()) {{ __('da definire') }} @else {{ \App\Support\Formato::eur($ordine->spese_spedizione) }} @endif</td></tr>
        <tr><td>{{ __('IVA') }} ({{ number_format($ordine->iva_perc, 0) }}%)</td><td class="num">{{ \App\Support\Formato::eur($ordine->iva_importo) }}</td></tr>
        <tr class="grand"><td>{{ __('Totale ordine') }}</td><td class="num">{{ \App\Support\Formato::eur($ordine->totale) }}</td></tr>
    </table>

    <div style="clear:both;"></div>
    @if ($ordine->note_agente)
        <p style="margin-top:24px;"><strong>{{ __('Note:') }}</strong> {{ $ordine->note_agente }}</p>
    @endif
</body>
</html>
