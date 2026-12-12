<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Country;
use App\Models\Tariff;
use App\Models\Transaction;
use App\Models\TransferMode;
use App\Models\User;
use App\Models\Wallet;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tarifs par corridor : pays d'envoi → pays de destination, type envoi / retrait,
 * mode de réception (agence / mobile money). Corridor sans tarif = envoi refusé.
 */
class CorridorTariffTest extends TestCase
{
    use RefreshDatabase;

    private FakeSms $sms;
    private Country $senegal;
    private Country $chad;
    private Country $burkina;
    private User $admin;
    private User $agentSn;
    private User $agentTd;

    protected function setUp(): void
    {
        parent::setUp();
        config(['transfer.corridor_fallback' => false]);
        $this->sms = new FakeSms();
        $this->app->instance(SmsService::class, $this->sms);

        $this->senegal = Country::create(['name' => 'Sénégal', 'code' => 'SN', 'currency' => 'XOF', 'phone_code' => '221']);
        $this->chad = Country::create(['name' => 'Tchad', 'code' => 'TD', 'currency' => 'XAF', 'phone_code' => '235']);
        $this->burkina = Country::create(['name' => 'Burkina Faso', 'code' => 'BF', 'currency' => 'XOF', 'phone_code' => '226']);
        TransferMode::seedDefaults();
        // Mobile money au Tchad (ajouté par l'admin)
        TransferMode::create(['country_id' => $this->chad->id, 'code' => 'airtel', 'label' => 'Airtel Money', 'kind' => 'mobile_money',
            'provider' => 'feexpay', 'channel' => 'airtel_td', 'payout_enabled' => true, 'payin_enabled' => false]);

        $this->admin = $this->user('admin', 'admin@test.com', $this->senegal);
        $this->agentSn = $this->user('agent', 'agent.sn@test.com', $this->senegal, 500000);
        $this->agentTd = $this->user('agent', 'agent.td@test.com', $this->chad, 0);

        // Corridor Sénégal → Tchad
        $c = ['origin_country_id' => $this->senegal->id, 'destination_country_id' => $this->chad->id];
        Tariff::create($c + ['type' => 'send', 'fee_type' => 'percent', 'min_amount' => 1, 'max_amount' => 100000, 'fee_percent' => 3]);
        Tariff::create($c + ['type' => 'send', 'fee_type' => 'percent', 'min_amount' => 100001, 'max_amount' => null, 'fee_percent' => 2]);
        Tariff::create($c + ['type' => 'send', 'payout_kind' => 'mobile_money', 'fee_type' => 'percent', 'min_amount' => 1, 'max_amount' => null, 'fee_percent' => 3.5]);
        Tariff::create($c + ['type' => 'withdraw', 'payout_kind' => 'cash_pickup', 'fee_type' => 'percent', 'min_amount' => 1, 'max_amount' => null, 'fee_percent' => 1]);
        // Grille générale : ne doit plus servir
        Tariff::create(['type' => 'send', 'fee_type' => 'fixed', 'min_amount' => 1, 'max_amount' => null, 'fee_amount' => 99]);
    }

    private function user(string $role, string $email, Country $country, float $balance = 0): User
    {
        $u = User::create(['name' => $email, 'email' => $email, 'password' => bcrypt('password'), 'role' => $role, 'country_id' => $country->id]);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'type' => 'agent', 'currency' => 'XOF', 'balance' => $balance]);

        return $u;
    }

    private function send(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/bo-api/transactions', $overrides + [
            'amount' => 50000, 'destination_country_id' => $this->chad->id,
            'client_name' => 'Ibrahima Ndiaye', 'client_phone' => '775554433',
            'sender_id_type' => 'cni', 'sender_id_number' => '1234567890123',
            'recipient_name' => 'Mahamat Idriss', 'recipient_phone' => '66123456',
        ]);
    }

    public function test_agency_send_uses_corridor_grid_and_withdrawal_fee_is_deducted_at_payout()
    {
        $this->actingAs($this->agentSn);
        $this->postJson('/bo-api/transactions/calculate-fees', ['amount' => 50000, 'destination_country_id' => $this->chad->id])
            ->assertOk()->assertJson(['fee' => 1500, 'withdraw_fee' => 500, 'receive_amount' => 49500, 'total' => 51500]);

        $this->send()->assertSuccessful();
        $tx = Transaction::latest('id')->first();
        $this->assertSame($this->senegal->id, $tx->origin_country_id);
        $this->assertEquals(1500, $tx->fee_amount);          // 3 % (grille « tous modes »)
        $this->assertEquals(500, $tx->withdraw_fee);         // 1 % retrait agence
        $this->assertEquals(500000 - 51500, $this->agentSn->wallet->fresh()->balance);

        // Le bénéficiaire est prévenu du montant NET
        $toRecipient = collect($this->sms->sent)->first(fn ($m) => str_contains($m['phone'], '66123456'));
        $this->assertNotNull($toRecipient, json_encode($this->sms->sent));
        $this->assertStringContainsString('49 500', $toRecipient['message']);

        // Retrait au Tchad : l'agent remet 49 500, les 500 de frais vont en commissions
        $code = $this->sms->lastCode();
        $this->actingAs($this->agentTd);
        $this->postJson('/bo-api/transactions/withdraw', ['code' => $code, 'recipient_id_type' => 'cni', 'recipient_id_number' => '9876543210987'])
            ->assertSuccessful();
        $this->assertEquals(49500, $this->agentTd->wallet->fresh()->balance);
        $this->assertEquals(2000, Wallet::revenue('XOF')->balance);
        $this->assertSame('completed', $tx->fresh()->status);
    }

    public function test_tranches_and_mode_specific_grid()
    {
        $this->actingAs($this->agentSn);
        // 200 000 → tranche 2 %
        $this->postJson('/bo-api/transactions/calculate-fees', ['amount' => 200000, 'destination_country_id' => $this->chad->id])
            ->assertOk()->assertJson(['fee' => 4000, 'withdraw_fee' => 2000]);

        // Mobile money : grille dédiée 3,5 % et pas de frais de retrait (la grille de retrait vise l'agence)
        $airtel = TransferMode::where('code', 'airtel')->first();
        $this->postJson('/bo-api/transactions/calculate-fees', ['amount' => 200000, 'destination_country_id' => $this->chad->id, 'payout_mode_id' => $airtel->id])
            ->assertOk()->assertJson(['fee' => 7000, 'withdraw_fee' => 0, 'receive_amount' => 200000]);
    }

    public function test_closed_corridor_and_agent_without_country_are_refused()
    {
        $this->actingAs($this->agentSn);
        $this->send(['destination_country_id' => $this->burkina->id])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Les envois Sénégal → Burkina Faso ne sont pas encore ouverts.']);
        $this->assertSame(0, Transaction::count());

        $nomad = User::create(['name' => 'Sans pays', 'email' => 'nomad@test.com', 'password' => bcrypt('password'), 'role' => 'agent']);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $nomad->id, 'type' => 'agent', 'currency' => 'XOF', 'balance' => 100000]);
        $this->actingAs($nomad);
        $this->send()->assertStatus(422);
    }

    public function test_client_app_quote_and_preorder_follow_the_client_country()
    {
        Client::create(['uuid' => (string) Str::uuid(), 'name' => 'Awa Diop', 'phone' => '771112233', 'country_id' => $this->senegal->id,
            'pin_hash' => Hash::make('2468'), 'phone_verified_at' => now(), 'is_active' => true]);
        $token = $this->postJson('/api/client/login', ['country_id' => $this->senegal->id, 'phone' => '771112233', 'pin' => '2468'])->json('access_token');
        $this->app['auth']->forgetGuards();
        $h = ['Authorization' => "Bearer {$token}"];

        $this->postJson('/api/client/quote', ['amount' => 50000, 'destination_country_id' => $this->chad->id], $h)
            ->assertOk()->assertJson(['fee' => 1500, 'withdraw_fee' => 500, 'receive_amount' => 49500, 'total' => 51500]);

        $res = $this->postJson('/api/client/transfers', ['amount' => 50000, 'destination_country_id' => $this->chad->id,
            'recipient_name' => 'Mahamat', 'recipient_phone' => '66123456'], $h)->assertStatus(201);
        $res->assertJsonPath('data.withdraw_fee', 500)->assertJsonPath('data.receive_amount', 49500);

        $this->postJson('/api/client/quote', ['amount' => 50000, 'destination_country_id' => $this->burkina->id], $h)->assertStatus(422);
    }

    public function test_admin_manages_corridors_copy_and_close()
    {
        $this->actingAs($this->admin);
        $this->get('/tariffs')->assertOk()->assertSee('Sénégal → Tchad');

        // Même tranche dans un AUTRE corridor : pas de chevauchement
        $base = ['origin_country_id' => $this->senegal->id, 'destination_country_id' => $this->burkina->id, 'type' => 'send',
            'fee_type' => 'percent', 'fee_percent' => 2.5, 'min_amount' => 1, 'max_amount' => 100000];
        $this->postJson('/tariffs', $base)->assertOk();
        $this->postJson('/tariffs', ['min_amount' => 50000, 'max_amount' => 150000] + $base)->assertStatus(422);
        // Même montant mais grille mobile money : autorisé
        $this->postJson('/tariffs', ['payout_kind' => 'mobile_money'] + $base)->assertOk();
        // Corridor incomplet refusé
        $this->postJson('/tariffs', ['destination_country_id' => null] + $base)->assertStatus(422);

        // Copier Sénégal → Tchad vers Tchad → Sénégal (sens inverse)
        $this->postJson('/tariffs/copy', ['from_origin_id' => $this->senegal->id, 'from_destination_id' => $this->chad->id,
            'targets' => [['origin_id' => $this->chad->id, 'destination_id' => $this->senegal->id]]])->assertOk();
        $this->assertSame(4, Tariff::corridor($this->chad->id, $this->senegal->id)->count());

        // Fermer un corridor
        $this->postJson('/tariffs/close-corridor', ['origin_id' => $this->senegal->id, 'destination_id' => $this->burkina->id])->assertOk();
        $this->assertSame(0, Tariff::corridor($this->senegal->id, $this->burkina->id)->count());

        // Réservé à l'admin
        $this->actingAs($this->agentSn);
        $this->postJson('/tariffs/copy', ['targets' => [['origin_id' => 1, 'destination_id' => 2]]])->assertStatus(403);
    }

    public function test_open_corridors_command_creates_countries_and_copies_general_grid()
    {
        $this->artisan('tariffs:open-corridors')->assertExitCode(0);

        foreach (['GA', 'CM', 'CG', 'CI'] as $code) {
            $this->assertNotNull(Country::where('code', $code)->first(), "pays {$code} créé");
        }
        $gabon = Country::where('code', 'GA')->first();
        $this->assertTrue(TransferMode::where('country_id', $gabon->id)->where('code', 'nisis_direct')->exists());

        // Sénégal → Tchad était déjà paramétré : inchangé
        $this->assertSame(4, Tariff::corridor($this->senegal->id, $this->chad->id)->count());
        // Les 9 autres corridors reçoivent la grille générale (1 tranche)
        $this->assertSame(1, Tariff::corridor($this->chad->id, $this->burkina->id)->count());
        $this->assertSame(1, Tariff::corridor($this->senegal->id, $gabon->id)->count());
        $this->assertSame(1 + 4 + 9, Tariff::count());
    }
}
