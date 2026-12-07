<?php

namespace App\Utils;

use App\Exceptions\PurchaseSellMismatch;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: while an inventory count is going on at a branch.
 *
 *  1. Everyone working at that branch is told (notice on every page, a warning on the till when a product being
 *     counted is added) — openCounts(), watch().
 *  2. When the count was started with "pause sales" (inventory_count_sessions.pause_sales), stock of its products that
 *     are not counted yet cannot leave the branch — a sale, a transfer, an adjustment, an issue to a department.
 *     ProductUtil::decreaseProductQuantity() calls guard(), so every screen is covered, the till included. A product is
 *     free again as soon as all its lines on the count have a figure, and everything is free once the count is
 *     submitted or cancelled (the approval does not need a pause: it applies only what the shelf showed).
 *  3. A manager (inventory_count.approve) can allow one product at that branch for ALLOW_MINUTES — an emergency
 *     drug, a waiting customer. What is sold under it is recorded with who sold it and who allowed it, and listed on
 *     the count so the counter checks that shelf again — allow(), allowances().
 */
class InventoryCountPause
{
    public const ALLOW_MINUTES = 15;

    /** A count with no activity for this long is not announced on every page (unless it pauses sales). */
    public const STALE_DAYS = 3;

    /** Set by the inventory count's own approval (its stock changes are the count, not a sale). */
    public static bool $bypass = false;

    private static array $memo = [];

    public static function ready(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasColumn('inventory_count_sessions', 'pause_sales') && Schema::hasTable('inventory_count_pause_allowances');
    }

    /** Ids of the paused counts in progress at a branch (once per request). */
    public static function pausedSessions(int $location_id): array
    {
        if (! self::ready()) {
            return [];
        }
        // a sale of many lines asks once; kept two seconds only, so a long-running worker never acts on an old answer
        $m = self::$memo[$location_id] ?? null;
        if (! $m || microtime(true) - $m[0] > 2) {
            $m = self::$memo[$location_id] = [microtime(true), DB::table('inventory_count_sessions')->where('location_id', $location_id)
                ->where('status', 'draft')->where('pause_sales', 1)->pluck('id')->map(fn ($x) => (int) $x)->all()];
        }

        return $m[1];
    }

    public static function forget(): void
    {
        self::$memo = [];
    }

    /** The paused count holding this product back at this branch (a line of it not counted yet), or null. */
    public static function pausedBy(int $location_id, int $variation_id): ?int
    {
        $sessions = self::pausedSessions($location_id);
        if (! $sessions) {
            return null;
        }
        $sid = DB::table('inventory_count_session_lines')->whereIn('session_id', $sessions)
            ->where('variation_id', $variation_id)->whereNull('counted_qty')->value('session_id');

        return $sid ? (int) $sid : null;
    }

    /** A manager's allowance still running for this product at this branch. */
    public static function allowance(int $location_id, int $variation_id)
    {
        return DB::table('inventory_count_pause_allowances')->where('location_id', $location_id)->where('variation_id', $variation_id)
            ->where('expires_at', '>', Carbon::now())->orderByDesc('id')->first();
    }

    /**
     * Called for stock leaving a branch. Refuses (PurchaseSellMismatch: every screen already shows its message) when
     * the product is held back by a paused count and no manager allowed it; records what an allowance let through.
     */
    public static function guard($location_id, $variation_id, $qty): void
    {
        if (self::$bypass || (float) $qty <= 0 || ! $location_id || ! $variation_id) {
            return;
        }
        $sid = self::pausedBy((int) $location_id, (int) $variation_id);
        if (! $sid) {
            return;
        }
        $allow = self::allowance((int) $location_id, (int) $variation_id);
        if ($allow) {
            DB::table('inventory_count_pause_allowances')->where('id', $allow->id)->update([
                'used_qty' => DB::raw('used_qty + '.((float) $qty)),
                'used_by' => auth()->id() ?: $allow->used_by,
                'last_used_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

            return;
        }
        $name = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('v.id', $variation_id)
            ->value(DB::raw("CONCAT(p.name, IF(p.type = 'variable', CONCAT(' - ', v.name), ''))"));

        throw new PurchaseSellMismatch(__('inventory_count.pause_refused', ['product' => $name ?: '#'.$variation_id]));
    }

    public static function canAllow(?User $user): bool
    {
        return $user && $user->can('inventory_count.approve');
    }

    /** Let a product held back by a paused count leave the branch for ALLOW_MINUTES. */
    public static function allow(int $business_id, int $location_id, int $variation_id, User $manager, ?User $requester = null): ?array
    {
        $sid = self::pausedBy($location_id, $variation_id);
        if (! $sid) {
            return null;
        }
        $product_id = (int) DB::table('variations')->where('id', $variation_id)->value('product_id');
        $until = Carbon::now()->addMinutes(self::ALLOW_MINUTES);
        $id = DB::table('inventory_count_pause_allowances')->insertGetId([
            'business_id' => $business_id, 'location_id' => $location_id, 'session_id' => $sid, 'variation_id' => $variation_id,
            'product_id' => $product_id, 'allowed_by' => $manager->id, 'requested_by' => $requester && $requester->id !== $manager->id ? $requester->id : null,
            'expires_at' => $until, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now(),
        ]);

        return ['id' => $id, 'session_id' => $sid, 'until' => $until->format('H:i')];
    }

    /**
     * For a branch: the products on a count in progress that are not counted yet ("counting"), those of them held
     * back ("paused"), and those a manager allowed for now ("allowed"). The till uses it.
     */
    public static function watch(int $business_id, int $location_id): array
    {
        $out = ['counting' => [], 'paused' => [], 'allowed' => [], 'counts' => []];
        $sessions = DB::table('inventory_count_sessions')->where('business_id', $business_id)->where('location_id', $location_id)
            ->where('status', 'draft')->get(self::ready() ? ['id', 'reference_no', 'pause_sales'] : ['id', 'reference_no', DB::raw('0 as pause_sales')]);
        if ($sessions->isEmpty()) {
            return $out;
        }
        $lines = DB::table('inventory_count_session_lines')->whereIn('session_id', $sessions->pluck('id'))->whereNull('counted_qty')
            ->select('session_id', 'variation_id')->distinct()->get();
        $paused_ids = $sessions->where('pause_sales', 1)->pluck('id')->all();
        foreach ($lines as $l) {
            $out['counting'][(int) $l->variation_id] = true;
            if (in_array($l->session_id, $paused_ids)) {
                $out['paused'][(int) $l->variation_id] = true;
            }
        }
        if (self::ready() && $out['paused']) {
            $out['allowed'] = DB::table('inventory_count_pause_allowances')->where('location_id', $location_id)->where('expires_at', '>', Carbon::now())
                ->pluck('variation_id')->mapWithKeys(fn ($v) => [(int) $v => true])->all();
        }
        $out['counting'] = array_keys($out['counting']);
        $out['paused'] = array_keys($out['paused']);
        $out['allowed'] = array_keys($out['allowed']);
        $out['counts'] = $sessions->map(fn ($s) => ['id' => (int) $s->id, 'ref' => $s->reference_no, 'paused' => (bool) $s->pause_sales])->values()->all();

        return $out;
    }

    /** Counts in progress at the branches this user works in (for the notice on every page). */
    public static function openCounts(User $user, int $business_id)
    {
        $q = DB::table('inventory_count_sessions as s')->leftJoin('business_locations as bl', 'bl.id', '=', 's.location_id')
            ->leftJoin('users as u', 'u.id', '=', 's.started_by')
            ->where('s.business_id', $business_id)->where('s.status', 'draft');
        $permitted = $user->permitted_locations($business_id);
        if ($permitted !== 'all') {
            $q->whereIn('s.location_id', $permitted ?: [0]);
        }

        $rows = $q->orderBy('s.started_at')->get([
            's.id', 's.location_id', 's.reference_no', 's.started_at', 's.scope_type', 's.scope_label', 's.lines_total', 's.lines_counted',
            self::ready() ? 's.pause_sales' : DB::raw('0 as pause_sales'), 'bl.name as location', 'u.first_name', 'u.surname',
            DB::raw('(SELECT MAX(l.counted_at) FROM inventory_count_session_lines l WHERE l.session_id = s.id) as last_counted_at'),
        ]);

        // A count left open and forgotten (started days ago, nothing counted since) would sit on every page for ever:
        // it is shown only while it is worked on (started or counted in the last STALE_DAYS days) — or while it pauses
        // sales, which staff must always be able to see.
        $since = Carbon::now()->subDays(self::STALE_DAYS);

        return $rows->filter(function ($r) use ($since) {
            $last = max(Carbon::parse($r->started_at), $r->last_counted_at ? Carbon::parse($r->last_counted_at) : Carbon::parse($r->started_at));

            return $r->pause_sales || $last->gte($since);
        })->values();
    }

    /** What was let through while a count was paused (for its page). */
    public static function allowances(int $session_id)
    {
        if (! self::ready()) {
            return collect();
        }

        return DB::table('inventory_count_pause_allowances as a')->leftJoin('products as p', 'p.id', '=', 'a.product_id')
            ->leftJoin('variations as v', 'v.id', '=', 'a.variation_id')
            ->leftJoin('users as m', 'm.id', '=', 'a.allowed_by')->leftJoin('users as c', 'c.id', '=', 'a.used_by')
            ->where('a.session_id', $session_id)->orderBy('a.id')
            ->get(['a.*', 'p.name as product', 'p.type as ptype', 'v.name as vname',
                DB::raw("TRIM(CONCAT(COALESCE(m.first_name,''),' ',COALESCE(m.surname,''))) as manager"),
                DB::raw("TRIM(CONCAT(COALESCE(c.first_name,''),' ',COALESCE(c.surname,''))) as seller")]);
    }
}
