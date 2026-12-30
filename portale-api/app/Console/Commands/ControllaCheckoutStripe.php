<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\OrdineB2B;
use App\Services\StripeService;
use Illuminate\Console\Command;

class ControllaCheckoutStripe extends Command
{
    protected $signature = 'stripe:controlla-checkout';

    protected $description = 'Verifica incassi e chiude le sessioni di pagamento scadute';

    public function handle(StripeService $stripe): int
    {
        $errori = 0;
        $ordini = OrdineB2B::b2b()->where('programmato', false)
            ->where('metodo_pagamento', PaymentMethod::Stripe)->where('stato', OrderStatus::Ricevuto)
            ->whereNull('pagato_at')->whereNull('impegno_registrato_at')
            ->where('pagamento_scade_at', '<=', now())->lazyById();

        foreach ($ordini as $ordine) {
            try {
                $stripe->controllaScadenza($ordine);
            } catch (\Throwable $e) {
                report($e);
                $errori++;
            }
        }

        return $errori ? self::FAILURE : self::SUCCESS;
    }
}
