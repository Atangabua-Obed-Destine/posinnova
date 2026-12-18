<?php

namespace App\Utils;

use App\Admission;
use App\Bed;
use App\MorgueRecord;
use App\MorgueSlot;
use App\SocialCase;
use App\TransactionPayment;
use App\Visit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: a death, the family's whole bill, and the release of the body.
 *
 *  - A death ends the stay at once (bed days stop the day of death, the bed is free), whether it is written at the
 *    discharge ("died") or at the morgue's intake. Paying first never blocks it: what is owed moves to the release.
 *  - The release shows everything the family owes for the deceased: the stay, the emergency, the pharmacy, the
 *    morgue fees up to that day. Money brought in parts before the funeral is taken on what is already billed.
 *  - Released while money is owed: somebody answers for it (name, link, phone, ID card), by a date, and signs the
 *    acknowledgement printed with the release paper. It needs someone allowed to (morgue.release_unpaid), or a help
 *    file that allowed it (App\Utils\SocialHelp), or a hospital that does not ask for payment first.
 *  - Afterwards the invoices owed that day are followed: what was paid since, what is left, the promise date passed.
 */
class BodyRelease
{
    const PAY_BY_MONTHS = 12;

    public static function ready(): bool
    {
        static $r = null;

        return $r ??= Schema::hasColumn('morgue_records', 'debtor_name');
    }

    // ------------------------------------------------------------------ the death ends the stay

    /**
     * Ends a stay on the day of death: bed days up to then, the bed free, the visit closed, what is owed written on
     * the stay (never refused). Returns what is still owed.
     */
    public static function closeStay(Admission $a, $when, $user_id): float
    {
        $when = Carbon::parse($when);
        if ($when->lt(Carbon::parse($a->admission_date))) {
            $when = Carbon::parse($a->admission_date);
        }
        $bill = new AdmissionBill();
        self::dropDaysAfter($a, $when);
        $bill->catchUp($a, $user_id, $when);
        $a->refresh();
        $owed = round($bill->balance($a), 4);
        if ((float) $a->credit > 0.004) {
            $bill->keepCreditOnAccount($a);   // the deposit left stays with the family's account
            $a->refresh();
        }
        $a->status = 'discharged';
        $a->discharge_date = $when;
        $a->discharge_authorized_by = $user_id;
        $a->discharge_outcome = 'died';
        if ($owed > 0.004) {
            $a->discharge_balance = $owed;
            $a->discharge_balance_reason = __('morgue.died_balance');
            $a->discharge_balance_by = $user_id;
        }
        $a->save();
        if ($a->bed_id) {
            Bed::where('id', $a->bed_id)->update(['status' => 'available']);
        }
        if ($a->visit_id) {
            Visit::where('id', $a->visit_id)->where('status', '!=', 'closed')->update(['status' => 'closed', 'closed_by' => $user_id, 'closed_at' => now()]);
        }

        return $owed;
    }

    /**
     * Bed days the night job billed after the death (the death written late) come off the bill when nothing was paid
     * on them. Returns how many could not (paid already: the cashier gives the money back).
     */
    public static function dropDaysAfter(Admission $a, Carbon $when): int
    {
        $keep = (new AdmissionBill())->dayKeys($a, $when, true);
        $kept = 0;
        foreach (\App\AdmissionBedDay::where('admission_id', $a->id)->whereNotIn('day_key', $keep ?: ['0000-00-00'])->where('day_key', '>', Carbon::parse($a->admission_date)->toDateString())->get() as $d) {
            if ($d->transaction_id) {
                $paid = (float) TransactionPayment::where('transaction_id', $d->transaction_id)->sum('amount');
                if ($paid > 0.004 || ClinicInsurance::voidBlocker($d->transaction_id)) {
                    $kept++;
                    continue;
                }
                $res = ClinicInsurance::voidFor($a->business_id, $d->transaction_id);
                $res = $res === true ? (new TransactionUtil())->deleteSale($a->business_id, $d->transaction_id) : $res;
                if (isset($res['success']) && ! $res['success']) {
                    $kept++;
                    continue;
                }
                \App\VisitCharge::where('business_id', $a->business_id)->where('reference_id', $d->transaction_id)->get()->each->delete();
            }
            $d->delete();
        }

        return $kept;
    }

    /** At the morgue's intake: a stay still open is ended at the time of death, an open visit closed. What is owed. */
    public static function endCare(int $business_id, $contact_id, $when, $user_id): ?float
    {
        if (! $contact_id) {
            return null;
        }
        $owed = null;
        foreach (Admission::forBusiness($business_id)->where('contact_id', $contact_id)->where('status', 'active')->get() as $a) {
            $owed = (float) $owed + self::closeStay($a, $when, $user_id);
        }
        Visit::where('business_id', $business_id)->where('contact_id', $contact_id)->whereIn('status', ['open', 'admitted'])
            ->update(['status' => 'closed', 'closed_by' => $user_id, 'closed_at' => now()]);

        return $owed;
    }

    // ------------------------------------------------------------------ the family's bill

    /** The account the family pays: the deceased's own, else the one opened for them at the morgue. */
    public static function payer(MorgueRecord $r): ?int
    {
        return $r->contact_id ? (int) $r->contact_id : ($r->bill_contact_id ? (int) $r->bill_contact_id : null);
    }

    /**
     * Everything owed for the deceased: ['invoices' => rows (oldest first, with what), 'billed' => owed on them,
     * 'fee' => morgue fees not billed yet, 'days' => n, 'total' => all of it, 'paid' => paid on them so far].
     */
    public static function account(MorgueRecord $r, $at = null): array
    {
        $cid = self::payer($r);
        $rows = $cid ? ClinicCashier::dueInvoices($r->business_id, $cid) : collect();
        $rows = $rows->map(function ($x) {
            $x->what = ClinicCashier::describe($x);

            return $x;
        });
        $fee = $r->status === 'in_storage' ? ['days' => MorgueBill::fee($r, $at)['days'], 'total' => MorgueBill::notBilled($r, $at)]
            : ['days' => MorgueBill::fee($r, $r->released_at ?: $at)['days'], 'total' => 0];
        $billed = round($rows->sum('due'), 4);

        return ['invoices' => $rows, 'billed' => $billed, 'fee' => (float) $fee['total'], 'days' => $fee['days'], 'total' => round($billed + $fee['total'], 4),
            'paid' => round($rows->sum('paid'), 4)];
    }

    /** What is still owed of what was owed at the release (live). */
    public static function owedNow(MorgueRecord $r): float
    {
        $ids = array_filter(array_map('intval', (array) json_decode((string) $r->release_invoices, true)));
        if (! $ids) {
            return 0.0;
        }
        $cid = self::payer($r);

        return $cid ? round(ClinicCashier::dueInvoices($r->business_id, $cid)->whereIn('id', $ids)->sum('due'), 4) : 0.0;
    }

    /** The invoices of the release still owed (for a payment after it). */
    private static function owedRows(MorgueRecord $r)
    {
        $ids = array_filter(array_map('intval', (array) json_decode((string) $r->release_invoices, true)));
        $cid = self::payer($r);

        return $cid && $ids ? ClinicCashier::dueInvoices($r->business_id, $cid)->whereIn('id', $ids)->values() : collect();
    }

    /**
     * Money brought by the family: before the release, on what is billed already (the morgue fees are billed on the
     * day of the release); after it, on what was owed that day. Oldest first, into the cashier's open register.
     */
    public static function receive(MorgueRecord $r, $amount, $method, $user_id, array $extra = []): array
    {
        $tu = new TransactionUtil();
        $amount = round((float) $amount, 4);
        if ($amount <= 0) {
            throw new BodyReleaseException(__('morgue.err_amount'));
        }
        $before = $r->status === 'in_storage';
        $acc = $before ? self::account($r) : null;
        $rows = $before ? $acc['invoices'] : self::owedRows($r);
        $due = $before ? $acc['total'] : round($rows->sum('due'), 4);   // before the release: the morgue fees up to today too
        if ($due <= 0.004) {
            throw new BodyReleaseException(__('morgue.err_nothing_owed'));
        }
        if ($amount > $due + 0.004) {
            throw new BodyReleaseException(__($before ? 'morgue.err_more_than_total' : 'morgue.err_more_than_owed', ['due' => $tu->num_f($due, true)]));
        }

        return DB::transaction(function () use ($r, $rows, $amount, $method, $user_id, $extra, $before, $acc) {
            if ($before && $amount > $acc['billed'] + 0.004) {
                MorgueBill::bill($r, now(), $user_id);   // the family pays the morgue fees now: billed up to today
                $r->refresh();
                $rows = self::account($r)['invoices'];
            }
            $parent = self::payInvoices($r, $rows, $amount, $method, $user_id, $extra);
            if ($r->status !== 'in_storage' && self::owedNow($r) <= 0.004) {
                $r->update(['debt_settled_at' => now()]);
            }

            return ['paid' => $amount, 'ref' => $parent->payment_ref_no ?? null];
        });
    }

    private static function payInvoices(MorgueRecord $r, $rows, float $amount, $method, $user_id, array $extra)
    {
        $tu = new TransactionUtil();
        $alloc = ClinicCashier::allocateOldestFirst($rows, $amount);
        $req = new Request(array_merge(['contact_id' => self::payer($r), 'method' => in_array($method, array_keys((new Util())->payment_types(null, false, $r->business_id)), true) ? $method : 'cash',
            'note' => mb_substr($r->ref_no.' · '.$r->deceased_name, 0, 180), 'paid_on' => now()->toDateTimeString()], $extra));
        $parent = $tu->payContactByInvoices($req, $alloc, false);
        foreach (TransactionPayment::where('parent_id', $parent->id)->get() as $child) {
            ClinicCashier::postToRegister($user_id, $child->transaction_id, $child->method, $child->amount);
        }

        return $parent;
    }

    // ------------------------------------------------------------------ who may let the body go owing

    /** A help file that lets the family take the body owing (decided during the last stay or since the death). */
    public static function helpFor(MorgueRecord $r): ?SocialCase
    {
        if (! $r->contact_id || ! SocialHelp::available()) {
            return null;
        }
        $since = Admission::forBusiness($r->business_id)->where('contact_id', $r->contact_id)->max('admission_date');
        $since = $since ? Carbon::parse($since) : Carbon::parse($r->date_of_death ?: $r->received_at)->subDay();

        return SocialCase::forBusiness($r->business_id)->where('contact_id', $r->contact_id)->where('status', 'approved')->where('may_leave', 1)
            ->where('decided_at', '>=', $since)->latest('id')->first();
    }

    /** Must the family pay everything before the body goes? (the hospital's choice, Clinic settings) */
    public static function payFirst(int $business_id): bool
    {
        return (bool) ClinicSettings::get($business_id, 'morgue_release_needs_payment');
    }

    // ------------------------------------------------------------------ the release

    /**
     * Releases the body. $in: released_to, released_to_link, released_to_phone, released_to_id_no, burial_place,
     * released_at, release_authorized_by, pay_amount, pay_method, pay_transaction_no, release_unpaid, unpaid_reason,
     * debtor_same, debtor_name, debtor_link, debtor_phone, debtor_id_no, debtor_place, pay_by.
     * Returns ['owed' => left, 'paid' => taken now].
     */
    public static function release(MorgueRecord $r, array $in, $user): array
    {
        $tu = new TransactionUtil();
        $t = fn ($k, $max = 191) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        if ($r->status !== 'in_storage') {
            throw new BodyReleaseException(__('morgue.err_done'));
        }
        if ($r->legal_hold) {
            throw new BodyReleaseException(__('lang_v1.legal_hold_blocks_release'));
        }
        if ($refused = ClinicalChecks::pastDateRefusal($in['released_at'] ?? null, __('checks.the_release_date'), $r->received_at, __('checks.the_reception_lower'))) {
            throw new BodyReleaseException($refused);
        }
        $to = ['released_to' => $t('released_to'), 'released_to_link' => $t('released_to_link', 100), 'released_to_phone' => $t('released_to_phone', 60),
            'released_to_id_no' => $t('released_to_id_no', 60), 'burial_place' => $t('burial_place')];
        if (mb_strlen($to['released_to']) < 3) {
            throw new BodyReleaseException(__('morgue.err_taker'));
        }
        if ($to['released_to_link'] === '') {
            throw new BodyReleaseException(__('morgue.err_taker_link'));
        }
        $at = ! empty($in['released_at']) ? Carbon::parse($in['released_at']) : now();
        $pay = round((float) $tu->num_uf($in['pay_amount'] ?? 0), 4);
        if ($pay < 0) {
            throw new BodyReleaseException(__('morgue.err_amount'));
        }
        if ($pay > 0 && ! $user->can('sell.payments')) {
            throw new BodyReleaseException(__('morgue.err_no_payments'));
        }

        return DB::transaction(function () use ($r, $in, $user, $to, $at, $pay, $t, $tu) {
            $r = MorgueRecord::where('id', $r->id)->lockForUpdate()->first();
            if ($r->status !== 'in_storage') {
                throw new BodyReleaseException(__('morgue.err_done'));
            }
            MorgueBill::bill($r, $at, $user->id);
            $r->refresh();
            $rows = self::account($r, $at)['invoices'];
            $total = round($rows->sum('due'), 4);
            if ($pay > $total + 0.004) {
                throw new BodyReleaseException(__('morgue.err_more_than_total', ['due' => $tu->num_f($total, true)]));
            }
            if ($pay > 0) {
                $extra = ! empty($in['pay_transaction_no']) ? ['transaction_no' => $t('pay_transaction_no', 100)] : [];
                self::payInvoices($r, $rows, $pay, $in['pay_method'] ?? 'cash', $user->id, $extra);
            }
            $left = self::payer($r) ? ClinicCashier::dueInvoices($r->business_id, self::payer($r))->whereIn('id', $rows->pluck('id')->all()) : collect();
            $owed = round($left->sum('due'), 4);

            if ($owed > 0.004) {
                $help = self::helpFor($r);
                $reason = $t('unpaid_reason', 250);
                if (self::payFirst($r->business_id) && ! $help) {
                    if (empty($in['release_unpaid']) || ! $user->can('morgue.release_unpaid')) {
                        throw new BodyReleaseException(__('morgue.err_pay_first', ['amount' => $tu->num_f($owed, true)]));
                    }
                    if (mb_strlen($reason) < 3) {
                        throw new BodyReleaseException(__('inpatient.err_reason'));
                    }
                }
                // who answers for it
                $same = ! empty($in['debtor_same']);
                $d = ['debtor_name' => $same ? $to['released_to'] : $t('debtor_name'), 'debtor_link' => $same ? $to['released_to_link'] : $t('debtor_link', 100),
                    'debtor_phone' => $same ? $to['released_to_phone'] : $t('debtor_phone', 60), 'debtor_id_no' => $same ? $to['released_to_id_no'] : $t('debtor_id_no', 60),
                    'debtor_place' => $t('debtor_place')];
                if ($help) {
                    foreach (['debtor_name' => 'family_name', 'debtor_link' => 'family_link', 'debtor_phone' => 'family_phone', 'debtor_place' => 'family_place'] as $k => $f) {
                        $d[$k] = $d[$k] !== '' ? $d[$k] : (string) $help->{$f};
                    }
                }
                if (mb_strlen($d['debtor_name']) < 3) {
                    throw new BodyReleaseException(__('morgue.err_debtor'));
                }
                if (strlen(preg_replace('/\D+/', '', $d['debtor_phone'])) < 8) {
                    throw new BodyReleaseException(__('morgue.err_debtor_phone'));
                }
                $plan = $help && (float) $help->plan_total > 0 && ! $help->plan_ended_at;
                $by = null;
                if (! empty($in['pay_by'])) {
                    try {
                        $by = Carbon::parse($in['pay_by'])->startOfDay();
                    } catch (\Throwable $e) {
                        $by = null;
                    }
                    if (! $by || $by->lt(Carbon::today()) || $by->gt(Carbon::today()->addMonths(self::PAY_BY_MONTHS))) {
                        throw new BodyReleaseException(__('morgue.err_pay_by', ['months' => self::PAY_BY_MONTHS]));
                    }
                } elseif (! $plan) {
                    throw new BodyReleaseException(__('morgue.err_pay_by', ['months' => self::PAY_BY_MONTHS]));
                }
                $r->fill($d + [
                    'pay_by' => optional($by)->toDateString(),
                    'release_balance' => $owed,
                    'release_balance_reason' => $help ? __('social.leave_reason', ['ref' => $help->ref_no, 'by' => optional($help->decidedBy)->user_full_name]) : ($reason ?: null),
                    'release_owing_by' => $user->id,
                    'social_case_id' => optional($help)->id,
                    'release_invoices' => json_encode($left->pluck('id')->values()->all()),
                ]);
            }
            $r->fill($to + [
                'status' => 'released', 'released_at' => $at,
                'release_authorized_by' => $t('release_authorized_by') ?: optional($user)->user_full_name,
            ]);
            $r->save();
            if ($r->morgue_slot_id) {
                MorgueSlot::where('id', $r->morgue_slot_id)->update(['status' => 'available']);
            }

            return ['owed' => $owed, 'paid' => $pay];
        });
    }

    // ------------------------------------------------------------------ afterwards

    /** Bodies released while money was owed and not settled yet, with what is left now. */
    public static function owing(int $business_id)
    {
        if (! self::ready()) {
            return collect();
        }

        return MorgueRecord::forBusiness($business_id)->where('status', 'released')->where('release_balance', '>', 0)->whereNull('debt_settled_at')
            ->orderBy('pay_by')->get()
            ->map(function ($r) {
                $r->owed_now = self::owedNow($r);
                if ($r->owed_now <= 0.004) {
                    MorgueRecord::where('id', $r->id)->update(['debt_settled_at' => now()]);
                }

                return $r;
            })
            ->filter(fn ($r) => $r->owed_now > 0.004)->values();
    }

    /** May this person follow the families who owe? */
    public static function mayFollow($user): bool
    {
        return $user && ($user->can('morgue.release_unpaid') || $user->can('sell.payments') && $user->can('morgue.view'));
    }

    /** The bubble: promises whose date has passed. */
    public static function forBubble($user, int $business_id): ?array
    {
        if (! self::ready() || ! self::mayFollow($user) || ! ClinicSettings::sectionOn($business_id, 'morgue')) {
            return null;
        }
        $late = self::owing($business_id)->filter(fn ($r) => $r->pay_by && $r->pay_by < today()->toDateString());
        if ($late->isEmpty()) {
            return null;
        }
        $tu = new TransactionUtil();

        return ['key' => 'mgd'.substr(md5($late->pluck('id')->implode(',').today()->toDateString()), 0, 10),
            'title' => trans_choice('morgue.al_late', $late->count(), ['n' => $late->count(), 'name' => $late->first()->deceased_name]),
            'sub' => $late->take(3)->map(fn ($r) => $r->deceased_name.' · '.$tu->num_f($r->owed_now, true))->implode(', '),
            'url' => url('morgue?owing=1')];
    }
}
