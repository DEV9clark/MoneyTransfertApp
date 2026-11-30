<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Wallet;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Après une transaction, chaque SMS donne le numéro de l'agent du pays concerné :
 * pays du bénéficiaire pour le code de retrait, pays de l'expéditeur pour ses confirmations.
 */
class CountryContactSmsTest extends TestCase
{
    use RefreshDatabase;

    private FakeSms $sms;
    private Country $sn;
    private Country $fr;
    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sms = new FakeSms();
        $this->app->instance(SmsService::class, $this->sms);

        $this->sn = Country::create(['name' => 'Senegal', 'code' => 'SN', 'currency' => 'XOF', 'phone_code' => '221']);
        $this->fr = Country::create(['name' => 'France', 'code' => 'FR', 'currency' => 'EUR', 'phone_code' => '33']);
        Tariff::create(['type' => 'send', 'min_amount' => 1, 'max_amount' => 100000, 'fee_amount' => 1000]);

        // Admin du Sénégal et admin de France
        User::create(['name' => 'Admin SN', 'email' => 'sn@t.com', 'password' => 'x', 'role' => 'admin', 'country_id' => $this->sn->id, 'phone_number' => '+221771112233']);
        User::create(['name' => 'Admin FR', 'email' => 'fr@t.com', 'password' => 'x', 'role' => 'admin', 'country_id' => $this->fr->id, 'phone_number' => '0033612345678']);

        $this->agent = User::create(['name' => 'Agent', 'email' => 'a@t.com', 'password' => 'x', 'role' => 'agent', 'country_id' => $this->sn->id, 'phone_number' => '+221780000000']);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $this->agent->id, 'type' => 'agent', 'currency' => 'XOF', 'balance' => 500000]);
        $this->agent = $this->agent->fresh();
    }

    private function send(int $destinationId): void
    {
        Sanctum::actingAs($this->agent);
        $this->postJson('/api/transfer', [
            'client_name' => 'Awa Diop', 'client_phone' => '771234567', 'client_country_id' => $this->sn->id,
            'amount' => 10000, 'destination_country_id' => $destinationId,
            'recipient_name' => 'Moussa', 'recipient_phone' => '612345678',
        ])->assertStatus(201);
    }

    private function messageContaining(string $needle): string
    {
        foreach ($this->sms->sent as $sms) {
            if (str_contains($sms['message'], $needle)) {
                return $sms['message'];
            }
        }
        $this->fail("Aucun SMS ne contient « {$needle} »");
    }

    public function test_withdrawal_code_gives_destination_country_admin_and_confirmation_gives_sender_country_admin()
    {
        $this->send($this->fr->id);

        $code = $this->messageContaining('Code de retrait');
        $this->assertStringContainsString("Contact NISI'S Transfert : +33 612345678", $code);

        $confirmation = $this->messageContaining('Votre envoi');
        $this->assertStringContainsString("Contact NISI'S Transfert : +221 77 111 22 33", $confirmation);
    }

    public function test_falls_back_to_an_agent_of_the_country_then_to_the_company_number()
    {
        User::where('email', 'sn@t.com')->update(['is_active' => false]);
        $this->send($this->sn->id);
        $this->assertStringContainsString('Contact NISI\'S Transfert : +221 78 000 00 00', $this->messageContaining('Code de retrait'));

        $this->sms->sent = [];
        $other = Country::create(['name' => 'Mali', 'code' => 'ML', 'currency' => 'XOF', 'phone_code' => '223']);
        config(['transfer.company.phone' => '+221 33 800 00 00']);
        $this->send($other->id);
        $this->assertStringContainsString('Contact NISI\'S Transfert : +221 33 800 00 00', $this->messageContaining('Code de retrait'));
    }

    public function test_admin_can_set_agent_country_and_phone()
    {
        $admin = User::where('email', 'sn@t.com')->first();
        Sanctum::actingAs($admin);
        $this->patchJson("/api/admin/agents/{$this->agent->id}", ['country_id' => $this->fr->id, 'phone_number' => '+33700000000'])
            ->assertOk()->assertJsonPath('country_id', $this->fr->id)->assertJsonPath('country', 'France');
    }
}
