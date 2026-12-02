<?php

namespace App\Console\Commands;

use App\EdutrustPay\Filer;
use App\EdutrustPay\OutboxService;
use App\EdutrustPay\Settings;
use Illuminate\Console\Command;

/**
 * Tells each business's console "still here". Without it a quiet month and a
 * dead server look the same from the diocese.
 */
class EdutrustPayHeartbeat extends Command
{
    protected $signature = 'edutrustpay:heartbeat {--business= : Only this business id} {--send : Deliver right away}';

    protected $description = 'Send each connected business\'s heartbeat to its diocesan console.';

    public function handle(Filer $filer, OutboxService $outbox): int
    {
        $businesses = $this->option('business') ? [(int) $this->option('business')] : Settings::reportingBusinesses();
        foreach ($businesses as $bid) {
            if (! Settings::isReporting($bid)) {
                continue;
            }
            $item = $filer->heartbeat($bid);
            $this->line("Business $bid: heartbeat ".($this->option('send') ? $outbox->deliver($item) : 'queued'));
        }
        if (! $businesses) {
            $this->comment('No business is connected to a diocesan console.');
        }

        return self::SUCCESS;
    }
}
