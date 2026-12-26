<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Events\ExpenseCreatedOrModified;
use App\ExpenseCategory;
use App\Payroll\Payroll;
use App\Payroll\PayrollBook;
use App\Payroll\PayrollException;
use App\Payroll\PayrollLineType;
use App\Payroll\PayrollRules;
use App\Payroll\PayrollStaff;
use App\Procedure;
use App\StaffShare;
use App\StaffSharePay;
use App\StaffShareRule;
use App\TheatreBooking;
use App\Transaction;
use App\User;
use App\WardStockMove;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: what the surgeon, the anaesthetist and the others earn on an operation. Off until the hospital
 * switches it on; nothing about how is imposed:
 *
 *  - RULES (staff_share_rules): for a role, a percentage (of the operation, of the anaesthesia, of both), a fixed amount,
 *    or nothing (salary only). Another rule for one operation, one person, or one person on one operation: the closest
 *    one counts (person + operation, person, operation, the role).
 *  - SHARES (staff_shares): worked out when the operation is finished, kept with the rule of that day. The person in
 *    charge may change one or add somebody, with a reason; those are never worked out again.
 *  - WHEN it is owed (setting): the operation is done | the patient has paid everything | as the patient pays.
 *  - PAID (staff_share_pays): now (an expense, out of the register) or on the salary of a month (a line of the payroll).
 *    An expense deleted, a salary line taken off: owed again, by itself.
 */
class StaffShares
{
    const ROLES = ['surgeon', 'anaesthetist', 'assistant', 'scrub', 'circulating'];

    const KINDS = ['none', 'pct', 'fixed'];

    const BASES = ['operation', 'anaesthesia', 'total'];

    const WHEN = ['done', 'paid', 'part'];

    protected static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('staff_share_pays');
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'theatre') && (bool) ClinicSettings::get($business_id, 'share_on');
    }

    /** Rules, everybody's shares, paying. */
    public static function mayManage($u = null): bool
    {
        return ($u ?: auth()->user())->can('theatre.shares');
    }

    /** Each person their own, when the hospital shows them. */
    public static function maySeeOwn($business_id, $u = null): bool
    {
        $u = $u ?: auth()->user();

        return self::on($business_id) && ClinicSettings::get($business_id, 'share_show') && StaffShare::where('business_id', $business_id)->where('user_id', $u->id)->exists();
    }

    public static function money($n): string
    {
        return TheatreCosts::money($n);
    }

    // ------------------------------------------------------------------ the rules

    /** The rule closest to this person on this operation, or null. $rules: of the hospital. */
    public static function ruleFor($rules, $role, $procedure_id, $user_id): ?StaffShareRule
    {
        return $rules->filter(fn ($r) => $r->role === $role && (! $r->procedure_id || (int) $r->procedure_id === (int) $procedure_id) && (! $r->user_id || (int) $r->user_id === (int) $user_id))
            ->sortByDesc(fn ($r) => ($r->user_id ? 2 : 0) + ($r->procedure_id ? 1 : 0))->first();
    }

    private static function number($raw)
    {
        $raw = trim((string) $raw);

        return $raw === '' ? null : (float) (new Util())->num_uf($raw);
    }

    /** One rule checked: [kind, amount, base]. $f: the box where an error is said. */
    private static function readRule(array $in, $f): array
    {
        $kind = $in['kind'] ?? 'none';
        if (! in_array($kind, self::KINDS, true)) {
            throw TheatreException::items([$f => __('opshare.e_kind')]);
        }
        if ($kind === 'none') {
            return ['kind' => 'none', 'amount' => 0, 'base' => 'total'];
        }
        $n = $kind === 'pct' ? str_replace(',', '.', trim((string) ($in['amount'] ?? ''))) : self::number($in['amount'] ?? '');
        if ($n === null || ! is_numeric($n) || $n <= 0 || $n > ($kind === 'pct' ? 100 : 100000000)) {
            throw TheatreException::items([$f => __($kind === 'pct' ? 'opshare.e_pct' : 'opshare.e_amount')]);
        }
        $base = $in['base'] ?? 'total';

        return ['kind' => $kind, 'amount' => round((float) $n, 4), 'base' => in_array($base, self::BASES, true) ? $base : 'total'];
    }

    /** The habits and the rule of each role. $in: share_on, share_when, share_less_items, share_show, share_taxed (when the payroll is on), r[role][kind|amount|base]. */
    public static function saveHabits($business_id, array $in, $user_id): void
    {
        if (! in_array($in['share_when'] ?? '', self::WHEN, true)) {
            throw new TheatreException(__('opshare.e_when'));
        }
        $rows = [];
        foreach (self::ROLES as $role) {
            $rows[$role] = self::readRule((array) ($in['r'][$role] ?? []), 'r_'.$role);
        }
        DB::transaction(function () use ($business_id, $in, $rows, $user_id) {
            foreach ($rows as $role => $row) {
                $r = StaffShareRule::where('business_id', $business_id)->where('role', $role)->whereNull('procedure_id')->whereNull('user_id')->first() ?: new StaffShareRule(['business_id' => $business_id, 'role' => $role, 'created_by' => $user_id]);
                $r->fill($row)->save();
            }
            ClinicSettings::put($business_id, ['share_on' => ! empty($in['share_on']), 'share_when' => $in['share_when'], 'share_less_items' => ! empty($in['share_less_items']), 'share_show' => ! empty($in['share_show'])]);
            if (! empty($in['has_taxed'])) {
                self::lineType($business_id)->update(['is_taxable' => ! empty($in['share_taxed'])]);
            }
        });
    }

    /** An exception: another rule for one operation, one person, or both. */
    public static function saveException($business_id, array $in, $user_id): StaffShareRule
    {
        $err = [];
        $role = $in['role'] ?? '';
        if (! in_array($role, self::ROLES, true)) {
            $err['role'] = __('opshare.e_role');
        }
        $p = (int) ($in['procedure_id'] ?? 0);
        $u = (int) ($in['user_id'] ?? 0);
        if (($p && ! Procedure::forBusiness($business_id)->whereKey($p)->exists()) || ($u && ! User::where('business_id', $business_id)->whereKey($u)->exists()) || (! $p && ! $u)) {
            $err['for'] = __('opshare.e_for');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        $r = StaffShareRule::where('business_id', $business_id)->where('role', $role)->where('procedure_id', $p ?: null)->where('user_id', $u ?: null)->first()
            ?: new StaffShareRule(['business_id' => $business_id, 'role' => $role, 'procedure_id' => $p ?: null, 'user_id' => $u ?: null, 'created_by' => $user_id]);
        $r->fill(self::readRule($in, 'amount'))->save();

        return $r;
    }

    /** "30% of the operation", "15 000 FCFA", "Salary only". */
    public static function ruleWords($kind, $amount, $base): string
    {
        return $kind === 'pct' ? __('opshare.w_pct', ['pct' => self::pct($amount), 'base' => __('opshare.base_'.($base ?: 'total'))]) : ($kind === 'fixed' ? self::money($amount) : __('opshare.kind_none'));
    }

    public static function pct($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }

    // ------------------------------------------------------------------ worked out

    /** Who was there: [[role, user id or null, name or null], ...]. */
    private static function people(TheatreBooking $b): array
    {
        $out = [];
        foreach (['surgeon' => $b->surgeon_id, 'anaesthetist' => $b->anaesthetist_id] as $role => $id) {
            if ($id) {
                $out[] = [$role, (int) $id, null];
            }
        }
        foreach ($b->team()->get() as $m) {
            if (in_array($m->role, self::ROLES, true) && ($m->user_id || trim((string) $m->name) !== '')) {
                $out[] = [$m->role, $m->user_id ? (int) $m->user_id : null, $m->user_id ? null : trim($m->name)];
            }
        }

        return collect($out)->unique(fn ($x) => json_encode($x))->values()->all();
    }

    /** What the percentage is taken on: [operation, anaesthesia, total], after a reduction of the price and, if wanted, the items the hospital paid for. */
    public static function bases(TheatreBooking $b): array
    {
        $full = (float) $b->fee + (float) $b->anaesthesia_fee;
        $charged = $b->charged_amount !== null ? (float) $b->charged_amount : $full;
        $k = $full > 0 ? $charged / $full : 0;
        $an = round((float) $b->anaesthesia_fee * $k, 4);
        $op = $full > 0 ? round((float) $b->fee * $k, 4) : $charged;
        if (ClinicSettings::get($b->business_id, 'share_less_items') && Schema::hasColumn('ward_stock_moves', 'theatre_booking_id')) {
            $op = max(0, $op - (float) WardStockMove::valid()->where('theatre_booking_id', $b->id)->where('kind', 'use')->where('reason', 'free')->sum(DB::raw('units * unit_cost')));
        }

        return ['operation' => round($op, 4), 'anaesthesia' => $an, 'total' => round($op + $an, 4)];
    }

    private static function same(StaffShare $s, $role, $uid, $name): bool
    {
        return $s->role === $role && ($uid ? (int) $s->user_id === $uid : ! $s->user_id && mb_strtolower((string) $s->name) === mb_strtolower((string) $name));
    }

    /**
     * The shares of a finished operation, worked out with the rules of now. What was changed by hand, or already paid,
     * is left as it is. Returns how many were written or changed.
     */
    public static function refresh(TheatreBooking $b): int
    {
        if (! self::on($b->business_id)) {
            return 0;
        }

        return DB::transaction(function () use ($b) {
            $b = TheatreBooking::lockForUpdate()->find($b->id);
            if (! $b || $b->status !== 'completed') {
                return 0;
            }
            $rules = StaffShareRule::where('business_id', $b->business_id)->get();
            $have = StaffShare::where('theatre_booking_id', $b->id)->get();
            $paid = self::paidOf($have);
            $bases = self::bases($b);
            $free = $b->outcome !== 'done' && (float) $b->charged_amount <= 0; // stopped, nothing asked from the patient
            $n = 0;
            $kept = [];
            foreach (self::people($b) as [$role, $uid, $name]) {
                $r = self::ruleFor($rules, $role, $b->procedure_id, $uid);
                $s = $have->first(fn ($s) => self::same($s, $role, $uid, $name));
                if ($s && ($s->by_hand || ($paid[$s->id] ?? 0) > 0)) {
                    $kept[] = $s->id;
                    continue;
                }
                if (! $r || $r->kind === 'none') {
                    continue;
                }
                $base = $r->kind === 'pct' ? $bases[$r->base] : 0;
                $amount = $free ? 0 : ($r->kind === 'pct' ? round($base * $r->amount / 100) : $r->amount);
                $s = $s ?: new StaffShare(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'role' => $role, 'user_id' => $uid, 'name' => $name, 'created_by' => optional(auth()->user())->id]);
                $s->fill(['kind' => $r->kind, 'rate' => $r->amount, 'base' => $r->kind === 'pct' ? $r->base : null, 'base_amount' => $base, 'amount' => $amount, 'done_at' => $b->ended_at ?: now()]);
                if ($s->isDirty()) {
                    $s->save();
                    $n++;
                }
                $kept[] = $s->id;
            }
            foreach ($have as $s) { // somebody corrected out of the team, or a role that earns nothing now
                if (! in_array($s->id, $kept) && ! $s->by_hand && ($paid[$s->id] ?? 0) <= 0) {
                    $s->delete();
                    $n++;
                }
            }

            return $n;
        });
    }

    /** Operations of a period worked out again (the rules changed, or were just written). */
    public static function workOut($business_id, Carbon $from, Carbon $to): int
    {
        $n = 0;
        foreach (TheatreBooking::forBusiness($business_id)->where('status', 'completed')->whereBetween('ended_at', [$from, $to])->orderBy('id')->get() as $b) {
            $n += self::refresh($b) ? 1 : 0;
        }

        return $n;
    }

    // ------------------------------------------------------------------ owed and paid

    /** What was really paid or put on a salary: [share id => amount]. An expense that was deleted counts no more. */
    private static function paidOf($shares): array
    {
        $ids = collect($shares)->pluck('id')->all();
        if (! $ids) {
            return [];
        }

        return self::validPays()->whereIn('staff_share_pays.staff_share_id', $ids)->groupBy('staff_share_pays.staff_share_id')
            ->selectRaw('staff_share_pays.staff_share_id as id, SUM(staff_share_pays.amount) as n')->pluck('n', 'id')->map(fn ($n) => (float) $n)->all();
    }

    private static function validPays()
    {
        return StaffSharePay::leftJoin('transactions as x', fn ($j) => $j->on('x.id', '=', 'staff_share_pays.expense_id')->where('x.type', 'expense'))
            ->where(fn ($q) => $q->whereNotNull('staff_share_pays.salary_month')->orWhereNotNull('x.id'));
    }

    /** How much of the bill of each operation is paid, 0 to 1: [booking id => part]. */
    private static function patientPaid($bookings): array
    {
        $out = $bill = [];
        foreach ($bookings as $b) {
            if ((float) $b->charged_amount <= 0) {
                $out[$b->id] = 1.0;
                continue;
            }
            // (operations finished before their bill was kept: found by its line)
            $bill[$b->id] = $b->fee_transaction_id ?: (int) Transaction::where('business_id', $b->business_id)->where('contact_id', $b->contact_id)->where('type', 'sell')
                ->whereHas('sell_lines', fn ($q) => $q->where('sell_line_note', 'like', '%'.$b->ref_no.'%'))->value('id');
        }
        $total = $bill ? Transaction::whereIn('id', array_filter($bill))->where('type', 'sell')->pluck('final_total', 'id') : collect();
        $paid = $bill ? DB::table('transaction_payments')->whereIn('transaction_id', array_filter($bill))->groupBy('transaction_id')->selectRaw('transaction_id, SUM(IF(is_return = 0, amount, amount * -1)) as n')->pluck('n', 'transaction_id') : collect();
        foreach ($bill as $id => $t) { // its bill was cancelled: nothing
            $out[$id] = ! isset($total[$t]) ? 0.0 : ((float) $total[$t] <= 0 ? 1.0 : max(0.0, min(1.0, (float) ($paid[$t] ?? 0) / (float) $total[$t])));
        }

        return $out;
    }

    /** Adds to each share: due (owed today), paid, left (due - paid), wait (will be owed when the patient pays), state. */
    public static function count($business_id, $shares)
    {
        $shares = collect($shares);
        $paid = self::paidOf($shares);
        $when = ClinicSettings::get($business_id, 'share_when');
        $part = $when === 'done' ? [] : self::patientPaid($shares->pluck('booking')->filter()->unique('id'));

        return $shares->each(function ($s) use ($paid, $when, $part) {
            $k = $when === 'done' ? 1.0 : ($part[$s->theatre_booking_id] ?? 0.0);
            $k = $when === 'paid' ? ($k >= 0.9999 ? 1.0 : 0.0) : $k;
            $s->due = $k >= 0.9999 ? $s->amount : floor($s->amount * $k);
            $s->paid = $paid[$s->id] ?? 0.0;
            $s->left = max(0.0, round($s->due - $s->paid, 2));
            $s->wait = max(0.0, round($s->amount - max($s->due, $s->paid), 2));
            $s->state = $s->left > 0.004 ? 'due' : ($s->wait > 0.004 ? 'wait' : ($s->amount > 0 ? 'paid' : 'zero'));
        });
    }

    public static function key(StaffShare $s): string
    {
        return $s->user_id ? 'u'.$s->user_id : 'n'.md5(mb_strtolower((string) $s->name));
    }

    public static function who(StaffShare $s): string
    {
        return $s->user_id ? (trim((string) optional($s->person)->user_full_name) ?: '—') : (string) $s->name;
    }

    /** Shares of a month, and those of the year before it still owed or waiting, counted. $user_id: one person's own. */
    public static function ofMonth($business_id, Carbon $month, $user_id = null)
    {
        $from = $month->copy()->startOfMonth();
        $all = StaffShare::where('business_id', $business_id)->whereBetween('done_at', [$from->copy()->subYear(), $month->copy()->endOfMonth()])->when($user_id, fn ($q) => $q->where('user_id', $user_id))
            ->with(['person', 'booking.patient', 'pays.expense'])->orderBy('done_at')->get();

        return self::count($business_id, $all)->filter(fn ($s) => $s->done_at->gte($from) || $s->left > 0.004 || $s->wait > 0.004)->values();
    }

    /** One line per person: who, n (operations of the month), earned (this month), wait, left, paid (of this month). */
    public static function perPerson($shares, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $out = [];
        foreach ($shares->groupBy(fn ($s) => self::key($s)) as $k => $g) {
            $m = $g->filter(fn ($s) => $s->done_at->gte($from));
            $out[] = ['key' => $k, 'who' => self::who($g->first()), 'user_id' => $g->first()->user_id, 'n' => $m->pluck('theatre_booking_id')->unique()->count(), 'earned' => $m->sum('amount'), 'wait' => $g->sum('wait'), 'left' => $g->sum('left'), 'paid' => $m->sum('paid')];
        }
        usort($out, fn ($a, $b) => [$b['left'], $a['who']] <=> [$a['left'], $b['who']]);

        return $out;
    }

    /** How it was worked out: "40% of the operation (150 000 FCFA)". */
    public static function how(StaffShare $s): string
    {
        if ($s->by_hand) {
            return __('opshare.how_hand').($s->why ? ': '.$s->why : '');
        }

        return $s->kind === 'pct' ? __('opshare.how_pct', ['pct' => self::pct($s->rate), 'base' => __('opshare.base_'.($s->base ?: 'total'))]).' ('.self::money($s->base_amount).')' : __('opshare.how_fixed');
    }

    /** When and how it was paid: [[words, the payment], ...] (pays.expense loaded). */
    public static function paidWords(StaffShare $s): array
    {
        return $s->pays->filter(fn ($p) => $p->salary_month || $p->expense)->map(fn ($p) => [$p->salary_month
            ? __('opshare.by_salary', ['amount' => self::money($p->amount), 'month' => self::monthName($p->salary_month)])
            : __('opshare.by_expense', ['amount' => self::money($p->amount), 'date' => $p->created_at->format('d/m/Y'), 'ref' => $p->expense->ref_no]), $p])->values()->all();
    }

    // ------------------------------------------------------------------ changed by the person in charge

    public static function change(StaffShare $s, $raw, $why, $user_id): void
    {
        $n = self::number($raw);
        $why = trim((string) $why);
        $err = [];
        if ($n === null || $n < 0 || $n > 100000000) {
            $err['amount'] = __('opshare.e_amount0');
        }
        if (mb_strlen($why) < 3) {
            $err['why'] = __('opshare.e_why');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        DB::transaction(function () use ($s, $n, $why) {
            $s = StaffShare::lockForUpdate()->findOrFail($s->id);
            $paid = self::paidOf([$s])[$s->id] ?? 0;
            if ($n < $paid - 0.004) {
                throw TheatreException::items(['amount' => __('opshare.e_paid_more', ['paid' => self::money($paid)])]);
            }
            $s->update(['amount' => round($n, 2), 'by_hand' => 1, 'why' => mb_substr($why, 0, 255)]);
        });
    }

    /** Somebody the rules do not know: a visiting surgeon, a second assistant. $in: role, user_id or name, amount, why. */
    public static function add(TheatreBooking $b, array $in, $user_id): StaffShare
    {
        $err = [];
        $role = $in['role'] ?? '';
        $u = (int) ($in['user_id'] ?? 0);
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 150);
        $n = self::number($in['amount'] ?? '');
        if (! in_array($role, self::ROLES, true)) {
            $err['role'] = __('opshare.e_role');
        }
        if ($u ? ! User::where('business_id', $b->business_id)->whereKey($u)->exists() : $name === '') {
            $err['who'] = __('opshare.e_who');
        }
        if ($n === null || $n <= 0 || $n > 100000000) {
            $err['amount'] = __('opshare.e_amount');
        }
        if ($b->status !== 'completed') {
            throw new TheatreException(__('opshare.e_not_done'));
        }
        if ($err) {
            throw TheatreException::items($err);
        }

        return DB::transaction(function () use ($b, $role, $u, $name, $n, $in, $user_id) {
            TheatreBooking::where('id', $b->id)->lockForUpdate()->first();
            foreach (StaffShare::where('theatre_booking_id', $b->id)->get() as $s) {
                if (self::same($s, $role, $u ?: null, $name)) {
                    throw TheatreException::items(['who' => __('opshare.e_already', ['who' => self::who($s)])]);
                }
            }

            return StaffShare::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'role' => $role, 'user_id' => $u ?: null, 'name' => $u ? null : $name, 'kind' => 'fixed', 'rate' => $n, 'amount' => round($n, 2),
                'by_hand' => 1, 'why' => mb_substr(trim((string) ($in['why'] ?? '')), 0, 255) ?: null, 'done_at' => $b->ended_at ?: now(), 'created_by' => $user_id]);
        });
    }

    // ------------------------------------------------------------------ paying

    /** The shares ticked, of one person, with something owed. */
    private static function toPay($business_id, array $ids)
    {
        $list = StaffShare::where('business_id', $business_id)->whereIn('id', array_map('intval', $ids))->with(['booking', 'person'])->orderBy('id')->lockForUpdate()->get();
        $list = self::count($business_id, $list)->filter(fn ($s) => $s->left > 0.004)->values();
        if ($list->isEmpty()) {
            throw new TheatreException(__('opshare.e_none'));
        }
        if ($list->map(fn ($s) => self::key($s))->unique()->count() > 1) {
            throw new TheatreException(__('opshare.e_one_person'));
        }

        return $list;
    }

    private static function once($business_id, $token): ?string
    {
        $token = mb_substr(preg_replace('/\W/', '', (string) $token), 0, 40) ?: null;
        if ($token && StaffSharePay::where('business_id', $business_id)->where('token', $token)->exists()) {
            throw new TheatreException(__('opcost.e_twice'));
        }

        return $token;
    }

    /** Paid now: an expense, out of the open register. Returns [words, the expense]. */
    public static function payNow($business_id, array $ids, array $in, $user): array
    {
        $methods = (new TransactionUtil())->payment_types(null, false, $business_id);
        $method = $in['method'] ?? '';
        if (! array_key_exists($method, $methods) || $method === 'advance') {
            throw TheatreException::items(['method' => __('inpatient.err_method')]);
        }

        return DB::transaction(function () use ($business_id, $ids, $in, $user, $method) {
            $list = self::toPay($business_id, $ids);
            $token = self::once($business_id, $in['token'] ?? null);
            $total = round($list->sum('left'), 2);
            $register = ClinicCashier::openRegister($user->id);
            $loc = optional($register)->location_id ?: BusinessLocation::where('business_id', $business_id)->where('is_active', 1)->value('id');
            $cat = ExpenseCategory::where('business_id', $business_id)->whereIn('name', [trans('opshare.category', [], 'en'), trans('opshare.category', [], 'fr')])->first()
                ?: ExpenseCategory::create(['business_id' => $business_id, 'name' => __('opshare.category')]);
            $util = new Util();
            $row = ['amount' => $util->num_f($total), 'method' => $method, 'paid_on' => $util->format_date(now()->toDateTimeString(), true), 'note' => ''];
            $acc = json_decode((string) BusinessLocation::where('id', $loc)->value('default_payment_accounts'), true);
            if (! empty($acc[$method]['account'])) {
                $row['account_id'] = $acc[$method]['account'];
            }
            $who = self::who($list->first());
            $ref = mb_substr(trim((string) ($in['reference'] ?? '')), 0, 100);
            if ($ref !== '' && preg_match('/^custom_pay_(\d)$/', $method, $m)) {
                $row['transaction_no_'.$m[1]] = $ref;
            }
            $note = __('opshare.expense_note', ['who' => $who, 'refs' => mb_substr($list->map(fn ($s) => optional($s->booking)->ref_no)->filter()->unique()->implode(', '), 0, 400)]).($ref !== '' ? ' · '.$ref : '');
            $req = Request::create(url('expenses'), 'POST', ['location_id' => $loc, 'final_total' => $total, 'transaction_date' => now()->toDateTimeString(), 'expense_category_id' => $cat->id,
                'expense_for' => $list->first()->user_id, 'additional_notes' => $note, 'payment' => [$row]]);
            $req->setUserResolver(fn () => $user);
            $tu = new TransactionUtil();
            $x = $tu->createExpense($req, $business_id, $user->id, false);
            if ($register) {
                (new CashRegisterUtil())->addSellPayments($x, [$row]);
            }
            $tu->activityLog($x, 'added');
            event(new ExpenseCreatedOrModified($x));
            foreach ($list as $s) {
                StaffSharePay::create(['business_id' => $business_id, 'staff_share_id' => $s->id, 'amount' => $s->left, 'expense_id' => $x->id, 'token' => $token, 'created_by' => $user->id]);
            }

            return [__('opshare.paid_done', ['who' => $who, 'amount' => self::money($total), 'ref' => $x->ref_no]), $x];
        });
    }

    /** Why the amount of this expense is not changed: it paid shares. */
    public static function expenseBlocker($business_id, $id, $total): ?string
    {
        if (! self::ready()) {
            return null;
        }
        $n = (float) StaffSharePay::where('business_id', $business_id)->where('expense_id', (int) $id)->sum('amount');

        return $n > 0 && abs($n - (float) $total) > 0.004 ? __('opshare.e_expense_total', ['amount' => self::money($n)]) : null;
    }

    /** May this person's shares go on a salary? The words why not, or null. */
    public static function salaryProblem($business_id, $user_id): ?string
    {
        if (! PayrollRules::enabled($business_id)) {
            return __('opshare.e_payroll_off');
        }
        $p = $user_id ? PayrollStaff::where('business_id', $business_id)->where('user_id', $user_id)->first() : null;

        return $p && (float) ($p->pay_type === 'hourly' ? $p->hourly_rate : $p->basic_salary) > 0 ? null : __('opshare.e_no_salary');
    }

    /** On the salary of a month: a line of the payroll, taxed with it. */
    public static function onSalary($business_id, array $ids, $month, $token, $user_id): string
    {
        try {
            $m = Carbon::createFromFormat('!Y-m', (string) $month)->startOfMonth();
        } catch (\Throwable $e) {
            throw TheatreException::items(['month' => __('opshare.e_month')]);
        }
        if ($m->lt(now()->startOfMonth()->subMonths(2)) || $m->gt(now()->startOfMonth()->addMonth())) {
            throw TheatreException::items(['month' => __('opshare.e_month')]);
        }

        return DB::transaction(function () use ($business_id, $ids, $m, $token, $user_id) {
            $list = self::toPay($business_id, $ids);
            $token = self::once($business_id, $token);
            $uid = $list->first()->user_id;
            if ($why = self::salaryProblem($business_id, $uid)) {
                throw new TheatreException($why);
            }
            self::notPaidYet($business_id, $uid, $m);
            self::lineType($business_id);
            foreach ($list as $s) {
                StaffSharePay::create(['business_id' => $business_id, 'staff_share_id' => $s->id, 'amount' => $s->left, 'salary_month' => $m->toDateString(), 'token' => $token, 'created_by' => $user_id]);
            }
            self::payrollAgain($business_id, $uid, $m, $user_id);

            return __('opshare.salary_done', ['who' => self::who($list->first()), 'amount' => self::money($list->sum('left')), 'month' => self::monthName($m)]);
        });
    }

    /** Taken off the salary it was put on, while that salary is not paid. */
    public static function offSalary(StaffSharePay $p, $user_id): void
    {
        DB::transaction(function () use ($p, $user_id) {
            $p = StaffSharePay::with('share')->lockForUpdate()->findOrFail($p->id);
            if (! $p->salary_month) {
                throw new TheatreException(__('opshare.e_expense'));
            }
            self::notPaidYet($p->business_id, $p->share->user_id, $p->salary_month);
            $p->delete();
            self::payrollAgain($p->business_id, $p->share->user_id, $p->salary_month, $user_id);
        });
    }

    public static function monthName($m): string
    {
        return Carbon::parse($m)->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    }

    private static function payroll($business_id, $user_id, $m): ?Payroll
    {
        return Payroll::where('business_id', $business_id)->where('user_id', $user_id)->where('salary_month', Carbon::parse($m)->startOfMonth()->toDateString())->first();
    }

    private static function notPaidYet($business_id, $user_id, $m): void
    {
        $p = self::payroll($business_id, $user_id, $m);
        if ($p && $p->isPaid()) {
            throw new TheatreException(__('opshare.e_salary_paid', ['month' => self::monthName($m)]));
        }
    }

    /** The salary of that month was already made: made again with the new line (it has to be approved again). */
    private static function payrollAgain($business_id, $user_id, $m, $actor_id): void
    {
        $p = self::payroll($business_id, $user_id, $m);
        if (! $p) {
            return;
        }
        $d = $p->details()->get();
        try {
            PayrollBook::save($business_id, $user_id, Carbon::parse($m), $d->where('status', 1)->where('is_share', '!=', 1)->map(fn ($x) => ['title' => $x->title, 'amount' => (float) $x->amount])->values()->all(),
                $d->where('status', 0)->map(fn ($x) => ['title' => $x->title, 'amount' => (float) $x->amount, 'loan_id' => $x->staff_loan_id])->values()->all(), $actor_id, $p->hours_worked);
        } catch (PayrollException $e) {
            throw new TheatreException($e->getMessage());
        }
    }

    // ------------------------------------------------------------------ asked by the payroll (App\Payroll)

    /** The payroll line of the shares; the hospital may rename it and say whether it is taxed. */
    public static function lineType($business_id): PayrollLineType
    {
        $t = PayrollLineType::where('business_id', $business_id)->where('code', 'shares')->first();
        if ($t) {
            return $t;
        }
        $title = __('opshare.line');
        if (PayrollLineType::where('business_id', $business_id)->where('kind', 'allowance')->where('title', $title)->exists()) {
            $title .= ' *'; // one of the hospital's own, typed by hand, has that name
        }

        return PayrollLineType::create(['business_id' => $business_id, 'kind' => 'allowance', 'title' => $title, 'is_taxable' => 1, 'status' => 1, 'code' => 'shares']);
    }

    /** What is on this person's salary of this month: [title, amount, is_taxable], or null. The payroll always takes it from here. */
    public static function salaryLine($business_id, $user_id, $month): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $n = (float) StaffSharePay::where('staff_share_pays.business_id', $business_id)->whereDate('salary_month', Carbon::parse($month)->startOfMonth()->toDateString())
            ->whereHas('share', fn ($q) => $q->where('user_id', $user_id))->sum('amount');
        if ($n <= 0.004) {
            return null;
        }
        $t = self::lineType($business_id);

        return ['title' => $t->title, 'amount' => round($n, 2), 'is_taxable' => (bool) $t->is_taxable, 'is_share' => 1];
    }
}
