<?php

namespace App\Models;

use App\Enums\ListinoTipo;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Services\ImpegniPronto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion7Uuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class OrdineB2B extends Model
{
    use HasVersion7Uuids;
    use SoftDeletes;

    protected $table = 'ordini_b2b';

    protected $hidden = ['invio_id', 'invio_hash', 'stripe_session_id', 'stripe_payment_intent', 'email_backoffice_at'];

    protected $fillable = [
        'invio_id', 'invio_hash', 'pagamento_scade_at',
        'numero', 'agente_id', 'cliente_id',
        'cliente_nome', 'cliente_email', 'cliente_telefono', 'indirizzo_spedizione',
        'stato', 'metodo_pagamento', 'listino_applicato',
        'subtotale', 'spese_spedizione', 'iva_perc', 'iva_importo', 'totale', 'totale_pezzi',
        'note_agente', 'programmato', 'da_cliente', 'data_ordine',
        'stripe_session_id', 'stripe_payment_intent', 'pagato_at', 'rimborsato_importo', 'rimborsato_at',
        'email_conferma_inviata_at', 'inviato_erp_at', 'idesterno', 'erp_response',
        'shopify_order_id', 'ecommerce_payload',
    ];

    protected function casts(): array
    {
        return [
            'stato' => OrderStatus::class,
            'metodo_pagamento' => PaymentMethod::class,
            'listino_applicato' => ListinoTipo::class,
            'subtotale' => 'decimal:2',
            'spese_spedizione' => 'decimal:2',
            'iva_perc' => 'decimal:2',
            'iva_importo' => 'decimal:2',
            'totale' => 'decimal:2',
            'programmato' => 'boolean',
            'da_cliente' => 'boolean',
            'data_ordine' => 'date',
            'pagato_at' => 'datetime',
            'pagamento_scade_at' => 'datetime',
            'pagamento_richiesto_at' => 'datetime',
            'rimborsato_importo' => 'decimal:2',
            'rimborsato_at' => 'datetime',
            'email_conferma_inviata_at' => 'datetime',
            'inviato_erp_at' => 'datetime',
            'impegno_registrato_at' => 'datetime',
            'ecommerce_payload' => 'array',
            'erp_response' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $ordine) {
            $ordine->numero ??= self::generaNumero();
            $ordine->data_ordine ??= now()->toDateString();
            $ordine->idesterno ??= $ordine->numero;
        });

        static::updated(function (self $ordine) {
            if ($ordine->wasChanged('stato') && $ordine->stato === OrderStatus::Annullato) {
                app(ImpegniPronto::class)->libera($ordine);
            }
        });
        static::deleted(fn (self $ordine) => app(ImpegniPronto::class)->libera($ordine));
    }

    public static function generaNumero(): string
    {
        return sprintf('ORD-%s-%04d', now()->format('Ymd'), random_int(1000, 9999));
    }

    public function agente(): BelongsTo
    {
        return $this->belongsTo(Agente::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function righe(): HasMany
    {
        // FK esplicita: lo snake_case di "OrdineB2B" darebbe "ordine_b2_b_id".
        return $this->hasMany(OrdineRiga::class, 'ordine_b2b_id');
    }

    public function scopeB2b($query)
    {
        return $query->whereNull('shopify_order_id');
    }

    /** Un ordine con più righe della stessa stagione compare una sola volta. */
    public function scopePerStagione(Builder $query, ?string $codice): Builder
    {
        return $query->when(filled($codice), fn (Builder $q) => $q->whereHas(
            'righe.variante.prodotto.stagione',
            fn (Builder $stagioni) => $stagioni->where('codice', $codice),
        ));
    }

    /** Il pronto con carta è una prenotazione fino all'incasso. Il programmato vale già all'invio. */
    public function scopeOrdinato(Builder $query): Builder
    {
        return $query->where('stato', '!=', OrderStatus::Annullato)
            ->where(fn (Builder $q) => $q->where('programmato', true)
                ->orWhereNull('metodo_pagamento')
                ->orWhere('metodo_pagamento', '!=', PaymentMethod::Stripe)
                ->orWhereNotNull('pagato_at'));
    }

    public function isPagato(): bool
    {
        return $this->pagato_at !== null;
    }

    public function cartaAllaDisponibilita(): bool
    {
        return $this->programmato && $this->metodo_pagamento === PaymentMethod::Stripe;
    }

    public function spedizioneDaDefinire(): bool
    {
        // Conserva l'indicazione per gli ordini esteri storici a bonifico.
        return $this->metodo_pagamento !== PaymentMethod::Stripe
            && ($this->programmato || ((float) $this->spese_spedizione === 0.0 && $this->cliente?->isEstero()));
    }

    public function puoRichiederePagamento(): bool
    {
        return $this->cartaAllaDisponibilita() && ! $this->pagamento_richiesto_at && ! $this->isPagato()
            && in_array($this->stato, [OrderStatus::Ricevuto, OrderStatus::ConfermatoCliente, OrderStatus::InLavorazione], true);
    }

    public function attendeCarta(): bool
    {
        return $this->metodo_pagamento === PaymentMethod::Stripe && ! $this->isPagato()
            && $this->stato !== OrderStatus::Annullato && (! $this->programmato || $this->pagamento_richiesto_at);
    }

    public function pagabileConCarta(): bool
    {
        return $this->attendeCarta() && ($this->programmato
            ? in_array($this->stato, [OrderStatus::Ricevuto, OrderStatus::ConfermatoCliente, OrderStatus::InLavorazione], true)
            : $this->stato === OrderStatus::Ricevuto && $this->pagamento_scade_at?->isFuture());
    }

    public function isRimborsato(): bool
    {
        return $this->rimborsato_at !== null && (float) $this->rimborsato_importo > 0;
    }

    /** Rimborsato per intero: l'importo restituito copre il totale dell'ordine. */
    public function isRimborsatoTotalmente(): bool
    {
        return $this->isRimborsato() && (float) $this->rimborsato_importo >= (float) $this->totale;
    }
}
