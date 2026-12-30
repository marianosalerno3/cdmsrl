<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lingua delle risposte dell'API (messaggi di errore, testi): la SPA manda la lingua scelta dall'utente nell'header
 * X-Locale (it | en). Senza header, o con un valore sconosciuto, si risponde in italiano.
 */
class ImpostaLingua
{
    public const SUPPORTATE = ['it', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $lingua = strtolower(substr((string) $request->header('X-Locale', ''), 0, 2));

        app()->setLocale(in_array($lingua, self::SUPPORTATE, true) ? $lingua : 'it');

        return $next($request);
    }
}
