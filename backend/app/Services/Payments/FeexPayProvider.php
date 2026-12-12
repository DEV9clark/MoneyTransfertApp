<?php

namespace App\Services\Payments;

use App\Models\Transaction;
use App\Models\TransferMode;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Ramsey\Uuid\Uuid;

/**
 * FeexPay — API v2 (https://docs.feexpay.me/?section=key-concepts&version=v2).
 *  - Production : https://api-v2.feexpay.me · Sandbox : https://sandbox-api.feexpay.me (clés test_key_…)
 *  - Auth       : Authorization: Bearer <clé privée> ; le champ "shop" (ID public de la boutique) dans chaque corps.
 *  - Encaissement : POST /api/transactions/public/requesttopay/{réseau}   (free_sn, wave_sn, orange_sn, mtn_ci…)
 *  - Versement    : POST /api/payouts/public/{chemin}  (free_sn, wave_sn, orange_sn, mtn_ci, moov_ci, wave_ci…,
 *                   "transfer/global" pour MTN/Moov Bénin, "togo" pour Togocom/Moov Togo) → toujours PENDING au départ.
 *  - Statuts      : GET /api/transactions/public/single/status/{ref} (encaissement)
 *                   GET /api/payouts/status/public/{ref} (versement — vérification OBLIGATOIRE selon FeexPay).
 *  - Webhook      : signé HMAC-SHA256 si activé (secret fxp_whsec_…) sur "{timestamp}.{delivery_id}.{corps brut}".
 *  - Idempotency-Key (UUID) sur les POST : un versement relancé après coupure n'est pas payé deux fois.
 */
class FeexPayProvider implements PaymentProvider
{
    public const LIVE_URL = 'https://api-v2.feexpay.me';
    public const SANDBOX_URL = 'https://sandbox-api.feexpay.me';

    /** Montants acceptés par FeexPay pour un mouvement (XOF). */
    private const MIN_AMOUNT = 100;
    private const MAX_AMOUNT = 1000000;

    /** Versements regroupés sur un chemin commun avec un champ "network". */
    private const GROUPED_PAYOUTS = [
        'mtn' => ['transfer/global', 'MTN'],
        'moov' => ['transfer/global', 'MOOV'],
        'togocom_tg' => ['togo', 'TOGOCOM TG'],
        'moov_tg' => ['togo', 'MOOV TG'],
        'celtiis_bj' => ['celtiis_bj', 'CELTIIS BJ'],
    ];

    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? config('payments.feexpay');
    }

    public function name(): string
    {
        return TransferMode::PROVIDER_FEEXPAY;
    }

    public function isConfigured(): bool
    {
        return !empty($this->config['api_key']) && !empty($this->config['shop_id']);
    }

    public function isSandbox(): bool
    {
        return str_starts_with((string) $this->config['api_key'], 'test_key_') || str_contains($this->baseUrl(), 'sandbox');
    }

    public function collect(Transaction $transaction, TransferMode $mode, string $phone): PaymentResult
    {
        if (!$this->isConfigured()) {
            return PaymentResult::failed('Paiement FeexPay non configuré (FEEXPAY_API_KEY / FEEXPAY_SHOP_ID).');
        }
        $amount = (int) round($transaction->total_amount);
        if ($error = $this->amountError($amount)) {
            return PaymentResult::failed($error);
        }

        $transaction->loadMissing('client.country');
        $client = $transaction->client;
        [$first, $last] = $this->splitName(optional($client)->name ?? 'Client');
        $returnUrl = config('payments.return_url');

        $body = [
            'phoneNumber' => $this->digits(Phone::international($phone, optional($client)->country)),
            'amount' => $amount,
            'shop' => $this->config['shop_id'],
            'first_name' => $first,
            'last_name' => $last,
            // 40 caractères max, sans caractères spéciaux
            'description' => $this->plain("NISIS Transfert {$transaction->reference}", 40),
            'callback_info' => $transaction->uuid,
        ];
        // Pages de retour : Wave et Orange uniquement (paiement sur une page de l'opérateur).
        if (preg_match('/^(wave|orange)_/', (string) $mode->channel)) {
            $body['return_url'] = $returnUrl . '?status=success&ref=' . $transaction->reference;
            $body['cancel_url'] = $returnUrl . '?status=error&ref=' . $transaction->reference;
        }

        $res = $this->http((string) Uuid::uuid4())
            ->post($this->url($this->config['paths']['payin'], ['network' => $mode->channel]), $body);

        $data = $res->json() ?? [];
        if (!$res->successful()) {
            return PaymentResult::failed($this->error($data, 'Paiement refusé par FeexPay.'), $data);
        }

        $url = $data['payment_url'] ?? null;

        return new PaymentResult(
            $this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING,
            (string) ($data['reference'] ?? ''),
            $url,
            $url ? 'Finalisez le paiement sur la page qui s\'ouvre.' : 'Validez le paiement sur votre téléphone.',
            $data
        );
    }

    public function payout(Transaction $transaction): PaymentResult
    {
        if (!$this->isConfigured()) {
            return PaymentResult::failed('Versement FeexPay non configuré (FEEXPAY_API_KEY / FEEXPAY_SHOP_ID).');
        }
        $amount = (int) round($transaction->payoutAmount());
        if ($error = $this->amountError($amount)) {
            return PaymentResult::failed($error);
        }

        $transaction->loadMissing('destinationCountry');
        $channel = (string) $transaction->payout_channel;
        [$path, $network] = self::GROUPED_PAYOUTS[$channel] ?? [$channel, null];

        $body = [
            'phoneNumber' => $this->digits(Phone::international((string) $transaction->payout_account, $transaction->destinationCountry)),
            'amount' => $amount,
            'shop' => $this->config['shop_id'],
            // 30 caractères max, sans caractères spéciaux
            'motif' => $this->plain("NISIS {$transaction->reference}", 30),
            'callback_info' => $transaction->uuid,
        ];
        if ($network) {
            $body['network'] = $network;
        }

        // Même clé pour une même tentative : un renvoi après coupure réseau ne verse pas deux fois.
        $key = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "nisis:payout:{$transaction->uuid}:{$transaction->payout_attempts}");
        $res = $this->http($key)->post($this->url($this->config['paths']['payout'], ['network' => $path]), $body);

        $data = $res->json() ?? [];
        if (!$res->successful()) {
            return PaymentResult::failed($this->error($data, 'Versement refusé par FeexPay.'), $data);
        }

        // V2 : réponse PENDING ; le statut final se lit sur la route de statut des versements (ou par webhook).
        return new PaymentResult(
            $this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING,
            (string) ($data['reference'] ?? ''),
            null,
            null,
            $data
        );
    }

    public function status(string $reference, string $kind = 'payin'): PaymentResult
    {
        $path = $kind === 'payout' ? $this->config['paths']['payout_status'] : $this->config['paths']['status'];
        $res = $this->http()->get($this->url($path, ['reference' => $reference]));
        $data = $res->json() ?? [];

        if (!$res->successful()) {
            return new PaymentResult(PaymentResult::PENDING, $reference, null, $this->error($data, 'Statut indisponible.'), $data);
        }

        $status = $this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING;
        $reason = $status === PaymentResult::FAILED ? ($data['reason'] ?? null) : null;

        return new PaymentResult($status, $reference, null, $reason ? "FeexPay : {$reason}" : null, $data);
    }

    public function parseWebhook(Request $request): ?array
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        $event = (string) $request->header('x-feexpay-event');
        $kind = str_starts_with($event, 'payout.') ? 'payout' : 'payin';

        $data = json_decode($request->getContent(), true) ?: [];
        $reference = $data['reference'] ?? null;
        if (!$reference) {
            return null;
        }

        if ($secret !== '') {
            // Signature HMAC obligatoire dès qu'un secret est configuré.
            if (!$this->validSignature($request, $secret)) {
                return null;
            }
            $status = $this->mapStatus($data['status'] ?? null) ?? PaymentResult::PENDING;
        } else {
            // Webhook non signé : la seule source fiable est l'API de statut.
            $status = $this->status((string) $reference, $kind)->status;
        }

        return [
            'reference' => (string) $reference,
            'merchant_reference' => is_string($data['callback_info'] ?? null) && $data['callback_info'] !== '' ? $data['callback_info'] : null,
            'status' => $status,
            'kind' => $kind,
            'raw' => $data,
        ];
    }

    private function validSignature(Request $request, string $secret): bool
    {
        $timestamp = (string) $request->header('x-feexpay-timestamp');
        $deliveryId = (string) $request->header('x-feexpay-delivery-id');
        $header = (string) $request->header('x-feexpay-signature');
        if (!ctype_digit($timestamp) || $deliveryId === '' || $header === '' || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $deliveryId . '.' . $request->getContent(), $secret);
        foreach (explode(',', $header) as $part) {
            [$version, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($version === 'v1' && hash_equals($expected, strtolower($value))) {
                return true;
            }
        }

        return false;
    }

    private function mapStatus($status): ?string
    {
        $s = strtoupper(trim((string) $status));
        if ($s === 'SUCCESSFUL' || $s === 'SUCCESS') {
            return PaymentResult::SUCCEEDED;
        }
        if (in_array($s, ['FAILED', 'CANCELED', 'CANCELLED', 'REJECTED'], true)) {
            return PaymentResult::FAILED;
        }
        if ($s === 'PENDING' || $s === 'IN PENDING STATE' || $s === 'ACCEPTED') {
            return PaymentResult::PENDING;
        }

        return null;
    }

    private function amountError(int $amount): ?string
    {
        if ($amount < self::MIN_AMOUNT) {
            return 'FeexPay : montant minimum ' . self::MIN_AMOUNT . ' XOF.';
        }
        if ($amount > self::MAX_AMOUNT) {
            return 'FeexPay : montant maximum ' . number_format(self::MAX_AMOUNT, 0, ',', ' ') . ' XOF par opération.';
        }

        return null;
    }

    private function http(?string $idempotencyKey = null)
    {
        $request = Http::timeout($this->config['timeout'] ?? 45)
            ->acceptJson()
            ->withToken((string) $this->config['api_key']);

        return $idempotencyKey ? $request->withHeaders(['Idempotency-Key' => $idempotencyKey]) : $request;
    }

    private function baseUrl(): string
    {
        $url = (string) ($this->config['url'] ?? '');
        if ($url === '') {
            // Par défaut : sandbox avec une clé test_key_…, production sinon.
            $url = str_starts_with((string) ($this->config['api_key'] ?? ''), 'test_key_') ? self::SANDBOX_URL : self::LIVE_URL;
        }

        return rtrim($url, '/');
    }

    private function url(string $path, array $params): string
    {
        foreach ($params as $name => $value) {
            // "transfer/global" garde son « / »
            $path = str_replace('{' . $name . '}', implode('/', array_map('rawurlencode', explode('/', (string) $value))), $path);
        }

        return $this->baseUrl() . $path;
    }

    private function digits(string $phone): string
    {
        return preg_replace('/\D/', '', $phone);
    }

    /** Texte sans caractères spéciaux (exigence FeexPay pour motif / description). */
    private function plain(string $text, int $max): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text;

        return mb_substr(trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 \-]/', '', $ascii))), 0, $max);
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2);

        return [$parts[0] ?? 'Client', $parts[1] ?? ($parts[0] ?? 'Client')];
    }

    private function error(array $data, string $fallback): string
    {
        $msg = $data['message'] ?? $data['code'] ?? $data['error'] ?? null;

        return is_string($msg) && $msg !== '' ? 'FeexPay : ' . $msg : $fallback;
    }
}
