<?php

namespace App\Console\Commands;

use App\Utils\SubscriptionPay;
use Illuminate\Console\Command;

/** Mobile Money payments of subscriptions whose notice never arrived: ask Fapshi, and give the plan to those who paid. */
class SubscriptionPaymentsCheck extends Command
{
    protected $signature = 'subscriptions:check-payments';

    protected $description = 'Check open Mobile Money payments of business subscriptions';

    public function handle()
    {
        $r = SubscriptionPay::checkOpen();
        if ($r['checked']) {
            $this->info("Checked {$r['checked']}, paid {$r['paid']}.");
        }

        return self::SUCCESS;
    }
}
