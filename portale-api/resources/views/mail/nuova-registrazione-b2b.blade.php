@component('mail::message')
# Nuova registrazione B2B da approvare

Un nuovo cliente si è registrato dal portale e non può accedere finché non viene approvato.

@if ($cliente->isEstero())
**Cliente fuori dall'Italia ({{ strtoupper($cliente->nazione) }}):** prima di approvarlo imposta l'IVA da applicare ai suoi ordini sul portale. Si applica la tariffa estera. Pagamento solo con carta, subito per il pronto e alla disponibilità per il programmato.
@endif

@component('mail::table')
| | |
|---|---|
| Ragione sociale | {{ $cliente->ragione_sociale }} |
| Paese | {{ strtoupper($cliente->nazione ?: 'IT') }} · lingua {{ strtoupper($cliente->lingua ?: 'it') }} |
| Partita IVA | {{ $cliente->partita_iva }} |
| PEC | {{ $cliente->pec ?? '—' }} |
| Codice SDI | {{ $cliente->codice_sdi ?? '—' }} |
| Email | {{ $cliente->email }} |
| Telefono | {{ $cliente->telefono ?? '—' }} |
| Sede | {{ $cliente->indirizzoCompleto() }} |
| Agente indicato | {{ $cliente->agente?->nome ?? '—' }} |
| Documenti allegati | {{ count($cliente->documenti ?? []) }} |
@endcomponent

@component('mail::button', ['url' => $panelUrl])
Apri l'elenco clienti
@endcomponent

Dopo le verifiche, usa l'azione **Approva** sulla riga del cliente: riceverà un'email e potrà accedere.
@endcomponent
