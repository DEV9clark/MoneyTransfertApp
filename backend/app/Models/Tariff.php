<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tariff extends Model
{
    public const FEE_FIXED = 'fixed';
    public const FEE_PERCENT = 'percent';

    protected $fillable = ['type', 'fee_type', 'min_amount', 'max_amount', 'fee_amount', 'fee_percent'];

    protected $attributes = [
        'fee_type' => self::FEE_FIXED,
        'fee_amount' => 0,
    ];

    protected $casts = [
        'min_amount' => 'float',
        'max_amount' => 'float',
        'fee_amount' => 'float',
        'fee_percent' => 'float',
    ];

    public function isPercent(): bool
    {
        return $this->fee_type === self::FEE_PERCENT;
    }

    /** Frais (non arrondis) pour un montant donné, selon le mode de la tranche. */
    public function computeFee(float $amount): float
    {
        if ($this->isPercent()) {
            return $amount * (float) $this->fee_percent / 100;
        }

        return (float) $this->fee_amount;
    }

    /** Libellé lisible : "1 000 XOF" ou "2,5 %". */
    public function feeLabel(): string
    {
        if ($this->isPercent()) {
            return rtrim(rtrim(number_format((float) $this->fee_percent, 2, ',', ' '), '0'), ',') . ' %';
        }

        return number_format((float) $this->fee_amount, 0, ',', ' ') . ' XOF';
    }
}
