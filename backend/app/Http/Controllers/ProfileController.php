<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * "Mon profil" : chaque utilisateur du back-office gère son nom, son téléphone et son mot de passe.
 * Le rôle, le pays et l'e-mail sont gérés par l'admin (Paramètres > Utilisateurs).
 */
class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load(['countryRef', 'wallet']);

        return view('profile.show', compact('user'));
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'phone_number' => 'nullable|string|max:20|regex:/^\+?[\d\s.\-]{6,20}$/|unique:users,phone_number,' . $user->id,
        ], [
            'phone_number.unique' => 'Ce numéro est déjà utilisé par un autre utilisateur.',
            'phone_number.regex' => 'Numéro de téléphone invalide.',
        ]);
        if (array_key_exists('phone_number', $data)) {
            $data['phone_number'] = $data['phone_number'] ? trim($data['phone_number']) : null;
        }

        $before = $user->only(['name', 'phone_number']);
        $user->update($data);
        AuditLogger::log('profile.updated', $user, ['before' => $before, 'after' => $user->only(['name', 'phone_number'])]);

        return response()->json(['success' => true, 'message' => 'Profil mis à jour.']);
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed|different:current_password',
        ], [
            'password.confirmed' => 'La confirmation ne correspond pas au nouveau mot de passe.',
            'password.min' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.',
            'password.different' => "Le nouveau mot de passe doit être différent de l'actuel.",
        ]);

        if (!Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'message' => 'Mot de passe actuel incorrect.',
                'errors' => ['current_password' => ['Mot de passe actuel incorrect.']],
            ], 422);
        }

        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        // Déconnecte les autres appareils (jetons API) ; la session web en cours reste ouverte.
        $user->tokens()->delete();
        AuditLogger::log('profile.password_changed', $user);

        return response()->json(['success' => true, 'message' => 'Mot de passe modifié.']);
    }
}
