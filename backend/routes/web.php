<?php

use App\Http\Controllers\Admin\AgentController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\CountryController;
use App\Http\Controllers\Api\PreorderController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\TariffController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TransactionListController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\CountrySettingsController;
use App\Http\Controllers\WebAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Back-office web (session + CSRF)
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('login');
});
Route::get('/login', function () {
    return view('login');
})->name('login');

Route::post('/login', [WebAuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [WebAuthController::class, 'logout'])->name('logout');

// Language Switch
Route::get('/lang/{locale}', [App\Http\Controllers\LanguageController::class, 'switch'])->name('lang.switch');

// Page de retour après un paiement par carte / page hébergée de l'agrégateur (client de l'app, non connecté)
Route::get('payments/return', fn () => view('payments.return'))->name('payments.return');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');

    Route::get('/clients', function () {
        return view('clients.index');
    })->name('clients.index');

    // Liste complète des transactions (« Voir tout » du tableau de bord) + export CSV
    Route::get('/transactions/history', [TransactionListController::class, 'index'])->name('transactions.index');
    Route::get('/transactions/history/export', [TransactionListController::class, 'export'])
        ->middleware('throttle:10,1')->name('transactions.export');

    Route::get('/transactions', function () {
        return view('transactions.create');
    })->name('transactions.create');

    // Reçus PDF (ouverts dans un nouvel onglet pour impression)
    Route::get('/transactions/{transaction:uuid}/receipt/{kind}', [ReceiptController::class, 'show'])
        ->where('kind', 'deposit|withdrawal')
        ->name('transactions.receipt');

    // Endpoints JSON utilisés par les pages Blade (session + CSRF).
    // Préfixe distinct de /api : sinon ces routes écraseraient celles de l'API mobile (jeton Bearer).
    Route::prefix('bo-api')->group(function () {
        Route::get('countries', [CountryController::class, 'index']);
        // Modes de réception d'un pays (formulaire d'envoi au guichet)
        Route::get('countries/{country}/modes', [\App\Http\Controllers\Api\Client\TransferController::class, 'modes']);
        Route::get('clients/search', [ClientController::class, 'search']);
        Route::apiResource('clients', ClientController::class);

        Route::get('transactions', [TransactionController::class, 'history']);
        Route::get('transactions/stats', [TransactionController::class, 'stats']);
        Route::get('transactions/pending-count', [TransactionController::class, 'pendingCount']);
        Route::get('transactions/pending-list', [TransactionController::class, 'pendingList']);
        Route::post('transactions/calculate-fees', [TransactionController::class, 'calculateFees']);
        Route::post('transactions', [TransactionController::class, 'transfer']);

        Route::middleware('throttle:withdrawal')->group(function () {
            Route::post('transactions/verify', [TransactionController::class, 'verifyCode']);
            Route::post('transactions/withdraw', [TransactionController::class, 'withdraw']);
        });

        Route::post('preorders/lookup', [PreorderController::class, 'lookup'])->middleware('throttle:30,1');
        Route::post('preorders/confirm', [PreorderController::class, 'confirm']);

        Route::post('transactions/{transaction:uuid}/cancel', [TransactionController::class, 'cancel']);
        Route::post('transactions/{transaction:uuid}/resend-code', [TransactionController::class, 'resendCode'])
            ->middleware('throttle:3,60');

        Route::middleware('admin')->prefix('admin')->group(function () {
            Route::get('agents', [AgentController::class, 'index']);
            Route::post('agents', [AgentController::class, 'store']);
            Route::patch('agents/{user}', [AgentController::class, 'update']);
            Route::patch('agents/{user}/status', [AgentController::class, 'updateStatus']);
            Route::post('agents/{user}/topup', [AgentController::class, 'topup']);
            // Versements mobile money : relance / passage en retrait agence
            Route::post('transactions/{transaction:uuid}/payout/retry', [\App\Http\Controllers\Admin\TransferModeController::class, 'retryPayout']);
            Route::post('transactions/{transaction:uuid}/payout/to-cash', [\App\Http\Controllers\Admin\TransferModeController::class, 'switchToCash']);
        });
    });

    // Tarifs : réservés à l'admin (consultation et modification).
    // Les agents obtiennent les frais d'un envoi via /bo-api/transactions/calculate-fees.
    Route::middleware('admin')->group(function () {
        Route::get('tariffs', [TariffController::class, 'index'])->name('tariffs.index');
        Route::post('tariffs', [TariffController::class, 'store'])->name('tariffs.store');
        Route::put('tariffs/{tariff}', [TariffController::class, 'update'])->name('tariffs.update');
        Route::delete('tariffs/{tariff}', [TariffController::class, 'destroy'])->name('tariffs.destroy');
    });

    // Mon profil (tout utilisateur connecté)
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:10,1')->name('profile.password');

    // Paramètres > Utilisateurs (admin) — les écritures passent par /bo-api/admin/agents
    Route::get('settings/users', [UserManagementController::class, 'index'])
        ->middleware('admin')->name('users.index');

    // Paramètres > Modes de transfert : réservé à l'admin
    Route::middleware('admin')->group(function () {
        Route::get('settings/transfer-modes', [\App\Http\Controllers\Admin\TransferModeController::class, 'index'])->name('transfer-modes.index');
        Route::post('settings/transfer-modes', [\App\Http\Controllers\Admin\TransferModeController::class, 'store'])->name('transfer-modes.store');
        Route::put('settings/transfer-modes/{mode}', [\App\Http\Controllers\Admin\TransferModeController::class, 'update'])->name('transfer-modes.update');
        Route::delete('settings/transfer-modes/{mode}', [\App\Http\Controllers\Admin\TransferModeController::class, 'destroy'])->name('transfer-modes.destroy');
    });

    // Paramètres > Pays : réservé à l'admin
    Route::middleware('admin')->group(function () {
        Route::get('settings/countries', [CountrySettingsController::class, 'index'])->name('countries.index');
        Route::post('settings/countries', [CountrySettingsController::class, 'store'])->name('countries.store');
        Route::put('settings/countries/{country}', [CountrySettingsController::class, 'update'])->name('countries.update');
        Route::delete('settings/countries/{country}', [CountrySettingsController::class, 'destroy'])->name('countries.destroy');
    });
});
