<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pays de rattachement des agents et admins (clé étrangère), pour savoir quel numéro
 * communiquer aux clients d'un pays donné dans les SMS.
 * La colonne texte "country" existante est conservée et sert à pré-remplir le lien.
 */
class AddCountryIdToUsersTable extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('country_id')->nullable()->after('country')->constrained('countries')->nullOnDelete();
        });

        $countries = DB::table('countries')->get(['id', 'name', 'code']);
        foreach (DB::table('users')->whereNotNull('country')->get(['id', 'country']) as $user) {
            $value = mb_strtolower(trim($user->country));
            $match = $countries->first(function ($c) use ($value) {
                return mb_strtolower($c->name) === $value || mb_strtolower($c->code) === $value
                    || ($value === 'sénégal' && $c->code === 'SN') || ($value === 'usa' && $c->code === 'US');
            });
            if ($match) {
                DB::table('users')->where('id', $user->id)->update(['country_id' => $match->id]);
            }
        }
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['country_id']);
            $table->dropColumn('country_id');
        });
    }
}
