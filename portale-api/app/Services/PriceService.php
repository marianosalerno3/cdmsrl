<?php

namespace App\Services;

use App\Enums\ListinoTipo;
use App\Models\AppConfig;
use App\Models\VarianteProdotto;

/**
 * Regole di prezzo centralizzate.
 *
 * - Prezzo base = VarianteProdotto::$prezzo (listino "standard").
 * - Listino cliente/agente applica un moltiplicatore (App\Enums\ListinoTipo::multiplier()).
 * - IVA: aliquota da AppConfig ("vat", default 22) — calcolata sul totale imponibile.
 * - Spese spedizione: da AppConfig ("spese_spedizione").
 */
class PriceService
{
    public function forVariant(VarianteProdotto $variante, ListinoTipo $listino): float
    {
        return round(((float) $variante->prezzo) * $listino->multiplier(), 2);
    }

    public function vatRate(): float
    {
        return (float) AppConfig::get('vat', (float) env('BIZ_VAT_RATE', 22));
    }

    public function shippingCost(): float
    {
        return (float) AppConfig::get('spese_spedizione', (float) env('BIZ_SHIPPING_COST', 15));
    }

    /**
     * Spese di spedizione di un ordine.
     *  - PRONTO (non programmato): spesa fissa fino alla soglia, oltre (soglia inclusa) una percentuale
     *    sul totale merce dell'ordine (imponibile prima di spedizione e IVA), arrotondata per eccesso all'euro e mai
     *    inferiore alla spesa fissa. Default 10 € fino a 300 €, da 300 € 3% (minimo 10 €).
     *  - PROGRAMMATO: nessuna spesa a carrello (0): la calcola il commerciale quando evade l'ordine.
     *  - CLIENTE ESTERO (sede fuori dall'Italia): come il programmato, spedizione da concordare (0 a carrello).
     */
    public function shippingFor(float $subtotale, bool $programmato, bool $estero = false): float
    {
        // programmato e clienti fuori dall'Italia: la spedizione la concorda il commerciale (le regole sotto valgono per l'Italia)
        if ($programmato || $estero) {
            return 0.0;
        }

        $fissa = (float) AppConfig::get('spedizione_pronto_fissa', 10);
        $soglia = (float) AppConfig::get('spedizione_pronto_soglia', 300);
        $perc = (float) AppConfig::get('spedizione_pronto_perc', 3);

        if ($subtotale < $soglia) {
            return round($fissa, 2);
        }

        // la percentuale si arrotonda sempre per eccesso all'euro intero (es. 15,75 € → 16 €) e non scende mai
        // sotto l'importo fisso: così la spesa non diminuisce all'aumentare dell'ordine.
        return max(round($fissa, 2), (float) ceil(round($subtotale * $perc / 100, 2)));
    }

    public function minOrderAmount(): float
    {
        return (float) AppConfig::get('importo_minimo_ordine', (float) env('BIZ_MIN_ORDER_AMOUNT', 0));
    }

    /**
     * Calcola i totali di un ordine.
     *
     * @param  array<int,array{prezzo_unitario:float,quantita:int}>  $righe
     * @param  float|null  $ivaPerc  aliquota del cliente (es. 0 per reverse charge); null = aliquota standard
     * @return array{subtotale:float,spese_spedizione:float,iva_perc:float,iva_importo:float,totale:float,totale_pezzi:int}
     */
    public function totals(array $righe, ?float $speseSpedizione = null, ?float $ivaPerc = null): array
    {
        $subtotale = 0.0;
        $pezzi = 0;

        foreach ($righe as $riga) {
            $subtotale += round($riga['prezzo_unitario'] * $riga['quantita'], 2);
            $pezzi += (int) $riga['quantita'];
        }

        $subtotale = round($subtotale, 2);
        $spedizione = round($speseSpedizione ?? $this->shippingCost(), 2);
        $ivaPerc ??= $this->vatRate();
        $imponibile = $subtotale + $spedizione;
        $iva = round($imponibile * $ivaPerc / 100, 2);

        return [
            'subtotale' => $subtotale,
            'spese_spedizione' => $spedizione,
            'iva_perc' => $ivaPerc,
            'iva_importo' => $iva,
            'totale' => round($imponibile + $iva, 2),
            'totale_pezzi' => $pezzi,
        ];
    }
}
