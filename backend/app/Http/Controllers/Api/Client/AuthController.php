<?php

namespace App\Http\Controllers\Api\Client;

use App\Exceptions\TransferException;
use App\Http\Controllers\Controller;
use App\Services\ClientAuthService;
use Illuminate\Http\Request;

/**
 * Authentification de l'application client : téléphone + code PIN.
 */
class AuthController extends Controller
{
    protected ClientAuthService $auth;

    public function __construct(ClientAuthService $auth)
    {
        $this->auth = $auth;
    }

    /** Ce numéro a-t-il déjà un compte ? Oriente l'app vers « PIN » ou « inscription ». */
    public function check(Request $request)
    {
        $data = $this->phoneRules($request);

        return $this->handle(function () use ($data) {
            [, $national] = $this->auth->resolvePhone((int) $data['country_id'], $data['phone']);
            $client = $this->auth->findClient($national);

            return response()->json(['registered' => (bool) ($client && $client->hasAppAccess())]);
        });
    }

    public function requestOtp(Request $request)
    {
        $data = $request->validate([
            'country_id' => 'required|integer',
            'phone' => 'required|string|max:20',
            'purpose' => 'required|in:register,reset_pin',
        ]);

        return $this->handle(function () use ($data) {
            [$country, $national] = $this->auth->resolvePhone((int) $data['country_id'], $data['phone']);
            $debugCode = $this->auth->sendOtp($country, $national, $data['purpose']);

            $response = [
                'message' => 'Un code de vérification a été envoyé par SMS.',
                'expires_in_minutes' => (int) config('transfer.client.otp_ttl_minutes', 10),
            ];
            if ($debugCode !== null) {
                $response['debug_code'] = $debugCode;
            }

            return response()->json($response);
        });
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'country_id' => 'required|integer',
            'phone' => 'required|string|max:20',
            'otp' => 'required|string|max:10',
            'name' => 'required|string|min:2|max:255',
            'pin' => 'required|string|size:4|confirmed',
            'payout_mode_id' => 'nullable|integer|exists:transfer_modes,id',
            'payout_account' => 'nullable|string|max:20',
        ]);

        return $this->handle(function () use ($data) {
            [$country, $national] = $this->auth->resolvePhone((int) $data['country_id'], $data['phone']);
            $client = $this->auth->register($country, $national, $data['otp'], $data['name'], $data['pin']);
            // Mode de réception préféré choisi dès l'inscription (facultatif, modifiable ensuite).
            if (!empty($data['payout_mode_id'])) {
                $this->applyPayoutPreference($client, $data['payout_mode_id'], $data['payout_account'] ?? null);
            }

            return $this->tokenResponse($client, 201);
        });
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'country_id' => 'required|integer',
            'phone' => 'required|string|max:20',
            'pin' => 'required|string|size:4',
        ]);

        return $this->handle(function () use ($data) {
            [, $national] = $this->auth->resolvePhone((int) $data['country_id'], $data['phone']);
            $client = $this->auth->login($national, $data['pin']);

            return $this->tokenResponse($client);
        });
    }

    public function resetPin(Request $request)
    {
        $data = $request->validate([
            'country_id' => 'required|integer',
            'phone' => 'required|string|max:20',
            'otp' => 'required|string|max:10',
            'pin' => 'required|string|size:4|confirmed',
        ]);

        return $this->handle(function () use ($data) {
            [, $national] = $this->auth->resolvePhone((int) $data['country_id'], $data['phone']);
            $client = $this->auth->resetPin($national, $data['otp'], $data['pin']);

            return $this->tokenResponse($client);
        });
    }

    public function me(Request $request)
    {
        return response()->json($this->profile($request->user()));
    }

    public function updateProfile(Request $request)
    {
        $data = $request->validate([
            'name' => 'sometimes|string|min:2|max:255',
            'email' => 'sometimes|nullable|email|max:255',
            'payout_mode_id' => 'sometimes|nullable|integer|exists:transfer_modes,id',
            'payout_account' => 'sometimes|nullable|string|max:20',
        ]);
        $client = $request->user();

        if (array_key_exists('payout_mode_id', $data)) {
            $error = $this->applyPayoutPreference($client, $data['payout_mode_id'], $data['payout_account'] ?? null);
            if ($error) {
                return response()->json(['message' => $error, 'errors' => ['payout_mode_id' => [$error]]], 422);
            }
        }
        unset($data['payout_mode_id'], $data['payout_account']);
        $client->update($data);

        return response()->json($this->profile($client->fresh()));
    }

    public function changePin(Request $request)
    {
        $data = $request->validate([
            'current_pin' => 'required|string|size:4',
            'pin' => 'required|string|size:4|confirmed',
        ]);

        return $this->handle(function () use ($request, $data) {
            $this->auth->changePin($request->user(), $data['current_pin'], $data['pin']);

            return response()->json(['message' => 'Code PIN modifié.']);
        });
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json(['message' => 'Déconnecté.']);
    }

    // ---------------------------------------------------------------------

    private function phoneRules(Request $request): array
    {
        return $request->validate([
            'country_id' => 'required|integer',
            'phone' => 'required|string|max:20',
        ]);
    }

    private function tokenResponse($client, int $status = 200)
    {
        return response()->json([
            'access_token' => $client->createToken('client-app', ['client'])->plainTextToken,
            'token_type' => 'Bearer',
            'client' => $this->profile($client),
        ], $status);
    }

    private function profile($client): array
    {
        $client->loadMissing(['country', 'payoutMode']);

        return [
            'uuid' => $client->uuid,
            'name' => $client->name,
            'phone' => $client->phone,
            'email' => $client->email,
            'country_id' => $client->country_id,
            'country' => optional($client->country)->name,
            'phone_code' => optional($client->country)->phone_code,
            'has_id_document' => $client->id_number !== null,
            'payout_mode' => $client->payoutMode ? $client->payoutMode->toApiArray() : null,
            'payout_account' => $client->payout_account,
        ];
    }

    /**
     * Enregistre le mode de réception préféré du client (dans SON pays).
     * Renvoie un message d'erreur, ou null si tout va bien.
     */
    private function applyPayoutPreference($client, $modeId, ?string $account): ?string
    {
        if (!$modeId) {
            $client->update(['payout_mode_id' => null, 'payout_account' => null]);

            return null;
        }

        $mode = \App\Models\TransferMode::find($modeId);
        if (!$mode || (int) $mode->country_id !== (int) $client->country_id || !$mode->is_active || !$mode->payout_enabled) {
            return "Ce mode de réception n'est pas disponible dans votre pays.";
        }

        $client->loadMissing('country');
        $number = null;
        if ($mode->needsAccount()) {
            $number = \App\Support\Phone::normalize(trim((string) $account) !== '' ? $account : $client->phone, $client->country);
            if (!\App\Support\Phone::isPlausible($number)) {
                return "Numéro {$mode->label} invalide.";
            }
        }

        $client->update(['payout_mode_id' => $mode->id, 'payout_account' => $number]);
        \App\Services\AuditLogger::log('client.payout_preference', $client, ['mode' => $mode->code]);

        return null;
    }

    private function handle(callable $action)
    {
        try {
            return $action();
        } catch (TransferException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatus());
        }
    }
}
