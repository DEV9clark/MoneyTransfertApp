<?php

namespace App\Services;

use App\Models\Country;
use App\Models\User;

/**
 * Numéro à communiquer aux clients d'un pays : celui paramétré sur le pays (Paramètres > Pays),
 * sinon celui de l'admin de ce pays
 * (Client->pays = Admin->pays), sinon d'un agent actif du pays, sinon le numéro de la société.
 */
class CountryContact
{
    /** @var array<int|string, ?string> */
    private array $cache = [];

    public function phoneFor(?Country $country): ?string
    {
        $key = $country ? $country->id : 'none';
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        $phone = null;
        if ($country && $country->contact_phone) {
            $phone = $this->format($country->contact_phone, $country);
        } elseif ($country) {
            foreach (['admin', 'agent'] as $role) {
                $user = User::where('country_id', $country->id)
                    ->where('role', $role)
                    ->where('is_active', true)
                    ->whereNotNull('phone_number')
                    ->where('phone_number', '!=', '')
                    ->orderBy('id')
                    ->first();
                if ($user) {
                    $phone = $this->format($user->phone_number, $country);
                    break;
                }
            }
        }

        $phone = $phone ?: (config('transfer.company.phone') ?: null);

        return $this->cache[$key] = $phone;
    }

    /** Affichage lisible : +221 77 123 45 67 */
    private function format(string $phone, Country $country): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2); // 00221... => 221...
            $phone = '+' . $digits;
        }
        $code = preg_replace('/\D/', '', (string) $country->phone_code);

        if ($code !== '' && strpos($digits, $code) === 0 && strlen($digits) > strlen($code) + 6) {
            $national = substr($digits, strlen($code));
        } elseif (strpos(trim($phone), '+') === 0 || $code === '') {
            return trim($phone);
        } else {
            $national = ltrim($digits, '0');
        }

        // Regroupement à la sénégalaise (77 123 45 67) ; numéro brut pour les autres pays.
        $grouped = ($code === '221' && strlen($national) === 9)
            ? preg_replace('/^(\d{2})(\d{3})(\d{2})(\d{2})$/', '$1 $2 $3 $4', $national)
            : $national;

        return '+' . $code . ' ' . $grouped;
    }
}
