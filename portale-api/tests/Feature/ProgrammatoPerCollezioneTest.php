<?php

namespace Tests\Feature;

use App\Enums\Linea;
use App\Enums\ListinoTipo;
use App\Enums\RichiestaStato;
use App\Models\Agente;
use App\Models\AppConfig;
use App\Models\Cliente;
use App\Models\Collezione;
use App\Models\OrdineB2B;
use App\Models\Prodotto;
use App\Models\Stagione;
use App\Models\VarianteProdotto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Pronto o programmato si decide per collezione (stagione + linea), a mano; per le programmate
 * c'è la data di partenza. Un carrello misto diventa due ordini: il pronto con spedizione calcolata,
 * il programmato con spedizione da concordare.
 */
class ProgrammatoPerCollezioneTest extends TestCase
{
    use RefreshDatabase;

    private function variante(Stagione $s, Linea $linea, string $codice): VarianteProdotto
    {
        $p = Prodotto::create(['codice' => $codice, 'nome' => 'Abito '.$codice, 'prezzo_base' => 100, 'attivo' => true, 'stagione_id' => $s->id, 'linea' => $linea]);

        return VarianteProdotto::create(['prodotto_id' => $p->id, 'sku' => 'SKU'.$codice, 'prezzo' => 100, 'quantita' => 10]);
    }

    public function test_programmato_si_decide_per_stagione_e_linea(): void
    {
        $pe27 = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        Collezione::create(['stagione_id' => $pe27->id, 'linea' => 'CLASSE DI VALENTINA', 'programmata' => true]);
        Collezione::create(['stagione_id' => $pe27->id, 'linea' => 'CLARA G', 'programmata' => false]);

        $this->assertTrue($this->variante($pe27, Linea::ClasseDiValentina, 'A1')->prodotto->isProgrammato());
        $this->assertFalse($this->variante($pe27, Linea::ClaraG, 'A2')->prodotto->isProgrammato());
        // linea mai censita nella stagione: pronto consegna
        $this->assertFalse($this->variante($pe27, Linea::Oltretempo, 'A3')->prodotto->isProgrammato());
    }

    public function test_il_dettaglio_prodotto_espone_programmato_e_data_di_partenza(): void
    {
        $agente = Agente::create([
            'codice_agente' => 'A300', 'nome' => 'Agente', 'email' => 'ag@example.test',
            'password' => 'password-agente', 'listino_default' => ListinoTipo::Standard, 'attivo' => true,
        ]);
        $pe27 = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        Collezione::create(['stagione_id' => $pe27->id, 'linea' => 'CLASSE DI VALENTINA', 'programmata' => true, 'data_partenza' => '2027-02-15']);
        $programmato = $this->variante($pe27, Linea::ClasseDiValentina, 'B1')->prodotto;
        $pronto = $this->variante($pe27, Linea::ClaraG, 'B2')->prodotto;

        $this->actingAs($agente, 'sanctum')->getJson("/api/products/{$programmato->id}")
            ->assertOk()->assertJsonPath('data.programmata', true)->assertJsonPath('data.data_partenza', '2027-02-15');
        $this->actingAs($agente, 'sanctum')->getJson("/api/products/{$pronto->id}")
            ->assertOk()->assertJsonPath('data.programmata', false)->assertJsonPath('data.data_partenza', null);
    }

    public function test_l_elenco_prodotti_segna_i_programmati(): void
    {
        $agente = Agente::create([
            'codice_agente' => 'A301', 'nome' => 'Agente', 'email' => 'ag2@example.test',
            'password' => 'password-agente', 'listino_default' => ListinoTipo::Standard, 'attivo' => true,
        ]);
        $pe27 = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        Collezione::create(['stagione_id' => $pe27->id, 'linea' => 'CLASSE DI VALENTINA', 'programmata' => true]);
        $programmato = $this->variante($pe27, Linea::ClasseDiValentina, 'E1');
        $programmato->update(['quantita' => 0]); // senza giacenza: sul programmato non deve contare
        $this->variante($pe27, Linea::ClaraG, 'E2');

        $righe = collect($this->actingAs($agente, 'sanctum')->getJson('/api/products')->assertOk()->json('data'))->keyBy('codice');

        $this->assertTrue($righe['E1']['programmata']);
        $this->assertFalse($righe['E2']['programmata']);
    }

    public function test_un_carrello_misto_diventa_due_ordini(): void
    {
        Mail::fake();
        AppConfig::put('spedizione_pronto_fissa', 10);
        AppConfig::put('spedizione_pronto_soglia', 300);
        $pe27 = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        Collezione::create(['stagione_id' => $pe27->id, 'linea' => 'CLASSE DI VALENTINA', 'programmata' => true]);
        $programmato = $this->variante($pe27, Linea::ClasseDiValentina, 'C1');
        $pronto = $this->variante($pe27, Linea::ClaraG, 'C2');
        $cliente = Cliente::create([
            'ragione_sociale' => 'Boutique Rossi Srl', 'partita_iva' => 'IT12345678', 'email' => 'rossi@example.test',
            'password' => 'password-cliente', 'tipo' => 'b2b', 'stato_richiesta' => RichiestaStato::Approvato, 'attivo' => true,
            'tipo_listino' => ListinoTipo::Standard, 'indirizzo' => 'Via Roma 1', 'cap' => '80100', 'citta' => 'Napoli', 'provincia' => 'NA',
        ]);

        $res = $this->actingAs($cliente, 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'stripe',
            'righe' => [
                ['variante_id' => $programmato->id, 'quantita' => 2],
                ['variante_id' => $pronto->id, 'quantita' => 1],
            ],
        ])->assertCreated();

        $this->assertSame(2, OrdineB2B::count());
        $res->assertJsonCount(2, 'orders')
            ->assertJsonPath('data.programmato', false)        // `data` è il pronto, quello da pagare
            ->assertJsonPath('data.metodo_pagamento', 'stripe')
            ->assertJsonPath('data.spese_spedizione', 10);     // calcolata in automatico
        $ordineProgrammato = OrdineB2B::where('programmato', true)->firstOrFail();
        $this->assertSame(0.0, (float) $ordineProgrammato->spese_spedizione); // da concordare col commerciale
        $this->assertSame('bonifico', $ordineProgrammato->metodo_pagamento->value); // il programmato non si paga con carta a carrello
        $this->assertSame(1, $ordineProgrammato->righe()->count());
        $this->assertSame(2, $ordineProgrammato->righe()->first()->quantita);
        $this->assertNull($ordineProgrammato->righe()->first()->impegno);
        $this->assertSame(\App\Enums\Impegno::Locale, OrdineB2B::where('programmato', false)->first()->righe()->first()->impegno);
        $this->assertSame(10, $programmato->fresh()->quantita);
        $this->assertSame(9, $pronto->fresh()->quantita);
    }

    private function cliente(): Cliente
    {
        Mail::fake();

        return Cliente::create([
            'ragione_sociale' => 'Boutique Verdi Srl', 'partita_iva' => 'IT87654321', 'email' => 'verdi@example.test',
            'password' => 'password-cliente', 'tipo' => 'b2b', 'stato_richiesta' => RichiestaStato::Approvato, 'attivo' => true,
            'tipo_listino' => ListinoTipo::Standard, 'indirizzo' => 'Via Roma 2', 'cap' => '80100', 'citta' => 'Napoli', 'provincia' => 'NA',
        ]);
    }

    public function test_il_pronto_si_puo_esaurire_e_l_annullamento_ripristina_i_pezzi_una_sola_volta(): void
    {
        $pe27 = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        $pronto = $this->variante($pe27, Linea::ClaraG, 'D1');

        $res = $this->actingAs($this->cliente(), 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'bonifico', 'righe' => [['variante_id' => $pronto->id, 'quantita' => 10]],
        ])->assertCreated()->assertJsonCount(1, 'orders');

        $this->assertSame(0, $pronto->fresh()->quantita);
        $this->postJson('/api/orders', [
            'metodo_pagamento' => 'bonifico', 'righe' => [['variante_id' => $pronto->id, 'quantita' => 1]],
        ], ['X-Locale' => 'en'])->assertUnprocessable()
            ->assertJson(['errors' => ["disponibilita.$pronto->id" => ['D1 / SKUD1 — units requested: 1, available: 0.']]]);
        $this->assertSame(1, OrdineB2B::count());

        $url = '/api/orders/'.$res->json('data.id');
        $this->deleteJson($url)->assertOk();
        $this->deleteJson($url)->assertNotFound();
        $this->assertSame(10, $pronto->fresh()->quantita);
    }

    public function test_programmato_senza_giacenza_non_movimenta_il_magazzino_neanche_all_annullamento(): void
    {
        $s = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        $collezione = Collezione::create(['stagione_id' => $s->id, 'linea' => 'CLARA G', 'programmata' => true]);
        $v = $this->variante($s, Linea::ClaraG, 'P1');
        $v->update(['quantita' => 0]);

        $res = $this->actingAs($this->cliente(), 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'bonifico', 'righe' => [['variante_id' => $v->id, 'quantita' => 30]],
        ])->assertCreated()->assertJsonPath('data.programmato', true)->assertJsonPath('data.totale_pezzi', 30);
        $this->assertSame(0, $v->fresh()->quantita);

        $collezione->update(['programmata' => false]);
        $v->update(['quantita' => 4]);
        $this->deleteJson('/api/orders/'.$res->json('data.id'))->assertOk();
        $this->assertSame(4, $v->fresh()->quantita);
    }

    public function test_disponibilita_insufficiente_blocca_tutto_il_carrello_e_somma_le_righe_ripetute(): void
    {
        $s = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        Collezione::create(['stagione_id' => $s->id, 'linea' => 'CLARA G', 'programmata' => true]);
        $programmato = $this->variante($s, Linea::ClaraG, 'P2');
        $ok = $this->variante($s, Linea::ClasseDiValentina, 'D2');
        $a = $this->variante($s, Linea::ClasseDiValentina, 'D3');
        $b = $this->variante($s, Linea::ClasseDiValentina, 'D4');
        $b->update(['quantita' => 1]);
        $cliente = $this->cliente();
        Mail::fake();

        $res = $this->actingAs($cliente, 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'bonifico',
            'righe' => [
                ['variante_id' => $programmato->id, 'quantita' => 20],
                ['variante_id' => $ok->id, 'quantita' => 2],
                ['variante_id' => $a->id, 'quantita' => 6],
                ['variante_id' => $a->id, 'quantita' => 5],
                ['variante_id' => $b->id, 'quantita' => 2],
            ],
        ])->assertUnprocessable()->assertJsonCount(2, 'errors');
        $errori = $res->json('errors');
        $this->assertStringContainsString('richiesti: 11, disponibili: 10', $errori["disponibilita.$a->id"][0]);
        $this->assertStringContainsString('richiesti: 2, disponibili: 1', $errori["disponibilita.$b->id"][0]);
        $this->assertSame(0, OrdineB2B::count());
        $this->assertSame(10, $programmato->fresh()->quantita);
        $this->assertSame(10, $ok->fresh()->quantita);
        $this->assertSame(10, $a->fresh()->quantita);
        $this->assertSame(1, $b->fresh()->quantita);
        Mail::assertNothingQueued();
    }
}
