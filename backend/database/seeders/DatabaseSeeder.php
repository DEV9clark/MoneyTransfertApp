<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->call([
            CountrySeeder::class, // avant les utilisateurs : ils sont rattachés à un pays
            AdminSeeder::class,
            TariffSeeder::class,
        ]);

        // Modes de transfert par défaut (NISI'S Direct partout, mobile money selon le pays).
        \App\Models\TransferMode::seedDefaults();

        // Corridors (copie de la grille générale : pourcentages à corriger dans Tarifs & frais).
        \Illuminate\Support\Facades\Artisan::call('tariffs:open-corridors');
    }
}
