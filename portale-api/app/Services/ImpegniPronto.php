<?php

namespace App\Services;

use App\Enums\Impegno;
use App\Enums\OrderStatus;
use App\Models\OrdineB2B;
use App\Models\OrdineRiga;
use App\Models\VarianteProdotto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ImpegniPronto
{
    /** Il commerciale conferma il documento completo. Nessuna scrittura sul gestionale. */
    public function registra(OrdineB2B $ordine, string $documento): void
    {
        DB::transaction(function () use ($ordine, $documento) {
            $ordine = OrdineB2B::lockForUpdate()->findOrFail($ordine->id);
            if ($ordine->programmato || $ordine->shopify_order_id || $ordine->stato === OrderStatus::Annullato || $ordine->attendeCarta()
                || $ordine->impegno_registrato_at || blank($documento)) {
                throw ValidationException::withMessages(['documento' => 'Impegno non registrabile per questo ordine.']);
            }

            $righe = $ordine->righe()->lockForUpdate()->get();
            if ($righe->isEmpty() || $righe->contains(fn ($r) => $r->impegno !== Impegno::Locale || ! $r->variante_prodotto_id)) {
                throw ValidationException::withMessages(['documento' => 'Controlla le varianti e gli impegni delle righe ordine.']);
            }

            $ordine->righe()->update(['impegno' => Impegno::InAttesa->value]);
            $ordine->forceFill([
                'documento_impegno' => trim($documento),
                'impegno_registrato_at' => now(),
            ])->save();
        });
    }

    /**
     * Legge gli impegni correnti dopo il blocco delle varianti. Anche su MariaDB una
     * lettura con lock vede gli ordini confermati mentre l'import aspettava il blocco.
     * Solo le righe confermate prima di leggere WinMino passano al gestionale.
     *
     * @return Collection<string,int> pezzi da sottrarre per variante
     */
    public function pezziRiservati(Collection $varianti, array $confermate = []): Collection
    {
        $righe = OrdineRiga::whereIn('variante_prodotto_id', $varianti->pluck('id'))
            ->whereIn('impegno', [Impegno::Locale, Impegno::InAttesa])
            ->lockForUpdate()->get();

        [$trasferite, $locali] = $righe->partition(
            fn ($r) => $r->impegno === Impegno::InAttesa && isset($confermate[$r->id])
        );
        if ($trasferite->isNotEmpty()) {
            OrdineRiga::whereKey($trasferite->modelKeys())->update(['impegno' => Impegno::WinMino->value]);
        }

        return $locali->groupBy('variante_prodotto_id')->map->sum('quantita');
    }

    /** Annullamento, rimborso totale o eliminazione. Dopo la presa in carico fa fede WinMino. */
    public function libera(OrdineB2B $ordine): void
    {
        if ($ordine->programmato || $ordine->shopify_order_id) {
            return;
        }

        DB::transaction(function () use ($ordine) {
            $locali = $ordine->righe()->where('impegno', Impegno::Locale);
            $ids = $locali->pluck('variante_prodotto_id');
            if ($ids->isEmpty()) {
                return;
            }

            $varianti = VarianteProdotto::whereKey($ids->all())->orderBy('id')->lockForUpdate()->get();
            if (! $locali->update(['impegno' => Impegno::Liberato->value])) {
                return;
            }

            // Un calo di disponibilità ERP può avere già portato il vendibile a zero.
            // Un semplice incremento in quel caso rimetterebbe in vendita pezzi inesistenti.
            $riservati = $this->pezziRiservati($varianti);
            foreach ($varianti as $variante) {
                $variante->quantita = max(0, $variante->disponibile_winmino - $riservati->get($variante->id, 0));
                $variante->save();
            }
        });
    }
}
