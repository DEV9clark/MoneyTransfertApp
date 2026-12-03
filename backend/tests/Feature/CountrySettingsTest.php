<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Country;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CountrySettingsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => "$role@test.com", 'password' => bcrypt('password'), 'role' => $role]);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'currency' => 'XOF', 'balance' => 0]);

        return $u;
    }

    public function test_admin_manages_countries()
    {
        $this->actingAs($this->user('admin'));

        $this->postJson('/settings/countries', ['name' => 'Mali', 'code' => 'ml', 'currency' => 'xof', 'phone_code' => '+223', 'contact_phone' => '+223 70 00 00 00'])
            ->assertOk();
        $mali = Country::where('code', 'ML')->firstOrFail();
        $this->assertSame('XOF', $mali->currency);
        $this->assertSame('223', $mali->phone_code);
        $this->assertTrue($mali->is_active);

        // Validation : code ISO unique et au bon format, devise sur 3 lettres
        $this->postJson('/settings/countries', ['name' => 'Mali bis', 'code' => 'ML', 'currency' => 'XOF'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/settings/countries', ['name' => 'X', 'code' => 'XYZ', 'currency' => 'FCFA'])
            ->assertStatus(422)->assertJsonValidationErrors(['code', 'currency']);

        // Désactivation
        $this->putJson("/settings/countries/{$mali->id}", ['name' => 'Mali', 'code' => 'ML', 'currency' => 'XOF', 'phone_code' => '223', 'is_active' => false])
            ->assertOk();
        $this->assertFalse($mali->fresh()->is_active);
        $this->assertNull($mali->fresh()->contact_phone);

        // Page
        $this->get('/settings/countries')->assertOk()->assertSee('Mali');

        // Suppression : refusée si le pays est utilisé, acceptée sinon
        Client::create(['uuid' => (string) Str::uuid(), 'name' => 'Awa', 'phone' => '70112233', 'country_id' => $mali->id]);
        $this->deleteJson("/settings/countries/{$mali->id}")->assertStatus(422);
        $empty = Country::create(['name' => 'Togo', 'code' => 'TG', 'currency' => 'XOF', 'phone_code' => '228']);
        $this->deleteJson("/settings/countries/{$empty->id}")->assertOk();
        $this->assertDatabaseMissing('countries', ['code' => 'TG']);
    }

    public function test_agent_has_no_access_to_country_settings()
    {
        $this->actingAs($this->user('agent'));
        $this->get('/settings/countries')->assertStatus(403);
        $this->postJson('/settings/countries', ['name' => 'Mali', 'code' => 'ML', 'currency' => 'XOF'])->assertStatus(403);
    }
}
