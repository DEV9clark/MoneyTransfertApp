<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deux modes de frais par tranche :
 *  - fixed   : frais = fee_amount (valeur fixe pour la tranche min/max)
 *  - percent : frais = montant x fee_percent / 100
 */
class AddFeeTypeToTariffsTable extends Migration
{
    public function up()
    {
        Schema::table('tariffs', function (Blueprint $table) {
            $table->string('fee_type', 10)->default('fixed')->after('type');
            $table->decimal('fee_percent', 5, 2)->nullable()->after('fee_amount');
        });
    }

    public function down()
    {
        Schema::table('tariffs', function (Blueprint $table) {
            $table->dropColumn(['fee_type', 'fee_percent']);
        });
    }
}
