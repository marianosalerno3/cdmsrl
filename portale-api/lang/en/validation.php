<?php

/*
| Il framework fornisce già i messaggi in inglese: qui ci sono solo i nomi dei campi come li legge il cliente
| (altrimenti uscirebbe "The partita iva field is required").
*/

return [
    'attributes' => [
        'ragione_sociale' => 'company name',
        'partita_iva' => 'VAT number',
        'codice_fiscale' => 'tax code / registration number',
        'codice_sdi' => 'SDI code',
        'pec' => 'PEC',
        'email' => 'email',
        'password' => 'password',
        'telefono' => 'phone',
        'indirizzo' => 'address',
        'cap' => 'postal code',
        'citta' => 'city',
        'provincia' => 'province / state',
        'nazione' => 'country',
        'lingua' => 'language',
        'agente_codice' => 'agent code',
        'documenti' => 'documents',
        'documenti.*' => 'document',
        'accetto_privacy' => 'privacy notice',
        'accetto_comunicazioni' => 'commercial communications',
        'metodo_pagamento' => 'payment method',
        'note_agente' => 'notes',
        'indirizzo_spedizione' => 'shipping address',
        'righe' => 'lines',
        'righe.*.quantita' => 'quantity',
        'cliente_id' => 'customer',
    ],
];
