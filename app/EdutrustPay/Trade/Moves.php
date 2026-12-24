<?php

namespace App\EdutrustPay\Trade;

use App\Business;
use App\BusinessLocation;
use App\EdutrustPay\Models\Outbox;
use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\Models\SisterMove;
use App\EdutrustPay\OutboxService;
use App\EdutrustPay\Settings;
use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines;
use App\User;
use App\Utils\BranchTransfers;
use App\Utils\ProductAssistant;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Goods moving between two shops of one owner that each have their OWN install (App\Utils\BranchTransfers is the same thing
 * between two branches of one install). The group console only passes the message on; each shop changes its own stock:
 *
 *   send     the goods leave this shop's stock at once, with their real cost (they are on the truck)
 *   receive  the sister shop counts what arrived; that, and no more, enters its stock, at the cost it had here
 *   ask      no stock moves; the sister shop sends (all or a part), or says no with a reason
 *   short    what was sent and did not arrive stays a loss of the shop that sent it
 *
 * Products are matched by their code (SKU), which the owner keeps the same in every shop. A shop's work never waits for the
 * Internet: what was done is told to the console when it answers. Only taking back goods already announced needs its answer,
 * because the other shop may be receiving them at that very moment.
 */
class Moves
{
    public const SUB_TYPE = 'sister';

    public function __construct(private ProductUtil $pu, private TransactionUtil $tu)
    {
    }

    // ------------------------------------------------------------------ who, and with whom

    /** The sister shops this shop knows: [ref => [ref, name, as_of]]. Empty: the feature is not there. */
    public static function sisters(int $bid): array
    {
        static $memo = [];
        if (app()->runningInConsole() || ! array_key_exists($bid, $memo)) {
            $s = Setting::where('business_id', $bid)->where('enabled', 1)->where('group_state', 'on')->first();
            $memo[$bid] = $s ? collect((array) $s->sisters)->keyBy('ref')->all() : [];
        }

        return $memo[$bid];
    }

    /** Sister shops, or movements still open with one. */
    public static function on(int $bid): bool
    {
        try {
            return self::sisters($bid) !== [] || SisterMove::where('business_id', $bid)->whereIn('state', ['asked', 'sent'])->exists();
        } catch (\Throwable $e) {
            return false; // the update is on its way (tables not there yet)
        }
    }

    // ------------------------------------------------------------------ what this shop does

    /** Goods leave for a sister shop. @param array<int, float> $qty by variation id */
    public function send(int $bid, User $user, int $location, string $ref, array $qty, ?string $note = null): SisterMove
    {
        $sister = $this->sister($bid, $ref);
        $this->place($bid, $user, $location);

        return DB::transaction(function () use ($bid, $user, $location, $sister, $qty, $note) {
            $move = new SisterMove(['business_id' => $bid, 'uuid' => (string) Str::uuid(), 'kind' => 'send', 'direction' => 'out', 'state' => 'sent',
                'sister_ref' => $sister['ref'], 'sister_name' => $sister['name'], 'location_id' => $location, 'lines' => [], 'created_by' => $user->id]);
            $this->stockOut($move, $user, $this->own($bid, array_keys($qty)), $qty, $note);

            return $this->say($move, $user, $note);
        });
    }

    /** Asking a sister shop for goods. @param list<array{sku: string, name?: string, qty: float}> $items */
    public function ask(int $bid, User $user, int $location, string $ref, array $items, ?string $note = null): SisterMove
    {
        $sister = $this->sister($bid, $ref);
        $this->place($bid, $user, $location);
        $theirs = DB::table('sister_stock')->where('business_id', $bid)->where('ref', $sister['ref'])->whereIn('sku', array_column($items, 'sku'))->get()->keyBy(fn ($r) => strtolower($r->sku));
        $lines = [];
        foreach ($items as $i) {
            $sku = (string) $i['sku'];
            $q = round((float) $i['qty'], 3);
            if ($q <= 0 || ! preg_match(Doc::SKU, $sku)) {
                continue;
            }
            $mine = $this->bySku($bid, $sku);
            $lines[strtolower($sku)] = ['sku' => $sku, 'name' => ($theirs[strtolower($sku)]->name ?? null) ?: ($mine ? TradeFigures::name($mine) : ($i['name'] ?? $sku)), 'qty' => Doc::qty($q)];
        }
        if (! $lines) {
            throw new MoveRefused(__('shopmoves.e_nothing'));
        }

        return DB::transaction(fn () => $this->say(new SisterMove(['business_id' => $bid, 'uuid' => (string) Str::uuid(), 'kind' => 'ask', 'direction' => 'in', 'state' => 'asked',
            'sister_ref' => $sister['ref'], 'sister_name' => $sister['name'], 'location_id' => $location, 'lines' => array_values($lines), 'created_by' => $user->id]), $user, $note));
    }

    /** A sister shop asked: the goods go, all or a part. @param array<string, float> $qty by SKU */
    public function answer(SisterMove $move, User $user, int $location, array $qty, ?string $note = null): SisterMove
    {
        $this->place($move->business_id, $user, $location);

        return DB::transaction(function () use ($move, $user, $location, $qty, $note) {
            $move = $this->fresh($move, 'out', 'asked');
            $take = [];
            $rows = [];
            foreach ($move->lines as $l) {
                $q = round((float) ($qty[$l['sku']] ?? 0), 3);
                if ($q <= 0) {
                    continue;
                }
                $mine = $this->bySku($move->business_id, $l['sku']);
                if (! $mine) {
                    throw new MoveRefused(__('shopmoves.e_unknown_here', ['item' => $l['name'], 'sku' => $l['sku']]));
                }
                $rows[$mine->id] = $mine;
                $take[$mine->id] = $q;
            }
            $move->state = 'sent';
            $move->location_id = $location;
            $this->stockOut($move, $user, $rows, $take, $note);

            return $this->say($move, $user, $note);
        });
    }

    /** A sister shop asked: no, and why. */
    public function refuse(SisterMove $move, User $user, string $why): SisterMove
    {
        if (trim($why) === '') {
            throw new MoveRefused(__('shopmoves.e_why'));
        }

        return DB::transaction(function () use ($move, $user, $why) {
            $move = $this->fresh($move, 'out', 'asked');
            $move->state = 'refused';

            return $this->say($move, $user, $why);
        });
    }

    /**
     * What really arrived.
     *
     * @param  array<string, float>  $got  by SKU
     * @param  array<string, mixed>  $prices  selling prices, by SKU, of the products this shop does not have yet
     * @param  string[]  $same  codes the person confirmed although the product has another name here
     */
    public function receive(SisterMove $move, User $user, int $location, array $got, ?string $note = null, array $prices = [], array $same = []): SisterMove
    {
        $this->place($move->business_id, $user, $location);

        return DB::transaction(function () use ($move, $user, $location, $got, $note, $prices, $same) {
            $move = $this->fresh($move, 'in', 'sent');
            $bid = $move->business_id;
            $lines = $move->lines;
            $in = [];
            $short = false;
            foreach ($lines as &$l) {
                $n = $got[$l['sku']] ?? null;
                if (! is_numeric($n) || $n < 0) {
                    throw new MoveRefused(__('shopmoves.e_count', ['item' => $l['name']]));
                }
                $q = round((float) $n, 3);
                if ($q > (float) $l['qty'] + 0.0005) {
                    throw new MoveRefused(__('shopmoves.e_more_than_sent', ['item' => $l['name'], 'n' => Doc::qty($l['qty'])]));
                }
                $l['received_qty'] = Doc::qty($q);
                $short = $short || $q < (float) $l['qty'] - 0.0005;
                if ($q <= 0) {
                    continue;
                }
                $mine = $this->bySku($bid, $l['sku']);
                if ($mine && ! $mine->enable_stock) {
                    throw new MoveRefused(__('shopmoves.e_not_stocked', ['item' => TradeFigures::name($mine)]));
                }
                if ($mine && ! self::sameName($l['name'], TradeFigures::name($mine)) && ! in_array($l['sku'], $same, true)) {
                    throw new MoveRefused(__('shopmoves.e_other_name', ['sku' => $l['sku'], 'theirs' => $l['name'], 'mine' => TradeFigures::name($mine)]));
                }
                $mine = $mine ?: $this->newProduct($bid, $user, $l, $prices[$l['sku']] ?? $l['price'] ?? null);
                $cost = (float) ($l['cost'] ?? $mine->dpp_inc_tax);
                $in[] = ['product_id' => $mine->product_id, 'variation_id' => $mine->id, 'quantity' => $q, 'pp_without_discount' => $cost, 'purchase_price' => $cost, 'purchase_price_inc_tax' => $cost, 'item_tax' => 0, 'tax_id' => null];
            }
            unset($l);
            if ($short && trim((string) $note) === '') {
                throw new MoveRefused(__('shopmoves.e_short_why'));
            }
            $move->lines = $lines;
            $move->location_id = $location;
            $move->state = 'received';
            if ($in) {
                $total = array_sum(array_map(fn ($x) => $x['quantity'] * $x['purchase_price'], $in));
                $tx = $this->record($move, $user, 'purchase_transfer', 'received', $total, $note);
                $tx->purchase_lines()->createMany($in);
                foreach ($in as $x) {
                    $this->pu->updateProductQuantity($location, $x['product_id'], $x['variation_id'], $x['quantity'], 0, null, false);
                }
                $tx->load('purchase_lines', 'purchase_lines.product');
                $this->pu->adjustStockOverSelling($tx);
                BranchTransfers::sellHere($tx);
                $move->transaction_id = $tx->id;
            }

            return $this->say($move, $user, $note);
        });
    }

    /**
     * The shop that started it changes its mind, before the other one did anything. Goods already announced come back into
     * stock only once the console said the other shop has not received them.
     */
    public function cancel(SisterMove $move, User $user): SisterMove
    {
        $outbox = app(OutboxService::class);
        $move = $move->fresh();
        $can = ($move->kind === 'ask' && $move->direction === 'in' && $move->state === 'asked') || ($move->kind === 'send' && $move->direction === 'out' && $move->state === 'sent');
        if (! $can) {
            throw new MoveRefused(__('shopmoves.e_too_late'));
        }
        // the console never heard of it: nobody else to ask
        $never = DB::transaction(function () use ($move, $user) {
            $item = Outbox::where('business_id', $move->business_id)->where('kind', 'move')->where('sequence', $move->id)->lockForUpdate()->first();
            if ($move->synced || ! $item || $item->attempts > 0 || $item->status !== Outbox::PENDING) {
                return false;
            }
            $item->delete();
            $move->synced = true;
            $this->close($move, $user);

            return true;
        });
        if ($never) {
            return $move;
        }

        $before = [$move->synced, $move->by_staff, $move->note];
        $item = $outbox->enqueue($move->business_id, $this->document($move, 'cancelled', (string) $user->username, null), 'move', null, $move->id);
        $outcome = $outbox->deliver($item);
        $move = $move->fresh();
        if ($outcome === 'delivered') {
            DB::transaction(fn () => $move->state === 'cancelled' ? null : $this->close($move, $user));

            return $move;
        }
        if ($outcome === 'deferred') {
            // Nobody answered: it stays as it was, and nothing goes on asking for a cancellation the person was told did not happen.
            // (If the console did take it and only its answer was lost, it says so at the next contact and the goods come back then.)
            $item->delete();
            if (! $before[0]) {
                $outbox->enqueue($move->business_id, $this->document($move, $move->state, $before[1], $before[2]), 'move', null, $move->id);
            }
            throw new MoveRefused(__($move->kind === 'ask' ? 'shopmoves.e_offline_ask' : 'shopmoves.e_offline_cancel', ['shop' => $move->sister_name]));
        }
        throw new MoveRefused(__('shopmoves.e_too_late'));
    }

    // ------------------------------------------------------------------ what the console says back

    /** Movements as the console holds them: new ones from the sister shops, and the answers to ours. */
    public function hear(int $bid, array $moves): int
    {
        $me = strtolower((string) Setting::forBusiness($bid)->institution_ref);
        $n = 0;
        foreach ($moves as $m) {
            if (! is_array($m) || ! Str::isUuid((string) ($m['id'] ?? '')) || ! in_array($m['state'] ?? '', ['asked', 'refused', 'sent', 'received', 'cancelled'], true)) {
                continue;
            }
            $from = strtolower((string) ($m['from_ref'] ?? ''));
            $to = strtolower((string) ($m['to_ref'] ?? ''));
            if (! in_array($me, [$from, $to], true) || $from === $to) {
                continue;
            }
            try {
                $n += DB::transaction(fn () => $this->take($bid, $m, $from === $me ? 'out' : 'in', $from === $me ? $to : $from)) ? 1 : 0;
            } catch (\Throwable $e) {
                \Log::error('A movement between shops could not be taken in.', ['business_id' => $bid, 'move' => $m['id'], 'error' => $e->getMessage()]);
            }
        }

        return $n;
    }

    private function take(int $bid, array $m, string $direction, string $sister, bool $corrects = false): bool
    {
        $move = SisterMove::where('business_id', $bid)->where('uuid', $m['id'])->lockForUpdate()->first();
        $stamp = mb_substr((string) ($m['updated_at'] ?? $m['at'] ?? ''), 0, 32);
        if (! $move) {
            if (! in_array($m['state'], ['asked', 'sent'], true)) {
                return false;
            }
            $move = new SisterMove(['business_id' => $bid, 'uuid' => $m['id'], 'kind' => ($m['kind'] ?? '') === 'ask' ? 'ask' : 'send', 'direction' => $direction]);
        } elseif (! $corrects && ! $move->synced) {
            return false; // our own last word is still on its way
        } elseif (! $corrects && $move->state === $m['state']) {
            if ($stamp !== '' && $stamp !== $move->remote_updated_at) {
                $move->update(['remote_updated_at' => $stamp]);
            }

            return false;
        }

        $known = collect((array) Setting::forBusiness($bid)->sisters)->firstWhere('ref', $sister);
        $move->fill([
            'sister_ref' => $sister,
            'sister_name' => $known['name'] ?? $move->sister_name ?? __('shopmoves.sister'),
            'state' => $m['state'], 'synced' => true, 'sync_error' => null, 'remote_updated_at' => $stamp,
            'by_staff' => mb_substr((string) ($m['by']['staff_number'] ?? ''), 0, 120) ?: null,
            'note' => trim((string) ($m['note'] ?? '')) !== '' ? mb_substr(trim(strip_tags((string) $m['note'])), 0, 500) : null,
            'lines' => $this->merge((array) $move->lines, (array) ($m['lines'] ?? [])),
        ]);
        $col = ['asked' => 'asked_at', 'sent' => 'sent_at', 'received' => 'received_at'][$m['state']] ?? 'closed_at';
        $move->{$col} = $this->moment($m['at'] ?? null);
        $move->save();

        if ($move->transaction_id) {
            if ($direction === 'out' && $m['state'] === 'received') {
                $this->arrived($move);
            } elseif (! ($direction === 'out' && $m['state'] === 'sent') && ! ($direction === 'in' && $m['state'] === 'received')) {
                $this->undo($move); // the console says these goods did not go (or did not come): the shelf follows
            }
        }

        return true;
    }

    /** Lines as the other side tells them; what only this shop knows (its cost) stays. */
    private function merge(array $mine, array $theirs): array
    {
        $old = collect($mine)->keyBy(fn ($l) => strtolower((string) $l['sku']));
        $out = [];
        foreach (array_slice($theirs, 0, 300) as $l) {
            if (! is_array($l) || ! preg_match(Doc::SKU, (string) ($l['sku'] ?? '')) || ! is_numeric($l['qty'] ?? null)) {
                continue;
            }
            $o = $old[strtolower($l['sku'])] ?? [];
            $row = ['sku' => (string) $l['sku'], 'name' => mb_substr(strip_tags((string) ($l['name'] ?? $o['name'] ?? $l['sku'])), 0, 191), 'qty' => Doc::qty($l['qty'])];
            foreach (['cost', 'price'] as $k) {
                $v = $l[$k] ?? $o[$k] ?? null;
                if (is_numeric($v)) {
                    $row[$k] = Doc::money($v);
                }
            }
            foreach (['category', 'unit'] as $k) {
                $v = $l[$k] ?? $o[$k] ?? null;
                if (is_string($v) && $v !== '') {
                    $row[$k] = mb_substr(strip_tags($v), 0, 80);
                }
            }
            if (is_numeric($l['received_qty'] ?? null)) {
                $row['received_qty'] = Doc::qty($l['received_qty']);
            }
            $out[] = $row;
        }

        return $out ?: $mine;
    }

    /** The console took our last word. */
    public function delivered(Outbox $item, array $body): void
    {
        $stamp = $body['move']['updated_at'] ?? $body['updated_at'] ?? null;
        SisterMove::where('id', $item->sequence)->where('business_id', $item->business_id)
            ->update(['synced' => 1, 'sync_error' => null] + (is_string($stamp) ? ['remote_updated_at' => mb_substr($stamp, 0, 32)] : []));
    }

    /** The console did not: it says where the movement stands (409) and this shop follows; anything else is shown on the page. */
    public function refused(Outbox $item, int $status, array $body): void
    {
        $move = SisterMove::where('id', $item->sequence)->where('business_id', $item->business_id)->first();
        if (! $move) {
            return;
        }
        $now = $body['move'] ?? $body['current'] ?? null;
        if ($status === 409 && is_array($now) && strtolower((string) ($now['id'] ?? '')) === strtolower($move->uuid)) {
            $me = strtolower((string) Setting::forBusiness($move->business_id)->institution_ref);
            $out = strtolower((string) ($now['from_ref'] ?? '')) === $me;
            $was = $move->state;
            DB::transaction(fn () => $this->take($move->business_id, $now, $out ? 'out' : 'in', strtolower((string) ($out ? $now['to_ref'] : $now['from_ref'])), true));
            if ($now['state'] !== $was) {
                SisterMove::where('id', $move->id)->whereNull('sync_error')->update(['sync_error' => 'changed']);
            }

            return;
        }
        $move->update(['sync_error' => mb_substr(trim('HTTP '.$status.' '.(is_string($body['error'] ?? null) ? $body['error'] : '')), 0, 190)]);
    }

    // ------------------------------------------------------------------ the parts

    /** This shop's word about the movement: kept here, and queued for the console. */
    private function say(SisterMove $move, User $user, ?string $note): SisterMove
    {
        $move->by_staff = mb_substr((string) $user->username, 0, 120);
        $move->note = trim((string) $note) !== '' ? mb_substr(trim(strip_tags((string) $note)), 0, 500) : null;
        $move->synced = false;
        $move->sync_error = null;
        $col = ['asked' => 'asked_at', 'sent' => 'sent_at', 'received' => 'received_at'][$move->state] ?? 'closed_at';
        $move->{$col} = now();
        $move->save();
        app(OutboxService::class)->enqueue($move->business_id, $this->document($move, $move->state, $move->by_staff, $move->note), 'move', null, $move->id);

        return $move;
    }

    public function document(SisterMove $move, string $state, ?string $staff, ?string $note): array
    {
        $me = (string) (Settings::resolve($move->business_id)['institution_ref'] ?? '');
        $head = Doc::head('move', $me);
        $line = fn ($l) => array_filter([
            'sku' => $l['sku'], 'name' => $l['name'], 'qty' => Doc::qty($l['qty']),
            'cost' => isset($l['cost']) ? Doc::money($l['cost']) : null, 'price' => isset($l['price']) ? Doc::money($l['price']) : null,
            'category' => $l['category'] ?? null, 'unit' => $l['unit'] ?? null, 'received_qty' => $state === 'received' ? Doc::qty($l['received_qty'] ?? 0) : null,
        ], fn ($v) => $v !== null);

        return $head + [
            'id' => $move->uuid, 'kind' => $move->kind, 'state' => $state,
            'from_ref' => $move->direction === 'out' ? $me : $move->sister_ref, 'to_ref' => $move->direction === 'out' ? $move->sister_ref : $me,
            'at' => $head['generated_at'], 'by' => ['staff_number' => $staff], 'note' => $note, 'lines' => array_map($line, (array) $move->lines),
        ];
    }

    /** The goods leave this shop: its stock record, its lots and their real cost; the lines the console will pass on. */
    private function stockOut(SisterMove $move, User $user, array $rows, array $qty, ?string $note): void
    {
        $bid = $move->business_id;
        $lines = [];
        foreach ($rows as $id => $r) {
            $q = round((float) ($qty[$id] ?? 0), 3);
            if ($q <= 0) {
                continue;
            }
            $name = TradeFigures::name($r);
            if (! $r->enable_stock) {
                throw new MoveRefused(__('shopmoves.e_not_stocked', ['item' => $name]));
            }
            if (! preg_match(Doc::SKU, (string) $r->sub_sku)) {
                throw new MoveRefused(__('shopmoves.e_code', ['item' => $name, 'sku' => $r->sub_sku]));
            }
            if (! $r->allow_decimal && abs($q - round($q)) > 0.0005) {
                throw new MoveRefused(__('shopmoves.e_whole', ['item' => $name]));
            }
            $have = (float) DB::table('variation_location_details')->where('variation_id', $id)->where('location_id', $move->location_id)->lockForUpdate()->value('qty_available');
            if ($q > $have + 0.0005) {
                throw new MoveRefused(__('shopmoves.e_not_enough', ['item' => $name, 'n' => Doc::qty(max(0, $have))]));
            }
            $lines[$id] = ['product_id' => $r->product_id, 'variation_id' => $id, 'quantity' => $q, 'unit_price' => (float) $r->dpp_inc_tax, 'unit_price_inc_tax' => (float) $r->dpp_inc_tax,
                'item_tax' => 0, 'line_total_tax' => 0, 'tax_id' => null];
        }
        if (! $lines) {
            throw new MoveRefused(__('shopmoves.e_nothing'));
        }

        $tx = $this->record($move, $user, 'sell_transfer', 'final', 0, $note);
        $this->tu->createOrUpdateSellLines($tx, array_values($lines), $move->location_id, false, null, [], false);
        $tx->load('sell_lines', 'sell_lines.product');
        foreach ($lines as $l) {
            $this->pu->decreaseProductQuantity($l['product_id'], $l['variation_id'], $move->location_id, $l['quantity']);
        }
        // the lots may lag behind the shelf (an old difference): the goods still go, that part at the product's own cost
        $this->tu->mapPurchaseSell(['id' => $bid, 'accounting_method' => Business::find($bid)->accounting_method, 'location_id' => $move->location_id, 'pos_settings' => ['allow_overselling' => 1]],
            $tx->sell_lines, 'purchase', false);

        $out = [];
        $total = 0.0;
        foreach ($tx->sell_lines as $l) {
            $r = $rows[$l->variation_id];
            $c = DB::table('transaction_sell_lines_purchase_lines as sp')->leftJoin('purchase_lines as pl', 'pl.id', '=', 'sp.purchase_line_id')->where('sp.sell_line_id', $l->id)
                ->selectRaw('SUM(sp.quantity * COALESCE(pl.purchase_price_inc_tax, ?)) v, SUM(sp.quantity) q', [(float) $r->dpp_inc_tax])->first();
            $cost = $c && $c->q > 0 ? round($c->v / $c->q, 2) : (float) $r->dpp_inc_tax;
            $l->update(['unit_price_before_discount' => $cost, 'unit_price' => $cost, 'unit_price_inc_tax' => $cost]);
            $total += $cost * (float) $l->quantity;
            $out[] = array_filter(['sku' => $r->sub_sku, 'name' => TradeFigures::name($r), 'qty' => Doc::qty($l->quantity), 'cost' => Doc::money($cost), 'price' => Doc::money($r->sell_price_inc_tax),
                'category' => $r->category ?: null, 'unit' => $r->unit ?: null], fn ($v) => $v !== null);
        }
        $tx->update(['total_before_tax' => round($total, 2), 'final_total' => round($total, 2)]);
        $move->lines = $out;
        $move->transaction_id = $tx->id;
    }

    /** This shop's own stock record of the movement: one side only, as the other side is in the sister shop's install. */
    private function record(SisterMove $move, User $user, string $type, string $status, float $total, ?string $note): Transaction
    {
        $n = $this->tu->setAndGetReferenceCount('stock_transfer', $move->business_id);

        return Transaction::create([
            'business_id' => $move->business_id, 'location_id' => $move->location_id, 'type' => $type, 'sub_type' => self::SUB_TYPE, 'status' => $status, 'payment_status' => 'paid',
            'ref_no' => $this->tu->generateReferenceNumber('stock_transfer', $n, $move->business_id), 'transaction_date' => TradeFigures::now($move->business_id)->toDateTimeString(),
            'total_before_tax' => round($total, 2), 'final_total' => round($total, 2), 'created_by' => $user->id,
            'additional_notes' => trim(__($type === 'sell_transfer' ? 'shopmoves.record_to' : 'shopmoves.record_from', ['shop' => $move->sister_name]).($note ? "\n".trim(strip_tags($note)) : '')),
        ]);
    }

    /** The other shop said what arrived: what this shop gave is that, at its cost; the rest stays its loss. */
    private function arrived(SisterMove $move): void
    {
        $tx = Transaction::where('business_id', $move->business_id)->find($move->transaction_id);
        if (! $tx || $move->missing() <= 0) {
            return;
        }
        $tx->final_total = round(array_sum(array_map(fn ($l) => (float) ($l['received_qty'] ?? 0) * (float) ($l['cost'] ?? 0), $move->lines)), 2);
        $tx->additional_notes = trim($tx->additional_notes."\n".__('shopmoves.record_short', ['n' => Doc::qty($move->missing()), 'note' => (string) $move->note]));
        $tx->save();
    }

    /** Taken back by the shop that started it: what had left comes back on the shelf, into the lots it came from. */
    private function close(SisterMove $move, User $user): void
    {
        $move->state = 'cancelled';
        $move->closed_at = now();
        $move->by_staff = mb_substr((string) $user->username, 0, 120);
        $move->save();
        $this->undo($move);
    }

    private function undo(SisterMove $move): void
    {
        $tx = $move->transaction_id ? Transaction::where('business_id', $move->business_id)->with(['sell_lines', 'purchase_lines'])->find($move->transaction_id) : null;
        if (! $tx) {
            return;
        }
        if ($tx->type === 'purchase_transfer') {
            if ($tx->purchase_lines->contains(fn ($p) => (float) $p->quantity_sold + (float) $p->quantity_adjusted + (float) $p->quantity_returned > 0)) {
                $move->update(['sync_error' => 'conflict']); // some of it is sold already: the stock stays, people sort it out

                return;
            }
            foreach ($tx->purchase_lines as $p) {
                $this->pu->decreaseProductQuantity($p->product_id, $p->variation_id, $tx->location_id, $p->quantity);
            }
        }
        foreach ($tx->sell_lines as $l) {
            foreach (TransactionSellLinesPurchaseLines::where('sell_line_id', $l->id)->get() as $sp) {
                PurchaseLine::where('id', $sp->purchase_line_id)->decrement('quantity_sold', (float) $sp->quantity);
                $sp->delete();
            }
            $this->pu->updateProductQuantity($tx->location_id, $l->product_id, $l->variation_id, (float) $l->quantity, 0, null, false);
        }
        $this->tu->activityLog($tx, 'stock_transfer_deleted', null, ['id' => $tx->id, 'ref_no' => $tx->ref_no, 'final_total' => (float) $tx->final_total, 'location_id' => $tx->location_id,
            'to' => $move->sister_name], false, $tx->business_id);
        $tx->delete();
        $move->transaction_id = null;
        $move->save();
    }

    private function newProduct(int $bid, User $user, array $l, $price): object
    {
        if (! $user->can('product.create')) {
            throw new MoveRefused(__('shopmoves.e_new_perm', ['item' => $l['name'], 'sku' => $l['sku']]));
        }
        if (! is_numeric($price) || $price <= 0) {
            throw new MoveRefused(__('shopmoves.e_new_price', ['item' => $l['name']]));
        }
        $u = mb_strtolower($l['unit'] ?? '');
        $unit = DB::table('units')->where('business_id', $bid)->whereNull('deleted_at')->whereNull('base_unit_id')
            ->orderByRaw('(LOWER(short_name) = ? OR LOWER(actual_name) = ?) DESC, id', [$u, $u])->value('id');
        $cat = (string) ($l['category'] ?? '');
        if ($cat !== '' && ! $user->can('category.create') && ! DB::table('categories')->where('business_id', $bid)->whereNull('deleted_at')->whereRaw('LOWER(name) = ?', [mb_strtolower($cat)])->exists()) {
            $cat = '';
        }
        $r = app(ProductAssistant::class)->create($user, $bid, ['name' => $l['name'], 'kind' => 'stock', 'sku' => $l['sku'], 'unit_id' => $unit, 'price' => (string) (float) $price,
            'cost' => isset($l['cost']) ? (string) (float) $l['cost'] : '', 'category_new' => $cat]);
        if (! $r['ok']) {
            throw new MoveRefused(__('shopmoves.e_new', ['item' => $l['name'], 'why' => $r['errors'][0]['msg'] ?? '']));
        }

        return $this->bySku($bid, $l['sku']) ?? throw new MoveRefused(__('messages.something_went_wrong'));
    }

    private function sister(int $bid, string $ref): array
    {
        return self::sisters($bid)[strtolower($ref)] ?? throw new MoveRefused(__('shopmoves.e_sister'));
    }

    private function place(int $bid, User $user, int $location): void
    {
        if (! BusinessLocation::where('business_id', $bid)->where('id', $location)->exists() || ! BranchTransfers::mine($user, $location)) {
            throw new MoveRefused(__('lang_v1.purchase_location_invalid'));
        }
    }

    /** The movement as it is this instant, still where the person saw it. */
    private function fresh(SisterMove $move, string $direction, string $state): SisterMove
    {
        $m = SisterMove::where('id', $move->id)->lockForUpdate()->firstOrFail();
        if ($m->direction !== $direction || $m->state !== $state) {
            throw new MoveRefused(__('shopmoves.e_already'));
        }

        return $m;
    }

    /** This shop's products, one row per variation. */
    public static function products(int $bid)
    {
        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.business_id', $bid)->whereNull('v.deleted_at')->where('p.type', '!=', 'combo')
            ->select('v.id', 'v.product_id', 'v.sub_sku', 'v.name as vname', 'p.name', 'p.type', 'p.enable_stock', 'p.alert_quantity', 'v.dpp_inc_tax', 'v.sell_price_inc_tax', 'u.short_name as unit', 'u.allow_decimal', 'c.name as category');
    }

    /** @return array<int, object> by variation id */
    private function own(int $bid, array $ids): array
    {
        return self::products($bid)->whereIn('v.id', array_map('intval', $ids))->get()->keyBy('id')->all();
    }

    public function bySku(int $bid, string $sku): ?object
    {
        return self::products($bid)->where('v.sub_sku', $sku)->orderBy('p.is_inactive')->first();
    }

    /** Two shops write a name a little differently; another article altogether is another matter (codes each shop gave on its own can clash). */
    public static function sameName(?string $a, ?string $b): bool
    {
        $n = fn ($s) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii((string) $s))));
        $a = $n($a);
        $b = $n($b);
        if ($a === $b || $a === '' || $b === '') {
            return true;
        }
        similar_text($a, $b, $pct);

        return $pct >= 70;
    }

    private function moment($at): Carbon
    {
        try {
            return $at ? Carbon::parse((string) $at)->setTimezone(config('app.timezone')) : now();
        } catch (\Throwable $e) {
            return now();
        }
    }
}
