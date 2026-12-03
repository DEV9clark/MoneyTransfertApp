<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\TransferException;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Country;
use App\Models\Transaction;
use App\Models\TransferMode;
use App\Services\AuditLogger;
use App\Services\Payments\PaymentService;
use App\Services\TransactionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paramètres > Modes de transfert (admin) : par pays, quels modes le bénéficiaire peut choisir
 * pour recevoir (versement) et l'expéditeur pour payer dans l'app (encaissement).
 * + actions sur les versements mobile money (relance, passage en retrait agence).
 */
class TransferModeController extends Controller
{
    private const AUDIT_FIELDS = ['country_id', 'code', 'label', 'kind', 'provider', 'channel', 'payout_enabled', 'payin_enabled', 'is_active', 'sort_order'];

    public function index(PaymentService $payments)
    {
        $countries = Country::with(['transferModes' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])
            ->orderByDesc('is_active')->orderBy('name')->get();

        $failedPayouts = Transaction::where('status', Transaction::STATUS_PENDING)
            ->whereIn('payout_status', ['failed', 'processing'])
            ->with(['payoutMode', 'destinationCountry', 'client'])
            ->latest()->limit(50)->get();

        return view('transfer-modes.index', [
            'countries' => $countries,
            'providers' => $payments->providersStatus(),
            'channels' => TransferMode::CHANNELS,
            'failedPayouts' => $failedPayouts,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $mode = TransferMode::create($data);
        AuditLogger::log('transfer_mode.created', $mode, $data);

        return response()->json(['success' => true, 'mode' => $mode]);
    }

    public function update(Request $request, TransferMode $mode)
    {
        $data = $this->validated($request, $mode);
        $before = $mode->only(self::AUDIT_FIELDS);
        $mode->update($data);
        AuditLogger::log('transfer_mode.updated', $mode, ['before' => $before, 'after' => $mode->only(self::AUDIT_FIELDS)]);

        return response()->json(['success' => true, 'mode' => $mode->fresh()]);
    }

    public function destroy(TransferMode $mode)
    {
        $used = Transaction::where('payout_mode_id', $mode->id)->exists() || Client::where('payout_mode_id', $mode->id)->exists();
        if ($used) {
            return response()->json([
                'message' => 'Ce mode est déjà utilisé (envois ou préférences clients) : désactivez-le plutôt que de le supprimer.',
            ], 422);
        }

        AuditLogger::log('transfer_mode.deleted', $mode, $mode->only(self::AUDIT_FIELDS));
        $mode->delete();

        return response()->json(['success' => true]);
    }

    public function retryPayout(Request $request, Transaction $transaction, PaymentService $payments)
    {
        try {
            $tx = $payments->retryPayout($transaction, $request->user(), $request->boolean('force'));
        } catch (TransferException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatus());
        }

        $message = $tx->status === Transaction::STATUS_COMPLETED
            ? 'Versement effectué.'
            : ($tx->payout_status === 'failed' ? 'Nouvel échec : ' . $tx->payout_error : 'Versement demandé, en attente de confirmation.');

        return response()->json(['message' => $message, 'payout_status' => $tx->payout_status, 'status' => $tx->status]);
    }

    public function switchToCash(Request $request, Transaction $transaction, TransactionService $transactions)
    {
        try {
            $transactions->switchToCashPickup($transaction, $request->user());
        } catch (TransferException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatus());
        }

        return response()->json(['message' => 'Le bénéficiaire retirera en agence : un nouveau code de retrait lui a été envoyé par SMS.']);
    }

    private function validated(Request $request, ?TransferMode $mode = null): array
    {
        $request->merge([
            'code' => strtolower(preg_replace('/[^a-z0-9_]/i', '_', trim((string) $request->input('code')))),
            'channel' => trim((string) $request->input('channel')) ?: null,
            'payout_enabled' => $request->boolean('payout_enabled'),
            'payin_enabled' => $request->boolean('payin_enabled'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $data = $request->validate([
            'country_id' => 'required|exists:countries,id',
            'code' => ['required', 'string', 'max:40',
                Rule::unique('transfer_modes', 'code')->where('country_id', $request->input('country_id'))->ignore(optional($mode)->id)],
            'label' => 'required|string|max:60',
            'kind' => ['required', Rule::in(TransferMode::KINDS)],
            'provider' => ['required', Rule::in(TransferMode::PROVIDERS)],
            'channel' => 'nullable|string|max:40|regex:/^[a-z0-9_]+$/',
            'payout_enabled' => 'boolean',
            'payin_enabled' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer|min:0|max:999',
        ], [
            'code.unique' => 'Ce code existe déjà pour ce pays.',
            'channel.regex' => 'Le code réseau ne contient que des minuscules, chiffres et « _ » (ex. wave_money, free_sn).',
        ]);

        // Cohérence : NISI'S Direct = retrait / paiement en agence ; agrégateur = code réseau obligatoire.
        $errors = [];
        if ($data['provider'] === TransferMode::PROVIDER_NISIS) {
            if ($data['kind'] !== TransferMode::KIND_CASH) {
                $errors['kind'] = ["NISI'S Direct correspond au retrait en agence (espèces)."];
            }
            if ($data['payin_enabled']) {
                $errors['payin_enabled'] = ["Le paiement en agence existe déjà (code de paiement) : pas de paiement in-app pour NISI'S Direct."];
            }
            $data['channel'] = null;
        } else {
            if ($data['kind'] === TransferMode::KIND_CASH) {
                $errors['kind'] = ['Un agrégateur verse sur mobile money ou encaisse par carte, pas en espèces.'];
            }
            if (!$data['channel']) {
                $errors['channel'] = ["Indiquez le code réseau de l'agrégateur (ex. wave_money, free_sn)."];
            }
            if ($data['kind'] === TransferMode::KIND_CARD && $data['payout_enabled']) {
                $errors['payout_enabled'] = ['Pas de versement sur carte : activez seulement le paiement in-app.'];
            }
        }
        if (!$data['payout_enabled'] && !$data['payin_enabled']) {
            $errors['payout_enabled'] = ['Activez au moins la réception ou le paiement in-app.'];
        }
        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
