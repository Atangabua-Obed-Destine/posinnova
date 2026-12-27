<?php

namespace App\Utils;

use App\EdutrustPay\Models\SisterMove;
use App\EdutrustPay\Trade\Doc;
use App\EdutrustPay\Trade\Moves;
use App\EdutrustPay\Trade\TradeFigures;
use App\Exceptions\RefusedEntry;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: a business that is a warehouse (business type "warehouse"). It buys, keeps and sends goods to the owner's
 * shops, each with its own install (App\EdutrustPay\Trade\Moves); it never sells: every way of making a sale is refused,
 * whatever the person's rights. Its home page is made for the storekeeper's phone.
 */
class Warehouse
{
    const TYPE = 'warehouse';

    /** A shop is served when it has less than this part of a month of its own sales. */
    const LOW = 0.5;

    /** Days on the road after which someone should call. */
    const LATE = 3;

    public static function is($business_id): bool
    {
        return $business_id && DB::table('business')->where('id', (int) $business_id)->value('business_type') === self::TYPE;
    }

    /** The one signed in, without a query. */
    public static function here(): bool
    {
        return session('business.business_type') === self::TYPE;
    }

    /** The last gate, where every sale is made (TransactionUtil::createSellTransaction). */
    public static function refuseSale($business_id): void
    {
        if (self::is($business_id)) {
            throw new RefusedEntry(__('warehouse.no_sale'));
        }
    }

    /**
     * What to send where, and what to buy, from what each shop holds and sells.
     *
     * send: [{ref, shop, sku, variation_id, item, left, sold (null: not told), days (null: none sold), need, n (what we can give), have, way}]
     * buy:  [{sku, variation_id, item, have, on_order, sold, n}]
     */
    public static function needs(int $bid): array
    {
        $shops = array_filter(Moves::sisters($bid), fn ($s) => ($s['role'] ?? 'shop') !== self::TYPE);
        if (! $shops) {
            return ['send' => [], 'buy' => []];
        }
        [$items] = (new TradeFigures($bid))->stock();
        $mine = [];
        foreach ($items as $i) {
            $mine[strtolower($i['sku'])] = $i;
        }
        // on the road, or asked and about to go
        $way = [];
        foreach (SisterMove::where('business_id', $bid)->where('direction', 'out')->whereIn('state', ['asked', 'sent'])->get() as $m) {
            foreach ((array) $m->lines as $l) {
                $k = strtolower($l['sku']);
                $way[$m->sister_ref][$k] = ($way[$m->sister_ref][$k] ?? 0) + (float) $l['qty'];
            }
        }
        $asked = SisterMove::where('business_id', $bid)->where('direction', 'out')->where('state', 'asked')->get()
            ->flatMap(fn ($m) => (array) $m->lines)->groupBy(fn ($l) => strtolower($l['sku']))->map(fn ($g) => $g->sum(fn ($l) => (float) $l['qty']))->all();

        $rows = [];
        $sold = $held = [];
        $told = [];
        foreach (DB::table('sister_stock')->where('business_id', $bid)->whereIn('ref', array_keys($shops))->get() as $r) {
            $k = strtolower($r->sku);
            $i = $mine[$k] ?? null;
            if (! $i || ! Moves::sameName($r->name, $i['name'])) {
                continue;
            }
            $coming = $way[$r->ref][$k] ?? 0;
            $has = max(0, (float) $r->qty) + $coming;
            $month = $r->sold_30 === null ? null : max((float) $r->sold_30, (float) $r->sold_90 / 3);
            if ($month !== null) {
                $told[$k] = true;
                $sold[$k] = ($sold[$k] ?? 0) + $month;
                $held[$k] = ($held[$k] ?? 0) + $has;
            }
            // sells there, and less than half a month is left; when the sales are not told: finished there
            $need = $month === null ? ($has <= 0 ? 1 : 0) : ($month >= 0.6 && $has < $month * self::LOW + 0.001 ? (int) max(1, ceil($month - $has)) : 0);
            if ($need > 0) {
                $rows[] = ['ref' => $r->ref, 'shop' => $shops[$r->ref]['name'], 'sku' => $i['sku'], 'item' => $i['name'], 'left' => Doc::qty(max(0, (float) $r->qty)), 'way' => $coming,
                    'sold' => $month === null ? null : Doc::qty($r->sold_30), 'days' => $month ? $has / $month * 30 : null, 'need' => $need, 'have' => (float) $i['qty'], 'weight' => ($month ?? 1) * (float) $i['price']];
            }
        }
        // the shop that will be without it first is served first; what we have is given once
        usort($rows, fn ($a, $b) => [$a['days'] ?? 0, -$a['weight']] <=> [$b['days'] ?? 0, -$b['weight']]);
        $rest = [];
        $short = [];
        foreach ($rows as &$r) {
            $k = strtolower($r['sku']);
            $rest[$k] ??= max(0, $r['have'] - ($asked[$k] ?? 0));
            $r['n'] = (int) floor(min($r['need'], $rest[$k]));
            $rest[$k] -= $r['n'];
            $short[$k] = ($short[$k] ?? 0) + $r['need'] - $r['n'];
        }
        unset($r);

        $buy = [];
        foreach ($mine as $k => $i) {
            $have = max(0, (float) $i['qty']);
            $order = (float) $i['on_order'];
            $month = $sold[$k] ?? 0;
            $n = 0;
            if (isset($told[$k]) && $month >= 1 && $have + $order < $month) {
                $n = (int) ceil($month * 2 - $have - $order - ($held[$k] ?? 0));  // two months of all the shops together
            }
            $n = max($n, (int) ceil(($short[$k] ?? 0) - $order));
            if ($n <= 0 && $i['alert'] !== null && $have + $order < (float) $i['alert']) {
                $n = (int) ceil((float) $i['alert'] * 2 - $have - $order);   // under the level set on the product
            }
            if ($n > 0) {
                $buy[] = ['sku' => $i['sku'], 'item' => $i['name'], 'have' => Doc::qty($have), 'on_order' => $order > 0 ? Doc::qty($order) : null, 'sold' => isset($told[$k]) ? Doc::qty(round($month, 1)) : null, 'n' => $n, 'weight' => $n * (float) $i['cost']];
            }
        }
        usort($buy, fn ($a, $b) => $b['weight'] <=> $a['weight']);
        $ids = Moves::products($bid)->whereIn('v.sub_sku', array_merge(array_column($rows, 'sku'), array_column($buy, 'sku')))->pluck('v.id', 'v.sub_sku')->all();
        $id = fn ($x) => ['variation_id' => (int) ($ids[$x['sku']] ?? 0)] + $x;

        return ['send' => array_map($id, $rows), 'buy' => array_map($id, $buy)];
    }

    /** Everything the home page of a warehouse says. */
    public static function home(int $bid, $user): array
    {
        [$items] = (new TradeFigures($bid))->stock();
        $open = SisterMove::where('business_id', $bid)->whereIn('state', ['asked', 'sent'])->orderBy('id')->get();
        $needs = self::needs($bid);
        $by = [];
        foreach ($needs['send'] as $r) {
            if ($r['n'] > 0) {
                $by[$r['ref']]['shop'] = $r['shop'];
                $by[$r['ref']]['rows'][] = $r;
            }
        }
        $sees = $user->can('view_purchase_price') || $user->can('view_product_stock_value');

        return [
            'shops' => array_values(Moves::sisters($bid)),
            'asked' => $open->where('direction', 'out')->where('state', 'asked')->values(),
            'way' => $open->where('direction', 'out')->where('state', 'sent')->values(),
            'in' => $open->where('direction', 'in')->where('state', 'sent')->values(),
            'send' => $by, 'buy' => $needs['buy'],
            'articles' => count(array_filter($items, fn ($i) => (float) $i['qty'] > 0)),
            'none' => count(array_filter($items, fn ($i) => (float) $i['qty'] <= 0)),
            'value' => $sees ? array_sum(array_map(fn ($i) => max(0, (float) $i['qty']) * (float) $i['cost'], $items)) : null,
            'road' => $sees ? $open->where('direction', 'out')->where('state', 'sent')->sum(fn ($m) => array_sum(array_map(fn ($l) => (float) $l['qty'] * (float) ($l['cost'] ?? 0), (array) $m->lines))) : null,
        ];
    }

    public static function late(SisterMove $m): bool
    {
        return $m->state === 'sent' && $m->sent_at && $m->sent_at->lt(now()->subDays(self::LATE));
    }
}
