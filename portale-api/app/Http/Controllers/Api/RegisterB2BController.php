<?php

namespace App\Http\Controllers\Api;

use App\Enums\RichiestaStato;
use App\Http\Controllers\Controller;
use App\Models\Agente;
use App\Models\Cliente;
use App\Mail\NuovaRegistrazioneB2BMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/register-b2b  (multipart/form-data)
 * Registrazione autonoma di un nuovo cliente B2B, italiano o di un altro paese, con upload documenti
 * (visura, documento identità, ecc.). Crea un Cliente in stato "in_attesa" con la password scelta:
 * non può entrare finché l'admin non lo approva dal pannello (Clienti → Approva).
 *
 * Italia: PEC o codice SDI (fatturazione elettronica) e provincia obbligatori. Altri paesi: niente PEC/SDI,
 * stato/regione facoltativo, e la partita IVA è il numero di identificazione fiscale/VAT del paese (con il prefisso, es. DE123456789).
 */
class RegisterB2BController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // senza paese si presume l'Italia (client vecchi)
        $nazione = strtoupper(trim((string) $request->input('nazione', 'IT'))) ?: 'IT';
        $italia = $nazione === 'IT';

        $data = $request->validate([
            'nazione' => ['nullable', 'string', Rule::in(config('paesi.elenco'))],
            'lingua' => ['nullable', 'string', 'in:it,en'],
            'ragione_sociale' => ['required', 'string', 'max:255'],
            'partita_iva' => ['required', 'string', 'max:30'],
            'codice_fiscale' => ['nullable', 'string', 'max:30'],
            // per la fatturazione elettronica italiana serve almeno uno tra PEC e codice destinatario SDI
            'codice_sdi' => $italia
                ? ['required_without:pec', 'nullable', 'string', 'regex:/^[A-Za-z0-9]{6,7}$/']
                : ['nullable', 'string', 'max:12'],
            'pec' => $italia ? ['required_without:codice_sdi', 'nullable', 'email'] : ['nullable', 'email'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'accetto_privacy' => ['accepted'],
            'accetto_comunicazioni' => ['accepted'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'indirizzo' => ['required', 'string', 'max:255'],
            'cap' => ['required', 'string', 'max:16'],
            'citta' => ['required', 'string', 'max:120'],
            'provincia' => $italia ? ['required', 'string', 'max:4'] : ['nullable', 'string', 'max:60'],
            'agente_codice' => ['nullable', 'string'],
            'documenti' => ['nullable', 'array', 'max:6'],
            'documenti.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:8192'],
        ], [
            'pec.required_without' => __('Inserisci la PEC oppure il Codice SDI (almeno uno dei due).'),
            'codice_sdi.required_without' => __('Inserisci il Codice SDI oppure la PEC (almeno uno dei due).'),
            'codice_sdi.regex' => __('Il Codice SDI deve essere di 6 o 7 caratteri (lettere e numeri).'),
            'pec.email' => __('La PEC non è un indirizzo email valido.'),
            'accetto_comunicazioni.accepted' => __('Per registrarti devi acconsentire alle comunicazioni commerciali (puoi annullare l\'iscrizione in qualsiasi momento).'),
            'accetto_privacy.accepted' => __('Per registrarti devi accettare l\'informativa privacy e le condizioni d\'uso del portale.'),
        ]);

        $email = mb_strtolower(trim($data['email']));
        $piva = strtoupper(preg_replace('/[\s.\-\/]+/', '', $data['partita_iva']));

        // fuori dall'Italia il numero fiscale ha formati diversi: ci basta che sia plausibile (lettere e numeri, con il prefisso del paese)
        if (! $italia && ! preg_match('/^[A-Z0-9]{4,20}$/', $piva)) {
            throw ValidationException::withMessages([
                'partita_iva' => __('Inserisci un numero di partita IVA / VAT valido (solo lettere e numeri, con il prefisso del paese, es. DE123456789).'),
            ]);
        }

        // l'email è il login: non può coincidere con un agente o con un altro cliente che ha già l'accesso
        if (Agente::where('email', $email)->exists() || Cliente::where('email', $email)->whereNotNull('password')->exists()) {
            throw ValidationException::withMessages([
                'email' => __('Questa email è già registrata. Accedi oppure usa un altro indirizzo.'),
            ]);
        }

        // un cliente già censito (anche da ERP) non si registra due volte: l'accesso lo abilita il backoffice
        if (Cliente::where('partita_iva', $piva)->exists()) {
            throw ValidationException::withMessages([
                'partita_iva' => __('Questa partita IVA è già presente nei nostri archivi. Contatta il backoffice per attivare l\'accesso.'),
            ]);
        }

        $paths = [];
        foreach ($request->file('documenti', []) as $file) {
            $paths[] = $file->store('documenti-b2b', 'public');
        }

        $agente = ! empty($data['agente_codice'])
            ? Agente::where('codice_agente', $data['agente_codice'])->first()
            : null;

        $cliente = Cliente::create([
            'agente_id' => $agente?->id,
            'tipo' => 'b2b',
            'ragione_sociale' => $data['ragione_sociale'],
            'partita_iva' => $piva,
            'codice_fiscale' => $data['codice_fiscale'] ?? null,
            'codice_sdi' => $italia && isset($data['codice_sdi']) ? strtoupper($data['codice_sdi']) : null,
            'pec' => $italia ? ($data['pec'] ?? null) : null,
            'email' => $email,
            'password' => $data['password'],
            'privacy_accettata_at' => now(),
            'privacy_versione' => config('portale.privacy_versione'),
            'consenso_comunicazioni_at' => now(),
            'telefono' => $data['telefono'] ?? null,
            'indirizzo' => $data['indirizzo'],
            'cap' => $data['cap'],
            'citta' => $data['citta'],
            'provincia' => $data['provincia'] ?? null,
            'nazione' => $nazione,
            'lingua' => $data['lingua'] ?? app()->getLocale(),
            'stato_richiesta' => RichiestaStato::InAttesa,
            'attivo' => false,
            'documenti' => $paths,
        ]);

        // avvisa il backoffice: c'è una richiesta da approvare
        if ($destinatari = array_filter(array_map('trim', explode(',', (string) config('portale.backoffice_email'))))) {
            Mail::to($destinatari)->queue(new NuovaRegistrazioneB2BMail($cliente));
        }

        return response()->json([
            'message' => __('Registrazione inviata. Potrai accedere appena verificheremo i tuoi dati.'),
            'data' => ['id' => $cliente->id],
        ], 201);
    }
}
