<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Notifications des agrégateurs (paiement in-app confirmé / versement effectué).
 * URL à déclarer chez l'agrégateur : https://<votre-domaine>/api/webhooks/payments/bictorys (ou feexpay).
 */
class PaymentWebhookController extends Controller
{
    public function handle(Request $request, string $provider, PaymentService $payments)
    {
        try {
            $ok = $payments->handleWebhook($provider, $request);
        } catch (\Throwable $e) {
            Log::error('[PaymentWebhook] erreur', ['provider' => $provider, 'error' => $e->getMessage()]);

            // 500 : l'agrégateur réessaiera plus tard.
            return response()->json(['received' => false], 500);
        }

        return $ok ? response()->json(['received' => true]) : response()->json(['message' => 'Unauthorized'], 401);
    }
}
