<?php

namespace App\Filament\Pages;

use App\Models\AppConfig;
use App\Settings\IntegrationSettings;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

class ConfigurazioniSistema extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Sistema';

    protected static ?string $navigationLabel = 'Configurazioni';

    protected static ?string $title = 'Configurazioni Sistema';

    protected static string $view = 'filament.pages.configurazioni-sistema';

    public ?array $data = [];

    /** Chiavi AppConfig delle regole commerciali modificabili da questa pagina. */
    private const REGOLE = [
        'vat',
        'spedizione_pronto_fissa',
        'spedizione_pronto_soglia',
        'spedizione_pronto_perc',
        'spedizione_estero_fissa',
        'spedizione_estero_soglia',
        'spedizione_estero_perc',
        'giorni_evasione_programmati',
        'metodi_pagamento',
        'promemoria_carrello_attivo',
        'promemoria_carrello_ore',
        'sync_clienti_attivo',
    ];

    /** Moltiplicatori B2C per linea: campo del form → linea (vuoto = vale il ricarico generale). */
    private const MOLTIPLICATORI_LINEA = [
        'shopify_molt_clara_g' => 'CLARA G',
        'shopify_molt_classe' => 'CLASSE DI VALENTINA',
        'shopify_molt_oltretempo' => 'OLTRETEMPO',
    ];

    public function mount(): void
    {
        $s = app(IntegrationSettings::class);

        $this->form->fill([
            'shopify_shop_domain' => $s->shopify_shop_domain,
            'shopify_access_token' => $s->shopify_access_token,
            'stripe_key' => $s->stripe_key,
            'stripe_secret' => $s->stripe_secret,
            'stripe_webhook_secret' => $s->stripe_webhook_secret,
            'erp_driver' => $s->erp_driver,
            'erp_base_url' => $s->erp_base_url,
            'erp_username' => $s->erp_username,
            'erp_password' => $s->erp_password,
            'sync_giacenze_automatica' => $s->sync_giacenze_automatica,
            'shopify_markup_perc' => AppConfig::get('shopify_markup_perc', 0),
            'shopify_arrotondamento_centesimi' => AppConfig::get('shopify_arrotondamento_centesimi'),
            ...collect(self::MOLTIPLICATORI_LINEA)->map(fn (string $linea) => ((array) AppConfig::get('shopify_moltiplicatori_linea', []))[$linea] ?? null)->all(),
            // regole commerciali del portale B2B (valori correnti di AppConfig::payload())
            ...collect(AppConfig::payload())->only(self::REGOLE)->all(),
            'promemoria_carrello_attivo' => (bool) AppConfig::get('promemoria_carrello_attivo', true),
            'promemoria_carrello_ore' => (int) AppConfig::get('promemoria_carrello_ore', 24),
            'sync_clienti_attivo' => (bool) AppConfig::get('sync_clienti_attivo', true),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Shopify (B2C)')
                    ->description('Access Token da Shopify Admin → Apps → Develop apps')
                    ->columns(2)
                    ->schema([
                        TextInput::make('shopify_shop_domain')->label('Shop Domain')
                            ->helperText('es. mio-shop.myshopify.com — senza https://'),
                        TextInput::make('shopify_access_token')->label('Access Token')->password()->revealable(),
                        TextInput::make('shopify_molt_clara_g')->label('Clara G. — moltiplicatore')
                            ->numeric()->minValue(0.1)->step(0.01)->prefix('×')
                            ->helperText('Prezzo Shopify = listino base ingrosso × questo valore (es. 2,8). Vuoto = vale il ricarico generale qui sotto.'),
                        TextInput::make('shopify_molt_classe')->label('Classe di Valentina — moltiplicatore')
                            ->numeric()->minValue(0.1)->step(0.01)->prefix('×')
                            ->helperText('Vuoto = vale il ricarico generale.'),
                        TextInput::make('shopify_molt_oltretempo')->label('Oltretempo — moltiplicatore')
                            ->numeric()->minValue(0.1)->step(0.01)->prefix('×')
                            ->helperText('Vuoto = vale il ricarico generale.'),
                        TextInput::make('shopify_arrotondamento_centesimi')->label('Arrotondamento prezzi Shopify')
                            ->numeric()->integer()->minValue(0)->maxValue(99)->suffix('centesimi finali')
                            ->helperText('Es. 90: il prezzo sale al primo valore che finisce con ,90 (36,12 → 36,90). Vuoto = nessun arrotondamento. Vale per tutte le linee.'),
                        TextInput::make('shopify_markup_perc')->label('Ricarico B2C (%)')
                            ->numeric()->default(0)->suffix('%')
                            ->helperText('Per le linee senza moltiplicatore. Es. 100 = prezzo ×2, 300 = ×4, 0 = nessun ricarico. Vale quando un prodotto viene inviato a Shopify.')
                            ->columnSpanFull(),
                    ]),

                Section::make('Regole commerciali (Portale B2B)')
                    ->description('Valgono per gli ordini di agenti e clienti. Le collezioni (stagione + linea) "programmate" si impostano in Configurazione → Collezioni.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('vat')->label('IVA')
                            ->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                            ->helperText('Aliquota applicata a merce e spedizione.'),
                        TextInput::make('giorni_evasione_programmati')->label('Evasione ordini programmati')
                            ->numeric()->minValue(0)->integer()->suffix('giorni')->required()
                            ->helperText('Giorni indicativi per gli ordini di stagioni programmate.'),

                        TextInput::make('spedizione_pronto_fissa')->label('Pronto Italia — importo fisso')
                            ->numeric()->minValue(0)->prefix('€')->required()
                            ->helperText('Per ordini di pronto sotto la soglia.'),
                        TextInput::make('spedizione_pronto_soglia')->label('Pronto Italia — soglia')
                            ->numeric()->minValue(0)->prefix('€')->required()
                            ->helperText('Da questo totale merce in su si applica la percentuale.'),
                        TextInput::make('spedizione_pronto_perc')->label('Pronto Italia — percentuale')
                            ->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                            ->helperText('Percentuale arrotondata all’euro superiore. Per il programmato italiano la spedizione è da concordare.'),

                        TextInput::make('spedizione_estero_fissa')->label('Estero — spedizione minima')
                            ->numeric()->minValue(0)->prefix('€')->required()
                            ->helperText('Per ogni ordine, pronto e programmato separatamente.'),
                        TextInput::make('spedizione_estero_soglia')->label('Estero — soglia')
                            ->numeric()->minValue(0)->prefix('€')->required()
                            ->helperText('Totale merce per singolo ordine, IVA esclusa.'),
                        TextInput::make('spedizione_estero_perc')->label('Estero — percentuale')
                            ->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                            ->helperText('Dalla soglia inclusa, arrotondata all’euro superiore e con il minimo di spedizione.'),

                        Toggle::make('sync_clienti_attivo')->label('Import automatico clienti da WinMino')
                            ->helperText('Ogni notte (03:00) importa e aggiorna l\'anagrafica clienti. Spento, i clienti si importano solo a richiesta (sync:clienti --force).'),
                        Toggle::make('promemoria_carrello_attivo')->label('Promemoria carrelli fermi')
                            ->helperText('Email al cliente (solo se ha dato il consenso alle comunicazioni) o, se non è sul portale, all\'agente che ha caricato il carrello.'),
                        TextInput::make('promemoria_carrello_ore')->label('Promemoria dopo')
                            ->numeric()->minValue(1)->maxValue(168)->integer()->suffix('ore')->required()
                            ->helperText('Ore senza modifiche al carrello prima del promemoria. Una sola volta per carrello.'),

                        CheckboxList::make('metodi_pagamento')->label('Metodi di pagamento per i clienti italiani')
                            ->helperText('Per i clienti con sede fuori dall’Italia è prevista solo la carta tramite Stripe.')
                            ->options([
                                'stripe' => 'Carta di credito (Stripe)',
                                'bonifico' => 'Bonifico bancario',
                                'contrassegno' => 'Contrassegno (solo clienti abilitati)',
                                'rimessa' => 'Rimessa diretta',
                            ])
                            ->columns(2)->required()->minItems(1)
                            ->columnSpanFull(),
                    ]),

                Section::make('Stripe (Pagamenti B2B)')
                    ->columns(2)
                    ->schema([
                        TextInput::make('stripe_key')->label('Publishable Key'),
                        TextInput::make('stripe_secret')->label('Secret Key')->password()->revealable(),
                        TextInput::make('stripe_webhook_secret')->label('Webhook Secret')->password()->revealable(),
                    ]),

                Section::make('ERP (WinMino)')
                    ->description('Webservice DataSnap. Vedi docs/winmino-integration.md.')
                    ->columns(2)
                    ->schema([
                        \Filament\Forms\Components\Select::make('erp_driver')->label('Driver')
                            ->options(['null' => 'Nessuno', 'winmino' => 'WinMino'])
                            ->default('null'),
                        TextInput::make('erp_base_url')->label('Base URL')
                            ->helperText('es. http://1.2.3.4:8080 — senza slash finale'),
                        TextInput::make('erp_username')->label('Username'),
                        TextInput::make('erp_password')->label('Password')->password()->revealable(),
                    ]),

                Section::make('Impostazioni Generali')
                    ->schema([
                        Toggle::make('sync_giacenze_automatica')
                            ->label('Sincronizzazione giacenze automatica')
                            ->helperText('Se attivo, ogni modifica giacenza viene propagata a Shopify.'),
                    ]),
            ])
            ->statePath('data');
    }

    public function salva(): void
    {
        $s = app(IntegrationSettings::class);
        $state = $this->form->getState();

        foreach ($state as $key => $value) {
            if (property_exists($s, $key)) {
                $s->{$key} = $value;
            }
        }
        $s->save();

        AppConfig::put('shopify_markup_perc', (float) ($state['shopify_markup_perc'] ?? 0));
        $arrotondamento = $state['shopify_arrotondamento_centesimi'] ?? null;
        AppConfig::put('shopify_arrotondamento_centesimi', is_numeric($arrotondamento) ? (int) $arrotondamento : null);
        AppConfig::put('shopify_moltiplicatori_linea', collect(self::MOLTIPLICATORI_LINEA)
            ->map(fn (string $linea, string $campo) => (float) ($state[$campo] ?? 0))
            ->filter(fn (float $v) => $v > 0)
            ->mapWithKeys(fn (float $v, string $campo) => [self::MOLTIPLICATORI_LINEA[$campo] => $v])
            ->all());

        foreach (self::REGOLE as $chiave) {
            if (! array_key_exists($chiave, $state)) {
                continue;
            }
            $valore = $state[$chiave];
            AppConfig::put($chiave, match ($chiave) {
                'metodi_pagamento' => array_values((array) $valore),
                'promemoria_carrello_attivo', 'sync_clienti_attivo' => (bool) $valore,
                default => (float) $valore,
            });
        }

        Notification::make()->success()->title('Configurazioni salvate')->send();
    }

    public function testShopify(): void
    {
        $s = $this->form->getState();

        try {
            $resp = Http::withHeaders(['X-Shopify-Access-Token' => $s['shopify_access_token'] ?? ''])
                ->acceptJson()
                ->timeout(10)
                ->get('https://'.($s['shopify_shop_domain'] ?? '').'/admin/api/2025-01/shop.json');

            $resp->successful()
                ? Notification::make()->success()->title('Shopify: connessione OK')->send()
                : Notification::make()->danger()->title('Shopify: errore '.$resp->status())->send();
        } catch (\Throwable $e) {
            Notification::make()->danger()->title('Shopify: '.$e->getMessage())->send();
        }
    }

    public function testErp(): void
    {
        // salva prima, così ErpManager legge i valori correnti
        $this->salva();

        try {
            $driver = app(\App\Services\Erp\ErpManager::class)->driver();
            $ok = $driver->test();
            $ok
                ? Notification::make()->success()->title('ERP: connessione OK')->send()
                : Notification::make()->danger()->title('ERP: connessione fallita')->body($driver->lastError() ?: 'Verifica base URL, credenziali e raggiungibilità del server.')->send();
        } catch (\Throwable $e) {
            Notification::make()->danger()->title('ERP: '.$e->getMessage())->send();
        }
    }

    /** Importa/aggiorna prodotti, varianti, prezzi e giacenze da WinMino (solo le selezioni configurate). */
    public function importaDaWinmino(): void
    {
        Artisan::queue('sync:prodotti');
        Notification::make()->success()->title('Importazione da WinMino in coda')
            ->body('Prodotti, prezzi e giacenze delle linee/stagioni configurate. Richiede qualche minuto.')
            ->send();
    }

    /** Invia a Shopify le sole giacenze dei prodotti già presenti sul portale (non importa nulla da WinMino). */
    public function inviaGiacenzeShopify(): void
    {
        Artisan::queue('sync:giacenze');
        Notification::make()->success()->title('Invio giacenze a Shopify in coda')->send();
    }

    /** Invia a Shopify anagrafica completa: nome, prezzo (con ricarico B2C), varianti, immagini, giacenze. */
    public function inviaCatalogoCompletoShopify(): void
    {
        Artisan::queue('sync:giacenze', ['--full' => true]);
        Notification::make()->success()->title('Invio catalogo completo a Shopify in coda')
            ->body('Prezzo con ricarico, immagini e giacenze per tutti i prodotti attivi. Può richiedere diversi minuti.')
            ->send();
    }

    public function sincronizzaClienti(): void
    {
        Artisan::queue('sync:clienti');
        Notification::make()->success()->title('Sincronizzazione clienti in coda')->send();
    }
}
