<?php

namespace Tests\Feature;

use App\Exceptions\TransferException;
use App\Models\Tariff;
use App\Models\User;
use App\Models\Wallet;
use App\Services\TariffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TariffModesTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_and_percent_tranches_are_computed()
    {
        Tariff::create(['type' => 'send', 'min_amount' => 1, 'max_amount' => 50000, 'fee_amount' => 500]);
        Tariff::create(['type' => 'send', 'fee_type' => 'percent', 'min_amount' => 50001, 'max_amount' => 1000000, 'fee_amount' => 0, 'fee_percent' => 2.5]);

        $svc = app(TariffService::class);
        $this->assertSame(500.0, $svc->calculateFee(20000));          // valeur fixe
        $this->assertSame(2500.0, $svc->calculateFee(100000));        // 2,5 %
        $this->assertSame(1251.0, $svc->calculateFee(50050));         // 1251,25 arrondi à l'unité (XOF)

        $this->expectException(TransferException::class);            // au-delà du plafond
        $svc->calculateFee(2000000);
    }

    public function test_single_open_percent_tranche_covers_all_amounts()
    {
        Tariff::create(['type' => 'send', 'fee_type' => 'percent', 'min_amount' => 1, 'max_amount' => null, 'fee_percent' => 1]);
        $this->assertSame(15000.0, app(TariffService::class)->calculateFee(1500000));
    }

    public function test_admin_creates_both_modes_with_validation()
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => bcrypt('password'), 'role' => 'admin']);
        Wallet::create(['uuid' => (string) Str::uuid(), 'user_id' => $admin->id, 'currency' => 'XOF', 'balance' => 0]);
        $this->actingAs($admin);

        // Valeur fixe (sans fee_type : compatibilité)
        $this->postJson('/tariffs', ['type' => 'send', 'min_amount' => 1, 'max_amount' => 10000, 'fee_amount' => 300])->assertOk();
        // Pourcentage : le pourcentage est obligatoire
        $this->postJson('/tariffs', ['type' => 'send', 'fee_type' => 'percent', 'min_amount' => 10001, 'max_amount' => 500000])
            ->assertStatus(422)->assertJsonValidationErrors('fee_percent');
        $this->postJson('/tariffs', ['type' => 'send', 'fee_type' => 'percent', 'min_amount' => 10001, 'max_amount' => 500000, 'fee_percent' => 150])
            ->assertStatus(422)->assertJsonValidationErrors('fee_percent');
        $this->postJson('/tariffs', ['type' => 'send', 'fee_type' => 'percent', 'min_amount' => 10001, 'max_amount' => 500000, 'fee_percent' => 2, 'fee_amount' => 999])
            ->assertOk();

        $percent = Tariff::where('fee_type', 'percent')->first();
        $this->assertSame(2.0, $percent->fee_percent);
        $this->assertSame(0.0, $percent->fee_amount);   // la valeur fixe est ignorée en mode %
        $this->assertSame(300.0, Tariff::where('fee_type', 'fixed')->first()->fee_amount);

        // Passage d'une tranche % en valeur fixe : le pourcentage est effacé
        $this->putJson("/tariffs/{$percent->id}", ['type' => 'send', 'fee_type' => 'fixed', 'min_amount' => 10001, 'max_amount' => 500000, 'fee_amount' => 1500])->assertOk();
        $this->assertNull($percent->fresh()->fee_percent);

        $this->get('/tariffs')->assertOk()->assertSee('1 500 XOF');
    }
}
