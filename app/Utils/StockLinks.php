<?php

namespace App\Utils;

use App\Exceptions\PurchaseSellMismatch;
use App\Product;
use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines as Link;
use App\Variation;
use App\VariationLocationDetails;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the links between what went out (sales, transfers, goods for a department, adjustments) and the purchases
 * it was taken from.
 *
 * Stock is kept twice: the quantity shown for a product at a place, and what is left of what was bought there. A sale
 * lowers both. They must always say the same:
 *
 *      quantity shown = left on the purchases - sold before it was bought (links to purchase 0)
 *
 * When the first is higher than the second, the product is on the shelf and cannot be sold. Every document that
 * moves stock therefore goes through here: goods are taken from purchases of the place they really left (take), given
 * back exactly as they were taken (release, giveBack), and when a purchase is changed after some of it was sold, what
 * was sold is taken from other purchases of the place where it was sold (afterPurchase).
 *
 * An older difference is not allowed to stop a sale either: see mend().
 */
class StockLinks
{
    /** Smaller than this is rounding: quantities are kept with four decimals. */
    const TINY = 0.001;

    /** The references of opening stock written on paper only, to give a sale something to be taken from. No goods came in. */
    const PAPER = ['SD-FIX-%', 'OS-FIX-%'];

    /** The purchase lines sent to another place by the edit going on: [line => place before]. */
    private static array $moved = [];

    /** The sold lines changed by the edit going on, and what each one was: [line => quantity before]. */
    private static array $was = [];

    private static function r($q): float
    {
        return round((float) $q, 4);
    }

    /** The column of a purchase line that a link fills. */
    private static function column($link): string
    {
        if (! empty($link->stock_adjustment_line_id)) {
            return 'quantity_adjusted';
        }
        $made = DB::table('transaction_sell_lines as sl')->join('transactions as t', 't.id', '=', 'sl.transaction_id')->where('sl.id', $link->sell_line_id)
            ->where('t.type', 'production_sell')->exists();

        return $made ? 'mfg_quantity_used' : 'quantity_sold';
    }

    /** What is really out through a link: what it took, less what the customer brought back. */
    private static function net($link): float
    {
        return self::r($link->quantity - ($link->qty_returned ?? 0));
    }

    private static function add(int $purchase_line_id, string $column, float $q): void
    {
        if ($purchase_line_id && $q != 0.0) {
            PurchaseLine::where('id', $purchase_line_id)->increment($column, $q);
        }
    }

    /**
     * Begins the database transaction of a document that moves stock. All its products are locked first, always in the same
     * order: two people who handle the same products at the same moment follow one another, neither is turned away. (The
     * products themselves, not their stock: a product new at a place has no stock line to lock yet.)
     * $lines: the lines sent by the screen (any array with variation_id in it); $docs: the documents being changed or deleted.
     */
    public static function begin(array $lines = [], array $docs = []): void
    {
        $ids = [];
        array_walk_recursive($lines, function ($v, $k) use (&$ids) {
            if ($k === 'variation_id' && (int) $v > 0) {
                $ids[(int) $v] = true;
            }
        });
        if ($docs = array_filter(array_map('intval', $docs))) {
            $all = DB::table('transactions')->whereIn('id', $docs)->orWhereIn('transfer_parent_id', $docs)->orWhereIn('return_parent_id', $docs)->get(['id', 'transfer_parent_id', 'return_parent_id'])
                ->flatMap(fn ($t) => [$t->id, $t->transfer_parent_id, $t->return_parent_id])->filter()->unique()->all();
            foreach (['transaction_sell_lines', 'purchase_lines', 'stock_adjustment_lines'] as $table) {
                foreach (DB::table($table)->whereIn('transaction_id', $all)->distinct()->pluck('variation_id') as $v) {
                    $ids[(int) $v] = true;
                }
            }
        }
        ksort($ids);

        DB::beginTransaction();
        foreach (array_keys($ids) as $v) {
            DB::table('variations')->where('id', $v)->lockForUpdate()->value('id');
        }
    }

    // ------------------------------------------------------------------ taking and giving back

    /**
     * Takes a quantity of a product from the purchases of a place, oldest first (newest first with 'lifo'). Each purchase
     * line is read again and locked just before, so that two sales at the same moment never take the same goods.
     * $o: column (quantity_sold), order, line (that purchase line only), good_after (leaves out what expires by that day),
     * now (sees the purchases others have saved since this one began).
     * Returns [[[purchase line, quantity], ...], what could not be found].
     */
    public static function take(int $business_id, int $location_id, int $product_id, int $variation_id, float $q, array $o = []): array
    {
        $used = 'pl.quantity_sold + pl.quantity_adjusted + pl.quantity_returned + COALESCE(pl.mfg_quantity_used, 0)';
        $lines = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $business_id)->where('t.status', 'received')->whereIn('t.type', StockBook::IN)
            ->whereRaw(StockBook::BOUGHT_AT.' = ?', [$location_id])
            ->where('pl.product_id', $product_id)->where('pl.variation_id', $variation_id)->whereRaw("($used) < pl.quantity")
            ->when($o['line'] ?? null, fn ($w, $line) => $w->where('pl.id', $line))
            ->when($o['good_after'] ?? null, fn ($w, $day) => $w->where(fn ($x) => $x->whereNull('pl.exp_date')->orWhere('pl.exp_date', '>', $day)))
            ->when(! empty($o['now']), fn ($w) => $w->sharedLock())
            ->orderBy('t.transaction_date', ($o['order'] ?? null) === 'lifo' ? 'desc' : 'asc')->orderBy('pl.id')->pluck('pl.id');

        $q = self::r($q);
        $took = [];
        foreach ($lines as $id) {
            if ($q < self::TINY) {
                break;
            }
            $pl = PurchaseLine::whereKey($id)->lockForUpdate()->first(['id', 'quantity', 'quantity_sold', 'quantity_adjusted', 'quantity_returned', 'mfg_quantity_used']);
            $n = $pl ? min($q, self::r($pl->quantity - $pl->quantity_sold - $pl->quantity_adjusted - $pl->quantity_returned - $pl->mfg_quantity_used)) : 0;
            if ($n <= 0) {
                continue;
            }
            self::add($id, $o['column'] ?? 'quantity_sold', $n);
            $took[] = [(int) $id, $n];
            $q = self::r($q - $n);
        }

        return [$took, $q < self::TINY ? 0.0 : $q];
    }

    /** Writes the links of a line: $took as take() gives it, $kind sell_line_id or stock_adjustment_line_id. */
    private static function write(string $kind, int $line_id, array $took): void
    {
        $now = Carbon::now();
        Link::insert(array_map(fn ($x) => [$kind => $line_id, 'purchase_line_id' => $x[0], 'quantity' => $x[1], 'created_at' => $now, 'updated_at' => $now], $took));
    }

    /**
     * Takes sold (or given, sent, adjusted) lines from the purchases of the place each one left. The quantity shown was
     * lowered before, for all the lines. $lines: id, product_id, variation_id, quantity, and location_id or lot_no_line_id
     * when they have one. $o: kind (purchase, stock_adjustment, production_purchase), good_after, line, say (the message
     * when there is not enough: a function of the product's name, the place's name and the quantity missing).
     */
    public static function link(array $business, iterable $lines, array $o = []): void
    {
        $kind = $o['kind'] ?? 'purchase';
        $settings = is_array($business['pos_settings'] ?? null) ? $business['pos_settings'] : (json_decode($business['pos_settings'] ?? '', true) ?: []);
        $key = $kind === 'stock_adjustment' ? 'stock_adjustment_line_id' : 'sell_line_id';
        $column = ['stock_adjustment' => 'quantity_adjusted', 'production_purchase' => 'mfg_quantity_used'][$kind] ?? 'quantity_sold';

        foreach ($lines as $line) {
            $product = Product::find($line->product_id);
            if (empty($product) || $product->enable_stock != 1) {
                continue;
            }
            $loc = $kind === 'stock_adjustment' && empty($line->location_id) ? (int) $business['location_id'] : StockBook::lineAt($line, $business['location_id']);
            $only = ($o['line'] ?? null) ?: self::lotHere($line, $loc);
            $how = ['column' => $column, 'order' => $business['accounting_method'] ?? 'fifo', 'line' => $only, 'good_after' => empty($o['line']) ? ($o['good_after'] ?? null) : null];

            [$took, $rest] = self::take((int) $business['id'], $loc, (int) $line->product_id, (int) $line->variation_id, (float) $line->quantity, $how);
            foreach ([false, true] as $mend) { // short: a purchase saved a moment ago may cover it, or an old difference is put right
                if ($rest > 0 && (! $mend || (! $only && self::mend((int) $business['id'], $loc, (int) $line->product_id, (int) $line->variation_id, $rest) > 0))) {
                    [$more, $rest] = self::take((int) $business['id'], $loc, (int) $line->product_id, (int) $line->variation_id, $rest, $how + ['now' => true]);
                    $took = array_merge($took, $more);
                }
            }
            if ($rest > 0) {
                if (empty($settings['allow_overselling'])) {
                    self::refuse($product, $line, $loc, $rest, $o + ['lot' => $only]);
                }
                $took[] = [0, $rest]; // sold before it was bought: the next purchase settles it (settle)
            }
            if ($took) {
                self::write($key, (int) $line->id, $took);
            }
        }
    }

    /** The lot chosen for a sold line, if it is at the place the line is sold from (the place can be changed after the lot was chosen). */
    private static function lotHere($line, int $location_id): ?int
    {
        if (empty($line->lot_no_line_id)) {
            return null;
        }
        $here = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('pl.id', $line->lot_no_line_id)
            ->whereRaw(StockBook::BOUGHT_AT.' = ?', [$location_id])->exists();

        return $here ? (int) $line->lot_no_line_id : null;
    }

    private static function refuse(Product $product, $line, int $location_id, float $missing, array $o): void
    {
        $sku = DB::table('variations')->where('id', $line->variation_id)->value('sub_sku');
        $name = $product->name.($sku ? ' ('.$sku.')' : '');
        $place = (string) DB::table('business_locations')->where('id', $location_id)->value('name');
        $qty = trim((new Util())->num_f($missing, false, null, true).' '.optional($product->unit)->short_name);
        $why = 'stockbook.short';
        if (! empty($o['lot']) && empty($o['line'])) {
            $why = 'stockbook.short_lot'; // the batch chosen at the till; another one may have enough
        } elseif (! empty($o['good_after']) && DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $product->business_id)->where('t.status', 'received')
            ->whereIn('t.type', StockBook::IN)->whereRaw(StockBook::BOUGHT_AT.' = ?', [$location_id])->where('pl.variation_id', $line->variation_id)->where('pl.exp_date', '<=', $o['good_after'])
            ->whereRaw('pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - COALESCE(pl.mfg_quantity_used, 0) > ?', [self::TINY])->exists()) {
            $why = 'stockbook.short_expired';
        }
        $msg = isset($o['say']) ? $o['say']($name, $place, $qty) : __($why, ['product' => $name, 'place' => $place, 'qty' => $qty]);
        \Log::warning('Stock: '.$msg.' Line '.$line->id.', place '.$location_id);

        throw new PurchaseSellMismatch($msg);
    }

    /** Everything the given lines took goes back to its purchases, and their links go. $kind: sell_line_id or stock_adjustment_line_id. */
    public static function release(array $line_ids, string $kind = 'sell_line_id'): void
    {
        $links = $line_ids ? Link::whereIn($kind, $line_ids)->orderBy('purchase_line_id')->lockForUpdate()->get() : collect();
        $give = [];
        foreach ($links as $link) {
            $key = $link->purchase_line_id.'|'.self::column($link);
            $give[$key] = self::r(($give[$key] ?? 0) + self::net($link));
        }
        foreach ($give as $key => $q) {
            [$line, $column] = explode('|', $key);
            self::add((int) $line, $column, -$q);
        }
        foreach ($links->pluck('id')->chunk(500) as $ids) {
            Link::whereIn('id', $ids)->delete();
        }
    }

    /** An edit changes a sold line that was $q until now (its place stays the same). saleEdited() takes or gives back the difference. */
    public static function lineWas(int $sell_line_id, float $q): void
    {
        self::$was[$sell_line_id] = $q;
    }

    /**
     * A sale was edited and stays a sale: the lines $gone go back; every line there was takes, or gives back, what its
     * quantity changed by, as the quantity shown did; a line added, or sold from another place now, is taken whole.
     * Returns the lines still to be taken, with the quantity to take.
     */
    public static function saleEdited(int $sale_id, array $gone): array
    {
        self::release($gone);
        $take = [];
        foreach (\App\TransactionSellLine::where('transaction_id', $sale_id)->orderBy('id')->get() as $line) {
            $change = self::r($line->quantity - (self::$was[$line->id] ?? 0));
            if ($change >= self::TINY) {
                $more = clone $line; // never saved
                $more->quantity = $change;
                $take[] = $more;
            } elseif ($change <= -self::TINY) {
                self::giveBack($line->id, -$change);
            }
        }

        return $take;
    }

    /** The edit is over, or another one begins: nothing noted for an edit that was refused may count for the next one. */
    public static function forget(): void
    {
        self::$was = [];
        self::$moved = [];
    }

    /** A sold line is smaller now: that much goes back, what was sold before it was bought first, then the last taken. */
    public static function giveBack(int $sell_line_id, float $q): void
    {
        foreach (Link::where('sell_line_id', $sell_line_id)->orderByRaw('purchase_line_id = 0 DESC')->orderByDesc('id')->lockForUpdate()->get() as $link) {
            if ($q < self::TINY) {
                return;
            }
            $n = min($q, self::net($link));
            if ($n > 0) {
                self::shrink($link, $n);
                $q = self::r($q - $n);
            }
        }
    }

    /** Takes a quantity off a link, and gives it back to its purchase. */
    private static function shrink(Link $link, float $n): void
    {
        self::add((int) $link->purchase_line_id, self::column($link), -$n);
        $link->quantity = self::r($link->quantity - $n);
        $link->quantity < self::TINY ? $link->delete() : $link->save();
    }

    // ------------------------------------------------------------------ brought back by a customer

    /**
     * The customer brought back $now of a sold line in all, $before until now. The quantity shown was changed before.
     * More: the purchases it was taken from get it back. Less (the return is deleted or made smaller): it is taken again,
     * from the same purchase, or from another one when somebody else has bought those goods since.
     */
    public static function returned($sell_line, float $now, float $before, array $business): void
    {
        $q = self::r($now - $before);
        $links = Link::where('sell_line_id', $sell_line->id)->orderByRaw('purchase_line_id = 0 DESC')->orderBy('id')->lockForUpdate()->get();
        foreach ($links as $link) {
            if ($q >= self::TINY) {
                $n = min($q, self::net($link));
                if ($n <= 0) {
                    continue;
                }
                self::add((int) $link->purchase_line_id, self::column($link), -$n);
                $link->qty_returned = self::r($link->qty_returned + $n);
                $link->save();
                $q = self::r($q - $n);
            } elseif ($q <= -self::TINY && $link->qty_returned > 0) {
                $n = min(-$q, self::r($link->qty_returned));
                $pl = $link->purchase_line_id ? PurchaseLine::whereKey($link->purchase_line_id)->lockForUpdate()->first() : null;
                $room = $link->purchase_line_id ? ($pl ? max(0, self::r($pl->quantity - $pl->quantity_sold - $pl->quantity_adjusted - $pl->quantity_returned - $pl->mfg_quantity_used)) : 0) : $n;
                $same = min($n, $room);
                self::add((int) $link->purchase_line_id, self::column($link), $same);
                $link->qty_returned = self::r($link->qty_returned - $n);
                $link->quantity = self::r($link->quantity - ($n - $same)); // the rest is taken from another purchase, below
                $link->quantity < self::TINY ? $link->delete() : $link->save();
                $q = self::r($q + $same);
                // what was brought back and does not fit any more stays to be taken
            }
        }
        if ($q <= -self::TINY) {
            $line = (object) ['id' => $sell_line->id, 'product_id' => $sell_line->product_id, 'variation_id' => $sell_line->variation_id, 'quantity' => -$q,
                'location_id' => StockBook::lineAt($sell_line, $business['location_id']), ];
            self::link($business, [$line], ['say' => fn ($p, $l, $n) => __('stockbook.return_gone', ['product' => $p, 'place' => $l, 'qty' => $n])]);
        }
    }

    // ------------------------------------------------------------------ a purchase is changed after some of it was sold

    /** A purchase line goes to another place now: what was taken from it there is looked at by afterPurchase(). */
    public static function lineMoves(int $purchase_line_id, int $from): void
    {
        self::$moved[$purchase_line_id] = $from;
    }

    /** Takes $q (or everything) off the links of a purchase line, the last ones first. Adds what has to be taken elsewhere to $out. */
    private static function detach(int $purchase_line_id, ?float $q, array &$out): void
    {
        $links = Link::where('purchase_line_id', $purchase_line_id)->orderByDesc('id')->lockForUpdate()->get();
        foreach ($links as $link) {
            if ($q !== null && $q < self::TINY) {
                return;
            }
            $n = $q === null ? self::net($link) : min($q, self::net($link));
            $column = self::column($link);
            if ($n > 0) {
                $doc = $link->stock_adjustment_line_id
                    ? DB::table('stock_adjustment_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('l.id', $link->stock_adjustment_line_id)
                        ->selectRaw('l.product_id, l.variation_id, t.location_id as at')->first()
                    : DB::table('transaction_sell_lines as sl')->join('transactions as t', 't.id', '=', 'sl.transaction_id')->leftJoin('transaction_sell_lines as pa', 'pa.id', '=', 'sl.parent_sell_line_id')
                        ->where('sl.id', $link->sell_line_id)->selectRaw('sl.product_id, sl.variation_id, '.StockBook::SOLD_AT.' as at')->first();
                if ($doc) {
                    $kind = ['quantity_adjusted' => 'stock_adjustment', 'mfg_quantity_used' => 'production_purchase'][$column] ?? 'purchase';
                    $out[$kind][] = (object) ['id' => (int) ($link->stock_adjustment_line_id ?: $link->sell_line_id), 'product_id' => $doc->product_id, 'variation_id' => $doc->variation_id,
                        'quantity' => $n, 'location_id' => (int) $doc->at, ];
                }
            }
            $q = $q === null ? null : self::r($q - max(0, $n));
            if ($q === null) {
                self::add($purchase_line_id, $column, -$n);
                $link->delete();
            } elseif ($n > 0) {
                self::shrink($link, $n);
            }
        }
    }

    /**
     * A purchase (or opening stock) was changed, put back to a status without goods, or deleted, and the quantity shown
     * follows already. What was sold from a line that is gone, that went to another place, or that is smaller now than
     * what was taken from it, is taken from other purchases of the place where it was sold. When there are none, the change
     * is refused: those goods did leave, and nothing else says where they came from.
     */
    public static function afterPurchase(?string $before, Transaction $purchase, $deleted = null): void
    {
        $moved = self::$moved;
        self::$moved = [];
        if ($before !== 'received') {
            return;
        }
        $out = [];
        foreach ($deleted ?: [] as $line) {
            self::detach((int) $line->id, null, $out);
        }
        foreach (PurchaseLine::where('transaction_id', $purchase->id)->lockForUpdate()->get() as $line) {
            if ($purchase->status !== 'received' || isset($moved[$line->id])) {
                self::detach((int) $line->id, null, $out);
            } else {
                $over = self::r($line->quantity_sold + $line->quantity_adjusted + $line->quantity_returned + $line->mfg_quantity_used - $line->quantity);
                if ($over >= self::TINY) {
                    self::detach((int) $line->id, $over, $out);
                }
            }
        }
        if ($out) {
            $business = \App\Business::find($purchase->business_id)->toArray();
            $business['location_id'] = $purchase->location_id;
            foreach ($out as $kind => $lines) {
                self::link($business, $lines, ['kind' => $kind, 'say' => fn ($p, $l, $n) => __('stockbook.already_out', ['product' => $p, 'place' => $l, 'qty' => $n])]);
            }
        }
    }

    /** What was sold before it was bought is taken from these goods, now that they are here. */
    public static function settle(Transaction $purchase): void
    {
        if ($purchase->status !== 'received') {
            return;
        }
        $lines = PurchaseLine::where('transaction_id', $purchase->id)->get();
        $owed = $lines->isEmpty() ? [] : self::owed((int) $purchase->business_id, $lines->pluck('variation_id')->unique()->all());
        foreach ($owed ? $lines : [] as $line) {
            $at = (int) ($purchase->type !== 'purchase_transfer' && $line->location_id ? $line->location_id : $purchase->location_id);
            if (empty($owed[$line->variation_id][$at]) || ! Product::where('id', $line->product_id)->where('enable_stock', 1)->exists()) {
                continue;
            }
            foreach ($owed[$line->variation_id][$at] as $id => $x) {
                $link = Link::whereKey($id)->where('purchase_line_id', 0)->lockForUpdate()->first();
                $pl = PurchaseLine::whereKey($line->id)->lockForUpdate()->first();
                $left = self::r($pl->quantity - $pl->quantity_sold - $pl->quantity_adjusted - $pl->quantity_returned - $pl->mfg_quantity_used);
                if ($left < self::TINY) {
                    break;
                }
                $n = $link ? min($left, self::net($link)) : 0;
                if ($n <= 0) {
                    continue;
                }
                self::add((int) $line->id, self::column($link), $n);
                if (self::r($link->quantity - $n) < self::TINY) {
                    $link->purchase_line_id = $line->id;
                    $link->save();
                } else {
                    $link->quantity = self::r($link->quantity - $n);
                    $link->save();
                    self::write($link->stock_adjustment_line_id ? 'stock_adjustment_line_id' : 'sell_line_id', (int) ($link->stock_adjustment_line_id ?: $link->sell_line_id), [[(int) $line->id, $n]]);
                }
            }
        }
    }

    /** What was sold at a place before it was bought and is not settled yet, per product: [variation => quantity]. */
    public static function unsettled(int $business_id, int $location_id, ?int $variation_id = null): array
    {
        return array_filter(array_map(fn ($at) => self::r(array_sum($at[$location_id] ?? [])), self::owed($business_id, $variation_id ? [$variation_id] : null)));
    }

    /** What was sold before it was bought and is not settled yet, oldest first: [variation => [place => [link => quantity]]]. $variation_ids null: every product. */
    private static function owed(int $business_id, ?array $variation_ids, bool $now = false): array
    {
        $sold = DB::table('transaction_sell_lines_purchase_lines as m')->join('transaction_sell_lines as sl', 'sl.id', '=', 'm.sell_line_id')
            ->leftJoin('transaction_sell_lines as pa', 'pa.id', '=', 'sl.parent_sell_line_id')->join('transactions as t', 't.id', '=', 'sl.transaction_id')
            ->where('m.purchase_line_id', 0)->where('t.business_id', $business_id)->when($variation_ids !== null, fn ($q) => $q->whereIn('sl.variation_id', $variation_ids))
            ->when($now, fn ($q) => $q->sharedLock())->selectRaw('m.id, sl.variation_id as v, '.StockBook::SOLD_AT.' as at, m.quantity - m.qty_returned as q')->get();
        $adjusted = DB::table('transaction_sell_lines_purchase_lines as m')->join('stock_adjustment_lines as al', 'al.id', '=', 'm.stock_adjustment_line_id')->join('transactions as t', 't.id', '=', 'al.transaction_id')
            ->where('m.purchase_line_id', 0)->where('t.business_id', $business_id)->when($variation_ids !== null, fn ($q) => $q->whereIn('al.variation_id', $variation_ids))
            ->when($now, fn ($q) => $q->sharedLock())->selectRaw('m.id, al.variation_id as v, t.location_id as at, m.quantity - m.qty_returned as q')->get();
        $owed = [];
        foreach ($sold->concat($adjusted)->sortBy('id') as $x) {
            if ((float) $x->q > 0) {
                $owed[$x->v][$x->at][$x->id] = self::r($x->q);
            }
        }

        return $owed;
    }

    /** How much of a product was sold at a place before it was bought, and is not settled yet. */
    public static function oversold(int $business_id, int $location_id, int $variation_id, bool $now = false): float
    {
        return self::r(array_sum(self::owed($business_id, [$variation_id], $now)[$variation_id][$location_id] ?? []));
    }

    // ------------------------------------------------------------------ an older difference

    /** How much more the program shows at a place than its purchases can give (below 0: how much less), as it is this very moment. */
    public static function gap(int $business_id, int $location_id, int $variation_id): float
    {
        $shown = self::shown($location_id, $variation_id);
        $left = StockBook::left($business_id, $location_id, $variation_id, true)[$variation_id] ?? 0.0;

        return self::r($shown - $left + self::oversold($business_id, $location_id, $variation_id, true));
    }

    /** The quantity shown for a product at a place (read again, and locked: nobody changes it meanwhile). */
    private static function shown(int $location_id, int $variation_id): float
    {
        return self::r(VariationLocationDetails::where('variation_id', $variation_id)->where('location_id', $location_id)->lockForUpdate()->get()->sum('qty_available'));
    }

    /**
     * The purchases of a place are $missing short of a sale. When the program shows the product in stock there, the shelf
     * is not empty: the purchases lack something, from an old mistake. All of it is put right at once, and the sale goes
     * on. The quantity shown is never changed. Returns how much was put right: 0 when the product is really not there (or
     * has expired).
     *
     * The quantity shown was lowered by this sale already, and the purchases still have to give $missing.
     */
    public static function mend(int $business_id, int $location_id, int $product_id, int $variation_id, float $missing): float
    {
        $q = self::r(min(self::shown($location_id, $variation_id), self::gap($business_id, $location_id, $variation_id)) + $missing);

        return $q < self::TINY ? 0.0 : self::back($business_id, $location_id, $product_id, $variation_id, $q);
    }

    /**
     * Gives the purchases of a place $q more to sell from. First with what sales of another place took from them by
     * mistake, when that place has as much too many; then with a line of opening stock on paper, at the last price paid.
     */
    public static function back(int $business_id, int $location_id, int $product_id, int $variation_id, float $q, float $cost = 0): float
    {
        $done = 0.0;
        $rows = DB::table('transaction_sell_lines_purchase_lines as m')->join('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')->join('transactions as b', 'b.id', '=', 'pl.transaction_id')
            ->join('transaction_sell_lines as sl', 'sl.id', '=', 'm.sell_line_id')->leftJoin('transaction_sell_lines as pa', 'pa.id', '=', 'sl.parent_sell_line_id')->join('transactions as t', 't.id', '=', 'sl.transaction_id')
            ->where('pl.variation_id', $variation_id)->where('b.business_id', $business_id)->where('b.status', 'received')->whereIn('b.type', StockBook::IN)
            ->whereRaw(str_replace(['t.type', 't.location_id'], ['b.type', 'b.location_id'], StockBook::BOUGHT_AT).' = ?', [$location_id])
            ->whereRaw(StockBook::SOLD_AT.' <> ?', [$location_id])->where('t.status', 'final')->whereRaw('m.quantity - m.qty_returned > 0')
            ->orderBy('m.id')->selectRaw('m.id, '.StockBook::SOLD_AT.' as at')->get();
        $too_many = [];
        foreach ($rows as $row) {
            if ($q - $done < self::TINY) {
                break;
            }
            $at = (int) $row->at;
            $too_many[$at] ??= -self::gap($business_id, $at, $variation_id);
            $link = Link::whereKey($row->id)->lockForUpdate()->first();
            $n = min($link ? self::net($link) : 0, $too_many[$at], self::r($q - $done));
            if ($n < self::TINY) {
                continue;
            }
            $column = self::column($link);
            [$took, $rest] = self::take($business_id, $at, $product_id, $variation_id, $n, ['column' => $column]);
            $n = self::r($n - $rest);
            if ($n > 0) {
                self::write('sell_line_id', (int) $link->sell_line_id, $took);
                self::shrink($link, $n);
                $too_many[$at] = self::r($too_many[$at] - $n);
                $done = self::r($done + $n);
            }
        }
        $paper = self::r($q - $done);
        if ($paper >= self::TINY) {
            self::paper($business_id, $location_id, $product_id, $variation_id, $paper, $cost);
            $done = self::r($q);
        }
        if ($done > 0) {
            $u = new Util();
            $product = Product::find($product_id);
            AuditLog::write($product, 'stock_corrected', __('stockbook.mended', ['qty' => $u->num_f($done, false, null, true), 'place' => DB::table('business_locations')->where('id', $location_id)->value('name')]),
                ['name' => $product->name, 'sku' => $product->sku, 'location_id' => $location_id, 'purchases_short' => $done], $business_id);
        }

        return $done;
    }

    /**
     * The quantity shown was put right: its purchases follow. When they have less, they are put right too; when they have
     * more, what was written on paper to agree with the wrong quantity goes away again: what nobody bought first, then what
     * was sold from it, which is taken from goods that did come in.
     */
    public static function agree(int $business_id, int $location_id, int $product_id, int $variation_id): void
    {
        $gap = self::gap($business_id, $location_id, $variation_id);
        if ($gap >= self::TINY) {
            self::back($business_id, $location_id, $product_id, $variation_id, $gap);
        }
        $too_many = -$gap;
        if ($too_many < self::TINY) {
            return;
        }
        $papers = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $business_id)->where('t.type', 'opening_stock')->where('t.status', 'received')
            ->where(fn ($q) => $q->where('t.ref_no', 'like', self::PAPER[0])->orWhere('t.ref_no', 'like', self::PAPER[1]))
            ->whereRaw(StockBook::BOUGHT_AT.' = ?', [$location_id])->where('pl.variation_id', $variation_id)->orderByDesc('pl.id')->pluck('pl.id');
        foreach ($papers as $id) {
            $too_many = self::r($too_many - self::tear((int) $id, $too_many));
        }
        foreach ($papers as $id) {
            foreach ($too_many < self::TINY ? [] : Link::where('purchase_line_id', $id)->orderBy('id')->lockForUpdate()->get() as $link) {
                $n = min($too_many, self::net($link));
                if ($n < self::TINY) {
                    continue;
                }
                [$took, $rest] = self::take($business_id, $location_id, $product_id, $variation_id, $n, ['column' => self::column($link)]);
                if ($took) {
                    $n = self::r($n - $rest);
                    self::write($link->stock_adjustment_line_id ? 'stock_adjustment_line_id' : 'sell_line_id', (int) ($link->stock_adjustment_line_id ?: $link->sell_line_id), $took);
                    self::shrink($link, $n);
                    $too_many = self::r($too_many - self::tear((int) $id, $n));
                }
            }
        }
    }

    /** Takes up to $q off a line written on paper, as far as nothing was taken from it; the line and its document go when nothing is left of them. Returns how much. */
    private static function tear(int $id, float $q): float
    {
        $pl = PurchaseLine::whereKey($id)->lockForUpdate()->first();
        $n = $pl ? min($q, self::r($pl->quantity - $pl->quantity_sold - $pl->quantity_adjusted - $pl->quantity_returned - $pl->mfg_quantity_used)) : 0;
        if ($n < self::TINY) {
            return 0.0;
        }
        $doc = Transaction::find($pl->transaction_id);
        $doc->total_before_tax = self::r($doc->total_before_tax - $pl->purchase_price * $n);
        $doc->final_total = self::r($doc->final_total - $pl->purchase_price * $n);
        $doc->save();
        $pl->quantity = self::r($pl->quantity - $n);
        $pl->quantity < self::TINY && ! Link::where('purchase_line_id', $id)->exists() ? $pl->delete() : $pl->save();
        if (! PurchaseLine::where('transaction_id', $doc->id)->exists()) {
            $doc->delete();
        }

        return $n;
    }

    /** A line of opening stock with no goods behind it: one document per product, place and day. */
    private static function paper(int $business_id, int $location_id, int $product_id, int $variation_id, float $q, float $if_none): void
    {
        $cost = (float) DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $business_id)->where('pl.variation_id', $variation_id)
            ->where('t.status', 'received')->whereIn('t.type', StockBook::IN)->where('pl.purchase_price', '>', 0)
            ->orderByRaw(StockBook::BOUGHT_AT.' = ? DESC', [$location_id])->orderByDesc('t.transaction_date')->orderByDesc('pl.id')->value('pl.purchase_price')
            ?: ((float) Variation::where('id', $variation_id)->value('default_purchase_price') ?: $if_none);
        $doc = Transaction::firstOrCreate(
            ['business_id' => $business_id, 'location_id' => $location_id, 'type' => 'opening_stock', 'ref_no' => 'SD-FIX-'.$business_id.'-'.$location_id.'-'.$product_id.'-'.date('Ymd')],
            ['opening_stock_product_id' => $product_id, 'status' => 'received', 'transaction_date' => now(), 'total_before_tax' => 0, 'final_total' => 0, 'payment_status' => 'paid',
                'additional_notes' => __('stockbook.paper_note'), 'created_by' => auth()->id() ?: \App\Business::where('id', $business_id)->value('owner_id'), ]
        );
        $line = new PurchaseLine();
        $line->forceFill(['transaction_id' => $doc->id, 'product_id' => $product_id, 'variation_id' => $variation_id, 'location_id' => $location_id, 'quantity' => $q,
            'pp_without_discount' => $cost, 'purchase_price' => $cost, 'purchase_price_inc_tax' => $cost, 'item_tax' => 0, ])->save();
        $doc->total_before_tax = self::r($doc->total_before_tax + $cost * $q);
        $doc->final_total = self::r($doc->final_total + $cost * $q);
        $doc->save();
    }

    /** Leaves out (or keeps only) the opening stock written on paper, in a query on documents. */
    public static function real($query, string $ref = 'ref_no')
    {
        return $query->where(fn ($w) => $w->whereNull($ref)->orWhere(fn ($x) => $x->where($ref, 'not like', self::PAPER[0])->where($ref, 'not like', self::PAPER[1])));
    }
}
