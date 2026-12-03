<?php

/*
 * Connecteurs de paiement (modes de transfert).
 * Les clés vont UNIQUEMENT dans backend/.env (jamais dans git).
 */
return [
    // Versement automatique au bénéficiaire dès que l'envoi est payé (mode mobile money).
    'auto_payout' => env('PAYMENTS_AUTO_PAYOUT', true),

    // URL où l'agrégateur renvoie le client après un paiement par carte / page hébergée.
    'return_url' => env('PAYMENTS_RETURN_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/') . '/payments/return'),

    'bictorys' => [
        // https://api.test.bictorys.com (sandbox) ou https://api.bictorys.com (production)
        'url' => env('BICTORYS_API_URL', 'https://api.test.bictorys.com'),
        'public_key' => env('BICTORYS_API_KEY'),              // encaissements (charges)
        'private_key' => env('BICTORYS_PRIVATE_KEY'),         // versements (payouts) — liée aux IP du serveur
        'merchant_secret_code' => env('BICTORYS_MERCHANT_SECRET_CODE'),
        'webhook_secret' => env('BICTORYS_WEBHOOK_SECRET'),
        'timeout' => (int) env('BICTORYS_TIMEOUT', 45),       // les payouts sont lents : 30 s minimum
    ],

    'feexpay' => [
        // Vide = automatique : sandbox (https://sandbox-api.feexpay.me) avec une clé test_key_…,
        // production (https://api-v2.feexpay.me) avec une clé fp_…
        'url' => env('FEEXPAY_API_URL'),
        'api_key' => env('FEEXPAY_API_KEY'),                  // clé PRIVÉE (test_key_… ou fp_…)
        'shop_id' => env('FEEXPAY_SHOP_ID'),                  // ID public de la boutique (champ "shop")
        'webhook_secret' => env('FEEXPAY_WEBHOOK_SECRET'),    // fxp_whsec_… (signature HMAC des webhooks)
        'timeout' => (int) env('FEEXPAY_TIMEOUT', 45),
        // Chemins de l'API v2 (docs.feexpay.me) ; {network} = code réseau du mode (free_sn, wave_sn…).
        'paths' => [
            'payin' => '/api/transactions/public/requesttopay/{network}',
            'status' => '/api/transactions/public/single/status/{reference}',
            'payout' => '/api/payouts/public/{network}',
            'payout_status' => '/api/payouts/status/public/{reference}',
        ],
    ],
];
