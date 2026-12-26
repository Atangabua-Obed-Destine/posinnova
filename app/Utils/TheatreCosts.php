<?php

namespace App\Utils;

use App\Admission;
use App\AdmissionMoney;
use App\Contact;
use App\Procedure;
use App\ProcedureKit;
use App\SocialCase;
use App\TheatreBooking;
use App\TheatreEstimate;
use App\TheatreKitLine;
use App\TheatreMoney;
use App\Transaction;
use App\Variation;
use App\Ward;
use App\WardStockMove;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: what an operation costs and needs, before, during and after (the steps: App\Utils\TheatreSafety).
 *
 *  - The KIT: each operation of the hospital's list has its own (procedure_kits); a booking receives a copy that can be
 *    changed for this patient. Three habits (kit_mode): the family brings it, the hospital supplies it and bills what was
 *    used, or it is included in the price of the operation. What the family buys at the hospital's own till is recognised.
 *  - The ESTIMATE: what the family is told, kept as it was told (theatre_estimates), with the deposit asked.
 *  - The DEPOSIT: received before the bill exists. A patient in a bed: on the bill of the stay (App\Utils\AdmissionBill).
 *    Otherwise: held on the patient's account for this operation (theatre_money), used on its bill the moment it is
 *    made, carried to the stay when the patient is admitted, or given back.
 *  - USED in theatre: taken from the theatre's cupboard (App\Utils\WardStock), on the patient's bill or included.
 *
 * Nothing here stops an operation: a deposit or a kit not complete is said, and only for a planned operation, when the
 * hospital wants it, a reason is asked. Never for an emergency.
 */
class TheatreCosts
{
    const MODES = ['family', 'hospital', 'included'];

    const MAX_LINES = 60;

    /** Items are still written after the operation, for so many days. */
    const USED_DAYS = 3;

    protected static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('theatre_money') && Schema::hasColumn('theatre_bookings', 'kit_mode');
    }

    // ------------------------------------------------------------------ who may

    /** The money: whoever receives payments. */
    public static function mayCash($u = null): bool
    {
        return ($u ?: auth()->user())->can('sell.payments');
    }

    public static function maySee($u = null): bool
    {
        return TheatreSafety::maySee($u) || self::mayCash($u);
    }

    /** The estimate and the kit of a patient: who books, who operates, the cashier. */
    public static function mayPlan($u = null): bool
    {
        return TheatreSafety::mayBook($u) || TheatreSafety::mayRun($u) || self::mayCash($u);
    }

    /** "It is here": the ward, the theatre, the cashier. */
    public static function mayTick($u = null): bool
    {
        return TheatreSafety::mayPrepare($u) || self::mayCash($u);
    }

    public static function mayUse($u = null): bool
    {
        return TheatreSafety::mayRun($u) || WardStock::mayUse($u);
    }

    /** The kits of the list and the habits of the hospital. */
    public static function mayManage($u = null): bool
    {
        return ($u ?: auth()->user())->can('theatre.manage_catalogue');
    }

    // ------------------------------------------------------------------ the kit

    public static function mode(TheatreBooking $b): string
    {
        $m = $b->kit_mode ?: ClinicSettings::get($b->business_id, 'theatre_kit_mode');

        return in_array($m, self::MODES, true) ? $m : 'family';
    }

    /** Products to choose from, with the price at the pharmacy. */
    public static function findItems($business_id, $q, $limit = 12): array
    {
        $q = trim((string) $q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        return Variation::join('products as p', 'p.id', '=', 'variations.product_id')
            ->where('p.business_id', $business_id)->where('p.is_inactive', 0)->where('p.sku', 'not like', 'SVC-%')->whereNull('variations.deleted_at')
            ->where(fn ($x) => $x->where('p.name', 'like', '%'.$q.'%')->orWhere('variations.sub_sku', 'like', $q.'%'))
            ->orderBy('p.name')->limit($limit)->get(['variations.id', 'variations.name as vname', 'p.name', 'p.type', 'variations.sell_price_inc_tax'])
            ->map(fn ($v) => ['id' => $v->id, 'name' => $v->type === 'variable' && $v->vname !== 'DUMMY' ? $v->name.' - '.$v->vname : $v->name, 'price' => round((float) $v->sell_price_inc_tax, 2), 'words' => (float) $v->sell_price_inc_tax > 0 ? self::money($v->sell_price_inc_tax) : ''])->values()->all();
    }

    /** The same thing on two lists. */
    private static function key($variation_id, $name): string
    {
        return $variation_id ? 'v'.$variation_id : 'n'.mb_strtolower(trim((string) $name));
    }

    /**
     * The lines typed in the editor (JSON: [{v, name, qty, price}]), checked. The same thing twice is one line.
     */
    public static function readLines($business_id, $json): array
    {
        $rows = is_array($json) ? $json : json_decode((string) $json, true);
        if (! is_array($rows)) {
            throw new TheatreException(__('opcost.e_lines'));
        }
        $util = new Util();
        $out = [];
        foreach ($rows as $r) {
            $name = mb_substr(trim((string) ($r['name'] ?? '')), 0, 150);
            $v = null;
            if (! empty($r['v'])) {
                $v = Variation::with('product')->where('id', (int) $r['v'])->whereHas('product', fn ($q) => $q->where('business_id', $business_id))->first();
                if (! $v) {
                    throw new TheatreException(__('opcost.e_item', ['name' => $name ?: '?']));
                }
                $name = mb_substr(WardStock::name($v), 0, 150);
            }
            if ($name === '') {
                continue;
            }
            $qty = str_replace(',', '.', trim((string) ($r['qty'] ?? '')));
            if (! is_numeric($qty) || $qty <= 0 || $qty > 10000) {
                throw new TheatreException(__('opcost.e_qty', ['name' => $name]));
            }
            $price = null;
            if (! $v && trim((string) ($r['price'] ?? '')) !== '') {
                $price = round((float) $util->num_uf($r['price']), 4);
                if ($price < 0 || $price > 100000000) {
                    throw new TheatreException(__('opcost.e_price', ['name' => $name]));
                }
            }
            $k = self::key(optional($v)->id, $name);
            if (isset($out[$k])) {
                $out[$k]['qty'] = round($out[$k]['qty'] + (float) $qty, 2);
                continue;
            }
            $out[$k] = ['variation_id' => optional($v)->id, 'name' => $name, 'qty' => round((float) $qty, 2), 'price' => $price];
        }
        if (count($out) > self::MAX_LINES) {
            throw new TheatreException(__('opcost.e_many', ['n' => self::MAX_LINES]));
        }

        return array_values($out);
    }

    /** The kit of an operation of the list, as written in the editor. */
    public static function saveTemplate(Procedure $p, array $lines): int
    {
        return DB::transaction(function () use ($p, $lines) {
            Procedure::where('id', $p->id)->lockForUpdate()->first();
            $old = ProcedureKit::where('procedure_id', $p->id)->get()->keyBy(fn ($k) => self::key($k->variation_id, $k->name));
            foreach ($lines as $l) {
                $k = self::key($l['variation_id'], $l['name']);
                if (isset($old[$k])) {
                    $old[$k]->update($l);
                    $old->forget($k);
                } else {
                    ProcedureKit::create($l + ['business_id' => $p->business_id, 'procedure_id' => $p->id]);
                }
            }
            $old->each->delete();

            return count($lines);
        });
    }

    /** The kit of another operation added to this one (what it has already is left as it is). */
    public static function copyTemplate(Procedure $from, Procedure $to): int
    {
        $have = ProcedureKit::where('procedure_id', $to->id)->get()->map(fn ($k) => self::key($k->variation_id, $k->name))->all();
        $n = 0;
        foreach (ProcedureKit::where('procedure_id', $from->id)->orderBy('id')->get() as $k) {
            if (! in_array(self::key($k->variation_id, $k->name), $have, true)) {
                ProcedureKit::create(['business_id' => $to->business_id, 'procedure_id' => $to->id, 'variation_id' => $k->variation_id, 'name' => $k->name, 'qty' => $k->qty, 'price' => $k->price]);
                $n++;
            }
        }

        return $n;
    }

    /** A new booking (or one changed to another operation) receives the kit of its operation. */
    public static function giveKit(TheatreBooking $b): void
    {
        if (! self::ready()) {
            return;
        }
        $b->kitLines()->whereNull('got_at')->get()->each->delete(); // what the family already brought stays
        $have = $b->kitLines()->get()->map(fn ($k) => self::key($k->variation_id, $k->name))->all();
        foreach (ProcedureKit::where('procedure_id', $b->procedure_id)->orderBy('id')->get() as $k) {
            if (! in_array(self::key($k->variation_id, $k->name), $have, true)) {
                TheatreKitLine::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'variation_id' => $k->variation_id, 'name' => $k->name, 'qty' => $k->qty, 'price' => $k->price]);
            }
        }
        $b->unsetRelation('kitLines');
    }

    public static function open(TheatreBooking $b): bool
    {
        return in_array($b->status, ['scheduled', 'in_progress'], true);
    }

    /** The kit of this patient, as written in the editor. */
    public static function saveKit(TheatreBooking $b, $mode, array $lines): void
    {
        if (! self::open($b)) {
            throw new TheatreException(__('opcost.e_over'));
        }
        if (! in_array($mode, self::MODES, true)) {
            throw new TheatreException(__('opcost.e_mode'));
        }
        DB::transaction(function () use ($b, $mode, $lines) {
            TheatreBooking::where('id', $b->id)->lockForUpdate()->first();
            $b->update(['kit_mode' => $mode]);
            $old = $b->kitLines()->get()->keyBy(fn ($k) => self::key($k->variation_id, $k->name));
            foreach ($lines as $l) {
                $k = self::key($l['variation_id'], $l['name']);
                if (isset($old[$k])) {
                    $more = $l['qty'] > $old[$k]->qty; // more is needed than what was seen: to look at again
                    $old[$k]->update($l + ($more ? ['got_at' => null, 'got_by' => null] : []));
                    $old->forget($k);
                } else {
                    TheatreKitLine::create($l + ['business_id' => $b->business_id, 'theatre_booking_id' => $b->id]);
                }
            }
            $old->each->delete();
        });
        $b->unsetRelation('kitLines');
    }

    /** "It is here" (or not, after all). $line null: everything. */
    public static function got(TheatreBooking $b, ?int $line, bool $yes, $user_id): void
    {
        if (! self::open($b)) {
            throw new TheatreException(__('opcost.e_over'));
        }
        $list = $b->kitLines()->when($line, fn ($q) => $q->where('id', $line))->get();
        if ($line && $list->isEmpty()) {
            throw new TheatreException(__('opcost.e_gone'));
        }
        foreach ($list as $l) {
            if ($yes !== (bool) $l->got_at) {
                $l->update(['got_at' => $yes ? now() : null, 'got_by' => $yes ? $user_id : null]);
            }
        }
        $b->unsetRelation('kitLines');
    }

    /** What this patient bought at the till since the booking: [variation id => how many]. */
    private static function bought(TheatreBooking $b, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $b->business_id)->where('t.contact_id', $b->contact_id)->where('t.type', 'sell')->where('t.status', 'final')
            ->where('t.transaction_date', '>=', $b->created_at->copy()->subHours(12))->whereIn('l.variation_id', $ids)
            ->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(l.quantity - COALESCE(l.quantity_returned, 0)) as n')->pluck('n', 'l.variation_id')->map(fn ($n) => (float) $n)->all();
    }

    /**
     * The kit as shown: rows (line, unit, price of one or null, total, stock at the pharmacy, bought, state here|bought|missing),
     * total (known prices), unknown (lines without a price), missing (names).
     */
    public static function kit(TheatreBooking $b): array
    {
        $lines = $b->kitLines;
        $ids = $lines->pluck('variation_id')->filter()->all();
        $vars = $ids ? Variation::with('product.unit')->whereIn('id', $ids)->get()->keyBy('id') : collect();
        $stock = $ids ? DB::table('variation_location_details')->whereIn('variation_id', $ids)->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_available) as n')->pluck('n', 'variation_id') : collect();
        $bought = self::bought($b, $ids);
        $rows = $missing = [];
        $total = 0;
        $unknown = 0;
        foreach ($lines as $l) {
            $v = $l->variation_id ? ($vars[$l->variation_id] ?? null) : null;
            $price = $v ? WardStock::price($v) : $l->price;
            $price = $price > 0 ? (float) $price : null;
            $n = $l->variation_id ? (float) ($bought[$l->variation_id] ?? 0) : 0;
            $state = $l->got_at ? 'here' : ($l->variation_id && $n >= $l->qty ? 'bought' : 'missing');
            if ($state === 'missing') {
                $missing[] = $l->name;
            }
            if ($price === null) {
                $unknown++;
            } else {
                $total += $price * $l->qty;
            }
            $rows[] = ['line' => $l, 'unit' => $v ? WardStock::unit($v) : '', 'price' => $price, 'total' => $price === null ? null : round($price * $l->qty, 2),
                'stock' => $v && optional($v->product)->enable_stock ? max(0, round((float) ($stock[$l->variation_id] ?? 0), 2)) : null, 'sold' => (bool) $v, 'bought' => $n, 'state' => $state];
        }

        return ['mode' => self::mode($b), 'rows' => $rows, 'total' => round($total, 2), 'unknown' => $unknown, 'missing' => $missing];
    }

    // ------------------------------------------------------------------ the estimate

    /** Wards with a price for a day, for the nights of the estimate. */
    public static function wards($business_id)
    {
        return Ward::forBusiness($business_id)->active()->where('daily_rate', '>', 0)->orderBy('name')->get(['id', 'name', 'daily_rate']);
    }

    /** What an estimate would say with these choices ($in: nights, ward_id, other[label][], other[amount][]), not saved. */
    public static function calculate(TheatreBooking $b, array $in): array
    {
        $util = new Util();
        $lines = [];
        $err = [];
        $add = function ($kind, $label, $amount, $more = []) use (&$lines) {
            if ($amount > 0) {
                $lines[] = ['kind' => $kind, 'label' => $label, 'amount' => round($amount, 2)] + $more;
            }
        };
        $add('operation', $b->procedure_name, (float) $b->fee);
        $add('anaesthesia', '', (float) $b->anaesthesia_fee);
        $kit = self::kit($b);
        if ($kit['mode'] === 'hospital') {
            $add('kit', '', $kit['total']);
        }
        $nights = trim((string) ($in['nights'] ?? ''));
        if ($nights !== '' && (! ctype_digit($nights) || (int) $nights > 365)) {
            $err['nights'] = __('opcost.e_nights');
        } elseif ((int) $nights > 0) {
            $w = Ward::forBusiness($b->business_id)->find((int) ($in['ward_id'] ?? 0));
            if (! $w) {
                $err['nights'] = __('opcost.e_ward');
            } else {
                $add('nights', $w->name, (int) $nights * (float) $w->daily_rate, ['n' => (int) $nights, 'rate' => (float) $w->daily_rate, 'ward_id' => $w->id]);
            }
        }
        foreach ((array) ($in['other']['label'] ?? []) as $i => $label) {
            $label = mb_substr(trim((string) $label), 0, 150);
            $raw = trim((string) ($in['other']['amount'][$i] ?? ''));
            if ($raw === '' || (float) $util->num_uf($raw) === 0.0) {
                if ($label !== '' && $raw === '') {
                    $err['other'] = __('opcost.e_other');
                }
                continue; // (0 = left out)
            }
            $amount = (float) $util->num_uf($raw);
            if ($label === '' || $amount < 0 || $amount > 100000000) {
                $err['other'] = __('opcost.e_other');
            } else {
                $add('other', $label, $amount);
            }
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        $total = round(array_sum(array_column($lines, 'amount')), 2);
        $cover = $total > 0 ? ClinicInsurance::coverFor($b->business_id, $b->contact_id) : null;
        $insurer = $cover ? round($total * $cover['pct'] / 100, 2) : 0;

        return ['lines' => $lines, 'total' => $total, 'insurer_total' => $insurer, 'insurer' => $cover ? $cover['insurer']->name.' ('.ClinicInsurance::pct($cover['pct']).'%)' : null,
            'patient' => round($total - $insurer, 2), 'kit_total' => $kit['mode'] === 'family' ? $kit['total'] : 0, 'kit_unknown' => $kit['mode'] === 'included' ? 0 : $kit['unknown'], 'kit_mode' => $kit['mode']];
    }

    /** What the form begins with: the last estimate, or what the booking already says (blood asked for, the ward of the stay). */
    public static function start(TheatreBooking $b): array
    {
        $e = $b->estimates->first();
        $stay = self::stay($b);
        $other = [];
        if ($e) {
            $n = collect($e->lines)->firstWhere('kind', 'nights');
            foreach ($e->lines as $l) {
                if ($l['kind'] === 'other') {
                    $other[] = ['label' => $l['label'], 'amount' => $l['amount']];
                }
            }

            return ['nights' => $n['n'] ?? 0, 'ward_id' => $n['ward_id'] ?? optional($stay)->ward_id, 'other' => $other, 'deposit' => $e->deposit, 'note' => $e->note];
        }
        if ($b->blood_units) {
            $fees = (array) ClinicSettings::get($b->business_id, 'blood_fees');
            $fee = (float) ($fees['red']['full'] ?? 0 ?: ($fees['whole']['full'] ?? 0));
            $other[] = ['label' => trans_choice('opcost.blood', $b->blood_units, ['n' => $b->blood_units]), 'amount' => $fee > 0 ? $fee * $b->blood_units : ''];
        }

        return ['nights' => 0, 'ward_id' => optional($stay)->ward_id, 'other' => $other, 'deposit' => null, 'note' => ''];
    }

    /** The deposit the hospital asks by habit on this amount, rounded up to 500. */
    public static function usualDeposit($business_id, $patient): float
    {
        $pct = max(0, min(100, (float) ClinicSettings::get($business_id, 'theatre_deposit_pct')));

        return $pct > 0 && $patient > 0 ? min((float) $patient, ceil($patient * $pct / 100 / 500) * 500) : 0.0;
    }

    public static function estimate(TheatreBooking $b, array $in, $user_id): TheatreEstimate
    {
        if (! self::open($b)) {
            throw new TheatreException(__('opcost.e_over'));
        }
        $c = self::calculate($b, $in);
        if ($c['total'] <= 0 && $c['kit_total'] <= 0) {
            throw new TheatreException(__('opcost.e_nothing'));
        }
        $deposit = trim((string) ($in['deposit'] ?? '')) === '' ? 0.0 : round((float) (new Util())->num_uf($in['deposit']), 2);
        if (! empty($in['deposit_auto'])) { // the box was left as proposed: on the total saved here, not the one last shown
            $deposit = self::usualDeposit($b->business_id, $c['patient']);
        }
        if ($deposit < 0 || $deposit > $c['patient'] + 0.004) {
            throw TheatreException::items(['deposit' => __('opcost.e_deposit', ['max' => self::money($c['patient'])])]);
        }

        return DB::transaction(function () use ($b, $c, $in, $deposit, $user_id) {
            TheatreBooking::where('id', $b->id)->lockForUpdate()->first();
            $note = trim((string) ($in['note'] ?? ''));
            $e = TheatreEstimate::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'procedure_id' => $b->procedure_id, 'ref_no' => $b->ref_no.'-'.($b->estimates()->count() + 1),
                'lines' => $c['lines'], 'total' => $c['total'], 'insurer_total' => $c['insurer_total'], 'insurer' => $c['insurer'], 'kit_total' => $c['kit_total'], 'deposit' => $deposit,
                'note' => $note !== '' ? mb_substr($note, 0, 500) : null, 'created_by' => $user_id]);
            $b->update(['deposit_asked' => $deposit]);
            $b->unsetRelation('estimates');

            return $e;
        });
    }

    // ------------------------------------------------------------------ the deposit

    public static function money($n): string
    {
        return (new Util())->num_f($n, true);
    }

    private static function stay(TheatreBooking $b): ?Admission
    {
        return WardCare::activeAdmission($b->business_id, $b->contact_id);
    }

    /** Money held on the patient's account for this operation (not what went on the bill of a stay). */
    public static function held(TheatreBooking $b): float
    {
        $used = $b->money->where('kind', 'used')->pluck('transaction_payment_id')->filter();
        $alive = $used->isEmpty() ? [] : \App\TransactionPayment::whereIn('id', $used)->pluck('id')->all(); // (an invoice deleted since gives its money back)

        return max(0, round($b->money->sum(function ($m) use ($alive) {
            if ($m->kind === 'deposit') {
                return $m->admission_id ? 0 : $m->amount;
            }

            return $m->kind === 'used' && ! in_array((int) $m->transaction_payment_id, $alive) ? 0 : -$m->amount;
        }), 4));
    }

    /**
     * Where the deposit stands: asked, given, left, held (for this operation, on no stay), stay (the active one),
     * state: none (nothing asked) | ok | agreed (a payment agreement was given) | part | nothing.
     */
    public static function deposit(TheatreBooking $b): array
    {
        $asked = (float) $b->deposit_asked;
        $given = $b->money->sum(fn ($m) => $m->kind === 'deposit' ? $m->amount : ($m->kind === 'refund' ? -$m->amount : 0));
        foreach ($b->money->filter(fn ($m) => $m->admission_id)->groupBy('admission_id') as $aid => $rows) { // given back later by the cashier of the stay
            $back = (float) AdmissionMoney::where('admission_id', $aid)->where('kind', 'refund')->where('created_at', '>=', $rows->min('created_at'))->sum('amount');
            $given -= min($back, $rows->sum('amount'));
        }
        $given = max(0, $given);
        $stay = self::open($b) ? self::stay($b) : null;
        if ($stay && $asked > 0) {
            $given = max($given, (float) $stay->credit); // a deposit taken at the admission serves too
        }
        $left = max(0, round($asked - $given, 2));
        $state = $asked <= 0 ? 'none' : ($left <= 0.004 ? 'ok' : (self::agreed($b) ? 'agreed' : ($given > 0.004 ? 'part' : 'nothing')));

        return ['asked' => $asked, 'given' => round($given, 2), 'left' => $left, 'held' => self::held($b), 'stay' => $stay, 'state' => $state];
    }

    /** Somebody in charge agreed that this patient pays otherwise (App\Utils\SocialHelp), for this operation. */
    private static function agreed(TheatreBooking $b): bool
    {
        return SocialHelp::available() && SocialCase::forBusiness($b->business_id)->where('contact_id', $b->contact_id)->where('status', 'approved')
            ->where('decided_at', '>=', $b->created_at->copy()->subDays(7))->exists();
    }

    private static function checkMoney($business_id, $amount, $method): float
    {
        $amount = round((float) $amount, 4);
        if ($amount <= 0) {
            throw TheatreException::items(['amount' => __('inpatient.err_amount')]);
        }
        if (! array_key_exists($method, (new TransactionUtil())->payment_types(null, false, $business_id)) || $method === 'advance') {
            throw TheatreException::items(['method' => __('inpatient.err_method')]);
        }

        return $amount;
    }

    private static function forOp(TheatreBooking $b, $note = ''): string
    {
        $note = trim((string) $note);

        return mb_substr(__('opcost.for_op', ['op' => $b->procedure_name, 'ref' => $b->ref_no]).($note !== '' ? ' · '.$note : ''), 0, 180);
    }

    /** Received by the cashier for this operation. $token: of the window, so that pressing twice is one payment. */
    public static function receive(TheatreBooking $b, $amount, $method, $note, $user_id, array $extra = [], $token = null): string
    {
        $amount = self::checkMoney($b->business_id, $amount, $method);
        $token = $token ? mb_substr(preg_replace('/\W/', '', (string) $token), 0, 40) : null;

        return DB::transaction(function () use ($b, $amount, $method, $note, $user_id, $extra, $token) {
            $b = TheatreBooking::lockForUpdate()->findOrFail($b->id);
            if (! self::open($b)) {
                throw new TheatreException(__('opcost.e_paid_elsewhere'));
            }
            if ($token && TheatreMoney::where('theatre_booking_id', $b->id)->where('token', $token)->exists()) {
                throw new TheatreException(__('opcost.e_twice'));
            }
            $stay = self::stay($b);
            $bill = new AdmissionBill();
            if ($stay) {
                $r = $bill->receive($stay, $amount, $method, self::forOp($b, $note), $user_id, 'deposit', $extra);
                [$ref, $pid] = [$r['ref'], null];
            } else {
                $p = $bill->holdMoney($b->business_id, $b->contact_id, $amount, $method, self::forOp($b, $note), $user_id, $extra);
                ClinicCashier::postToRegister($user_id, null, $method, $amount);
                [$ref, $pid] = [$p->payment_ref_no, $p->id];
            }
            $note = trim((string) $note);
            TheatreMoney::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'kind' => 'deposit', 'amount' => $amount, 'method' => $method, 'admission_id' => optional($stay)->id,
                'transaction_payment_id' => $pid, 'ref' => $ref, 'note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'token' => $token, 'created_by' => $user_id]);

            return __('opcost.deposit_taken', ['amount' => self::money($amount), 'ref' => $ref]);
        });
    }

    /** Held money given back (cancelled, or too much). What went on a stay is given back there. */
    public static function refund(TheatreBooking $b, $amount, $method, $note, $user_id): string
    {
        $amount = self::checkMoney($b->business_id, $amount, $method);

        return DB::transaction(function () use ($b, $amount, $method, $note, $user_id) {
            $b = TheatreBooking::lockForUpdate()->findOrFail($b->id);
            $contact = Contact::lockForUpdate()->findOrFail($b->contact_id);
            $max = max(0, min(self::held($b), round((float) $contact->balance, 4)));
            if ($amount > $max + 0.004) {
                throw TheatreException::items(['amount' => __('inpatient.err_refund_more', ['amount' => self::money($max)])]);
            }
            $note = trim((string) $note);
            $p = (new AdmissionBill())->giveBack($b->business_id, $contact, $amount, $method, __('inpatient.money_refund').' · '.self::forOp($b, $note), $user_id);
            TheatreMoney::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'kind' => 'refund', 'amount' => $amount, 'method' => $method, 'transaction_payment_id' => $p->id,
                'ref' => $p->payment_ref_no, 'note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'created_by' => $user_id]);

            return __('inpatient.refund_done', ['amount' => self::money($amount), 'ref' => $p->payment_ref_no]);
        });
    }

    /** The invoices of this operation: its fee, what was used from the cupboard. */
    public static function invoices(TheatreBooking $b)
    {
        $ids = WardStockMove::valid()->where('theatre_booking_id', $b->id)->whereNotNull('transaction_id')->pluck('transaction_id')->push($b->fee_transaction_id)->filter()->unique();
        $tu = new TransactionUtil();

        return $ids->isEmpty() ? collect() : Transaction::where('business_id', $b->business_id)->where('type', 'sell')->where('status', 'final')->whereIn('id', $ids)->orderBy('id')->get()
            ->each(function ($t) use ($tu) {
                $t->paid_amount = (float) $tu->getTotalPaid($t->id);
                $t->due = max(0, round((float) $t->final_total - $t->paid_amount, 4));
            });
    }

    /** The money held pays the bill of the operation, the moment the bill is made. */
    public static function useHeld(TheatreBooking $b, $user_id): float
    {
        if (! self::ready()) {
            return 0;
        }

        return DB::transaction(function () use ($b, $user_id) {
            $b = TheatreBooking::lockForUpdate()->findOrFail($b->id);
            $held = self::held($b);
            $used = 0;
            if ($held <= 0.004) {
                return 0;
            }
            foreach (self::invoices($b)->filter(fn ($t) => $t->due > 0.004) as $inv) {
                $take = round(min($held - $used, $inv->due, (float) Contact::where('id', $b->contact_id)->value('balance')), 4);
                if ($take <= 0.004) {
                    break;
                }
                $p = (new AdmissionBill())->payFromHeld(Transaction::find($inv->id), $take, $b->ref_no, $user_id);
                TheatreMoney::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'kind' => 'used', 'amount' => $take, 'method' => 'advance', 'transaction_payment_id' => $p->id, 'ref' => $inv->invoice_no, 'created_by' => $user_id]);
                $used = round($used + $take, 4);
            }

            return $used;
        });
    }

    /**
     * The patient comes to stay: an operation planned before is of this stay (its ward gets the patient ready), and the
     * money held for it goes on the bill of the stay.
     */
    public static function toStay(Admission $a): void
    {
        if (! self::ready() || $a->status !== 'active') {
            return;
        }
        $list = TheatreBooking::forBusiness($a->business_id)->where('contact_id', $a->contact_id)->whereIn('status', ['scheduled', 'in_progress'])
            ->whereBetween('scheduled_at', [now()->subDays(2), now()->addDays(60)])->with('money')->get();
        foreach ($list as $b) {
            if (! $b->admission_id || Admission::where('id', $b->admission_id)->value('status') !== 'active') {
                $b->update(['admission_id' => $a->id, 'visit_id' => $a->visit_id ?: $b->visit_id]);
            }
            $held = min(self::held($b), (float) Contact::where('id', $a->contact_id)->value('balance'));
            if ($held <= 0.004) {
                continue;
            }
            $by = $a->admitted_by ?: $b->created_by;
            $last = $b->money->where('kind', 'deposit')->last();
            TheatreMoney::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'kind' => 'moved', 'amount' => $held, 'admission_id' => $a->id, 'ref' => $a->ref_no, 'created_by' => $by]);
            AdmissionMoney::create(['business_id' => $a->business_id, 'admission_id' => $a->id, 'kind' => 'deposit', 'amount' => $held, 'method' => optional($last)->method, 'transaction_payment_id' => optional($last)->transaction_payment_id,
                'ref' => optional($last)->ref, 'note' => self::forOp($b), 'created_by' => $by]);
            Admission::where('id', $a->id)->update(['credit' => DB::raw('credit + '.(float) $held), 'deposit_amount' => DB::raw('deposit_amount + '.(float) $held)]);
        }
    }

    // ------------------------------------------------------------------ used in theatre

    /** The cupboard of the theatre (a ward chosen by the person in charge), or null. */
    public static function cupboard($business_id): ?Ward
    {
        $id = (int) ClinicSettings::get($business_id, 'theatre_ward_id');

        return $id && WardStock::on($business_id) ? Ward::forBusiness($business_id)->active()->find($id) : null;
    }

    /** What is in it, the kit of this operation first: rows of WardStock::cupboard + need (how many the kit says). */
    public static function shelf(TheatreBooking $b): array
    {
        $w = self::cupboard($b->business_id);
        if (! $w) {
            return [];
        }
        $need = $b->kitLines->whereNotNull('variation_id')->pluck('qty', 'variation_id')->all();
        $rows = array_values(array_filter(WardStock::cupboard($w), fn ($r) => $r['usable'] > 0));
        foreach ($rows as &$r) {
            $r['need'] = (float) ($need[$r['v']] ?? 0);
        }
        unset($r);
        usort($rows, fn ($x, $y) => [$y['need'] > 0, $x['name']] <=> [$x['need'] > 0, $y['name']]);

        return $rows;
    }

    /** May what was used be written now? From the check before anaesthesia until some days after the end. */
    public static function takesUse(TheatreBooking $b): bool
    {
        return $b->status === 'in_progress' || ($b->status === 'scheduled' && $b->checks->contains('step', 'sign_in'))
            || ($b->status === 'completed' && $b->ended_at && $b->ended_at->gt(now()->subDays(self::USED_DAYS)));
    }

    /** What was taken from the cupboard for this operation. */
    public static function used(TheatreBooking $b)
    {
        return WardStockMove::valid()->where('theatre_booking_id', $b->id)->whereIn('kind', ['use', 'lend'])->with(['variation.product.unit', 'doneBy'])->orderBy('id')->get();
    }

    /** Writes what was used. $in: item_{variation} = how many, how_{variation} = bill | lend | free, note, why, token. */
    public static function useItems(TheatreBooking $b, array $in, $user_id): string
    {
        if (! self::takesUse($b)) {
            throw new TheatreException(__('opcost.e_use_when'));
        }
        $w = self::cupboard($b->business_id);
        if (! $w) {
            throw new TheatreException(__('opcost.no_cupboard'));
        }
        $included = self::mode($b) === 'included';
        $lines = [];
        foreach ($in as $k => $q) {
            if (preg_match('/^item_(\d+)$/', (string) $k, $m) && trim((string) $q) !== '') {
                $how = $in['how_'.$m[1]] ?? '';
                $lines[] = ['v' => (int) $m[1], 'qty' => str_replace(',', '.', trim((string) $q)), 'how' => in_array($how, WardStock::HOWS, true) ? $how : ($included ? 'free' : 'bill')];
            }
        }
        $token = 'op'.$b->id.'-'.mb_substr(preg_replace('/\W/', '', (string) ($in['token'] ?? '')), 0, 40);
        $note = trim((string) ($in['note'] ?? ''));

        return DB::transaction(function () use ($b, $w, $lines, $note, $in, $user_id, $token, $included) {
            TheatreBooking::where('id', $b->id)->lockForUpdate()->first();
            if (WardStockMove::where('theatre_booking_id', $b->id)->where('token', $token)->exists()) {
                throw new TheatreException(__('opcost.e_twice')); // pressed twice: the first one is written
            }
            try {
                $r = WardStock::useFor($w, $b->contact_id, $lines, self::forOp($b, $note), $in['why'] ?? '', $user_id, $token, null, $b, $included);
            } catch (WardStockException $e) {
                if ($e->ask) {
                    throw TheatreException::ask((array) $e->ask, true);
                }
                throw new TheatreException($e->getMessage());
            }
            if (! self::stay($b)) {
                self::useHeld($b, $user_id);
            }
            StaffShares::refresh($b);

            return $r['invoice'] ? __('opcost.used_billed', ['total' => self::money($r['total'])]) : __('opcost.used_free');
        });
    }

    /** Written by mistake: everything written with it goes back in the cupboard, its bill is cancelled, the deposit is free again. */
    public static function crossOut(TheatreBooking $b, WardStockMove $m, $why, $user_id): void
    {
        DB::transaction(function () use ($b, $m, $why, $user_id) {
            TheatreBooking::where('id', $b->id)->lockForUpdate()->first();
            if ($m->transaction_id && ! $m->voided_at) { // paid by the deposit itself: undone first
                foreach (\App\TransactionPayment::where('transaction_id', $m->transaction_id)->where('method', 'advance')->get() as $p) {
                    $row = TheatreMoney::where('theatre_booking_id', $b->id)->where('kind', 'used')->where('transaction_payment_id', $p->id)->first();
                    if ($row) {
                        \App\TransactionPayment::deletePayment($p);
                        $row->delete();
                    }
                }
            }
            try {
                WardStock::void($m, $why, $user_id);
            } catch (WardStockException $e) {
                throw new TheatreException($e->getMessage());
            }
            self::useHeld($b, $user_id); // (the other bills of the operation)
            StaffShares::refresh($b);
        });
    }

    /** Why this payment is not deleted from the lists of payments: it belongs to the money of an operation. */
    public static function paymentBlocker($payment): ?string
    {
        if (! self::ready()) {
            return null;
        }
        $m = TheatreMoney::where('business_id', $payment->business_id)->where('transaction_payment_id', $payment->id)->first();
        $b = $m ? TheatreBooking::withTrashed()->find($m->theatre_booking_id) : null;

        return $b ? __('opcost.e_payment', ['ref' => $b->ref_no, 'op' => $b->procedure_name]) : null;
    }

    /** An operation finished (or going on) with a cupboard to take from, and nothing written. */
    public static function nothingUsed(TheatreBooking $b): bool
    {
        return in_array($b->status, ['in_progress', 'completed'], true) && self::takesUse($b) && self::mode($b) !== 'family' && self::cupboard($b->business_id)
            && ! WardStockMove::valid()->where('theatre_booking_id', $b->id)->exists();
    }

    // ------------------------------------------------------------------ said on the other pages

    /** On the programme, for an operation to come: [[words, colour], ...]. */
    public static function badges(TheatreBooking $b): array
    {
        if (! self::ready() || $b->status !== 'scheduled') {
            return [];
        }
        $out = [];
        $d = self::deposit($b);
        if (in_array($d['state'], ['part', 'nothing'], true)) {
            $out[] = [__('opcost.b_deposit', ['got' => self::money($d['given']), 'asked' => self::money($d['asked'])]), 'mc-amber'];
        } elseif ($d['state'] !== 'none') {
            $out[] = [__('opcost.b_deposit_'.$d['state']), 'mc-green'];
        }
        if ($b->kitLines->isNotEmpty() && self::mode($b) === 'family') {
            $k = self::kit($b);
            $n = count($k['rows']);
            $out[] = $k['missing'] ? [__('opcost.b_kit', ['got' => $n - count($k['missing']), 'n' => $n]), 'mc-amber'] : [__('opcost.b_kit_ok'), 'mc-green'];
        }

        return $out;
    }

    /** Asked before a planned operation goes on, when the hospital wants it: the words, or null. */
    public static function depositWorry(TheatreBooking $b): ?string
    {
        if (! self::ready() || $b->urgency !== 'planned' || ! ClinicSettings::get($b->business_id, 'theatre_deposit_ask')) {
            return null;
        }
        $d = self::deposit($b);

        return in_array($d['state'], ['part', 'nothing'], true) ? __('opcost.q_deposit', ['got' => self::money($d['given']), 'asked' => self::money($d['asked'])]) : null;
    }

    /** For the cashier: operations to come, money held for operations that are over or will not happen, finished ones with nothing written. */
    public static function board($business_id): array
    {
        $with = ['patient.patientDetails', 'money', 'kitLines', 'estimates', 'checks', 'admission.ward'];
        $next = TheatreBooking::forBusiness($business_id)->whereIn('status', ['scheduled', 'in_progress'])->where('scheduled_at', '>=', now()->subDays(7))->with($with)->orderBy('scheduled_at')->limit(150)->get();
        $ids = TheatreMoney::where('business_id', $business_id)->where('kind', 'deposit')->whereNull('admission_id')->distinct()->pluck('theatre_booking_id');
        $held = TheatreBooking::forBusiness($business_id)->whereIn('id', $ids)->whereIn('status', ['cancelled', 'completed'])->with($with)->orderByDesc('id')->limit(300)->get()->filter(fn ($b) => self::held($b) > 0.004)->values();
        $blank = self::cupboard($business_id) ? TheatreBooking::forBusiness($business_id)->where('status', 'completed')->where('ended_at', '>=', now()->subDays(self::USED_DAYS))->with($with)->orderByDesc('ended_at')->get()->filter(fn ($b) => self::nothingUsed($b))->values() : collect();

        return ['next' => $next, 'held' => $held, 'blank' => $blank];
    }

    /** Operations of one patient that concern the cashier: to come, or with money still held. */
    public static function ofPatient($business_id, $contact_id)
    {
        if (! self::ready() || ! ClinicSettings::sectionOn($business_id, 'theatre')) {
            return collect();
        }

        return TheatreBooking::forBusiness($business_id)->where('contact_id', $contact_id)->with(['money', 'kitLines', 'patient', 'estimates', 'checks'])->orderByDesc('scheduled_at')->limit(15)->get()
            ->filter(fn ($b) => self::open($b) || self::held($b) > 0.004)->values();
    }

    /** The words of a line of the estimate, in the reader's language. */
    public static function lineName(array $l): string
    {
        switch ($l['kind']) {
            case 'operation':
                return __('opcost.l_operation', ['op' => $l['label']]);
            case 'nights':
                return trans_choice('opcost.l_nights', $l['n'], ['n' => $l['n'], 'ward' => $l['label'], 'rate' => self::money($l['rate'])]);
            case 'anaesthesia':
            case 'kit':
                return __('opcost.l_'.$l['kind']);
        }

        return $l['label'];
    }

    /** The estimate in a few lines, for the family's telephone. */
    public static function message(TheatreBooking $b, TheatreEstimate $e): string
    {
        $c = [__('opcost.wa_hello', ['patient' => optional($b->patient)->name, 'op' => $b->procedure_name, 'date' => $b->scheduled_at->format('d/m/Y')])];
        foreach ($e->lines as $l) {
            $c[] = '- '.self::lineName($l).': '.self::money($l['amount']);
        }
        $c[] = __('opcost.total').': '.self::money($e->total);
        if ($e->insurer_total > 0) {
            $c[] = $e->insurer.': -'.self::money($e->insurer_total);
            $c[] = __('opcost.family_pays').': '.self::money($e->total - $e->insurer_total);
        }
        if ($e->kit_total > 0) {
            $c[] = __('opcost.kit_to_buy').': '.self::money($e->kit_total);
        }
        if ($e->deposit > 0) {
            $c[] = __('opcost.deposit_before').': '.self::money($e->deposit);
        }
        $c[] = __('opcost.may_change');

        return implode("\n", $c);
    }
}
