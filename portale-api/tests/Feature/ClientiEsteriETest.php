<?php

namespace Tests\Feature;

use App\Enums\ListinoTipo;
use App\Enums\RichiestaStato;
use App\Filament\Resources\ClienteResource\Pages\ListClienti;
use App\Mail\ClienteApprovatoMail;
use App\Models\Agente;
use App\Models\AppConfig;
use App\Models\Cliente;
use App\Models\OrdineB2B;
use App\Models\Prodotto;
use App\Models\User;
use App\Models\VarianteProdotto;
use App\Support\Formato;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Portale in due lingue (it/en) e clienti di altri paesi: registrazione senza PEC/SDI, IVA decisa dal backoffice,
 * tariffa estera e carta, email e PDF nella lingua del cliente.
 */
class ClientiEsteriETest extends TestCase
{
    use RefreshDatabase;

    private function registrazioneTedesca(array $over = []): array
    {
        return $over + [
            'nazione' => 'DE',
            'lingua' => 'en',
            'ragione_sociale' => 'Mode GmbH',
            'partita_iva' => 'DE 123 456 789',
            'email' => 'einkauf@mode.example.test',
            'password' => 'eine-lange-passwort',
            'password_confirmation' => 'eine-lange-passwort',
            'telefono' => '+49 711 123456',
            'accetto_privacy' => true,
            'accetto_comunicazioni' => true,
            'indirizzo' => 'Königstraße 1', 'cap' => '70173', 'citta' => 'Stuttgart',
        ];
    }

    private function clienteEstero(array $over = []): Cliente
    {
        return Cliente::create($over + [
            'ragione_sociale' => 'Mode GmbH',
            'partita_iva' => 'DE123456789',
            'email' => 'einkauf@mode.example.test',
            'password' => 'eine-lange-passwort',
            'tipo' => 'b2b',
            'stato_richiesta' => RichiestaStato::Approvato,
            'attivo' => true,
            'tipo_listino' => ListinoTipo::Standard,
            'nazione' => 'DE', 'lingua' => 'en', 'iva_perc' => 0,
            'indirizzo' => 'Königstraße 1', 'cap' => '70173', 'citta' => 'Stuttgart',
        ]);
    }

    private function variante(float $prezzo = 100.0): VarianteProdotto
    {
        $p = Prodotto::create(['codice' => 'T'.random_int(1000, 9999), 'nome' => 'Giacca test', 'prezzo_base' => $prezzo, 'attivo' => true]);

        return VarianteProdotto::create(['prodotto_id' => $p->id, 'sku' => 'SKU'.random_int(10000, 99999), 'prezzo' => $prezzo, 'quantita' => 10]);
    }

    public function test_un_cliente_tedesco_si_registra_senza_pec_sdi_e_provincia(): void
    {
        Mail::fake();

        $this->postJson('/api/register-b2b', $this->registrazioneTedesca())->assertCreated();

        $c = Cliente::where('email', 'einkauf@mode.example.test')->firstOrFail();
        $this->assertSame('DE', $c->nazione);
        $this->assertSame('en', $c->lingua);
        $this->assertSame('DE123456789', $c->partita_iva); // spazi tolti, prefisso del paese conservato
        $this->assertNull($c->pec);
        $this->assertNull($c->codice_sdi);
        $this->assertNull($c->provincia);
        $this->assertTrue($c->isEstero());
        $this->assertSame('Königstraße 1, 70173 Stuttgart, DE', $c->indirizzoCompleto());
        $this->assertSame(RichiestaStato::InAttesa, $c->stato_richiesta);
    }

    public function test_per_l_italia_pec_o_sdi_e_provincia_restano_obbligatori(): void
    {
        $this->postJson('/api/register-b2b', $this->registrazioneTedesca(['nazione' => 'IT', 'partita_iva' => '12345678901']))
            ->assertStatus(422)->assertJsonValidationErrors(['pec', 'codice_sdi', 'provincia']);

        // senza il campo paese si presume l'Italia (client vecchi)
        $dati = $this->registrazioneTedesca(['partita_iva' => '12345678901']);
        unset($dati['nazione']);
        $this->postJson('/api/register-b2b', $dati)->assertStatus(422)->assertJsonValidationErrors(['pec', 'codice_sdi', 'provincia']);
    }

    public function test_paese_inesistente_e_partita_iva_estera_implausibile_sono_rifiutati(): void
    {
        $this->postJson('/api/register-b2b', $this->registrazioneTedesca(['nazione' => 'XX']))
            ->assertStatus(422)->assertJsonValidationErrors(['nazione']);

        $this->postJson('/api/register-b2b', $this->registrazioneTedesca(['partita_iva' => '!!']))
            ->assertStatus(422)->assertJsonValidationErrors(['partita_iva']);
    }

    public function test_gli_errori_dell_api_seguono_la_lingua_dell_header(): void
    {
        $senza = $this->registrazioneTedesca();
        unset($senza['ragione_sociale']);

        $this->withHeader('X-Locale', 'en')->postJson('/api/register-b2b', $senza)
            ->assertStatus(422)->assertJsonPath('errors.ragione_sociale.0', 'The company name field is required.');

        $this->withHeader('X-Locale', 'it')->postJson('/api/register-b2b', $senza)
            ->assertStatus(422)->assertJsonPath('errors.ragione_sociale.0', 'Il campo ragione sociale è obbligatorio.');

        // lingua sconosciuta o assente: italiano
        $this->withHeader('X-Locale', 'fr')->postJson('/api/register-b2b', $senza)
            ->assertJsonPath('errors.ragione_sociale.0', 'Il campo ragione sociale è obbligatorio.');
        $this->postJson('/api/login', ['email' => 'nessuno@example.test', 'password' => 'sbagliata'])
            ->assertJsonPath('errors.email.0', 'Credenziali non valide.');
        $this->withHeader('X-Locale', 'en')->postJson('/api/login', ['email' => 'nessuno@example.test', 'password' => 'sbagliata'])
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
    }

    public function test_l_elenco_dei_paesi_e_pubblico_e_dice_quali_sono_dell_ue(): void
    {
        $r = $this->getJson('/api/countries')->assertOk()->json();

        $this->assertContains('IT', $r['countries']);
        $this->assertContains('DE', $r['countries']);
        $this->assertContains('US', $r['countries']);
        $this->assertContains('CH', $r['countries']);
        $this->assertContains('DE', $r['eu']);
        $this->assertNotContains('CH', $r['eu']);
        $this->assertCount(27, $r['eu']);
    }

    public function test_estero_solo_carta_anche_sotto_il_vecchio_minimo_e_con_carta_disattivata_per_italia(): void
    {
        Mail::fake();
        AppConfig::put('importo_minimo_ordine', 500);
        AppConfig::put('metodi_pagamento', ['bonifico']);
        $cliente = $this->clienteEstero();
        $v = $this->variante(100);
        $this->actingAs($cliente, 'sanctum')->getJson('/api/app-config')
            ->assertJsonPath('metodi_pagamento', ['stripe'])->assertJsonPath('importo_minimo_ordine', 0);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'stripe',
            'righe' => [['variante_id' => $v->id, 'quantita' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.spese_spedizione', 20)
            ->assertJsonPath('data.iva_perc', 0)
            ->assertJsonPath('data.iva_importo', 0)
            ->assertJsonPath('data.totale', 120)
            ->assertJsonPath('data.metodo_pagamento', 'stripe');

        $this->assertSame('Königstraße 1, 70173 Stuttgart, DE', OrdineB2B::firstOrFail()->indirizzo_spedizione);
    }

    public function test_estero_rifiuta_gli_altri_metodi_anche_per_agente_e_contrassegno_abilitato(): void
    {
        Mail::fake();
        AppConfig::put('metodi_pagamento', ['stripe', 'bonifico', 'rimessa', 'contrassegno']);
        $agente = Agente::create([
            'codice_agente' => 'A902', 'nome' => 'Agente', 'email' => 'ag@example.test',
            'password' => 'password-agente', 'listino_default' => ListinoTipo::Standard, 'attivo' => true,
        ]);
        $cliente = $this->clienteEstero(['agente_id' => $agente->id, 'contrassegno_abilitato' => true]);
        $v = $this->variante();
        $payload = ['cliente_id' => $cliente->id, 'righe' => [['variante_id' => $v->id, 'quantita' => 1]]];
        foreach ([$cliente, $agente] as $user) {
            $this->actingAs($user, 'sanctum');
            foreach (['bonifico', 'rimessa', 'contrassegno'] as $metodo) {
                $this->postJson('/api/orders', ['metodo_pagamento' => $metodo] + $payload)
                    ->assertUnprocessable()->assertJsonValidationErrors('metodo_pagamento');
            }
        }
        $this->assertSame(10, $v->fresh()->quantita);
        $this->assertDatabaseCount('ordini_b2b', 0);
        $this->postJson('/api/orders', ['metodo_pagamento' => 'stripe'] + $payload)
            ->assertCreated()->assertJsonPath('data.metodo_pagamento', 'stripe');
    }

    public function test_tariffe_estere_per_ordine_con_iva_e_arrotondamento(): void
    {
        Mail::fake();
        $this->actingAs($this->clienteEstero(['iva_perc' => 22]), 'sanctum');
        foreach ([[1, 20], [299.99, 20], [300, 20], [400, 20], [401, 21], [500, 25], [700.5, 36], [1000, 50]] as [$prezzo, $spese]) {
            $v = $this->variante($prezzo);
            $this->postJson('/api/orders', [
                'metodo_pagamento' => 'stripe', 'righe' => [['variante_id' => $v->id, 'quantita' => 1]],
            ])->assertCreated()->assertJsonPath('data.spese_spedizione', $spese)
                ->assertJsonPath('data.iva_importo', fn ($iva) => $iva == round(($prezzo + $spese) * .22, 2));
        }
    }

    public function test_un_cliente_italiano_resta_con_iva_standard_e_spedizione_automatica(): void
    {
        Mail::fake();
        $cliente = $this->clienteEstero(['nazione' => 'IT', 'iva_perc' => null, 'email' => 'it@example.test', 'partita_iva' => 'IT11111111111']);
        $v = $this->variante(100);

        $this->actingAs($cliente, 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'bonifico',
            'righe' => [['variante_id' => $v->id, 'quantita' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.spese_spedizione', 10)
            ->assertJsonPath('data.iva_perc', 22);
    }

    public function test_l_agente_propone_un_cliente_estero_con_paese_e_lingua(): void
    {
        $agente = Agente::create([
            'codice_agente' => 'A902', 'nome' => 'Agente', 'email' => 'ag-estero@example.test',
            'password' => 'password-agente', 'listino_default' => ListinoTipo::Standard, 'attivo' => true,
        ]);

        $this->actingAs($agente, 'sanctum')->postJson('/api/clients', [
            'ragione_sociale' => 'Test USA Inc', 'partita_iva' => '123456789', 'email' => 'usa@example.test',
            'nazione' => 'US', 'lingua' => 'en', 'provincia' => 'California',
        ])->assertCreated();

        $c = Cliente::where('email', 'usa@example.test')->firstOrFail();
        $this->assertSame('US', $c->nazione);
        $this->assertSame('en', $c->lingua);
        $this->assertSame('California', $c->provincia); // stato per esteso: oltre le 4 lettere della sigla italiana
        $this->assertSame(RichiestaStato::InAttesa, $c->stato_richiesta);

        // senza lingua o paese: italiano, Italia
        $this->actingAs($agente, 'sanctum')->postJson('/api/clients', [
            'ragione_sociale' => 'Boutique Srl', 'partita_iva' => '12345678901', 'email' => 'it-agente@example.test',
        ])->assertCreated();
        $it = Cliente::where('email', 'it-agente@example.test')->firstOrFail();
        $this->assertSame(['IT', 'it'], [$it->nazione, $it->lingua]);

        $this->actingAs($agente, 'sanctum')->postJson('/api/clients', [
            'ragione_sociale' => 'X', 'partita_iva' => '1', 'email' => 'x@example.test', 'lingua' => 'fr',
        ])->assertStatus(422)->assertJsonValidationErrors(['lingua']);
    }

    public function test_l_elenco_clienti_dell_app_espone_paese_iva_e_se_e_estero(): void
    {
        $cliente = $this->clienteEstero();

        $riga = $this->actingAs($cliente, 'sanctum')->getJson('/api/agent/customers')->assertOk()->json('data.0');

        $this->assertSame('DE', $riga['nazione']);
        $this->assertTrue($riga['estero']);
        $this->assertEquals(0, $riga['iva_perc']);
    }

    public function test_la_lingua_scelta_nel_portale_si_salva_sul_cliente(): void
    {
        $cliente = $this->clienteEstero(['lingua' => 'it']);

        $this->actingAs($cliente, 'sanctum')->putJson('/api/me/locale', ['lingua' => 'en'])->assertOk();
        $this->assertSame('en', $cliente->fresh()->lingua);

        $this->actingAs($cliente->fresh(), 'sanctum')->getJson('/api/me')
            ->assertJsonPath('user.lingua', 'en')->assertJsonPath('user.nazione', 'DE');

        $this->actingAs($cliente, 'sanctum')->putJson('/api/me/locale', ['lingua' => 'fr'])->assertStatus(422);

        // un agente non ha una lingua salvata: la richiesta è accettata e non cambia nulla
        $agente = Agente::create([
            'codice_agente' => 'A901', 'nome' => 'Agente', 'email' => 'ag-lingua@example.test',
            'password' => 'password-agente', 'listino_default' => ListinoTipo::Standard, 'attivo' => true,
        ]);
        $this->actingAs($agente, 'sanctum')->putJson('/api/me/locale', ['lingua' => 'en'])->assertOk();
    }

    public function test_l_email_di_approvazione_parte_nella_lingua_del_cliente(): void
    {
        Mail::fake();
        $cliente = $this->clienteEstero(['stato_richiesta' => RichiestaStato::InAttesa, 'attivo' => false, 'lingua' => 'en']);
        Mail::assertNotQueued(ClienteApprovatoMail::class);

        $cliente->update(['stato_richiesta' => RichiestaStato::Approvato, 'attivo' => true]);

        Mail::assertQueued(ClienteApprovatoMail::class, function (ClienteApprovatoMail $m) {
            $html = $m->render();

            return $m->locale === 'en'
                && str_contains($html, 'Welcome, Mode GmbH')
                && str_contains($html, 'Log in to the portal');
        });
    }

    public function test_pdf_e_conferma_d_ordine_nella_lingua_richiesta(): void
    {
        Mail::fake();
        $cliente = $this->clienteEstero(['iva_perc' => null, 'nazione' => 'IT']);
        $v = $this->variante(1234.5);
        $this->actingAs($cliente, 'sanctum')->postJson('/api/orders', [
            'metodo_pagamento' => 'bonifico', 'righe' => [['variante_id' => $v->id, 'quantita' => 1]],
        ])->assertCreated();
        $ordine = OrdineB2B::with('righe', 'cliente', 'agente')->firstOrFail();

        $en = Formato::inLingua('en', fn () => view('pdf.order', ['ordine' => $ordine])->render());
        $this->assertStringContainsString('Order confirmation', $en);
        $this->assertStringContainsString('€ 1,234.50', $en);
        $this->assertStringContainsString('Bank transfer', $en);

        $it = Formato::inLingua('it', fn () => view('pdf.order', ['ordine' => $ordine])->render());
        $this->assertStringContainsString(e("Conferma d'ordine"), $it); // l'apostrofo nell'HTML è scritto come entità
        $this->assertStringContainsString('€ 1.234,50', $it);
    }

    public function test_il_backoffice_deve_scegliere_l_iva_per_approvare_un_cliente_estero(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('access'));
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin-esteri@example.test', 'password' => 'password-admin', 'is_active' => true]));
        Mail::fake();

        $estero = $this->clienteEstero(['stato_richiesta' => RichiestaStato::InAttesa, 'attivo' => false, 'iva_perc' => null]);
        $italiano = $this->clienteEstero([
            'stato_richiesta' => RichiestaStato::InAttesa, 'attivo' => false, 'iva_perc' => null,
            'nazione' => 'IT', 'email' => 'it2@example.test', 'partita_iva' => 'IT22222222222',
        ]);

        // senza scegliere l'IVA il cliente estero non si approva
        Livewire::test(ListClienti::class)
            ->callTableAction('approva', $estero, [])
            ->assertHasTableActionErrors(['iva_perc' => 'required']);
        $this->assertSame(RichiestaStato::InAttesa, $estero->fresh()->stato_richiesta);

        Livewire::test(ListClienti::class)
            ->callTableAction('approva', $estero, ['iva_perc' => '0'])
            ->assertHasNoTableActionErrors();
        $estero = $estero->fresh();
        $this->assertSame(RichiestaStato::Approvato, $estero->stato_richiesta);
        $this->assertEquals(0.0, $estero->iva_perc);

        // un cliente italiano si approva come prima, senza campo IVA
        Livewire::test(ListClienti::class)
            ->callTableAction('approva', $italiano, [])
            ->assertHasNoTableActionErrors();
        $this->assertSame(RichiestaStato::Approvato, $italiano->fresh()->stato_richiesta);
        $this->assertNull($italiano->fresh()->iva_perc);
    }
}
