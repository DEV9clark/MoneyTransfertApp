<?php

namespace App\Services;

use App\Exceptions\TransferException;
use App\Models\Country;
use App\Models\Tariff;
use Illuminate\Database\Eloquent\Builder;

class TariffService
{
    /**
     * Frais d'un envoi sur un corridor (pays d'envoi → pays de destination).
     *
     *  - fee          : frais d'envoi, payés par l'expéditeur en plus du montant ;
     *  - withdraw_fee : frais de retrait (facultatifs), déduits du montant reçu par le bénéficiaire.
     *
     * Pour chaque type (envoi / retrait), on prend la grille propre au mode de réception
     * (retrait agence ou mobile money) si elle existe, sinon la grille « tous modes » du corridor.
     * Corridor sans grille d'envoi = corridor fermé : l'envoi est refusé.
     *
     * @return array{fee: float, withdraw_fee: float, receive_amount: float}
     * @throws TransferException
     */
    public function corridorFees(?Country $origin, Country $destination, float $amount, ?string $payoutKind = null): array
    {
        if (!$origin) {
            if (config('transfer.corridor_fallback')) {
                $fee = $this->calculateFee($amount, 'send');

                return ['fee' => $fee, 'withdraw_fee' => 0.0, 'receive_amount' => round($amount, 2)];
            }
            throw new TransferException("Pays d'envoi inconnu : le compte n'est affecté à aucun pays.");
        }

        $send = $this->grid($origin->id, $destination->id, 'send', $payoutKind);
        if (!$send) {
            if (config('transfer.corridor_fallback') && Tariff::corridor(null, null)->where('type', 'send')->exists()) {
                $send = Tariff::corridor(null, null)->where('type', 'send');
            } else {
                throw new TransferException("Les envois {$origin->name} → {$destination->name} ne sont pas encore ouverts.");
            }
        }

        $fee = $this->feeFromGrid($send, $amount, true);
        $withdrawGrid = $this->grid($origin->id, $destination->id, 'withdraw', $payoutKind);
        $withdrawFee = $withdrawGrid ? $this->feeFromGrid($withdrawGrid, $amount, false) : 0.0;

        if ($withdrawFee >= $amount) {
            throw new TransferException('Montant trop faible : les frais de retrait dépassent le montant envoyé.');
        }

        return [
            'fee' => $fee,
            'withdraw_fee' => $withdrawFee,
            'receive_amount' => round($amount - $withdrawFee, 2),
        ];
    }

    /** Le corridor a-t-il une grille d'envoi (donc est-il ouvert) ? */
    public function corridorIsOpen(int $originId, int $destinationId): bool
    {
        return Tariff::corridor($originId, $destinationId)->where('type', 'send')->exists();
    }

    /**
     * Grille applicable : celle du mode de réception si elle existe, sinon « tous modes ».
     */
    private function grid(int $originId, int $destinationId, string $type, ?string $payoutKind): ?Builder
    {
        $base = fn () => Tariff::corridor($originId, $destinationId)->where('type', $type);

        if ($payoutKind && (clone $base())->where('payout_kind', $payoutKind)->exists()) {
            return $base()->where('payout_kind', $payoutKind);
        }
        if ((clone $base())->whereNull('payout_kind')->exists()) {
            return $base()->whereNull('payout_kind');
        }

        return null;
    }

    /** @throws TransferException */
    private function feeFromGrid(Builder $grid, float $amount, bool $strict): float
    {
        $tariff = (clone $grid)->where('min_amount', '<=', $amount)->orderByDesc('min_amount')->first();

        if (!$tariff) {
            if (!$strict) {
                return 0.0; // retrait : pas de tranche pour ce montant → pas de frais
            }
            throw new TransferException('Montant inférieur au minimum autorisé pour ce corridor.');
        }

        if ($tariff->max_amount !== null && $amount > $tariff->max_amount
            && !(clone $grid)->where('min_amount', '>', $amount)->exists()) {
            if (!$strict) {
                return 0.0;
            }
            throw new TransferException(
                'Montant supérieur au plafond de ce corridor (' . number_format($tariff->max_amount, 0, ',', ' ') . ').'
            );
        }

        return round($tariff->computeFee($amount), (int) config('transfer.fee_decimals', 0));
    }

    /**
     * Ancienne grille générale (tarifs sans corridor). Plus utilisée pour les envois, sauf en secours
     * si transfer.corridor_fallback est activé (tests, transition).
     *
     * On retient la tranche dont le minimum est le plus élevé tout en restant <= montant.
     * Un montant qui tombe "entre" deux tranches (ex. 5000,50 entre 0-5000 et 5001-10000)
     * prend donc la tranche inférieure. Au-delà de la dernière tranche plafonnée,
     * l'envoi est refusé au lieu d'être gratuit.
     *
     * Chaque tranche est soit en valeur fixe (fee_amount), soit en pourcentage
     * du montant (fee_percent).
     *
     * @throws TransferException
     */
    public function calculateFee(float $amount, string $type = 'send'): float
    {
        $tariffs = Tariff::corridor(null, null)->where('type', $type);

        if (!(clone $tariffs)->exists()) {
            if ($type === 'send') {
                throw new TransferException("Aucune grille tarifaire n'est configurée pour les envois.");
            }
            return 0.0;
        }

        $tariff = (clone $tariffs)
            ->where('min_amount', '<=', $amount)
            ->orderByDesc('min_amount')
            ->first();

        if (!$tariff) {
            throw new TransferException('Montant inférieur au minimum autorisé.');
        }

        if ($tariff->max_amount !== null && $amount > $tariff->max_amount) {
            $hasHigherTranche = (clone $tariffs)->where('min_amount', '>', $amount)->exists();
            if (!$hasHigherTranche) {
                throw new TransferException(
                    'Montant supérieur au plafond de la grille tarifaire (' . number_format($tariff->max_amount, 0, ',', ' ') . ').'
                );
            }
        }

        // XOF n'a pas de centimes : arrondi à l'unité par défaut (configurable).
        return round($tariff->computeFee($amount), (int) config('transfer.fee_decimals', 0));
    }
}
