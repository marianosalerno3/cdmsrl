<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\StatistichePrincipali;
use App\Models\Agente;
use App\Models\Cliente;
use App\Models\OrdineB2B;
use App\Models\Prodotto;
use App\Models\Stagione;
use App\Models\User;
use App\Models\VarianteProdotto;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LordoOrdinatoTest extends TestCase
{
    use RefreshDatabase;

    private Cliente $cliente;
    private Agente $agente;
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agente = Agente::create([
            'codice_agente' => 'A001', 'nome' => 'Agente', 'email' => 'agente@example.test',
            'password' => 'password-agente', 'listino_default' => 'standard', 'attivo' => true,
        ]);
        $this->cliente = Cliente::create([
            'ragione_sociale' => 'Boutique', 'partita_iva' => 'IT12345678901', 'email' => 'cliente@example.test',
            'password' => 'password-cliente', 'tipo' => 'b2b', 'stato_richiesta' => 'approvato',
            'attivo' => true, 'tipo_listino' => 'standard', 'agente_id' => $this->agente->id,
        ]);
    }

    private function ordine(array $over = []): OrdineB2B
    {
        return OrdineB2B::create($over + [
            'numero' => 'TEST-'.++$this->numero,
            'cliente_id' => $this->cliente->id, 'agente_id' => $this->agente->id,
            'cliente_nome' => 'Boutique', 'indirizzo_spedizione' => 'Via Roma 1',
            'metodo_pagamento' => PaymentMethod::Bonifico, 'stato' => OrderStatus::Ricevuto,
            'subtotale' => 100, 'spese_spedizione' => 10, 'iva_perc' => 22, 'iva_importo' => 24.20,
            'totale' => 134.20, 'data_ordine' => '2026-11-15',
        ]);
    }

    private function pannello(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('access'));
        $this->actingAs(User::create([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password-admin', 'is_active' => true,
        ]), 'web');
    }

    public function test_unico_lordo_comune_alle_dashboard_con_iva_spese_e_programmato(): void
    {
        $this->ordine();
        $this->ordine(['metodo_pagamento' => PaymentMethod::Stripe, 'pagato_at' => now(),
            'rimborsato_importo' => 15, 'rimborsato_at' => now()]);
        $this->ordine(['metodo_pagamento' => PaymentMethod::Stripe, 'programmato' => true,
            'iva_perc' => 0, 'iva_importo' => 0, 'spese_spedizione' => 20, 'totale' => 120]);
        $this->ordine(['metodo_pagamento' => PaymentMethod::Stripe]);
        $this->ordine(['stato' => OrderStatus::Annullato]);
        $this->ordine(['shopify_order_id' => 'shop-1']);
        $this->ordine()->delete();

        $this->actingAs($this->cliente, 'sanctum')->getJson('/api/agent/orders')->assertOk()
            ->assertJsonPath('lordo_ordinato', 388.4)->assertJsonCount(5, 'data');
        $this->pannello();
        $this->assertSame([StatistichePrincipali::class], (new Dashboard())->getVisibleWidgets());
        Livewire::test(StatistichePrincipali::class)
            ->assertSee('Lordo dell’ordinato')->assertSee('€ 388,40')->assertSee('IVA e spese di spedizione incluse')
            ->assertDontSee('Provvigioni')->assertDontSee('Shopify');
    }

    public function test_paginazione_non_limita_il_lordo_e_ogni_utente_vede_solo_i_suoi_ordini(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->ordine();
        }
        $this->ordine(['agente_id' => null, 'data_ordine' => '2025-01-02']);
        $this->ordine(['cliente_id' => null, 'totale' => 200]);
        $this->ordine(['agente_id' => null, 'cliente_id' => null]);

        $this->actingAs($this->cliente, 'sanctum')->getJson('/api/agent/orders')
            ->assertJsonPath('lordo_ordinato', 2952.4)->assertJsonCount(20, 'data');
        $this->getJson('/api/agent/orders?page=2')
            ->assertJsonPath('lordo_ordinato', 2952.4)->assertJsonCount(2, 'data');
        $this->actingAs($this->agente, 'sanctum')->getJson('/api/agent/orders')
            ->assertJsonPath('lordo_ordinato', 3018.2);
        $this->pannello();
        Livewire::test(StatistichePrincipali::class)->assertSee('€ 3.286,60');
    }

    public function test_filtri_stagione_e_date_sommano_una_sola_volta_l_ordine_intero(): void
    {
        $stagione = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        $prodotto = Prodotto::create(['codice' => 'PR', 'nome' => 'Giacca', 'stagione_id' => $stagione->id,
            'prezzo_base' => 50, 'attivo' => true]);
        $variante = VarianteProdotto::create(['prodotto_id' => $prodotto->id, 'sku' => 'TEST', 'prezzo' => 50, 'quantita' => 5]);
        $riga = ['variante_prodotto_id' => $variante->id, 'prodotto_codice' => 'PR', 'prodotto_nome' => 'Giacca',
            'quantita' => 1, 'prezzo_unitario' => 50, 'totale_riga' => 50];
        $this->ordine()->righe()->createMany([$riga, $riga]);
        $this->ordine(['data_ordine' => '2026-11-16'])->righe()->createMany([$riga, $riga]);
        $this->ordine();
        $this->actingAs($this->cliente, 'sanctum')->getJson('/api/agent/orders?season=PE27')
            ->assertJsonPath('lordo_ordinato', 268.4)->assertJsonCount(2, 'data');
        $this->getJson('/api/agent/orders?season=AI27')->assertJsonPath('lordo_ordinato', 0);
        $this->pannello();
        Livewire::test(StatistichePrincipali::class, ['filters' => [
            'stagione' => 'PE27', 'data_inizio' => '2026-11-15', 'data_fine' => '2026-11-15',
        ]])->assertSee('€ 134,20');
        Livewire::test(StatistichePrincipali::class, ['filters' => ['stagione' => 'AI27']])->assertSee('€ 0,00');
    }
}
