<?php

namespace App\EdutrustPay\Trade;

use App\EdutrustPay\DailyFigures;
use App\EdutrustPay\Staff;
use App\Utils\BusinessReview;
use App\Utils\MonthEndControl;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the owner of several shops follows from one place (the group console, contract 1.11): this shop's trading days,
 * its position right now, and its whole stock list.
 *
 * Every figure is on the basis of the report the shop itself reads:
 *   amount     completed sales of the day, with tax and delivery (Financial summary)
 *   cost       what those goods cost, from the very lots they were taken from (Profit / Loss); a return gives its cost
 *              back on the day of the return, as it gives its value back in "returns"
 *   received   money handed over by customers that day, by method: sales, old debts and deposits on orders
 *   checks     the month-end checklist's own lists (MonthEndControl), cut per day
 * No customer is ever named; staff are given by their staff number only.
 */
class TradeFigures
{
    public function __construct(private int $b)
    {
    }

    public static function now(int $b): Carbon
    {
        return now(DailyFigures::timezone($b));
    }

    // ------------------------------------------------------------------ the days

    /** @return list<array<string, mixed>> one row per day from $from to $to (dates of the shop's own time), quiet days included */
    public function days(string $from, string $to): array
    {
        $today = self::now($this->b)->toDateString();
        $to = min($to, $today);
        if ($from > $to) {
            return [];
        }
        $range = [$from.' 00:00:00', $to.' 23:59:59'];
        $sales = $this->sales($range);
        $goods = $this->goods($range);
        $returns = $this->returns($range);
        $money = $this->money($range);
        $expenses = $this->expenses($range);
        $sellers = $this->sellers($range, $to);
        $checks = (new MonthEndControl())->byDay($this->b, Carbon::parse($from), Carbon::parse($to));

        $out = [];
        for ($d = Carbon::parse($from); $d->toDateString() <= $to; $d->addDay()) {
            $k = $d->toDateString();
            $s = $sales[$k] ?? ['n' => 0, 'amount' => 0, 'credit' => 0, 'discounts' => 0];
            $g = $goods[$k] ?? ['cost' => 0, 'units' => 0, 'categories' => []];
            $r = $returns[$k] ?? ['amount' => 0, 'cost' => 0];
            $m = $money[$k] ?? [];
            $cats = [];
            foreach ($g['categories'] as $name => $c) {
                $cats[] = ['name' => $name, 'amount' => Doc::money($c['amount']), 'cost' => Doc::money($c['cost']), 'units' => Doc::qty($c['units'])];
            }
            usort($cats, fn ($x, $y) => [(float) $y['amount'], $x['name']] <=> [(float) $x['amount'], $y['name']]);
            $out[] = [
                'date' => $k,
                'ended' => $k < $today,
                'sales' => [
                    'count' => (int) $s['n'], 'amount' => Doc::money($s['amount']), 'cost' => Doc::money($g['cost'] - $r['cost']),
                    'discounts' => Doc::money($s['discounts']), 'returns' => Doc::money($r['amount']), 'units' => Doc::qty($g['units']),
                ],
                'received' => array_map(fn ($x) => Doc::money($x), ($m['by'] ?? []) + array_fill_keys(self::METHODS, 0))
                    + ['debts_collected' => Doc::money($m['debts'] ?? 0), 'deposits_taken' => Doc::money($m['deposits'] ?? 0)],
                'on_credit' => Doc::money($s['credit']),
                'expenses' => Doc::money($expenses[$k] ?? 0),
                'categories' => array_slice($cats, 0, 40),
                'sellers' => $sellers[$k] ?? [],
                'checks' => array_map(fn ($c) => ['count' => (int) $c['n'], 'amount' => Doc::money($c['total'])], $checks[$k] ?? MonthEndControl::NO_CHECKS),
            ];
        }

        return $out;
    }

    public const METHODS = ['cash', 'mobile_money', 'bank', 'cheque', 'card', 'other'];

    private function finalSales(array $range, string $a = 't')
    {
        return DB::table('transactions as '.$a)->where($a.'.business_id', $this->b)->where($a.'.type', 'sell')->where($a.'.status', 'final')
            ->whereBetween($a.'.transaction_date', $range);
    }

    /** Count, total, what was not paid by the end of the day of the sale, and the discounts given. */
    private function sales(array $range): array
    {
        // discounts: on each line, plus the one on the whole sale (as the month-end checklist counts them)
        $lines = DB::table('transaction_sell_lines as l')->join('transactions as x', 'x.id', '=', 'l.transaction_id')
            ->where('x.business_id', $this->b)->where('x.type', 'sell')->where('x.status', 'final')->whereBetween('x.transaction_date', $range)
            ->whereNull('l.parent_sell_line_id')->groupBy('l.transaction_id')
            ->selectRaw('l.transaction_id tid, SUM(GREATEST(l.unit_price_before_discount - l.unit_price, 0) * l.quantity * IF(l.unit_price > 0, l.unit_price_inc_tax / l.unit_price, 1)) ld');
        $paid = DB::table('transaction_payments as p')->join('transactions as y', 'y.id', '=', 'p.transaction_id')
            ->where('y.business_id', $this->b)->where('y.type', 'sell')->whereBetween('y.transaction_date', $range)
            ->whereRaw('DATE(p.paid_on) <= DATE(y.transaction_date)')->groupBy('p.transaction_id')
            ->selectRaw('p.transaction_id tid, SUM(IF(p.is_return = 1, -1 * p.amount, p.amount)) paid');
        $rows = $this->finalSales($range)->leftJoinSub($lines, 'ld', 'ld.tid', '=', 't.id')->leftJoinSub($paid, 'pd', 'pd.tid', '=', 't.id')
            ->selectRaw("DATE(t.transaction_date) d, COUNT(*) n, SUM(t.final_total) amount, SUM(GREATEST(t.final_total - COALESCE(pd.paid, 0), 0)) credit,
                SUM(COALESCE(ld.ld, 0) + IF(t.discount_type = 'percentage', t.total_before_tax * COALESCE(t.discount_amount, 0) / 100, COALESCE(t.discount_amount, 0))) discounts")
            ->groupBy('d')->get();

        return $rows->mapWithKeys(fn ($r) => [$r->d => ['n' => (int) $r->n, 'amount' => (float) $r->amount, 'credit' => (float) $r->credit, 'discounts' => (float) $r->discounts]])->all();
    }

    /** The goods of the day: units, cost, and per category what was sold (a discount on the whole sale shared over its lines). */
    private function goods(array $range): array
    {
        $cost = DB::table('transaction_sell_lines_purchase_lines as sp')->join('purchase_lines as pl', 'pl.id', '=', 'sp.purchase_line_id')
            ->join('transaction_sell_lines as l', 'l.id', '=', 'sp.sell_line_id')->join('transactions as x', 'x.id', '=', 'l.transaction_id')
            ->where('x.business_id', $this->b)->where('x.type', 'sell')->where('x.status', 'final')->whereBetween('x.transaction_date', $range)
            // the parts of a set (combo) carry the cost of the set, on their own lines
            ->groupBy('main')->selectRaw('COALESCE(l.parent_sell_line_id, l.id) main, SUM(sp.quantity * pl.purchase_price_inc_tax) cost');
        $rows = $this->finalSales($range)->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->whereNull('l.parent_sell_line_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoinSub($cost, 'k', 'k.main', '=', 'l.id')
            ->selectRaw("DATE(t.transaction_date) d, COALESCE(NULLIF(TRIM(c.name), ''), '—') cat, SUM(l.quantity) units, SUM(COALESCE(k.cost, 0)) cost,
                SUM(l.quantity * l.unit_price_inc_tax * IF(t.total_before_tax > 0, GREATEST(0, 1 - IF(t.discount_type = 'percentage', COALESCE(t.discount_amount, 0) / 100,
                    COALESCE(t.discount_amount, 0) / t.total_before_tax)), 1)) amount")
            ->groupBy('d', 'cat')->get();
        $out = [];
        foreach ($rows as $r) {
            $o = $out[$r->d] ??= ['cost' => 0.0, 'units' => 0.0, 'categories' => []];
            $o['cost'] += (float) $r->cost;
            $o['units'] += (float) $r->units;
            $o['categories'][mb_substr((string) $r->cat, 0, 80)] = ['amount' => (float) $r->amount, 'cost' => (float) $r->cost, 'units' => (float) $r->units];
            $out[$r->d] = $o;
        }

        return $out;
    }

    /** Returns recorded that day: their value, and the cost of the goods that came back. */
    private function returns(array $range): array
    {
        $back = DB::table('transaction_sell_lines_purchase_lines as sp')->join('purchase_lines as pl', 'pl.id', '=', 'sp.purchase_line_id')
            ->join('transaction_sell_lines as l', 'l.id', '=', 'sp.sell_line_id')->where('sp.qty_returned', '>', 0)
            ->join('transactions as rr', 'rr.return_parent_id', '=', 'l.transaction_id')->where('rr.business_id', $this->b)->where('rr.type', 'sell_return')
            ->whereBetween('rr.transaction_date', $range)
            ->groupBy('l.transaction_id')->selectRaw('l.transaction_id tid, SUM(sp.qty_returned * pl.purchase_price_inc_tax) cost');

        return DB::table('transactions as r')->leftJoinSub($back, 'b', 'b.tid', '=', 'r.return_parent_id')
            ->where('r.business_id', $this->b)->where('r.type', 'sell_return')->whereBetween('r.transaction_date', $range)
            ->selectRaw('DATE(r.transaction_date) d, SUM(r.final_total) amount, SUM(COALESCE(b.cost, 0)) cost')->groupBy('d')->get()
            ->mapWithKeys(fn ($r) => [$r->d => ['amount' => (float) $r->amount, 'cost' => (float) $r->cost]])->all();
    }

    /**
     * Money customers handed over, by method. Not counted: a deposit being used on its invoice (method "advance": it was
     * counted the day it was given). Money given back is taken off.
     */
    private function money(array $range): array
    {
        $labels = (array) (json_decode((string) DB::table('business')->where('id', $this->b)->value('custom_labels'), true)['payments'] ?? []);
        $rows = DB::table('transaction_payments as p')->leftJoin('transactions as t', 't.id', '=', 'p.transaction_id')
            ->leftJoin('contacts as c', 'c.id', '=', 'p.payment_for')
            ->where('p.business_id', $this->b)->whereBetween('p.paid_on', $range)
            ->where(fn ($q) => $q->whereNull('p.method')->orWhere('p.method', '!=', 'advance'))
            ->where(function ($q) {
                $q->where('t.type', 'sell')
                    // a customer's advance or a deposit on an order, and such money given back
                    ->orWhere(fn ($a) => $a->whereNull('p.transaction_id')->whereNull('p.parent_id')->where(fn ($x) => $x
                        ->where(fn ($y) => $y->where('p.is_advance', 1)->whereIn('c.type', ['customer', 'both']))
                        ->orWhere(fn ($y) => $y->whereNotNull('p.sales_order_id')->where('p.payment_type', 'debit'))));
            })
            ->selectRaw("DATE(p.paid_on) d, p.method, IF(p.transaction_id IS NULL, 'deposit', IF(DATE(t.transaction_date) < DATE(p.paid_on), 'debt', 'sale')) kind,
                SUM(p.amount * IF(p.is_return = 1 OR (p.transaction_id IS NULL AND p.is_advance = 0), -1, 1)) total")
            ->groupBy('d', 'p.method', 'kind')->get();
        $out = [];
        foreach ($rows as $r) {
            $o = $out[$r->d] ??= ['by' => array_fill_keys(self::METHODS, 0.0), 'debts' => 0.0, 'deposits' => 0.0];
            $o['by'][self::method($r->method, $labels)] += (float) $r->total;
            if ($r->kind === 'debt') {
                $o['debts'] += (float) $r->total;
            } elseif ($r->kind === 'deposit') {
                $o['deposits'] += (float) $r->total;
            }
            $out[$r->d] = $o;
        }

        return $out;
    }

    /** The contract's word for a payment method; a shop's own method is read by the name the shop gave it. */
    public static function method(?string $m, array $labels = []): string
    {
        $m = strtolower(trim((string) $m));
        $fixed = ['cash' => 'cash', 'card' => 'card', 'cheque' => 'cheque', 'bank_transfer' => 'bank', 'other' => 'other', '' => 'other'];
        if (isset($fixed[$m])) {
            return $fixed[$m];
        }
        $name = strtolower((string) ($labels[$m] ?? $m));
        if ($name === '' || preg_match('/momo|mobile|orange|mtn|\bom\b|money|nexttel|wave/', $name)) {
            return 'mobile_money';
        }
        if (preg_match('/bank|banque|virement|transfer/', $name)) {
            return 'bank';
        }

        // the shops' first own method is Mobile Money almost everywhere here (as in the monthly cash book)
        return str_starts_with($m, 'custom_pay') && ! isset($labels[$m]) ? 'mobile_money' : 'other';
    }

    private function expenses(array $range): array
    {
        return DB::table('transactions as t')->where('t.business_id', $this->b)->whereIn('t.type', ['expense', 'expense_refund'])->where('t.status', 'final')
            ->whereBetween('t.transaction_date', $range)->selectRaw("DATE(t.transaction_date) d, SUM(IF(t.type = 'expense', 1, -1) * t.final_total) total")
            ->groupBy('d')->pluck('total', 'd')->map(fn ($v) => (float) $v)->all();
    }

    /** Who sold, by staff number (the same as in the monthly staff list); somebody not on that list is in the totals only. */
    private function sellers(array $range, string $to): array
    {
        $known = array_column(Staff::list($this->b, max($to, self::now($this->b)->toDateString())), 'number'); // also who was given an account after the sales were written
        $rows = $this->finalSales($range)->join('users as u', 'u.id', '=', 't.created_by')
            ->selectRaw("DATE(t.transaction_date) d, u.username, MAX(TRIM(CONCAT_WS(' ', u.first_name, u.last_name))) name, COUNT(*) n, SUM(t.final_total) total")->groupBy('d', 'u.username')->orderByDesc('total')->get();
        $out = [];
        foreach ($rows as $r) {
            $no = mb_substr((string) $r->username, 0, 120);
            if (in_array($no, $known, true)) {
                $out[$r->d][] = ['staff_number' => $no, 'name' => mb_substr((string) $r->name, 0, 120) ?: $no, 'count' => (int) $r->n, 'amount' => Doc::money($r->total)];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ right now

    /** The shop at this minute: money in the tills, debts, deposits held, orders and deliveries. */
    public function position(): array
    {
        $now = self::now($this->b);
        $rv = new BusinessReview(new TransactionUtil());
        $owe = $rv->balances($this->b, null, $now->copy(), 'all', 'customer');
        $due = $rv->balances($this->b, null, $now->copy(), 'all', 'supplier');
        $tills = (new MonthEndControl())->openTills($this->b, $now->copy());

        $orders = DB::table('transactions')->where('business_id', $this->b)->where('type', 'sales_order')->where('status', '!=', 'completed')
            ->selectRaw('COUNT(*) n, COALESCE(SUM(final_total), 0) total')->first();
        $held = DB::table('transaction_payments')->where('business_id', $this->b)->whereNotNull('sales_order_id')->selectRaw(\App\Utils\OrderDeposits::SUMS)
            ->groupBy('sales_order_id')->get()->sum(fn ($r) => max(0, (float) $r->received - (float) $r->used - (float) $r->refunded));

        // goods sold and not yet at the customer's, by the day promised
        $open = DB::table('transactions')->where('business_id', $this->b)->where('type', 'sell')->where('status', 'final')->whereNotNull('delivery_date')
            ->where(fn ($q) => $q->whereNull('shipping_status')->orWhereNotIn('shipping_status', ['delivered', 'cancelled']));
        $day = $now->toDateString();
        $count = fn ($a, $z) => (int) (clone $open)->when($a, fn ($q) => $q->where('delivery_date', '>=', $a.' 00:00:00'))->where('delivery_date', '<=', $z.' 23:59:59')->count();

        return [
            'as_of' => Doc::stamp(),
            'cash_in_tills' => Doc::money($tills['cash']), 'tills_open' => $tills['n'],
            'customers_owe' => Doc::money($owe['total']), 'customers_owe_over_60' => Doc::money(min($owe['total'], $owe['ages']['61_90'] + $owe['ages']['90_plus'])),
            'suppliers_owed' => Doc::money($due['total']), 'deposits_held' => Doc::money($held),
            'orders_open' => ['count' => (int) $orders->n, 'amount' => Doc::money($orders->total)],
            'deliveries' => ['today' => $count($day, $day), 'late' => $count(null, $now->copy()->subDay()->toDateString()),
                'next_7_days' => $count($now->copy()->addDay()->toDateString(), $now->copy()->addDays(7)->toDateString())],
        ];
    }

    // ------------------------------------------------------------------ the stock list

    /** @var string[] set by stock() when the places are told */
    public array $taken = [];

    /** [items, skipped]: every product kept in stock, all the shop's places together. A code the console cannot read is counted, not sent. */
    public function stock(int $max = 5000, array $places = []): array
    {
        $b = $this->b;
        $at = $places ? DB::table('variation_location_details as d')->join('products as p', 'p.id', '=', 'd.product_id')->where('p.business_id', $b)->whereIn('d.location_id', $places)
            ->where('d.qty_available', '!=', 0)->orderBy('d.location_id')->get(['d.variation_id', 'd.location_id', 'd.qty_available'])->groupBy('variation_id') : [];
        $now = self::now($b);
        $left = '(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - COALESCE(pl.mfg_quantity_used, 0))';
        $lots = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $b)
            ->whereIn('t.type', ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'])->where('t.status', 'received')->whereRaw($left.' > 0')
            ->groupBy('pl.variation_id')->selectRaw('pl.variation_id vid, SUM('.$left.') q, SUM('.$left.' * pl.purchase_price_inc_tax) v, MIN(t.transaction_date) since')->get()->keyBy('vid');
        $sold = function (int $days) use ($b, $now) {
            return DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $b)
                ->where('t.type', 'sell')->where('t.status', 'final')->where('t.transaction_date', '>=', $now->copy()->subDays($days - 1)->toDateString().' 00:00:00')
                ->groupBy('l.variation_id')->selectRaw('l.variation_id vid, SUM(l.quantity - l.quantity_returned) q')->pluck('q', 'vid');
        };
        $s30 = $sold(30);
        $s90 = $sold(90);
        $last = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $b)
            ->where('t.type', 'sell')->where('t.status', 'final')->groupBy('l.variation_id')->selectRaw('l.variation_id vid, MAX(DATE(t.transaction_date)) d')->pluck('d', 'vid');
        $coming = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $b)
            ->where('t.type', 'purchase_order')->whereIn('t.status', ['ordered', 'partial'])->groupBy('pl.variation_id')
            ->selectRaw('pl.variation_id vid, SUM(GREATEST(pl.quantity - pl.po_quantity_purchased, 0)) q')->pluck('q', 'vid');

        $rows = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as d', 'd.variation_id', '=', 'v.id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $b)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->where('p.type', '!=', 'combo')->whereNull('v.deleted_at')
            ->groupBy('v.id', 'v.sub_sku', 'v.name', 'p.name', 'p.type', 'c.name', 'u.short_name', 'v.dpp_inc_tax', 'v.sell_price_inc_tax', 'p.alert_quantity')
            ->orderBy('v.sub_sku')
            ->get(['v.id', 'v.sub_sku', 'v.name as vname', 'p.name', 'p.type', 'c.name as cat', 'u.short_name', 'v.dpp_inc_tax', 'v.sell_price_inc_tax', 'p.alert_quantity', DB::raw('COALESCE(SUM(d.qty_available), 0) qty')]);
        $items = [];
        $skipped = 0;
        $seen = [];
        foreach ($rows as $r) {
            $sku = trim((string) $r->sub_sku);
            $key = strtolower($sku); // the console reads "A1" and "a1" as one code
            if (! preg_match(Doc::SKU, $sku) || isset($seen[$key]) || count($items) >= $max) {
                $skipped++;

                continue;
            }
            $seen[$key] = true;
            $lot = $lots[$r->id] ?? null;
            $items[] = [
                'sku' => $sku, 'name' => self::name($r) ?: $sku, 'category' => $r->cat ? mb_substr(trim($r->cat), 0, 80) : null,
                'unit' => $r->short_name ? mb_substr(trim($r->short_name), 0, 20) : null, 'qty' => Doc::qty($r->qty),
                'cost' => Doc::money($lot && $lot->q > 0 ? $lot->v / $lot->q : $r->dpp_inc_tax), 'price' => Doc::money($r->sell_price_inc_tax),
                'alert' => $r->alert_quantity !== null && (float) $r->alert_quantity > 0 ? Doc::qty($r->alert_quantity) : null,
                'sold_30' => Doc::qty($s30[$r->id] ?? 0), 'sold_90' => Doc::qty($s90[$r->id] ?? 0), 'last_sold' => $last[$r->id] ?? null,
                'in_stock_since' => $lot && $lot->since ? substr((string) $lot->since, 0, 10) : null, 'on_order' => Doc::qty($coming[$r->id] ?? 0),
            ] + ($places ? ['id' => (string) $r->id, 'at' => collect($at[$r->id] ?? [])->map(fn ($d) => ['place' => (string) $d->location_id, 'qty' => Doc::qty($d->qty_available)])->values()->all()] : []);
        }

        if ($places) { // codes in use here that the list above does not show: hidden products, those not kept in stock, combos
            $this->taken = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $b)->whereNull('v.deleted_at')->orderBy('v.sub_sku')->pluck('v.sub_sku')
                ->map(fn ($s) => trim((string) $s))->filter(fn ($s) => preg_match(Doc::SKU, $s) && ! isset($seen[strtolower($s)]))->unique(fn ($s) => strtolower($s))->values()->all();
        }

        return [$items, $skipped];
    }

    public static function name(object $r): string
    {
        return mb_substr(trim($r->name.($r->type === 'variable' && $r->vname && strtoupper($r->vname) !== 'DUMMY' ? ' - '.$r->vname : '')), 0, 160);
    }
}
