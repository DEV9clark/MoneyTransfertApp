<?php

namespace App\Http\Controllers\Api\Client;

use App\Exceptions\TransferException;
use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Client;
use App\Models\Transaction;
use App\Models\TransferMode;
use App\Services\Payments\PaymentService;
use App\Support\Phone;
use App\Services\ReceiptService;
use App\Services\TariffService;
use App\Services\TransactionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Transferts vus par le client : il prépare l'envoi, le paie en agence avec le code,
 * suit son statut et télécharge ses reçus.
 */
class TransferController extends Controller
{
    protected TransactionService $transactions;

    public function __construct(TransactionService $transactions)
    {
        $this->transactions = $transactions;
    }

    public function countries()
    {
        // Tous les pays (un client d'un pays désactivé doit pouvoir se connecter) ; l'app
        // ne propose comme destination / inscription que ceux où is_active = true.
        return response()->json(Country::orderByDesc('is_active')->orderBy('name')->get(Country::PUBLIC_FIELDS));
    }

    /**
     * Modes d'un pays : « payout » = comment le bénéficiaire reçoit, « payin » = comment payer dans l'app.
     * Public : utilisé aussi à l'inscription (choix du mode de réception préféré).
     */
    public function modes(Country $country)
    {
        return response()->json([
            'country_id' => $country->id,
            'payout' => TransferMode::where('country_id', $country->id)->payout()->get()->map->toApiArray()->values(),
            'payin' => TransferMode::where('country_id', $country->id)->payin()->get()->map->toApiArray()->values(),
        ]);
    }

    /**
     * Le bénéficiaire a-t-il un compte NISI'S avec un mode de réception préféré ?
     * On ne renvoie jamais son numéro de portefeuille, seulement le mode.
     */
    public function recipientPreference(Request $request)
    {
        $data = $request->validate([
            'country_id' => 'required|exists:countries,id',
            'phone' => 'required|string|max:20',
        ]);
        $country = Country::find($data['country_id']);
        $recipient = Client::where('phone', Phone::normalize($data['phone'], $country))
            ->where('country_id', $country->id)->whereNotNull('payout_mode_id')->with('payoutMode')->first();
        $mode = optional($recipient)->payoutMode;

        if (!$mode || !$mode->is_active || !$mode->payout_enabled) {
            return response()->json(['has_preference' => false]);
        }

        return response()->json([
            'has_preference' => true,
            'payout_mode' => $mode->toApiArray(),
            // Le numéro enregistré est différent de celui saisi : il sera utilisé sans être affiché.
            'uses_other_number' => $recipient->payout_account !== null
                && $recipient->payout_account !== Phone::normalize($data['phone'], $country),
        ]);
    }

    public function quote(Request $request, TariffService $tariffs)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            // Corridor : pays du client → pays du bénéficiaire, selon le mode de réception.
            'destination_country_id' => 'nullable|integer|exists:countries,id',
            'payout_mode_id' => 'nullable|integer|exists:transfer_modes,id',
        ]);

        return $this->handle(function () use ($request, $data, $tariffs) {
            $amount = round((float) $data['amount'], 2);
            $client = $request->user();
            $destination = Country::find($data['destination_country_id'] ?? null) ?? $client->country;
            $mode = !empty($data['payout_mode_id']) ? TransferMode::find($data['payout_mode_id']) : null;
            $fees = $tariffs->corridorFees($client->country, $destination, $amount, optional($mode)->kind ?? TransferMode::KIND_CASH);

            return response()->json([
                'amount' => $amount,
                'fee' => $fees['fee'],
                'withdraw_fee' => $fees['withdraw_fee'],
                'receive_amount' => $fees['receive_amount'],
                'total' => round($amount + $fees['fee'], 2),
                'currency' => config('transfer.default_currency', 'XOF'),
            ]);
        });
    }

    public function beneficiaries(Request $request)
    {
        return response()->json(['data' => $this->transactions->recentBeneficiaries($request->user())]);
    }

    public function index(Request $request)
    {
        $page = Transaction::where('client_id', $request->user()->id)
            ->where('type', Transaction::TYPE_SEND)
            ->with('destinationCountry')
            ->latest()
            ->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map->toClientArray()->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:1',
            'destination_country_id' => 'required|exists:countries,id',
            'recipient_name' => 'required|string|min:2|max:255',
            'recipient_phone' => 'required|string|max:20',
            'payout_mode_id' => 'nullable|integer|exists:transfer_modes,id',
            'payout_account' => 'nullable|string|max:20',
        ]);

        return $this->handle(function () use ($request, $data) {
            $tx = $this->transactions->createPreorder($request->user(), $data);

            return response()->json([
                'message' => "Envoi préparé. Payez-le dans l'application ou présentez le code {$tx->payment_code} à un agent.",
                'data' => $tx->toClientArray(),
            ], 201);
        });
    }

    public function show(Request $request, Transaction $transaction, PaymentService $payments)
    {
        $this->authorizeOwner($request, $transaction);

        // Paiement in-app en attente : on interroge l'agrégateur (le webhook peut tarder).
        if ($transaction->payin_status === 'pending') {
            try {
                $transaction = $payments->refreshPayin($transaction);
            } catch (\Throwable $e) {
                Log::warning('[Client\\TransferController] statut paiement indisponible', ['id' => $transaction->id, 'error' => $e->getMessage()]);
            }
        }

        return response()->json(['data' => $transaction->fresh()->toClientArray()]);
    }

    /** Paiement du pré-envoi dans l'application (mobile money ou carte via Bictorys / FeexPay). */
    public function pay(Request $request, Transaction $transaction, PaymentService $payments)
    {
        $this->authorizeOwner($request, $transaction);
        $data = $request->validate([
            'payin_mode_id' => 'required|integer|exists:transfer_modes,id',
            'phone' => 'nullable|string|max:20',
        ]);

        return $this->handle(function () use ($request, $transaction, $data, $payments) {
            $client = $request->user();
            $mode = TransferMode::findOrFail($data['payin_mode_id']);
            [$tx, $message] = $payments->startPayin($client, $transaction, $mode, $data['phone'] ?? $client->phone);

            return response()->json([
                'message' => $tx->status === Transaction::STATUS_AWAITING_PAYMENT
                    ? ($message ?: 'Paiement demandé. Validez-le sur votre téléphone.')
                    : 'Paiement reçu. Le bénéficiaire est prévenu.',
                'data' => $tx->toClientArray(),
            ]);
        });
    }

    public function cancel(Request $request, Transaction $transaction)
    {
        $this->authorizeOwner($request, $transaction);

        return $this->handle(function () use ($request, $transaction) {
            $tx = $this->transactions->cancelPreorder($transaction, $request->user());

            return response()->json(['message' => 'Envoi annulé.', 'data' => $tx->toClientArray()]);
        });
    }

    public function receipt(Request $request, Transaction $transaction, string $kind, ReceiptService $receipts)
    {
        $this->authorizeOwner($request, $transaction);

        return $this->handle(function () use ($transaction, $kind, $receipts) {
            $pdf = $receipts->render($transaction, $kind);

            return response($pdf['content'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $pdf['filename'] . '"',
                'Cache-Control' => 'private, no-store',
            ]);
        });
    }

    private function authorizeOwner(Request $request, Transaction $transaction): void
    {
        if ((int) $transaction->client_id !== (int) $request->user()->id || $transaction->type !== Transaction::TYPE_SEND) {
            abort(response()->json(['message' => 'Transfert introuvable.'], 404));
        }
    }

    private function handle(callable $action)
    {
        try {
            return $action();
        } catch (TransferException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatus());
        } catch (\Throwable $e) {
            Log::error('[Client\\TransferController] ' . $e->getMessage(), ['exception' => $e]);

            return response()->json(['message' => 'Erreur interne. Réessayez plus tard.'], 500);
        }
    }
}
