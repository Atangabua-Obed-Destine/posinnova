<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: stock moving between the branches of one business, the way two shops really work.
 *
 *  - A branch SENDS from its own branch to ANY branch of the business (a manager kept to one branch could
 *    only choose his own branch as the destination, so only the owner could move stock).
 *  - "On the road": when the sender marks it in transit, the goods leave the sender's stock at once (they are
 *    on the truck and cannot be sold again there) and are not yet in the receiver's stock. Stored as the
 *    sending record 'final' (its stock and costs done) with the receiving record still 'in_transit'.
 *  - Only the RECEIVING branch (or someone who sees every branch) confirms what arrived; then the goods
 *    enter its stock. Before, the sender could mark it completed himself.
 *  - A branch can ASK another one for items: a pending transfer from the other branch to itself, marked
 *    sub_status 'branch_request'. The other branch sees it in the bubble and sends it (or says no).
 *
 * Older transfers keep their old meaning: 'in_transit' on both records = nothing moved yet, completed moves both.
 */
class BranchTransfers
{
    public const REQUEST = 'branch_request';

    /** Every active branch of the business, for "To" (and for "From" when asking). */
    public static function allBranches(int $business_id): array
    {
        return BusinessLocation::forDropdown($business_id, false, false, true, false)->toArray();
    }

    /** May this user act for this branch (send from it / receive into it)? */
    public static function mine($user, $location_id): bool
    {
        $p = $user->permitted_locations($user->business_id);

        return $p === 'all' || in_array((int) $location_id, array_map('intval', (array) $p), true);
    }

    /** True when the goods have left the sender and wait to be received. */
    public static function onTheRoad(Transaction $sell, ?Transaction $purchase): bool
    {
        return $sell->status === 'final' && $purchase && $purchase->status === 'in_transit';
    }

    public static function isRequest(Transaction $sell): bool
    {
        return $sell->sub_status === self::REQUEST;
    }

    /** One word for the list: requested | pending | on_road | in_transit (old) | received. */
    public static function state(Transaction $sell, ?Transaction $purchase): string
    {
        if (self::onTheRoad($sell, $purchase)) {
            return 'on_road';
        }
        if ($sell->status === 'final') {
            return 'received';
        }
        if ($sell->status === 'pending' && self::isRequest($sell)) {
            return 'requested';
        }

        return $sell->status === 'in_transit' ? 'in_transit' : 'pending';
    }

    /**
     * The receiving record holds what was sent, product by product: a transfer edited before it was sent could have lost
     * a line there, and the branch would then have more in stock than it can sell. Nothing was received yet.
     */
    private static function level(Transaction $sell, Transaction $purchase): void
    {
        $sent = $sell->sell_lines()->get()->groupBy('variation_id');
        $there = $purchase->purchase_lines()->get()->groupBy('variation_id');
        foreach ($there as $v => $lines) {
            $over = round($lines->sum('quantity') - (isset($sent[$v]) ? $sent[$v]->sum('quantity') : 0), 4);
            foreach ($lines->reverse() as $l) {
                if ($over < StockLinks::TINY) {
                    break;
                }
                $n = min($over, (float) $l->quantity);
                $over = round($over - $n, 4);
                $n < (float) $l->quantity ? $l->update(['quantity' => $l->quantity - $n]) : $l->delete();
            }
        }
        foreach ($sent as $v => $lines) {
            $short = round($lines->sum('quantity') - (isset($there[$v]) ? $there[$v]->sum('quantity') : 0), 4);
            if ($short >= StockLinks::TINY) {
                $l = isset($there[$v]) ? $there[$v]->first() : null;
                $l ? $l->update(['quantity' => $l->quantity + $short]) : $purchase->purchase_lines()->create(['product_id' => $lines->first()->product_id, 'variation_id' => $v,
                    'quantity' => $short, 'purchase_price' => $lines->first()->unit_price, 'purchase_price_inc_tax' => $lines->first()->unit_price, 'item_tax' => 0, 'tax_id' => null, ]);
            }
        }
        $purchase->unsetRelation('purchase_lines');
        $sell->unsetRelation('sell_lines');
    }

    /** Sent and received at the same moment: out of one branch, into the other. */
    public static function move(Transaction $sell, Transaction $purchase, ProductUtil $pu, TransactionUtil $tu, array $business): void
    {
        self::level($sell, $purchase);
        foreach ($sell->sell_lines as $line) {
            $pu->updateProductQuantity($sell->location_id, $line->product_id, $line->variation_id, 0, $line->quantity, null, false);
            $pu->updateProductQuantity($purchase->location_id, $line->product_id, $line->variation_id, $line->quantity, 0, null, false);
        }
        $purchase->status = 'received'; // before the next line, which passes over a purchase that has not arrived
        $pu->adjustStockOverSelling($purchase);
        self::sellHere($purchase);
        $tu->mapPurchaseSell(['location_id' => $sell->location_id] + $business, $sell->sell_lines, 'purchase');
    }

    /**
     * The goods leave the sending branch: its stock goes down and the cost is taken from its purchases (as a
     * sale would). The receiving record waits 'in_transit'.
     */
    public static function dispatch(Transaction $sell, Transaction $purchase, ProductUtil $pu, TransactionUtil $tu, array $business): void
    {
        self::level($sell, $purchase);
        $sell->load(['sell_lines', 'sell_lines.product']);
        foreach ($sell->sell_lines as $line) {
            if ($line->product && $line->product->enable_stock) {
                $pu->decreaseProductQuantity($line->product_id, $line->variation_id, $sell->location_id, $line->quantity);
            }
        }
        $tu->mapPurchaseSell($business + ['location_id' => $sell->location_id], $sell->sell_lines, 'purchase');
        $sell->status = 'final';
        $sell->sub_status = null;
        $sell->save();
        $purchase->status = 'in_transit';
        $purchase->save();
    }

    /** The receiving branch confirms: the goods enter its stock. A note (something missing, damaged) is kept. */
    public static function receive(Transaction $sell, Transaction $purchase, ProductUtil $pu, ?string $note = null, $user = null): void
    {
        self::level($sell, $purchase); // one that was on the road already
        $sell->load(['sell_lines', 'sell_lines.product']);
        foreach ($sell->sell_lines as $line) {
            if ($line->product && $line->product->enable_stock) {
                $pu->updateProductQuantity($purchase->location_id, $line->product_id, $line->variation_id, $line->quantity, 0, null, false);
            }
        }
        $purchase->status = 'received'; // before the next line, which passes over a purchase that has not arrived
        $pu->adjustStockOverSelling($purchase);
        self::sellHere($purchase);
        $note = trim((string) $note);
        $stamp = __('branchx.received_by', ['name' => optional($user)->user_full_name ?? optional($user)->first_name ?? '', 'when' => now()->format('d/m/Y H:i')]);
        $purchase->additional_notes = trim(($purchase->additional_notes ? $purchase->additional_notes."\n" : '').$stamp.($note !== '' ? ': '.$note : ''));
        $purchase->save();
        if ($note !== '') {
            $sell->additional_notes = trim(($sell->additional_notes ? $sell->additional_notes."\n" : '').$stamp.': '.$note);
            $sell->save();
        }
    }

    /**
     * Goods that arrive at a branch can be sold there: their products are added to the branch's products (a product
     * made at one branch was "not sold" at the other, so its till did not find what it had just received).
     */
    public static function sellHere(Transaction $purchase): void
    {
        $loc = (int) $purchase->location_id;
        DB::statement('INSERT INTO product_locations (product_id, location_id)
            SELECT DISTINCT pl.product_id, ? FROM purchase_lines pl WHERE pl.transaction_id = ?
              AND NOT EXISTS (SELECT 1 FROM product_locations x WHERE x.product_id = pl.product_id AND x.location_id = ?)', [$loc, (int) $purchase->id, $loc]);
    }

    /**
     * For the bubble: what this user's branches must receive, and what other branches ask of them.
     * Only people who may change transfers. [['kind' => 'receive'|'asked', 'rows' => …]]
     */
    public static function waitingFor($user, int $business_id): array
    {
        if (! $user || ! $user->can('stock_transfer.update') || self::branchCount($business_id) < 2) {
            return [];
        }
        $p = $user->permitted_locations($user->business_id);
        $mineQ = fn ($q, $col) => $p === 'all' ? $q : $q->whereIn($col, (array) $p);

        $receive = $mineQ(DB::table('transactions as s')
            ->join('transactions as r', function ($j) {
                $j->on('r.transfer_parent_id', '=', 's.id')->where('r.type', 'purchase_transfer');
            })
            ->join('business_locations as lf', 'lf.id', '=', 's.location_id')
            ->join('business_locations as lt', 'lt.id', '=', 'r.location_id')
            ->where('s.business_id', $business_id)->where('s.type', 'sell_transfer')
            ->where('s.status', 'final')->where('r.status', 'in_transit'), 'r.location_id')
            ->select('s.id', 's.ref_no', 's.transaction_date', 'lf.name as from_name', 'lt.name as to_name')
            ->orderBy('s.transaction_date')->limit(20)->get();

        $asked = $mineQ(DB::table('transactions as s')
            ->join('transactions as r', function ($j) {
                $j->on('r.transfer_parent_id', '=', 's.id')->where('r.type', 'purchase_transfer');
            })
            ->join('business_locations as lf', 'lf.id', '=', 's.location_id')
            ->join('business_locations as lt', 'lt.id', '=', 'r.location_id')
            ->where('s.business_id', $business_id)->where('s.type', 'sell_transfer')
            ->where('s.status', 'pending')->where('s.sub_status', self::REQUEST), 's.location_id')
            ->select('s.id', 's.ref_no', 's.transaction_date', 'lf.name as from_name', 'lt.name as to_name')
            ->orderBy('s.transaction_date')->limit(20)->get();

        // someone who sees every branch is told only once per transfer, not as sender AND receiver
        return ['receive' => $receive, 'asked' => $asked];
    }

    public static function branchCount(int $business_id): int
    {
        static $n = [];

        return $n[$business_id] ??= (int) BusinessLocation::where('business_id', $business_id)->where('is_active', 1)->count();
    }

    /** What each transfer holds, in a few words ("2 × Canapé Gris, 1 × Table"), for the bubble. */
    public static function summary(int $sell_id): string
    {
        $lines = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->where('l.transaction_id', $sell_id)
            ->select('p.name', 'p.type', 'v.name as vname', 'l.quantity')->limit(4)->get();
        $out = [];
        foreach ($lines as $l) {
            $out[] = rtrim(rtrim(number_format((float) $l->quantity, 2, '.', ''), '0'), '.').' × '.$l->name.($l->type === 'variable' && $l->vname ? ' '.$l->vname : '');
        }

        return implode(', ', $out);
    }

    public static function bubbleOn($user, $business_id): bool
    {
        try {
            return $user && $user->can('stock_transfer.update') && self::branchCount((int) $business_id) >= 2;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function bubble($user, $business_id): array
    {
        $w = self::waitingFor($user, (int) $business_id);
        $items = [];
        foreach ($w['receive'] ?? [] as $t) {
            $items[] = ['key' => 'brr'.$t->id, 'kind' => 'branch_receive', 'group' => 'now', 'id' => $t->id, 'icon' => 'fa-truck', 'color' => '#0e7490',
                'title' => __('branchx.bub_receive', ['from' => $t->from_name]), 'sub' => $t->ref_no.' · '.self::summary($t->id),
                'action' => 'link', 'label' => __('branchx.bub_open'), 'url' => url('stock-transfers?receive='.$t->id), 'peek' => __('branchx.bub_peek_receive')];
        }
        foreach ($w['asked'] ?? [] as $t) {
            $items[] = ['key' => 'bra'.$t->id, 'kind' => 'branch_asked', 'group' => 'now', 'id' => $t->id, 'icon' => 'fa-hand-paper', 'color' => '#b54708',
                'title' => __('branchx.bub_asked', ['to' => $t->to_name]), 'sub' => $t->ref_no.' · '.self::summary($t->id),
                'action' => 'link', 'label' => __('branchx.bub_open'), 'url' => url('stock-transfers/'.$t->id.'/edit'), 'peek' => __('branchx.bub_peek_asked')];
        }

        return $items;
    }

    /**
     * What the other branches hold of these products, quantities only, for the till's search: a seller kept to
     * one branch can say "Douala has it, we can bring it". [variation_id => [['name' => , 'qty' => ], …]]
     */
    public static function elsewhere(int $business_id, $here, array $variation_ids): array
    {
        if (! $variation_ids || self::branchCount($business_id) < 2) {
            return [];
        }
        $rows = DB::table('variation_location_details as d')->join('business_locations as l', 'l.id', '=', 'd.location_id')
            ->where('l.business_id', $business_id)->where('l.is_active', 1)
            ->when($here, fn ($q) => $q->where('d.location_id', '!=', (int) $here))
            ->whereIn('d.variation_id', $variation_ids)->where('d.qty_available', '>', 0)
            ->select('d.variation_id', 'l.name', 'd.qty_available')->orderByDesc('d.qty_available')->get();
        $out = [];
        foreach ($rows as $r) {
            $out[$r->variation_id][] = ['name' => $r->name, 'qty' => (float) $r->qty_available];
        }

        return $out;
    }
}
