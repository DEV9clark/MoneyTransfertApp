<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use App\Models\TransferMode;
use Illuminate\Http\Request;

/**
 * Un agrégateur de paiement (Bictorys, FeexPay…) ou le réseau d'agences NISI'S.
 */
interface PaymentProvider
{
    public function name(): string;

    /** Les clés nécessaires sont présentes dans .env. */
    public function isConfigured(): bool;

    /** Encaissement : l'expéditeur paie le total (montant + frais) depuis son téléphone / sa carte. */
    public function collect(Transaction $transaction, TransferMode $mode, string $phone): PaymentResult;

    /** Versement du montant au bénéficiaire sur son portefeuille mobile money. */
    public function payout(Transaction $transaction): PaymentResult;

    /** Statut d'une opération chez l'agrégateur ($kind : 'payin' ou 'payout'). */
    public function status(string $reference, string $kind = 'payin'): PaymentResult;

    /**
     * Lit un webhook. Renvoie null si l'appel n'est pas authentique.
     *
     * @return array{reference: ?string, merchant_reference: ?string, status: string, kind?: string, raw: array}|null
     */
    public function parseWebhook(Request $request): ?array;
}
