<?php

namespace App\Console\Commands;

use App\EdutrustPay\Models\Outbox;
use App\EdutrustPay\OutboxService;
use Illuminate\Console\Command;

/** Delivers what is waiting in the diocesan console outbox, for every business. */
class EdutrustPayFlush extends Command
{
    protected $signature = 'edutrustpay:flush
        {--business= : Only this business id}
        {--retry-failed : Put failed items back in the queue (after the cause is fixed)}';

    protected $description = 'Deliver queued diocesan console (EdutrustPay) reports and heartbeats.';

    public function handle(OutboxService $outbox): int
    {
        $bid = $this->option('business') ? (int) $this->option('business') : null;
        if ($this->option('retry-failed')) {
            $n = Outbox::where('status', Outbox::FAILED)->when($bid, fn ($q) => $q->where('business_id', $bid))
                ->update(['status' => Outbox::PENDING, 'attempts' => 0, 'next_attempt_at' => null]);
            $this->info("Requeued $n failed item(s).");
        }
        $r = $outbox->flush($bid);
        $this->line($r['attempted'] === 0 ? 'Nothing due.'
            : sprintf('%d attempted: %d delivered, %d deferred, %d failed.', $r['attempted'], $r['delivered'], $r['deferred'], $r['failed']));

        return self::SUCCESS;
    }
}
