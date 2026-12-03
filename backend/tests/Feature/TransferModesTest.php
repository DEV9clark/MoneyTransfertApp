<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Country;
use App\Models\Ledger;
use App\Models\Tariff;
use App\Models\Transaction;
use App\Models\TransferMode;
use App\Models\User;
use App\Models\Wallet;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Modes de transfert : NISI'S Direct (agence), Bictorys et FeexPay (mobile money / carte).
 * Les agrégateurs sont simulés avec Http::fake (aucun appel réel).
 */
class TransferModesTest extends TestCase
{
    use RefreshDatabase;

    private FakeSms $sms;
    private Country $senegal;
    private Country $ivoryCoast;
    private User $admin;
    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sms = new FakeSms();
        $this->app->instance(SmsService::class, $this->sms);

        config([
            'payments.bictorys' => [
                'url' => 'https://api.test.bictorys.com', 'public_key' => 'public-test', 'private_key' => 'private-test',
                'merchant_secret_code' => 'msc', 'webhook_secret' => 'whsec', 'timeout' => 5,
            ],
            'payments.feexpay.url' => null, // clé test_key_ → sandbox automatiquement
            'payments.feexpay.api_key' => 'test_key_abc',
            'payments.feexpay.shop_id' => 'shop42',
            'payments.feexpay.webhook_secret' => null,
        ]);

        $this->senegal = Country::create(['name' => 'Sénégal', 'code' => 'SN', 'currency' => 'XOF', 'phone_code' => '221']);
        $this->ivoryCoast = Country::create(['name' => "Côte d'Ivoire", 'code' => 'CI', 'currency' => 'XOF', 'phone_code' => '225']);
        TransferMode::seedDefaults();

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => bcrypt('password'), 'role' => 'admin']);
        $this->agent = User::create(['name' => 'Agent', 'email' => 'agent@test.com', 'password' => bcrypt('password'), 'role' => 'agent']);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $this->agent->id, 'type' => 'agent', 'currency' => 'XOF', 'balance' => 500000]);

        Tariff::create(['type' => 'send', 'min_amount' => 1, 'max_amount' => 1000000, 'fee_amount' => 1000]);
    }

    private function mode(Country $country, string $code): TransferMode
    {
        return TransferMode::where('country_id', $country->id)->where('code', $code)->firstOrFail();
    }

    private function clientToken(string $phone = '771112233', ?Country $country = null): string
    {
        $country = $country ?? $this->senegal;
        Client::create([
            'uuid' => (string) Str::uuid(), 'name' => 'Awa Diop', 'phone' => $phone, 'country_id' => $country->id,
            'pin_hash' => Hash::make('2468'), 'phone_verified_at' => now(), 'is_active' => true,
        ]);
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/client/login', ['country_id' => $country->id, 'phone' => $phone, 'pin' => '2468'])
            ->assertOk()->json('access_token');
    }

    private function bearer(string $token): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
    }

    public function test_modes_depend_on_the_country()
    {
        $sn = $this->getJson("/api/client/countries/{$this->senegal->id}/modes")->assertOk();
        $this->assertSame(['nisis_direct', 'wave', 'orange_money', 'free_money'], collect($sn->json('payout'))->pluck('code')->all());
        $this->assertSame(['wave', 'orange_money', 'free_money', 'card'], collect($sn->json('payin'))->pluck('code')->all());
        $this->assertSame('feexpay', collect($sn->json('payout'))->firstWhere('code', 'free_money')['provider']);

        $ci = $this->getJson("/api/client/countries/{$this->ivoryCoast->id}/modes")->assertOk();
        $this->assertContains('mtn_money', collect($ci->json('payout'))->pluck('code')->all());
        $this->assertNotContains('free_money', collect($ci->json('payout'))->pluck('code')->all());

        // Un mode désactivé disparaît de l'app
        $this->mode($this->senegal, 'wave')->update(['is_active' => false]);
        $this->assertNotContains('wave', collect($this->getJson("/api/client/countries/{$this->senegal->id}/modes")->json('payout'))->pluck('code')->all());
    }

    public function test_client_chooses_preferred_receiving_mode_and_senders_inherit_it()
    {
        // Le bénéficiaire (Moussa, Sénégal) choisit Wave sur un autre numéro
        $moussa = $this->clientToken('781234567');
        $this->patchJson('/api/client/me', ['payout_mode_id' => $this->mode($this->senegal, 'wave')->id, 'payout_account' => '77 000 11 22'], $this->bearer($moussa))
            ->assertOk()->assertJsonPath('payout_mode.code', 'wave')->assertJsonPath('payout_account', '770001122');

        // Mode d'un autre pays refusé
        $this->patchJson('/api/client/me', ['payout_mode_id' => $this->mode($this->ivoryCoast, 'mtn_money')->id], $this->bearer($moussa))
            ->assertStatus(422);

        // L'expéditeur voit la préférence, sans le numéro Wave
        $awa = $this->clientToken('771112233');
        $this->getJson("/api/client/recipient-preference?country_id={$this->senegal->id}&phone=781234567", $this->bearer($awa))
            ->assertOk()->assertJson(['has_preference' => true, 'uses_other_number' => true])
            ->assertJsonPath('payout_mode.code', 'wave')->assertJsonMissing(['payout_account' => '770001122']);

        // Envoi sans préciser de mode : la préférence du bénéficiaire s'applique
        $res = $this->postJson('/api/client/transfers', [
            'amount' => 20000, 'destination_country_id' => $this->senegal->id, 'recipient_name' => 'Moussa Fall', 'recipient_phone' => '781234567',
        ], $this->bearer($awa))->assertStatus(201)->assertJsonPath('data.payout_mode.code', 'wave');
        $tx = Transaction::where('uuid', $res->json('data.uuid'))->first();
        $this->assertSame('770001122', $tx->payout_account);
        $this->assertSame('bictorys', $tx->payout_provider);
        $this->assertSame('wave_money', $tx->payout_channel);

        // Un bénéficiaire sans compte : NISI'S Direct par défaut
        $res = $this->postJson('/api/client/transfers', [
            'amount' => 20000, 'destination_country_id' => $this->senegal->id, 'recipient_name' => 'Fatou', 'recipient_phone' => '761112233',
        ], $this->bearer($awa))->assertStatus(201);
        $this->assertSame('nisis_direct', $res->json('data.payout_mode.code'));

        // Mode explicite d'un autre pays refusé
        $this->postJson('/api/client/transfers', [
            'amount' => 20000, 'destination_country_id' => $this->senegal->id, 'recipient_name' => 'Fatou', 'recipient_phone' => '761112233',
            'payout_mode_id' => $this->mode($this->ivoryCoast, 'wave')->id,
        ], $this->bearer($awa))->assertStatus(422);
    }

    public function test_in_app_payment_then_automatic_wave_payout_with_bictorys()
    {
        Http::fake([
            'api.test.bictorys.com/pay/v1/charges*' => Http::response(['chargeId' => 'ch_1', 'link' => 'https://checkout.bictorys.com/ch_1'], 200),
            'api.test.bictorys.com/pay/v1/payouts*' => Http::response(['id' => 'po_1', 'status' => 'processing'], 200),
        ]);
        $awa = $this->clientToken();

        $uuid = $this->postJson('/api/client/transfers', [
            'amount' => 20000, 'destination_country_id' => $this->senegal->id, 'recipient_name' => 'Moussa Fall',
            'recipient_phone' => '781234567', 'payout_mode_id' => $this->mode($this->senegal, 'wave')->id,
        ], $this->bearer($awa))->assertStatus(201)->json('data.uuid');

        // 1. Paiement in-app par Wave : lien de paiement Bictorys
        $this->postJson("/api/client/transfers/{$uuid}/pay", ['payin_mode_id' => $this->mode($this->senegal, 'wave')->id], $this->bearer($awa))
            ->assertOk()->assertJsonPath('data.status', 'awaiting_payment')
            ->assertJsonPath('data.payin_status', 'pending')
            ->assertJsonPath('data.payin_url', 'https://checkout.bictorys.com/ch_1');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/pay/v1/charges?payment_type=wave_money')
            && $r->header('X-Api-Key')[0] === 'public-test' && $r['amount'] === 21000 && $r['customerObject']['phone'] === '+221771112233');

        // Webhook non authentique : refusé, rien ne bouge
        $this->postJson('/api/webhooks/payments/bictorys', ['id' => 'ch_1', 'status' => 'succeeded', 'merchantReference' => $uuid], ['X-Secret-Key' => 'faux'])
            ->assertStatus(401);
        $this->assertSame('awaiting_payment', Transaction::where('uuid', $uuid)->value('status'));

        // 2. Webhook : paiement reçu → envoi financé + versement Wave demandé automatiquement
        $this->postJson('/api/webhooks/payments/bictorys', ['id' => 'ch_1', 'status' => 'succeeded', 'merchantReference' => $uuid], ['X-Secret-Key' => 'whsec'])
            ->assertOk();
        $tx = Transaction::where('uuid', $uuid)->first();
        $this->assertSame('pending', $tx->status);
        $this->assertSame('processing', $tx->payout_status);
        $this->assertSame('po_1', $tx->payout_reference);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/pay/v1/payouts?payment_type=wave_money')
            && $r->header('X-Api-Key')[0] === 'private-test' && $r['amount'] === 20000
            && $r['merchant']['secretCode'] === 'msc' && $r['customerObject']['phone'] === '+221781234567');

        // Bénéficiaire prévenu SANS code de retrait (l'argent arrive sur Wave)
        $notice = collect($this->sms->sent)->firstWhere('phone', '+221781234567');
        $this->assertStringContainsString('Wave', $notice['message']);
        $this->assertNull($this->sms->lastCode());

        // Webhook rejoué : pas de double financement
        $this->postJson('/api/webhooks/payments/bictorys', ['id' => 'ch_1', 'status' => 'succeeded', 'merchantReference' => $uuid], ['X-Secret-Key' => 'whsec'])
            ->assertOk();
        $this->assertSame(1, Ledger::where('transaction_id', $tx->id)->where('type', 'debit')->count());

        // Pas d'annulation pendant un versement
        $this->actingAs($this->admin);
        $this->postJson("/bo-api/transactions/{$uuid}/cancel", ['reason' => 'test'])->assertStatus(422);

        // 3. Webhook du versement : envoi terminé
        $this->postJson('/api/webhooks/payments/bictorys', ['id' => 'po_1', 'status' => 'succeeded', 'merchantReference' => $uuid], ['X-Secret-Key' => 'whsec'])
            ->assertOk();
        $tx->refresh();
        $this->assertSame('completed', $tx->status);
        $this->assertSame('succeeded', $tx->payout_status);
        $this->assertNotNull($tx->payout_receipt_number);

        // Comptabilité : le compte Bictorys a encaissé 21 000 et versé 20 000 ; 1 000 de frais en commissions
        $this->assertEquals(-1000, Wallet::provider('bictorys', 'XOF')->balance);
        $this->assertEquals(1000, Wallet::revenue('XOF')->balance);
    }

    public function test_signed_bictorys_webhook_must_be_valid_and_fresh()
    {
        $body = json_encode(['id' => 'x', 'status' => 'succeeded']);
        $ts = (string) now()->getTimestampMs();

        $this->call('POST', '/api/webhooks/payments/bictorys', [], [], [], [
            'HTTP_X_SECRET_KEY' => 'whsec', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $ts . '.' . $body, 'autre'), 'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(401);

        $this->call('POST', '/api/webhooks/payments/bictorys', [], [], [], [
            'HTTP_X_SECRET_KEY' => 'whsec', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $ts . '.' . $body, 'whsec'), 'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk();
    }

    public function test_agency_send_to_free_money_is_paid_out_by_feexpay()
    {
        // FeexPay v2 : le versement part en PENDING ; le statut final se lit sur la route des versements.
        Http::fake([
            'sandbox-api.feexpay.me/api/payouts/public/free_sn' => Http::response(['reference' => 'fx_99', 'status' => 'PENDING', 'message' => 'Payout request accepted'], 200),
            'sandbox-api.feexpay.me/api/payouts/status/public/fx_99' => Http::sequence()
                ->push(['reference' => 'fx_99', 'status' => 'PENDING'], 200)
                ->push(['reference' => 'fx_99', 'status' => 'SUCCESSFUL'], 200),
        ]);
        $this->actingAs($this->agent);

        $res = $this->postJson('/bo-api/transactions', [
            'amount' => 50000, 'destination_country_id' => $this->senegal->id,
            'client_name' => 'Ibrahima Ndiaye', 'client_phone' => '775554433',
            'sender_id_type' => 'cni', 'sender_id_number' => '1234567890123',
            'recipient_name' => 'Khady Sy', 'recipient_phone' => '761234567',
            'payout_mode_id' => $this->mode($this->senegal, 'free_money')->id,
        ])->assertSuccessful();

        $tx = Transaction::latest('id')->first();
        $this->assertSame('pending', $tx->status, json_encode($res->json()));
        $this->assertSame('processing', $tx->payout_status);
        $this->assertSame('fx_99', $tx->payout_reference);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://sandbox-api.feexpay.me/api/payouts/public/free_sn'
            && $r->hasHeader('Authorization', 'Bearer test_key_abc')
            && preg_match('/^[0-9a-f-]{36}$/', $r->header('Idempotency-Key')[0] ?? '')
            && $r['shop'] === 'shop42' && $r['amount'] === 50000 && $r['phoneNumber'] === '221761234567'
            && !isset($r['network']) && $r['callback_info'] === $tx->uuid
            && strlen($r['motif']) <= 30 && preg_match('/^[A-Za-z0-9 \-]+$/', $r['motif']));

        // Tâche planifiée : 1er passage encore PENDING, 2e passage SUCCESSFUL → envoi terminé
        $tx->forceFill(['updated_at' => now()->subMinutes(2)])->save();
        $this->artisan('payments:check-payouts')->assertExitCode(0);
        $this->assertSame('processing', $tx->fresh()->payout_status);
        Transaction::whereKey($tx->id)->update(['updated_at' => now()->subMinutes(2)]);
        $this->artisan('payments:check-payouts')->assertExitCode(0);
        $this->assertSame('completed', $tx->fresh()->status);

        // Le compte FeexPay a versé 50 000 ; l'agent a encaissé 51 000 au guichet
        $this->assertEquals(50000, Wallet::provider('feexpay', 'XOF')->balance);
        $this->assertEquals(500000 - 51000, $this->agent->wallet->fresh()->balance);
    }

    public function test_congo_brazzaville_uses_feexpay_mtn()
    {
        $this->actingAs($this->admin);
        $this->postJson('/settings/countries', ['name' => 'Congo', 'code' => 'CG', 'currency' => 'XAF', 'phone_code' => '242'])->assertOk();
        $congo = Country::where('code', 'CG')->first();

        $modes = $this->getJson("/api/client/countries/{$congo->id}/modes")->assertOk();
        $this->assertSame(['nisis_direct', 'mtn_money'], collect($modes->json('payout'))->pluck('code')->all());
        $this->assertSame('feexpay', collect($modes->json('payout'))->firstWhere('code', 'mtn_money')['provider']);

        Http::fake(['sandbox-api.feexpay.me/api/payouts/public/mtn_cg' => Http::response(['reference' => 'fx_cg', 'status' => 'PENDING'], 200)]);
        $this->actingAs($this->agent);
        $this->postJson('/bo-api/transactions', [
            'amount' => 30000, 'destination_country_id' => $congo->id,
            'client_name' => 'Ibrahima Ndiaye', 'client_phone' => '775554433',
            'sender_id_type' => 'cni', 'sender_id_number' => '1234567890123',
            'recipient_name' => 'Mireille Okemba', 'recipient_phone' => '066123400',
            'payout_mode_id' => $this->mode($congo, 'mtn_money')->id,
        ])->assertSuccessful();

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/payouts/public/mtn_cg')
            && $r['phoneNumber'] === '242066123400' && $r['amount'] === 30000);
        $this->assertSame('processing', Transaction::latest('id')->first()->payout_status);
    }

    public function test_feexpay_signed_webhook_and_grouped_togo_payout()
    {
        config(['payments.feexpay.webhook_secret' => 'fxp_whsec_test']);
        $togo = Country::create(['name' => 'Togo', 'code' => 'TG', 'currency' => 'XOF', 'phone_code' => '228']);
        TransferMode::seedDefaults($togo);
        Http::fake(['sandbox-api.feexpay.me/api/payouts/public/togo' => Http::response(['reference' => 'fx_tg', 'status' => 'PENDING'], 200)]);

        $this->actingAs($this->agent);
        $this->postJson('/bo-api/transactions', [
            'amount' => 20000, 'destination_country_id' => $togo->id,
            'client_name' => 'Ibrahima Ndiaye', 'client_phone' => '775554433',
            'sender_id_type' => 'cni', 'sender_id_number' => '1234567890123',
            'recipient_name' => 'Kossi', 'recipient_phone' => '90123456',
            'payout_mode_id' => $this->mode($togo, 'tmoney')->id,
        ])->assertSuccessful();
        $tx = Transaction::latest('id')->first();
        // Togo : chemin commun "togo" + champ network
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/payouts/public/togo')
            && $r['network'] === 'TOGOCOM TG' && $r['phoneNumber'] === '22890123456');

        $body = json_encode(['reference' => 'fx_tg', 'status' => 'SUCCESSFUL', 'callback_info' => $tx->uuid, 'amount' => 20000]);
        $ts = (string) time();
        $headers = fn (string $secret) => [
            'HTTP_X_FEEXPAY_TIMESTAMP' => $ts, 'HTTP_X_FEEXPAY_DELIVERY_ID' => 'dlv-1', 'HTTP_X_FEEXPAY_EVENT' => 'payout.successful',
            'HTTP_X_FEEXPAY_SIGNATURE' => 'v1=' . hash_hmac('sha256', "{$ts}.dlv-1.{$body}", $secret), 'CONTENT_TYPE' => 'application/json',
        ];

        // Mauvaise signature : refusé
        $this->call('POST', '/api/webhooks/payments/feexpay', [], [], [], $headers('autre'), $body)->assertStatus(401);
        $this->assertSame('pending', $tx->fresh()->status);

        // Bonne signature : versement confirmé
        $this->call('POST', '/api/webhooks/payments/feexpay', [], [], [], $headers('fxp_whsec_test'), $body)->assertOk();
        $this->assertSame('completed', $tx->fresh()->status);
    }

    public function test_failed_payout_can_be_retried_or_switched_to_agency_pickup()
    {
        Http::fakeSequence('api.test.bictorys.com/*')
            ->push(['message' => 'Numéro Wave inconnu'], 422)
            ->push(['message' => 'Numéro Wave inconnu'], 422);
        $this->actingAs($this->agent);

        $this->postJson('/bo-api/transactions', [
            'amount' => 10000, 'destination_country_id' => $this->senegal->id,
            'client_name' => 'Ibrahima Ndiaye', 'client_phone' => '775554433',
            'sender_id_type' => 'cni', 'sender_id_number' => '1234567890123',
            'recipient_name' => 'Khady Sy', 'recipient_phone' => '761234567',
            'payout_mode_id' => $this->mode($this->senegal, 'wave')->id,
        ])->assertSuccessful();
        $tx = Transaction::latest('id')->first();
        $this->assertSame('pending', $tx->status);
        $this->assertSame('failed', $tx->payout_status);
        $this->assertStringContainsString('Numéro Wave inconnu', $tx->payout_error);

        // Seul l'admin agit sur les versements
        $this->postJson("/bo-api/admin/transactions/{$tx->uuid}/payout/retry")->assertStatus(403);

        $this->actingAs($this->admin);
        $this->postJson("/bo-api/admin/transactions/{$tx->uuid}/payout/retry")->assertOk()
            ->assertJsonPath('payout_status', 'failed');
        $this->assertSame(2, $tx->fresh()->payout_attempts);

        // Passage en retrait agence : NISI'S Direct + code de retrait envoyé par SMS
        $this->postJson("/bo-api/admin/transactions/{$tx->uuid}/payout/to-cash")->assertOk();
        $tx->refresh();
        $this->assertSame('nisis_direct', $tx->payoutMode->code);
        $this->assertNull($tx->payout_status);
        $code = $this->sms->lastCode();
        $this->assertNotNull($code);

        // L'agent payeur peut maintenant payer en espèces avec ce code
        $this->actingAs($this->agent);
        $this->postJson('/bo-api/transactions/withdraw', [
            'code' => $code, 'recipient_id_type' => 'cni', 'recipient_id_number' => '9876543210987',
        ])->assertSuccessful();
        $this->assertSame('completed', $tx->fresh()->status);
    }

    public function test_unconfigured_provider_tells_client_to_pay_in_agency()
    {
        config(['payments.feexpay.api_key' => null]);
        $awa = $this->clientToken();
        $uuid = $this->postJson('/api/client/transfers', [
            'amount' => 20000, 'destination_country_id' => $this->senegal->id, 'recipient_name' => 'Moussa', 'recipient_phone' => '781234567',
        ], $this->bearer($awa))->json('data.uuid');

        $this->postJson("/api/client/transfers/{$uuid}/pay", ['payin_mode_id' => $this->mode($this->senegal, 'free_money')->id], $this->bearer($awa))
            ->assertStatus(503);

        // Moyen de paiement d'un autre pays refusé
        $this->postJson("/api/client/transfers/{$uuid}/pay", ['payin_mode_id' => $this->mode($this->ivoryCoast, 'wave')->id], $this->bearer($awa))
            ->assertStatus(422);
    }

    public function test_admin_manages_modes_with_consistency_checks()
    {
        $this->actingAs($this->agent);
        $this->get('/settings/transfer-modes')->assertStatus(403);

        $this->actingAs($this->admin);
        $this->get('/settings/transfer-modes')->assertOk()->assertSee('Free Money (Mixx)')->assertSee('Bictorys');

        $base = ['country_id' => $this->ivoryCoast->id, 'code' => 'djamo', 'label' => 'Djamo', 'kind' => 'mobile_money',
            'provider' => 'bictorys', 'channel' => 'djamo', 'payout_enabled' => true, 'payin_enabled' => false];
        $this->postJson('/settings/transfer-modes', $base)->assertOk();
        $this->postJson('/settings/transfer-modes', $base)->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/settings/transfer-modes', ['channel' => null, 'code' => 'x'] + $base)->assertStatus(422)->assertJsonValidationErrors('channel');
        $this->postJson('/settings/transfer-modes', ['provider' => 'nisis', 'kind' => 'cash_pickup', 'payin_enabled' => true, 'code' => 'y'] + $base)
            ->assertStatus(422)->assertJsonValidationErrors('payin_enabled');

        // Mode utilisé : suppression refusée
        $wave = $this->mode($this->senegal, 'wave');
        Client::create(['uuid' => (string) Str::uuid(), 'name' => 'X', 'phone' => '700000000', 'country_id' => $this->senegal->id, 'payout_mode_id' => $wave->id]);
        $this->deleteJson("/settings/transfer-modes/{$wave->id}")->assertStatus(422);

        // Nouveau pays : NISI'S Direct créé automatiquement
        $this->postJson('/settings/countries', ['name' => 'Mali', 'code' => 'ML', 'currency' => 'XOF', 'phone_code' => '223'])->assertOk();
        $mali = Country::where('code', 'ML')->first();
        $this->assertSame(['nisis_direct', 'orange_money'], $mali->transferModes()->orderBy('sort_order')->pluck('code')->all());
    }
}
