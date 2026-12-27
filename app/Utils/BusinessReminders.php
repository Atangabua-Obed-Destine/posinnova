<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the business's reminders, for the floating activity widget (group "Reminders") and the
 * Reports > Stock to act on page. Each says what is happening AND what to do so the business does not lose money:
 *
 *  - customers who owe (and how much for more than 30 days), who to call first;
 *  - what the business owes suppliers, the oldest bill;
 *  - products that sell regularly and are about to run out — judged from the last 30 days of sales, with or
 *    without an alert quantity (people forget to set it);
 *  - stock that will expire before it sells at the rate it sells (lots taken oldest-expiry first), and stock
 *    already expired;
 *  - money being lost: sales below cost, purchase prices typed far above the selling price, stock with no
 *    sale in 90 days.
 *
 * Worked out at most every 10 minutes per business and set of locations (the widget polls every 5 s);
 * each person only sees what their permissions allow.
 */
class BusinessReminders
{
    /** A product "sells regularly": it sold on at least this many different days of the last 30. */
    const REGULAR_DAYS = 3;

    /** Window of sales used for the selling rate. */
    const RATE_DAYS = 30;

    /** Reminder when the stock lasts fewer days than this. */
    const SOON_DAYS = 7;

    /** Expiry is looked at this many days ahead. */
    const EXPIRY_DAYS = 90;

    const CACHE_MINUTES = 10;

    /** @var TransactionUtil */
    protected $tu;

    public function __construct(TransactionUtil $tu = null)
    {
        $this->tu = $tu ?: new TransactionUtil();
    }

    /** What this user may be reminded of; null = nothing (the widget then stays as it was). */
    public static function sources($user, $business_id)
    {
        if (! $user || empty($business_id)) {
            return null;
        }
        $src = [
            'customers' => $user->can('customer.view'),
            'suppliers' => $user->can('supplier.view'),
            'stock' => $user->can('stock_report.view') || $user->can('purchase.create') || $user->can('product.view'),
            'losses' => $user->can('profit_loss_report.view'),
            // cash short, deletions, registers left open, the month to close (MonthEndControl::alerts)
            'control' => $user->can('profit_loss_report.view'),
        ];

        return in_array(true, $src, true) ? $src : null;
    }

    // ------------------------------------------------------------------ the figures

    protected function scoped($q, $col, $location_id, $permitted)
    {
        if (! empty($permitted) && $permitted !== 'all') {
            $q->whereIn($col, (array) $permitted);
        }
        if (! empty($location_id)) {
            $q->where($col, $location_id);
        }

        return $q;
    }

    protected static function name($r)
    {
        return $r->name . ($r->type === 'variable' && $r->vname && strtoupper($r->vname) !== 'DUMMY' ? ' - ' . $r->vname : '');
    }

    /**
     * Products that sell regularly, with their stock, selling rate and how many days the stock lasts.
     * $within: only those lasting fewer days than this (null: all regular sellers).
     */
    public function reorder($business_id, $location_id, $permitted, $within = self::SOON_DAYS, $cover = 30)
    {
        $from = Carbon::today()->subDays(self::RATE_DAYS - 1)->format('Y-m-d');
        $q = DB::table('transaction_sell_lines as tsl')->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->join('products as p', 'p.id', '=', 'tsl.product_id')
            ->where('t.business_id', $business_id)->where('t.type', 'sell')->where('t.status', 'final')
            ->where('p.enable_stock', 1)->where('p.is_inactive', 0)->where('tsl.children_type', '!=', 'combo')
            ->whereDate('t.transaction_date', '>=', $from)->whereDate('t.transaction_date', '<=', Carbon::today()->format('Y-m-d'));
        $this->scoped($q, 't.location_id', $location_id, $permitted);
        $sold = $q->selectRaw('tsl.variation_id vid, SUM(tsl.quantity - tsl.quantity_returned) qty, COUNT(DISTINCT DATE(t.transaction_date)) days, MAX(t.transaction_date) last')
            ->groupBy('tsl.variation_id')->havingRaw('days >= ? AND qty > 0', [self::REGULAR_DAYS])->get()->keyBy('vid');
        if ($sold->isEmpty()) {
            return [];
        }

        $s = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as vld', function ($j) use ($location_id, $permitted) {
                $j->on('vld.variation_id', '=', 'v.id');
                if (! empty($location_id)) {
                    $j->where('vld.location_id', '=', $location_id);
                } elseif (! empty($permitted) && $permitted !== 'all') {
                    $j->whereIn('vld.location_id', (array) $permitted);
                }
            })
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->whereIn('v.id', $sold->keys()->all())->whereNull('v.deleted_at')
            ->selectRaw('v.id vid, p.id pid, p.name, v.name vname, p.type, v.sub_sku sku, p.alert_quantity alert, v.default_purchase_price dpp,
                COALESCE(NULLIF(TRIM(BOTH "." FROM TRIM(u.short_name)), ""), u.actual_name) unit, COALESCE(SUM(vld.qty_available), 0) stock')
            ->groupBy('v.id', 'p.id', 'p.name', 'v.name', 'p.type', 'v.sub_sku', 'p.alert_quantity', 'v.default_purchase_price', 'u.short_name', 'u.actual_name')->get();

        $rows = [];
        foreach ($s as $r) {
            $x = $sold[$r->vid];
            $rate = (float) $x->qty / self::RATE_DAYS;
            $stock = (float) $r->stock;
            $left = $rate > 0 ? max(0, $stock) / $rate : null;
            if ($within !== null && ($left === null || $left >= $within)) {
                continue;
            }
            $rows[] = [
                'vid' => (int) $r->vid, 'pid' => (int) $r->pid, 'name' => self::name($r), 'sku' => $r->sku, 'unit' => $r->unit,
                'stock' => $stock, 'rate' => $rate, 'days_left' => $left, 'sold_days' => (int) $x->days, 'sold' => (float) $x->qty,
                'last_sold' => $x->last, 'alert' => $r->alert !== null ? (float) $r->alert : null,
                'order' => max(0, ceil($rate * $cover - max(0, $stock))),
                'cost' => (float) $r->dpp,
            ];
        }
        usort($rows, fn ($a, $b) => [$a['days_left'], -$a['rate']] <=> [$b['days_left'], -$b['rate']]);

        return $rows;
    }

    /**
     * Products at or below the minimum the business set (alert quantity), whatever their sales: a new shop, or a
     * medicine kept for emergencies that sells rarely. $except: variations already in the reorder list.
     */
    public function belowMinimum($business_id, $location_id, $permitted, array $except = [])
    {
        $q = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as vld', function ($j) use ($location_id, $permitted) {
                $j->on('vld.variation_id', '=', 'v.id');
                if (! empty($location_id)) {
                    $j->where('vld.location_id', '=', $location_id);
                } elseif (! empty($permitted) && $permitted !== 'all') {
                    $j->whereIn('vld.location_id', (array) $permitted);
                }
            })
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $business_id)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')
            ->whereNotNull('p.alert_quantity')->where('p.alert_quantity', '>', 0);
        if ($except) {
            $q->whereNotIn('v.id', $except);
        }

        return $q->selectRaw('v.id vid, p.id pid, p.name, v.name vname, p.type, v.sub_sku sku, p.alert_quantity alert, v.default_purchase_price dpp,
                COALESCE(NULLIF(TRIM(BOTH "." FROM TRIM(u.short_name)), ""), u.actual_name) unit, COALESCE(SUM(vld.qty_available), 0) stock')
            ->groupBy('v.id', 'p.id', 'p.name', 'v.name', 'p.type', 'v.sub_sku', 'p.alert_quantity', 'v.default_purchase_price', 'u.short_name', 'u.actual_name')
            ->havingRaw('COALESCE(SUM(vld.qty_available), 0) <= p.alert_quantity')->orderByRaw('COALESCE(SUM(vld.qty_available), 0) / p.alert_quantity')->limit(200)->get()
            ->map(fn ($r) => ['vid' => (int) $r->vid, 'name' => self::name($r), 'sku' => $r->sku, 'unit' => $r->unit, 'stock' => (float) $r->stock,
                'alert' => (float) $r->alert, 'order' => max(0, ceil(2 * (float) $r->alert - max(0, (float) $r->stock))), 'cost' => (float) $r->dpp])->all();
    }

    /** The last purchase of each variation: supplier, price, date (for the reorder list). */
    public function lastPurchases($business_id, array $vids)
    {
        if (! $vids) {
            return [];
        }
        $last = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $business_id)->where('t.type', 'purchase')->whereIn('pl.variation_id', $vids)
            ->selectRaw('pl.variation_id vid, MAX(pl.id) id')->groupBy('pl.variation_id')->pluck('id', 'vid');
        if ($last->isEmpty()) {
            return [];
        }

        return DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->whereIn('pl.id', $last->values()->all())
            ->get(['pl.variation_id', 'pl.purchase_price_inc_tax', 't.transaction_date', 'c.name', 'c.supplier_business_name'])
            ->mapWithKeys(fn ($r) => [$r->variation_id => ['supplier' => trim((string) ($r->supplier_business_name ?: $r->name)),
                'price' => (float) $r->purchase_price_inc_tax, 'date' => $r->transaction_date]])->all();
    }

    /**
     * Stock that will not sell before it expires: for each product, its lots oldest-expiry first are
     * used up at its selling rate (the last 60 days); what is left on the expiry day is at risk.
     * Also stock already expired.
     */
    public function expiry($business_id, $location_id, $permitted, $days = self::EXPIRY_DAYS)
    {
        $remaining = '(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - COALESCE(pl.mfg_quantity_used, 0))';
        $today = Carbon::today();
        $q = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->join('products as p', 'p.id', '=', 'pl.product_id')->join('variations as v', 'v.id', '=', 'pl.variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('t.business_id', $business_id)->whereIn('t.type', ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'])
            ->where('t.status', 'received')->where('p.enable_stock', 1)->whereNull('v.deleted_at')
            ->whereNotNull('pl.exp_date')->whereDate('pl.exp_date', '<=', $today->copy()->addDays($days)->format('Y-m-d'))
            ->whereRaw($remaining . ' > 0');
        $this->scoped($q, DB::raw(StockBook::BOUGHT_AT), $location_id, $permitted); // where the goods are
        $lots = $q->orderBy('pl.exp_date')->get(['pl.id', 'pl.variation_id as vid', 'p.id as pid', 'p.name', 'v.name as vname', 'p.type', 'v.sub_sku as sku',
            DB::raw('COALESCE(NULLIF(TRIM(BOTH "." FROM TRIM(u.short_name)), ""), u.actual_name) unit'), 'pl.exp_date', 'pl.lot_number',
            'pl.purchase_price_inc_tax as cost', DB::raw($remaining . ' as qty')]);

        $out = ['expired' => [], 'risk' => [], 'expired_value' => 0, 'risk_value' => 0];
        if ($lots->isEmpty()) {
            return $out;
        }
        // selling rate per product over the last 60 days
        $rq = DB::table('transaction_sell_lines as tsl')->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->where('t.business_id', $business_id)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereIn('tsl.variation_id', $lots->pluck('vid')->unique()->all())
            ->whereDate('t.transaction_date', '>=', $today->copy()->subDays(59)->format('Y-m-d'))->whereDate('t.transaction_date', '<=', $today->format('Y-m-d'));
        $this->scoped($rq, 't.location_id', $location_id, $permitted);
        $rate = $rq->selectRaw('tsl.variation_id vid, SUM(tsl.quantity - tsl.quantity_returned) / 60 r')->groupBy('tsl.variation_id')->pluck('r', 'vid');

        foreach ($lots->groupBy('vid') as $vid => $group) {
            $r = max(0, (float) ($rate[$vid] ?? 0));
            $used_before = 0;   // what the lots expiring earlier take from the sales
            $per = ['qty' => 0, 'value' => 0, 'first_exp' => null, 'lots' => 0, 'stock' => 0];
            foreach ($group as $lot) {
                $qty = (float) $lot->qty;
                $exp = Carbon::parse($lot->exp_date)->startOfDay();
                if ($exp->lt($today)) {
                    $out['expired'][] = ['vid' => (int) $vid, 'pid' => (int) $lot->pid, 'name' => self::name($lot), 'sku' => $lot->sku, 'unit' => $lot->unit,
                        'qty' => $qty, 'value' => $qty * (float) $lot->cost, 'exp' => $exp, 'lot' => $lot->lot_number];
                    $out['expired_value'] += $qty * (float) $lot->cost;
                    continue;
                }
                $sellable = $r * $today->diffInDays($exp);         // what sells until that day
                $for_this = max(0, $sellable - $used_before);       // what is left of it for this lot
                $sold = min($qty, $for_this);
                $used_before += $sold;
                $risk = $qty - $sold;
                $per['stock'] += $qty;
                if ($risk > 0.0001) {
                    $per['qty'] += $risk;
                    $per['value'] += $risk * (float) $lot->cost;
                    $per['lots']++;
                    $per['first_exp'] = $per['first_exp'] ?: $exp;
                }
            }
            if ($per['qty'] > 0) {
                $first = $group->first();
                $out['risk'][] = ['vid' => (int) $vid, 'pid' => (int) $first->pid, 'name' => self::name($first), 'sku' => $first->sku, 'unit' => $first->unit,
                    'qty' => $per['qty'], 'stock' => $per['stock'], 'value' => $per['value'], 'exp' => $per['first_exp'], 'rate' => $r,
                    'never_sells' => $r <= 0];
                $out['risk_value'] += $per['value'];
            }
        }
        usort($out['risk'], fn ($a, $b) => $b['value'] <=> $a['value']);
        usort($out['expired'], fn ($a, $b) => $b['value'] <=> $a['value']);

        return $out;
    }

    /** Everything the reminders need, worked out at most every 10 minutes per business and set of locations. */
    public function summary($business_id, $permitted, $fresh = false)
    {
        $key = 'pi_remind:' . $business_id . ':' . md5(json_encode($permitted)) . ':' . app()->getLocale();
        if (! $fresh && ($hit = Cache::get($key)) !== null) {
            return $hit;
        }
        $review = new BusinessReview($this->tu);
        $today = Carbon::today();
        $sum = ['at' => now()->toIso8601String()];

        $c = $review->balances($business_id, null, $today, $permitted, 'customer');
        $old = $c['ages']['31_60'] + $c['ages']['61_90'] + $c['ages']['90_plus'];
        // who to call first: the biggest debt that is more than 30 days old, else the biggest
        $late = array_values(array_filter($c['top'], fn ($x) => $x['days'] > 30));
        $sum['customers'] = ['total' => $c['total'], 'n' => $c['contacts'], 'old' => $old, 'over_90' => $c['ages']['90_plus'],
            'top' => $late ? [$late[0]] : array_slice($c['top'], 0, 1)];
        $s = $review->balances($business_id, null, $today, $permitted, 'supplier');
        $sum['suppliers'] = ['total' => $s['total'], 'n' => $s['contacts'], 'old' => $s['ages']['31_60'] + $s['ages']['61_90'] + $s['ages']['90_plus'],
            'top' => array_slice($s['top'], 0, 1)];

        $ro = $this->reorder($business_id, null, $permitted);
        $sum['reorder'] = ['n' => count($ro), 'out' => count(array_filter($ro, fn ($r) => $r['stock'] <= 0)),
            'no_alert' => count(array_filter($ro, fn ($r) => $r['alert'] === null || $r['alert'] <= 0)), 'first' => $ro[0] ?? null];

        $ex = $this->expiry($business_id, null, $permitted);
        $sum['expiry'] = ['risk_value' => $ex['risk_value'], 'risk_n' => count($ex['risk']), 'first' => $ex['risk'][0] ?? null,
            'expired_value' => $ex['expired_value'], 'expired_n' => count(array_unique(array_column($ex['expired'], 'vid')))];

        // money being lost: the last 30 days
        $ins = new BusinessInsights($this->tu);
        $from = $today->copy()->subDays(29);
        $chk = $ins->costCheck($business_id, null, $from->format('Y-m-d'), $today->format('Y-m-d'), $permitted);
        $cost = $review->costOfSales($business_id, null, $from, $today, $permitted);
        $sum['losses'] = ['suspect_n' => $chk['suspect_products'], 'suspect_loss' => $chk['suspect_loss'], 'suspect_first' => $chk['suspect'][0]['name'] ?? null,
            // sold below cost, less what the mistyped prices account for
            'below_n' => max(0, $cost['below_cost_lines']), 'below_loss' => max(0, $cost['below_cost_loss'] - $chk['suspect_loss'])];
        $dead = $ins->deadStock($business_id, null, $permitted);
        $sum['dead'] = Warehouse::is($business_id) ? ['value' => 0, 'n' => 0] : ['value' => $dead['value'], 'n' => $dead['n']]; // nothing is ever sold in a warehouse

        try {
            $lapsed = (new CustomerBuying($business_id, $permitted))->lapsed($today);
            $sum['lapsed'] = ['n' => count($lapsed), 'first' => $lapsed[0] ?? null];
        } catch (\Throwable $e) {
            $sum['lapsed'] = ['n' => 0, 'first' => null];
        }

        try {
            $sum['control'] = (new MonthEndControl($this->tu))->alerts($business_id, $permitted, $today);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Reminders: control alerts failed', ['error' => $e->getMessage()]);
            $sum['control'] = null;
        }

        Cache::put($key, $sum, now()->addMinutes(self::CACHE_MINUTES));

        return $sum;
    }

    /** Cached only (a page being drawn must not wait): null when not worked out yet. */
    public function cached($business_id, $permitted)
    {
        return Cache::get('pi_remind:' . $business_id . ':' . md5(json_encode($permitted)) . ':' . app()->getLocale());
    }

    // ------------------------------------------------------------------ the widget's items

    /** Items for the activity widget, group "remind". $quick: from the cache only. */
    public function items($user, $business_id, array $src, $quick = false)
    {
        $permitted = $user->permitted_locations();
        $sum = $quick ? $this->cached($business_id, $permitted) : $this->summary($business_id, $permitted);
        if (! $sum) {
            return [];
        }
        $f = fn ($n) => $this->tu->num_f($n, true);
        $page = url('reports/stock-to-act-on');
        $items = [];
        $add = function ($key, $icon, $color, $title, $sub, $url, $label) use (&$items) {
            $items[] = ['key' => 'rm_' . $key, 'kind' => 'remind', 'group' => 'remind', 'icon' => $icon, 'color' => $color,
                'title' => $title, 'sub' => $sub, 'action' => 'link', 'url' => $url, 'label' => $label, 'snooze' => true];
        };

        $ro = $sum['reorder'];
        if ($src['stock'] && $ro['n'] > 0) {
            $first = $ro['first'];
            $add('reorder', 'fa-box-open', '#d92d20',
                trans_choice('remind.reorder_t', $ro['n'], ['n' => $ro['n'], 'days' => self::SOON_DAYS]),
                ($ro['out'] ? trans_choice('remind.reorder_out', $ro['out'], ['n' => $ro['out']]) . ' ' : '')
                    . __('remind.reorder_s', ['name' => $first['name'], 'left' => $this->qty($first['stock']), 'rate' => $this->qty($first['rate'])]),
                $page . '#sa_reorder', __('remind.see_list'));
        }
        $ex = $sum['expiry'];
        if ($src['stock'] && $ex['expired_value'] > 0) {
            $add('expired', 'fa-skull-crossbones', '#b42318',
                trans_choice('remind.expired_t', $ex['expired_n'], ['n' => $ex['expired_n'], 'amount' => $f($ex['expired_value'])]),
                __('remind.expired_s'), $page . '#sa_expired', __('remind.see'));
        }
        if ($src['stock'] && $ex['risk_value'] > 0) {
            $first = $ex['first'];
            $add('expiry', 'fa-hourglass-half', '#b54708',
                trans_choice('remind.expiry_t', $ex['risk_n'], ['n' => $ex['risk_n'], 'amount' => $f($ex['risk_value'])]),
                __($first['never_sells'] ? 'remind.expiry_s_none' : 'remind.expiry_s', ['name' => $first['name'], 'qty' => $this->qty($first['qty']),
                    'date' => $this->tu->format_date($first['exp']->format('Y-m-d'))]),
                $page . '#sa_expiry', __('remind.see'));
        }
        $cu = $sum['customers'];
        if ($src['customers'] && $cu['total'] > 0.005) {
            $top = $cu['top'][0] ?? null;
            $add('customers', 'fa-hand-holding-usd', '#0e7490',
                trans_choice('remind.customers_t', $cu['n'], ['n' => $cu['n'], 'amount' => $f($cu['total'])]),
                ($cu['old'] > 0.005 ? __('remind.customers_old', ['amount' => $f($cu['old'])]) . ' ' : '')
                    . ($top ? __('remind.customers_s', ['name' => $top['name'], 'amount' => $f($top['due']), 'days' => $top['days']]) : ''),
                url('contacts?type=customer'), __('remind.see'));
        }
        $la = $sum['lapsed'] ?? null;
        if ($src['customers'] && $la && $la['n'] > 0 && $la['first']) {
            $x = $la['first'];
            $add('lapsed', 'fa-user-clock', '#7a5af8',
                trans_choice('buying.rm_lapsed_t', $la['n'], ['n' => $la['n']]),
                __('buying.rm_lapsed_s', ['name' => $x['name'], 'every' => $x['every'], 'days' => $x['since']]),
                $user->can('contacts_report.view') ? url('reports/customer-products?tab=lapsed') : action([\App\Http\Controllers\ContactController::class, 'show'], [$x['cid']]) . '?view=buying',
                __('remind.see'));
        }
        $su = $sum['suppliers'];
        if ($src['suppliers'] && $su['total'] > 0.005) {
            $top = $su['top'][0] ?? null;
            $add('suppliers', 'fa-truck-loading', '#475467',
                trans_choice('remind.suppliers_t', $su['n'], ['n' => $su['n'], 'amount' => $f($su['total'])]),
                $top ? __('remind.suppliers_s', ['name' => $top['name'], 'amount' => $f($top['due']), 'days' => $top['days']]) : '',
                url('contacts?type=supplier'), __('remind.see'));
        }
        $lo = $sum['losses'];
        if ($src['losses'] && $lo['suspect_n'] > 0) {
            $add('suspect', 'fa-keyboard', '#b42318',
                trans_choice('remind.suspect_t', $lo['suspect_n'], ['n' => $lo['suspect_n']]),
                __('remind.suspect_s', ['name' => $lo['suspect_first'], 'amount' => $f($lo['suspect_loss'])]),
                url('reports/business-insights?period=custom&start=' . Carbon::today()->subDays(29)->format('Y-m-d') . '&end=' . Carbon::today()->format('Y-m-d')) . '#in_checks',
                __('remind.see'));
        }
        if ($src['losses'] && $lo['below_loss'] >= 1) {
            $add('below', 'fa-level-down-alt', '#b54708',
                __('remind.below_t', ['amount' => $f($lo['below_loss'])]), __('remind.below_s'),
                url('reports/business-insights') . '#in_low_margin', __('remind.see'));
        }
        $de = $sum['dead'];
        if (($src['losses'] || $src['stock']) && $de['value'] > 0.005 && $de['n'] > 0) {
            $add('dead', 'fa-couch', '#667085',
                trans_choice('remind.dead_t', $de['n'], ['n' => $de['n'], 'amount' => $f($de['value'])]), __('remind.dead_s'),
                $src['losses'] ? url('reports/business-insights') . '#in_asleep' : $page . '#sa_reorder', __('remind.see'));
        }

        // control: what an owner should hear about now (Month-end & control)
        $co = $sum['control'] ?? null;
        if (! empty($src['control']) && $co) {
            $me = url('reports/month-end');
            $recent = $me . '?' . http_build_query(['period' => 'custom', 'start' => Carbon::today()->subDay()->format('Y-m-d'), 'end' => Carbon::today()->format('Y-m-d')]);
            if ($co['short']['n'] > 0) {
                $x = $co['short']['first'];
                $add('cash_short', 'fa-cash-register', '#b42318',
                    trans_choice('control.al_short_t', $co['short']['n'], ['n' => $co['short']['n'], 'amount' => $f($co['short']['total'])]),
                    __('control.al_short_s', ['name' => $x['by'], 'date' => $this->tu->format_date($x['closed']->format('Y-m-d H:i'), true),
                        'expected' => $f($x['expected']), 'counted' => $f($x['counted'])]),
                    $recent . '#me_cash', __('remind.see'));
            }
            if ($co['deleted']['n'] > 0) {
                $x = $co['deleted']['first'];
                $add('deleted', 'fa-trash-alt', '#b54708',
                    trans_choice('control.al_deleted_t', $co['deleted']['n'], ['n' => $co['deleted']['n']]),
                    __('control.al_deleted_s', ['kind' => mb_strtolower(__('control.del_' . $x['kind'])), 'ref' => (string) $x['ref'], 'name' => $x['by']]),
                    $recent . '#me_deleted', __('remind.see'));
            }
            if ($co['open_long'] > 0) {
                $add('registers_open', 'fa-door-open', '#b54708',
                    trans_choice('control.al_open_t', $co['open_long'], ['n' => $co['open_long']]), __('control.al_open_s'),
                    $me . '?period=this_month#me_cash', __('remind.see'));
            }
            if ($co['month']) {
                $mo = $co['month'];
                $add('month_end', 'fa-calendar-check', '#475467',
                    $mo['ended'] ? __('control.al_month_ended', ['month' => $mo['label']])
                        : trans_choice('control.al_month_ending', $mo['days'], ['n' => $mo['days'], 'month' => $mo['label']]),
                    __('control.al_month_s'), $me . '?period=' . $mo['preset'] . '#me_checklist', __('remind.see'));
            }
        }

        // money that may be going missing comes first: cash short, deletions, registers left open
        $first = ['rm_cash_short' => 0, 'rm_deleted' => 1, 'rm_registers_open' => 2];
        $i = 0;
        foreach ($items as &$it) {
            $it['_o'] = [$first[$it['key']] ?? 9, $i++];
        }
        unset($it);
        usort($items, fn ($a, $b) => $a['_o'] <=> $b['_o']);
        foreach ($items as &$it) {
            unset($it['_o']);
        }
        unset($it);

        return $items;
    }

    protected function qty($n)
    {
        $n = (float) $n;

        return rtrim(rtrim(number_format($n, $n < 10 ? 1 : 0, '.', ','), '0'), '.') ?: '0';
    }
}
