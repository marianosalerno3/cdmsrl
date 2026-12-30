<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Importi e date nel formato della lingua corrente (email e PDF destinati al cliente): it → 1.234,50 / 31/12/2026, en → 1,234.50 / 31/12/2026. */
class Formato
{
    public static function eur(float|int|string|null $valore, int $decimali = 2): string
    {
        $n = (float) $valore;

        return app()->getLocale() === 'en'
            ? '€ '.number_format($n, $decimali, '.', ',')
            : '€ '.number_format($n, $decimali, ',', '.');
    }

    public static function data(?CarbonInterface $data): string
    {
        return $data?->format('d/m/Y') ?? '—';
    }

    /** Esegue $callback con la lingua indicata e poi ripristina quella di prima (PDF e testi fuori da una richiesta/email). */
    public static function inLingua(string $lingua, callable $callback): mixed
    {
        $prima = app()->getLocale();
        app()->setLocale($lingua);

        try {
            return $callback();
        } finally {
            app()->setLocale($prima);
        }
    }
}
