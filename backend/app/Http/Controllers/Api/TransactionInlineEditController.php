<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Édition en ligne (tableau de bord) : corrections de saisie UNIQUEMENT.
 * Montants, statut, référence, type et devise ne se modifient jamais ici : ils ne changent
 * que par les services (envoi, retrait, annulation) qui tiennent la comptabilité.
 * Un agent ne corrige que ses propres opérations ; chaque modification est tracée.
 */
class TransactionInlineEditController extends Controller
{
    /** Champs corrigeables => règles de validation. */
    private const EDITABLE = [
        'client.name' => ['required', 'string', 'min:2', 'max:255'],
        'recipient_name' => ['required', 'string', 'min:2', 'max:255'],
        'recipient_phone' => ['required', 'string', 'max:20'],
    ];

    public function update(Request $request, $id)
    {
        $transaction = Transaction::visibleTo($request->user())->whereKey($id)->first();
        if (!$transaction) {
            return response()->json(['success' => false, 'message' => 'Transaction non trouvée'], 404);
        }

        $payload = $request->except(['_token', '_method']);
        $field = array_key_first($payload);
        if (!$field) {
            return response()->json(['success' => false, 'message' => 'Aucun champ à modifier'], 400);
        }
        $rawKey = $field;
        // Les clés "client.name" arrivent parfois aplaties en "client_name" ou imbriquées ["client" => ["name" => …]].
        if ($field === 'client' && is_array($payload['client'])) {
            $field = 'client.' . array_key_first($payload['client']);
        }
        $field = $field === 'client_name' ? 'client.name' : $field;
        // Clé littérale "client.name" (sans imbrication) en priorité, sinon forme imbriquée.
        $value = array_key_exists($rawKey, $payload) && !is_array($payload[$rawKey]) ? $payload[$rawKey] : data_get($payload, $field);

        if (!array_key_exists($field, self::EDITABLE)) {
            return response()->json(['success' => false, 'message' => "Le champ « {$field} » n'est pas modifiable."], 422);
        }
        if ($field !== 'client.name' && $transaction->status !== Transaction::STATUS_PENDING
            && $transaction->status !== Transaction::STATUS_AWAITING_PAYMENT) {
            return response()->json(['success' => false, 'message' => 'Transaction déjà clôturée : correction impossible.'], 422);
        }

        $validator = Validator::make(['value' => $value], ['value' => self::EDITABLE[$field]]);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        }

        if ($field === 'client.name') {
            $client = $transaction->client;
            if (!$client) {
                return response()->json(['success' => false, 'message' => "Cette opération n'a pas de client."], 422);
            }
            $before = $client->name;
            $client->update(['name' => trim($value)]);
        } else {
            $before = $transaction->{$field};
            $transaction->update([$field => trim($value)]);
        }

        AuditLogger::log('transaction.inline_edit', $transaction, ['field' => $field, 'before' => $before, 'after' => trim($value)]);

        return response()->json([
            'success' => true,
            'message' => 'Modification enregistrée',
            'data' => $transaction->fresh('client'),
        ]);
    }
}
