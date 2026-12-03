<?php

use App\Models\TransferMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modes de transfert par pays (NISI'S Direct, Bictorys, FeexPay).
 *  - transfer_modes : ce que chaque pays propose, en réception (versement au bénéficiaire)
 *    et / ou en paiement in-app (l'expéditeur paie depuis son téléphone).
 *  - clients        : mode de réception préféré du client.
 *  - transactions   : mode choisi + suivi du paiement entrant (payin) et du versement (payout).
 *  - wallets        : portefeuille comptable par agrégateur (provider).
 */
class CreateTransferModesTable extends Migration
{
    public function up()
    {
        Schema::create('transfer_modes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('label', 60);
            $table->string('kind', 20);              // cash_pickup | mobile_money | card
            $table->string('provider', 20);          // nisis | bictorys | feexpay
            $table->string('channel', 40)->nullable(); // code réseau chez l'agrégateur (wave_money, free_sn…)
            $table->boolean('payout_enabled')->default(true);
            $table->boolean('payin_enabled')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['country_id', 'code']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('payout_mode_id')->nullable()->after('country_id')->constrained('transfer_modes')->nullOnDelete();
            $table->string('payout_account', 30)->nullable()->after('payout_mode_id');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('payout_mode_id')->nullable()->after('destination_country_id')->constrained('transfer_modes')->nullOnDelete();
            $table->string('payout_provider', 20)->nullable()->after('payout_mode_id');
            $table->string('payout_channel', 40)->nullable()->after('payout_provider');
            $table->string('payout_account', 30)->nullable()->after('payout_channel');
            $table->string('payout_status', 20)->nullable()->after('payout_account');
            $table->string('payout_reference', 100)->nullable()->after('payout_status');
            $table->string('payout_error', 255)->nullable()->after('payout_reference');
            $table->unsignedTinyInteger('payout_attempts')->default(0)->after('payout_error');
            $table->string('payin_provider', 20)->nullable()->after('payout_attempts');
            $table->string('payin_channel', 40)->nullable()->after('payin_provider');
            $table->string('payin_reference', 100)->nullable()->after('payin_channel');
            $table->string('payin_status', 20)->nullable()->after('payin_reference');
            $table->text('payin_url')->nullable()->after('payin_status');
            $table->index('payin_reference');
            $table->index('payout_reference');
            $table->index('payout_status');
        });

        Schema::table('wallets', function (Blueprint $table) {
            $table->string('provider', 20)->nullable()->after('type');
        });

        // Modes par défaut pour les pays déjà présents (les nouveaux pays reçoivent au moins NISI'S Direct).
        TransferMode::seedDefaults();
    }

    public function down()
    {
        Schema::table('wallets', fn (Blueprint $t) => $t->dropColumn('provider'));
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payout_mode_id');
            $table->dropIndex(['payin_reference']);
            $table->dropIndex(['payout_reference']);
            $table->dropIndex(['payout_status']);
            $table->dropColumn(['payout_provider', 'payout_channel', 'payout_account', 'payout_status', 'payout_reference',
                'payout_error', 'payout_attempts', 'payin_provider', 'payin_channel', 'payin_reference', 'payin_status', 'payin_url']);
        });
        Schema::table('clients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payout_mode_id');
            $table->dropColumn('payout_account');
        });
        Schema::dropIfExists('transfer_modes');
    }
}
