<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un mode de transfert proposé dans un pays : retrait en agence NISI'S (Direct),
 * ou mobile money / carte via un agrégateur (Bictorys, FeexPay).
 */
class TransferMode extends Model
{
    public const KIND_CASH = 'cash_pickup';
    public const KIND_MOBILE_MONEY = 'mobile_money';
    public const KIND_CARD = 'card';

    public const PROVIDER_NISIS = 'nisis';
    public const PROVIDER_BICTORYS = 'bictorys';
    public const PROVIDER_FEEXPAY = 'feexpay';

    public const KINDS = [self::KIND_CASH, self::KIND_MOBILE_MONEY, self::KIND_CARD];
    public const PROVIDERS = [self::PROVIDER_NISIS, self::PROVIDER_BICTORYS, self::PROVIDER_FEEXPAY];

    /** Codes réseau connus par agrégateur (aide à la saisie dans le back-office). */
    public const CHANNELS = [
        self::PROVIDER_BICTORYS => ['wave_money', 'orange_money', 'mtn_money', 'moov', 'togocell', 'mobicash', 'maxit', 'card'],
        self::PROVIDER_FEEXPAY => ['orange_sn', 'free_sn', 'wave_sn', 'mtn_ci', 'moov_ci', 'wave_ci', 'orange_ci',
            'mtn', 'moov', 'celtiis_bj', 'bmo', 'djamo_ci', 'togocom_tg', 'moov_tg', 'moov_bf', 'orange_bf', 'wave_bf', 'mtn_cg'],
        self::PROVIDER_NISIS => [],
    ];

    protected $fillable = [
        'country_id', 'code', 'label', 'kind', 'provider', 'channel',
        'payout_enabled', 'payin_enabled', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'payout_enabled' => 'boolean',
        'payin_enabled' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopePayout($query)
    {
        return $query->active()->where('payout_enabled', true)->orderBy('sort_order')->orderBy('id');
    }

    public function scopePayin($query)
    {
        return $query->active()->where('payin_enabled', true)->orderBy('sort_order')->orderBy('id');
    }

    public function isCash(): bool
    {
        return $this->kind === self::KIND_CASH;
    }

    /** Le versement nécessite un numéro de portefeuille (mobile money). */
    public function needsAccount(): bool
    {
        return $this->kind === self::KIND_MOBILE_MONEY;
    }

    public function providerLabel(): string
    {
        return [
            self::PROVIDER_NISIS => "NISI'S Direct",
            self::PROVIDER_BICTORYS => 'Bictorys',
            self::PROVIDER_FEEXPAY => 'FeexPay',
        ][$this->provider] ?? $this->provider;
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'label' => $this->label,
            'kind' => $this->kind,
            'provider' => $this->provider,
            'needs_account' => $this->needsAccount(),
        ];
    }

    /**
     * Catalogue par défaut (code ISO pays => modes). Les canaux suivent les catalogues
     * Bictorys (mars 2026) et FeexPay (API v2) ; l'admin peut tout modifier ensuite.
     */
    public static function defaultCatalog(): array
    {
        $direct = ['nisis_direct', "Retrait en agence NISI'S", self::KIND_CASH, self::PROVIDER_NISIS, null, true, false];

        return [
            'SN' => [
                $direct,
                ['wave', 'Wave', self::KIND_MOBILE_MONEY, self::PROVIDER_BICTORYS, 'wave_money', true, true],
                ['orange_money', 'Orange Money', self::KIND_MOBILE_MONEY, self::PROVIDER_BICTORYS, 'orange_money', true, true],
                ['free_money', 'Free Money (Mixx)', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'free_sn', true, true],
                ['card', 'Carte bancaire', self::KIND_CARD, self::PROVIDER_BICTORYS, 'card', false, true],
            ],
            'CI' => [
                $direct,
                ['wave', 'Wave', self::KIND_MOBILE_MONEY, self::PROVIDER_BICTORYS, 'wave_money', true, true],
                ['orange_money', 'Orange Money', self::KIND_MOBILE_MONEY, self::PROVIDER_BICTORYS, 'orange_money', true, true],
                ['mtn_money', 'MTN MoMo', self::KIND_MOBILE_MONEY, self::PROVIDER_BICTORYS, 'mtn_money', true, true],
                ['moov_money', 'Moov Money', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'moov_ci', true, true],
                ['card', 'Carte bancaire', self::KIND_CARD, self::PROVIDER_BICTORYS, 'card', false, true],
            ],
            'ML' => [
                $direct,
                ['orange_money', 'Orange Money', self::KIND_MOBILE_MONEY, self::PROVIDER_BICTORYS, 'orange_money', true, true],
            ],
            'BF' => [
                $direct,
                ['orange_money', 'Orange Money', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'orange_bf', true, true],
                ['moov_money', 'Moov Money', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'moov_bf', true, true],
                ['wave', 'Wave', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'wave_bf', true, true],
            ],
            'TG' => [
                $direct,
                ['tmoney', 'Mixx by Yas (T-Money)', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'togocom_tg', true, true],
                ['moov_money', 'Moov Money', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'moov_tg', true, true],
            ],
            'BJ' => [
                $direct,
                ['mtn_money', 'MTN MoMo', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'mtn', true, true],
                ['moov_money', 'Moov Money', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'moov', true, true],
                ['celtiis', 'Celtiis Cash', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'celtiis_bj', true, true],
            ],
            // Congo-Brazzaville : MTN uniquement (FeexPay), en XAF — parité fixe 1 XOF = 1 XAF.
            'CG' => [
                $direct,
                ['mtn_money', 'MTN MoMo', self::KIND_MOBILE_MONEY, self::PROVIDER_FEEXPAY, 'mtn_cg', true, true],
            ],
            '*' => [$direct],
        ];
    }

    /** Crée les modes par défaut manquants (idempotent : ne modifie jamais un mode existant). */
    public static function seedDefaults(?Country $only = null): void
    {
        $catalog = static::defaultCatalog();
        $countries = $only ? collect([$only]) : Country::all();

        foreach ($countries as $country) {
            foreach ($catalog[$country->code] ?? $catalog['*'] as $i => [$code, $label, $kind, $provider, $channel, $payout, $payin]) {
                static::firstOrCreate(
                    ['country_id' => $country->id, 'code' => $code],
                    [
                        'label' => $label, 'kind' => $kind, 'provider' => $provider, 'channel' => $channel,
                        'payout_enabled' => $payout, 'payin_enabled' => $payin, 'is_active' => true, 'sort_order' => $i,
                    ]
                );
            }
        }
    }
}
