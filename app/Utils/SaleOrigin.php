<?php

namespace App\Utils;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: where a sale was made. Patient bills, hotel folio bills, pressing and gym are ordinary
 * sales (they are income, owed and paid like any sale, and the ledger posts them to 701/706), but they
 * do not come from the till: transactions.origin tells them apart so the sales list and the reports can
 * show the till's sales on their own. NULL = the till (POS, add sale, imports, online orders).
 *
 * Set when the bill is made (HospitalBillingUtil, HotelFolio, Pressing, Gym through ServiceSale);
 * backfill() marks older bills from the records that point to them.
 */
class SaleOrigin
{
    const TILL = 'till';

    /** the origins other than the till, in the order they are shown */
    const KINDS = ['patient', 'hotel', 'pressing', 'gym', 'hall'];

    /** Records that point to the bills of each origin: [table, column, extra condition]. */
    const LINKS = [
        'patient' => [
            ['visit_charges', 'reference_id', null],
            ['clinic_insurance_shares', 'patient_transaction_id', null],
            ['clinic_insurance_shares', 'insurer_transaction_id', null],
            ['clinic_insurance_shares', 'rebill_transaction_id', null],
            ['visits', 'fee_transaction_id', null],
            ['admissions', 'admission_fee_transaction_id', null],
            ['admission_bed_days', 'transaction_id', null],
            ['lab_requests', 'transaction_id', null],
            ['imaging_requests', 'transaction_id', null],
            ['consultations', 'report_fee_transaction_id', null],
            ['delivery_records', 'fee_transaction_id', null],
            ['morgue_records', 'transaction_id', null],
            ['clinic_outside_tests', 'fee_transaction_id', null],
            ['clinic_subscription_periods', 'transaction_id', null],
            ['social_case_shares', 'sponsor_transaction_id', null],
        ],
        // a till sale put on a room (room service) stays a till sale
        'hotel' => [['hotel_folio_lines', 'transaction_id', "item <> 'room_service'"]],
        'pressing' => [['pressing_orders', 'transaction_id', null]],
        'gym' => [['gym_memberships', 'transaction_id', null], ['gym_visits', 'transaction_id', null]],
        'hall' => [['hall_bookings', 'transaction_id', null], ['hall_lines', 'transaction_id', null]],
    ];

    public static function label($origin)
    {
        return __('lang_v1.so_'.($origin ?: self::TILL));
    }

    /** The kinds of sale this business has (till first), for the sales-list filter. */
    public static function used($business_id)
    {
        static $memo = [];
        if (! isset($memo[$business_id])) {
            $have = DB::table('transactions')->where('business_id', $business_id)->where('type', 'sell')
                ->whereNotNull('origin')->distinct()->pluck('origin')->all();
            $memo[$business_id] = array_merge([self::TILL], array_values(array_intersect(self::KINDS, $have)));
        }

        return $memo[$business_id];
    }

    /** Apply a sales-list filter value ('till', a kind, or empty for all) to a query on transactions. */
    public static function filter($query, $value)
    {
        if ($value === self::TILL) {
            $query->whereNull('transactions.origin');
        } elseif (in_array($value, self::KINDS, true)) {
            $query->where('transactions.origin', $value);
        }

        return $query;
    }

    /** Marks the older bills from the records that point to them. Returns how many were marked. */
    public static function backfill($business_id = null)
    {
        $n = 0;
        foreach (self::LINKS as $origin => $links) {
            foreach ($links as [$table, $column, $cond]) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                    continue;
                }
                // a join, not "id IN (subquery)": MariaDB runs that subquery once per sale
                $ids = DB::table($table)->whereNotNull($column)->distinct()->select($column.' as tid');
                if ($cond) {
                    $ids->whereRaw($cond);
                }
                $q = DB::table('transactions as t')->joinSub($ids, 'k', 'k.tid', '=', 't.id')
                    ->where('t.type', 'sell')->whereNull('t.origin');
                if ($business_id) {
                    $q->where('t.business_id', $business_id);
                }
                $n += $q->update(['t.origin' => $origin]);
            }
        }

        return $n;
    }

    /**
     * The Profit / Loss "total sales" (final sales, SUM(total_before_tax), same filters) split by where they
     * were made, and each part into goods (stock products, account 701) and services (706) by the weight
     * of its lines, as the ledger posts them. Rows: origin, label, total, goods, services, count.
     */
    public static function breakdown($business_id, $start_date, $end_date, $location_id = null, $permitted_locations = null, $created_by = null)
    {
        $lines = DB::table('transaction_sell_lines as l')
            ->leftJoin('products as p', 'p.id', '=', 'l.product_id')
            ->whereNull('l.parent_sell_line_id')
            ->groupBy('l.transaction_id')
            ->select('l.transaction_id',
                DB::raw('SUM(IF(p.enable_stock = 1, (l.unit_price_inc_tax - l.item_tax) * l.quantity, 0)) as g'),
                DB::raw('SUM(IF(p.enable_stock = 1, 0, (l.unit_price_inc_tax - l.item_tax) * l.quantity)) as s'));

        $q = DB::table('transactions as t')
            ->leftJoinSub($lines, 'w', 'w.transaction_id', '=', 't.id')
            ->where('t.business_id', $business_id)->where('t.type', 'sell')->where('t.status', 'final')
            ->groupBy('t.origin')
            ->select('t.origin', DB::raw('COUNT(*) as n'), DB::raw('SUM(t.total_before_tax) as total'),
                // goods share of each sale (a sale without lines counts as goods, like the ledger)
                DB::raw('SUM(t.total_before_tax * IF(COALESCE(w.g, 0) + COALESCE(w.s, 0) > 0, COALESCE(w.g, 0) / (COALESCE(w.g, 0) + COALESCE(w.s, 0)), 1)) as goods'));
        if (! empty($start_date)) {
            $q->whereDate('t.transaction_date', '>=', $start_date);
        }
        if (! empty($end_date)) {
            $q->whereDate('t.transaction_date', '<=', $end_date);
        }
        if (! empty($location_id)) {
            $q->where('t.location_id', $location_id);
        }
        if (! empty($permitted_locations) && $permitted_locations != 'all') {
            $q->whereIn('t.location_id', $permitted_locations);
        }
        if (! empty($created_by)) {
            $q->where('t.created_by', $created_by);
        }

        $by = $q->get()->keyBy(fn ($r) => $r->origin ?: self::TILL);
        $rows = [];
        foreach (array_merge([self::TILL], self::KINDS) as $o) {
            if (! isset($by[$o])) {
                continue;
            }
            $r = $by[$o];
            $total = round((float) $r->total, 4);
            $goods = round((float) $r->goods, 4);
            $rows[] = ['origin' => $o, 'label' => self::label($o), 'total' => $total, 'goods' => $goods,
                'services' => round($total - $goods, 4), 'count' => (int) $r->n];
        }

        return $rows;
    }
}
