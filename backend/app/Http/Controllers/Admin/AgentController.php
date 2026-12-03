<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\TransferException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Wallet;
use App\Services\AuditLogger;
use App\Services\TransactionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Gestion des utilisateurs (agents et admins) par l'administrateur :
 * création, modification, affectation de pays, activation, rechargement du float.
 */
class AgentController extends Controller
{
    public function index()
    {
        return response()->json(
            User::with(['wallet', 'countryRef'])->orderBy('name')->get()
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'phone_number' => 'nullable|string|max:20|unique:users,phone_number',
            'country' => 'nullable|string|max:100',
            'country_id' => 'nullable|exists:countries,id',
            'role' => 'nullable|in:agent,admin',
            'currency' => 'nullable|string|size:3',
        ], [
            'email.unique' => 'Cet e-mail est déjà utilisé.',
            'phone_number.unique' => 'Ce numéro est déjà utilisé par un autre utilisateur.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'phone_number' => $data['phone_number'] ?? null,
                'country' => $data['country'] ?? optional(\App\Models\Country::find($data['country_id'] ?? null))->name,
                'country_id' => $data['country_id'] ?? null,
                'role' => $data['role'] ?? 'agent',
                'is_active' => true,
            ]);

            Wallet::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'type' => Wallet::TYPE_AGENT,
                'currency' => strtoupper($data['currency'] ?? 'XOF'),
                'balance' => 0,
            ]);

            return $user;
        });

        AuditLogger::log('agent.created', $user);

        return response()->json($user->load(['wallet', 'countryRef']), 201);
    }

    /**
     * Modifier un utilisateur : nom, e-mail, téléphone, rôle, pays et (option) nouveau mot de passe.
     * Le téléphone de l'admin d'un pays est le numéro communiqué par SMS aux clients de ce pays.
     */
    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|string|email|max:255|unique:users,email,' . $user->id,
            'phone_number' => 'sometimes|nullable|string|max:20|unique:users,phone_number,' . $user->id,
            'country_id' => 'sometimes|nullable|exists:countries,id',
            'role' => 'sometimes|in:agent,admin',
            'password' => 'sometimes|nullable|string|min:8',
        ], [
            'email.unique' => 'Cet e-mail est déjà utilisé.',
            'phone_number.unique' => 'Ce numéro est déjà utilisé par un autre utilisateur.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
        ]);

        // Garde-fous : l'admin ne peut pas se retirer ses propres droits,
        // et il doit toujours rester au moins un admin actif.
        if (($data['role'] ?? $user->role) !== 'admin' && $user->isAdmin()) {
            if ($user->id === $request->user()->id) {
                return response()->json(['message' => 'Vous ne pouvez pas retirer votre propre rôle administrateur.'], 422);
            }
            if ($this->isLastActiveAdmin($user)) {
                return response()->json(['message' => 'Il doit rester au moins un administrateur actif.'], 422);
            }
        }

        if (array_key_exists('country_id', $data)) {
            $data['country'] = optional(\App\Models\Country::find($data['country_id']))->name;
        }

        $newPassword = $data['password'] ?? null;
        unset($data['password']);

        $fields = ['name', 'email', 'phone_number', 'country_id', 'role'];
        $before = $user->only($fields);
        $user->update($data);

        if ($newPassword) {
            $user->forceFill(['password' => Hash::make($newPassword)])->save();
            $user->tokens()->delete(); // l'agent devra se reconnecter sur ses appareils
        }

        AuditLogger::log('agent.updated', $user, [
            'before' => $before,
            'after' => $user->only($fields),
            'password_reset' => (bool) $newPassword,
        ]);

        return response()->json($user->load(['wallet', 'countryRef']));
    }

    private function isLastActiveAdmin(User $user): bool
    {
        return $user->isAdmin() && $user->is_active
            && User::where('role', 'admin')->where('is_active', true)->where('id', '!=', $user->id)->doesntExist();
    }

    public function updateStatus(Request $request, User $user)
    {
        $data = $request->validate(['is_active' => 'required|boolean']);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'Vous ne pouvez pas désactiver votre propre compte.'], 422);
        }
        if (!$data['is_active'] && $this->isLastActiveAdmin($user)) {
            return response()->json(['message' => 'Il doit rester au moins un administrateur actif.'], 422);
        }

        $user->update(['is_active' => $data['is_active']]);
        if (!$data['is_active']) {
            $user->tokens()->delete();
        }

        AuditLogger::log($data['is_active'] ? 'agent.activated' : 'agent.deactivated', $user);

        return response()->json($user->load('wallet'));
    }

    public function topup(Request $request, User $user, TransactionService $service)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:1|max:1000000000',
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $transaction = $service->topup($request->user(), $user, (float) $data['amount'], $data['note'] ?? null);
        } catch (TransferException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getStatus());
        }

        return response()->json([
            'message' => 'Portefeuille rechargé.',
            'data' => $transaction,
            'balance' => $user->wallet()->first()->balance,
        ]);
    }
}
