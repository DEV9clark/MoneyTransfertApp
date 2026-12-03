<?php

namespace App\Services\Payments;

/**
 * Réponse normalisée d'un agrégateur (encaissement, versement ou statut).
 */
class PaymentResult
{
    public const PENDING = 'pending';       // demande acceptée, en attente (validation sur le téléphone, traitement…)
    public const SUCCEEDED = 'succeeded';
    public const FAILED = 'failed';

    public string $status;
    public ?string $reference;
    public ?string $redirectUrl;
    public ?string $message;
    public array $raw;

    public function __construct(string $status, ?string $reference = null, ?string $redirectUrl = null, ?string $message = null, array $raw = [])
    {
        $this->status = $status;
        $this->reference = $reference;
        $this->redirectUrl = $redirectUrl;
        $this->message = $message;
        $this->raw = $raw;
    }

    public static function failed(string $message, array $raw = []): self
    {
        return new self(self::FAILED, null, null, $message, $raw);
    }

    public function succeeded(): bool
    {
        return $this->status === self::SUCCEEDED;
    }

    public function failedStatus(): bool
    {
        return $this->status === self::FAILED;
    }
}
