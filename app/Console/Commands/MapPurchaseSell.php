<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * PosInnova: retired. This tool wiped every link between what was sold and the purchases it was taken from, in every
 * business, and made only the sales' links again: transfers, goods given to a department and customers' returns were
 * left out, so afterwards the stock shown and the purchases no longer agreed. The links are kept right by
 * App\Utils\StockLinks now; `php artisan pos:stockAudit` lists what does not agree and puts it right.
 */
class MapPurchaseSell extends Command
{
    protected $signature = 'pos:mapPurchaseSell';

    protected $description = 'Retired: use pos:stockAudit (it reports first, and changes nothing without --apply)';

    public function handle()
    {
        $this->warn('Retired: nothing was changed. Use: php artisan pos:stockAudit');

        return 1;
    }
}
