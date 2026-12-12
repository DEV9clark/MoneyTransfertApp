<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\Tariff;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Tarifs & frais par corridor (pays d'envoi → pays de destination), réservé à l'admin.
 * Chaque corridor a ses tranches : type (envoi / retrait), mode (tous / agence / mobile money),
 * frais fixes ou en pourcentage. Un corridor sans tranche d'envoi est fermé.
 */
class TariffController extends Controller
{
    private const FIELDS = ['origin_country_id', 'destination_country_id', 'type', 'payout_kind', 'fee_type', 'min_amount', 'max_amount', 'fee_amount', 'fee_percent'];

    public function index(Request $request)
    {
        $countries = Country::orderBy('name')->get(['id', 'name', 'code', 'currency', 'is_active']);
        $byId = $countries->keyBy('id');

        $tariffs = Tariff::orderBy('type')->orderByRaw('payout_kind IS NOT NULL')->orderBy('payout_kind')->orderBy('min_amount')->get();

        // Regroupement par corridor ; la grille générale (sans corridor) à part.
        $corridors = $tariffs->whereNotNull('origin_country_id')
            ->groupBy(fn ($t) => $t->origin_country_id . '-' . $t->destination_country_id)
            ->map(fn ($rows) => [
                'origin' => $byId[$rows->first()->origin_country_id] ?? null,
                'destination' => $byId[$rows->first()->destination_country_id] ?? null,
                'rows' => $rows->values(),
                'open' => $rows->contains('type', 'send'),
            ])
            ->sortBy(fn ($c) => optional($c['origin'])->name . ' ' . optional($c['destination'])->name)
            ->values();

        if ($request->filled('origin')) {
            $corridors = $corridors->filter(fn ($c) => (string) optional($c['origin'])->id === (string) $request->input('origin'))->values();
        }

        $general = $tariffs->whereNull('origin_country_id')->values();

        return view('tariffs.index', compact('corridors', 'general', 'countries'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        if ($error = $this->overlapError($data)) {
            return response()->json(['message' => $error], 422);
        }

        $tariff = Tariff::create($data);
        AuditLogger::log('tariff.created', $tariff, $data);

        return response()->json(['success' => true]);
    }

    public function update(Request $request, Tariff $tariff)
    {
        $data = $this->validated($request);
        if ($error = $this->overlapError($data, $tariff->id)) {
            return response()->json(['message' => $error], 422);
        }

        $before = $tariff->only(self::FIELDS);
        $tariff->update($data);
        AuditLogger::log('tariff.updated', $tariff, ['before' => $before, 'after' => $data]);

        return response()->json(['success' => true]);
    }

    public function destroy(Tariff $tariff)
    {
        AuditLogger::log('tariff.deleted', $tariff, $tariff->only(self::FIELDS));
        $tariff->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Copie une grille (un corridor, ou la grille générale) vers d'autres corridors.
     * Avec replace, la grille existante des corridors cibles est remplacée ; sinon les corridors
     * qui ont déjà des tranches sont ignorés.
     */
    public function copy(Request $request)
    {
        $data = $request->validate([
            'from_origin_id' => 'nullable|integer|exists:countries,id',
            'from_destination_id' => 'nullable|integer|exists:countries,id|required_with:from_origin_id',
            'targets' => 'required|array|min:1|max:100',
            'targets.*.origin_id' => 'required|integer|exists:countries,id',
            'targets.*.destination_id' => 'required|integer|exists:countries,id',
            'replace' => 'boolean',
        ]);

        $source = Tariff::corridor($data['from_origin_id'] ?? null, $data['from_destination_id'] ?? null)->get();
        if ($source->isEmpty()) {
            return response()->json(['message' => 'La grille source est vide.'], 422);
        }

        $copied = 0;
        $skipped = 0;
        DB::transaction(function () use ($data, $source, &$copied, &$skipped) {
            foreach ($data['targets'] as $target) {
                $existing = Tariff::corridor($target['origin_id'], $target['destination_id']);
                if ((clone $existing)->exists()) {
                    if (empty($data['replace'])) {
                        $skipped++;
                        continue;
                    }
                    (clone $existing)->delete();
                }
                foreach ($source as $row) {
                    Tariff::create(['origin_country_id' => $target['origin_id'], 'destination_country_id' => $target['destination_id']]
                        + $row->only(['type', 'payout_kind', 'fee_type', 'min_amount', 'max_amount', 'fee_amount', 'fee_percent']));
                }
                $copied++;
            }
        });

        AuditLogger::log('tariff.copied', null, ['from' => [$data['from_origin_id'] ?? null, $data['from_destination_id'] ?? null],
            'targets' => $data['targets'], 'replace' => !empty($data['replace'])]);

        return response()->json([
            'success' => true,
            'message' => "{$copied} corridor(s) mis à jour" . ($skipped ? ", {$skipped} ignoré(s) car déjà paramétré(s)" : '') . '.',
        ]);
    }

    /** Ferme un corridor : supprime toutes ses tranches. */
    public function destroyCorridor(Request $request)
    {
        $data = $request->validate([
            'origin_id' => 'required|integer|exists:countries,id',
            'destination_id' => 'required|integer|exists:countries,id',
        ]);
        $count = Tariff::corridor($data['origin_id'], $data['destination_id'])->count();
        Tariff::corridor($data['origin_id'], $data['destination_id'])->delete();
        AuditLogger::log('tariff.corridor_closed', null, $data + ['rows' => $count]);

        return response()->json(['success' => true]);
    }

    private function validated(Request $request): array
    {
        // Compatibilité : sans fee_type, la tranche reste en valeur fixe.
        if (!$request->filled('fee_type')) {
            $request->merge(['fee_type' => Tariff::FEE_FIXED]);
        }
        $request->merge(['payout_kind' => $request->input('payout_kind') ?: null]);

        $data = $request->validate([
            'origin_country_id' => 'nullable|integer|exists:countries,id|required_with:destination_country_id',
            'destination_country_id' => 'nullable|integer|exists:countries,id|required_with:origin_country_id',
            'type' => 'required|in:send,withdraw',
            'payout_kind' => ['nullable', Rule::in(Tariff::PAYOUT_KINDS)],
            'min_amount' => 'required|numeric|min:0',
            'max_amount' => 'nullable|numeric|gt:min_amount',
            'fee_type' => 'required|in:fixed,percent',
            'fee_amount' => 'exclude_unless:fee_type,fixed|required|numeric|min:0',
            'fee_percent' => 'exclude_unless:fee_type,percent|required|numeric|min:0.01|max:100',
        ], [
            'origin_country_id.required_with' => "Choisissez le pays d'envoi.",
            'destination_country_id.required_with' => 'Choisissez le pays de destination.',
        ]);

        return $data + ['origin_country_id' => null, 'destination_country_id' => null, 'fee_amount' => 0, 'fee_percent' => null];
    }

    /** Deux tranches d'un même corridor, type et mode ne doivent pas se chevaucher. */
    private function overlapError(array $data, ?int $ignoreId = null): ?string
    {
        $min = (float) $data['min_amount'];
        $max = isset($data['max_amount']) && $data['max_amount'] !== '' ? (float) $data['max_amount'] : null;

        $overlap = Tariff::corridor($data['origin_country_id'], $data['destination_country_id'])
            ->where('type', $data['type'])
            ->where('payout_kind', $data['payout_kind'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where(function ($q) use ($min) {
                $q->whereNull('max_amount')->orWhere('max_amount', '>=', $min);
            })
            ->when($max !== null, fn ($q) => $q->where('min_amount', '<=', $max))
            ->first();

        return $overlap
            ? 'Cette tranche chevauche une tranche existante (' . number_format($overlap->min_amount, 0, ',', ' ') . ' - '
                . ($overlap->max_amount !== null ? number_format($overlap->max_amount, 0, ',', ' ') : '∞') . ').'
            : null;
    }
}
