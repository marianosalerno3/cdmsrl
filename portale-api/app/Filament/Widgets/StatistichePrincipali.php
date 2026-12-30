<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\FiltraOrdiniDashboard;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatistichePrincipali extends BaseWidget
{
    use FiltraOrdiniDashboard;
    use InteractsWithPageFilters;

    protected function getColumns(): int
    {
        return 1;
    }

    protected function getStats(): array
    {
        $lordo = (float) $this->ordiniQuery()->ordinato()->sum('totale');

        return [
            Stat::make('Lordo dell’ordinato', '€ '.number_format($lordo, 2, ',', '.'))
                ->description('IVA e spese di spedizione incluse')
                ->color('success'),
        ];
    }
}
