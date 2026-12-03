<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

/**
 * Vérifie auprès de Bictorys / FeexPay les versements mobile money encore « en cours »
 * (FeexPay répond toujours PENDING au lancement : la vérification du statut est obligatoire).
 */
class CheckPendingPayouts extends Command
{
    protected $signature = 'payments:check-payouts';

    protected $description = 'Vérifie le statut des versements mobile money en cours';

    public function handle(PaymentService $payments): int
    {
        $count = $payments->refreshPendingPayouts();
        $this->info("{$count} versement(s) vérifié(s).");

        return 0;
    }
}
