<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Paramètres > Utilisateurs (admin) : liste filtrable par pays / rôle.
 * Les actions (créer, modifier, affecter un pays, activer, recharger) appellent AgentController.
 */
class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        $countries = Country::orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'code', 'is_active', 'currency']);

        $users = User::with(['wallet', 'countryRef'])
            ->when($request->filled('country'), function ($q) use ($request) {
                $request->input('country') === 'none'
                    ? $q->whereNull('country_id')
                    : $q->where('country_id', (int) $request->input('country'));
            })
            ->when(in_array($request->input('role'), ['admin', 'agent'], true), fn ($q) => $q->where('role', $request->input('role')))
            ->orderByDesc('is_active')->orderBy('role')->orderBy('name')
            ->get();

        $unassigned = User::whereNull('country_id')->count();

        return view('users.index', compact('users', 'countries', 'unassigned'));
    }
}
