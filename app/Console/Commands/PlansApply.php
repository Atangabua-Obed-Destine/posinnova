<?php

namespace App\Console\Commands;

use App\Utils\PlanLevel;
use Illuminate\Console\Command;
use Modules\Superadmin\Entities\Subscription;

/** Businesses whose next plan, of the other level, starts today: their features follow (App\Utils\PlanLevel). */
class PlansApply extends Command
{
    protected $signature = 'plans:apply';

    protected $description = 'Make the features of each business match its subscription level';

    public function handle()
    {
        if (! PlanLevel::installed()) {
            return self::SUCCESS;
        }
        $today = \Carbon::today();
        $ids = Subscription::approved()->whereBetween('start_date', [$today->copy()->subDays(2)->toDateString(), $today->toDateString()])->distinct()->pluck('business_id');
        foreach ($ids as $id) {
            PlanLevel::apply($id);
        }

        return self::SUCCESS;
    }
}
