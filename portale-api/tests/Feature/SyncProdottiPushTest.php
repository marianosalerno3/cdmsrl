<?php

namespace Tests\Feature;

use App\Enums\Impegno;
use App\Enums\OrderStatus;
use App\Enums\RichiestaStato;
use App\Filament\Resources\OrdineB2BResource\Pages\ListOrdiniB2B;
use App\Jobs\SyncProdottoEcommerce;
use App\Models\Cliente;
use App\Models\OrdineB2B;
use App\Models\Prodotto;
use App\Models\User;
use App\Models\VarianteProdotto;
use App\Services\Channels\ChannelManager;
use App\Services\Erp\Contracts\ErpDriver;
use App\Services\Erp\ErpManager;
use App\Services\ImpegniPronto;
use App\Services\StripeService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

/**
 * Dopo l'import orario (sync:prodotti --push) verso Shopify va solo ciò che è cambiato:
 * giacenza → push delle sole giacenze; prodotto nuovo o con dati/prezzi cambiati → push completo.
 */
class SyncProdottiPushTest extends TestCase
{
    use RefreshDatabase;

    private array $esistenza = ['ROSSO|44' => 5, 'ROSSO|46' => 3];

    private float $prezzo = 20.0;

    private array $impegnata = [];

    private ?\Closure $duranteLettura = null;

    private ?Cliente $cliente = null;

    private bool $importaTaglia46 = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['winmino.import.selezioni' => ['CG:PE27:CLARAG'], 'winmino.import.depositi' => ['DG']]);

        $driver = Mockery::mock(ErpDriver::class);
        $driver->shouldReceive('getStagioni', 'getGruppiMerceologici', 'getPacchetti', 'getColori')->andReturn([]);
        $driver->shouldReceive('getArticoli')->andReturn([
            ['CODICE' => 'ART1', 'DESCRIZIONE' => 'Abito', 'CODLINEA' => 'CG', 'CODSTAGIONE' => 'PE27'],
        ]);
        $driver->shouldReceive('getListiniPrezzi')->andReturnUsing(fn () => [
            ['CODLISTINO' => 'CLARAG', 'CODARTICOLO' => 'ART1', 'PREZZO' => $this->prezzo],
        ]);
        $driver->shouldReceive('getBarcodeTaglieColori')->andReturnUsing(fn () => array_slice([
            ['CODCOLORE' => 'ROSSO', 'TAGLIA' => '44', 'BARCODE' => '111'],
            ['CODCOLORE' => 'ROSSO', 'TAGLIA' => '46', 'BARCODE' => '222'],
        ], 0, $this->importaTaglia46 ? 2 : 1));
        $driver->shouldReceive('getGiacenze')->andReturnUsing(function () {
            if ($this->duranteLettura) {
                ($this->duranteLettura)();
            }
            $rows = [];
            foreach ($this->esistenza as $k => $q) {
                [$colore, $taglia] = explode('|', $k);
                $rows[] = ['CODDEPOSITO' => 'DG', 'CODCOLORE' => $colore, 'TAGLIA' => $taglia, 'ESISTENZA' => $q, 'IMPEGNATA' => $this->impegnata[$k] ?? 0];
            }

            return $rows;
        });

        $erp = Mockery::mock(ErpManager::class);
        $erp->shouldReceive('isConfigured')->andReturn(true);
        $erp->shouldReceive('driver')->andReturn($driver);
        $this->app->instance(ErpManager::class, $erp);

        $canali = Mockery::mock(ChannelManager::class);
        $canali->shouldReceive('enabled')->andReturn(collect(['shopify']));
        $canali->shouldReceive('syncGiacenzeAutomatica')->andReturn(true);
        $this->app->instance(ChannelManager::class, $canali);

        $this->svuotaCoda();
    }

    /** i job sono unici: senza svuotare i lock un secondo push dello stesso prodotto verrebbe scartato. */
    private function svuotaCoda(): void
    {
        Queue::fake();

        // Cache::flush() non libera i lock dello store "array": si rilasciano quelli dei job unici di ogni prodotto
        foreach (Prodotto::pluck('id') as $id) {
            foreach (['full', 'inventory'] as $mode) {
                Cache::lock('laravel_unique_job:'.SyncProdottoEcommerce::class.":{$id}:all:{$mode}")->forceRelease();
            }
        }
    }

    private function importa(): void
    {
        $this->artisan('sync:prodotti', ['--push' => true])->assertSuccessful();
    }

    private function accodati(string $mode): int
    {
        return Queue::pushed(SyncProdottoEcommerce::class, fn ($j) => $j->mode === $mode)->count();
    }

    private function ordina(int $pezzi, int $taglia46 = 0): OrdineB2B
    {
        Mail::fake();
        $this->cliente ??= Cliente::create([
            'ragione_sociale' => 'Boutique', 'partita_iva' => 'IT12345678', 'email' => 'cliente@example.test',
            'password' => 'password-cliente', 'tipo' => 'b2b', 'stato_richiesta' => RichiestaStato::Approvato,
            'attivo' => true, 'tipo_listino' => 'standard', 'indirizzo' => 'Via Roma 2',
        ]);
        $righe = [['variante_id' => $this->variante()->id, 'quantita' => $pezzi]];
        if ($taglia46) {
            $righe[] = ['variante_id' => VarianteProdotto::where('sku', '222')->firstOrFail()->id, 'quantita' => $taglia46];
        }
        $res = $this->actingAs($this->cliente, 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'bonifico',
            'righe' => $righe,
        ])->assertCreated();

        return OrdineB2B::findOrFail($res->json('data.id'));
    }

    private function variante(): VarianteProdotto
    {
        return VarianteProdotto::where('sku', '111')->firstOrFail();
    }

    public function test_gli_impegni_restano_fino_al_passaggio_a_winmino_senza_doppia_sottrazione(): void
    {
        $this->esistenza['ROSSO|44'] = 10;
        $this->importa();
        Prodotto::query()->update(['shopify_product_id' => '999']);
        $a = $this->ordina(8);
        $this->assertSame(1, $this->accodati('inventory'));
        $this->assertSame(2, $this->variante()->quantita);
        $this->travel(5)->days();
        $this->importa();
        $this->assertSame(2, $this->variante()->quantita);
        $b = $this->ordina(1);
        $this->importa();
        $this->assertSame(1, $this->variante()->quantita);
        $this->assertSame(3, VarianteProdotto::where('sku', '222')->first()->quantita);

        app(ImpegniPronto::class)->registra($a, 'IMP-123');
        $this->assertSame(1, $this->variante()->quantita);
        $this->assertSame(Impegno::InAttesa, $a->righe()->first()->impegno);
        $this->impegnata['ROSSO|44'] = 8;
        $this->importa();
        $this->importa();
        $this->assertSame(Impegno::WinMino, $a->righe()->first()->impegno);
        $this->assertSame(Impegno::Locale, $b->righe()->first()->impegno);
        $this->assertSame(2, $this->variante()->disponibile_winmino);
        $this->assertSame(1, $this->variante()->quantita);
        $this->deleteJson('/api/orders/'.$a->id)->assertOk();
        $this->assertSame(1, $this->variante()->quantita);
        $this->deleteJson('/api/orders/'.$b->id)->assertOk();
        $this->assertSame(2, $this->variante()->quantita);
        $this->importa();
        $this->assertSame(2, $this->variante()->quantita);
    }

    public function test_la_conferma_durante_una_lettura_e_un_errore_non_sbloccano_la_merce(): void
    {
        $this->importa();
        $ordine = $this->ordina(4);
        $this->duranteLettura = fn () => app(ImpegniPronto::class)->registra($ordine, 'IMP-4');
        $this->importa();
        $this->assertSame(1, $this->variante()->quantita);
        $this->duranteLettura = fn () => throw new \RuntimeException('WinMino non disponibile');
        $this->artisan('sync:prodotti')->assertFailed();
        $this->assertSame(Impegno::InAttesa, $ordine->righe()->first()->impegno);
        $this->assertSame(1, $this->variante()->quantita);
        $this->duranteLettura = null;
        $this->impegnata['ROSSO|44'] = 4;
        $this->importa();
        $this->assertSame(1, $this->variante()->quantita);
        $this->assertSame(Impegno::WinMino, $ordine->righe()->first()->impegno);
    }

    public function test_il_passaggio_a_winmino_riguarda_solo_le_varianti_importate(): void
    {
        $this->importa();
        $ordine = $this->ordina(2, 1);
        app(ImpegniPronto::class)->registra($ordine, 'IMP-5');
        $this->impegnata = ['ROSSO|44' => 2, 'ROSSO|46' => 1];
        $this->importaTaglia46 = false;
        $this->importa();
        $this->assertSame(Impegno::WinMino, $ordine->righe()->where('sku', '111')->first()->impegno);
        $this->assertSame(Impegno::InAttesa, $ordine->righe()->where('sku', '222')->first()->impegno);
        $this->assertSame(2, VarianteProdotto::where('sku', '222')->first()->quantita);

        $this->importaTaglia46 = true;
        $this->importa();
        $this->assertSame(2, $ordine->righe()->where('impegno', Impegno::WinMino)->count());
        $this->assertSame(2, VarianteProdotto::where('sku', '222')->first()->quantita);
    }

    public function test_un_ordine_arrivato_durante_la_lettura_viene_sottratto_e_la_cancellazione_lo_libera(): void
    {
        $this->importa();
        $this->duranteLettura = fn () => $this->ordina(4);
        $this->importa();
        $this->assertSame(1, $this->variante()->quantita);
        OrdineB2B::firstOrFail()->delete();
        $this->assertSame(5, $this->variante()->quantita);
    }

    public function test_annullamento_e_rimborso_rispettano_il_netto_erp_e_gli_altri_ordini(): void
    {
        $this->importa();
        $a = $this->ordina(3);
        $b = $this->ordina(2);
        $this->impegnata['ROSSO|44'] = 4;
        $this->importa();
        $this->assertSame(0, $this->variante()->quantita);
        $a->update(['stato' => OrderStatus::Annullato]);
        $a->delete();
        $this->assertSame(0, $this->variante()->quantita);
        $this->assertSame(Impegno::Liberato, $a->righe()->first()->impegno);
        $b->update(['metodo_pagamento' => 'stripe', 'pagato_at' => now()]);
        $stripe = app(StripeService::class);
        $stripe->registraRimborso($b, 1);
        $this->assertSame(0, $this->variante()->quantita);
        $stripe->registraRimborso($b, (float) $b->totale);
        $this->assertSame(1, $this->variante()->quantita);
        $this->importa();
        $this->assertSame(1, $this->variante()->quantita);
    }

    public function test_pannello_mostra_solo_gli_impegni_da_registrare_e_conferma_il_documento(): void
    {
        $this->importa();
        $ordine = $this->ordina(2);
        Filament::setCurrentPanel(Filament::getPanel('access'));
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'admin-test', 'is_active' => true]), 'web');
        Livewire::test(ListOrdiniB2B::class)
            ->filterTable('da_registrare')->assertCanSeeTableRecords([$ordine])
            ->callTableAction('registra_impegno', $ordine->id, ['documento' => 'IMP-345'])
            ->assertHasNoTableActionErrors()->assertCanNotSeeTableRecords([$ordine]);
        $this->assertSame('IMP-345', $ordine->fresh()->documento_impegno);
        $this->assertSame(3, $this->variante()->quantita);
    }

    public function test_un_prodotto_mai_inviato_non_parte_da_solo_poi_solo_le_giacenze_che_cambiano(): void
    {
        // 1° import: prodotto nuovo, mai inviato a Shopify da CDM → non si accoda niente
        $this->importa();
        Queue::assertNothingPushed();

        // cambia una giacenza: sempre niente, finché CDM non lo manda su Shopify
        $this->esistenza['ROSSO|44'] = 9;
        $this->importa();
        Queue::assertNothingPushed();

        // CDM lo invia a Shopify (simulato)
        Prodotto::where('codice', 'ART1')->update(['shopify_product_id' => '999']);
        $this->svuotaCoda();

        // 2° import senza novità: non si accoda niente
        $this->importa();
        Queue::assertNothingPushed();

        // cambia solo una giacenza: solo giacenze, non il prodotto completo
        $this->esistenza['ROSSO|44'] = 4;
        $this->importa();
        $this->assertSame(1, $this->accodati('inventory'));
        $this->assertSame(0, $this->accodati('full'));
    }

    public function test_un_cambio_di_prezzo_rimanda_il_prodotto_completo(): void
    {
        $this->importa();
        Prodotto::where('codice', 'ART1')->update(['shopify_product_id' => '999']);
        $this->svuotaCoda();

        $this->prezzo = 25.0;
        $this->importa();

        $this->assertSame(1, $this->accodati('full'));
        $this->assertSame(0, $this->accodati('inventory'));
    }

    public function test_un_prodotto_disattivato_non_viene_inviato(): void
    {
        $this->importa();
        Prodotto::where('codice', 'ART1')->update(['shopify_product_id' => '999', 'attivo' => false]);
        $this->svuotaCoda();

        $this->esistenza['ROSSO|44'] = 1;
        $this->importa();

        Queue::assertNothingPushed();
    }
}
