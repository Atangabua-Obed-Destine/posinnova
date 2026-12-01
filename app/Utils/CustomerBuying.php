<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: what customers buy — for the customer's page ("What they buy"), Reports > Customers & products, the
 * bubble's reminder about regular customers who stopped coming, and the AI assistant.
 *
 *  - a customer's favourites over a period: how many times, how much, when last; their categories; visits and
 *    average spend; the rhythm of each regular item ("about every 12 days, next around …") and what they stopped buying;
 *  - the best customers of a period with their favourite items and the change against the period before;
 *  - who buys a given product most;
 *  - regular customers who have not come back for much longer than usual.
 *
 * Completed sales only, quantities less returns, amounts with tax. The walk-in (default) customer is left out.
 */
class CustomerBuying
{
    /** A rhythm needs at least this many buying days in the last year. */
    const RHYTHM_MIN = 3;

    /** "Regular" customer: at least this many visit days in the last year. */
    const REGULAR_VISITS = 4;

    protected $bid;

    protected $perm;

    protected $loc;

    public function __construct($business_id, $permitted = 'all', $location_id = null)
    {
        $this->bid = (int) $business_id;
        $this->perm = $permitted;
        $this->loc = $location_id ? (int) $location_id : null;
    }

    protected function scoped($q, $col = 't.location_id')
    {
        if (! empty($this->perm) && $this->perm !== 'all') {
            $q->whereIn($col, (array) $this->perm);
        }
        if ($this->loc) {
            $q->where($col, $this->loc);
        }

        return $q;
    }

    protected function sales(Carbon $s = null, Carbon $e = null)
    {
        $q = DB::table('transactions as t')->join('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')->where('c.is_default', 0);
        if ($s) {
            $q->whereDate('t.transaction_date', '>=', $s->format('Y-m-d'));
        }
        if ($e) {
            $q->whereDate('t.transaction_date', '<=', $e->format('Y-m-d'));
        }

        return $this->scoped($q);
    }

    protected function lines(Carbon $s = null, Carbon $e = null)
    {
        return $this->sales($s, $e)->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')
            ->join('products as p', 'p.id', '=', 'l.product_id')->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->where('l.children_type', '!=', 'combo')->whereRaw('l.quantity > l.quantity_returned');
    }

    protected static function name($r)
    {
        return $r->pname . ($r->ptype === 'variable' && $r->vname && strtoupper($r->vname) !== 'DUMMY' ? ' - ' . $r->vname : '');
    }

    protected static function median(array $xs)
    {
        if (! $xs) {
            return null;
        }
        sort($xs);
        $n = count($xs);

        return $n % 2 ? $xs[intdiv($n, 2)] : ($xs[$n / 2 - 1] + $xs[$n / 2]) / 2;
    }

    /** The usual gap in days between distinct dates (Y-m-d), or null when there are too few. */
    public static function rhythm(array $dates)
    {
        $dates = array_values(array_unique($dates));
        sort($dates);
        if (count($dates) < self::RHYTHM_MIN) {
            return null;
        }
        $gaps = [];
        for ($i = 1; $i < count($dates); $i++) {
            $gaps[] = Carbon::parse($dates[$i - 1])->diffInDays(Carbon::parse($dates[$i]));
        }

        return max(1, (int) round(self::median($gaps)));
    }

    /** due (expected within 3 days or now), late (well past), ok */
    protected static function due($last, $gap, Carbon $today)
    {
        if (! $gap) {
            return [null, null];
        }
        $next = Carbon::parse($last)->addDays($gap);
        $late_after = $next->copy()->addDays(max(3, (int) ceil($gap * 0.5)));
        $state = $today->gt($late_after) ? 'late' : ($today->gte($next->copy()->subDays(3)) ? 'due' : 'ok');

        return [$next, $state];
    }

    // ------------------------------------------------------------------ one customer

    public function customer($contact_id, Carbon $s, Carbon $e, Carbon $today = null)
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        $cid = (int) $contact_id;
        $days = $s->diffInDays($e) + 1;
        $ps = $s->copy()->subDays($days);
        $pe = $s->copy()->subDay();

        $sum = fn ($a, $b) => $this->sales($a, $b)->where('t.contact_id', $cid)->selectRaw('COUNT(*) n, COUNT(DISTINCT DATE(t.transaction_date)) days, COALESCE(SUM(t.final_total), 0) spent')->first();
        $now = $sum($s, $e);
        $before = $sum($ps, $pe);
        $last = $this->sales()->where('t.contact_id', $cid)->max('t.transaction_date');
        $first = $this->sales()->where('t.contact_id', $cid)->min('t.transaction_date');

        // visit rhythm over the last year
        $visit_days = $this->sales($today->copy()->subDays(364), $today)->where('t.contact_id', $cid)
            ->selectRaw('DISTINCT DATE(t.transaction_date) d')->pluck('d')->all();
        $visit_gap = self::rhythm($visit_days);

        // products in the period
        $rows = $this->lines($s, $e)->where('t.contact_id', $cid)->leftJoin('categories as cat', 'cat.id', '=', 'p.category_id')
            ->groupBy('l.variation_id', 'p.id', 'p.name', 'v.name', 'p.type', 'cat.name')
            ->selectRaw('l.variation_id vid, p.id pid, p.name pname, v.name vname, p.type ptype, cat.name cname, COUNT(DISTINCT t.id) times,
                SUM(l.quantity - l.quantity_returned) qty, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) amount')
            ->orderByDesc('times')->orderByDesc('amount')->get();
        $total = (float) $rows->sum('amount');

        // when each item was bought over the last year (rhythm), and when last bought ever
        $vids = $rows->pluck('vid')->all();
        $year = $this->lines($today->copy()->subDays(364), $today)->where('t.contact_id', $cid)
            ->selectRaw('l.variation_id vid, DATE(t.transaction_date) d')->distinct()->get()->groupBy('vid');
        $last_bought = $this->lines()->where('t.contact_id', $cid)->groupBy('l.variation_id')->selectRaw('l.variation_id vid, MAX(t.transaction_date) d')->pluck('d', 'vid');

        $products = [];
        foreach ($rows as $r) {
            $dates = isset($year[$r->vid]) ? $year[$r->vid]->pluck('d')->all() : [];
            $gap = self::rhythm($dates);
            [$next, $state] = self::due($last_bought[$r->vid] ?? null, $gap, $today);
            $products[] = ['vid' => (int) $r->vid, 'pid' => (int) $r->pid, 'name' => self::name($r), 'category' => $r->cname, 'times' => (int) $r->times,
                'qty' => (float) $r->qty, 'amount' => (float) $r->amount, 'share' => $total > 0.005 ? $r->amount / $total * 100 : null,
                'last' => isset($last_bought[$r->vid]) ? Carbon::parse($last_bought[$r->vid]) : null, 'every' => $gap, 'next' => $next, 'state' => $state];
        }

        $cats = [];
        foreach ($rows->groupBy(fn ($r) => $r->cname ?: '') as $name => $g) {
            $cats[] = ['name' => $name === '' ? null : $name, 'amount' => (float) $g->sum('amount'), 'share' => $total > 0.005 ? $g->sum('amount') / $total * 100 : null, 'items' => $g->count()];
        }
        usort($cats, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        // stopped buying: regular items (a rhythm) not bought for much longer than usual
        $stopped = [];
        $names = $this->lines($today->copy()->subDays(364), $today)->where('t.contact_id', $cid)
            ->groupBy('l.variation_id', 'p.name', 'v.name', 'p.type')->selectRaw('l.variation_id vid, p.name pname, v.name vname, p.type ptype')->get()->keyBy('vid');
        foreach ($year as $vid => $g) {
            $gap = self::rhythm($g->pluck('d')->all());
            if (! $gap || ! isset($last_bought[$vid])) {
                continue;
            }
            $since = Carbon::parse($last_bought[$vid])->startOfDay()->diffInDays($today);
            if ($since > max(30, (int) ceil($gap * 2.5))) {
                $stopped[] = ['vid' => (int) $vid, 'name' => isset($names[$vid]) ? self::name($names[$vid]) : '#' . $vid, 'every' => $gap, 'since' => $since,
                    'last' => Carbon::parse($last_bought[$vid]), 'times' => $g->count()];
            }
        }
        usort($stopped, fn ($a, $b) => $b['times'] <=> $a['times']);

        $since_visit = $last ? Carbon::parse($last)->startOfDay()->diffInDays($today) : null;

        return [
            'start' => $s, 'end' => $e, 'days' => $days, 'previous' => [$ps, $pe],
            'visits' => (int) $now->n, 'visit_days' => (int) $now->days, 'spent' => (float) $now->spent, 'basket' => $now->n ? $now->spent / $now->n : null,
            'spent_before' => (float) $before->spent, 'change' => (float) $before->spent > 0.005 ? ($now->spent - $before->spent) / $before->spent * 100 : null,
            'first' => $first ? Carbon::parse($first) : null, 'last' => $last ? Carbon::parse($last) : null, 'since_visit' => $since_visit,
            'visit_every' => $visit_gap, 'visit_state' => $visit_gap && $last ? self::due($last, $visit_gap, $today)[1] : null,
            'products' => $products, 'categories' => $cats, 'stopped' => array_slice($stopped, 0, 10),
            'due' => array_values(array_filter($products, fn ($p) => in_array($p['state'], ['due', 'late'], true))),
        ];
    }

    // ------------------------------------------------------------------ all customers

    /** The best customers of a period: visits, spent, average, change, last visit, favourite items. */
    public function topCustomers(Carbon $s, Carbon $e, $limit = 50)
    {
        $days = $s->diffInDays($e) + 1;
        $rows = $this->sales($s, $e)->groupBy('t.contact_id', 'c.name', 'c.supplier_business_name', 'c.mobile', 'c.contact_id')
            ->selectRaw('t.contact_id cid, c.name, c.supplier_business_name sbn, c.mobile, c.contact_id code, COUNT(*) n, COALESCE(SUM(t.final_total), 0) spent')
            ->orderByDesc('spent')->limit($limit)->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('cid')->all();
        $before = $this->sales($s->copy()->subDays($days), $s->copy()->subDay())->whereIn('t.contact_id', $ids)
            ->groupBy('t.contact_id')->selectRaw('t.contact_id cid, SUM(t.final_total) spent')->pluck('spent', 'cid');
        $last = $this->sales()->whereIn('t.contact_id', $ids)->groupBy('t.contact_id')->selectRaw('t.contact_id cid, MAX(t.transaction_date) d')->pluck('d', 'cid');
        $fav = $this->lines($s, $e)->whereIn('t.contact_id', $ids)->groupBy('t.contact_id', 'l.variation_id', 'p.name', 'v.name', 'p.type')
            ->selectRaw('t.contact_id cid, p.name pname, v.name vname, p.type ptype, COUNT(DISTINCT t.id) times, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) amount')
            ->get()->groupBy('cid');
        $out = [];
        foreach ($rows as $r) {
            $f = isset($fav[$r->cid]) ? $fav[$r->cid]->sortByDesc(fn ($x) => [$x->times, $x->amount])->take(3)->map(fn ($x) => self::name($x))->values()->all() : [];
            $b = (float) ($before[$r->cid] ?? 0);
            $out[] = ['cid' => (int) $r->cid, 'name' => trim($r->sbn ?: '') !== '' ? $r->sbn . ' (' . $r->name . ')' : $r->name, 'mobile' => $r->mobile, 'code' => $r->code,
                'visits' => (int) $r->n, 'spent' => (float) $r->spent, 'basket' => $r->n ? $r->spent / $r->n : null,
                'change' => $b > 0.005 ? ($r->spent - $b) / $b * 100 : null, 'last' => isset($last[$r->cid]) ? Carbon::parse($last[$r->cid]) : null, 'favourites' => $f];
        }

        return $out;
    }

    /** Who buys a product (any of its variations) most in a period. */
    public function buyersOf($product_id, Carbon $s, Carbon $e, $limit = 50)
    {
        $rows = $this->lines($s, $e)->where('l.product_id', (int) $product_id)
            ->groupBy('t.contact_id', 'c.name', 'c.supplier_business_name', 'c.mobile')
            ->selectRaw('t.contact_id cid, c.name, c.supplier_business_name sbn, c.mobile, COUNT(DISTINCT t.id) times,
                SUM(l.quantity - l.quantity_returned) qty, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) amount, MAX(t.transaction_date) last')
            ->orderByDesc('qty')->limit($limit)->get();
        $all = (float) $this->lines($s, $e)->where('l.product_id', (int) $product_id)->sum(DB::raw('l.quantity - l.quantity_returned'));
        $walkin = (float) DB::table('transactions as t')->join('contacts as c', 'c.id', '=', 't.contact_id')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')->where('c.is_default', 1)->where('l.product_id', (int) $product_id)
            ->whereDate('t.transaction_date', '>=', $s->format('Y-m-d'))->whereDate('t.transaction_date', '<=', $e->format('Y-m-d'))
            ->when($this->perm !== 'all', fn ($q) => $q->whereIn('t.location_id', (array) $this->perm))->when($this->loc, fn ($q) => $q->where('t.location_id', $this->loc))
            ->sum(DB::raw('l.quantity - l.quantity_returned'));

        return ['rows' => $rows->map(fn ($r) => ['cid' => (int) $r->cid, 'name' => trim($r->sbn ?: '') !== '' ? $r->sbn . ' (' . $r->name . ')' : $r->name,
            'mobile' => $r->mobile, 'times' => (int) $r->times, 'qty' => (float) $r->qty, 'amount' => (float) $r->amount,
            'share' => ($all + $walkin) > 0 ? $r->qty / ($all + $walkin) * 100 : null, 'last' => Carbon::parse($r->last)])->all(),
            'named_qty' => $all, 'walkin_qty' => $walkin];
    }

    /**
     * Regular customers (at least REGULAR_VISITS visit days in the last year) who have not come back for much longer
     * than usual: more than twice their usual gap, and at least 21 days. Longest absence first.
     */
    public function lapsed(Carbon $today = null, $limit = 100)
    {
        $today = ($today ?: Carbon::today())->copy()->startOfDay();
        $rows = $this->sales($today->copy()->subDays(364), $today)
            ->selectRaw('t.contact_id cid, DATE(t.transaction_date) d, t.final_total')->get()->groupBy('cid');
        $out = [];
        foreach ($rows as $cid => $g) {
            $dates = $g->pluck('d')->unique()->values()->all();
            if (count($dates) < self::REGULAR_VISITS) {
                continue;
            }
            $gap = self::rhythm($dates);
            $last = max($dates);
            $since = Carbon::parse($last)->diffInDays($today);
            if ($gap && $since > max(21, 2 * $gap)) {
                $out[$cid] = ['cid' => (int) $cid, 'every' => $gap, 'since' => $since, 'last' => Carbon::parse($last), 'visits' => count($dates), 'spent' => (float) $g->sum('final_total')];
            }
        }
        if (! $out) {
            return [];
        }
        $c = DB::table('contacts')->whereIn('id', array_keys($out))->get(['id', 'name', 'supplier_business_name', 'mobile'])->keyBy('id');
        foreach ($out as $cid => &$x) {
            $r = $c[$cid] ?? null;
            $x['name'] = $r ? (trim($r->supplier_business_name ?: '') !== '' ? $r->supplier_business_name . ' (' . $r->name . ')' : $r->name) : '#' . $cid;
            $x['mobile'] = $r->mobile ?? null;
        }
        unset($x);
        $out = array_values($out);
        usort($out, fn ($a, $b) => $b['spent'] <=> $a['spent']);

        return array_slice($out, 0, $limit);
    }
}
