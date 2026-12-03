<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paramétrage des pays depuis le back-office :
 *  - is_active     : pays proposé comme destination et à l'inscription
 *  - contact_phone : numéro affiché dans les SMS des clients de ce pays
 *                    (prioritaire sur le téléphone de l'admin / agent du pays)
 */
class AddSettingsToCountriesTable extends Migration
{
    public function up()
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('phone_code');
            $table->string('contact_phone', 30)->nullable()->after('is_active');
        });
    }

    public function down()
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'contact_phone']);
        });
    }
}
