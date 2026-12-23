<?php

namespace App\Console\Commands;

use App\User;
use App\Utils\PlanLevel;
use App\Utils\SubscriptionPay;
use Illuminate\Console\Command;
use Modules\Superadmin\Entities\Package;

/**
 * Puts Business Lite on sale: a monthly and a yearly plan (one branch, three people, free days first). Run again, it
 * only brings them back to these figures; the administrator can change everything afterwards in Packages.
 * --close-free: the free plans that anyone could take become private (those who have them keep them).
 */
class InnovaLite extends Command
{
    protected $signature = 'innova:lite {--month=10000} {--year=100000} {--trial=14} {--branches=1} {--users=3} {--close-free}';

    protected $description = 'Put the Business Lite plans on sale';

    public function handle()
    {
        if (! PlanLevel::installed()) {
            $this->error('The superadmin module or the levels are not installed.');

            return self::FAILURE;
        }
        $by = optional(User::where('username', trim(explode(',', (string) config('constants.administrator_usernames'))[0]))->first())->id ?: User::min('id');
        foreach ([['months', (float) $this->option('month')], ['years', (float) $this->option('year')]] as $i => [$interval, $price]) {
            $p = Package::where('level', PlanLevel::LITE)->where('interval', $interval)->where('interval_count', 1)->first() ?: new Package(['interval' => $interval, 'interval_count' => 1, 'level' => PlanLevel::LITE, 'created_by' => $by]);
            $p->fill(['name' => 'Business Lite', 'description' => 'One shop and its team', 'location_count' => (int) $this->option('branches'), 'user_count' => (int) $this->option('users'), 'product_count' => 0, 'invoice_count' => 0,
                'trial_days' => (int) $this->option('trial'), 'price' => $price, 'sort_order' => $i + 1, 'is_active' => 1, 'is_private' => 0, 'is_one_time' => 0, 'mark_package_as_popular' => 0, 'businesses' => null]);
            $new = ! $p->exists;
            $p->save();
            $this->info(($new ? 'Created' : 'Updated')." #{$p->id} Business Lite, {$price} per 1 {$interval}.");
        }
        foreach (SubscriptionPay::publicPlans()->filter(fn ($p) => (float) $p->price <= 0) as $free) {
            if ($this->option('close-free')) {
                $free->update(['is_private' => 1]);
                $this->info("Free plan #{$free->id} \"{$free->name}\" is now private.");
            } else {
                $this->warn("Free plan #{$free->id} \"{$free->name}\" is open to everyone (--close-free makes it private).");
            }
        }

        return self::SUCCESS;
    }
}
