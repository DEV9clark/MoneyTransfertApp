<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Country;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TransactionListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $agentA;
    private User $agentB;
    private Country $senegal;
    private Country $mali;

    protected function setUp(): void
    {
        parent::setUp();
        $this->senegal = Country::create(['name' => 'Sénégal', 'code' => 'SN', 'currency' => 'XOF', 'phone_code' => '221']);
        $this->mali = Country::create(['name' => 'Mali', 'code' => 'ML', 'currency' => 'XOF', 'phone_code' => '223']);
        $this->admin = $this->user('admin', 'admin@test.com');
        $this->agentA = $this->user('agent', 'a@test.com');
        $this->agentB = $this->user('agent', 'b@test.com');

        $awa = Client::create(['uuid' => (string) Str::uuid(), 'name' => 'Awa Diop', 'phone' => '771112233']);
        $this->tx($this->agentA, $awa, 'REF-AAA-1', 20000, 'pending', $this->senegal, 'Moussa Fall', '2026-11-10');
        $this->tx($this->agentA, $awa, 'REF-AAA-2', 50000, 'completed', $this->mali, 'Oumar Keita', '2026-11-20');
        $this->tx($this->agentB, $awa, 'REF-BBB-1', 30000, 'cancelled', $this->senegal, 'Fatou Sarr', '2026-11-25');
    }

    private function user(string $role, string $email): User
    {
        $u = User::create(['name' => $email, 'email' => $email, 'password' => bcrypt('password'), 'role' => $role]);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'type' => 'agent', 'currency' => 'XOF', 'balance' => 0]);

        return $u;
    }

    private function tx(User $agent, Client $client, string $ref, float $amount, string $status, Country $to, string $recipient, string $date): void
    {
        $t = Transaction::create([
            'uuid' => (string) Str::uuid(), 'reference' => $ref, 'type' => 'send', 'status' => $status, 'channel' => 'agent',
            'sender_wallet_id' => $agent->wallet->id, 'created_by' => $agent->id, 'client_id' => $client->id,
            'amount' => $amount, 'fee_amount' => 1000, 'total_amount' => $amount + 1000, 'currency' => 'XOF',
            'destination_country_id' => $to->id, 'recipient_name' => $recipient, 'recipient_phone' => '700000000',
        ]);
        $t->forceFill(['created_at' => $date . ' 10:00:00'])->save();
    }

    public function test_dashboard_see_all_links_to_full_list()
    {
        $this->actingAs($this->admin);
        $this->get('/dashboard')->assertOk()->assertSee(route('transactions.index'), false);
    }

    public function test_admin_filters_transactions()
    {
        $this->actingAs($this->admin);

        $this->get('/transactions/history')->assertOk()
            ->assertSee('REF-AAA-1')->assertSee('REF-AAA-2')->assertSee('REF-BBB-1');

        $this->get('/transactions/history?status=completed')->assertOk()
            ->assertSee('REF-AAA-2')->assertDontSee('REF-AAA-1')->assertDontSee('REF-BBB-1');

        $this->get("/transactions/history?country={$this->mali->id}")->assertOk()
            ->assertSee('REF-AAA-2')->assertDontSee('REF-BBB-1');

        $this->get("/transactions/history?agent={$this->agentB->id}")->assertOk()
            ->assertSee('REF-BBB-1')->assertDontSee('REF-AAA-1');

        $this->get('/transactions/history?from=2026-11-15&to=2026-11-21')->assertOk()
            ->assertSee('REF-AAA-2')->assertDontSee('REF-AAA-1')->assertDontSee('REF-BBB-1');

        // Recherche par bénéficiaire, puis par téléphone du client
        $this->get('/transactions/history?q=Fatou')->assertOk()->assertSee('REF-BBB-1')->assertDontSee('REF-AAA-1');
        $this->get('/transactions/history?q=1112233')->assertOk()->assertSee('REF-AAA-1')->assertSee('REF-BBB-1');

        // Filtre invalide refusé proprement
        $this->get('/transactions/history?status=hack')->assertRedirect();
    }

    public function test_agent_only_sees_own_transactions_and_cannot_filter_by_agent()
    {
        $this->actingAs($this->agentA);
        $this->get('/transactions/history')->assertOk()
            ->assertSee('REF-AAA-1')->assertDontSee('REF-BBB-1');
        $this->get("/transactions/history?agent={$this->agentB->id}")->assertOk()
            ->assertDontSee('REF-BBB-1');
    }

    public function test_csv_export_uses_filters()
    {
        $this->actingAs($this->admin);
        $res = $this->get('/transactions/history/export?status=pending');
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('REF-AAA-1', $csv);
        $this->assertStringNotContainsString('REF-BBB-1', $csv);
        $this->assertStringContainsString('Moussa Fall', $csv);
    }
}
