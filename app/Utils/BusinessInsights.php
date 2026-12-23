<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: Reports > Business insights — where the business makes its money and where to put more.
 *
 * - categories: sales, gross profit, margin, the stock money each ties up now and what that stock
 *   earns a year (yearly profit / stock at cost), with a plain verdict (invest more, keep, watch, buy less);
 * - products: the best earners (and those about to run out), low margins, growing / shrinking,
 *   money asleep on the shelves (no sale in 90 days, or far more stock than sales need);
 * - for clinics: income by kind of service and by doctor;
 * - when the sales happen (day of the week, hour), costs that grew;
 * - what makes the figures less reliable (sales with no purchase price);
 * - recommendations in plain words, the most useful first.
 *
 * Gross profit uses the same rule as the Profit / Loss report (TransactionUtil::getGrossProfit):
 * sold quantity less returns x (price - purchase price of the lots it came from), prices with tax,
 * so the categories add up to the report's gross profit.
 */
class BusinessInsights
{
    /** Days without a sale after which stock counts as asleep. */
    const DEAD_DAYS = 90;

    /** Fewer days of stock left than this: reorder now. */
    const LOW_COVER_DAYS = 14;

    /** More days of stock than this: overstocked (what is beyond 90 days is money tied up). */
    const OVER_COVER_DAYS = 180;

    /** @var TransactionUtil */
    protected $tu;

    protected $bid;

    protected $loc;

    protected $perm;

    public function __construct(TransactionUtil $tu)
    {
        $this->tu = $tu;
    }

    /** Ready-made periods: the last 90 days first (enough sales to judge), then the review's own. */
    public static function presets(Carbon $today = null)
    {
        $t = ($today ?: Carbon::today())->copy();

        return ['last_90' => [$t->copy()->subDays(89), $t->copy()], 'last_180' => [$t->copy()->subDays(179), $t->copy()]]
            + BusinessReview::presets($t);
    }

    public static function previousPeriod(Carbon $s, Carbon $e, $preset = null)
    {
        return in_array($preset, ['last_90', 'last_180'], true)
            ? [$s->copy()->subDays($s->diffInDays($e) + 1), $s->copy()->subDay()]
            : BusinessReview::previousPeriod($s, $e, $preset);
    }

    public function build($business_id, $location_id, Carbon $s, Carbon $e, $permitted = 'all', $preset = null)
    {
        $this->bid = $business_id;
        $this->loc = $location_id;
        $this->perm = $permitted;
        $s = $s->copy()->startOfDay();
        $e = $e->copy()->startOfDay();
        $days = $s->diffInDays($e) + 1;
        [$ps, $pe] = self::previousPeriod($s, $e, $preset);
        $pdays = $ps->diffInDays($pe) + 1;

        // products: this period and the one before
        $now = $this->byProduct($s, $e);
        $before = $this->byProduct($ps, $pe);
        $stock = $this->stockNow();
        $last_sale = $this->lastSale();

        $products = [];
        foreach ($now as $vid => $r) {
            $p = $before[$vid] ?? null;
            $st = $stock[$vid] ?? null;
            $daily_qty = $r['qty'] / $days;
            $qty_left = $st ? $st['qty'] : 0;
            $r['prev_profit'] = $p ? $p['profit'] : null;
            $r['prev_revenue'] = $p ? $p['revenue'] : null;
            $r['change'] = $p ? BusinessReview::change($r['profit'], $p['profit']) : null;
            $r['stock_qty'] = $qty_left;
            $r['stock_value'] = $st ? $st['value'] : 0;
            $r['cover_days'] = $r['stock'] && $daily_qty > 0 ? max(0, $qty_left) / $daily_qty : null;
            $r['daily_profit'] = $r['profit'] / $days;
            $products[$vid] = $r;
        }

        $categories = $this->categories($products, $before, $stock, $days, $pdays);
        $totals = $this->totals($products, $categories, $days);
        $prev_profit = array_sum(array_column($before, 'profit'));
        $prev_revenue = array_sum(array_column($before, 'revenue'));
        // the period before scaled to as many days, so a shorter or longer one still compares
        $totals['profit_change'] = $before ? BusinessReview::change($totals['profit'], $prev_profit * $days / max(1, $pdays)) : null;
        $totals['revenue_change'] = $before ? BusinessReview::change($totals['revenue'], $prev_revenue * $days / max(1, $pdays)) : null;

        $checks = $this->checks($s, $e);

        $d = [
            'start' => $s, 'end' => $e, 'days' => $days,
            'previous' => ['start' => $ps, 'end' => $pe, 'days' => $pdays,
                'revenue' => array_sum(array_column($before, 'revenue')), 'profit' => array_sum(array_column($before, 'profit'))],
            'totals' => $totals,
            'categories' => $categories,
            'stars' => $this->stars($products),
            'running_out' => $this->runningOut($products),
            'low_margin' => $this->lowMargin($products, $totals, array_column($checks['suspect'], 'vid')),
            'movers' => $this->movers($products, $before),
            'asleep' => $this->asleep($stock, $last_sale, $products, $days),
            'clinic' => $this->clinic($s, $e, $ps, $pe),
            'timing' => $this->timing($s, $e),
            'costs' => $this->costs($s, $e, $ps, $pe),
            'checks' => $checks,
        ];
        $d['recommendations'] = $this->recommendations($d);

        return $d;
    }

    // ------------------------------------------------------------------ the figures

    protected function scoped($q, $col)
    {
        if (! empty($this->perm) && $this->perm !== 'all') {
            $q->whereIn($col, (array) $this->perm);
        }
        if (! empty($this->loc)) {
            $q->where($col, $this->loc);
        }

        return $q;
    }

    protected function between($q, $col, Carbon $s, Carbon $e)
    {
        return $q->whereDate($col, '>=', $s->format('Y-m-d'))->whereDate($col, '<=', $e->format('Y-m-d'));
    }

    protected function lines(Carbon $s, Carbon $e)
    {
        $q = DB::table('transaction_sell_lines as tsl')->join('transactions as sale', 'tsl.transaction_id', '=', 'sale.id')
            ->join('products as P', 'tsl.product_id', '=', 'P.id')
            ->where('sale.business_id', $this->bid)->where('sale.type', 'sell')->where('sale.status', 'final')
            ->where('tsl.children_type', '!=', 'combo');
        $this->scoped($q, 'sale.location_id');

        return $this->between($q, 'sale.transaction_date', $s, $e);
    }

    /**
     * Per variation: name, category, revenue, quantity, gross profit (the Profit / Loss rule), whether
     * it is a stocked product.
     */
    public function byProduct(Carbon $s, Carbon $e)
    {
        $rows = $this->lines($s, $e)
            ->join('variations as v', 'v.id', '=', 'tsl.variation_id')
            ->leftJoin('categories as c', 'c.id', '=', 'P.category_id')
            ->leftJoin('units as u', 'u.id', '=', 'P.unit_id')
            ->selectRaw('tsl.variation_id vid, P.id pid, P.name, v.name vname, P.type, v.sub_sku sku, P.enable_stock, COALESCE(P.category_id, 0) cid, c.name cname,
                COALESCE(NULLIF(TRIM(BOTH "." FROM TRIM(u.short_name)), ""), u.actual_name) unit,
                SUM(tsl.quantity - tsl.quantity_returned) qty, SUM((tsl.quantity - tsl.quantity_returned) * tsl.unit_price_inc_tax) revenue')
            ->groupBy('tsl.variation_id', 'P.id', 'P.name', 'v.name', 'P.type', 'v.sub_sku', 'P.enable_stock', 'P.category_id', 'c.name', 'u.short_name', 'u.actual_name')
            ->get();

        // gross profit, exactly as TransactionUtil::getGrossProfit counts it, per variation
        $combo = '(SELECT SUM((tspl2.quantity - tspl2.qty_returned) * (tsl2.unit_price_inc_tax - pl2.purchase_price_inc_tax)) FROM transaction_sell_lines AS tsl2
            JOIN transaction_sell_lines_purchase_lines AS tspl2 ON tsl2.id = tspl2.sell_line_id JOIN purchase_lines AS pl2 ON tspl2.purchase_line_id = pl2.id
            WHERE tsl2.parent_sell_line_id = tsl.id)';
        $profit = $this->lines($s, $e)
            ->leftJoin('transaction_sell_lines_purchase_lines as TSPL', 'tsl.id', '=', 'TSPL.sell_line_id')
            ->leftJoin('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id')
            ->selectRaw('tsl.variation_id vid, SUM(IF(TSPL.id IS NULL AND P.type = "combo", ' . $combo . ', IF(P.enable_stock = 0, (tsl.quantity - tsl.quantity_returned) * tsl.unit_price_inc_tax,
                (TSPL.quantity - TSPL.qty_returned) * (tsl.unit_price_inc_tax - PL.purchase_price_inc_tax)))) profit')
            ->groupBy('tsl.variation_id')->pluck('profit', 'vid');

        $out = [];
        foreach ($rows as $r) {
            $revenue = (float) $r->revenue;
            $gp = (float) ($profit[$r->vid] ?? 0);
            $out[$r->vid] = [
                'vid' => (int) $r->vid, 'pid' => (int) $r->pid, 'sku' => $r->sku, 'unit' => $r->unit,
                'name' => $r->name . ($r->type === 'variable' && $r->vname && strtoupper($r->vname) !== 'DUMMY' ? ' - ' . $r->vname : ''),
                'cid' => (int) $r->cid, 'category' => $r->cname,
                'stock' => (int) $r->enable_stock === 1,
                'qty' => (float) $r->qty, 'revenue' => $revenue, 'profit' => $gp,
                'margin' => abs($revenue) > 0.005 ? $gp / $revenue * 100 : null,
            ];
        }

        return $out;
    }

    /** Stock held now, at cost, per variation (the lots still on hand), with its category. */
    public function stockNow()
    {
        $remaining = '(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - COALESCE(pl.mfg_quantity_used, 0))';
        $q = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->join('products as p', 'p.id', '=', 'pl.product_id')
            ->join('variations as v', 'v.id', '=', 'pl.variation_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('t.business_id', $this->bid)->whereIn('t.type', ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'])
            ->where('t.status', 'received')->where('p.enable_stock', 1)->whereNull('v.deleted_at')
            ->whereRaw($remaining . ' > 0');
        $this->scoped($q, 't.location_id');

        $out = [];
        foreach ($q->selectRaw('pl.variation_id vid, p.id pid, p.name, v.name vname, p.type, v.sub_sku sku, COALESCE(p.category_id, 0) cid, c.name cname, p.is_inactive,
                COALESCE(NULLIF(TRIM(BOTH "." FROM TRIM(u.short_name)), ""), u.actual_name) unit,
                SUM(' . $remaining . ') qty, SUM(' . $remaining . ' * pl.purchase_price_inc_tax) value, MIN(pl.exp_date) first_expiry, MIN(t.transaction_date) since')
            ->groupBy('pl.variation_id', 'p.id', 'p.name', 'v.name', 'p.type', 'v.sub_sku', 'p.category_id', 'c.name', 'p.is_inactive', 'u.short_name', 'u.actual_name')->get() as $r) {
            $out[$r->vid] = [
                'vid' => (int) $r->vid, 'pid' => (int) $r->pid, 'sku' => $r->sku, 'unit' => $r->unit,
                'name' => $r->name . ($r->type === 'variable' && $r->vname && strtoupper($r->vname) !== 'DUMMY' ? ' - ' . $r->vname : ''),
                'cid' => (int) $r->cid, 'category' => $r->cname,
                'qty' => (float) $r->qty, 'value' => (float) $r->value, 'first_expiry' => $r->first_expiry, 'since' => $r->since,
            ];
        }

        return $out;
    }

    /** The last day each variation sold (any time). */
    protected function lastSale()
    {
        $q = DB::table('transaction_sell_lines as tsl')->join('transactions as sale', 'tsl.transaction_id', '=', 'sale.id')
            ->where('sale.business_id', $this->bid)->where('sale.type', 'sell')->where('sale.status', 'final');
        $this->scoped($q, 'sale.location_id');

        return $q->selectRaw('tsl.variation_id vid, MAX(sale.transaction_date) last')->groupBy('tsl.variation_id')->pluck('last', 'vid')->all();
    }

    /**
     * Each category: sales, gross profit, margin, share of the profit, stock held now and its yearly
     * return (gross profit over a year / stock at cost), change against the period before, verdict.
     */
    protected function categories(array $products, array $before, array $stock, $days, $pdays)
    {
        $cats = [];
        $blank = fn ($cid, $name) => ['cid' => $cid, 'name' => $name, 'revenue' => 0, 'profit' => 0, 'prev_profit' => 0, 'prev_seen' => false,
            'stock_value' => 0, 'stocked' => false, 'items' => 0];
        foreach ($products as $p) {
            $cats[$p['cid']] = $cats[$p['cid']] ?? $blank($p['cid'], $p['category']);
            $cats[$p['cid']]['revenue'] += $p['revenue'];
            $cats[$p['cid']]['profit'] += $p['profit'];
            $cats[$p['cid']]['items']++;
            $cats[$p['cid']]['stocked'] = $cats[$p['cid']]['stocked'] || $p['stock'];
        }
        foreach ($before as $p) {
            $cats[$p['cid']] = $cats[$p['cid']] ?? $blank($p['cid'], $p['category']);
            $cats[$p['cid']]['prev_profit'] += $p['profit'];
            $cats[$p['cid']]['prev_seen'] = true;
        }
        foreach ($stock as $st) {
            $cats[$st['cid']] = $cats[$st['cid']] ?? $blank($st['cid'], $st['category']);
            $cats[$st['cid']]['stock_value'] += $st['value'];
            $cats[$st['cid']]['stocked'] = true;
        }
        $total_profit = array_sum(array_column($cats, 'profit'));
        $total_stock = array_sum(array_column($cats, 'stock_value'));
        $year = 365 / max(1, $days);

        foreach ($cats as &$c) {
            $c['margin'] = abs($c['revenue']) > 0.005 ? $c['profit'] / $c['revenue'] * 100 : null;
            $c['profit_share'] = $total_profit > 0 ? $c['profit'] / $total_profit * 100 : null;
            $c['stock_share'] = $total_stock > 0 ? $c['stock_value'] / $total_stock * 100 : null;
            // the period before, scaled to the same number of days
            $prev = $c['prev_seen'] ? $c['prev_profit'] * $days / max(1, $pdays) : null;
            $c['change'] = BusinessReview::change($c['profit'], $prev);
            $c['return'] = $c['stock_value'] > 0.005 ? $c['profit'] * $year / $c['stock_value'] * 100 : null;
        }
        unset($c);

        // the business's own yardsticks: the return of all its stock together, and how its profit moved
        $overall = $total_stock > 0.005 ? $total_profit * $year / $total_stock * 100 : null;
        $prev_total = array_sum(array_column($cats, 'prev_profit')) * $days / max(1, $pdays);
        $overall_change = BusinessReview::change($total_profit, $prev_total);
        foreach ($cats as &$c) {
            $c['verdict'] = $this->verdict($c, $overall, $overall_change);
        }
        unset($c);

        $cats = array_values(array_filter($cats, fn ($c) => abs($c['revenue']) > 0.005 || $c['stock_value'] > 0.005));
        usort($cats, fn ($a, $b) => $b['profit'] <=> $a['profit']);

        return $cats;
    }

    /**
     * invest | keep | watch | reduce | grow (services: no stock) | idle (stock, no sale).
     * "watch" = falling clearly faster than the business as a whole (when everything falls together,
     * the business-wide fall is said once, not for every category).
     */
    protected function verdict(array $c, $overall, $overall_change = null)
    {
        if (abs($c['revenue']) < 0.005) {
            return 'idle';
        }
        if ($c['profit'] < 0 || ($c['margin'] !== null && $c['margin'] < 5)) {
            return 'reduce';
        }
        if ($c['stock_value'] < 0.005) {
            // services or goods sold out: judged on their growth only
            return $this->fellAlone($c['change'], $overall_change, -15) ? 'watch' : 'grow';
        }
        if ($this->fellAlone($c['change'], $overall_change, -20)) {
            return 'watch';
        }
        if ($overall !== null && $overall > 0) {
            if ($c['return'] >= $overall * 1.25 && $c['profit_share'] >= 2) {
                return 'invest';
            }
            if ($c['return'] < $overall * 0.5 && $c['stock_share'] >= 3) {
                return 'reduce';
            }
        }

        return 'keep';
    }

    protected function fellAlone($change, $overall_change, $limit)
    {
        return $change !== null && $change <= $limit && ($overall_change === null || $change <= $overall_change - 15);
    }

    protected function totals(array $products, array $categories, $days)
    {
        $revenue = array_sum(array_column($products, 'revenue'));
        $profit = array_sum(array_column($products, 'profit'));
        $stock_value = array_sum(array_column($categories, 'stock_value'));

        return [
            'revenue' => $revenue, 'profit' => $profit,
            'margin' => abs($revenue) > 0.005 ? $profit / $revenue * 100 : null,
            'stock_value' => $stock_value,
            'return' => $stock_value > 0.005 ? $profit * 365 / max(1, $days) / $stock_value * 100 : null,
            'products_sold' => count($products),
        ];
    }

    /** The 10 products that earned the most. */
    protected function stars(array $products)
    {
        $list = array_values(array_filter($products, fn ($p) => $p['profit'] > 0));
        usort($list, fn ($a, $b) => $b['profit'] <=> $a['profit']);

        return array_slice($list, 0, 10);
    }

    /** Products that earn money and will run out soon: what reordering protects first. */
    protected function runningOut(array $products)
    {
        $list = array_values(array_filter($products, fn ($p) => $p['stock'] && $p['profit'] > 0 && $p['cover_days'] !== null
            && $p['cover_days'] < self::LOW_COVER_DAYS && $p['qty'] > 0));
        usort($list, fn ($a, $b) => $b['daily_profit'] <=> $a['daily_profit']);

        return ['count' => count($list), 'daily_profit' => array_sum(array_column($list, 'daily_profit')), 'rows' => array_slice($list, 0, 12)];
    }

    /** Products that sell a lot but leave little: their price or purchase cost needs a look. */
    protected function lowMargin(array $products, array $totals, array $suspect = [])
    {
        $by_revenue = array_values($products);
        usort($by_revenue, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        $top = array_slice($by_revenue, 0, 60);
        // a purchase price typed wrong is shown with the data checks, not here
        $list = array_values(array_filter($top, fn ($p) => $p['stock'] && $p['margin'] !== null && $p['margin'] < 10 && $p['revenue'] > 0 && ! in_array($p['vid'], $suspect, true)));
        usort($list, fn ($a, $b) => $a['margin'] <=> $b['margin']);

        return array_slice($list, 0, 10);
    }

    /** Biggest rises and falls in profit against the period before. */
    protected function movers(array $products, array $before)
    {
        $all = $products;
        foreach ($before as $vid => $p) {
            if (! isset($all[$vid])) {
                $all[$vid] = $p + ['prev_profit' => $p['profit'], 'change' => null];
                $all[$vid]['profit'] = 0;
                $all[$vid]['revenue'] = 0;
            }
        }
        $rows = [];
        foreach ($all as $p) {
            $prev = $p['prev_profit'] ?? 0;
            $diff = $p['profit'] - (float) $prev;
            if (abs($diff) >= 0.005) {
                $rows[] = ['name' => $p['name'], 'sku' => $p['sku'], 'profit' => $p['profit'], 'prev' => (float) $prev, 'diff' => $diff,
                    'change' => BusinessReview::change($p['profit'], $prev)];
            }
        }
        $up = array_values(array_filter($rows, fn ($r) => $r['diff'] > 0));
        $down = array_values(array_filter($rows, fn ($r) => $r['diff'] < 0));
        usort($up, fn ($a, $b) => $b['diff'] <=> $a['diff']);
        usort($down, fn ($a, $b) => $a['diff'] <=> $b['diff']);

        return ['up' => array_slice($up, 0, 6), 'down' => array_slice($down, 0, 6)];
    }

    /**
     * Asleep = no sale since $cut AND the stock was already here then: goods that arrived last week have had no
     * time to sell (a shop that just opened was told its whole stock was "asleep for 90 days").
     * $since: when the oldest lot still on hand arrived.
     */
    public static function noSaleSince($last, $since, Carbon $cut): bool
    {
        if ($last && Carbon::parse($last)->gte($cut)) {
            return false;
        }

        return ! $since || Carbon::parse($since)->lt($cut);
    }

    /**
     * Money asleep on the shelves: stock of products with no sale in DEAD_DAYS (or never sold), and
     * the part of the stock beyond 90 days of sales for products with more than OVER_COVER_DAYS.
     */
    protected function asleep(array $stock, array $last_sale, array $products, $days)
    {
        $cut = Carbon::today()->subDays(self::DEAD_DAYS);
        $dead = [];
        $over = [];
        foreach ($stock as $vid => $st) {
            if ($st['value'] < 0.005) {
                continue;
            }
            $last = $last_sale[$vid] ?? null;
            if (self::noSaleSince($last, $st['since'] ?? null, $cut)) {
                $dead[] = $st + ['last' => $last ? Carbon::parse($last) : null];
                continue;
            }
            $p = $products[$vid] ?? null;
            if ($p && $p['qty'] > 0) {
                $cover = $st['qty'] / ($p['qty'] / $days);
                if ($cover > self::OVER_COVER_DAYS) {
                    $excess_qty = $st['qty'] - ($p['qty'] / $days) * 90;
                    $over[] = $st + ['cover_days' => $cover, 'excess_value' => $st['value'] * $excess_qty / $st['qty']];
                }
            }
        }
        usort($dead, fn ($a, $b) => $b['value'] <=> $a['value']);
        usort($over, fn ($a, $b) => $b['excess_value'] <=> $a['excess_value']);

        return [
            'dead_value' => array_sum(array_column($dead, 'value')), 'dead_count' => count($dead), 'dead' => array_slice($dead, 0, 12),
            'over_value' => array_sum(array_column($over, 'excess_value')), 'over_count' => count($over), 'over' => array_slice($over, 0, 8),
        ];
    }

    /**
     * Clinics: what the patients were charged for (consultation, laboratory, imaging...) and for each
     * doctor, with the period before. null when the business has no clinic charges.
     */
    protected function clinic(Carbon $s, Carbon $e, Carbon $ps, Carbon $pe)
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('visit_charges')) {
            return null;
        }
        $base = function (Carbon $a, Carbon $b) {
            $q = DB::table('visit_charges as vc')->leftJoin('visits as v', 'v.id', '=', 'vc.visit_id')
                ->where('vc.business_id', $this->bid)->where('vc.charge_type', '!=', 'deposit');
            if (! empty($this->loc) || (! empty($this->perm) && $this->perm !== 'all')) {
                $this->scoped($q, 'v.location_id');
            }

            return $this->between($q, 'vc.created_at', $a, $b);
        };
        $kinds = $base($s, $e)->selectRaw('vc.charge_type k, SUM(vc.amount) amount, COUNT(*) n')->groupBy('vc.charge_type')->get()->keyBy('k');
        $pkinds = $base($ps, $pe)->selectRaw('vc.charge_type k, SUM(vc.amount) amount')->groupBy('vc.charge_type')->pluck('amount', 'k');
        if ($kinds->isEmpty() && $pkinds->isEmpty()) {
            return null;
        }
        $total = (float) $kinds->sum('amount');
        $by_kind = [];
        foreach ($kinds as $k => $r) {
            $by_kind[] = ['kind' => $k, 'amount' => (float) $r->amount, 'n' => (int) $r->n, 'share' => $total > 0 ? $r->amount / $total * 100 : 0,
                'change' => BusinessReview::change($r->amount, $pkinds[$k] ?? null)];
        }
        usort($by_kind, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        $docs = $base($s, $e)->whereNotNull('v.doctor_id')->leftJoin('users as u', 'u.id', '=', 'v.doctor_id')
            ->selectRaw("v.doctor_id id, TRIM(CONCAT(COALESCE(u.surname,''),' ',COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))) name,
                COUNT(DISTINCT vc.visit_id) visits, COUNT(DISTINCT vc.contact_id) patients, SUM(vc.amount) amount")
            ->groupBy('v.doctor_id', 'u.surname', 'u.first_name', 'u.last_name')->orderByDesc('amount')->get();
        $pdocs = $base($ps, $pe)->whereNotNull('v.doctor_id')->selectRaw('v.doctor_id id, SUM(vc.amount) amount')->groupBy('v.doctor_id')->pluck('amount', 'id');
        $by_doctor = $docs->map(fn ($r) => ['name' => trim(preg_replace('/\s+/', ' ', $r->name)) ?: '#' . $r->id, 'visits' => (int) $r->visits, 'patients' => (int) $r->patients,
            'amount' => (float) $r->amount, 'per_visit' => $r->visits ? (float) $r->amount / $r->visits : 0,
            'share' => $total > 0 ? $r->amount / $total * 100 : 0, 'change' => BusinessReview::change($r->amount, $pdocs[$r->id] ?? null)])->all();

        return ['total' => $total, 'prev_total' => (float) $pkinds->sum(), 'by_kind' => $by_kind, 'by_doctor' => $by_doctor];
    }

    /** Sales by day of the week and by hour: when to have the staff and the stock. */
    protected function timing(Carbon $s, Carbon $e)
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $this->between($q, 't.transaction_date', $s, $e);
        $wd = (clone $q)->selectRaw('WEEKDAY(t.transaction_date) d, COUNT(*) n, SUM(t.final_total) total')->groupBy('d')->get()->keyBy('d');
        $hr = (clone $q)->selectRaw('HOUR(t.transaction_date) h, COUNT(*) n, SUM(t.final_total) total')->groupBy('h')->get()->keyBy('h');

        // how many of each weekday the period has, so a day is judged on its average
        $count = array_fill(0, 7, 0);
        for ($d = $s->copy(); $d->lte($e); $d->addDay()) {
            $count[($d->dayOfWeekIso - 1)]++;
        }
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $r = $wd[$i] ?? null;
            $days[] = ['d' => $i, 'n' => $r ? (int) $r->n : 0, 'total' => $r ? (float) $r->total : 0,
                'avg' => $r && $count[$i] ? (float) $r->total / $count[$i] : 0];
        }
        $hours = [];
        foreach ($hr as $h => $r) {
            $hours[] = ['h' => (int) $h, 'n' => (int) $r->n, 'total' => (float) $r->total];
        }
        usort($hours, fn ($a, $b) => $a['h'] <=> $b['h']);
        $total = array_sum(array_column($hours, 'total'));
        // the busiest two-hour stretch
        $best = null;
        $by_h = array_column($hours, 'total', 'h');
        foreach ($by_h as $h => $v) {
            $two = $v + ($by_h[$h + 1] ?? 0);
            if ($best === null || $two > $best['total']) {
                $best = ['from' => $h, 'to' => $h + 2, 'total' => $two];
            }
        }

        return ['days' => $days, 'hours' => $hours, 'total' => $total,
            'max_day' => max(array_merge([0], array_column($days, 'avg'))), 'max_hour' => max(array_merge([0], array_column($hours, 'total'))),
            'peak' => $best && $total > 0 ? $best + ['share' => $best['total'] / $total * 100] : null];
    }

    /** Expense categories against the period before, the biggest rises first. */
    protected function costs(Carbon $s, Carbon $e, Carbon $ps, Carbon $pe)
    {
        $get = function (Carbon $a, Carbon $b) {
            $q = DB::table('transactions as t')->leftJoin('expense_categories as ec', 'ec.id', '=', 't.expense_category_id')
                ->where('t.business_id', $this->bid)->where('t.type', 'expense')->where('t.status', 'final');
            $this->scoped($q, 't.location_id');
            $this->between($q, 't.transaction_date', $a, $b);

            return $q->selectRaw('COALESCE(t.expense_category_id, 0) id, COALESCE(ec.name, "") name, SUM(t.final_total) amount')
                ->groupBy('t.expense_category_id', 'ec.name')->get()->keyBy('id');
        };
        $now = $get($s, $e);
        $before = $get($ps, $pe);
        $rows = [];
        foreach ($now->keys()->merge($before->keys())->unique() as $id) {
            $a = (float) ($now[$id]->amount ?? 0);
            $b = (float) ($before[$id]->amount ?? 0);
            $rows[] = ['name' => ($now[$id]->name ?? $before[$id]->name ?? ''), 'amount' => $a, 'prev' => $b, 'diff' => $a - $b, 'change' => BusinessReview::change($a, $b)];
        }
        usort($rows, fn ($x, $y) => $y['diff'] <=> $x['diff']);

        return ['total' => (float) $now->sum('amount'), 'prev_total' => (float) $before->sum('amount'), 'rows' => array_slice($rows, 0, 8)];
    }

    /**
     * What makes the profit figures unreliable: sales of stocked products whose lots had no purchase
     * price (counted as 100% profit), and the products behind them.
     */
    public function checks(Carbon $s, Carbon $e)
    {
        $q = $this->lines($s, $e)
            ->join('transaction_sell_lines_purchase_lines as TSPL', 'tsl.id', '=', 'TSPL.sell_line_id')
            ->join('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id')
            ->join('variations as v', 'v.id', '=', 'tsl.variation_id')
            ->where('P.enable_stock', 1)->where('PL.purchase_price_inc_tax', '<=', 0)
            ->whereRaw('TSPL.quantity > TSPL.qty_returned');
        $rows = $q->selectRaw('tsl.variation_id vid, P.id pid, P.name, v.name vname, P.type, v.sub_sku sku, v.default_purchase_price dpp,
                SUM((TSPL.quantity - TSPL.qty_returned) * tsl.unit_price_inc_tax) value, COUNT(DISTINCT tsl.id) n')
            ->groupBy('tsl.variation_id', 'P.id', 'P.name', 'v.name', 'P.type', 'v.sub_sku', 'v.default_purchase_price')->orderByDesc('value')->get();

        // purchase prices far above the selling price (3 times or more): almost always a typing
        // mistake on the purchase (85,000 for 850), which turns every sale of that lot into a big loss
        $suspect = $this->lines($s, $e)
            ->join('transaction_sell_lines_purchase_lines as TSPL', 'tsl.id', '=', 'TSPL.sell_line_id')
            ->join('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id')
            ->join('transactions as PT', 'PT.id', '=', 'PL.transaction_id')
            ->join('variations as v', 'v.id', '=', 'tsl.variation_id')
            ->where('P.enable_stock', 1)->where('tsl.unit_price_inc_tax', '>', 0)
            ->whereRaw('PL.purchase_price_inc_tax >= 3 * tsl.unit_price_inc_tax')
            ->whereRaw('TSPL.quantity > TSPL.qty_returned')
            ->selectRaw('tsl.variation_id vid, P.id pid, P.name, v.name vname, P.type, v.sub_sku sku, MAX(PL.purchase_price_inc_tax) cost, AVG(tsl.unit_price_inc_tax) price,
                SUM((TSPL.quantity - TSPL.qty_returned) * (PL.purchase_price_inc_tax - tsl.unit_price_inc_tax)) loss, COUNT(DISTINCT tsl.id) n,
                MAX(PT.id) doc_id, MAX(PT.type) doc_type, MAX(COALESCE(PT.ref_no, "")) doc_ref')
            ->groupBy('tsl.variation_id', 'P.id', 'P.name', 'v.name', 'P.type', 'v.sub_sku')->orderByDesc('loss')->get();

        $name = fn ($r) => $r->name . ($r->type === 'variable' && $r->vname && strtoupper($r->vname) !== 'DUMMY' ? ' - ' . $r->vname : '');

        // sold from stock whose purchase is not in the system (never entered, or deleted): no cost to set
        // against the sale, so profit leaves these sales out (BusinessReview::costOfSales "uncosted")
        $unc = $this->lines($s, $e)
            ->leftJoin('transaction_sell_lines_purchase_lines as TSPL', 'tsl.id', '=', 'TSPL.sell_line_id')
            ->leftJoin('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id')
            ->where('P.enable_stock', 1)->where('P.type', '!=', 'combo')
            ->where(fn ($w) => $w->whereNull('TSPL.id')->orWhereNull('PL.id'))
            ->whereRaw('IF(TSPL.id IS NULL, tsl.quantity - tsl.quantity_returned, TSPL.quantity - TSPL.qty_returned) > 0')
            ->selectRaw('COALESCE(SUM(IF(TSPL.id IS NULL, tsl.quantity - tsl.quantity_returned, TSPL.quantity - TSPL.qty_returned) * tsl.unit_price_inc_tax), 0) value,
                COUNT(DISTINCT tsl.id) n, COUNT(DISTINCT P.id) products')->first();

        return [
            'uncosted_value' => (float) ($unc->value ?? 0), 'uncosted_lines' => (int) ($unc->n ?? 0), 'uncosted_products' => (int) ($unc->products ?? 0),
            'zero_cost_value' => (float) $rows->sum('value'), 'zero_cost_lines' => (int) $rows->sum('n'), 'zero_cost_products' => $rows->count(),
            'products' => $rows->take(25)->map(fn ($r) => ['pid' => (int) $r->pid, 'sku' => $r->sku, 'value' => (float) $r->value, 'n' => (int) $r->n,
                'name' => $name($r), 'has_price_now' => (float) $r->dpp > 0])->all(),
            'suspect_loss' => (float) $suspect->sum('loss'), 'suspect_products' => $suspect->count(),
            'suspect' => $suspect->take(25)->map(fn ($r) => ['vid' => (int) $r->vid, 'pid' => (int) $r->pid, 'sku' => $r->sku, 'name' => $name($r),
                'cost' => (float) $r->cost, 'price' => (float) $r->price, 'loss' => (float) $r->loss, 'n' => (int) $r->n,
                'doc_id' => (int) $r->doc_id, 'doc_type' => $r->doc_type, 'doc_ref' => $r->doc_ref])->all(),
        ];
    }

    /** Stock with no sale in DEAD_DAYS (or never sold), for the reminders: {value, n}. */
    public function deadStock($business_id, $location_id, $permitted = 'all')
    {
        $this->bid = $business_id;
        $this->loc = $location_id;
        $this->perm = $permitted;
        $last = $this->lastSale();
        $cut = Carbon::today()->subDays(self::DEAD_DAYS);
        $value = 0;
        $n = 0;
        foreach ($this->stockNow() as $vid => $st) {
            if ($st['value'] < 0.005) {
                continue;
            }
            if (self::noSaleSince($last[$vid] ?? null, $st['since'] ?? null, $cut)) {
                $value += $st['value'];
                $n++;
            }
        }

        return ['value' => $value, 'n' => $n];
    }

    /** The cost check alone, for the Profit / Loss report's warning (dates Y-m-d). */
    public function costCheck($business_id, $location_id, $start, $end, $permitted = 'all')
    {
        $this->bid = $business_id;
        $this->loc = $location_id;
        $this->perm = $permitted;

        return $this->checks(Carbon::parse($start), Carbon::parse($end));
    }

    // ------------------------------------------------------------------ in plain words

    /** [tone, text, anchor] — the most useful first. */
    public function recommendations(array $d)
    {
        $o = [];
        $f = fn ($n) => $this->tu->num_f($n, true);
        $pc = fn ($n) => number_format((float) $n, 0);
        $t = $d['totals'];

        if ($t['revenue'] <= 0.005) {
            return [['slate', __('insights.rec_no_sales'), null]];
        }

        // 1. the figures themselves
        $c = $d['checks'];
        if ($c['zero_cost_value'] > 0 && $c['zero_cost_value'] >= $t['revenue'] * 0.02) {
            $o[] = ['red', trans_choice('insights.rec_zero_cost', $c['zero_cost_products'], ['n' => $c['zero_cost_products'], 'amount' => $f($c['zero_cost_value']),
                'pct' => $pc($c['zero_cost_value'] / $t['revenue'] * 100)]), 'in_checks'];
        }
        if (($c['uncosted_value'] ?? 0) > 0 && $c['uncosted_value'] >= $t['revenue'] * 0.02) {
            $o[] = ['red', __('insights.rec_uncosted', ['amount' => $f($c['uncosted_value']), 'pct' => $pc($c['uncosted_value'] / $t['revenue'] * 100)]), 'in_checks'];
        }

        if ($c['suspect_products'] > 0) {
            $sp = $c['suspect'][0];
            $o[] = ['red', trans_choice('insights.rec_suspect', $c['suspect_products'], ['n' => $c['suspect_products'], 'name' => $sp['name'],
                'cost' => $f($sp['cost']), 'price' => $f($sp['price']), 'amount' => $f($c['suspect_loss'])]), 'in_checks'];
        }

        // 2. the direction of the whole business
        if ($t['profit_change'] !== null && abs($t['profit_change']) >= 10) {
            $o[] = [$t['profit_change'] > 0 ? 'green' : 'red', __($t['profit_change'] > 0 ? 'insights.rec_profit_up' : 'insights.rec_profit_down', ['pct' => $pc(abs($t['profit_change'])),
                'from' => $this->tu->format_date($d['previous']['start']->format('Y-m-d')), 'to' => $this->tu->format_date($d['previous']['end']->format('Y-m-d'))]), 'in_categories'];
        }

        // 3. where to put more money (a real category: "no category" is no place to invest)
        $invest = array_values(array_filter($d['categories'], fn ($x) => $x['verdict'] === 'invest' && $x['cid'] > 0));
        if ($invest) {
            $b = $invest[0];
            foreach ($invest as $x) {
                if ($x['profit'] > $b['profit']) {
                    $b = $x;
                }
            }
            $o[] = ['green', __('insights.rec_invest', ['name' => $b['name'] ?: __('insights.no_category'), 'ret' => $pc($b['return']), 'avg' => $pc($t['return']),
                'share' => $pc($b['profit_share'])]), 'in_categories'];
        }
        $grow = array_values(array_filter($d['categories'], fn ($x) => $x['verdict'] === 'grow' && $x['cid'] > 0 && $x['change'] !== null && $x['change'] >= 10));
        if ($grow) {
            $o[] = ['green', __('insights.rec_grow_service', ['name' => $grow[0]['name'] ?: __('insights.no_category'), 'pct' => $pc($grow[0]['change'])]), 'in_categories'];
        }

        // 3. do not lose sales of what earns
        $ro = $d['running_out'];
        if ($ro['count'] > 0) {
            $o[] = ['amber', trans_choice('insights.rec_running_out', $ro['count'], ['n' => $ro['count'], 'days' => self::LOW_COVER_DAYS,
                'name' => $ro['rows'][0]['name'], 'amount' => $f($ro['daily_profit'] * 30)]), 'in_running_out'];
        }

        // 4. money asleep
        $a = $d['asleep'];
        if ($a['dead_value'] > 0 && $t['stock_value'] > 0 && $a['dead_value'] >= $t['stock_value'] * 0.03) {
            $o[] = ['amber', trans_choice('insights.rec_dead', $a['dead_count'], ['n' => $a['dead_count'], 'amount' => $f($a['dead_value']),
                'pct' => $pc($a['dead_value'] / $t['stock_value'] * 100), 'days' => self::DEAD_DAYS]), 'in_asleep'];
        }
        if ($a['over_value'] > 0 && $t['stock_value'] > 0 && $a['over_value'] >= $t['stock_value'] * 0.03) {
            $o[] = ['amber', trans_choice('insights.rec_over', $a['over_count'], ['n' => $a['over_count'], 'amount' => $f($a['over_value'])]), 'in_asleep'];
        }

        // 5. buy less of
        $reduce = array_values(array_filter($d['categories'], fn ($x) => $x['verdict'] === 'reduce' && $x['stock_value'] > 0));
        if ($reduce) {
            usort($reduce, fn ($x, $y) => $y['stock_value'] <=> $x['stock_value']);
            $r = $reduce[0];
            $o[] = ['amber', __('insights.rec_reduce', ['name' => $r['name'] ?: __('insights.no_category'), 'stock' => $f($r['stock_value']),
                'ret' => $r['return'] === null ? '—' : $pc($r['return']), 'margin' => $r['margin'] === null ? '—' : number_format($r['margin'], 1)]), 'in_categories'];
        }

        // products with no category hide where the money is made
        foreach ($d['categories'] as $x) {
            if ($x['cid'] === 0 && $t['profit'] > 0 && $x['profit'] / $t['profit'] >= 0.05) {
                $o[] = ['slate', __('insights.rec_no_category', ['pct' => $pc($x['profit'] / $t['profit'] * 100)]), 'in_categories'];
            }
        }

        // 6. prices to check
        if ($d['low_margin']) {
            $lm = $d['low_margin'][0];
            $o[] = ['amber', trans_choice('insights.rec_low_margin', count($d['low_margin']), ['n' => count($d['low_margin']), 'name' => $lm['name'],
                'margin' => number_format((float) $lm['margin'], 1)]), 'in_low_margin'];
        }

        // 7. what is moving
        foreach (array_filter($d['categories'], fn ($x) => $x['verdict'] === 'watch' && $x['cid'] > 0) as $w) {
            $o[] = ['red', __('insights.rec_watch', ['name' => $w['name'] ?: __('insights.no_category'), 'pct' => $pc(abs((float) $w['change']))]), 'in_categories'];
            break;
        }
        if ($d['movers']['up']) {
            $u = $d['movers']['up'][0];
            $o[] = ['green', __('insights.rec_mover_up', ['name' => $u['name'], 'amount' => $f($u['diff'])]), 'in_movers'];
        }

        // 8. clinics
        if (! empty($d['clinic']['by_kind'])) {
            $k = $d['clinic']['by_kind'][0];
            $o[] = ['blue', __('insights.rec_clinic_kind', ['kind' => __('insights.kind_' . $k['kind']), 'pct' => $pc($k['share'])])
                . ($k['change'] !== null && abs($k['change']) >= 5 ? ' ' . __($k['change'] > 0 ? 'insights.rec_up' : 'insights.rec_down', ['pct' => $pc(abs($k['change']))]) : ''), 'in_clinic'];
        }

        // 9. when
        $tm = $d['timing'];
        if ($tm['total'] > 0 && $tm['max_day'] > 0) {
            $days = $tm['days'];
            usort($days, fn ($x, $y) => $y['avg'] <=> $x['avg']);
            $quiet = end($days);
            $peak = $tm['peak'];
            // French writes the days in lower case inside a sentence
            $dn = fn ($i) => app()->getLocale() === 'en' ? $this->dayName($i) : mb_strtolower($this->dayName($i));
            $o[] = ['blue', __('insights.rec_timing', ['day' => $dn($days[0]['d']), 'quiet' => $dn($quiet['d']),
                'from' => $peak ? sprintf('%02d:00', $peak['from']) : '—', 'to' => $peak ? sprintf('%02d:00', $peak['to']) : '—', 'pct' => $peak ? $pc($peak['share']) : '—']), 'in_timing'];
        }

        // 10. costs
        $cr = $d['costs']['rows'][0] ?? null;
        if ($cr && $cr['diff'] > 0 && $cr['change'] !== null && $cr['change'] >= 20 && $cr['diff'] >= $t['profit'] * 0.02) {
            $o[] = ['amber', __('insights.rec_cost_up', ['name' => $cr['name'] ?: __('insights.no_category'), 'pct' => $pc($cr['change']), 'amount' => $f($cr['diff'])]), 'in_costs'];
        }

        return $o;
    }

    public function dayName($i)
    {
        return ucfirst(Carbon::create(2024, 1, 1)->addDays($i)->locale(app()->getLocale())->isoFormat('dddd'));
    }
}
