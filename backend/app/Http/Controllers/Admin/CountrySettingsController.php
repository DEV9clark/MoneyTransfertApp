<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Services\AuditLogger;
use App\Services\CountryContact;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Paramètres > Pays (back-office). Consultation pour tous les agents,
 * modification réservée aux admins (middleware "admin" sur les routes d'écriture).
 */
class CountrySettingsController extends Controller
{
    private const AUDIT_FIELDS = ['name', 'code', 'currency', 'phone_code', 'is_active', 'contact_phone'];

    public function index(CountryContact $contacts)
    {
        $countries = Country::withCount([
                'users as agents_count' => fn ($q) => $q->whereIn('role', ['admin', 'agent']),
                'clients',
            ])
            ->orderByDesc('is_active')->orderBy('name')
            ->get()
            ->each(function (Country $country) use ($contacts) {
                // Numéro réellement utilisé dans les SMS (paramétré, sinon admin/agent du pays, sinon société).
                $country->effective_contact = $contacts->phoneFor($country);
            });

        return view('countries.index', compact('countries'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $country = Country::create($data);
        // Chaque nouveau pays propose au moins le retrait en agence (NISI'S Direct).
        \App\Models\TransferMode::seedDefaults($country);
        AuditLogger::log('country.created', $country, $data);

        return response()->json(['success' => true, 'country' => $country]);
    }

    public function update(Request $request, Country $country)
    {
        $data = $this->validated($request, $country);
        $before = $country->only(self::AUDIT_FIELDS);
        $country->update($data);
        AuditLogger::log('country.updated', $country, ['before' => $before, 'after' => $data]);

        return response()->json(['success' => true, 'country' => $country->fresh()]);
    }

    public function destroy(Country $country)
    {
        if ($country->isUsed()) {
            return response()->json([
                'message' => "Ce pays est utilisé (agents, clients ou transactions) : désactivez-le plutôt que de le supprimer.",
            ], 422);
        }

        AuditLogger::log('country.deleted', $country, $country->only(self::AUDIT_FIELDS));
        $country->delete();

        return response()->json(['success' => true]);
    }

    private function validated(Request $request, ?Country $country = null): array
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'currency' => strtoupper(trim((string) $request->input('currency'))),
            'phone_code' => ltrim(trim((string) $request->input('phone_code')), '+') ?: null,
            'contact_phone' => trim((string) $request->input('contact_phone')) ?: null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return $request->validate([
            'name' => 'required|string|max:100',
            'code' => ['required', 'regex:/^[A-Z]{2}$/', Rule::unique('countries', 'code')->ignore(optional($country)->id)],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'phone_code' => ['nullable', 'regex:/^\d{1,4}$/'],
            'contact_phone' => ['nullable', 'regex:/^\+?[\d\s.\-]{6,25}$/'],
            'is_active' => 'boolean',
        ], [
            'code.regex' => 'Le code pays doit faire 2 lettres (ISO, ex. SN).',
            'code.unique' => 'Ce code pays existe déjà.',
            'name.required' => 'Le nom du pays est obligatoire.',
            'code.required' => 'Le code pays est obligatoire.',
            'currency.required' => 'La devise est obligatoire.',
            'currency.regex' => 'La devise doit faire 3 lettres (ISO, ex. XOF).',
            'phone_code.regex' => "L'indicatif doit contenir 1 à 4 chiffres (ex. 221).",
            'contact_phone.regex' => 'Numéro de contact invalide.',
        ]);
    }
}
