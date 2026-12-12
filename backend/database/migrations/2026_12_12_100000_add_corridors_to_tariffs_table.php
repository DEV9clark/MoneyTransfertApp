<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tarifs par corridor (pays d'envoi → pays de destination).
 *  - tariffs.origin_country_id / destination_country_id : le corridor (null = ancienne grille générale)
 *  - tariffs.payout_kind : null = tous modes, cash_pickup = retrait agence, mobile_money
 *  - transactions.origin_country_id : pays d'envoi de l'envoi
 *  - transactions.withdraw_fee : frais de retrait, déduits du montant reçu par le bénéficiaire
 */
class AddCorridorsToTariffsTable extends Migration
{
    public function up()
    {
        Schema::table('tariffs', function (Blueprint $table) {
            $table->foreignId('origin_country_id')->nullable()->after('id')->constrained('countries')->cascadeOnDelete();
            $table->foreignId('destination_country_id')->nullable()->after('origin_country_id')->constrained('countries')->cascadeOnDelete();
            $table->string('payout_kind', 20)->nullable()->after('type');
            $table->index(['origin_country_id', 'destination_country_id', 'type'], 'tariffs_corridor_index');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('origin_country_id')->nullable()->after('client_id')->constrained('countries')->nullOnDelete();
            $table->decimal('withdraw_fee', 15, 2)->default(0)->after('fee_amount');
        });
    }

    public function down()
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origin_country_id');
            $table->dropColumn('withdraw_fee');
        });
        Schema::table('tariffs', function (Blueprint $table) {
            $table->dropIndex('tariffs_corridor_index');
            $table->dropConstrainedForeignId('origin_country_id');
            $table->dropConstrainedForeignId('destination_country_id');
            $table->dropColumn('payout_kind');
        });
    }
}
