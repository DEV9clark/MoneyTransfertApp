<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Liste complète des transactions (bouton « Voir tout » du tableau de bord), avec filtres.
 * Un agent ne voit que ses transactions (envoyées ou payées par lui), l'admin voit tout.
 */
class TransactionListController extends Controller
{
    public const STATUSES = [
        Transaction::STATUS_AWAITING_PAYMENT => 'Awaiting payment',
        Transaction::STATUS_PENDING => 'Pending withdrawal',
        Transaction::STATUS_COMPLETED => 'Completed',
        Transaction::STATUS_CANCELLED => 'Cancelled',
        Transaction::STATUS_EXPIRED => 'Expired',
    ];

    public const TYPES = [
        Transaction::TYPE_SEND => 'Transfer',
        Transaction::TYPE_TOPUP => 'Wallet top-up',
    ];

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $query = $this->query($request->user(), $filters);

        // Totaux sur l'ensemble filtré (pas seulement la page affichée), par devise.
        $totals = (clone $query)->reorder()
            ->selectRaw('currency, COUNT(*) as n, SUM(amount) as amount, SUM(fee_amount) as fees')
            ->groupBy('currency')->get();

        $transactions = $query->with(['client', 'destinationCountry', 'originCountry', 'creator', 'payer', 'payoutMode'])
            ->paginate($filters['per_page'])
            ->withQueryString();

        $isAdmin = $request->user()->isAdmin();

        return view('transactions.index', [
            'transactions' => $transactions,
            'filters' => $filters,
            'totals' => $totals,
            'countries' => Country::orderBy('name')->get(['id', 'name']),
            'agents' => $isAdmin ? User::orderBy('name')->get(['id', 'name', 'role']) : collect(),
            'statuses' => self::STATUSES,
            'types' => self::TYPES,
            'isAdmin' => $isAdmin,
        ]);
    }

    /** Export CSV (Excel) des transactions filtrées. */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $query = $this->query($request->user(), $filters)->with(['client', 'destinationCountry', 'originCountry', 'creator', 'payer', 'payoutMode']);

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM : accents corrects dans Excel
            fputcsv($out, ['Date', 'Référence', 'Type', 'Statut', 'Canal', 'Client', 'Tél. client', 'Bénéficiaire', 'Tél. bénéficiaire',
                'Pays d\'envoi', 'Destination', 'Mode de réception', 'N° portefeuille', 'Statut versement', 'Montant', 'Frais', 'Total', 'Frais de retrait', 'Devise', 'Agent envoi', 'Agent paiement', 'Payé le'], ';');

            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $t) {
                    fputcsv($out, [
                        optional($t->created_at)->format('d/m/Y H:i'),
                        $t->reference,
                        self::TYPES[$t->type] ?? $t->type,
                        self::STATUSES[$t->status] ?? $t->status,
                        $t->channel,
                        optional($t->client)->name,
                        optional($t->client)->phone,
                        $t->recipient_name,
                        $t->recipient_phone,
                        optional($t->originCountry)->name,
                        optional($t->destinationCountry)->name ?? $t->destination,
                        optional($t->payoutMode)->label,
                        $t->payout_account,
                        $t->payout_status,
                        $t->amount,
                        $t->fee_amount,
                        $t->total_amount,
                        $t->withdraw_fee,
                        $t->currency,
                        optional($t->creator)->name,
                        optional($t->payer)->name,
                        optional($t->paid_at)->format('d/m/Y H:i'),
                    ], ';');
                }
            });
            fclose($out);
        }, 'transactions-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:' . implode(',', array_keys(self::STATUSES)),
            'type' => 'nullable|in:' . implode(',', array_keys(self::TYPES)),
            'country' => 'nullable|integer',
            'origin' => 'nullable|integer',
            'agent' => 'nullable|integer',
            'channel' => 'nullable|in:' . Transaction::CHANNEL_AGENT . ',' . Transaction::CHANNEL_CLIENT_APP,
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'per_page' => 'nullable|integer|in:25,50,100',
        ]);

        return array_merge([
            'q' => null, 'status' => null, 'type' => null, 'country' => null, 'origin' => null, 'agent' => null,
            'channel' => null, 'from' => null, 'to' => null,
        ], array_filter($data, fn ($v) => $v !== null && $v !== ''), ['per_page' => (int) ($data['per_page'] ?? 25)]);
    }

    private function query(User $user, array $f): Builder
    {
        return Transaction::visibleTo($user)
            ->when($f['q'], function (Builder $q, $term) {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
                $digits = preg_replace('/\D/', '', $term);
                $q->where(function (Builder $w) use ($like, $digits) {
                    $w->where('reference', 'like', $like)
                        ->orWhere('payment_code', 'like', $like)
                        ->orWhere('recipient_name', 'like', $like)
                        ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like));
                    if (strlen($digits) >= 4) {
                        $w->orWhere('recipient_phone', 'like', "%{$digits}%")
                            ->orWhereHas('client', fn ($c) => $c->where('phone', 'like', "%{$digits}%"));
                    }
                });
            })
            ->when($f['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($f['type'], fn ($q, $v) => $q->where('type', $v))
            ->when($f['country'], fn ($q, $v) => $q->where('destination_country_id', $v))
            ->when($f['origin'], fn ($q, $v) => $q->where('origin_country_id', $v))
            ->when($f['channel'], fn ($q, $v) => $q->where('channel', $v))
            ->when($f['from'], fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['to'], fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            // Filtre agent : admin uniquement (un agent est déjà limité à ses transactions)
            ->when($user->isAdmin() && $f['agent'], fn ($q) => $q->where(function ($w) use ($f) {
                $w->where('created_by', $f['agent'])->orWhere('paid_by', $f['agent']);
            }));
    }
}
