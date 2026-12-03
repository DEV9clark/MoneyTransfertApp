<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CountryContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserProfileTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $email, array $extra = []): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('password'), 'role' => $role] + $extra);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $u->id, 'type' => 'agent', 'currency' => 'XOF', 'balance' => 0]);

        return $u;
    }

    public function test_user_updates_own_profile_and_password()
    {
        $agent = $this->user('agent', 'agent@test.com');
        $agent->createToken('mobile');
        $this->actingAs($agent);

        $this->get('/profile')->assertOk()->assertSee('agent@test.com');

        $this->putJson('/profile', ['name' => 'Fatou Ndiaye', 'phone_number' => '+221 77 555 44 33'])->assertOk();
        $this->assertSame('Fatou Ndiaye', $agent->fresh()->name);

        // Le rôle et le pays ne sont pas modifiables depuis le profil
        $this->putJson('/profile', ['name' => 'Fatou', 'role' => 'admin', 'country_id' => 1])->assertOk();
        $this->assertSame('agent', $agent->fresh()->role);

        // Mot de passe : l'actuel est exigé, la confirmation aussi
        $this->putJson('/profile/password', ['current_password' => 'wrong', 'password' => 'NouveauMdp1', 'password_confirmation' => 'NouveauMdp1'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->putJson('/profile/password', ['current_password' => 'password', 'password' => 'NouveauMdp1', 'password_confirmation' => 'autre'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->putJson('/profile/password', ['current_password' => 'password', 'password' => 'NouveauMdp1', 'password_confirmation' => 'NouveauMdp1'])
            ->assertOk();
        $this->assertTrue(Hash::check('NouveauMdp1', $agent->fresh()->password));
        $this->assertSame(0, $agent->tokens()->count()); // autres appareils déconnectés
    }

    public function test_phone_must_be_unique_between_users()
    {
        $this->user('agent', 'a1@test.com', ['phone_number' => '771112233']);
        $this->actingAs($this->user('agent', 'a2@test.com'));
        $this->putJson('/profile', ['name' => 'A2', 'phone_number' => '771112233'])
            ->assertStatus(422)->assertJsonValidationErrors('phone_number');
    }

    public function test_admin_assigns_country_and_manages_users()
    {
        $senegal = Country::create(['name' => 'Sénégal', 'code' => 'SN', 'currency' => 'XOF', 'phone_code' => '221']);
        $mali = Country::create(['name' => 'Mali', 'code' => 'ML', 'currency' => 'XOF', 'phone_code' => '223']);
        $admin = $this->user('admin', 'admin@test.com');
        $agent = $this->user('agent', 'agent@test.com');
        $this->actingAs($admin);

        $this->get('/settings/users')->assertOk()->assertSee('agent@test.com');
        $this->get('/settings/users?country=none')->assertOk()->assertSee('agent@test.com');

        // Affectation rapide d'un pays
        $this->patchJson("/bo-api/admin/agents/{$agent->id}", ['country_id' => $mali->id])->assertOk();
        $this->assertSame($mali->id, $agent->fresh()->country_id);
        $this->assertSame('Mali', $agent->fresh()->country); // champ texte historique synchronisé
        $this->get("/settings/users?country={$senegal->id}")->assertOk()->assertDontSee('agent@test.com');

        // Admin d'un pays : son téléphone devient le contact SMS du pays
        $boss = $this->user('agent', 'boss@test.com', ['phone_number' => '338001122']);
        $this->patchJson("/bo-api/admin/agents/{$boss->id}", ['role' => 'admin', 'country_id' => $senegal->id])->assertOk();
        $this->assertSame('+221 33 800 11 22', app(CountryContact::class)->phoneFor($senegal));

        // Modification complète + réinitialisation du mot de passe
        $agent->createToken('mobile');
        $this->patchJson("/bo-api/admin/agents/{$agent->id}", [
            'name' => 'Moussa', 'email' => 'moussa@test.com', 'password' => 'Provisoire1',
        ])->assertOk();
        $agent->refresh();
        $this->assertSame('moussa@test.com', $agent->email);
        $this->assertTrue(Hash::check('Provisoire1', $agent->password));
        $this->assertSame(0, $agent->tokens()->count());

        // E-mail déjà pris
        $this->patchJson("/bo-api/admin/agents/{$agent->id}", ['email' => 'admin@test.com'])
            ->assertStatus(422)->assertJsonValidationErrors('email');

        // Création avec pays
        $this->postJson('/bo-api/admin/agents', [
            'name' => 'Awa', 'email' => 'awa@test.com', 'password' => 'Bienvenue1', 'country_id' => $senegal->id, 'currency' => 'XOF',
        ])->assertStatus(201)->assertJsonPath('country_ref.code', 'SN');
    }

    public function test_admin_cannot_lock_themselves_out()
    {
        $admin = $this->user('admin', 'admin@test.com');
        $other = $this->user('admin', 'admin2@test.com');
        $this->actingAs($admin);

        $this->patchJson("/bo-api/admin/agents/{$admin->id}", ['role' => 'agent'])->assertStatus(422);
        $this->patchJson("/bo-api/admin/agents/{$admin->id}/status", ['is_active' => false])->assertStatus(422);

        // Rétrograder l'autre admin : possible tant qu'il en reste un actif
        $this->patchJson("/bo-api/admin/agents/{$other->id}", ['role' => 'agent'])->assertOk();
    }

    public function test_agent_cannot_access_user_management()
    {
        $agent = $this->user('agent', 'agent@test.com');
        $this->actingAs($agent);
        $this->get('/settings/users')->assertStatus(403);
        $this->patchJson("/bo-api/admin/agents/{$agent->id}", ['role' => 'admin'])->assertStatus(403);
    }
}
