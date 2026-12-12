<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Édition en ligne du tableau de bord : seules les corrections de noms sont permises,
 * jamais les montants ni le statut.
 */
class TransactionInlineEditTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;
    private Transaction $transaction;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agent = User::create(['name' => 'Agent', 'email' => 'agent@test.com', 'password' => bcrypt('password'), 'role' => 'agent']);
        $wallet = Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $this->agent->id, 'type' => 'agent', 'currency' => 'XOF', 'balance' => 0]);
        $client = Client::create(['uuid' => (string) Str::uuid(), 'name' => 'Awa Dop', 'phone' => '771112233']);
        $this->transaction = Transaction::create([
            'uuid' => (string) Str::uuid(), 'reference' => 'TXN001', 'type' => 'send', 'status' => 'pending',
            'sender_wallet_id' => $wallet->id, 'created_by' => $this->agent->id, 'client_id' => $client->id,
            'amount' => 50000, 'fee_amount' => 1000, 'total_amount' => 51000, 'currency' => 'XOF',
            'recipient_name' => 'Moussa', 'recipient_phone' => '761112233',
        ]);
    }

    /** @test */
    public function it_corrects_the_client_and_recipient_names()
    {
        $this->actingAs($this->agent)
            ->patchJson("/bo-api/inline/transactions/{$this->transaction->id}", ['client.name' => 'Awa Diop'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame('Awa Diop', $this->transaction->client->fresh()->name);

        $this->patchJson("/bo-api/inline/transactions/{$this->transaction->id}", ['recipient_name' => 'Moussa Fall'])->assertOk();
        $this->assertSame('Moussa Fall', $this->transaction->fresh()->recipient_name);
    }

    /** @test */
    public function amounts_status_and_reference_cannot_be_changed()
    {
        $this->actingAs($this->agent);
        foreach (['amount' => 1, 'status' => 'completed', 'reference' => 'X', 'fee_amount' => 0] as $field => $value) {
            $this->patchJson("/bo-api/inline/transactions/{$this->transaction->id}", [$field => $value])->assertStatus(422);
        }
        $fresh = $this->transaction->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertEquals(50000, $fresh->amount);
    }

    /** @test */
    public function it_validates_the_value()
    {
        $this->actingAs($this->agent)
            ->patchJson("/bo-api/inline/transactions/{$this->transaction->id}", ['recipient_name' => ''])
            ->assertStatus(422);
    }

    /** @test */
    public function another_agent_cannot_edit_and_unknown_id_is_404()
    {
        $other = User::create(['name' => 'Autre', 'email' => 'other@test.com', 'password' => bcrypt('password'), 'role' => 'agent']);
        $this->actingAs($other)
            ->patchJson("/bo-api/inline/transactions/{$this->transaction->id}", ['recipient_name' => 'Pirate'])
            ->assertStatus(404);
        $this->patchJson('/bo-api/inline/transactions/999999', ['recipient_name' => 'X'])->assertStatus(404);
    }

    /** @test */
    public function it_requires_authentication()
    {
        $this->patchJson("/bo-api/inline/transactions/{$this->transaction->id}", ['recipient_name' => 'X'])->assertStatus(401);
    }

    /** @test */
    public function graphql_cannot_change_a_transaction_and_update_client_is_admin_only()
    {
        $this->actingAs($this->agent);
        $res = $this->postJson('/graphql', ['query' => 'mutation { updateTransaction(id: ' . $this->transaction->id . ', status: "completed") { id } }']);
        $this->assertStringContainsString('updateTransaction', $res->json('errors.0.message'));
        $this->postJson('/graphql', ['query' => 'mutation { updateClient(id: ' . $this->transaction->client_id . ', name: "X") { id } }'])
            ->assertJsonPath('errors.0.message', 'This action is unauthorized.');
        $this->assertSame('pending', $this->transaction->fresh()->status);
    }
}
