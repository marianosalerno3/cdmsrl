<?php

namespace App\Http\Requests;

use App\Models\AppConfig;
use App\Models\Cliente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'invio_id' => ['nullable', 'uuid'],
            // un cliente loggato ordina sempre per sé: cliente_id (se presente) viene ignorato
            'cliente_id' => $this->user() instanceof Cliente
                ? ['nullable', 'uuid']
                : ['required', 'uuid', 'exists:clienti,id'],
            // solo i metodi attivi in Configurazioni → Regole commerciali
            'metodo_pagamento' => ['required', Rule::in(AppConfig::payload()['metodi_pagamento'])],
            'note_agente' => ['nullable', 'string', 'max:2000'],
            'indirizzo_spedizione' => ['nullable', 'string', 'max:500'],

            'righe' => ['required', 'array', 'min:1'],
            'righe.*.variante_id' => ['required', 'uuid', 'exists:variante_prodotti,id'],
            'righe.*.quantita' => ['required', 'integer', 'min:1'],
        ];
    }
}
