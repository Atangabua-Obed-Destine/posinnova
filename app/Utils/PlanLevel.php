<?php

namespace App\Utils;

use App\Business;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;

/**
 * PosInnova: the two levels of subscription. Business Lite: one shop that signs up and pays by itself. Business Plus:
 * a quotation, and I-NNOVA sets it up. A plan's level is written in the subscription the day it is taken; a plan or a
 * subscription without one (everything that existed before) is Plus.
 *
 * The rule is kept where it cannot be missed: business.enabled_modules itself. apply() puts the Plus features aside
 * (business.plan_held) when Lite starts and gives them back when Plus starts; App\Business refuses them on every save.
 */
class PlanLevel
{
    const LITE = 'lite';

    const PLUS = 'plus';

    /** Features of Business Plus only. Everything else is in both. */
    const PLUS_MODULES = ['hospital', 'hotel', 'pressing', 'gym', 'halls', 'payroll', 'accounting', 'eride', 'shop'];

    /** Kinds of business that I-NNOVA sets up. */
    const PLUS_TYPES = ['clinic', 'hotel', 'warehouse'];

    private static array $memo = [];

    public static function installed(): bool
    {
        static $ok = null;
        if ($ok === null || app()->runningInConsole()) {
            $ok = (new ModuleUtil())->isSuperadminInstalled() && Schema::hasColumn('packages', 'level');
        }

        return $ok;
    }

    /** The level of a subscription: what was sold that day. */
    public static function ofSubscription($s): string
    {
        return ($s->package_details['level'] ?? null) === self::LITE ? self::LITE : self::PLUS;
    }

    /** The level a business is on: its plan of today, else its last one, else what it signed up for. */
    public static function of($business_id): string
    {
        $business_id = (int) $business_id;
        if (! $business_id || ! self::installed()) {
            return self::PLUS;
        }
        if (! isset(self::$memo[$business_id])) {
            $s = Subscription::active_subscription($business_id)
                ?: Subscription::where('business_id', $business_id)->approved()->whereNotNull('end_date')->whereDate('start_date', '<=', \Carbon::today())->orderByDesc('end_date')->first();
            self::$memo[$business_id] = $s ? self::ofSubscription($s)
                : (DB::table('business')->where('id', $business_id)->value('plan_level') === self::LITE ? self::LITE : self::PLUS);
        }

        return self::$memo[$business_id];
    }

    public static function lite($business_id): bool
    {
        return self::of($business_id) === self::LITE;
    }

    public static function forget($business_id = null): void
    {
        if ($business_id === null) {
            self::$memo = [];
        } else {
            unset(self::$memo[(int) $business_id]);
        }
    }

    /** The features a level may have, out of these. */
    public static function clamp(array $modules, string $level): array
    {
        return $level === self::LITE ? array_values(array_diff($modules, self::PLUS_MODULES)) : array_values($modules);
    }

    /** Make the business's features match its level. Called whenever a subscription changes, and every hour. */
    public static function apply($business_id): ?string
    {
        self::forget($business_id);
        if (! self::installed()) {
            return null;
        }
        $level = self::of($business_id);
        $row = DB::table('business')->where('id', $business_id)->first(['enabled_modules', 'plan_level', 'plan_held']);
        if (! $row) {
            return null;
        }
        $mods = array_values((array) (json_decode((string) $row->enabled_modules, true) ?: []));
        $held = array_values((array) (json_decode((string) $row->plan_held, true) ?: []));
        $new = $mods;
        if ($level === self::LITE) {
            $new = self::clamp($mods, self::LITE);
            $held = array_values(array_unique(array_merge($held, array_diff($mods, $new))));
        } elseif ($row->plan_level === self::LITE) {
            $new = array_values(array_unique(array_merge($mods, $held)));
            $held = [];
        }
        $to = $level === self::LITE ? self::LITE : ($row->plan_level === null ? null : self::PLUS);
        if ($new !== $mods || $to !== $row->plan_level) {
            DB::table('business')->where('id', $business_id)->update(['enabled_modules' => json_encode($new), 'plan_level' => $to, 'plan_held' => $held ? json_encode($held) : null]);
            self::refreshSessions($business_id);
        }

        return $level;
    }

    /** People already signed in must see the change without signing in again (SetSessionData looks at this mark). */
    public static function refreshSessions($business_id): void
    {
        Cache::put('biz_fresh_'.(int) $business_id, microtime(true), now()->addDays(3));
    }

    // ------------------------------------------------------------------ what Lite is

    /** The Lite plans on sale, cheapest first. */
    public static function litePlans()
    {
        return self::installed() ? SubscriptionPay::publicPlans()->filter(fn ($p) => $p->level === self::LITE && (float) $p->price > 0)->sortBy(fn ($p) => (float) $p->price)->values() : collect();
    }

    /** What a yearly Business Lite saves against twelve months of the monthly one; 0 when it saves nothing. */
    public static function saving(Package $year): float
    {
        $month = $year->interval === 'years' && (int) $year->interval_count === 1 ? self::litePlans()->first(fn ($p) => $p->interval === 'months' && (int) $p->interval_count === 1) : null;

        return $month ? max(0, 12 * (float) $month->price - (float) $year->price) : 0;
    }

    /** Two levels are on sale here (an installation of one client sells nothing). */
    public static function selling(): bool
    {
        return self::litePlans()->isNotEmpty();
    }

    /**
     * Why this business cannot be on that Lite plan (it uses what Lite does not have), or null.
     * Asked before it pays, never after.
     */
    public static function misfit($package, $business_id): ?string
    {
        if ($package->level !== self::LITE) {
            return null;
        }
        $b = Business::find($business_id);
        if (! $b) {
            return null;
        }
        $used = array_values(array_intersect((array) $b->enabled_modules, self::PLUS_MODULES));
        if ($used) {
            $names = (new ModuleUtil())->availableModules();

            return __('plans.misfit_module', ['what' => implode(', ', array_map(fn ($m) => $names[$m]['name'] ?? $m, $used))]);
        }
        $n = DB::table('business_locations')->where('business_id', $business_id)->whereNull('deleted_at')->count();
        if ($package->location_count > 0 && $n > $package->location_count) {
            return trans_choice('plans.misfit_branches', (int) $package->location_count, ['max' => $package->location_count, 'n' => $n]);
        }
        $u = (new ModuleUtil())->countUsers($business_id);
        if ($package->user_count > 0 && $u > $package->user_count) {
            return __('plans.misfit_users', ['max' => $package->user_count, 'n' => $u]);
        }

        return null;
    }

    // ------------------------------------------------------------------ the free trial

    public static function phoneKey($phone): string
    {
        return substr(preg_replace('/\D+/', '', (string) $phone), -9);
    }

    /** Has this telephone number already had a free trial with another business? */
    public static function trialUsed($phone, $except_business = null): bool
    {
        $key = self::phoneKey($phone);
        if (strlen($key) < 8) {
            return false;
        }
        $ids = Subscription::where('paid_via', 'trial')->when($except_business, fn ($q) => $q->where('business_id', '!=', $except_business))->distinct()->pluck('business_id');
        foreach ($ids->chunk(500) as $some) {
            foreach (DB::table('business_locations')->whereIn('business_id', $some)->get(['mobile', 'alternate_number']) as $l) {
                if (in_array($key, [self::phoneKey($l->mobile), self::phoneKey($l->alternate_number)], true)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The free days of a new business: once, before any plan. Paying meanwhile starts after them: no day is lost. */
    public static function startTrial(Package $package, $business_id, $user_id, $phone): ?Subscription
    {
        $days = (int) $package->trial_days;
        if ($package->level !== self::LITE || $days < 1 || Subscription::where('business_id', $business_id)->exists() || self::trialUsed($phone, $business_id)) {
            return null;
        }
        $end = \Carbon::today()->addDays($days)->toDateString();

        return Subscription::create([
            'business_id' => $business_id, 'package_id' => $package->id, 'paid_via' => 'trial', 'payment_transaction_id' => null,
            'start_date' => \Carbon::today()->toDateString(), 'end_date' => $end, 'trial_end_date' => $end, 'status' => 'approved',
            'package_price' => 0, 'original_price' => $package->price, 'coupon_code' => null, 'created_id' => $user_id,
            'package_details' => self::details($package),
        ]);
    }

    /** What a subscription keeps of its plan. */
    public static function details(Package $p): array
    {
        return ['location_count' => $p->location_count, 'user_count' => $p->user_count, 'product_count' => $p->product_count, 'invoice_count' => $p->invoice_count,
            'name' => $p->name, 'level' => $p->level === self::LITE ? self::LITE : self::PLUS] + (array) $p->custom_permissions;
    }

    public static function onTrial($subscription): bool
    {
        return $subscription && $subscription->paid_via === 'trial';
    }
}
