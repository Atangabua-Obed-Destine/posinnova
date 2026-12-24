<?php

namespace App\Console\Commands;

use App\EdutrustPay\Settings;
use App\EdutrustPay\Trade\Sender;
use Illuminate\Console\Command;

/**
 * The shops of one owner, each on its own install: hears what the other shops moved, and sends this shop's day, position and
 * stock list to the group console (contract 1.11). Does nothing for a business that is not connected, for a hospital or a
 * pharmacy, or for a console that has no shops side.
 */
class EdutrustPayTrade extends Command
{
    protected $signature = 'edutrustpay:trade
        {--business= : Only this business id}
        {--now : Send everything now: the last 31 days, the stock list and the months before}';

    protected $description = 'Send the shops\' trading days and stock to their group console, and hear about goods moved between shops.';

    public function handle(Sender $sender): int
    {
        $only = $this->option('business') ? [(int) $this->option('business')] : Sender::shops();
        // movements are looked at every five minutes, the figures every fifteen
        $figures = (bool) $this->option('now') || (int) now()->format('i') % 15 < 5;
        foreach ($only as $bid) {
            if (! Settings::isReporting($bid) || ! Sender::isShop($bid)) {
                $this->line("$bid: not a connected shop");

                continue;
            }
            try {
                $r = $sender->run($bid, (bool) $this->option('now'), $figures);
                $this->line("$bid: ".json_encode($r));
            } catch (\Throwable $e) {
                \Log::error('Sending a shop\'s figures failed.', ['business_id' => $bid, 'error' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()]);
                $this->error("$bid: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
