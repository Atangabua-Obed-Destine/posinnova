<?php

namespace App\Utils;

use App\Product;
use App\Variation;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: the movements of a product at one place, and what they add up to.
 *
 * One set of rules for the stock history page, the totals above it and the list of quantities that do not agree. A
 * movement counts at the place where the stock really moved:
 *  - a bought or opening line: the line's own place (a purchase can send each product somewhere else), else the purchase's;
 *  - a sold line: the line's own place (the till can take a product from another branch), else its parent's (a product
 *    of a set), else the sale's;
 *  - transfers, goods given to a department, adjustments: the document's place;
 *  - returns: the place of the line that is returned;
 *  - goods a ward sends back to the pharmacy have no document of their own: they are read from the ward's requests.
 *
 * The movements are not proof enough by themselves. What is left on the purchases is the second witness, and say()
 * compares the three figures. Opening stock written on paper only, to give a sale something to be taken from
 * (App\Utils\StockLinks), is not a movement: no goods came in.
 *
 * Reading never changes a quantity. correct() does, asked for by somebody who may, and it is written in the activity log.
 */
class StockBook
{
    const OUT = ['sell', 'sell_transfer', 'department_issue', 'production_sell'];

    const IN = ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'];

    /** Where a sold line's stock was taken (sl the line, pa the line it belongs to, t the document). */
    const SOLD_AT = "IF(t.type='sell', COALESCE(sl.location_id, pa.location_id, t.location_id), t.location_id)";

    /** Where a bought line's stock went (pl the line, t the document). */
    const BOUGHT_AT = "IF(t.type='purchase_transfer', t.location_id, COALESCE(pl.location_id, t.location_id))";

    /** Differences smaller than this are rounding, not a mistake. */
    const TINY = 0.005;

    private static ?bool $wards = null;

    // ------------------------------------------------------------------ the movements

    /**
     * Every kind of movement of a business, one query each: columns kind, vid, loc, q (+ in, - out), and the line's
     * and document's aliases for whoever wants more columns. $vid: one product only.
     */
    private static function parts(int $business_id, ?int $vid = null): array
    {
        $sold = DB::table('transaction_sell_lines as sl')->join('transactions as t', 't.id', '=', 'sl.transaction_id')
            ->leftJoin('transaction_sell_lines as pa', 'pa.id', '=', 'sl.parent_sell_line_id')
            ->where('t.business_id', $business_id)->where('t.status', 'final')->whereIn('t.type', self::OUT)
            ->selectRaw('t.type as kind, sl.variation_id as vid, '.self::SOLD_AT.' as loc, -sl.quantity as q');

        $bought = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $business_id)->where('t.status', 'received')->whereIn('t.type', self::IN)
            ->selectRaw('t.type as kind, pl.variation_id as vid, '.self::BOUGHT_AT.' as loc, pl.quantity as q');

        StockLinks::real($bought, 't.ref_no');

        $adjusted = DB::table('stock_adjustment_lines as al')->join('transactions as t', 't.id', '=', 'al.transaction_id')
            ->where('t.business_id', $business_id)->where('t.type', 'stock_adjustment')
            ->selectRaw("'stock_adjustment' as kind, al.variation_id as vid, t.location_id as loc, -al.quantity as q");

        // sent back to a supplier: on its own document, or against the purchase it came from
        $back = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $business_id)->where('t.type', 'purchase_return')->whereNull('t.return_parent_id')
            ->selectRaw("'purchase_return' as kind, pl.variation_id as vid, COALESCE(pl.location_id, t.location_id) as loc, -pl.quantity_returned as q");
        $back_of = DB::table('transactions as t')->join('transactions as p', 'p.id', '=', 't.return_parent_id')->join('purchase_lines as pl', 'pl.transaction_id', '=', 'p.id')
            ->where('t.business_id', $business_id)->where('t.type', 'purchase_return')->where('pl.quantity_returned', '<>', 0)
            ->selectRaw("'purchase_return' as kind, pl.variation_id as vid, COALESCE(pl.location_id, p.location_id) as loc, -pl.quantity_returned as q");

        // brought back by a customer
        $returned = DB::table('transactions as t')->join('transactions as p', 'p.id', '=', 't.return_parent_id')->join('transaction_sell_lines as sl', 'sl.transaction_id', '=', 'p.id')
            ->leftJoin('transaction_sell_lines as pa', 'pa.id', '=', 'sl.parent_sell_line_id')
            ->where('t.business_id', $business_id)->where('t.type', 'sell_return')->where('sl.quantity_returned', '<>', 0)
            ->selectRaw("'sell_return' as kind, sl.variation_id as vid, COALESCE(sl.location_id, pa.location_id, p.location_id) as loc, sl.quantity_returned as q");

        $parts = ['sold' => $sold, 'bought' => $bought, 'adjusted' => $adjusted, 'back' => $back, 'back_of' => $back_of, 'returned' => $returned];
        $of = ['sold' => 'sl', 'bought' => 'pl', 'adjusted' => 'al', 'back' => 'pl', 'back_of' => 'pl', 'returned' => 'sl'];

        if (self::wards()) {
            $parts['ward'] = DB::table('ward_stock_request_lines as wl')->join('ward_stock_requests as w', 'w.id', '=', 'wl.request_id')
                ->where('w.business_id', $business_id)->where('w.kind', 'back')->where('w.status', 'received')->where('wl.back_to', 'shelf')->where('wl.received_qty', '>', 0)
                ->selectRaw("'ward_back' as kind, wl.variation_id as vid, w.location_id as loc, wl.received_qty as q");
            $of['ward'] = 'wl';
        }
        if ($vid) {
            foreach ($parts as $k => $q) {
                $q->where($of[$k].'.variation_id', $vid);
            }
        }

        return $parts;
    }

    private static function wards(): bool
    {
        return self::$wards ??= Schema::hasTable('ward_stock_requests');
    }

    /**
     * The movements of one product at one place, oldest first: kind, q, date, transaction_id, ref_no, invoice_no,
     * additional_notes, contact_name, supplier_business_name, second (second unit), doc_loc (the document's place).
     */
    public static function movements(int $business_id, int $vid, int $location_id): array
    {
        $rows = [];
        foreach (self::parts($business_id, $vid) as $k => $q) {
            if ($k === 'ward') {
                $q->selectRaw('w.received_at as date, NULL as transaction_id, w.id as n, w.ref_no, NULL as invoice_no, w.receive_note as additional_notes, NULL as contact_name,
                    NULL as supplier_business_name, 0 as second, w.location_id as doc_loc')->where('w.location_id', $location_id);
            } else {
                $loc = ['sold' => self::SOLD_AT, 'bought' => self::BOUGHT_AT, 'adjusted' => 't.location_id', 'back' => 'COALESCE(pl.location_id, t.location_id)',
                    'back_of' => 'COALESCE(pl.location_id, p.location_id)', 'returned' => 'COALESCE(sl.location_id, pa.location_id, p.location_id)', ][$k];
                $second = ['sold' => 'COALESCE(sl.secondary_unit_quantity, 0)', 'bought' => 'COALESCE(pl.secondary_unit_quantity, 0)'][$k] ?? '0';
                $q->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->whereRaw($loc.' = ?', [$location_id])
                    ->selectRaw("t.transaction_date as date, t.id as transaction_id, t.id as n, t.ref_no, t.invoice_no, t.additional_notes, c.name as contact_name,
                        c.supplier_business_name, $second as second, t.location_id as doc_loc");
            }
            foreach ($q->get() as $r) {
                $rows[] = $r;
            }
        }
        usort($rows, fn ($a, $b) => [$a->date, (int) $a->n] <=> [$b->date, (int) $b->n]);

        return $rows;
    }

    /** What the movements of one product at one place add up to. */
    public static function sum(int $business_id, int $vid, int $location_id): float
    {
        return round(array_sum(array_map(fn ($r) => (float) $r->q, self::movements($business_id, $vid, $location_id))), 4);
    }

    /** What is left of what came in at a place (bought less sold, adjusted, sent back, used), per product: [variation => quantity]. $now: what others have just saved too. */
    public static function left(int $business_id, int $location_id, ?int $vid = null, bool $now = false): array
    {
        return DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $business_id)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('t.status', 'received')->whereIn('t.type', self::IN))->orWhere(fn ($w) => $w->where('t.type', 'purchase_return')->whereNull('t.return_parent_id')))
            ->whereRaw(self::BOUGHT_AT.' = ?', [$location_id])->when($vid, fn ($q) => $q->where('pl.variation_id', $vid))->when($now, fn ($q) => $q->sharedLock())
            ->groupBy('pl.variation_id')->selectRaw('pl.variation_id as v, SUM(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - COALESCE(pl.mfg_quantity_used, 0)) as q')
            ->pluck('q', 'v')->map(fn ($q) => round((float) $q, 4))->all();
    }

    /** What the purchases of a place say the stock is: what is left on them, less what was sold before it was bought. Per product: [variation => quantity]. */
    public static function bought(int $business_id, int $location_id, ?int $vid = null): array
    {
        $left = self::left($business_id, $location_id, $vid);
        foreach (StockLinks::unsettled($business_id, $location_id, $vid) as $v => $q) {
            $left[$v] = round(($left[$v] ?? 0) - $q, 4);
        }

        return $left;
    }

    /** What was written on paper only at a place, to give sales something to be taken from, per product: [variation => quantity]. */
    public static function paper(int $business_id, int $location_id, ?int $vid = null): array
    {
        return DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $business_id)->where('t.type', 'opening_stock')->where('t.status', 'received')
            ->where(fn ($q) => $q->where('t.ref_no', 'like', StockLinks::PAPER[0])->orWhere('t.ref_no', 'like', StockLinks::PAPER[1]))
            ->whereRaw(self::BOUGHT_AT.' = ?', [$location_id])->when($vid, fn ($q) => $q->where('pl.variation_id', $vid))
            ->groupBy('pl.variation_id')->selectRaw('pl.variation_id as v, SUM(pl.quantity) as q')->pluck('q', 'v')->map(fn ($q) => round((float) $q, 4))->all();
    }

    /**
     * What to think of a quantity kept, from what its movements add up to and what its purchases say (bought()):
     *  'same'  it matches its history;
     *  'kept'  its purchases agree with it: the mistake is in the history, the quantity stays;
     *  'fix'   history and purchases agree against it: it can be put right;
     *  'count' the three differ: only the shelf can tell. So it is when purchases filled up on paper agree with it: they
     *          were made to ($paper: that quantity, if any).
     */
    public static function say(float $stock, float $right, float $left, float $paper = 0): string
    {
        $eq = fn ($a, $b) => abs($a - $b) < self::TINY;
        if ($eq($stock, $right)) {
            return 'same';
        }
        if ($eq($stock, $left)) {
            return $paper < self::TINY ? 'kept' : 'count';
        }

        // a history below zero lacks something that came in: never put a stock there by itself
        return $right > -self::TINY && $eq($right, $left) ? 'fix' : 'count';
    }

    /** What was bought on a document of this place but sent straight to another one: [ref_no, transaction_id, date, q, to]. */
    public static function sentElsewhere(int $business_id, int $vid, int $location_id): array
    {
        return DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->join('business_locations as l', 'l.id', '=', 'pl.location_id')
            ->where('t.business_id', $business_id)->where('pl.variation_id', $vid)->where('t.type', 'purchase')->where('t.status', 'received')
            ->where('t.location_id', $location_id)->where('pl.location_id', '<>', $location_id)
            ->orderByDesc('t.transaction_date')->limit(20)->get(['t.id as transaction_id', 't.ref_no', 't.transaction_date as date', 'pl.quantity as q', 'l.name as to'])->all();
    }

    /** The place a sold line's stock was taken from (its own, its set's, else the sale's): where it goes back to as well. */
    public static function lineAt($line, $sale_location_id): int
    {
        if (! empty($line->location_id)) {
            return (int) $line->location_id;
        }
        $set = empty($line->parent_sell_line_id) ? null : DB::table('transaction_sell_lines')->where('id', $line->parent_sell_line_id)->value('location_id');

        return (int) ($set ?: $sale_location_id);
    }

    // ------------------------------------------------------------------ every product of a place

    /**
     * Every stocked product of a place with its totals per kind of movement ('in' and 'out' figures are positive), what
     * they add up to, the quantity kept, what its purchases say (bought()) and what to think of it (say()): product_id,
     * variation_id, name, sku, unit, sums[kind], right, stock, left, paper, say. Only the ones that do not agree, unless $all.
     */
    public static function place(int $business_id, int $location_id, ?int $vid = null, bool $all = false): array
    {
        return self::places($business_id, [$location_id], $vid, $all)[$location_id];
    }

    /** The same for several places, reading the movements once: [place => rows]. */
    public static function places(int $business_id, array $location_ids, ?int $vid = null, bool $all = false): array
    {
        $sums = [];
        foreach (self::parts($business_id, $vid) as $q) {
            foreach (DB::query()->fromSub($q, 'm')->whereIn('m.loc', $location_ids)->groupBy('m.loc', 'm.vid', 'm.kind')->selectRaw('m.loc, m.vid, m.kind, SUM(m.q) as q')->get() as $r) {
                $sums[$r->loc][$r->vid][$r->kind] = ($sums[$r->loc][$r->vid][$r->kind] ?? 0) + (float) $r->q;
            }
        }
        $out = [];
        foreach ($location_ids as $id) {
            $out[$id] = self::rows($business_id, (int) $id, $vid, $all, $sums[$id] ?? []);
        }

        return $out;
    }

    private static function rows(int $business_id, int $location_id, ?int $vid, bool $all, array $sums): array
    {
        $rows = DB::table('variation_location_details as d')->join('variations as v', 'v.id', '=', 'd.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('product_variations as pv', 'pv.id', '=', 'v.product_variation_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $business_id)->where('p.enable_stock', 1)->where('d.location_id', $location_id)->whereNull('v.deleted_at')
            ->when($vid, fn ($q) => $q->where('v.id', $vid))
            ->groupBy('v.id', 'p.id', 'p.name', 'p.type', 'p.sku', 'v.sub_sku', 'pv.name', 'v.name', 'u.short_name')->orderBy('p.name')
            ->selectRaw('v.id as variation_id, p.id as product_id, p.name as product, p.type, p.sku, v.sub_sku, pv.name as pv, v.name as v, u.short_name as unit, SUM(d.qty_available) as stock')->get();
        $left = self::bought($business_id, $location_id, $vid);
        $paper = self::paper($business_id, $location_id, $vid);
        $out = [];
        foreach ($rows as $r) {
            $s = $sums[$r->variation_id] ?? [];
            $right = round(array_sum($s), 4);
            if (! $all && abs($right - (float) $r->stock) < self::TINY) {
                continue;
            }
            $out[] = ['variation_id' => (int) $r->variation_id, 'product_id' => (int) $r->product_id,
                'name' => $r->type === 'variable' ? trim($r->product.' - '.$r->pv.' - '.$r->v) : $r->product, 'sku' => $r->type === 'variable' ? $r->sub_sku : $r->sku,
                'unit' => (string) $r->unit, 'sums' => $s, 'right' => $right, 'stock' => (float) $r->stock,
                'left' => $left[$r->variation_id] ?? 0.0, 'paper' => $paper[$r->variation_id] ?? 0.0,
                'say' => self::say((float) $r->stock, $right, $left[$r->variation_id] ?? 0.0, $paper[$r->variation_id] ?? 0.0), ];
        }

        return $out;
    }

    // ------------------------------------------------------------------ putting a quantity right

    /**
     * Why a quantity cannot be put right now, or null: a stock count of this product is going on there. The count compares
     * the shelf with the quantity kept; changing that quantity in between would put its result wrong.
     */
    public static function blocked(int $location_id, ?int $vid = null): ?string
    {
        $on = DB::table('inventory_count_sessions as s')->where('s.location_id', $location_id)->whereIn('s.status', ['draft', 'pending_approval'])
            ->when($vid, fn ($q) => $q->whereExists(fn ($w) => $w->from('inventory_count_session_lines as l')->whereColumn('l.session_id', 's.id')->where('l.variation_id', $vid)->selectRaw('1')))
            ->exists();

        return $on ? __('stockbook.counting') : null;
    }

    /**
     * Sets the quantity kept for a product at a place to what its movements add up to, and writes it in the activity log.
     * Returns [before, after], or null when there was nothing to put right: it matches, its purchases agree with it (the
     * mistake is then in the history), or the product is not of this business.
     */
    public static function correct(int $business_id, int $vid, int $location_id): ?array
    {
        $v = Variation::whereHas('product', fn ($q) => $q->where('business_id', $business_id)->where('enable_stock', 1))->find($vid);
        $place = DB::table('business_locations')->where('business_id', $business_id)->where('id', $location_id)->value('name');
        if (! $v || $place === null) {
            return null;
        }

        return DB::transaction(function () use ($business_id, $v, $location_id, $place) {
            $kept = VariationLocationDetails::where('variation_id', $v->id)->where('location_id', $location_id)->orderBy('id')->lockForUpdate()->get();
            $before = round((float) $kept->sum('qty_available'), 4);
            $right = self::sum($business_id, (int) $v->id, $location_id);
            $say = self::say($before, $right, self::bought($business_id, $location_id, (int) $v->id)[$v->id] ?? 0.0, self::paper($business_id, $location_id, (int) $v->id)[$v->id] ?? 0.0);
            if ($say === 'kept' || ($say === 'same' && $kept->count() < 2)) {
                return null;
            }
            if ($kept->isEmpty()) {
                VariationLocationDetails::create(['product_id' => $v->product_id, 'product_variation_id' => $v->product_variation_id, 'variation_id' => $v->id,
                    'location_id' => $location_id, 'qty_available' => $right, ]);
            } else {
                $kept->first()->update(['qty_available' => $right]);
                VariationLocationDetails::whereIn('id', $kept->slice(1)->pluck('id'))->delete(); // one line per product and place
            }
            if (abs($right - $before) >= self::TINY) {
                $product = Product::find($v->product_id);
                $u = new Util();
                AuditLog::write($product, 'stock_corrected', __('stockbook.log', ['place' => $place, 'was' => $u->num_f($before, false, null, true), 'now' => $u->num_f($right, false, null, true)]),
                    ['name' => $product->name, 'sku' => $v->sub_sku ?: $product->sku, 'location_id' => $location_id, 'was' => $before, 'now' => $right], $business_id);
            }

            StockLinks::agree($business_id, $location_id, (int) $v->product_id, (int) $v->id);

            return [$before, $right];
        });
    }
}
