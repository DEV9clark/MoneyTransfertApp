<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use App\Models\TransferMode;
use Illuminate\Http\Request;

/**
 * NISI'S Transfert Direct : le réseau d'agences (architecture existante).
 * Paiement en espèces au guichet avec le code de paiement, retrait avec le code de retrait.
 * Aucun appel externe : tout passe par les agents du back-office.
 */
class NisisDirectProvider implements PaymentProvider
{
    public function name(): string
    {
        return TransferMode::PROVIDER_NISIS;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function collect(Transaction $transaction, TransferMode $mode, string $phone): PaymentResult
    {
        return PaymentResult::failed("Le paiement NISI'S Direct se fait en agence avec le code de paiement.");
    }

    public function payout(Transaction $transaction): PaymentResult
    {
        return PaymentResult::failed("Le retrait NISI'S Direct se fait en agence avec le code de retrait.");
    }

    public function status(string $reference, string $kind = 'payin'): PaymentResult
    {
        return new PaymentResult(PaymentResult::PENDING, $reference);
    }

    public function parseWebhook(Request $request): ?array
    {
        return null;
    }
}
