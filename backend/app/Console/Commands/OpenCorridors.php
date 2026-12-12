<?php

namespace App\Console\Commands;

use App\Models\Country;
use App\Models\Tariff;
use App\Models\TransferMode;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ouvre les corridors NISI'S Transfert : crée les pays manquants (avec NISI'S Direct)
 * et copie la grille générale actuelle dans chaque corridor qui n'a pas encore de tarifs.
 * Les pourcentages se corrigent ensuite dans Tarifs & frais.
 *
 *   php artisan tariffs:open-corridors                  les 10 corridors prévus
 *   php artisan tariffs:open-corridors --corridor=SN-ML  un corridor précis (répétable)
 *   php artisan tariffs:open-corridors --replace         écrase les grilles existantes
 */
class OpenCorridors extends Command
{
    /** Corridors demandés (code ISO d'envoi - code ISO de destination). */
    public const DEFAULT_CORRIDORS = [
        'SN-TD', 'TD-SN', 'TD-BF', 'TD-CI', 'GA-SN', 'SN-GA', 'CM-SN', 'SN-CM', 'CG-SN', 'SN-CG',
    ];

    /** Pays créés s'ils n'existent pas : code => [nom, devise, indicatif]. */
    private const COUNTRIES = [
        'SN' => ['Sénégal', 'XOF', '221'],
        'TD' => ['Tchad', 'XAF', '235'],
        'BF' => ['Burkina Faso', 'XOF', '226'],
        'CI' => ["Côte d'Ivoire", 'XOF', '225'],
        'GA' => ['Gabon', 'XAF', '241'],
        'CM' => ['Cameroun', 'XAF', '237'],
        'CG' => ['Congo', 'XAF', '242'],
    ];

    protected $signature = 'tariffs:open-corridors {--corridor=* : ex. SN-TD} {--replace : remplace les grilles existantes}';

    protected $description = 'Crée les pays manquants et ouvre les corridors en copiant la grille générale';

    public function handle(): int
    {
        $source = Tariff::corridor(null, null)->get();
        if ($source->isEmpty()) {
            $this->error("La grille générale est vide : rien à copier. Créez les tranches dans Tarifs & frais.");

            return 1;
        }

        $corridors = $this->option('corridor') ?: self::DEFAULT_CORRIDORS;
        $opened = 0;

        DB::transaction(function () use ($corridors, $source, &$opened) {
            foreach ($corridors as $corridor) {
                if (!preg_match('/^([A-Z]{2})-([A-Z]{2})$/', strtoupper($corridor), $m)) {
                    $this->warn("Corridor ignoré (format attendu SN-TD) : {$corridor}");
                    continue;
                }
                $origin = $this->country($m[1]);
                $destination = $this->country($m[2]);
                if (!$origin || !$destination) {
                    $this->warn("Pays inconnu pour {$corridor} : créez-le dans Paramètres > Pays.");
                    continue;
                }

                $existing = Tariff::corridor($origin->id, $destination->id);
                if ((clone $existing)->exists()) {
                    if (!$this->option('replace')) {
                        $this->line("  = {$origin->name} → {$destination->name} : déjà paramétré, inchangé");
                        continue;
                    }
                    (clone $existing)->delete();
                }

                foreach ($source as $row) {
                    Tariff::create(['origin_country_id' => $origin->id, 'destination_country_id' => $destination->id]
                        + $row->only(['type', 'payout_kind', 'fee_type', 'min_amount', 'max_amount', 'fee_amount', 'fee_percent']));
                }
                $opened++;
                $this->info("  + {$origin->name} → {$destination->name} : ouvert ({$source->count()} tranche(s) copiée(s))");
            }
        });

        $this->info("{$opened} corridor(s) ouvert(s). Corrigez les pourcentages dans Tarifs & frais.");

        return 0;
    }

    private function country(string $code): ?Country
    {
        $country = Country::where('code', $code)->first();
        if (!$country && isset(self::COUNTRIES[$code])) {
            [$name, $currency, $dial] = self::COUNTRIES[$code];
            $country = Country::create(['code' => $code, 'name' => $name, 'currency' => $currency, 'phone_code' => $dial, 'is_active' => true]);
            TransferMode::seedDefaults($country);
            $this->line("  (pays créé : {$name})");
        }

        return $country;
    }
}
