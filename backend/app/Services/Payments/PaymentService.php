<?php

namespace App\Services\Payments;

use App\Exceptions\TransferException;
use App\Models\Client;
use App\Models\Transaction;
use App\Models\TransferMode;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TransactionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Orchestration des modes de transfert :
 *  - paiement in-app de l'expéditeur (encaissement chez l'agrégateur) ;
 *  - versement automatique au bénéficiaire (mobile money) ;
 *  - webhooks et relances.
 */
class PaymentService
{
    private TransactionService $transactions;

    public function __construct(TransactionService $transactions)
    {
        $this->transactions = $transactions;
    }

    public function provider(string $name): PaymentProvider
    {
        switch ($name) {
            case TransferMode::PROVIDER_BICTORYS:
                return app(BictorysProvider::class);
            case TransferMode::PROVIDER_FEEXPAY:
                return app(FeexPayProvider::class);
            case TransferMode::PROVIDER_NISIS:
                return app(NisisDirectProvider::class);
        }

        throw new TransferException("Connecteur de paiement inconnu : {$name}.", 500);
    }

    /** État des connecteurs pour le back-office. */
    public function providersStatus(): array
    {
        return collect(TransferMode::PROVIDERS)->mapWithKeys(fn ($name) => [$name => [
            'configured' => $this->provider($name)->isConfigured(),
            'sandbox' => $name === TransferMode::PROVIDER_BICTORYS
                ? str_contains((string) config('payments.bictorys.url'), 'test')
                : ($name === TransferMode::PROVIDER_FEEXPAY ? app(FeexPayProvider::class)->isSandbox() : false),
        ]])->all();
    }

    /**
     * L'expéditeur paie son pré-envoi depuis l'application.
     *
     * @return array{0: Transaction, 1: ?string} transaction + consigne à afficher au client
     * @throws TransferException
     */
    public function startPayin(Client $client, Transaction $transaction, TransferMode $mode, string $phone): array
    {
        if ((int) $transaction->client_id !== (int) $client->id) {
            throw new TransferException('Transfert introuvable.', 404);
        }
        if ($transaction->status !== Transaction::STATUS_AWAITING_PAYMENT) {
            throw new TransferException('Cet envoi est déjà payé ou annulé.', 409);
        }
        if ($transaction->isExpired()) {
            throw new TransferException('Cet envoi a expiré. Créez-en un nouveau.', 410);
        }
        if (!$mode->is_active || !$mode->payin_enabled || (int) $mode->country_id !== (int) $client->country_id) {
            throw new TransferException("Ce moyen de paiement n'est pas disponible dans votre pays.");
        }

        $provider = $this->provider($mode->provider);
        if (!$provider->isConfigured()) {
            throw new TransferException("Le paiement {$mode->label} n'est pas encore activé. Payez en agence avec votre code.", 503);
        }

        $result = $provider->collect($transaction, $mode, $phone);
        if ($result->failedStatus()) {
            AuditLogger::log('payin.refused', $transaction, ['provider' => $mode->provider, 'message' => $result->message]);
            throw new TransferException($result->message ?: 'Paiement refusé.', 422);
        }

        $transaction->fill([
            'payin_provider' => $mode->provider,
            'payin_channel' => $mode->channel,
            'payin_reference' => $result->reference ?: null,
            'payin_status' => $result->status,
            'payin_url' => $result->redirectUrl,
        ])->save();
        AuditLogger::log('payin.started', $transaction, ['provider' => $mode->provider, 'channel' => $mode->channel]);

        if ($result->succeeded()) {
            return [$this->transactions->fundPreorderByProvider($transaction, $mode->provider), null];
        }

        return [$transaction, $result->message];
    }

    /** Vérifie un paiement in-app en attente (appelé par l'app quand le client revient). */
    public function refreshPayin(Transaction $transaction): Transaction
    {
        if ($transaction->status !== Transaction::STATUS_AWAITING_PAYMENT || !$transaction->payin_reference || !$transaction->payin_provider) {
            return $transaction;
        }

        $result = $this->provider($transaction->payin_provider)->status($transaction->payin_reference);

        return $this->applyPayinResult($transaction, $result->status);
    }

    /**
     * Vérifie un versement « en cours » auprès de l'agrégateur (obligatoire chez FeexPay :
     * le versement part toujours en PENDING). Appelé par la tâche planifiée et avant une relance.
     */
    public function refreshPayout(Transaction $transaction): Transaction
    {
        if ($transaction->status !== Transaction::STATUS_PENDING || $transaction->payout_status !== 'processing'
            || !$transaction->payout_reference || !$transaction->payout_provider) {
            return $transaction;
        }

        $result = $this->provider($transaction->payout_provider)->status($transaction->payout_reference, 'payout');
        if ($result->failedStatus() && $result->message) {
            $transaction->payout_error = mb_substr($result->message, 0, 255);
        }

        return $this->applyPayoutResult($transaction, $result->status, $transaction->payout_reference);
    }

    /** Tâche planifiée : vérifie tous les versements en cours. Renvoie le nombre traité. */
    public function refreshPendingPayouts(): int
    {
        $count = 0;
        Transaction::where('status', Transaction::STATUS_PENDING)
            ->where('payout_status', 'processing')
            ->whereNotNull('payout_reference')
            ->where('updated_at', '<', now()->subMinute())
            ->orderBy('id')
            ->each(function (Transaction $tx) use (&$count) {
                try {
                    $this->refreshPayout($tx);
                    $count++;
                } catch (\Throwable $e) {
                    Log::warning('[PaymentService] statut versement indisponible', ['id' => $tx->id, 'error' => $e->getMessage()]);
                }
            });

        return $count;
    }

    /**
     * Versement au bénéficiaire sur son portefeuille mobile money.
     * Relançable : seul un envoi « en attente » sans versement en cours est traité.
     */
    public function dispatchPayout(Transaction $transaction, ?User $actor = null): Transaction
    {
        $tx = DB::transaction(function () use ($transaction) {
            $tx = Transaction::whereKey($transaction->id)->lockForUpdate()->with('payoutMode')->first();
            if ($tx->status !== Transaction::STATUS_PENDING || !$tx->isMobileMoneyPayout()
                || in_array($tx->payout_status, ['processing', 'succeeded'], true)) {
                return null;
            }
            // Verrou logique : un seul versement à la fois pour cet envoi.
            $tx->fill(['payout_status' => 'processing', 'payout_attempts' => $tx->payout_attempts + 1, 'payout_error' => null])->save();

            return $tx;
        });

        if (!$tx) {
            return $transaction->fresh();
        }

        try {
            $result = $this->provider($tx->payout_provider)->payout($tx);
        } catch (\Throwable $e) {
            Log::error('[PaymentService] versement en erreur', ['id' => $tx->id, 'error' => $e->getMessage()]);
            // Réponse inconnue (coupure réseau) : on reste "processing" pour ne pas risquer un double versement.
            $tx->fill(['payout_error' => 'Réponse non reçue de l\'agrégateur : vérifier son tableau de bord avant de relancer.'])->save();

            return $tx;
        }

        AuditLogger::log('payout.requested', $tx, [
            'provider' => $tx->payout_provider, 'status' => $result->status, 'attempt' => $tx->payout_attempts,
        ], optional($actor)->id);

        if ($result->failedStatus()) {
            $tx->fill(['payout_status' => 'failed', 'payout_error' => mb_substr((string) $result->message, 0, 255)])->save();

            return $tx;
        }

        $tx->fill(['payout_reference' => $result->reference ?: $tx->payout_reference])->save();

        return $result->succeeded()
            ? $this->transactions->completeByProvider($tx, $result->reference)
            : $tx;
    }

    /**
     * Relance manuelle (back-office). Un versement resté « en cours » sans réponse peut être
     * débloqué par l'admin après vérification chez l'agrégateur.
     */
    public function retryPayout(Transaction $transaction, User $admin, bool $force = false): Transaction
    {
        if ($transaction->status !== Transaction::STATUS_PENDING || !$transaction->isMobileMoneyPayout()) {
            throw new TransferException("Cet envoi n'a pas de versement mobile money à relancer.");
        }
        if ($transaction->payout_status === 'processing') {
            // D'abord demander le statut réel à l'agrégateur.
            $transaction = $this->refreshPayout($transaction);
            if ($transaction->status === Transaction::STATUS_COMPLETED) {
                return $transaction;
            }
        }
        if ($transaction->payout_status === 'processing') {
            if (!$force) {
                throw new TransferException("Un versement est déjà en cours. Vérifiez chez l'agrégateur avant de forcer la relance.", 409);
            }
            $transaction->fill(['payout_status' => 'failed'])->save();
        }

        AuditLogger::log('payout.retry', $transaction, ['forced' => $force], $admin->id);

        return $this->dispatchPayout($transaction, $admin);
    }

    /**
     * Webhook d'un agrégateur : paiement in-app ou versement.
     *
     * @return bool true si l'appel est authentique et traité
     */
    public function handleWebhook(string $providerName, Request $request): bool
    {
        if (!in_array($providerName, [TransferMode::PROVIDER_BICTORYS, TransferMode::PROVIDER_FEEXPAY], true)) {
            return false;
        }

        $event = $this->provider($providerName)->parseWebhook($request);
        if (!$event) {
            Log::warning('[PaymentService] webhook rejeté', ['provider' => $providerName, 'ip' => $request->ip()]);

            return false;
        }

        $tx = $this->findByEvent($providerName, $event);
        if (!$tx) {
            Log::info('[PaymentService] webhook sans transaction', ['provider' => $providerName, 'event' => $event['raw']]);

            return true; // authentique mais inconnu : on accuse réception pour éviter les relances infinies
        }

        // Paiement in-app ou versement ? D'abord par référence, puis par le type d'événement, puis par l'état.
        $ref = $event['reference'];
        $kind = $event['kind'] ?? null;
        if ($ref !== null && $ref === $tx->payin_reference && $kind !== 'payout') {
            $this->applyPayinResult($tx, $event['status']);
        } elseif ($ref !== null && $ref === $tx->payout_reference) {
            $this->applyPayoutResult($tx, $event['status'], $ref);
        } elseif ($kind !== 'payout' && $tx->status === Transaction::STATUS_AWAITING_PAYMENT && $tx->payin_provider === $providerName) {
            $this->applyPayinResult($tx, $event['status']);
        } elseif ($kind !== 'payin' && $tx->status === Transaction::STATUS_PENDING && $tx->payout_status === 'processing' && $tx->payout_provider === $providerName) {
            $this->applyPayoutResult($tx, $event['status'], $ref);
        } else {
            Log::info('[PaymentService] webhook ignoré (aucune opération en attente)', ['id' => $tx->id, 'provider' => $providerName]);
        }

        return true;
    }

    private function findByEvent(string $provider, array $event): ?Transaction
    {
        $query = Transaction::query()->with('payoutMode');
        if ($event['merchant_reference']) {
            $tx = (clone $query)->where('uuid', $event['merchant_reference'])
                ->orWhere('reference', $event['merchant_reference'])->first();
            if ($tx) {
                return $tx;
            }
        }
        if ($event['reference']) {
            return $query->where(function ($q) use ($event) {
                $q->where('payin_reference', $event['reference'])->orWhere('payout_reference', $event['reference']);
            })->first();
        }

        return null;
    }

    private function applyPayinResult(Transaction $tx, string $status): Transaction
    {
        if ($tx->status !== Transaction::STATUS_AWAITING_PAYMENT) {
            return $tx;
        }
        if ($status === PaymentResult::SUCCEEDED) {
            return $this->transactions->fundPreorderByProvider($tx, $tx->payin_provider);
        }
        if ($status === PaymentResult::FAILED) {
            $tx->fill(['payin_status' => 'failed', 'payin_url' => null])->save();
            AuditLogger::log('payin.failed', $tx, ['provider' => $tx->payin_provider]);
        }

        return $tx;
    }

    private function applyPayoutResult(Transaction $tx, string $status, ?string $reference): Transaction
    {
        if ($tx->status !== Transaction::STATUS_PENDING) {
            return $tx;
        }
        if ($status === PaymentResult::SUCCEEDED) {
            return $this->transactions->completeByProvider($tx, $reference);
        }
        if ($status === PaymentResult::FAILED) {
            $tx->fill(['payout_status' => 'failed', 'payout_error' => $tx->payout_error ?: "Versement refusé par l'opérateur."])->save();
            AuditLogger::log('payout.failed', $tx, ['provider' => $tx->payout_provider]);
        }

        return $tx;
    }
}
