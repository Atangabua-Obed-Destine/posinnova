<?php

namespace App\Utils;

use App\Admission;
use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\Transaction;
use App\User;
use App\Variation;
use App\VariationLocationDetails;
use App\Visit;
use App\Ward;
use App\WardStockBatch;
use App\WardStockItem;
use App\WardStockMove;
use App\WardStockRequest;
use App\WardStockRequestLine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the ward cupboard (stock of the ward).
 *
 * A ward keeps a few items (drips, cannulas, syringes, emergency medicines...) for the patients, above all at night
 * and for a patient whose family has not bought the prescription yet.
 *  - The ward asks the pharmacy; the pharmacy gives (the items leave the pharmacy's stock as a department issue, from
 *    its batches like a sale, so the expiry dates come with them); the ward confirms what arrived.
 *  - Used for a patient: on his bill at the pharmacy's price (his insurance pays its part), lent (the family brings
 *    the same back) or, for what the ward does not charge (gloves...), free.
 *  - Counted (at the handover of a shift), taken out (expired, broken, lost), sent to another ward at night, sent
 *    back to the pharmacy (back on the shelf or to destroy).
 * Every movement is a ward_stock_moves line; what is in the cupboard now is ward_stock_batches.
 */
class WardStock
{
    const SOON_DAYS = 60;          // expires within: shown on the cupboard

    const WARN_DAYS = 30;          // expires within: told in the bubble

    const LOAN_DAYS = 2;           // lent for longer: told in the bubble

    const VOID_HOURS = 24;         // a nurse crosses out her own line within

    const HOWS = ['bill', 'lend', 'free'];

    const LESS = ['used', 'broken', 'expired', 'lost', 'other']; // a count found fewer

    const MORE = ['back', 'found', 'other'];                       // a count found more

    const TAKE_OUT = ['expired', 'broken', 'lost', 'other'];

    const BACK_WHY = ['not_needed', 'expiring', 'expired', 'damaged', 'other'];

    public static function ready(): bool
    {
        static $ok = null;

        return $ok ?? ($ok = Schema::hasTable('ward_stock_moves'));
    }

    public static function on($business_id): bool
    {
        $mods = session('business.enabled_modules', []);

        return self::ready() && is_array($mods) && in_array('hospital', $mods) && ClinicSettings::sectionOn($business_id, 'wards');
    }

    // ------------------------------------------------------------------ who

    private static function u($user)
    {
        return $user ?: auth()->user();
    }

    /** Nurses: use, lend, ask the pharmacy, confirm, count, send. */
    public static function mayUse($user = null): bool
    {
        $u = self::u($user);

        return $u && ($u->can('nursing.record_medication') || $u->can('nursing.chart_vitals') || $u->can('ward.manage'));
    }

    /** The pharmacy: gives to the wards, takes back. */
    public static function mayIssue($user = null): bool
    {
        $u = self::u($user);

        return $u && ($u->can('prescription.dispense') || $u->can('department_issue.create'));
    }

    /** What a ward keeps, how many, billed or not: the ward's manager or the pharmacy. */
    public static function mayManage($user = null): bool
    {
        $u = self::u($user);

        return $u && ($u->can('ward.manage') || self::mayIssue($u));
    }

    public static function maySee($user = null): bool
    {
        return self::mayUse($user) || self::mayIssue($user);
    }

    public static function mayVoid(WardStockMove $m, $user = null): bool
    {
        $u = self::u($user);
        if (! $u || $m->voided_at || ! in_array($m->kind, ['use', 'lend', 'back', 'bill', 'loss'], true)) {
            return false;
        }

        return $u->can('ward.manage') || ((int) $m->done_by === (int) $u->id && $m->done_at->gt(now()->subHours(self::VOID_HOURS)));
    }

    // ------------------------------------------------------------------ reading

    public static function wards($business_id)
    {
        return Ward::forBusiness($business_id)->active()->orderBy('name')->get(['id', 'name', 'location_id', 'department_id']);
    }

    /** The name of an item as the pharmacy calls it. */
    public static function name($v): string
    {
        $v = $v instanceof Variation ? $v : Variation::with('product')->find($v);
        if (! $v || ! $v->product) {
            return '?';
        }

        return $v->product->type === 'variable' && $v->name && $v->name !== 'DUMMY' ? $v->product->name.' - '.$v->name : $v->product->name;
    }

    public static function unit($v): string
    {
        $p = optional($v)->product;

        return (string) optional(optional($p)->unit)->short_name;
    }

    /** The patient's price of one (the pharmacy's selling price). */
    public static function price(Variation $v): float
    {
        return round((float) $v->sell_price_inc_tax, 4);
    }

    /** What one cost the pharmacy. */
    public static function cost(Variation $v): float
    {
        return round((float) ($v->dpp_inc_tax ?: $v->default_purchase_price), 4);
    }

    public static function qty($n): string
    {
        $n = round((float) $n, 2);

        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    public static function money($business_id, $amount): string
    {
        return number_format(round((float) $amount), 0, '.', ',').' '.(session('currency.symbol') ?: '');
    }

    /** What is in the cupboard: [variation id => qty]. */
    public static function onHand($ward_id): array
    {
        return WardStockBatch::where('ward_id', $ward_id)->where('qty', '>', 0)->groupBy('variation_id')
            ->selectRaw('variation_id, SUM(qty) q')->pluck('q', 'variation_id')->map(fn ($q) => round((float) $q, 2))->all();
    }

    /** Asked and not arrived yet: [variation id => qty]. */
    public static function onTheWay($ward_id): array
    {
        return WardStockRequestLine::join('ward_stock_requests as r', 'r.id', '=', 'ward_stock_request_lines.request_id')
            ->where('r.ward_id', $ward_id)->where('r.kind', 'ask')->whereIn('r.status', ['sent', 'issued'])
            ->groupBy('ward_stock_request_lines.variation_id')
            ->selectRaw('ward_stock_request_lines.variation_id v, SUM(CASE WHEN r.status = "issued" THEN COALESCE(issued_qty, 0) ELSE asked_qty END) q')
            ->pluck('q', 'v')->map(fn ($q) => round((float) $q, 2))->all();
    }

    public static function askAt(WardStockItem $i): float
    {
        return $i->ask_at !== null ? (float) $i->ask_at : floor((float) $i->keep_qty / 2);
    }

    /**
     * The cupboard of a ward, one row an item: what it keeps and what is in it.
     * [v, name, unit, have, keep, ask_at, low, out, soon (date), expired (qty), on_way, bill, price, cost, value, batches, item]
     */
    public static function cupboard(Ward $w): array
    {
        $items = WardStockItem::where('ward_id', $w->id)->where('active', 1)->get()->keyBy('variation_id');
        $batches = WardStockBatch::where('ward_id', $w->id)->where('qty', '>', 0)->orderByRaw('expiry IS NULL, expiry')->orderBy('id')->get()->groupBy('variation_id');
        $vids = $items->keys()->merge($batches->keys())->unique()->all();
        $vars = Variation::with('product.unit')->whereIn('id', $vids ?: [0])->get()->keyBy('id');
        $way = self::onTheWay($w->id);
        $today = Carbon::today();
        $rows = [];
        foreach ($vids as $vid) {
            $v = $vars->get($vid);
            if (! $v || ! $v->product) {
                continue;
            }
            $i = $items->get($vid);
            $bs = $batches->get($vid, collect());
            $have = round((float) $bs->sum('qty'), 2);
            $expired = round((float) $bs->filter(fn ($b) => $b->expiry && $b->expiry->lt($today))->sum('qty'), 2);
            $good = $bs->filter(fn ($b) => ! $b->expiry || $b->expiry->gte($today));
            $first = optional($good->first(fn ($b) => $b->expiry))->expiry;
            $keep = $i ? (float) $i->keep_qty : 0;
            $ask = $i ? self::askAt($i) : 0;
            $rows[] = [
                'v' => (int) $vid, 'p' => (int) $v->product_id, 'name' => self::name($v), 'unit' => self::unit($v), 'have' => $have, 'usable' => round($have - $expired, 2),
                'keep' => $keep, 'ask_at' => $ask, 'low' => $i && $keep > 0 && $have - $expired <= $ask, 'out' => $have - $expired <= 0,
                'soon' => $first && $first->lte($today->copy()->addDays(self::SOON_DAYS)) ? $first : null, 'expired' => $expired,
                'on_way' => (float) ($way[$vid] ?? 0), 'bill' => $i ? (bool) $i->bill : true, 'price' => self::price($v), 'cost' => self::cost($v),
                'value' => round((float) $bs->sum(fn ($b) => $b->qty * $b->unit_cost), 2), 'batches' => $bs->values(), 'item' => $i, 'listed' => (bool) $i,
            ];
        }
        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /** What to ask for: the items at or under their level, up to what the ward keeps, less what is on the way. */
    public static function suggest(array $cupboard): array
    {
        $out = [];
        foreach ($cupboard as $r) {
            if ($r['low']) {
                $n = ceil($r['keep'] - $r['usable'] - $r['on_way']);
                if ($n > 0) {
                    $out[$r['v']] = $n;
                }
            }
        }

        return $out;
    }

    /** Lent and not settled yet. */
    public static function loans($business_id, $ward_id = null, $contact_id = null, $admission_id = null)
    {
        return WardStockMove::valid()->where('business_id', $business_id)->where('kind', 'lend')->where('owed', '>', 0)
            ->when($ward_id, fn ($q) => $q->where('ward_id', $ward_id))
            ->when($contact_id, fn ($q) => $q->where('contact_id', $contact_id))
            ->when($admission_id, fn ($q) => $q->where('admission_id', $admission_id))
            ->with(['variation.product.unit', 'patient', 'ward', 'doneBy'])->orderBy('done_at')->get();
    }

    /** The requests still open: of one ward, or of all (the pharmacy). */
    public static function open($business_id, $ward_id = null)
    {
        return WardStockRequest::where('business_id', $business_id)->whereIn('status', ['sent', 'issued'])
            ->when($ward_id, fn ($q) => $q->where('ward_id', $ward_id))
            ->with(['ward', 'askedBy', 'issuedBy', 'lines'])->orderByDesc('urgent')->orderBy('asked_at')->get();
    }

    /** The patients of the ward (in a bed there), for the "used for" list. */
    public static function patientsOf(Ward $w)
    {
        return Admission::forBusiness($w->business_id)->active()->where('ward_id', $w->id)->with(['patient.patientDetails', 'bed'])
            ->orderBy('admission_date')->get();
    }

    /** Any patient in care now (an open visit or a stay), by name, file number or phone: the emergency, another ward. */
    public static function findPatients($business_id, $q, $limit = 10): array
    {
        $q = trim((string) $q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $inCare = Contact::where('contacts.business_id', $business_id)
            ->where(function ($w) use ($business_id) {
                $w->whereIn('contacts.id', Admission::forBusiness($business_id)->active()->select('contact_id'))
                    ->orWhereIn('contacts.id', Visit::where('business_id', $business_id)->where('status', 'open')->where('created_at', '>=', now()->subDays(3))->select('contact_id'));
            })
            ->leftJoin('patient_details as pd', 'pd.contact_id', '=', 'contacts.id')
            ->where(function ($w) use ($q) {
                $w->where('contacts.name', 'like', '%'.$q.'%')->orWhere('pd.file_number', 'like', '%'.$q.'%')->orWhere('contacts.mobile', 'like', '%'.$q.'%');
            })
            ->limit($limit)->get(['contacts.id', 'contacts.name', 'pd.file_number', 'pd.known_allergies']);

        return $inCare->map(function ($c) use ($business_id) {
            $a = WardCare::activeAdmission($business_id, $c->id);

            return ['id' => $c->id, 'name' => $c->name, 'file' => (string) $c->file_number, 'allergy' => trim((string) $c->known_allergies),
                'place' => $a ? (string) optional($a->ward)->name : __('wardstock.p_visit')];
        })->all();
    }

    /** The stay and the visit a patient's items go on; null when the patient is not in care now. */
    public static function careOf($business_id, $contact_id): ?array
    {
        $c = Contact::where('business_id', $business_id)->find($contact_id);
        if (! $c) {
            return null;
        }
        $a = WardCare::activeAdmission($business_id, $c->id);
        $v = $a && $a->visit_id ? Visit::find($a->visit_id) : null;
        if (! $v) {
            $v = Visit::where('business_id', $business_id)->where('contact_id', $c->id)->where('status', 'open')
                ->where(fn ($q) => $q->whereNull('queue_status')->orWhere('queue_status', '!=', 'cancelled'))->orderByDesc('id')->first();
        }
        if (! $a && ! $v) {
            return null;
        }

        return ['contact' => $c, 'admission' => $a, 'visit' => $v];
    }

    // ------------------------------------------------------------------ the cupboard's batches

    /**
     * Takes $qty of an item out of the cupboard, the first to expire first. $mode good: never an expired one;
     * any: the expired ones first (a count, taking out). Returns [[batch id, qty], ...] and the cost; throws when short.
     */
    private static function take($ward_id, $variation_id, $qty, $mode = 'good', $batch_id = null): array
    {
        $today = Carbon::today()->toDateString();
        $q = WardStockBatch::where('ward_id', $ward_id)->where('variation_id', $variation_id)->where('qty', '>', 0)
            ->when($batch_id, fn ($x) => $x->where('id', $batch_id))->orderByRaw('expiry IS NULL, expiry')->orderBy('id')->lockForUpdate()->get();
        $use = $mode === 'good' ? $q->filter(fn ($b) => ! $b->expiry || $b->expiry->toDateString() >= $today) : $q;
        $good = round((float) $use->sum('qty'), 4);
        if ($good + 0.0001 < $qty) {
            $name = self::name($variation_id);
            $expired = round((float) $q->sum('qty') - $good, 4);
            throw new WardStockException($expired > 0
                ? __('wardstock.only_expired', ['item' => $name, 'n' => self::qty($good), 'x' => self::qty($expired)])
                : __('wardstock.not_enough', ['item' => $name, 'n' => self::qty($good)]));
        }
        $left = round((float) $qty, 4);
        $taken = [];
        $cost = 0;
        foreach ($use as $b) {
            if ($left <= 0) {
                break;
            }
            $n = min($left, (float) $b->qty);
            $b->qty = round((float) $b->qty - $n, 4);
            $b->save();
            $taken[] = [$b->id, $n];
            $cost += $n * (float) $b->unit_cost;
            $left = round($left - $n, 4);
        }
        return [$taken, $qty > 0 ? round($cost / $qty, 4) : 0, optional(WardStockBatch::find($taken[0][0] ?? 0))->expiry];
    }

    private static function putBack(?array $taken): void
    {
        foreach ($taken ?: [] as [$id, $n]) {
            WardStockBatch::where('id', $id)->increment('qty', $n);
        }
    }

    /** Puts items into the cupboard (same expiry: the same batch, the cost averaged). Returns the batch. */
    private static function add(Ward $w, Variation $v, $qty, $expiry, $cost): WardStockBatch
    {
        $expiry = $expiry ? Carbon::parse($expiry)->toDateString() : null;
        $b = WardStockBatch::where('ward_id', $w->id)->where('variation_id', $v->id)
            ->when($expiry, fn ($q) => $q->where('expiry', $expiry), fn ($q) => $q->whereNull('expiry'))->lockForUpdate()->first();
        if ($b) {
            $have = (float) $b->qty;
            $b->unit_cost = $have + $qty > 0 ? round(($have * (float) $b->unit_cost + $qty * $cost) / ($have + $qty), 4) : $cost;
            $b->qty = round($have + $qty, 4);
            $b->save();

            return $b;
        }

        return WardStockBatch::create(['business_id' => $w->business_id, 'ward_id' => $w->id, 'product_id' => $v->product_id, 'variation_id' => $v->id,
            'expiry' => $expiry, 'qty' => $qty, 'unit_cost' => $cost]);
    }

    /** The item is on the ward's list from the first time it comes in. */
    private static function listed(Ward $w, Variation $v, $user_id): WardStockItem
    {
        return WardStockItem::firstOrCreate(['ward_id' => $w->id, 'variation_id' => $v->id],
            ['business_id' => $w->business_id, 'product_id' => $v->product_id, 'keep_qty' => 0, 'bill' => 1, 'active' => 1, 'created_by' => $user_id]);
    }

    private static function variation($business_id, $id): Variation
    {
        $v = Variation::with('product.unit')->find((int) $id);
        if (! $v || ! $v->product || (int) $v->product->business_id !== (int) $business_id) {
            throw new WardStockException(__('messages.something_went_wrong'));
        }

        return $v;
    }

    private static function number($n, $item = ''): float
    {
        $s = str_replace([' ', ','], ['', '.'], (string) $n);
        if ($s === '' || ! is_numeric($s)) {
            throw new WardStockException(__('wardstock.qty_wrong', ['item' => $item]));
        }
        $f = round((float) $s, 2);
        if ($f < 0 || $f > 100000) {
            throw new WardStockException(__('wardstock.qty_wrong', ['item' => $item]));
        }

        return $f;
    }

    /** "when" from the window: now, or earlier today / yesterday (written after the work). */
    private static function when($at): Carbon
    {
        if (! $at) {
            return now();
        }
        try {
            $t = Carbon::parse($at);
        } catch (\Exception $e) {
            throw new WardStockException(__('wardstock.time_wrong'));
        }
        if ($t->gt(now()->addMinutes(5)) || $t->lt(now()->subHours(36))) {
            throw new WardStockException(__('wardstock.time_wrong'));
        }

        return $t->min(now());
    }

    private static function move(Ward $w, Variation $v, array $data): WardStockMove
    {
        return WardStockMove::create($data + ['business_id' => $w->business_id, 'ward_id' => $w->id, 'product_id' => $v->product_id, 'variation_id' => $v->id]);
    }

    // ------------------------------------------------------------------ what the ward keeps

    /** Adds or changes an item of the ward's list. */
    public static function setItem(Ward $w, $variation_id, $keep, $ask_at, $bill, $user_id): WardStockItem
    {
        $v = self::variation($w->business_id, $variation_id);
        $name = self::name($v);
        $keep = self::number($keep === null || $keep === '' ? 0 : $keep, $name);
        $ask = $ask_at === null || $ask_at === '' ? null : self::number($ask_at, $name);
        if ($ask !== null && $keep > 0 && $ask >= $keep) {
            throw new WardStockException(__('wardstock.ask_above', ['item' => $name]));
        }
        $i = self::listed($w, $v, $user_id);
        $i->update(['keep_qty' => $keep, 'ask_at' => $ask, 'bill' => (bool) $bill, 'active' => 1]);

        return $i;
    }

    /** Off the list (what is still in the cupboard stays; it can be used, sent back or taken out). */
    public static function unlist(Ward $w, $variation_id): void
    {
        WardStockItem::where('ward_id', $w->id)->where('variation_id', (int) $variation_id)->update(['active' => 0, 'keep_qty' => 0]);
    }

    /** The list of another ward (what it keeps, how many), for a ward starting. Returns how many were added. */
    public static function copyList(Ward $from, Ward $to, $user_id): int
    {
        $n = 0;
        foreach (WardStockItem::where('ward_id', $from->id)->where('active', 1)->get() as $i) {
            $mine = WardStockItem::where('ward_id', $to->id)->where('variation_id', $i->variation_id)->first();
            if ($mine && $mine->active) {
                continue;
            }
            WardStockItem::updateOrCreate(['ward_id' => $to->id, 'variation_id' => $i->variation_id],
                ['business_id' => $to->business_id, 'product_id' => $i->product_id, 'keep_qty' => $i->keep_qty, 'ask_at' => $i->ask_at, 'bill' => $i->bill, 'active' => 1, 'created_by' => $user_id]);
            $n++;
        }

        return $n;
    }

    // ------------------------------------------------------------------ the pharmacy

    private static function ref($business_id, $kind): string
    {
        $p = $kind === 'back' ? 'WSB' : 'WSR';
        $y = date('Y');
        $last = WardStockRequest::where('business_id', $business_id)->where('ref_no', 'like', $p.'-'.$y.'/%')->orderByDesc('id')->value('ref_no');
        $n = $last ? (int) substr($last, strrpos($last, '/') + 1) + 1 : 1;

        return sprintf('%s-%s/%04d', $p, $y, $n);
    }

    private static function newRequest(Ward $w, $kind, array $data): WardStockRequest
    {
        for ($try = 0; ; $try++) {
            try {
                return DB::transaction(fn () => WardStockRequest::create($data + ['business_id' => $w->business_id, 'ward_id' => $w->id, 'kind' => $kind,
                    'ref_no' => self::ref($w->business_id, $kind), 'location_id' => self::pharmacyOf($w), 'status' => 'sent', 'asked_at' => now()]));
            } catch (\Illuminate\Database\QueryException $e) {
                if ($try >= 3 || ! str_contains($e->getMessage(), 'ref_no')) {
                    throw $e;
                }
            }
        }
    }

    /** The pharmacy (branch) of a ward: the ward's own, else the first. */
    public static function pharmacyOf(Ward $w): ?int
    {
        return $w->location_id ?: BusinessLocation::where('business_id', $w->business_id)->orderBy('id')->value('id');
    }

    /** What the pharmacy has of an item at a branch. */
    public static function atPharmacy($location_id, $variation_id): float
    {
        return round((float) VariationLocationDetails::where('location_id', $location_id)->where('variation_id', $variation_id)->value('qty_available'), 2);
    }

    /** The ward asks the pharmacy. $lines: [variation id => qty]. */
    public static function ask(Ward $w, array $lines, $urgent, $note, $user_id, $token = null): WardStockRequest
    {
        $want = [];
        foreach ($lines as $vid => $n) {
            if ($n === null || $n === '') {
                continue;
            }
            $v = self::variation($w->business_id, $vid);
            $q = self::number($n, self::name($v));
            if ($q > 0) {
                $want[$v->id] = [$v, $q];
            }
        }
        if (! $want) {
            throw new WardStockException(__('wardstock.nothing_asked'));
        }

        return DB::transaction(function () use ($w, $want, $urgent, $note, $user_id, $token) {
            $r = self::newRequest($w, 'ask', ['urgent' => (bool) $urgent, 'note' => $note ? mb_substr(trim($note), 0, 500) : null, 'asked_by' => $user_id, 'token' => $token ? mb_substr($token, 0, 60) : null]);
            foreach ($want as [$v, $q]) {
                $r->lines()->create(['product_id' => $v->product_id, 'variation_id' => $v->id, 'asked_qty' => $q, 'unit_cost' => self::cost($v)]);
            }

            return $r;
        });
    }

    /** Called off before the pharmacy gave anything (by the ward), or refused (by the pharmacy, saying why). */
    public static function cancel(WardStockRequest $r, $why, $user_id): void
    {
        if ($r->status !== 'sent') {
            throw new WardStockException(__('wardstock.already_done'));
        }
        if (mb_strlen(trim((string) $why)) < 3) {
            throw new WardStockException(__('wardstock.say_why'));
        }
        DB::transaction(function () use ($r, $why, $user_id) {
            WardStockRequest::where('id', $r->id)->lockForUpdate()->first();
            if ($r->kind === 'back') { // what was sent back comes back into the cupboard
                foreach (WardStockMove::valid()->where('request_id', $r->id)->where('kind', 'out')->get() as $m) {
                    self::putBack($m->taken);
                    $m->update(['voided_at' => now(), 'voided_by' => $user_id, 'void_why' => mb_substr(trim($why), 0, 300)]);
                }
            }
            $r->update(['status' => 'cancelled', 'cancelled_by' => $user_id, 'cancelled_at' => now(), 'cancel_why' => mb_substr(trim($why), 0, 300)]);
        });
    }

    /**
     * The pharmacy gives what a ward asked for. $qtys: [line id => qty given]. The items leave the pharmacy's stock as a
     * department issue (ref = the request's number), from its batches like a sale; the ward then confirms what arrived.
     */
    public static function issue(WardStockRequest $r, array $qtys, $location_id, $note, $user_id): WardStockRequest
    {
        if ($r->kind !== 'ask' || $r->status !== 'sent') {
            throw new WardStockException(__('wardstock.already_done'));
        }
        $bid = $r->business_id;
        $loc = BusinessLocation::where('business_id', $bid)->find((int) $location_id);
        if (! $loc) {
            throw new WardStockException(__('wardstock.which_pharmacy'));
        }
        $u = User::find($user_id);
        $allowed = $u ? $u->permitted_locations($bid) : [];
        if ($allowed !== 'all' && ! in_array($loc->id, (array) $allowed)) {
            throw new WardStockException(__('wardstock.not_your_pharmacy'));
        }

        return DB::transaction(function () use ($r, $qtys, $loc, $note, $user_id, $bid) {
            $r = WardStockRequest::where('id', $r->id)->lockForUpdate()->first();
            if ($r->status !== 'sent') {
                throw new WardStockException(__('wardstock.already_done'));
            }
            $w = Ward::find($r->ward_id);
            $give = [];
            $errors = [];
            foreach ($r->lines as $l) {
                $v = self::variation($bid, $l->variation_id);
                $name = self::name($v);
                $raw = $qtys[$l->id] ?? 0;
                $q = self::number($raw === '' || $raw === null ? 0 : $raw, $name);
                if ($q <= 0) {
                    $l->update(['issued_qty' => 0]);

                    continue;
                }
                if ($v->product->enable_stock && ($have = self::atPharmacy($loc->id, $v->id)) < $q) {
                    $errors[] = __('wardstock.pharmacy_short', ['item' => $name, 'n' => self::qty(max(0, $have))]);

                    continue;
                }
                $give[] = [$l, $v, $q];
            }
            if ($errors) {
                throw new WardStockException(implode(' ', $errors));
            }
            if (! $give) {
                throw new WardStockException(__('wardstock.nothing_given'));
            }
            $tu = new TransactionUtil();
            $pu = new ProductUtil();
            $total = array_sum(array_map(fn ($g) => $g[2] * self::cost($g[1]), $give));
            $t = Transaction::create([
                'business_id' => $bid, 'location_id' => $loc->id, 'department_id' => $w->department_id, 'type' => 'department_issue', 'status' => 'final',
                'payment_status' => 'paid', 'ref_no' => $r->ref_no, 'transaction_date' => now(), 'total_before_tax' => $total, 'final_total' => $total,
                'tax_amount' => 0, 'discount_amount' => 0, 'discount_type' => 'fixed', 'created_by' => $user_id,
                'additional_notes' => __('wardstock.issue_note', ['ward' => $w->name, 'ref' => $r->ref_no]),
            ]);
            $tu->createOrUpdateSellLines($t, array_map(fn ($g) => [
                'product_id' => $g[1]->product_id, 'variation_id' => $g[1]->id, 'quantity' => $g[2], 'unit_price' => self::cost($g[1]), 'unit_price_inc_tax' => self::cost($g[1]),
                'item_tax' => 0, 'line_total_tax' => 0, 'tax_id' => null,
            ], $give), $loc->id, false, null, [], false);
            foreach ($give as [$l, $v, $q]) {
                if ($v->product->enable_stock) {
                    $pu->decreaseProductQuantity($v->product_id, $v->id, $loc->id, $q);
                }
            }
            $biz = Business::find($bid);
            $tu->mapPurchaseSell(['id' => $bid, 'accounting_method' => $biz->accounting_method, 'location_id' => $loc->id, 'pos_settings' => $biz->pos_settings],
                $t->sell_lines()->get(), 'purchase');
            // the expiry dates of the batches it came from
            $sl = $t->sell_lines()->get()->keyBy('variation_id');
            foreach ($give as [$l, $v, $q]) {
                $line = $sl->get($v->id);
                $by = $line ? DB::table('transaction_sell_lines_purchase_lines as m')->join('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')
                    ->where('m.sell_line_id', $line->id)->groupBy('pl.exp_date')->selectRaw('pl.exp_date e, SUM(m.quantity) q')->get() : collect();
                $batches = [];
                $mapped = 0;
                foreach ($by as $b) {
                    $batches[] = [$b->e ? Carbon::parse($b->e)->toDateString() : null, round((float) $b->q, 2)];
                    $mapped += (float) $b->q;
                }
                if ($q - $mapped > 0.001) {
                    $batches[] = [null, round($q - $mapped, 2)];
                }
                usort($batches, fn ($a, $b) => strcmp((string) ($a[0] ?? '9999'), (string) ($b[0] ?? '9999')));
                $l->update(['issued_qty' => $q, 'unit_cost' => self::cost($v), 'batches' => $batches]);
            }
            $r->update(['status' => 'issued', 'issued_by' => $user_id, 'issued_at' => now(), 'issue_note' => $note ? mb_substr(trim($note), 0, 500) : null,
                'location_id' => $loc->id, 'transaction_id' => $t->id]);

            return $r->fresh('lines');
        });
    }

    /** The ward confirms what arrived ($qtys: [line id => qty]); what did not arrive is written down (with a word). */
    public static function receive(WardStockRequest $r, array $qtys, $note, $user_id): array
    {
        if ($r->kind !== 'ask' || $r->status !== 'issued') {
            throw new WardStockException(__('wardstock.already_done'));
        }

        return DB::transaction(function () use ($r, $qtys, $note, $user_id) {
            $r = WardStockRequest::where('id', $r->id)->lockForUpdate()->first();
            if ($r->status !== 'issued') {
                throw new WardStockException(__('wardstock.already_done'));
            }
            $w = Ward::find($r->ward_id);
            $short = [];
            $plan = [];
            foreach ($r->lines as $l) {
                $sent = (float) $l->issued_qty;
                if ($sent <= 0) {
                    continue;
                }
                $v = self::variation($r->business_id, $l->variation_id);
                $name = self::name($v);
                $got = array_key_exists($l->id, $qtys) && $qtys[$l->id] !== '' && $qtys[$l->id] !== null ? self::number($qtys[$l->id], $name) : $sent;
                if ($got > $sent) {
                    throw new WardStockException(__('wardstock.more_than_sent', ['item' => $name, 'n' => self::qty($sent)]));
                }
                $plan[] = [$l, $v, $got, $sent];
                if ($got < $sent) {
                    $short[] = self::qty($sent - $got).' × '.$name;
                }
            }
            $note = trim((string) $note);
            if ($short && mb_strlen($note) < 3) {
                throw new WardStockException(__('wardstock.say_short', ['items' => implode(', ', $short)]));
            }
            foreach ($plan as [$l, $v, $got, $sent]) {
                self::listed($w, $v, $user_id);
                // the batches, the shortfall off the last to expire
                $left = $got;
                $first = null;
                foreach ((array) $l->batches ?: [[null, $sent]] as [$exp, $n]) {
                    $n = min((float) $n, $left);
                    if ($n <= 0) {
                        break;
                    }
                    self::add($w, $v, $n, $exp, (float) $l->unit_cost);
                    $first = $first ?? $exp;
                    $left = round($left - $n, 4);
                }
                $l->update(['received_qty' => $got]);
                if ($got > 0) {
                    self::move($w, $v, ['kind' => 'in', 'units' => $got, 'qty' => $got, 'unit_cost' => $l->unit_cost, 'expiry' => $first, 'request_id' => $r->id,
                        'done_by' => $user_id, 'done_at' => now(), 'note' => $r->ref_no]);
                }
                if ($got < $sent) {
                    self::move($w, $v, ['kind' => 'loss', 'reason' => 'not_arrived', 'units' => round($sent - $got, 2), 'qty' => 0, 'unit_cost' => $l->unit_cost,
                        'request_id' => $r->id, 'done_by' => $user_id, 'done_at' => now(), 'note' => mb_substr($r->ref_no.' · '.$note, 0, 500)]);
                }
            }
            $r->update(['status' => 'received', 'received_by' => $user_id, 'received_at' => now(), 'receive_note' => $note !== '' ? mb_substr($note, 0, 500) : null]);

            return ['short' => $short];
        });
    }

    // ------------------------------------------------------------------ for a patient

    /**
     * Items used for a patient. $lines: [[v, qty, how (bill|lend|free)], ...]. What is billed goes on one invoice of his
     * visit / stay at the pharmacy's price; lent: the family brings the same back (or it is billed later); free: only
     * what the ward does not charge. A medicine the patient is allergic to needs a reason ($why).
     * $op: used during this operation (App\Utils\TheatreCosts): the patient is in care, even without a visit; 'free' may
     * then be said of anything (the price of the operation includes it).
     * Returns ['invoice' => Transaction|null, 'moves' => [...], 'total' => float].
     */
    public static function useFor(Ward $w, $contact_id, array $lines, $note, $why, $user_id, $token = null, $at = null, ?\App\TheatreBooking $op = null, $included = false): array
    {
        $care = self::careOf($w->business_id, $contact_id);
        if (! $care && $op) {
            $care = ['contact' => $op->patient, 'admission' => null, 'visit' => $op->visit_id ? Visit::find($op->visit_id) : null];
        }
        if (! $care) {
            throw new WardStockException(__('wardstock.not_in_care'));
        }
        if (! $op && optional(optional($care['contact'])->patientDetails)->deceased_at) { // (what an operation used is written, even when the patient died of it)
            throw new WardStockException(__('wardstock.deceased'));
        }
        $at = self::when($at);
        $want = [];
        foreach ($lines as $x) {
            if (empty($x['v']) || ($x['qty'] ?? '') === '' || $x['qty'] === null) {
                continue;
            }
            $v = self::variation($w->business_id, $x['v']);
            $name = self::name($v);
            $q = self::number($x['qty'], $name);
            $how = in_array($x['how'] ?? 'bill', self::HOWS, true) ? $x['how'] : 'bill';
            if ($q <= 0) {
                continue;
            }
            $k = $v->id.'|'.$how;
            $want[$k] = [$v, ($want[$k][1] ?? 0) + $q, $how, $name];
        }
        if (! $want) {
            throw new WardStockException(__('wardstock.nothing_used'));
        }
        // allergies: a reason first
        $rules = ClinicAllergies::rulesFor($care['contact']->id);
        $hits = [];
        foreach ($want as [$v, $q, $how, $name]) {
            if ($rules && ($h = ClinicAllergies::match($rules, $v->product->name))) {
                $hits[] = $name.': '.$h['message'];
            }
        }
        $why = trim((string) $why);
        if ($hits && mb_strlen($why) < 3) {
            throw WardStockException::ask($hits);
        }

        return DB::transaction(function () use ($w, $care, $want, $note, $why, $hits, $user_id, $token, $at, $op, $included) {
            Ward::where('id', $w->id)->lockForUpdate()->first();
            $items = WardStockItem::where('ward_id', $w->id)->get()->keyBy('variation_id');
            $a = $care['admission'];
            $vis = $care['visit'];
            $note = trim((string) $note);
            $full = trim(($hits ? implode(' ', $hits).' '.__('wardstock.reason_given', ['why' => $why]).' ' : '').$note);
            $errors = [];
            $moves = [];
            $bill = [];
            $generic = null;
            foreach ($want as [$v, $q, $how, $name]) {
                $i = $items->get($v->id);
                if ($how === 'free' && ! $included && (! $i || $i->bill)) {
                    $errors[] = __('wardstock.not_free', ['item' => $name]);

                    continue;
                }
                $price = self::price($v);
                if ($how === 'bill' && $price <= 0) {
                    $errors[] = __('wardstock.no_price', ['item' => $name]);

                    continue;
                }
                try {
                    [$taken, $cost, $exp] = self::take($w->id, $v->id, $q, 'good');
                } catch (WardStockException $e) {
                    $errors[] = $e->getMessage();

                    continue;
                }
                $moves[] = self::move($w, $v, ['kind' => $how === 'lend' ? 'lend' : 'use', 'units' => $q, 'qty' => -$q, 'owed' => $how === 'lend' ? $q : null,
                    'unit_cost' => $cost, 'unit_price' => $how === 'bill' ? $price : null, 'expiry' => $exp, 'taken' => $taken, 'reason' => $how,
                    'contact_id' => $care['contact']->id, 'admission_id' => optional($a)->id, 'visit_id' => optional($vis)->id,
                    'note' => $full !== '' ? mb_substr($full, 0, 500) : null, 'done_by' => $user_id, 'done_at' => $at, 'token' => $token ? mb_substr($token, 0, 60) : null] + ($op ? ['theatre_booking_id' => $op->id] : []));
                if ($how === 'bill') {
                    $generic = $generic ?: ClinicServices::generic($w->business_id, 'ward_dispense', $user_id);
                    $bill[] = ['variation_id' => $generic->id, 'product_id' => $generic->product_id, 'quantity' => $q, 'unit_price' => $price, 'note' => $name];
                }
            }
            if ($errors) {
                throw new WardStockException(implode(' ', $errors));
            }
            $t = $bill ? self::charge($w, $care['contact']->id, $a, $vis, $bill, $user_id) : null;
            if ($t) {
                foreach ($moves as $m) {
                    if ($m->kind === 'use' && $m->reason === 'bill') {
                        $m->update(['transaction_id' => $t->id]);
                    }
                }
            }

            return ['invoice' => $t, 'moves' => $moves, 'total' => array_sum(array_map(fn ($b) => $b['quantity'] * $b['unit_price'], $bill))];
        });
    }

    private static function charge(Ward $w, $contact_id, $a, $vis, array $lines, $user_id): ?Transaction
    {
        $loc = $w->location_id ?: (optional($vis)->location_id ?: self::pharmacyOf($w));

        return (new HospitalBillingUtil())->chargePatientFee([
            'business_id' => $w->business_id, 'contact_id' => $contact_id, 'location_id' => $loc, 'created_by' => $user_id,
            'charge_type' => 'ward_dispense', 'description' => __('wardstock.bill_desc', ['ward' => $w->name]),
            'visit_id' => optional($vis)->id, 'admission_id' => optional($a)->id, 'lines' => $lines,
        ]);
    }

    /** The family brought back what was lent ($qty of it); $expiry: of what they brought, when it is written on it. */
    public static function back(WardStockMove $loan, $qty, $expiry, $user_id): WardStockMove
    {
        $w = Ward::findOrFail($loan->ward_id);
        $v = self::variation($w->business_id, $loan->variation_id);
        $q = self::number($qty, self::name($v));
        if ($expiry) {
            try {
                $expiry = Carbon::parse($expiry)->toDateString();
            } catch (\Exception $e) {
                throw new WardStockException(__('wardstock.date_wrong'));
            }
            if ($expiry < today()->toDateString()) {
                throw new WardStockException(__('wardstock.brought_expired'));
            }
        }

        return DB::transaction(function () use ($loan, $w, $v, $q, $expiry, $user_id) {
            $loan = WardStockMove::where('id', $loan->id)->lockForUpdate()->first();
            if ($loan->kind !== 'lend' || $loan->voided_at || $q <= 0 || $q > (float) $loan->owed) {
                throw new WardStockException(__('wardstock.more_than_owed', ['n' => self::qty($loan->owed)]));
            }
            $b = self::add($w, $v, $q, $expiry ?: null, (float) $loan->unit_cost);
            $loan->update(['owed' => round((float) $loan->owed - $q, 2)]);

            return self::move($w, $v, ['kind' => 'back', 'units' => $q, 'qty' => $q, 'unit_cost' => $loan->unit_cost, 'expiry' => $expiry ?: null, 'taken' => [[$b->id, $q]],
                'contact_id' => $loan->contact_id, 'admission_id' => $loan->admission_id, 'visit_id' => $loan->visit_id, 'loan_id' => $loan->id,
                'done_by' => $user_id, 'done_at' => now()]);
        });
    }

    /** What was lent is put on the patient's bill instead ($qty of it, at today's price). */
    public static function billLoan(WardStockMove $loan, $qty, $user_id): WardStockMove
    {
        $w = Ward::findOrFail($loan->ward_id);
        $v = self::variation($w->business_id, $loan->variation_id);
        $name = self::name($v);
        $q = $qty === null || $qty === '' ? (float) $loan->owed : self::number($qty, $name);
        $price = self::price($v);
        if ($price <= 0) {
            throw new WardStockException(__('wardstock.no_price', ['item' => $name]));
        }

        return DB::transaction(function () use ($loan, $w, $v, $q, $price, $name, $user_id) {
            $loan = WardStockMove::where('id', $loan->id)->lockForUpdate()->first();
            if ($loan->kind !== 'lend' || $loan->voided_at || $q <= 0 || $q > (float) $loan->owed) {
                throw new WardStockException(__('wardstock.more_than_owed', ['n' => self::qty($loan->owed)]));
            }
            $a = $loan->admission_id ? Admission::find($loan->admission_id) : null;
            $vis = $loan->visit_id ? Visit::find($loan->visit_id) : null;
            $g = ClinicServices::generic($w->business_id, 'ward_dispense', $user_id);
            $t = self::charge($w, $loan->contact_id, $a, $vis, [['variation_id' => $g->id, 'product_id' => $g->product_id, 'quantity' => $q, 'unit_price' => $price, 'note' => $name]], $user_id);
            $loan->update(['owed' => round((float) $loan->owed - $q, 2)]);

            return self::move($w, $v, ['kind' => 'bill', 'units' => $q, 'qty' => 0, 'unit_cost' => $loan->unit_cost, 'unit_price' => $price, 'transaction_id' => optional($t)->id,
                'contact_id' => $loan->contact_id, 'admission_id' => $loan->admission_id, 'visit_id' => $loan->visit_id, 'loan_id' => $loan->id,
                'done_by' => $user_id, 'done_at' => now()]);
        });
    }

    /** Every loan of a stay still owed, on the bill (at the discharge). Returns how many items. */
    public static function billAllLoans(Admission $a, $user_id): int
    {
        $n = 0;
        foreach (self::loans($a->business_id, null, null, $a->id) as $l) {
            self::billLoan($l, null, $user_id);
            $n++;
        }

        return $n;
    }

    // ------------------------------------------------------------------ counting, taking out

    /**
     * A count of the cupboard. $lines: [variation id => ['n' => counted, 'reason', 'note']] (only what was counted);
     * fewer or more than written needs a reason. $checked_by: who counted with (the nurse taking over). Returns the differences.
     */
    public static function count(Ward $w, array $lines, $checked_by, $user_id, $token = null): array
    {
        $checked = $checked_by && (int) $checked_by !== (int) $user_id && User::where('business_id', $w->business_id)->where('id', (int) $checked_by)->exists() ? (int) $checked_by : null;

        return DB::transaction(function () use ($w, $lines, $checked, $user_id, $token) {
            Ward::where('id', $w->id)->lockForUpdate()->first();
            $have = self::onHand($w->id);
            $errors = [];
            $diffs = [];
            $plan = [];
            foreach ($lines as $vid => $x) {
                if (! is_array($x) || ! isset($x['n']) || $x['n'] === '' || $x['n'] === null) {
                    continue;
                }
                $v = self::variation($w->business_id, $vid);
                $name = self::name($v);
                $n = self::number($x['n'], $name);
                $d = round($n - (float) ($have[$v->id] ?? 0), 2);
                $reason = (string) ($x['reason'] ?? '');
                $why = trim((string) ($x['note'] ?? ''));
                if ($d < 0 && ! in_array($reason, self::LESS, true)) {
                    $errors[] = __('wardstock.why_less', ['item' => $name, 'n' => self::qty(-$d)]);
                } elseif ($d > 0 && ! in_array($reason, self::MORE, true)) {
                    $errors[] = __('wardstock.why_more', ['item' => $name, 'n' => self::qty($d)]);
                } elseif ($d != 0 && $reason === 'other' && mb_strlen($why) < 3) {
                    $errors[] = __('wardstock.say_other', ['item' => $name]);
                }
                $plan[] = [$v, $n, $d, $reason, $why, $name];
            }
            if ($errors) {
                throw new WardStockException(implode(' ', $errors));
            }
            if (! $plan) {
                throw new WardStockException(__('wardstock.nothing_counted'));
            }
            foreach ($plan as [$v, $n, $d, $reason, $why, $name]) {
                $taken = null;
                $cost = self::cost($v);
                $exp = null;
                if ($d < 0) {
                    [$taken, $cost, $exp] = self::take($w->id, $v->id, -$d, 'any');
                } elseif ($d > 0) {
                    $b = self::add($w, $v, $d, null, $cost);
                    $taken = [[$b->id, -$d]];
                }
                self::move($w, $v, ['kind' => 'count', 'units' => $n, 'qty' => $d, 'unit_cost' => $cost, 'expiry' => $exp, 'taken' => $taken, 'reason' => $d == 0 ? 'ok' : $reason,
                    'note' => $why !== '' ? mb_substr($why, 0, 500) : null, 'checked_by' => $checked, 'done_by' => $user_id, 'done_at' => now(), 'token' => $token ? mb_substr($token, 0, 60) : null]);
                if ($d != 0) {
                    $diffs[] = ['name' => $name, 'd' => $d, 'value' => round(abs($d) * $cost, 2)];
                }
            }

            return ['counted' => count($plan), 'diffs' => $diffs];
        });
    }

    /** Taken out of the cupboard (expired, broken, lost); $batch_id: that batch only (the expired one). */
    public static function takeOut(Ward $w, $variation_id, $qty, $reason, $note, $batch_id, $user_id): WardStockMove
    {
        $v = self::variation($w->business_id, $variation_id);
        $name = self::name($v);
        $q = self::number($qty, $name);
        if ($q <= 0) {
            throw new WardStockException(__('wardstock.qty_wrong', ['item' => $name]));
        }
        if (! in_array($reason, self::TAKE_OUT, true)) {
            throw new WardStockException(__('wardstock.say_why'));
        }
        if ($reason === 'other' && mb_strlen(trim((string) $note)) < 3) {
            throw new WardStockException(__('wardstock.say_other', ['item' => $name]));
        }

        return DB::transaction(function () use ($w, $v, $q, $reason, $note, $batch_id, $user_id) {
            [$taken, $cost, $exp] = self::take($w->id, $v->id, $q, 'any', $batch_id ? (int) $batch_id : null);

            return self::move($w, $v, ['kind' => 'loss', 'units' => $q, 'qty' => -$q, 'unit_cost' => $cost, 'expiry' => $exp, 'taken' => $taken, 'reason' => $reason,
                'note' => trim((string) $note) !== '' ? mb_substr(trim($note), 0, 500) : null, 'done_by' => $user_id, 'done_at' => now()]);
        });
    }

    // ------------------------------------------------------------------ to another ward, back to the pharmacy

    /** Items carried to another ward (at night, when the pharmacy is closed). $lines: [variation id => qty]. */
    public static function sendTo(Ward $from, Ward $to, array $lines, $note, $user_id, $token = null): int
    {
        if ((int) $from->id === (int) $to->id || (int) $from->business_id !== (int) $to->business_id) {
            throw new WardStockException(__('wardstock.which_ward'));
        }

        return DB::transaction(function () use ($from, $to, $lines, $note, $user_id, $token) {
            $n = 0;
            foreach ($lines as $vid => $qty) {
                if ($qty === null || $qty === '') {
                    continue;
                }
                $v = self::variation($from->business_id, $vid);
                $q = self::number($qty, self::name($v));
                if ($q <= 0) {
                    continue;
                }
                [$taken, $cost, $exp] = self::take($from->id, $v->id, $q, 'good');
                $got = [];
                foreach ($taken as [$bid, $tq]) {
                    $b = WardStockBatch::find($bid);
                    $nb = self::add($to, $v, $tq, optional($b->expiry)->toDateString(), (float) $b->unit_cost);
                    $got[] = [$nb->id, -$tq];
                }
                self::listed($to, $v, $user_id);
                $common = ['units' => $q, 'unit_cost' => $cost, 'expiry' => $exp, 'note' => $note ? mb_substr(trim($note), 0, 500) : null, 'done_by' => $user_id, 'done_at' => now(),
                    'token' => $token ? mb_substr($token, 0, 60) : null];
                self::move($from, $v, $common + ['kind' => 'send', 'qty' => -$q, 'taken' => $taken, 'other_ward_id' => $to->id]);
                self::move($to, $v, $common + ['kind' => 'get', 'qty' => $q, 'taken' => $got, 'other_ward_id' => $from->id]);
                $n++;
            }
            if (! $n) {
                throw new WardStockException(__('wardstock.nothing_sent'));
            }

            return $n;
        });
    }

    /**
     * Sent back to the pharmacy: they leave the cupboard now, the pharmacy confirms. $lines: [[v, qty, batch id|null], ...].
     */
    public static function sendBack(Ward $w, array $lines, $why, $note, $user_id, $token = null): WardStockRequest
    {
        if (! in_array($why, self::BACK_WHY, true)) {
            throw new WardStockException(__('wardstock.say_why'));
        }
        if ($why === 'other' && mb_strlen(trim((string) $note)) < 3) {
            throw new WardStockException(__('wardstock.say_why'));
        }
        $want = [];
        foreach ($lines as $x) {
            if (empty($x['v']) || ($x['qty'] ?? '') === '' || $x['qty'] === null) {
                continue;
            }
            $v = self::variation($w->business_id, $x['v']);
            $q = self::number($x['qty'], self::name($v));
            if ($q > 0) {
                $want[] = [$v, $q, ! empty($x['batch']) ? (int) $x['batch'] : null];
            }
        }
        if (! $want) {
            throw new WardStockException(__('wardstock.nothing_sent'));
        }

        return DB::transaction(function () use ($w, $want, $why, $note, $user_id, $token) {
            $r = self::newRequest($w, 'back', ['note' => mb_substr(trim(__('wardstock.why_'.$why).'. '.trim((string) $note)), 0, 500), 'asked_by' => $user_id,
                'token' => $token ? mb_substr($token, 0, 60) : null]);
            foreach ($want as [$v, $q, $batch]) {
                [$taken, $cost, $exp] = self::take($w->id, $v->id, $q, 'any', $batch);
                $bs = [];
                foreach ($taken as [$bid, $tq]) {
                    $e = optional(WardStockBatch::find($bid)->expiry)->toDateString();
                    $bs[] = [$e, $tq];
                }
                $r->lines()->create(['product_id' => $v->product_id, 'variation_id' => $v->id, 'asked_qty' => $q, 'issued_qty' => $q, 'unit_cost' => $cost, 'batches' => $bs]);
                self::move($w, $v, ['kind' => 'out', 'units' => $q, 'qty' => -$q, 'unit_cost' => $cost, 'expiry' => $exp, 'taken' => $taken, 'reason' => $why,
                    'request_id' => $r->id, 'done_by' => $user_id, 'done_at' => now(), 'note' => $r->ref_no]);
            }

            return $r->fresh('lines');
        });
    }

    /**
     * The pharmacy takes back what a ward sent. $in: [line id => ['qty' => received, 'to' => shelf|destroy]]. Back on the
     * shelf: into the pharmacy's stock, on the batches it came from; to destroy: nothing goes back into stock.
     */
    public static function takeBack(WardStockRequest $r, array $in, $location_id, $note, $user_id): array
    {
        if ($r->kind !== 'back' || $r->status !== 'sent') {
            throw new WardStockException(__('wardstock.already_done'));
        }
        $bid = $r->business_id;
        $loc = BusinessLocation::where('business_id', $bid)->find((int) $location_id);
        if (! $loc) {
            throw new WardStockException(__('wardstock.which_pharmacy'));
        }

        return DB::transaction(function () use ($r, $in, $loc, $note, $user_id, $bid) {
            $r = WardStockRequest::where('id', $r->id)->lockForUpdate()->first();
            if ($r->status !== 'sent') {
                throw new WardStockException(__('wardstock.already_done'));
            }
            $w = Ward::find($r->ward_id);
            $pu = new ProductUtil();
            $short = [];
            $plan = [];
            $note = trim((string) $note);
            foreach ($r->lines as $l) {
                $v = self::variation($bid, $l->variation_id);
                $name = self::name($v);
                $x = $in[$l->id] ?? [];
                $sent = (float) $l->issued_qty;
                $got = isset($x['qty']) && $x['qty'] !== '' ? self::number($x['qty'], $name) : $sent;
                if ($got > $sent) {
                    throw new WardStockException(__('wardstock.more_than_sent', ['item' => $name, 'n' => self::qty($sent)]));
                }
                $to = ($x['to'] ?? 'shelf') === 'destroy' ? 'destroy' : 'shelf';
                if ($to === 'shelf' && collect((array) $l->batches)->contains(fn ($b) => $b[0] && $b[0] < today()->toDateString())) {
                    $to = 'destroy'; // an expired one never goes back on the shelf
                }
                if ($got < $sent) {
                    $short[] = self::qty($sent - $got).' × '.$name;
                }
                $plan[] = [$l, $v, $got, $sent, $to];
            }
            if ($short && mb_strlen($note) < 3) {
                throw new WardStockException(__('wardstock.say_short', ['items' => implode(', ', $short)]));
            }
            $shelf = 0;
            foreach ($plan as [$l, $v, $got, $sent, $to]) {
                if ($to === 'shelf' && $got > 0 && $v->product->enable_stock) {
                    $pu->updateProductQuantity($loc->id, $v->product_id, $v->id, $got, 0, null, false);
                    self::unmap($bid, $w->id, $v->id, $got, (array) $l->batches);
                    $shelf += $got;
                }
                $l->update(['received_qty' => $got, 'back_to' => $to]);
                if ($got < $sent) {
                    self::move($w, $v, ['kind' => 'loss', 'reason' => 'not_arrived', 'units' => round($sent - $got, 2), 'qty' => 0, 'unit_cost' => $l->unit_cost,
                        'request_id' => $r->id, 'done_by' => $user_id, 'done_at' => now(), 'note' => mb_substr($r->ref_no.' · '.$note, 0, 500)]);
                }
            }
            $r->update(['status' => 'received', 'received_by' => $user_id, 'received_at' => now(), 'location_id' => $loc->id, 'receive_note' => $note !== '' ? mb_substr($note, 0, 500) : null]);

            return ['short' => $short, 'shelf' => $shelf];
        });
    }

    /** Back on the shelf: the pharmacy's batches it was taken from count it again (the newest issue to this ward first). */
    private static function unmap($business_id, $ward_id, $variation_id, $qty, array $batches): void
    {
        $exps = array_values(array_filter(array_map(fn ($b) => $b[0] ?? null, $batches)));
        $rows = DB::table('transaction_sell_lines_purchase_lines as m')
            ->join('transaction_sell_lines as sl', 'sl.id', '=', 'm.sell_line_id')
            ->join('ward_stock_requests as r', 'r.transaction_id', '=', 'sl.transaction_id')
            ->leftJoin('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id') // none: given before it was bought (App\Utils\StockLinks)
            ->where('r.business_id', $business_id)->where('r.ward_id', $ward_id)->where('sl.variation_id', $variation_id)
            ->whereRaw('m.quantity - m.qty_returned > 0')
            ->orderByRaw($exps ? 'pl.exp_date IN ('.implode(',', array_fill(0, count($exps), '?')).') DESC' : '1', $exps)
            ->orderByDesc('m.id')->lockForUpdate()->get(['m.id', 'm.quantity', 'm.qty_returned', 'm.purchase_line_id']);
        $left = $qty;
        foreach ($rows as $m) {
            if ($left <= 0) {
                break;
            }
            $n = min($left, (float) $m->quantity - (float) $m->qty_returned);
            DB::table('transaction_sell_lines_purchase_lines')->where('id', $m->id)->increment('qty_returned', $n);
            DB::table('purchase_lines')->where('id', $m->purchase_line_id)->decrement('quantity_sold', $n);
            $left -= $n;
        }
    }

    // ------------------------------------------------------------------ crossing out

    /** Crosses out a line written by mistake; the items go back into the cupboard, the bill is put right. */
    public static function void(WardStockMove $m, $why, $user_id): int
    {
        if (mb_strlen(trim((string) $why)) < 3) {
            throw new WardStockException(__('wardstock.say_why'));
        }
        $why = mb_substr(trim($why), 0, 300);

        return DB::transaction(function () use ($m, $why, $user_id) {
            $m = WardStockMove::where('id', $m->id)->lockForUpdate()->first();
            if ($m->voided_at) {
                throw new WardStockException(__('wardstock.already_done'));
            }
            $stamp = ['voided_at' => now(), 'voided_by' => $user_id, 'void_why' => $why];
            $group = collect([$m]);
            if ($m->kind === 'use' && ($m->transaction_id || $m->token)) { // written in one go (one invoice): crossed out together
                $group = WardStockMove::valid()->where('ward_id', $m->ward_id)->where('kind', 'use')->where(function ($q) use ($m) {
                    if ($m->transaction_id) {
                        $q->orWhere('transaction_id', $m->transaction_id);
                    }
                    if ($m->token) {
                        $q->orWhere('token', $m->token);
                    }
                })->lockForUpdate()->get();
            }
            if ($m->kind === 'lend' && (float) $m->owed < (float) $m->units) {
                throw new WardStockException(__('wardstock.loan_settled'));
            }
            if ($m->kind === 'back') {
                $b = WardStockBatch::where('id', $m->taken[0][0] ?? 0)->lockForUpdate()->first();
                if (! $b || (float) $b->qty < (float) $m->units) {
                    throw new WardStockException(__('wardstock.already_used'));
                }
                $b->decrement('qty', $m->units);
                WardStockMove::where('id', $m->loan_id)->increment('owed', $m->units);
                $m->update($stamp);

                return 1;
            }
            if (in_array($m->kind, ['use', 'bill'], true)) {
                foreach ($group->pluck('transaction_id')->filter()->unique() as $tid) {
                    if ($msg = self::offTheBill($m->business_id, $tid)) {
                        throw new WardStockException($msg);
                    }
                }
            }
            if ($m->kind === 'bill') {
                WardStockMove::where('id', $m->loan_id)->increment('owed', $m->units);
                $m->update($stamp + ['transaction_id' => null]);

                return 1;
            }
            foreach ($group as $g) {
                self::putBack($g->taken);
                $g->update($stamp);
            }

            return $group->count();
        });
    }

    /** null when the invoice was cancelled; a message when it cannot be (paid already). */
    private static function offTheBill($business_id, $transaction_id): ?string
    {
        $t = Transaction::where('business_id', $business_id)->find($transaction_id);
        if (! $t) {
            return null;
        }
        $paid = (float) $t->payment_lines()->sum('amount') - ClinicInsurance::legacyInsurerPaid($t->id);
        if ($paid > 0.0001 || ClinicInsurance::voidBlocker($t->id)) {
            return __('wardstock.money_back', ['invoice' => $t->invoice_no]);
        }
        $res = ClinicInsurance::voidFor($business_id, $t->id);
        $res = $res === true ? (new TransactionUtil())->deleteSale($business_id, $t->id) : $res;
        if (isset($res['success']) && ! $res['success']) {
            return __('wardstock.money_back', ['invoice' => $t->invoice_no]);
        }
        \App\VisitCharge::where('business_id', $business_id)->where('reference_id', $t->id)->get()->each->delete();

        return null;
    }

    // ------------------------------------------------------------------ the bubble

    /** The nurse's ward: what arrived, what is low or expiring, what families still owe. */
    public static function forNurse($business_id, $user): ?array
    {
        $wid = (int) $user->clinic_ward_id;
        $w = $wid ? Ward::forBusiness($business_id)->active()->find($wid) : null;
        if (! $w) {
            return null;
        }
        $arrived = WardStockRequest::where('ward_id', $w->id)->where('kind', 'ask')->where('status', 'issued')->count();
        $rows = self::cupboard($w);
        $low = collect($rows)->filter(fn ($r) => $r['low'] && ! $r['on_way'])->count();
        $expired = collect($rows)->filter(fn ($r) => $r['expired'] > 0)->count();
        $soon = collect($rows)->filter(fn ($r) => $r['soon'] && $r['soon']->lte(today()->addDays(self::WARN_DAYS)))->count();
        $loans = WardStockMove::valid()->where('ward_id', $w->id)->where('kind', 'lend')->where('owed', '>', 0)->where('done_at', '<', now()->subDays(self::LOAN_DAYS))->count();
        $parts = array_filter([
            $arrived ? trans_choice('wardstock.al_arrived', $arrived, ['n' => $arrived]) : null,
            $low ? trans_choice('wardstock.al_low', $low, ['n' => $low]) : null,
            $expired ? trans_choice('wardstock.al_expired', $expired, ['n' => $expired]) : null,
            $soon ? trans_choice('wardstock.al_soon', $soon, ['n' => $soon]) : null,
            $loans ? trans_choice('wardstock.al_loans', $loans, ['n' => $loans]) : null,
        ]);
        if (! $parts) {
            return null;
        }

        return ['key' => 'wsn'.$w->id.'x'.substr(md5(implode('|', [$arrived, $low, $expired, $soon, $loans, today()->toDateString()])), 0, 8),
            'title' => implode(' · ', $parts), 'sub' => $w->name, 'urgent' => $arrived > 0 || $expired > 0, 'url' => url('ward-stock?ward='.$w->id)];
    }

    /** The pharmacy: the wards' requests and what they sent back. */
    public static function forPharmacy($business_id): ?array
    {
        $open = WardStockRequest::where('business_id', $business_id)->where('status', 'sent')->get(['id', 'kind', 'urgent', 'ward_id']);
        if ($open->isEmpty()) {
            return null;
        }
        $ask = $open->where('kind', 'ask');
        $urgent = $ask->where('urgent', true)->count();
        $back = $open->where('kind', 'back')->count();
        $parts = array_filter([
            $ask->count() ? trans_choice('wardstock.al_requests', $ask->count(), ['n' => $ask->count()]) : null,
            $urgent ? trans_choice('wardstock.al_urgent', $urgent, ['n' => $urgent]) : null,
            $back ? trans_choice('wardstock.al_back', $back, ['n' => $back]) : null,
        ]);

        return ['key' => 'wsp'.substr(md5($open->pluck('id')->implode(',')), 0, 10), 'title' => implode(' · ', $parts),
            'sub' => __('wardstock.menu'), 'urgent' => $urgent > 0, 'url' => url('ward-stock/requests')];
    }

    // ------------------------------------------------------------------ the report

    /**
     * What each ward received, used, lent, lost and sent back between two dates (value at cost; billed at the patient's price).
     */
    public static function report($business_id, Carbon $from, Carbon $to, $ward_id = null): array
    {
        $moves = WardStockMove::valid()->where('business_id', $business_id)->whereBetween('done_at', [$from, $to])
            ->when($ward_id, fn ($q) => $q->where('ward_id', $ward_id))->get();
        $wards = Ward::forBusiness($business_id)->whereIn('id', $moves->pluck('ward_id')->merge($ward_id ? [$ward_id] : [])->unique()->all() ?: [0])->orderBy('name')->get()->keyBy('id');
        $rows = [];
        $blank = ['in' => 0, 'billed' => 0, 'billed_cost' => 0, 'free' => 0, 'lent' => 0, 'back' => 0, 'loan_billed' => 0, 'out' => 0, 'send' => 0, 'get' => 0,
            'count_less' => 0, 'count_more' => 0, 'loss' => [], 'not_arrived' => 0, 'owed' => 0, 'now' => 0, 'losses' => 0];
        foreach ($moves as $m) {
            $r = &$rows[$m->ward_id];
            $r = $r ?? $blank;
            $cost = (float) $m->units * (float) $m->unit_cost;
            switch ($m->kind) {
                case 'in': $r['in'] += $cost; break;
                case 'use':
                    if ($m->reason === 'bill') {
                        $r['billed'] += (float) $m->units * (float) $m->unit_price;
                        $r['billed_cost'] += $cost;
                    } else {
                        $r['free'] += $cost;
                    }
                    break;
                case 'lend': $r['lent'] += $cost; break;
                case 'back': $r['back'] += $cost; break;
                case 'bill': $r['loan_billed'] += (float) $m->units * (float) $m->unit_price; break;
                case 'out': $r['out'] += $cost; break;
                case 'send': $r['send'] += $cost; break;
                case 'get': $r['get'] += $cost; break;
                case 'count':
                    $c = abs((float) $m->qty) * (float) $m->unit_cost;
                    if ($m->qty < 0) {
                        $r['count_less'] += $c;
                        $r['loss'][$m->reason] = ($r['loss'][$m->reason] ?? 0) + $c;
                    } elseif ($m->qty > 0) {
                        $r['count_more'] += $c;
                    }
                    break;
                case 'loss':
                    if ($m->reason === 'not_arrived') {
                        $r['not_arrived'] += $cost;
                    }
                    $r['loss'][$m->reason] = ($r['loss'][$m->reason] ?? 0) + $cost;
                    break;
            }
            unset($r);
        }
        foreach ($wards as $id => $w) {
            $rows[$id] = ($rows[$id] ?? $blank) + ['ward' => $w];
            $rows[$id]['owed'] = (float) WardStockMove::valid()->where('ward_id', $id)->where('kind', 'lend')->where('owed', '>', 0)->selectRaw('SUM(owed * unit_cost) s')->value('s');
            $rows[$id]['now'] = (float) WardStockBatch::where('ward_id', $id)->where('qty', '>', 0)->selectRaw('SUM(qty * unit_cost) s')->value('s');
            $rows[$id]['losses'] = array_sum($rows[$id]['loss']) - $rows[$id]['count_more'];
        }
        uasort($rows, fn ($a, $b) => strcasecmp($a['ward']->name, $b['ward']->name));

        return $rows;
    }

    /** Item by item for one ward between two dates: [name, unit, in, used, lent, back, losses, out, now]. */
    public static function itemReport(Ward $w, Carbon $from, Carbon $to): array
    {
        $moves = WardStockMove::valid()->where('ward_id', $w->id)->whereBetween('done_at', [$from, $to])->get()->groupBy('variation_id');
        $now = self::onHand($w->id);
        $vids = $moves->keys()->merge(array_keys($now))->unique();
        $vars = Variation::with('product.unit')->whereIn('id', $vids->all() ?: [0])->get()->keyBy('id');
        $out = [];
        foreach ($vids as $vid) {
            $ms = $moves->get($vid, collect());
            $sum = fn ($kinds, $f = null) => round((float) $ms->filter(fn ($m) => in_array($m->kind, (array) $kinds, true) && (! $f || $f($m)))->sum('units'), 2);
            $less = round((float) $ms->where('kind', 'count')->filter(fn ($m) => $m->qty < 0)->sum(fn ($m) => -$m->qty), 2);
            $more = round((float) $ms->where('kind', 'count')->filter(fn ($m) => $m->qty > 0)->sum('qty'), 2);
            $out[] = ['name' => self::name($vars->get($vid)), 'unit' => self::unit($vars->get($vid)), 'in' => $sum(['in', 'get']), 'billed' => $sum('use', fn ($m) => $m->reason === 'bill'),
                'free' => $sum('use', fn ($m) => $m->reason !== 'bill'), 'lent' => $sum('lend'), 'back' => $sum('back'),
                'losses' => round($sum('loss', fn ($m) => $m->reason !== 'not_arrived') + $less - $more, 2), 'out' => $sum(['out', 'send']), 'now' => (float) ($now[$vid] ?? 0)];
        }
        usort($out, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $out;
    }
}
