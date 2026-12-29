<?php

namespace App\Observers;

use App\Jobs\SyncProdottoEcommerce;
use App\Models\VarianteProdotto;
use App\Services\Channels\ChannelManager;
use Illuminate\Support\Facades\DB;

/**
 * Se "Sincronizzazione giacenze automatica" è attiva, ogni modifica di giacenza
 * propaga lo stock ai canali e-commerce (solo mode inventory).
 */
class VarianteProdottoObserver
{
    public function saved(VarianteProdotto $variante): void
    {
        if (! $variante->wasChanged('quantita')) {
            return;
        }

        if (! app(ChannelManager::class)->syncGiacenzeAutomatica()) {
            return;
        }

        // Il worker deve leggere la nuova disponibilità solo dopo il commit dell'ordine.
        $id = $variante->prodotto_id;
        DB::afterCommit(fn () => SyncProdottoEcommerce::dispatch($id, null, 'inventory'));
    }
}
