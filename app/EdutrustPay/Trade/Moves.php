<?php

namespace App\EdutrustPay\Trade;

use App\Business;
use App\BusinessLocation;
use App\EdutrustPay\Models\Outbox;
use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\Models\SisterMove;
use App\EdutrustPay\OutboxService;
use App\EdutrustPay\Settings;
use App\Transaction;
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
 *   early    the truck is here before the message (no Internet): the goods enter from the code written on the delivery note,
 *            and meet the message when it comes; the same count closes it alone, another one asks a person to look again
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
            return self::sisters($bid) !== [] || SisterMove::where('business_id', $bid)->whereIn('state', ['asked', 'sent', 'early'])->exists();
        } catch (\Throwable $e) {
            return false; // the update is on its way (tables not there yet)
        }
    }

    /** The sisters that are warehouses: goods come from there first. @return string[] refs */
    public static function warehouses(int $bid): array
    {
        return array_keys(array_filter(self::sisters($bid), fn ($s) => ($s['role'] ?? 'shop') === \App\Utils\Warehouse::TYPE));
    }

    /**
     * The number of a delivery note, made on both sides from the movement's id: "K7M-42P". Its last sign checks the others
     * and the two shops: one wrong sign is noticed, and so is, nearly always, a note written for another shop.
     */
    public static function code(string $uuid, string $from, string $to): string
    {
        $abc = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
        $n = hexdec(substr(sha1(strtolower($uuid)), 0, 12));
        $s = '';
        $sum = self::pair($from, $to);
        foreach ([1, 7, 11, 13, 17] as $w) {
            $d = $n % 30;
            $n = intdiv($n, 30);
            $s .= $abc[$d];
            $sum += $d * $w;
        }

        return substr($s, 0, 3).'-'.substr($s, 3).$abc[$sum % 30];
    }

    private static function pair(string $from, string $to): int
    {
        return hexdec(substr(sha1(strtolower($from.'>'.$to)), 0, 8)) % 30;
    }

    /** The number of this movement, seen from either shop. */
    public static function codeOf(SisterMove $m): string
    {
        $me = (string) Setting::forBusiness($m->business_id)->institution_ref;

        return $m->direction === 'out' ? self::code($m->uuid, $me, (string) $m->sister_ref) : self::code($m->uuid, (string) $m->sister_ref, $me);
    }

    /** The code as typed, in its one form; null when it cannot be one, or not of a note between these two shops. */
    public static function readCode(?string $typed, string $from, string $to): ?string
    {
        $abc = '23456789ABCDEFGHJKMNPQRSTVWXYZ';
        $s = preg_replace('/[^0-9A-Z]/', '', strtoupper((string) $typed));
        if (strlen($s) !== 6 || strspn($s, $abc) !== 6) {
            return null;
        }
        $sum = self::pair($from, $to);
        foreach ([1, 7, 11, 13, 17] as $k => $w) {
            $sum += strpos($abc, $s[$k]) * $w;
        }

        return $abc[$sum % 30] === $s[5] ? substr($s, 0, 3).'-'.substr($s, 3) : null;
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
     * @param  array<string, string|int>  $match  by SKU, for the lines the console could not match: our own variation id, or "new"
     */
    public function receive(SisterMove $move, User $user, int $location, array $got, ?string $note = null, array $prices = [], array $same = [], array $match = []): SisterMove
    {
        $this->place($move->business_id, $user, $location);

        return DB::transaction(function () use ($move, $user, $location, $got, $note, $prices, $same, $match) {
            $late = self::late($move = SisterMove::where('id', $move->id)->lockForUpdate()->firstOrFail());
            $move = $late ? $move : $this->fresh($move, 'in', 'sent');
            $bid = $move->business_id;
            $this->forUs($move, $user);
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
                $open = ! empty($l['to_match']); // the code is the sender's: here it may be another product
                $pick = $open ? (string) ($match[$l['sku']] ?? '') : '';
                if ($open && $pick === '') {
                    throw new MoveRefused(__('shopmoves.e_match', ['item' => $l['name']]));
                }
                $mine = ! $open ? $this->bySku($bid, $l['sku']) : ($pick === 'new' ? null : ($this->own($bid, [(int) $pick])[(int) $pick] ?? throw new MoveRefused(__('shopmoves.e_match', ['item' => $l['name']]))));
                if ($mine && ! $mine->enable_stock) {
                    throw new MoveRefused(__('shopmoves.e_not_stocked', ['item' => TradeFigures::name($mine)]));
                }
                if ($mine && ! $open && ! self::sameName($l['name'], TradeFigures::name($mine)) && ! in_array($l['sku'], $same, true)) {
                    throw new MoveRefused(__('shopmoves.e_other_name', ['sku' => $l['sku'], 'theirs' => $l['name'], 'mine' => TradeFigures::name($mine)]));
                }
                $made = ! $mine;
                $mine = $mine ?: $this->newProduct($bid, $user, $l, $prices[$l['sku']] ?? $l['price'] ?? null, $open);
                if (in_array($mine->id, array_column($in, 'variation_id'))) {
                    throw new MoveRefused(__('shopmoves.e_match_twice', ['item' => TradeFigures::name($mine)]));
                }
                if (($open || $made) && preg_match(Doc::SKU, (string) $mine->sub_sku)) {
                    $l['matched_sku'] = $mine->sub_sku;
                }
                unset($l['to_match']);
                DB::table('products')->where('id', $mine->product_id)->where('is_inactive', 1)->update(['is_inactive' => 0]); // goods on the shelf are not a hidden product (the page said so)
                $cost = self::cost($l, $mine);
                $in[] = ['product_id' => $mine->product_id, 'variation_id' => $mine->id, 'quantity' => $q, 'pp_without_discount' => $cost, 'purchase_price' => $cost, 'purchase_price_inc_tax' => $cost, 'item_tax' => 0, 'tax_id' => null];
            }
            unset($l);
            if ($short && trim((string) $note) === '') {
                throw new MoveRefused(__('shopmoves.e_short_why'));
            }
            $move->lines = $lines;
            $move->state = 'received';
            if ($move->early && $move->transaction_id) {
                $this->recount($move, $in, $note);
            } else {
                $move->location_id = $location;
                $this->stockIn($move, $user, $in, $note);
            }

            return $this->say($move, $user, $note);
        });
    }

    /** The goods enter this shop's stock, at the cost they come with. */
    private function stockIn(SisterMove $move, User $user, array $in, ?string $note): void
    {
        if (! $in) {
            return;
        }
        $total = array_sum(array_map(fn ($x) => $x['quantity'] * $x['purchase_price'], $in));
        $tx = $this->record($move, $user, 'purchase_transfer', 'received', $total, $note);
        $tx->purchase_lines()->createMany($in);
        foreach ($in as $x) {
            $this->pu->updateProductQuantity($move->location_id, $x['product_id'], $x['variation_id'], $x['quantity'], 0, null, false);
        }
        $tx->load('purchase_lines', 'purchase_lines.product');
        $this->pu->adjustStockOverSelling($tx);
        BranchTransfers::sellHere($tx);
        $move->transaction_id = $tx->id;
    }

    // ------------------------------------------------------------------ the truck is here, the message is not

    /**
     * Goods entered from the code of the delivery note. They can be sold at once, at the cost this shop knows; the real cost
     * and the end of the movement come with the message.
     *
     * @param  array<int, float>  $qty  by variation id
     */
    public function early(int $bid, User $user, int $location, string $ref, ?string $typed, array $qty, ?string $note = null): SisterMove
    {
        $sister = $this->sister($bid, $ref);
        $this->place($bid, $user, $location);
        $code = self::readCode($typed, $sister['ref'], (string) Setting::forBusiness($bid)->institution_ref) ?? throw new MoveRefused(__('shopmoves.e_code_typed'));

        return DB::transaction(function () use ($bid, $user, $location, $sister, $code, $qty, $note) {
            $move = null;
            foreach (SisterMove::where('business_id', $bid)->where('sister_ref', $sister['ref'])->where('direction', 'in')->lockForUpdate()->get() as $m) {
                if ($m->number() !== $code) {
                    continue;
                }
                if (self::late($m)) {
                    throw new MoveRefused(__('shopmoves.e_code_back', ['shop' => $m->sister_name]));
                }
                if ($m->state === 'sent' && ! $m->early) {
                    throw new MoveRefused(__('shopmoves.e_code_here'));
                }
                if ($m->state !== 'asked' || $m->early) {
                    throw new MoveRefused(__('shopmoves.e_code_done', ['code' => $code]));
                }
                $move = $m;
            }
            $in = [];
            $lines = [];
            $early = [];
            foreach ($this->own($bid, array_keys($qty)) as $id => $r) {
                $q = round((float) $qty[$id], 3);
                if ($q <= 0) {
                    continue;
                }
                $name = TradeFigures::name($r);
                if (! $r->enable_stock) {
                    throw new MoveRefused(__('shopmoves.e_not_stocked', ['item' => $name]));
                }
                if (! $r->allow_decimal && abs($q - round($q)) > 0.0005) {
                    throw new MoveRefused(__('shopmoves.e_whole', ['item' => $name]));
                }
                $c = (float) $r->dpp_inc_tax;
                $in[] = ['product_id' => $r->product_id, 'variation_id' => $id, 'quantity' => $q, 'pp_without_discount' => $c, 'purchase_price' => $c, 'purchase_price_inc_tax' => $c, 'item_tax' => 0, 'tax_id' => null];
                $lines[] = ['sku' => $r->sub_sku, 'name' => $name, 'qty' => Doc::qty($q)];
                $early[strtolower($r->sub_sku)] = Doc::qty($q);
            }
            if (! $in) {
                throw new MoveRefused(__('shopmoves.e_nothing'));
            }
            $move ??= new SisterMove(['business_id' => $bid, 'uuid' => (string) Str::uuid(), 'kind' => 'send', 'direction' => 'in', 'state' => 'early', 'sister_ref' => $sister['ref'], 'sister_name' => $sister['name'],
                'lines' => $lines, 'created_by' => $user->id, 'synced' => true, 'by_staff' => mb_substr((string) $user->username, 0, 120), 'note' => trim((string) $note) !== '' ? mb_substr(trim(strip_tags((string) $note)), 0, 500) : null]);
            $move->fill(['code' => $code, 'early' => $early, 'location_id' => $location, 'received_at' => now()]);
            $this->stockIn($move, $user, $in, trim(__('shopmoves.note_no', ['code' => $code]).' '.$note));
            $move->save();

            return $move;
        });
    }

    /** A wrong entry from a delivery note taken out again, while its message has not come. */
    public function forgetEarly(SisterMove $move, User $user): SisterMove
    {
        return DB::transaction(function () use ($move) {
            $move = SisterMove::where('id', $move->id)->lockForUpdate()->firstOrFail();
            if (! $move->early || ! in_array($move->state, ['early', 'asked'], true)) {
                throw new MoveRefused(__('shopmoves.e_already'));
            }
            $was = $move->state;
            $this->undo($move);
            if ($move->transaction_id) {
                throw new MoveRefused(__('shopmoves.e_early_sold'));
            }
            $was === 'early' ? $move->delete() : $move->update(['early' => null, 'code' => null, 'received_at' => null]);

            return $move;
        });
    }

    /** The message about goods already entered from their delivery note has come: the same count closes it, another one waits for a person. */
    private function meet(SisterMove $move): void
    {
        $early = (array) $move->early;
        $same = count($early) === count($move->lines);
        $in = [];
        $lines = $move->lines;
        foreach ($lines as &$l) {
            $mine = empty($l['to_match']) ? $this->bySku($move->business_id, $l['sku']) : null;
            $same = $same && $mine && abs((float) ($early[strtolower($l['sku'])] ?? -1) - (float) $l['qty']) < 0.0005 && self::sameName($l['name'], TradeFigures::name($mine));
            if (! $same) {
                return;
            }
            $l['received_qty'] = Doc::qty($l['qty']);
            $c = self::cost($l, $mine);
            $in[] = ['product_id' => $mine->product_id, 'variation_id' => $mine->id, 'quantity' => (float) $l['qty'], 'pp_without_discount' => $c, 'purchase_price' => $c, 'purchase_price_inc_tax' => $c, 'item_tax' => 0, 'tax_id' => null];
        }
        unset($l);
        $user = User::find(Transaction::where('id', $move->transaction_id)->value('created_by'));
        if (! $user) {
            return;
        }
        $at = $move->received_at;
        $move->lines = $lines;
        $move->state = 'received';
        $this->recount($move, $in, null);
        $this->say($move, $user, __('shopmoves.note_no', ['code' => $move->code]));
        $at && $move->update(['received_at' => $at]);
    }

    /** What had been entered from the paper becomes what is counted now, at the cost told by the sender. */
    private function recount(SisterMove $move, array $in, ?string $note): void
    {
        $tx = Transaction::where('business_id', $move->business_id)->with('purchase_lines')->findOrFail($move->transaction_id);
        $want = collect($in)->keyBy('variation_id');
        foreach ($tx->purchase_lines as $p) {
            $x = $want->pull($p->variation_id);
            $q = $x ? (float) $x['quantity'] : 0.0;
            $gone = (float) $p->quantity_sold + (float) $p->quantity_adjusted + (float) $p->quantity_returned;
            if ($q < $gone - 0.0005) {
                $r = self::products($move->business_id)->where('v.id', $p->variation_id)->first();
                throw new MoveRefused(__('shopmoves.e_early_gone', ['item' => $r ? TradeFigures::name($r) : '', 'n' => Doc::qty($gone)]));
            }
            $by = $q - (float) $p->quantity;
            if ($by > 0.0005) {
                $this->pu->updateProductQuantity($tx->location_id, $p->product_id, $p->variation_id, $by, 0, null, false);
            } elseif ($by < -0.0005) {
                $this->pu->decreaseProductQuantity($p->product_id, $p->variation_id, $tx->location_id, -$by);
            }
            if ($q <= 0) {
                $p->delete();
            } else {
                $p->update(['quantity' => $q] + array_intersect_key($x, array_flip(['pp_without_discount', 'purchase_price', 'purchase_price_inc_tax'])));
            }
        }
        foreach ($want as $x) {
            $tx->purchase_lines()->create($x);
            $this->pu->updateProductQuantity($tx->location_id, $x['product_id'], $x['variation_id'], $x['quantity'], 0, null, false);
        }
        $total = round(array_sum(array_map(fn ($x) => $x['quantity'] * $x['purchase_price'], $in)), 2);
        $tx->update(['total_before_tax' => $total, 'final_total' => $total, 'additional_notes' => trim($tx->additional_notes.($note ? "\n".trim(strip_tags($note)) : ''))]);
        $tx->load('purchase_lines', 'purchase_lines.product');
        $this->pu->adjustStockOverSelling($tx);
        BranchTransfers::sellHere($tx);
    }

    /**
     * The shop that started it changes its mind, before the other one did anything. Goods already announced come back into
     * stock only once the console said the other shop has not received them.
     */
    public function cancel(SisterMove $move, User $user): SisterMove
    {
        $outbox = app(OutboxService::class);
        $move = $move->fresh();
        if ($move->origin === 'owner' && $move->state === 'asked') {
            throw new MoveRefused(__('shopmoves.e_owner_order'));
        }
        if ($move->early) {
            throw new MoveRefused(__('shopmoves.e_early_first'));
        }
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
            if (Console::speaks($move->business_id)) { // the truck may have left all the same: whoever enters its paper must meet something
                $move->update(['synced' => false]);
                app(OutboxService::class)->enqueue($move->business_id, $this->document($move, 'cancelled', (string) $user->username, null), 'move', null, $move->id);
            }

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
        if (! $move && $direction === 'in' && in_array($m['state'], ['sent', 'cancelled'], true)
            && ($move = SisterMove::where('business_id', $bid)->where('sister_ref', $sister)->where('state', 'early')->where('code', self::code((string) $m['id'], $sister, (string) Setting::forBusiness($bid)->institution_ref))->lockForUpdate()->first())) {
            $move->uuid = $m['id']; // entered from the delivery note before this message
            $move->kind = ($m['kind'] ?? '') === 'ask' ? 'ask' : 'send';
        }
        if (! $move) {
            if (! in_array($m['state'], ['asked', 'sent'], true)) {
                return false;
            }
            $move = new SisterMove(['business_id' => $bid, 'uuid' => $m['id'], 'kind' => ($m['kind'] ?? '') === 'ask' ? 'ask' : 'send', 'direction' => $direction]);
        } elseif (! $corrects && ! $move->synced) {
            return false; // our own last word is still on its way
        } elseif (! $corrects && $m['state'] === 'cancelled' && $move->state === 'sent' && $move->early && $stamp === $move->remote_updated_at) {
            return false; // withdrawn there, but the goods are here: a person counts them
        } elseif (! $corrects && $move->state === $m['state']) {
            if ($stamp !== '' && $stamp !== $move->remote_updated_at) {
                $move->update(['remote_updated_at' => $stamp]);
            }

            return false;
        }

        $known = collect((array) Setting::forBusiness($bid)->sisters)->firstWhere('ref', $sister);
        $was = $move->state;
        $move->fill([
            'sister_ref' => $sister,
            'sister_name' => $known['name'] ?? $move->sister_name ?? __('shopmoves.sister'),
            'state' => $m['state'], 'synced' => true, 'sync_error' => null, 'remote_updated_at' => $stamp,
            'by_staff' => mb_substr((string) (($m['by']['staff_number'] ?? '') ?: ($m['by']['name'] ?? '')), 0, 120) ?: null,
            'origin' => ($m['origin'] ?? null) === 'owner' ? 'owner' : $move->origin,
            'note' => trim((string) ($m['note'] ?? '')) !== '' ? mb_substr(trim(strip_tags((string) $m['note'])), 0, 500) : null,
            'lines' => $this->merge((array) $move->lines, (array) ($m['lines'] ?? [])),
            'from_place' => self::placeSaid($m['from_place'] ?? null) ?? $move->from_place,
            'to_place' => self::placeSaid($m['to_place'] ?? null) ?? $move->to_place,
        ]);
        if ($direction === 'in' && ! $move->transaction_id && $move->to_place && in_array($m['state'], ['asked', 'sent'], true)) {
            $move->location_id = $move->forPlace(); // none when it is closed or unknown here: whoever receives chooses
        }
        $col = ['asked' => 'asked_at', 'sent' => 'sent_at', 'received' => 'received_at'][$m['state']] ?? 'closed_at';
        $move->{$col} = $this->moment($m['at'] ?? null);
        $move->save();

        if ($move->early && $move->transaction_id && $direction === 'in' && ($m['state'] === 'sent' || ($m['state'] === 'cancelled' && ! $corrects && Console::speaks($bid)))) {
            // even withdrawn by the shop that sent them: the truck had left, and the goods are on this shelf
            $move->state === 'sent' ?: $move->update(['state' => 'sent']);
            $this->meet($move);
        } elseif ($direction === 'out' && $m['state'] === 'received' && $was === 'cancelled' && ! $move->transaction_id) {
            $this->leftAfterAll($move);
        } elseif ($move->transaction_id) {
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
                if ($k === 'cost' && ! ((float) $v > 0)) {
                    $v = $o[$k] ?? null; // none, or 0: the sender does not know it
                }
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
            if (($l['to_match'] ?? null) === true) {
                $row['to_match'] = true;
            }
            if (preg_match(Doc::SKU, (string) ($l['matched_sku'] ?? $o['matched_sku'] ?? ''))) {
                $row['matched_sku'] = (string) ($l['matched_sku'] ?? $o['matched_sku']);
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
        if ($move->location_id && ($ours = self::placeOf((int) $move->location_id)) && ($move->direction === 'in' ? in_array($move->state, ['asked', 'received'], true) : in_array($move->state, ['sent'], true))) {
            $move->{$move->direction === 'in' ? 'to_place' : 'from_place'} = $ours;
        }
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
        $places = Console::speaks($move->business_id);
        $head = Doc::head('move', $me, $places);
        $line = fn ($l) => array_filter([
            'sku' => $l['sku'], 'name' => $l['name'], 'qty' => Doc::qty($l['qty']),
            'cost' => isset($l['cost']) ? Doc::money($l['cost']) : null, 'price' => isset($l['price']) ? Doc::money($l['price']) : null,
            'category' => $l['category'] ?? null, 'unit' => $l['unit'] ?? null, 'received_qty' => $state === 'received' ? Doc::qty($l['received_qty'] ?? 0) : null,
            'matched_sku' => $places && $state === 'received' ? ($l['matched_sku'] ?? null) : null,
        ], fn ($v) => $v !== null);

        return $head + [
            'id' => $move->uuid, 'kind' => $move->kind, 'state' => $state,
            'from_ref' => $move->direction === 'out' ? $me : $move->sister_ref, 'to_ref' => $move->direction === 'out' ? $move->sister_ref : $me,
            'at' => $head['generated_at'], 'by' => ['staff_number' => $staff], 'note' => $note, 'lines' => array_map($line, (array) $move->lines),
        ] + ($places ? array_filter(['from_place' => $move->from_place, 'to_place' => $move->to_place]) : []);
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

    /** We had taken it back, and the goods arrived there all the same: they leave our stock again. */
    private function leftAfterAll(SisterMove $move): void
    {
        $user = User::find($move->created_by) ?: User::find(Business::where('id', $move->business_id)->value('owner_id'));
        $told = collect($move->lines)->keyBy(fn ($l) => strtolower($l['sku']));
        $rows = [];
        $qty = [];
        $short = false;
        foreach ($move->lines as $l) {
            $r = $this->bySku($move->business_id, $l['sku']);
            $have = $r && $r->enable_stock ? (float) DB::table('variation_location_details')->where('variation_id', $r->id)->where('location_id', $move->location_id)->lockForUpdate()->value('qty_available') : 0.0;
            $q = min((float) $l['qty'], max(0, $have));
            $q = $r && ! $r->allow_decimal ? floor($q + 0.0005) : $q;
            $short = $short || $q < (float) $l['qty'] - 0.0005;
            if ($q > 0) {
                $rows[$r->id] = $r;
                $qty[$r->id] = $q;
            }
        }
        if ($user && $rows) {
            $this->stockOut($move, $user, $rows, $qty, __('shopmoves.left_after_all'));
            $cost = collect($move->lines)->keyBy(fn ($l) => strtolower($l['sku']));
            $move->lines = $told->map(fn ($l, $k) => isset($cost[$k]['cost']) ? ['cost' => $cost[$k]['cost']] + $l : $l)->values()->all();
        }
        $move->sync_error = $short || ! $user ? 'gone_short' : 'gone';
        $move->seen_at = null;
        $move->save();
        $this->arrived($move);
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
        \App\Utils\StockLinks::release($tx->sell_lines->pluck('id')->all());
        foreach ($tx->sell_lines as $l) {
            $this->pu->updateProductQuantity($tx->location_id, $l->product_id, $l->variation_id, (float) $l->quantity, 0, null, false);
        }
        $this->tu->activityLog($tx, 'stock_transfer_deleted', null, ['id' => $tx->id, 'ref_no' => $tx->ref_no, 'final_total' => (float) $tx->final_total, 'location_id' => $tx->location_id,
            'to' => $move->sister_name], false, $tx->business_id);
        $tx->delete();
        $move->transaction_id = null;
        $move->save();
    }

    private function newProduct(int $bid, User $user, array $l, $price, bool $codeMayClash = false): object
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
        $code = $codeMayClash && (DB::table('products')->where('business_id', $bid)->where('sku', $l['sku'])->exists() || $this->bySku($bid, $l['sku'])) ? '' : $l['sku']; // ours for another article: this one gets its own code
        $r = app(ProductAssistant::class)->create($user, $bid, ['name' => $l['name'], 'kind' => 'stock', 'sku' => $code, 'unit_id' => $unit, 'price' => (string) (float) $price,
            'cost' => (float) ($l['cost'] ?? 0) > 0 ? (string) (float) $l['cost'] : '', 'category_new' => $cat]);
        if (! $r['ok']) {
            throw new MoveRefused(__('shopmoves.e_new', ['item' => $l['name'], 'why' => $r['errors'][0]['msg'] ?? '']));
        }

        return ($code === '' ? self::products($bid)->where('v.product_id', $r['id'] ?? 0)->first() : $this->bySku($bid, $code)) ?? throw new MoveRefused(__('messages.something_went_wrong'));
    }

    private function sister(int $bid, string $ref): array
    {
        return self::sisters($bid)[strtolower($ref)] ?? throw new MoveRefused(__('shopmoves.e_sister'));
    }

    /** Goods sent to one place are received by its people (or by someone who has all the places). */
    private function forUs(SisterMove $move, User $user): void
    {
        $for = $move->forPlace();
        if ($for && ! BranchTransfers::mine($user, $for)) {
            throw new MoveRefused(__('shopmoves.e_other_place', ['place' => $move->to_place['name'] ?? '']));
        }
    }

    /** {id, name} of one of our places, as the other side is told. */
    private static function placeOf(?int $location): ?array
    {
        $name = $location ? BusinessLocation::where('id', $location)->value('name') : null;

        return $name === null ? null : ['id' => (string) $location, 'name' => mb_substr(trim((string) $name), 0, 200) ?: (string) $location];
    }

    /** A place as the other side names it. */
    private static function placeSaid($p): ?array
    {
        $id = is_array($p) && is_scalar($p['id'] ?? null) ? trim((string) $p['id']) : '';

        return $id === '' || strlen($id) > 64 ? null : ['id' => $id, 'name' => mb_substr(trim(strip_tags((string) ($p['name'] ?? ''))), 0, 200) ?: $id];
    }

    private function place(int $bid, User $user, int $location): void
    {
        if (! BusinessLocation::where('business_id', $bid)->where('id', $location)->exists() || ! BranchTransfers::mine($user, $location)) {
            throw new MoveRefused(__('lang_v1.purchase_location_invalid'));
        }
    }

    /** What one costs: as the sender says, else (not said, or 0: not known) as this shop knows it. */
    private static function cost(array $l, object $mine): float
    {
        return (float) ($l['cost'] ?? 0) > 0 ? (float) $l['cost'] : (float) $mine->dpp_inc_tax;
    }

    /**
     * Taken back by the sender, but it had been on its way to us: the goods may be here all the same. The console takes that
     * from the owner's warehouse, and from a shop for what it sent of itself.
     */
    public static function late(SisterMove $m): bool
    {
        return $m->direction === 'in' && $m->state === 'cancelled' && $m->sent_at && ! $m->transaction_id && ! $m->early
            && ($m->kind === 'send' || in_array($m->sister_ref, self::warehouses($m->business_id), true)) && Console::speaks($m->business_id);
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
            ->select('v.id', 'v.product_id', 'v.sub_sku', 'v.name as vname', 'p.name', 'p.type', 'p.enable_stock', 'p.is_inactive', 'p.alert_quantity', 'v.dpp_inc_tax', 'v.sell_price_inc_tax', 'u.short_name as unit', 'u.allow_decimal', 'c.name as category');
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
        // "500mg" is two words, so that 500 and 1000 are seen to differ
        $n = fn ($s) => trim(preg_replace(['/[^a-z0-9]+/', '/(?<=\d)(?=[a-z])|(?<=[a-z])(?=\d)/'], ' ', strtolower(Str::ascii((string) $s))));
        $a = $n($a);
        $b = $n($b);
        if ($a === $b || $a === '' || $b === '') {
            return true;
        }
        similar_text($a, $b, $pct);
        if ($pct < 70) {
            return false;
        }
        // nearly the same letters is not enough: "6 places" and "8 places", "grey" and "beige", are two products. When each
        // name has a word the other has nothing like, a person is asked; a word more on one side only is no difference.
        $like = function (string $x, string $y): bool {
            similar_text($x, $y, $p);

            return $x === $y || (! is_numeric($x) && ! is_numeric($y) && $x[0] === $y[0] && $p >= 70);
        };
        $over = function (array $from, array $in) use ($like): int {
            foreach ($from as $k => $w) {
                foreach ($in as $j => $v) {
                    if ($like($w, $v)) {
                        unset($from[$k], $in[$j]);
                        break;
                    }
                }
            }

            return count($from);
        };
        $a = explode(' ', $a);
        $b = explode(' ', $b);

        return ! $over($a, $b) || ! $over($b, $a);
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
