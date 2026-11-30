<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: Reports > Growth & planning — is the business going well, at what rate, which months and days sell best,
 * what is rising or falling (categories, brands, products), and how a month went in past years to plan it.
 *
 * Sales = completed sales with tax (what customers were charged); gross profit = the Profit / Loss rule
 * (TransactionUtil::getGrossProfit), grouped by month; expenses = expenses less expense refunds. Months are calendar
 * months; the current month is "so far" and compared with the same days of the month before.
 */
class BusinessGrowth
{
    /** Months shown in the trend. */
    const MONTHS = 24;

    /** Months used for the best months of the year (up to three years). */
    const SEASON_MONTHS = 36;

    /** A change under this % is "steady". */
    const STEADY = 5;

    /** @var TransactionUtil */
    protected $tu;

    protected $bid;

    protected $loc;

    protected $perm;

    public function __construct(TransactionUtil $tu = null)
    {
        $this->tu = $tu ?: new TransactionUtil();
    }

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

    /** Completed sale lines between two dates (no combo children). */
    protected function lines(Carbon $s, Carbon $e)
    {
        $q = DB::table('transaction_sell_lines as tsl')->join('transactions as sale', 'tsl.transaction_id', '=', 'sale.id')
            ->join('products as P', 'tsl.product_id', '=', 'P.id')
            ->where('sale.business_id', $this->bid)->where('sale.type', 'sell')->where('sale.status', 'final')
            ->where('tsl.children_type', '!=', 'combo')
            ->whereDate('sale.transaction_date', '>=', $s->format('Y-m-d'))->whereDate('sale.transaction_date', '<=', $e->format('Y-m-d'));

        return $this->scoped($q, 'sale.location_id');
    }

    /** The gross profit expression of TransactionUtil::getGrossProfit (per sale line). */
    protected static function profitSql()
    {
        $combo = '(SELECT SUM((tspl2.quantity - tspl2.qty_returned) * (tsl2.unit_price_inc_tax - pl2.purchase_price_inc_tax)) FROM transaction_sell_lines AS tsl2
            JOIN transaction_sell_lines_purchase_lines AS tspl2 ON tsl2.id = tspl2.sell_line_id JOIN purchase_lines AS pl2 ON tspl2.purchase_line_id = pl2.id
            WHERE tsl2.parent_sell_line_id = tsl.id)';

        return 'IF(TSPL.id IS NULL AND P.type = "combo", ' . $combo . ', IF(P.enable_stock = 0, (tsl.quantity - tsl.quantity_returned) * tsl.unit_price_inc_tax,
            (TSPL.quantity - TSPL.qty_returned) * (tsl.unit_price_inc_tax - PL.purchase_price_inc_tax)))';
    }

    protected function withProfit($q)
    {
        return $q->leftJoin('transaction_sell_lines_purchase_lines as TSPL', 'tsl.id', '=', 'TSPL.sell_line_id')
            ->leftJoin('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id');
    }

    protected static function change($now, $before)
    {
        return abs((float) $before) < 0.005 ? null : ((float) $now - (float) $before) / abs((float) $before) * 100;
    }

    // ------------------------------------------------------------------ month by month

    /**
     * Per month 'Y-m' between $s and $e: sales, invoices, gross profit, expenses, profit after expenses.
     */
    public function months(Carbon $s, Carbon $e)
    {
        $sq = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereDate('t.transaction_date', '>=', $s->format('Y-m-d'))->whereDate('t.transaction_date', '<=', $e->format('Y-m-d'));
        $this->scoped($sq, 't.location_id');
        $sales = $sq->groupByRaw('DATE_FORMAT(t.transaction_date, "%Y-%m")')
            ->selectRaw('DATE_FORMAT(t.transaction_date, "%Y-%m") m, SUM(t.final_total) sales, COUNT(*) n, COUNT(DISTINCT t.contact_id) customers')->get()->keyBy('m');

        $profit = $this->withProfit($this->lines($s, $e))
            ->groupByRaw('DATE_FORMAT(sale.transaction_date, "%Y-%m")')
            ->selectRaw('DATE_FORMAT(sale.transaction_date, "%Y-%m") m, SUM(' . self::profitSql() . ') profit')->pluck('profit', 'm');

        $xq = DB::table('transactions as t')->where('t.business_id', $this->bid)->whereIn('t.type', ['expense', 'expense_refund'])
            ->whereDate('t.transaction_date', '>=', $s->format('Y-m-d'))->whereDate('t.transaction_date', '<=', $e->format('Y-m-d'));
        $this->scoped($xq, 't.location_id');
        $expenses = $xq->groupByRaw('DATE_FORMAT(t.transaction_date, "%Y-%m")')
            ->selectRaw('DATE_FORMAT(t.transaction_date, "%Y-%m") m, SUM(IF(t.type = "expense_refund", -1, 1) * t.final_total) x')->pluck('x', 'm');

        $out = [];
        for ($c = $s->copy()->startOfMonth(); $c->lte($e); $c->addMonthNoOverflow()) {
            $k = $c->format('Y-m');
            $sa = (float) ($sales[$k]->sales ?? 0);
            $gp = (float) ($profit[$k] ?? 0);
            $x = (float) ($expenses[$k] ?? 0);
            $out[$k] = ['key' => $k, 'month' => $c->copy(), 'sales' => $sa, 'invoices' => (int) ($sales[$k]->n ?? 0), 'customers' => (int) ($sales[$k]->customers ?? 0),
                'profit' => $gp, 'expenses' => $x, 'net' => $gp - $x, 'margin' => $sa > 0.005 ? $gp / $sa * 100 : null,
                'basket' => ! empty($sales[$k]->n) ? $sa / $sales[$k]->n : null];
        }

        return $out;
    }

    /** First month with a completed sale (the business's history starts there). */
    protected function firstSale()
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $d = $q->min('t.transaction_date');

        return $d ? Carbon::parse($d)->startOfMonth() : null;
    }

    // ------------------------------------------------------------------ everything for the page

    public function build($business_id, $location_id, $permitted = 'all', $plan_month = null, Carbon $today = null)
    {
        $this->bid = (int) $business_id;
        $this->loc = $location_id ? (int) $location_id : null;
        $this->perm = $permitted;
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        $first = $this->firstSale();
        $d = ['today' => $today, 'first' => $first, 'has_data' => (bool) $first];
        if (! $first) {
            return $d;
        }

        // the trend: the last MONTHS months (from the first sale), this month so far
        $from = $today->copy()->startOfMonth()->subMonthsNoOverflow(self::SEASON_MONTHS - 1);
        $from = $from->lt($first) ? $first->copy() : $from;
        $all = $this->months($from, $today);
        $cur_key = $today->format('Y-m');
        $complete = array_filter($all, fn ($m) => $m['key'] !== $cur_key);
        foreach ($all as $k => &$m) {
            $prev = $all[$m['month']->copy()->subMonthNoOverflow()->format('Y-m')] ?? null;
            $ly = $all[$m['month']->copy()->subYear()->format('Y-m')] ?? null;
            $m['vs_prev'] = $prev ? self::change($m['profit'], $prev['profit']) : null;
            $m['sales_vs_prev'] = $prev ? self::change($m['sales'], $prev['sales']) : null;
            $m['vs_ly'] = $ly ? self::change($m['profit'], $ly['profit']) : null;
            $m['sales_vs_ly'] = $ly ? self::change($m['sales'], $ly['sales']) : null;
        }
        unset($m);
        $d['trend'] = array_slice($all, -self::MONTHS, null, true);

        // this month so far against the same days of last month
        $s = $today->copy()->startOfMonth();
        $ps = $s->copy()->subMonthNoOverflow();
        $pe = $ps->copy()->addDays(min($today->day, $ps->daysInMonth) - 1);
        $now = $this->months($s, $today)[$cur_key] ?? null;
        $before = $this->months($ps, $pe)[$ps->format('Y-m')] ?? null;
        $d['month_so_far'] = ['now' => $now, 'before' => $before, 'days' => $today->day, 'days_in_month' => $today->daysInMonth,
            'sales_change' => self::change($now['sales'] ?? 0, $before['sales'] ?? 0), 'profit_change' => self::change($now['profit'] ?? 0, $before['profit'] ?? 0),
            'pace_sales' => $today->day > 0 ? ($now['sales'] ?? 0) / $today->day * $today->daysInMonth : null,
            'pace_profit' => $today->day > 0 ? ($now['profit'] ?? 0) / $today->day * $today->daysInMonth : null];

        // the direction: the last 3 complete months against the 3 before, and against the same 3 months a year before
        $c = array_values($complete);
        $sum = fn ($rows, $f) => array_sum(array_column($rows, $f));
        $last3 = array_slice($c, -3);
        $prev3 = array_slice($c, -6, 3);
        $ly3 = [];
        foreach ($last3 as $m) {
            $k = $m['month']->copy()->subYear()->format('Y-m');
            if (isset($all[$k])) {
                $ly3[] = $all[$k];
            }
        }
        $dir = ['last3' => $last3 ? [$last3[0]['month'], end($last3)['month']] : null,
            'sales' => $sum($last3, 'sales'), 'profit' => $sum($last3, 'profit'), 'net' => $sum($last3, 'net'),
            'sales_vs_prev3' => count($prev3) === 3 ? self::change($sum($last3, 'sales'), $sum($prev3, 'sales')) : null,
            'profit_vs_prev3' => count($prev3) === 3 ? self::change($sum($last3, 'profit'), $sum($prev3, 'profit')) : null,
            'sales_vs_ly' => count($ly3) === 3 ? self::change($sum($last3, 'sales'), $sum($ly3, 'sales')) : null,
            'profit_vs_ly' => count($ly3) === 3 ? self::change($sum($last3, 'profit'), $sum($ly3, 'profit')) : null,
            'margin' => $sum($last3, 'sales') > 0.005 ? $sum($last3, 'profit') / $sum($last3, 'sales') * 100 : null,
            'margin_before' => $sum($prev3, 'sales') > 0.005 ? $sum($prev3, 'profit') / $sum($prev3, 'sales') * 100 : null];
        // the rate: average change per month over the last 12 complete months (first 3 months against last 3)
        $y = array_slice($c, -12);
        $dir['rate_months'] = count($y);
        $dir['rate_sales'] = $dir['rate_profit'] = null;
        if (count($y) >= 6) {
            $span = count($y) - 3;
            $a = array_slice($y, 0, 3);
            $b = array_slice($y, -3);
            foreach (['sales', 'profit'] as $f) {
                $x0 = $sum($a, $f);
                $x1 = $sum($b, $f);
                if ($x0 > 0.005 && $x1 > 0.005) {
                    $dir['rate_' . $f] = (pow($x1 / $x0, 1 / $span) - 1) * 100;
                }
            }
        }
        // judged on gross profit; when profit cannot be compared (no purchase costs recorded: profit 0), on sales
        $dir['metric'] = 'profit';
        $basis = $dir['profit_vs_ly'] ?? $dir['profit_vs_prev3'];
        if ($basis === null) {
            $dir['metric'] = 'sales';
            $basis = $dir['sales_vs_ly'] ?? $dir['sales_vs_prev3'];
        }
        $dir['state'] = $basis === null ? 'new' : ($basis >= self::STEADY ? 'growing' : ($basis <= -self::STEADY ? 'falling' : 'steady'));
        $dir['basis'] = $dir[$dir['metric'] . '_vs_ly'] !== null ? 'ly' : 'prev3';
        $dir['change'] = $basis;
        $d['direction'] = $dir;

        // best months of the year (complete months only, up to three years)
        $d['seasons'] = $this->seasons($complete);
        $d['days'] = $this->days($today);
        $d['movers'] = $this->movers($today);

        // plan a month: by default the next one
        $pm = (int) ($plan_month ?: $today->copy()->addMonthNoOverflow()->month);
        $pm = $pm >= 1 && $pm <= 12 ? $pm : $today->copy()->addMonthNoOverflow()->month;
        $d['plan'] = $this->plan($pm, $today, $all);

        return $d;
    }

    /** Per calendar month: average sales and profit over the years seen, and how it compares with an average month. */
    protected function seasons(array $complete)
    {
        $by = [];
        foreach ($complete as $m) {
            $n = (int) $m['month']->month;
            $by[$n][] = $m;
        }
        $avg_sales = $complete ? array_sum(array_column($complete, 'sales')) / count($complete) : 0;
        $avg_profit = $complete ? array_sum(array_column($complete, 'profit')) / count($complete) : 0;
        $rows = [];
        foreach (range(1, 12) as $n) {
            $ms = $by[$n] ?? [];
            if (! $ms) {
                $rows[$n] = ['n' => $n, 'years' => 0, 'sales' => null, 'profit' => null, 'index' => null, 'profit_index' => null];

                continue;
            }
            $s = array_sum(array_column($ms, 'sales')) / count($ms);
            $p = array_sum(array_column($ms, 'profit')) / count($ms);
            $rows[$n] = ['n' => $n, 'years' => count($ms), 'sales' => $s, 'profit' => $p,
                'index' => $avg_sales > 0.005 ? $s / $avg_sales * 100 : null, 'profit_index' => $avg_profit > 0.005 ? $p / $avg_profit * 100 : null];
        }
        $known = array_filter($rows, fn ($r) => $r['index'] !== null);
        uasort($known, fn ($a, $b) => $b['profit'] <=> $a['profit']);

        return ['rows' => $rows, 'months_seen' => count($complete), 'full_year' => count($known) === 12,
            'best' => array_slice(array_keys($known), 0, 3), 'weakest' => array_slice(array_reverse(array_keys($known)), 0, 3), 'avg_sales' => $avg_sales, 'avg_profit' => $avg_profit];
    }

    /** The last 12 months: average sales per weekday, and the share of sales in each part of the month. */
    protected function days(Carbon $today)
    {
        $s = $today->copy()->subMonthsNoOverflow(12)->addDay();
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereDate('t.transaction_date', '>=', $s->format('Y-m-d'))->whereDate('t.transaction_date', '<=', $today->format('Y-m-d'));
        $this->scoped($q, 't.location_id');
        $rows = (clone $q)->groupByRaw('DATE(t.transaction_date)')->selectRaw('DATE(t.transaction_date) d, SUM(t.final_total) sales')->pluck('sales', 'd');
        $weekday = array_fill(1, 7, ['sales' => 0.0, 'days' => 0]);
        $parts = ['start' => 0.0, 'middle' => 0.0, 'end' => 0.0];
        for ($c = $s->copy(); $c->lte($today); $c->addDay()) {
            $w = (int) $c->dayOfWeekIso;
            $v = (float) ($rows[$c->format('Y-m-d')] ?? 0);
            $weekday[$w]['days']++;
            $weekday[$w]['sales'] += $v;
            $parts[$c->day <= 10 ? 'start' : ($c->day <= 20 ? 'middle' : 'end')] += $v;
        }
        $total = array_sum($parts);
        $wd = [];
        foreach ($weekday as $w => $x) {
            $wd[$w] = ['w' => $w, 'avg' => $x['days'] ? $x['sales'] / $x['days'] : 0];
        }
        $avg = count($wd) ? array_sum(array_column($wd, 'avg')) / 7 : 0;
        foreach ($wd as &$x) {
            $x['index'] = $avg > 0.005 ? $x['avg'] / $avg * 100 : null;
        }
        unset($x);
        $order = $wd;
        uasort($order, fn ($a, $b) => $b['avg'] <=> $a['avg']);
        $days_with_sales = count(array_filter($rows->all(), fn ($v) => $v > 0));

        return ['weekdays' => $wd, 'best' => array_key_first($order), 'weakest' => array_key_last($order), 'total' => $total,
            'parts' => array_map(fn ($v) => ['sales' => $v, 'share' => $total > 0.005 ? $v / $total * 100 : null], $parts), 'days_with_sales' => $days_with_sales];
    }

    /**
     * Rising and falling: the last 3 complete months against the 3 before (and the same 3 months a year before),
     * by category, brand and product.
     */
    protected function movers(Carbon $today)
    {
        $e = $today->copy()->startOfMonth()->subDay();
        $s = $e->copy()->startOfMonth()->subMonthsNoOverflow(2);
        $pe = $s->copy()->subDay();
        $ps = $pe->copy()->startOfMonth()->subMonthsNoOverflow(2);
        $ys = $s->copy()->subYear();
        $ye = $e->copy()->subYear()->endOfMonth();
        $out = ['from' => $s, 'to' => $e, 'prev_from' => $ps, 'prev_to' => $pe];
        foreach (['category' => ['P.category_id', 'categories', 'c'], 'brand' => ['P.brand_id', 'brands', 'b'], 'product' => ['tsl.variation_id', null, null]] as $kind => [$col, $table, $alias]) {
            $get = function (Carbon $a, Carbon $b) use ($col, $table, $alias) {
                $group = $table ? 'COALESCE(' . $col . ', 0)' : 'tsl.variation_id';
                // revenue without the lots (a line taken from two lots would count twice), profit with them
                $q = $this->lines($a, $b);
                if ($table) {
                    $q->leftJoin($table . ' as ' . $alias, $alias . '.id', '=', $col)->selectRaw($group . ' id, MAX(' . $alias . '.name) name');
                } else {
                    $q->join('variations as v', 'v.id', '=', 'tsl.variation_id')
                        ->selectRaw('tsl.variation_id id, MAX(CONCAT(P.name, IF(P.type = "variable" AND v.name IS NOT NULL AND UPPER(v.name) != "DUMMY", CONCAT(" - ", v.name), ""))) name');
                }
                $rows = $q->selectRaw('SUM((tsl.quantity - tsl.quantity_returned) * tsl.unit_price_inc_tax) revenue')->groupByRaw($group)->get()->keyBy('id');
                $profit = $this->withProfit($this->lines($a, $b))->selectRaw($group . ' id, SUM(' . self::profitSql() . ') profit')->groupByRaw($group)->pluck('profit', 'id');
                foreach ($rows as $id => $r) {
                    $r->profit = (float) ($profit[$id] ?? 0);
                }

                return $rows;
            };
            $now = $get($s, $e);
            $before = $get($ps, $pe);
            $ly = $get($ys, $ye);
            $rows = [];
            foreach ($now->keys()->merge($before->keys())->unique() as $id) {
                $n = $now[$id] ?? null;
                $b = $before[$id] ?? null;
                $l = $ly[$id] ?? null;
                $name = $n->name ?? ($b->name ?? null);
                $rows[] = ['id' => (int) $id, 'name' => $name, 'revenue' => (float) ($n->revenue ?? 0), 'profit' => (float) ($n->profit ?? 0),
                    'prev_revenue' => (float) ($b->revenue ?? 0), 'prev_profit' => (float) ($b->profit ?? 0),
                    'change' => self::change($n->revenue ?? 0, $b->revenue ?? 0), 'vs_ly' => $l ? self::change($n->revenue ?? 0, $l->revenue ?? 0) : null,
                    'delta' => (float) ($n->revenue ?? 0) - (float) ($b->revenue ?? 0)];
            }
            $total = array_sum(array_column($rows, 'revenue'));
            foreach ($rows as &$r) {
                $r['share'] = $total > 0.005 ? $r['revenue'] / $total * 100 : null;
            }
            unset($r);
            usort($rows, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
            $up = array_values(array_filter($rows, fn ($r) => $r['delta'] > 0.005));
            usort($up, fn ($a, $b) => $b['delta'] <=> $a['delta']);
            $down = array_values(array_filter($rows, fn ($r) => $r['delta'] < -0.005));
            usort($down, fn ($a, $b) => $a['delta'] <=> $b['delta']);
            $out[$kind] = ['top' => array_slice($rows, 0, $kind === 'product' ? 10 : 12), 'up' => array_slice($up, 0, 6), 'down' => array_slice($down, 0, 6), 'count' => count($rows)];
        }

        return $out;
    }

    /**
     * Plan a month: how it went in past years (sales, profit, against the month before it), what sold most in it,
     * which weekdays, and for the products that sold most then, how much is in stock now.
     */
    public function plan($n, Carbon $today, array $all)
    {
        $out = ['n' => $n, 'past' => [], 'products' => [], 'categories' => [], 'weekdays' => []];
        $months = [];
        foreach ($all as $m) {
            if ((int) $m['month']->month === $n && $m['key'] !== $today->format('Y-m')) {
                $before = $all[$m['month']->copy()->subMonthNoOverflow()->format('Y-m')] ?? null;
                $out['past'][] = $m + ['vs_before' => $before ? self::change($m['sales'], $before['sales']) : null, 'before_sales' => $before['sales'] ?? null];
                $months[] = [$m['month']->copy()->startOfMonth(), $m['month']->copy()->endOfMonth()];
            }
        }
        $out['past'] = array_reverse($out['past']);
        if (! $months) {
            return $out;
        }
        $years = count($months);
        $q = null;
        foreach ($months as [$a, $b]) {
            $part = $this->lines($a, $b)->join('variations as v', 'v.id', '=', 'tsl.variation_id')
                ->leftJoin('categories as c', 'c.id', '=', 'P.category_id')
                ->selectRaw('tsl.variation_id vid, P.id pid, P.name, v.name vname, P.type, c.name cname, COALESCE(P.category_id, 0) cid,
                    (tsl.quantity - tsl.quantity_returned) qty, (tsl.quantity - tsl.quantity_returned) * tsl.unit_price_inc_tax revenue, DAYOFWEEK(sale.transaction_date) dow');
            $q = $q ? $q->unionAll($part) : $part;
        }
        $lines = DB::query()->fromSub($q, 'x');
        $prods = (clone $lines)->selectRaw('vid, pid, MAX(name) name, MAX(vname) vname, MAX(type) type, MAX(cname) cname, SUM(qty) qty, SUM(revenue) revenue')
            ->groupBy('vid', 'pid')->orderByDesc('revenue')->limit(15)->get();
        $cats = (clone $lines)->selectRaw('cid, MAX(cname) cname, SUM(revenue) revenue')->groupBy('cid')->orderByDesc('revenue')->limit(8)->get();
        $dows = (clone $lines)->selectRaw('dow, SUM(revenue) revenue')->groupBy('dow')->pluck('revenue', 'dow');

        // stock now of those products
        $vids = $prods->pluck('vid')->all();
        $stock = [];
        if ($vids) {
            $sq = DB::table('variation_location_details as vld')->whereIn('vld.variation_id', $vids);
            if (! empty($this->loc)) {
                $sq->where('vld.location_id', $this->loc);
            } elseif ($this->perm !== 'all') {
                $sq->whereIn('vld.location_id', (array) $this->perm);
            }
            $stock = $sq->groupBy('vld.variation_id')->selectRaw('vld.variation_id vid, SUM(vld.qty_available) qty')->pluck('qty', 'vid');
        }
        $total = $cats->sum('revenue');
        foreach ($prods as $p) {
            $avg_qty = (float) $p->qty / $years;
            $have = isset($stock[$p->vid]) ? (float) $stock[$p->vid] : null;
            $out['products'][] = ['vid' => (int) $p->vid, 'pid' => (int) $p->pid,
                'name' => $p->name . ($p->type === 'variable' && $p->vname && strtoupper($p->vname) !== 'DUMMY' ? ' - ' . $p->vname : ''), 'category' => $p->cname,
                'qty' => $avg_qty, 'revenue' => (float) $p->revenue / $years, 'stock' => $have, 'to_get' => $have === null ? null : max(0, $avg_qty - $have)];
        }
        foreach ($cats as $c) {
            $out['categories'][] = ['name' => $c->cname, 'revenue' => (float) $c->revenue / $years, 'share' => $total > 0.005 ? $c->revenue / $total * 100 : null];
        }
        // MySQL DAYOFWEEK: 1 = Sunday … 7 = Saturday  ->  ISO 1 = Monday … 7 = Sunday
        $iso = [];
        foreach ($dows as $dow => $rev) {
            $iso[$dow == 1 ? 7 : $dow - 1] = (float) $rev;
        }
        ksort($iso);
        arsort($iso);
        $out['weekdays'] = array_slice($iso, 0, 3, true);
        $out['years'] = $years;
        $out['avg_sales'] = array_sum(array_column($out['past'], 'sales')) / $years;
        $out['avg_profit'] = array_sum(array_column($out['past'], 'profit')) / $years;
        $known = array_filter($all, fn ($m) => $m['key'] !== $today->format('Y-m'));
        $avg_month = $known ? array_sum(array_column($known, 'sales')) / count($known) : 0;
        $out['index'] = $avg_month > 0.005 ? $out['avg_sales'] / $avg_month * 100 : null;

        return $out;
    }
}
