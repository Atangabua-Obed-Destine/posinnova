<?php

namespace App\EdutrustPay\Trade;

use Illuminate\Support\Facades\DB;

/**
 * What this shop could do with its sister shops today, from its own sales and what they hold: ask for a piece that sells and is
 * finished (or nearly) here, offer one that sleeps here and is finished there. The group console, which sees every shop's sales,
 * says it across the whole group; this is the same help at the counter, and it works without Internet.
 */
class Advice
{
    /** Days without a sale before a piece is said to be asleep. */
    private const ASLEEP = 60;

    /** @return list<array<string, mixed>> kind (out|low|asleep), item, sku, variation_id, left, sold_30, days, ref, shop, have, n */
    public static function for(int $bid, int $max = 6): array
    {
        $sisters = Moves::sisters($bid);
        if (! $sisters) {
            return [];
        }
        $there = DB::table('sister_stock')->where('business_id', $bid)->get(['ref', 'sku', 'name', 'qty'])->groupBy(fn ($r) => strtolower($r->sku));
        [$items] = (new TradeFigures($bid))->stock();
        $today = TradeFigures::now($bid)->startOfDay();
        // already asked for, or on its way
        $moving = [];
        foreach (\App\EdutrustPay\Models\SisterMove::where('business_id', $bid)->whereIn('state', ['asked', 'sent'])->get() as $m) {
            foreach ((array) $m->lines as $l) {
                $moving[$m->direction][strtolower($l['sku'])] = true;
            }
        }
        $out = [];
        foreach ($items as $i) {
            $key = strtolower($i['sku']);
            $left = (float) $i['qty'];
            $s30 = (float) $i['sold_30'];
            $month = max($s30, (float) $i['sold_90'] / 3);
            $rows = ($there[$key] ?? collect())->filter(fn ($r) => isset($sisters[$r->ref]) && Moves::sameName($r->name, $i['name']));
            if ($rows->isEmpty()) {
                continue;
            }
            $best = $rows->sortByDesc('qty')->first();
            if ($month >= 1 && $left <= max(0, $month * 0.25) && (float) $i['on_order'] <= 0 && (float) $best->qty >= 2 && ! isset($moving['in'][$key])) {
                // a month of sales here, never more than half of what they have
                $n = (int) min(floor((float) $best->qty / 2), max(1, ceil($month - $left)));
                $out[] = ['kind' => $left <= 0 ? 'out' : 'low', 'weight' => $month * (float) $i['price']] + self::row($i, $best, $sisters, $n);
            } elseif ($left >= 1 && (float) $i['sold_90'] <= 0.0) {
                $since = max((string) $i['last_sold'], (string) $i['in_stock_since']);
                $days = $since !== '' ? $today->diffInDays($since) : 0;
                $empty = $rows->first(fn ($r) => (float) $r->qty <= 0);
                if ($days >= self::ASLEEP && $empty && ! isset($moving['out'][$key])) {
                    $out[] = ['kind' => 'asleep', 'weight' => $left * (float) $i['cost'], 'days' => $days] + self::row($i, $empty, $sisters, (int) max(1, floor($left / 2)));
                }
            }
        }
        usort($out, fn ($a, $b) => $b['weight'] <=> $a['weight']);

        return array_slice($out, 0, $max);
    }

    private static function row(array $i, object $r, array $sisters, int $n): array
    {
        return ['item' => $i['name'], 'sku' => $i['sku'], 'left' => $i['qty'], 'sold_30' => $i['sold_30'], 'days' => 0, 'ref' => $r->ref, 'shop' => $sisters[$r->ref]['name'], 'have' => Doc::qty($r->qty), 'n' => $n];
    }
}
