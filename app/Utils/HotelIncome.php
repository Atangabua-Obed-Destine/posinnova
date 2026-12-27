<?php

namespace App\Utils;

use Illuminate\Support\Facades\DB;

/**
 * PosInnova hotel: which part of the house earned the money: rooms, restaurant, bar, halls, gym, pressing, other services
 * of the stay, the tourist tax (the council's, not income), other sales. Rooms, gym and pressing are known by their
 * service products (HotelServices, Gym, PressingServices); restaurant and bar by the product categories the hotel
 * ticked for its menu (Hotel setup › Website). One rule for the dashboard, the assistant and the books.
 */
class HotelIncome
{
    const PARTS = ['rooms', 'food', 'bar', 'hall', 'gym', 'pressing', 'stay', 'tax', 'other'];

    const COLORS = ['rooms' => '#1e3a8a', 'food' => '#c2410c', 'bar' => '#7c3aed', 'hall' => '#be185d', 'gym' => '#0f766e', 'pressing' => '#0891b2', 'stay' => '#ca8a04', 'tax' => '#64748b', 'other' => '#94a3b8'];

    /** The service products, by the start of their code. */
    const SKUS = ['HTL-ROOM-' => 'rooms', 'HTL-TOURIST-TAX' => 'tax', 'HTL-' => 'stay', 'GYM-' => 'gym', 'PRS-' => 'pressing', 'HALL-' => 'hall'];

    public static function label($part): string
    {
        return __('hsite.part_'.$part);
    }

    /** The part of a service product, null for an ordinary product. */
    public static function ofSku($sku): ?string
    {
        foreach (self::SKUS as $start => $part) {
            if (str_starts_with((string) $sku, $start)) {
                return $part;
            }
        }

        return null;
    }

    /** category id => food | bar */
    public static function categories($business_id): array
    {
        $s = HotelSite::settings($business_id);

        return array_fill_keys(array_map('intval', (array) ($s['food_categories'] ?? [])), 'food') + array_fill_keys(array_map('intval', (array) ($s['bar_categories'] ?? [])), 'bar');
    }

    /**
     * Completed sales (tax and discounts inside, as the reports' sales) by part of the house.
     * Rows: part, day (Y-m-d, or Y-m-d H by hour), total. The rows of a sale add up to its total.
     */
    public static function rows($business_id, $from, $to, $location_id = null, $permitted = null, $hourly = false): array
    {
        $day = $hourly ? "DATE_FORMAT(t.transaction_date, '%Y-%m-%d %H')" : 'DATE(t.transaction_date)';
        $sku = 'CASE';
        foreach (self::SKUS as $start => $part) {
            $sku .= " WHEN p.sku LIKE '".$start."%' THEN '".$part."'";
        }
        $sku .= " ELSE '' END";
        $scope = function ($q) use ($business_id, $from, $to, $location_id, $permitted) {
            $q->where('t.business_id', $business_id)->where('t.type', 'sell')->where('t.status', 'final')
                ->whereDate('t.transaction_date', '>=', $from)->whereDate('t.transaction_date', '<=', $to);
            if ($location_id) {
                $q->where('t.location_id', $location_id);
            }
            if (! empty($permitted) && $permitted !== 'all') {
                $q->whereIn('t.location_id', (array) $permitted);
            }

            return $q;
        };
        $sum = $scope(DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id'))->whereNull('l.parent_sell_line_id')
            ->groupBy('l.transaction_id')->selectRaw('l.transaction_id, SUM(l.quantity * l.unit_price_inc_tax) w');
        $rows = $scope(DB::table('transactions as t'))->joinSub($sum, 's', 's.transaction_id', '=', 't.id')
            ->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->whereNull('l.parent_sell_line_id')
            ->leftJoin('products as p', 'p.id', '=', 'l.product_id')->where('s.w', '>', 0)
            ->groupByRaw('d, k, c')->selectRaw($day.' d, '.$sku.' k, COALESCE(p.category_id, 0) c, SUM(l.quantity * l.unit_price_inc_tax / s.w * t.final_total) total')->get();
        $cats = self::categories($business_id);
        $out = [];
        foreach ($rows as $r) {
            $part = $r->k ?: ($cats[(int) $r->c] ?? 'other');
            $key = $part.'|'.$r->d;
            $out[$key] = ['part' => $part, 'day' => $r->d, 'total' => ($out[$key]['total'] ?? 0) + (float) $r->total];
        }

        return array_values($out);
    }

    /** part => total, the biggest first, nothing earned left out. */
    public static function totals(array $rows): array
    {
        $t = [];
        foreach ($rows as $r) {
            $t[$r['part']] = ($t[$r['part']] ?? 0) + $r['total'];
        }
        arsort($t);

        return array_filter($t, fn ($v) => abs($v) > 0.004);
    }
}
