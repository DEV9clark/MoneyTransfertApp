<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use App\Models\TransferMode;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Bictorys (https://docs.bictorys.com) : encaissement « charges » et versements « payouts ».
 *  - Charges  : POST /pay/v1/charges?payment_type=… avec la clé publique (X-Api-Key).
 *  - Payouts  : POST /pay/v1/payouts?payment_type=… avec la clé privée + merchant.secretCode.
 *  - Webhook  : en-tête X-Secret-Key (+ signature HMAC-SHA256 optionnelle sur "timestamp.body").
 */
class BictorysProvider implements PaymentProvider
{
    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? config('payments.bictorys');
    }

    public function name(): string
    {
        return TransferMode::PROVIDER_BICTORYS;
    }

    public function isConfigured(): bool
    {
        return !empty($this->config['public_key']) && !empty($this->config['private_key'])
            && !empty($this->config['merchant_secret_code']);
    }

    public function collect(Transaction $transaction, TransferMode $mode, string $phone): PaymentResult
    {
        if (empty($this->config['public_key'])) {
            return PaymentResult::failed("Paiement Bictorys non configuré (BICTORYS_API_KEY).");
        }

        $transaction->loadMissing('client.country');
        $client = $transaction->client;
        $country = optional(optional($client)->country)->code ?? 'SN';
        $returnUrl = config('payments.return_url');

        $body = [
            'amount' => (int) round($transaction->total_amount),
            'currency' => $transaction->currency,
            'country' => $country,
            'paymentReference' => $transaction->reference,
            'merchantReference' => $transaction->uuid,
            'successRedirectUrl' => $returnUrl . '?status=success&ref=' . $transaction->reference,
            'ErrorRedirectUrl' => $returnUrl . '?status=error&ref=' . $transaction->reference,
            'customerObject' => [
                'name' => optional($client)->name,
                'phone' => Phone::international($phone, optional($client)->country),
                'country' => $country,
            ],
        ];

        $res = $this->http($this->config['public_key'])
            ->post($this->url('/pay/v1/charges', $mode->channel), $body);

        $data = $res->json() ?? [];
        if (!$res->successful()) {
            return PaymentResult::failed($this->error($data, 'Paiement refusé par Bictorys.'), $data);
        }

        // Selon le moyen : lien de paiement (Wave, carte…) ou validation USSD sur le téléphone (Orange Money).
        $url = $data['link'] ?? $data['checkoutUrl'] ?? $data['paymentUrl'] ?? $data['redirectUrl'] ?? null;

        return new PaymentResult(
            $this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING,
            (string) ($data['chargeId'] ?? $data['id'] ?? ''),
            $url,
            $url ? 'Finalisez le paiement sur la page qui s\'ouvre.' : 'Validez le paiement sur votre téléphone.',
            $data
        );
    }

    public function payout(Transaction $transaction): PaymentResult
    {
        if (!$this->isConfigured()) {
            return PaymentResult::failed('Versement Bictorys non configuré (clé privée / code marchand).');
        }

        $transaction->loadMissing('destinationCountry');
        $country = $transaction->destinationCountry;

        $body = [
            'amount' => (int) round($transaction->payoutAmount()),
            'currency' => $transaction->currency,
            'country' => optional($country)->code,
            'customerObject' => [
                'name' => $transaction->recipient_name,
                'phone' => Phone::international((string) $transaction->payout_account, $country),
            ],
            'transactionType' => 'payment',
            'paymentReason' => Str::limit("NISI'S Transfert " . $transaction->reference, 60, ''),
            'merchantReference' => $transaction->uuid,
            'merchant' => ['secretCode' => $this->config['merchant_secret_code']],
        ];

        $res = $this->http($this->config['private_key'])
            // Même clé si le versement est relancé après une coupure réseau : pas de double versement.
            ->withHeaders(['idempotency-key' => (string) \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL, "nisis:payout:{$transaction->uuid}:{$transaction->payout_attempts}")])
            ->post($this->url('/pay/v1/payouts', $transaction->payout_channel), $body);

        $data = $res->json() ?? [];
        if (!$res->successful()) {
            return PaymentResult::failed($this->error($data, 'Versement refusé par Bictorys.'), $data);
        }

        // La doc indique status = 0 pour un versement réussi ; sinon on attend le webhook.
        $status = $this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING;

        return new PaymentResult($status, (string) ($data['id'] ?? ''), null, null, $data);
    }

    public function status(string $reference, string $kind = 'payin'): PaymentResult
    {
        $res = $this->http($this->config['public_key'])
            ->get($this->url("/pay/v1/transactions/{$reference}/status"));
        $data = $res->json() ?? [];

        if (!$res->successful()) {
            return new PaymentResult(PaymentResult::PENDING, $reference, null, $this->error($data, 'Statut indisponible.'), $data);
        }

        return new PaymentResult($this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING, $reference, null, null, $data);
    }

    public function parseWebhook(Request $request): ?array
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        if ($secret === '' || !hash_equals($secret, (string) $request->header('X-Secret-Key'))) {
            return null;
        }

        // Signature facultative : si Bictorys l'envoie, elle doit être valide et récente (5 min).
        $signature = $request->header('X-Webhook-Signature');
        if ($signature) {
            $timestamp = (string) $request->header('X-Webhook-Timestamp');
            $expected = hash_hmac('sha256', $timestamp . '.' . $request->getContent(), $secret);
            $fresh = ctype_digit($timestamp) && abs(now()->getTimestampMs() - (int) $timestamp) <= 5 * 60 * 1000;
            if (!$fresh || !hash_equals($expected, strtolower($signature))) {
                return null;
            }
        }

        $data = $request->json()->all();

        return [
            'reference' => isset($data['id']) ? (string) $data['id'] : null,
            'merchant_reference' => $data['merchantReference'] ?? $data['paymentReference'] ?? null,
            'status' => $this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING,
            'raw' => $data,
        ];
    }

    private function mapStatus($status): ?string
    {
        if ($status === 0 || $status === '0') {
            return PaymentResult::SUCCEEDED;
        }
        switch (strtolower((string) $status)) {
            case 'succeeded':
            case 'success':
            case 'successful':
            case 'authorized':
                return PaymentResult::SUCCEEDED;
            case 'failed':
            case 'cancelled':
            case 'canceled':
            case 'reversed':
            case 'rejected':
                return PaymentResult::FAILED;
            case 'pending':
            case 'processing':
            case 'initiated':
                return PaymentResult::PENDING;
            default:
                return null;
        }
    }

    private function http(?string $key)
    {
        return Http::timeout($this->config['timeout'] ?? 45)
            ->acceptJson()
            ->withHeaders(['X-Api-Key' => (string) $key]);
    }

    private function url(string $path, ?string $paymentType = null): string
    {
        $url = rtrim($this->config['url'], '/') . $path;

        return $paymentType ? $url . '?payment_type=' . urlencode($paymentType) : $url;
    }

    private function error(array $data, string $fallback): string
    {
        $msg = $data['message'] ?? $data['error'] ?? $data['detail'] ?? null;

        return is_string($msg) && $msg !== '' ? 'Bictorys : ' . $msg : $fallback;
    }
}
