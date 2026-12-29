<?php

namespace Tests\Feature;

use App\Enums\Impegno;
use App\Enums\Linea;
use App\Enums\OrderStatus;
use App\Enums\RichiestaStato;
use App\Filament\Resources\OrdineB2BResource\Pages\ListOrdiniB2B;
use App\Mail\NuovoOrdineBackofficeMail;
use App\Mail\OrdineConfermaMail;
use App\Mail\PagamentoProgrammatoMail;
use App\Models\Cliente;
use App\Models\Collezione;
use App\Models\OrdineB2B;
use App\Models\Prodotto;
use App\Models\Stagione;
use App\Models\User;
use App\Models\VarianteProdotto;
use App\Services\ConfermaOrdineCliente;
use App\Services\ImpegniPronto;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

class CheckoutStripeTest extends TestCase
{
    use RefreshDatabase;

    private VarianteProdotto $pronto;
    private array $payload;
    private array $session = [];
    private int $create = 0;
    private bool $guasto = false;
    private bool $pagamentoAlLimite = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'integrations.stripe.secret' => 'sk_test_finta',
            'integrations.stripe.webhook_secret' => 'whsec_test',
            'portale.backoffice_email' => 'ufficio@example.test',
        ]);
        Mail::fake();
        $cliente = Cliente::create([
            'ragione_sociale' => 'Boutique', 'partita_iva' => 'IT12345678', 'email' => 'demo@example.test',
            'password' => 'password-cliente', 'tipo' => 'b2b', 'stato_richiesta' => RichiestaStato::Approvato,
            'attivo' => true, 'tipo_listino' => 'standard', 'indirizzo' => 'Via Roma 2',
        ]);
        $this->actingAs($cliente, 'sanctum');
        Mail::fake();
        $p = Prodotto::create(['codice' => 'P1', 'nome' => 'Pronto', 'prezzo_base' => 100, 'attivo' => true]);
        $this->pronto = VarianteProdotto::create(['prodotto_id' => $p->id, 'sku' => 'P1', 'prezzo' => 100, 'quantita' => 10]);
        $this->payload = [
            'metodo_pagamento' => 'stripe', 'invio_id' => (string) Str::uuid(),
            'righe' => [['variante_id' => $this->pronto->id, 'quantita' => 6]],
        ];

        // Usa l'SDK reale con trasporto in memoria. Nessuna chiamata a Stripe.
        $http = \Mockery::mock(ClientInterface::class);
        $http->shouldReceive('request')->andReturnUsing(function ($method, $url, $headers, $params) {
            if ($this->guasto) {
                throw new \RuntimeException('Stripe non raggiungibile');
            }
            if ($method === 'post' && str_ends_with($url, '/sessions')) {
                $this->create++;
                $this->assertStringContainsString('Idempotency-Key: b2b-checkout-'.$params['client_reference_id'], implode(' ', $headers));
                $this->session = [
                    'object' => 'checkout.session', 'id' => 'cs_test_'.$this->create, 'url' => 'https://checkout.stripe.test/session',
                    'mode' => 'payment', 'status' => 'open', 'payment_status' => 'unpaid',
                    'client_reference_id' => $params['client_reference_id'], 'metadata' => $params['metadata'],
                    'amount_total' => $params['line_items'][0]['price_data']['unit_amount'], 'currency' => 'eur',
                ];
            } elseif (str_ends_with($url, '/expire')) {
                if ($this->pagamentoAlLimite) {
                    $this->paga();

                    return ['{"error":{"type":"invalid_request_error","message":"already completed"}}', 400, []];
                }
                $this->session['status'] = 'expired';
            } else {
                $this->assertSame('get', $method);
                $this->assertStringEndsWith('/sessions/'.$this->session['id'], $url);
            }

            return [json_encode($this->session), 200, []];
        });
        ApiRequestor::setHttpClient($http);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function ordine(bool $apri = true): OrdineB2B
    {
        $id = $this->postJson('/api/orders', $this->payload)->assertCreated()->json('data.id');
        if ($apri) {
            $this->postJson("/api/orders/$id/checkout-session")->assertOk()->assertJsonPath('session_id', 'cs_test_1');
        }

        return OrdineB2B::findOrFail($id);
    }

    private function paga(): void
    {
        $this->session['status'] = 'complete';
        $this->session['payment_status'] = 'paid';
        $this->session['payment_intent'] = 'pi_test_1';
    }

    private function webhook(string $type = 'checkout.session.completed')
    {
        $payload = json_encode(['id' => 'evt_demo', 'object' => 'event', 'type' => $type, 'data' => ['object' => $this->session]]);
        $time = time();
        $signature = hash_hmac('sha256', "$time.$payload", 'whsec_test');

        return $this->call('POST', '/api/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t=$time,v1=$signature", 'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    public function test_ripresa_e_doppia_conferma_non_duplicano_ordine_stock_sessione_o_email(): void
    {
        $ordine = $this->ordine();
        $this->assertTrue($ordine->pagamento_scade_at->equalTo($ordine->created_at->copy()->addMinutes(30)));
        $this->postJson('/api/orders', $this->payload)->assertCreated()->assertJsonPath('data.id', $ordine->id);
        $this->postJson('/api/orders', ['note_agente' => 'modificato'] + $this->payload)->assertConflict();
        $this->postJson("/api/orders/$ordine->id/checkout-session")->assertOk();
        $this->deleteJson("/api/orders/$ordine->id")->assertConflict();
        $this->assertSame(1, $this->create);
        $this->assertSame(1, OrdineB2B::count());
        $this->assertSame(4, $this->pronto->fresh()->quantita);
        Mail::assertNothingQueued();
        $this->paga();
        $this->webhook()->assertOk();
        $ordine->refresh()->update(['stato' => OrderStatus::InLavorazione]);
        $this->postJson("/api/orders/$ordine->id/verify-stripe-payment", ['session_id' => 'cs_test_1'])
            ->assertOk()->assertJsonPath('paid', true);
        $this->webhook()->assertOk();
        $this->assertSame(OrderStatus::InLavorazione, $ordine->fresh()->stato);
        $this->postJson("/api/orders/$ordine->id/checkout-session")->assertConflict();
        $this->travel(31)->minutes();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertSame(4, $this->pronto->fresh()->quantita);
        Mail::assertQueued(NuovoOrdineBackofficeMail::class, 1);
        Mail::assertQueued(OrdineConfermaMail::class, 1);
    }

    public function test_sessione_importo_valuta_e_identita_devono_corrispondere(): void
    {
        $ordine = $this->ordine();
        $url = "/api/orders/$ordine->id/verify-stripe-payment";
        $this->postJson($url, ['session_id' => 'cs_altra'])->assertUnprocessable();
        $this->postJson('/api/stripe/webhook', [])->assertBadRequest();
        $this->session['status'] = 'complete';
        $this->webhook()->assertOk();
        $this->assertFalse($ordine->fresh()->isPagato());
        $this->paga();
        $valid = $this->session;
        foreach (['amount_total' => 1, 'currency' => 'usd', 'client_reference_id' => 'altro', 'metadata' => ['ordine_id' => 'altro']] as $key => $val) {
            $this->session = [$key => $val] + $valid;
            $this->postJson($url, ['session_id' => 'cs_test_1'])->assertUnprocessable();
            $this->webhook()->assertUnprocessable();
        }
        $this->assertFalse($ordine->fresh()->isPagato());
        Mail::assertNothingQueued();
    }

    private function aggiungiProgrammato(): void
    {
        $s = Stagione::create(['codice' => 'PE27', 'attiva' => true]);
        Collezione::create(['stagione_id' => $s->id, 'linea' => 'CLARA G', 'programmata' => true]);
        $p = Prodotto::create(['codice' => 'PR', 'nome' => 'Programmato', 'prezzo_base' => 100, 'attivo' => true, 'stagione_id' => $s->id, 'linea' => Linea::ClaraG]);
        $v = VarianteProdotto::create(['prodotto_id' => $p->id, 'sku' => 'PR', 'prezzo' => 100, 'quantita' => 0]);
        $this->payload['righe'][] = ['variante_id' => $v->id, 'quantita' => 2];
    }

    public function test_estero_misto_scade_solo_il_pronto_e_il_commerciale_abilita_il_saldo_una_volta(): void
    {
        $cliente = Cliente::firstOrFail();
        $cliente->update(['nazione' => 'US', 'iva_perc' => 0, 'lingua' => 'en']);
        $this->actingAs($cliente, 'sanctum');
        $this->aggiungiProgrammato();
        $pronto = $this->ordine();
        $this->assertSame(63000, $this->session['amount_total']); // 600 € di merce + 5% di spedizione
        $programmato = OrdineB2B::where('programmato', true)->sole();
        $this->getJson("/api/orders/$pronto->id")->assertJsonPath('programmato.totale', 220)
            ->assertJsonPath('programmato.metodo_pagamento', 'stripe');
        $this->assertNull($programmato->pagamento_scade_at);
        $this->assertNull($programmato->righe()->first()->impegno);
        $checkout = "/api/orders/$programmato->id/checkout-session";
        $this->postJson($checkout)->assertConflict();
        $this->assertSame(1, $this->create);
        Mail::assertQueued(NuovoOrdineBackofficeMail::class, 1);
        Mail::assertQueued(OrdineConfermaMail::class, 1);
        Mail::assertNotQueued(PagamentoProgrammatoMail::class);
        $this->travel(31)->minutes();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertSame(OrderStatus::Annullato, $pronto->fresh()->stato);
        $this->assertTrue($programmato->fresh()->puoRichiederePagamento());
        $this->assertSame(10, $this->pronto->fresh()->quantita);

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password-admin', 'is_active' => true]);
        Filament::setCurrentPanel(Filament::getPanel('access'));
        Livewire::actingAs($admin)->test(ListOrdiniB2B::class)
            ->callTableAction('cambia_stato', $programmato, ['stato' => 'spedito'])
            ->assertHasTableActionErrors(['stato']);
        $this->assertSame(OrderStatus::Ricevuto, $programmato->fresh()->stato);
        Livewire::actingAs($admin)->test(ListOrdiniB2B::class)
            ->callTableAction('richiedi_pagamento', $programmato)
            ->assertHasNoTableActionErrors();
        $this->assertTrue($programmato->fresh()->pagabileConCarta());
        try {
            app(ConfermaOrdineCliente::class)->richiediPagamento($programmato);
            $this->fail('Seconda richiesta accettata');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ordine', $e->errors());
        }
        Mail::assertQueued(PagamentoProgrammatoMail::class, 1);
        Mail::assertQueued(PagamentoProgrammatoMail::class, function ($mail) use ($programmato, $cliente) {
            $this->assertSame('en', $mail->locale);
            $this->assertStringContainsString('Pay by card', $mail->render());
            $this->assertStringContainsString('order='.$programmato->id, $mail->render());
            return $mail->hasTo($cliente->email);
        });
        $altro = $cliente->replicate();
        $altro->email = 'altro@example.test';
        $altro->partita_iva = 'DE987654321';
        $altro->save();
        $this->actingAs($altro, 'sanctum')->postJson($checkout)->assertForbidden();
        $this->actingAs($cliente, 'sanctum');
        $this->getJson('/api/agent/orders')->assertJsonPath('data.0.id', $programmato->id);
        $this->postJson($checkout)->assertOk()->assertJsonPath('session_id', 'cs_test_2');
        $this->assertSame(22000, $this->session['amount_total']);
        $this->paga();
        $this->webhook()->assertOk();
        $this->webhook()->assertOk();
        $this->assertTrue($programmato->fresh()->isPagato());
        $this->postJson($checkout)->assertConflict();
        Mail::assertQueued(OrdineConfermaMail::class, 1);
        $this->assertSame(10, $this->pronto->fresh()->quantita);
    }

    public function test_solo_programmato_estero_senza_scadenza_e_con_sessione_rinnovabile(): void
    {
        $cliente = Cliente::firstOrFail();
        $cliente->update(['nazione' => 'FR', 'iva_perc' => 22]);
        $this->payload['righe'] = [];
        $this->aggiungiProgrammato();
        $ordine = $this->ordine(false);
        $this->assertTrue($ordine->puoRichiederePagamento());
        $this->assertNull($ordine->pagamento_scade_at);
        $this->assertSame('268.40', $ordine->totale);
        $checkout = "/api/orders/$ordine->id/checkout-session";
        $this->postJson($checkout)->assertConflict();
        $this->assertSame(0, $this->create);
        $ordine->update(['stato' => OrderStatus::InLavorazione]);
        app(ConfermaOrdineCliente::class)->richiediPagamento($ordine);
        $this->postJson($checkout)->assertOk();
        $this->session['status'] = 'expired';
        $this->webhook('checkout.session.expired')->assertOk();
        $this->assertTrue($ordine->fresh()->pagabileConCarta());
        $this->postJson($checkout)->assertOk()->assertJsonPath('session_id', 'cs_test_2');
        $this->postJson($checkout)->assertOk()->assertJsonPath('session_id', 'cs_test_2');
        $this->assertSame(26840, $this->session['amount_total']);
        $this->paga();
        $this->postJson("/api/orders/$ordine->id/verify-stripe-payment", ['session_id' => 'cs_test_2'])
            ->assertOk()->assertJsonPath('paid', true);
        $this->assertSame(OrderStatus::InLavorazione, $ordine->fresh()->stato);
    }

    public function test_scadenza_libera_solo_il_pronto_anche_con_due_invii_identici(): void
    {
        $this->aggiungiProgrammato();
        $ordine = $this->ordine();
        $programmato = OrdineB2B::where('programmato', true)->firstOrFail();
        $this->postJson('/api/orders', $this->payload)->assertCreated()->assertJsonPath('orders.1.id', $programmato->id);
        $this->getJson("/api/orders/$ordine->id")->assertJsonPath('numero_programmato', $programmato->numero);
        $this->assertSame(2, OrdineB2B::count());
        $this->travel(29)->minutes();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertSame(4, $this->pronto->fresh()->quantita);
        $this->travel(1)->minute();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertSame('expired', $this->session['status']);
        $this->webhook('checkout.session.expired')->assertOk();
        $this->assertSame(OrderStatus::Annullato, $ordine->fresh()->stato);
        $this->assertSame(Impegno::Liberato, $ordine->righe()->first()->impegno);
        $this->assertSame(10, $this->pronto->fresh()->quantita);
        $this->assertSame(OrderStatus::Ricevuto, $programmato->fresh()->stato);
        $this->assertNull($programmato->pagamento_scade_at);
        Mail::assertQueued(NuovoOrdineBackofficeMail::class, 1);
        Mail::assertQueued(OrdineConfermaMail::class, 1);
    }

    public function test_timeout_e_pagamento_durante_chiusura_non_liberano_i_pezzi(): void
    {
        $ordine = $this->ordine();
        $this->travel(31)->minutes();
        $this->guasto = true;
        $this->artisan('stripe:controlla-checkout')->assertFailed();
        $this->assertSame(4, $this->pronto->fresh()->quantita);
        $this->guasto = false;
        $this->pagamentoAlLimite = true;
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertTrue($ordine->fresh()->isPagato());
        $this->assertSame(4, $this->pronto->fresh()->quantita);
    }

    public function test_senza_sessione_scade_e_non_ricrea_il_carrello(): void
    {
        $ordine = $this->ordine(false);
        $this->putJson('/api/cart', [
            'invio_id' => $this->payload['invio_id'],
            'items' => [['varianteId' => $this->pronto->id, 'quantita' => 6, 'prezzo' => 100]],
        ])->assertOk();
        $this->assertDatabaseCount('carrelli', 0);
        $this->travel(31)->minutes();
        $this->postJson("/api/orders/$ordine->id/checkout-session")->assertConflict();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertSame(10, $this->pronto->fresh()->quantita);
        $this->postJson('/api/orders', $this->payload)->assertConflict();
    }

    public function test_bonifico_senza_scadenza_e_senza_doppio_invio(): void
    {
        $this->payload['metodo_pagamento'] = 'bonifico';
        $ordine = $this->ordine(false);
        $this->ordine(false);
        $this->travel(2)->days();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertNull($ordine->pagamento_scade_at);
        $this->assertSame(1, OrdineB2B::count());
        $this->assertSame(4, $this->pronto->fresh()->quantita);
        Mail::assertQueued(NuovoOrdineBackofficeMail::class, 1);
    }

    public function test_impegno_non_registrabile_prima_dell_incasso(): void
    {
        $ordine = $this->ordine(false);
        $this->expectException(ValidationException::class);
        app(ImpegniPronto::class)->registra($ordine, 'IMP-Test');
    }

    public function test_sessione_completata_ma_in_elaborazione_non_libera_la_merce(): void
    {
        $ordine = $this->ordine();
        $this->session['status'] = 'complete';
        $this->travel(31)->minutes();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertTrue($ordine->fresh()->attendeCarta());
        $this->assertSame(4, $this->pronto->fresh()->quantita);
        Mail::assertNothingQueued();
        $this->paga();
        $this->artisan('stripe:controlla-checkout')->assertSuccessful();
        $this->assertTrue($ordine->fresh()->isPagato());
    }

    public function test_il_vecchio_client_non_duplica_un_pagamento_in_sospeso(): void
    {
        unset($this->payload['invio_id']);
        $ordine = $this->ordine(false);
        $this->travel(10)->minutes();
        $this->assertSame($ordine->id, $this->ordine(false)->id);
        $this->assertSame(4, $this->pronto->fresh()->quantita);
    }
}
