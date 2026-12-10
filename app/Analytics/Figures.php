<?php

namespace App\Analytics;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova dashboards: figures per day (or per hour), for the time axis of the charts. Each one is on the same basis as
 * its report, so a chart adds up to the report's total: sales = completed sales with tax (Financial summary), gross
 * profit = TransactionUtil::getGrossProfit (Profit / Loss), expenses = completed expenses, money in = payments received.
 */
class Figures
{
    protected $bid;

    protected $location_id;

    protected $permitted;

    public function __construct($business_id, $location_id, $permitted)
    {
        $this->bid = $business_id;
        $this->location_id = $location_id;
        $this->permitted = $permitted;
    }

    public function scoped($q, $col)
    {
        if (! empty($this->permitted) && $this->permitted !== 'all') {
            $q->whereIn($col, (array) $this->permitted);
        }
        if (! empty($this->location_id)) {
            $q->where($col, $this->location_id);
        }

        return $q;
    }

    protected function between($q, $col, Carbon $s, Carbon $e)
    {
        return $q->whereDate($col, '>=', $s->format('Y-m-d'))->whereDate($col, '<=', $e->format('Y-m-d'));
    }

    protected static function dayExpr($col, $hourly)
    {
        return $hourly ? "DATE_FORMAT($col, '%Y-%m-%d %H')" : "DATE($col)";
    }

    /** Completed sales: ['day' => total], ['day' => count]. */
    public function sales(Carbon $s, Carbon $e, $hourly = false)
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $this->between($q, 't.transaction_date', $s, $e);
        $rows = $q->selectRaw(self::dayExpr('t.transaction_date', $hourly) . ' d, SUM(t.final_total) total, COUNT(*) n')->groupBy('d')->get();

        return [$rows->pluck('total', 'd')->map(fn ($x) => (float) $x)->all(), $rows->pluck('n', 'd')->map(fn ($x) => (int) $x)->all()];
    }

    /** Gross profit per day, the very expression of TransactionUtil::getGrossProfit (so the days add up to Profit / Loss). */
    public function gross(Carbon $s, Carbon $e, $hourly = false)
    {
        $q = DB::table('transaction_sell_lines as tsl')->join('transactions as sale', 'tsl.transaction_id', '=', 'sale.id')
            ->leftJoin('transaction_sell_lines_purchase_lines as TSPL', 'tsl.id', '=', 'TSPL.sell_line_id')
            ->leftJoin('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id')
            ->join('products as P', 'tsl.product_id', '=', 'P.id')
            ->where('sale.type', 'sell')->where('sale.status', 'final')->where('sale.business_id', $this->bid)
            ->where('tsl.children_type', '!=', 'combo');
        $this->scoped($q, 'sale.location_id');
        $this->between($q, 'sale.transaction_date', $s, $e);
        $expr = 'SUM(IF(TSPL.id IS NULL AND P.type="combo", (SELECT SUM((tspl2.quantity - tspl2.qty_returned) * (tsl3.unit_price_inc_tax - pl2.purchase_price_inc_tax))
                FROM transaction_sell_lines AS tsl3 JOIN transaction_sell_lines_purchase_lines AS tspl2 ON tsl3.id = tspl2.sell_line_id
                JOIN purchase_lines AS pl2 ON tspl2.purchase_line_id = pl2.id WHERE tsl3.parent_sell_line_id = tsl.id),
            IF(P.enable_stock = 0, (tsl.quantity - tsl.quantity_returned) * tsl.unit_price_inc_tax,
            (TSPL.quantity - TSPL.qty_returned) * (tsl.unit_price_inc_tax - PL.purchase_price_inc_tax))))';

        return $q->selectRaw(self::dayExpr('sale.transaction_date', $hourly) . ' d, ' . $expr . ' g')->groupBy('d')->pluck('g', 'd')->map(fn ($x) => (float) $x)->all();
    }

    /** Completed expenses per day. */
    public function expenses(Carbon $s, Carbon $e, $hourly = false)
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'expense')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $this->between($q, 't.transaction_date', $s, $e);

        return $q->selectRaw(self::dayExpr('t.transaction_date', $hourly) . ' d, SUM(t.final_total) total')->groupBy('d')->pluck('total', 'd')->map(fn ($x) => (float) $x)->all();
    }

    /** Money received from customers per day (payments on sales, less refunds paid back on them). */
    public function received(Carbon $s, Carbon $e, $hourly = false)
    {
        $q = DB::table('transaction_payments as tp')->join('transactions as t', 't.id', '=', 'tp.transaction_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell');
        $this->scoped($q, 't.location_id');
        $this->between($q, 'tp.paid_on', $s, $e);

        return $q->selectRaw(self::dayExpr('tp.paid_on', $hourly) . ' d, SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)) total')->groupBy('d')
            ->pluck('total', 'd')->map(fn ($x) => (float) $x)->all();
    }

    /** Sales by weekday (0 = Monday) and hour: [[hour, weekday, count, total], ...]. */
    public function weekHours(Carbon $s, Carbon $e)
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $this->between($q, 't.transaction_date', $s, $e);

        return $q->selectRaw('WEEKDAY(t.transaction_date) wd, HOUR(t.transaction_date) h, COUNT(*) n, SUM(t.final_total) total')->groupBy('wd', 'h')->get()
            ->map(fn ($r) => [(int) $r->h, (int) $r->wd, (int) $r->n, (float) $r->total])->all();
    }

    /** Sales by product category (lines at their prices, less returns): [['name', 'value'], ...], biggest first. */
    public function categories(Carbon $s, Carbon $e, $limit = 7)
    {
        $q = DB::table('transaction_sell_lines as tsl')->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->join('products as p', 'p.id', '=', 'tsl.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')->whereNull('tsl.parent_sell_line_id');
        $this->scoped($q, 't.location_id');
        $this->between($q, 't.transaction_date', $s, $e);
        $rows = $q->selectRaw('c.id, c.name, SUM((tsl.quantity - tsl.quantity_returned) * tsl.unit_price_inc_tax) v')->groupBy('c.id', 'c.name')
            ->havingRaw('v > 0')->orderByDesc('v')->get();
        $out = [];
        $other = 0;
        foreach ($rows as $i => $r) {
            if ($i < $limit - 1 || count($rows) === $limit) {
                $out[] = ['name' => $r->name, 'id' => $r->id ? (int) $r->id : null, 'value' => round((float) $r->v, 2)];
            } else {
                $other += (float) $r->v;
            }
        }
        if ($other > 0) {
            $out[] = ['name' => null, 'id' => null, 'value' => round($other, 2), 'other' => true];
        }

        return $out;
    }
}
