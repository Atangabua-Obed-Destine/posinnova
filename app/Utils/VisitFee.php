<?php

namespace App\Utils;

use App\Consultation;
use App\PatientProcedure;
use App\Transaction;
use App\Visit;
use App\VisitCharge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: the consultation fee of one patient, after it was put on the bill.
 *
 *  - change(): free, less or more for this patient, with a reason (before or after the consultation, an old visit too).
 *    The unpaid bill is replaced by one at the new price, or simply cancelled when it is free. Kept with the other
 *    prices changed for a patient (App\Utils\PatientPrice, kind "consult"), so the manager sees it.
 *  - procedureOnly(): the patient was checked in for a consultation and only a procedure is done: the unpaid fee comes
 *    off the bill, a monthly plan or a covered return visit is not used up. Told to the manager the same way.
 *  - cancelBlocker(): what was already recorded in the visit, so a check-in is never cancelled under a doctor's notes.
 *
 *  - putBack(): made free by mistake (the wrong patient): the fee goes on the bill again.
 *
 * A fee that was paid (even in part) is never touched here: money goes back at the cashier first.
 */
class VisitFee
{
    public const PROCEDURE = 'procedure';

    public static function ready(): bool
    {
        static $on = null;

        return $on ??= Schema::hasColumn('visits', 'purpose') && Schema::hasColumn('patient_procedures', 'booked_at');
    }

    /** Who may make a consultation free, cheaper or dearer for one patient. */
    public static function mayChange($user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && self::ready() && (PatientPrice::canSet($user) || $user->can('hospital_charge.void'));
    }

    /**
     * The consultation bills of a visit: the one made at check-in, and any made when a consultation was finished.
     * Each: {tx, kind: checkin|consultation, amount: the whole price (an insurer's part included), charge, consultation, state}.
     */
    public static function bills(Visit $v): Collection
    {
        $out = collect();
        if ($v->fee_transaction_id && ($t = Transaction::where('business_id', $v->business_id)->where('type', 'sell')->find($v->fee_transaction_id))) {
            $out->push(self::bill($v, $t, 'checkin'));
        }
        $rows = VisitCharge::where('business_id', $v->business_id)->where('visit_id', $v->id)
            ->where('charge_type', 'consultation')->where('reference_type', 'consultation')->orderBy('id')->get();
        foreach ($rows as $c) {
            if ((int) $c->reference_id !== (int) $v->fee_transaction_id
                && ($t = Transaction::where('business_id', $v->business_id)->where('type', 'sell')->find($c->reference_id))) {
                $out->push(self::bill($v, $t, 'consultation', $c));
            }
        }

        return $out;
    }

    private static function bill(Visit $v, Transaction $t, string $kind, ?VisitCharge $c = null): object
    {
        $c = $c ?: VisitCharge::where('business_id', $v->business_id)->where('reference_id', $t->id)->where('charge_type', 'consultation')->first();
        $share = \App\ClinicInsuranceShare::where('patient_transaction_id', $t->id)->first();
        $cons = null;
        if ($kind === 'consultation') {
            $cons = Consultation::where('visit_id', $v->id)->where('fee_charged', 1)->get()
                ->first(fn ($x) => $x->ref_no && str_contains((string) optional($c)->description, $x->ref_no));
        }

        return (object) ['tx' => $t, 'kind' => $kind, 'charge' => $c, 'consultation' => $cons,
            'amount' => $share ? (float) $share->full_amount : ($c && (float) $c->amount > 0 ? (float) $c->amount : (float) $t->final_total),
            'state' => ! in_array($t->payment_status, ['paid', 'partial'], true) ? 'due' : (ClinicProcedures::refunded($t) ? 'refunded' : $t->payment_status)];
    }

    /** Why this bill cannot be changed or cancelled any more, or null. */
    public static function blocker(Transaction $t): ?string
    {
        if (ClinicProcedures::refunded($t)) {
            return __('visitfee.err_refunded', ['no' => $t->invoice_no]);
        }
        if ((float) $t->payment_lines()->sum('amount') - ClinicInsurance::legacyInsurerPaid($t->id) > 0.0001) {
            return __('visitfee.err_paid', ['no' => $t->invoice_no]);
        }
        if (DB::table('transaction_sell_lines')->where('transaction_id', $t->id)->whereNull('parent_sell_line_id')->count() > 1) {
            return __('visitfee.err_shared_bill', ['no' => $t->invoice_no]);
        }

        // a reduction, a sponsor's part or a payment plan was agreed on this very bill: changed there, not behind its back
        if (SocialHelp::available()) {
            if (array_sum(SocialHelp::offInvoices([$t->id])[$t->id] ?? []) > 0.004) {
                return __('visitfee.err_help', ['no' => $t->invoice_no]);
            }
            $plan = DB::table('social_plan_invoices as p')->join('social_cases as c', 'c.id', '=', 'p.case_id')->where('p.transaction_id', $t->id)
                ->where('c.status', 'approved')->where('c.plan_total', '>', 0)->whereNull('c.plan_ended_at')->value('c.ref_no');
            if ($plan) {
                return __('visitfee.err_plan', ['no' => $t->invoice_no, 'ref' => $plan]);
            }
        }

        return ClinicInsurance::voidBlocker($t->id);
    }

    /** Cancels an unpaid bill and what hangs on it (inside the caller's transaction; blocker() asked first). */
    public static function void(int $bid, Transaction $t): void
    {
        $r = ClinicInsurance::voidFor($bid, $t->id);
        if ($r !== true) {
            throw new \DomainException(is_array($r) ? ($r['msg'] ?? __('messages.something_went_wrong')) : __('messages.something_went_wrong'));
        }
        $r = (new TransactionUtil())->deleteSale($bid, $t->id);
        if (isset($r['success']) && ! $r['success']) {
            throw new \DomainException($r['msg'] ?? __('messages.something_went_wrong'));
        }
        VisitCharge::where('business_id', $bid)->where('reference_id', $t->id)->delete();
    }

    /** What was typed: "" = nothing, "2 500" and "2,500" are 2500. [amount or null, refusal or null] */
    public static function readAmount($raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '' || ! preg_match('/^\d[\d\s.,\']*$/', $raw)) {
            return [null, __('visitfee.err_amount')];
        }
        $n = round((float) (new Util())->num_uf(str_replace([' ', "'", "\u{00a0}", "\u{202f}"], '', $raw)), 2);

        return $n > PatientPrice::FEE_MAX ? [null, __('visitfee.err_max')] : [$n, null];
    }

    /**
     * Another price for one bill (0 = free), inside the caller's transaction. Returns the new invoice, or null when free.
     */
    public static function change(Visit $v, object $b, float $new, string $reason, int $user_id): ?Transaction
    {
        $old = (float) $b->amount;
        $line = DB::table('transaction_sell_lines')->where('transaction_id', $b->tx->id)->whereNull('parent_sell_line_id')->first(['product_id', 'variation_id']);
        $about = (string) (optional($b->charge)->description ?: __('lang_v1.consultation_fee').' · '.$v->ref_no);
        [$bid, $contact, $loc, $at] = [(int) $v->business_id, (int) $b->tx->contact_id, $b->tx->location_id, $b->tx->transaction_date];
        $admission = $b->tx->admission_id;
        // the insurance of the day it was billed, not today's: the insurer and part of the bill it replaces, or none
        $share = \App\ClinicInsuranceShare::where('patient_transaction_id', $b->tx->id)->first();
        $insurer = $share ? \App\ClinicInsurer::find($share->insurer_id) : null;
        self::void($bid, $b->tx);
        $tx = null;
        if ($new > 0) {
            $tx = (new HospitalBillingUtil())->chargePatientFee([
                'business_id' => $bid, 'contact_id' => $contact, 'location_id' => $loc, 'created_by' => $user_id,
                'charge_type' => 'consultation', 'description' => $about, 'visit_id' => $v->id, 'admission_id' => $admission,
                'reference_type' => $b->kind === 'checkin' ? 'visit' : 'consultation',
                'transaction_date' => $at,   // the day of the consultation, not the day its price was corrected
                'keep_admission' => true,    // nor on the stay of a patient who is in a bed today
                'cover' => $insurer ? ['insurer' => $insurer, 'pct' => (float) $share->pct] : false,
                'amount' => $new,
            ] + ($line ? ['lines' => [['variation_id' => $line->variation_id, 'product_id' => $line->product_id, 'quantity' => 1,
                'unit_price' => $new, 'note' => $b->kind === 'checkin' && $v->package_id ? $v->ref_no : $about]]] : []));
        }
        if ($b->kind === 'checkin') {
            $v->fee_transaction_id = optional($tx)->id;
            if (! $tx) {
                self::freeOf($v, $old, $reason, $user_id);
            }
            $v->save();
        } elseif ($b->consultation) {
            $b->consultation->update(['consultation_fee' => $new]);
        }
        PatientPrice::log($bid, 'consult', (int) $v->id, ['list' => $old, 'fee' => $new, 'reason' => mb_substr($reason, 0, 255)],
            self::name($v), $contact, optional($b->consultation)->id, optional($tx)->id, $user_id);
        (new Util())->activityLog($v, $new > 0 ? 'fee_changed' : 'fee_waived', null, ['ref_no' => $v->ref_no, 'from' => $old, 'to' => $new, 'reason' => $reason]);

        return $tx;
    }

    /** Can the fee of this visit go back on the bill: it was made free, and nothing was billed for it since. */
    public static function mayPutBack(Visit $v): bool
    {
        return $v->fee_waived_at && $v->status !== 'cancelled' && ! $v->procedureOnly() && self::bills($v)->isEmpty();
    }

    /** Made free by mistake (the wrong patient): the fee on the bill again, dated the day of the visit. Inside the caller's transaction. */
    public static function putBack(Visit $v, float $amount, string $reason, int $user_id): ?Transaction
    {
        $name = self::name($v);
        $today = \Carbon\Carbon::parse($v->visit_date)->isToday();
        $tx = (new HospitalBillingUtil())->chargePatientFee([
            'business_id' => (int) $v->business_id, 'contact_id' => (int) $v->contact_id, 'created_by' => $user_id, 'amount' => $amount,
            'location_id' => $v->location_id ?: \App\BusinessLocation::where('business_id', $v->business_id)->value('id'),
            'charge_type' => 'consultation', 'description' => $name.' · '.$v->ref_no, 'visit_id' => $v->id, 'reference_type' => 'visit',
        ] + ($today ? [] : ['transaction_date' => \Carbon\Carbon::parse($v->checked_in_at ?: $v->visit_date), 'keep_admission' => true]));
        $v->fee_transaction_id = optional($tx)->id;
        $v->fee_waived_at = $v->fee_waived_by = $v->fee_waived_reason = $v->fee_waived_amount = null;
        if ($v->package_id && ($p = \App\ClinicPackage::withTrashed()->find($v->package_id))) {
            ClinicCover::stamp($v, $p);
        }
        $v->save();
        PatientPrice::log((int) $v->business_id, 'consult', (int) $v->id, ['list' => 0, 'fee' => $amount, 'reason' => mb_substr($reason, 0, 255)],
            $name, (int) $v->contact_id, null, optional($tx)->id, $user_id);
        (new Util())->activityLog($v, 'fee_changed', null, ['ref_no' => $v->ref_no, 'from' => 0, 'to' => $amount, 'reason' => $reason]);

        return $tx;
    }

    /** A free consultation does not pay for the return visits that a paid one would cover. */
    private static function freeOf(Visit $v, float $amount, string $reason, int $user_id): void
    {
        $v->fee_waived_at = now();
        $v->fee_waived_by = $user_id;
        $v->fee_waived_reason = mb_substr($reason, 0, 255);
        $v->fee_waived_amount = $amount;
        $v->cover_until = $v->cover_max_visits = null;
        $v->cover_same_doctor = false;
    }

    public static function name(Visit $v): string
    {
        $p = $v->package_id ? optional(\App\ClinicPackage::withTrashed()->find($v->package_id))->name : null;

        return $p ?: __('lang_v1.consultation_fee');
    }

    // ------------------------------------------------------------------ only a procedure after all

    /** Why this visit cannot become "a procedure only", or null. */
    public static function procedureOnlyBlocker(Visit $v): ?string
    {
        if ($v->procedureOnly()) {
            return null;
        }
        if (in_array($v->type, ['emergency', 'inpatient'], true) || $v->status !== 'open') {
            return __('visitfee.po_not_open');
        }
        $c = Consultation::where('visit_id', $v->id)->orderByDesc('id')->first(['id', 'ref_no', 'status']);

        return $c ? __($c->status === 'draft' ? 'visitfee.po_draft' : 'visitfee.po_consulted', ['ref' => $c->ref_no]) : null;
    }

    /**
     * Checked in for a consultation, only a procedure is done. Inside the caller's transaction.
     *
     * @return array{off: float, kept: ?string} what came off the bill; why the fee stayed (already paid), or null
     */
    public static function procedureOnly(Visit $v, int $user_id): array
    {
        $out = ['off' => 0.0, 'kept' => null];
        $was = $v->procedureOnly();   // already: the fee that was paid then, and given back since, comes off now
        $name = self::name($v);
        if (($b = self::bills($v)->firstWhere('kind', 'checkin')) && $b->state !== 'refunded') {
            if ($why = self::blocker($b->tx)) {
                $out['kept'] = $why;
            } else {
                $out['off'] = (float) $b->amount;
                self::void((int) $v->business_id, $b->tx);
                $v->fee_transaction_id = null;
                PatientPrice::log((int) $v->business_id, 'consult', (int) $v->id, ['list' => $out['off'], 'fee' => 0, 'reason' => __('visitfee.po_reason')],
                    $name, (int) $v->contact_id, null, null, $user_id);
            }
        }
        if ($was && ! $out['off']) {
            return $out;
        }
        $v->purpose = self::PROCEDURE;
        if (! $out['kept']) {
            // the plan, the covered return visit or the package is not used: nobody was consulted
            $v->package_id = $v->subscription_period_id = $v->covered_by_visit_id = null;
            $v->cover_until = $v->cover_max_visits = null;
            $v->cover_same_doctor = false;
        }
        $v->save();
        // the fee is named only when one came off (or was already paid, and stays)
        (new Util())->activityLog($v, 'procedure_only', null, ['ref_no' => $v->ref_no] + ($out['off'] > 0 ? ['from' => $out['off'], 'to' => 0] : ($out['kept'] && $b ? ['reason' => $out['kept']] : [])));

        return $out;
    }

    /**
     * Here for a procedure only, then consulted as well, and no fee was asked: the manager is told with the other prices
     * changed for a patient (the line that said "no consultation" would no longer be true). A covered visit is not told.
     */
    public static function consultedToo(Visit $v, Consultation $c, int $user_id): void
    {
        if (! self::ready() || ! $v->procedureOnly() || (float) $c->consultation_fee > 0 || $c->fee_charged || $v->billedAtCheckin() || self::covered($v)) {
            return;
        }
        $price = (float) ClinicFees::price($v->business_id, $v->doctor_id ?: $user_id);
        $why = __('visitfee.consulted_free', ['ref' => $c->ref_no]);
        $row = PatientPrice::available() ? DB::table('patient_price_changes')->where('business_id', $v->business_id)->where('kind', 'consult')->where('item_id', $v->id)
            ->where('fee', 0)->orderByDesc('id')->first(['id']) : null;
        if ($row) {
            DB::table('patient_price_changes')->where('id', $row->id)->update(['reason' => $why, 'consultation_id' => $c->id, 'changed_by' => $user_id, 'seen_by' => null, 'seen_at' => null]);
        } elseif ($price > 0) {
            PatientPrice::log((int) $v->business_id, 'consult', (int) $v->id, ['list' => $price, 'fee' => 0, 'reason' => $why], self::name($v), (int) $v->contact_id, $c->id, null, $user_id);
        }
    }

    /** What already pays for a consultation of this patient that day (a monthly plan, a covered return visit), in words, or null. */
    public static function covered(Visit $v): ?string
    {
        $day = \Carbon\Carbon::parse($v->visit_date)->toDateString();
        $plan = ClinicPlans::coverage($v->business_id, $v->contact_id, $day);
        if (! empty($plan['covers'])) {
            return $plan['message'];
        }
        $c = ClinicCover::find($v->business_id, $v->contact_id, $day, $v->doctor_id);

        return $c['state'] === 'covers' && (int) $c['paying']->id !== (int) $v->id ? $c['message'] : null;
    }

    // ------------------------------------------------------------------ undoing a call-in or a check-in

    /** What was already recorded in this visit (words), so it cannot simply be undone; or null when nothing was. */
    public static function recorded(Visit $v): ?string
    {
        if ($c = Consultation::where('visit_id', $v->id)->orderByDesc('id')->first(['ref_no', 'status'])) {
            return __($c->status === 'draft' ? 'visitfee.rec_draft' : 'visitfee.rec_consultation', ['ref' => $c->ref_no]);
        }
        foreach (['lab_requests' => 'visitfee.rec_lab', 'imaging_requests' => 'visitfee.rec_imaging', 'admissions' => 'visitfee.rec_stay'] as $table => $word) {
            if (DB::table($table)->where('visit_id', $v->id)->when(Schema::hasColumn($table, 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))->exists()) {
                return __($word);
            }
        }
        if (ClinicProcedures::available() && PatientProcedure::where('visit_id', $v->id)->whereNull('struck_at')->whereNotNull('done_at')->exists()) {
            return __('visitfee.rec_procedure');
        }
        // care without a bill of its own: blood asked for, a paper given, an operation planned, things from the ward's cupboard...
        foreach (['blood_requests' => ['visitfee.rec_blood', 'status', '!=', 'cancelled'], 'clinic_documents' => ['visitfee.rec_paper', 'voided_at', null, null],
            'theatre_bookings' => ['visitfee.rec_theatre', 'cancelled_at', null, null], 'ward_stock_moves' => ['visitfee.rec_ward', 'voided_at', null, null],
            'injury_cases' => ['visitfee.rec_injury', 'voided_at', null, null], 'clinic_outside_tests' => ['visitfee.rec_outside', 'cancelled_at', null, null]] as $table => [$word, $col, $op, $val]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'visit_id') && DB::table($table)->where('visit_id', $v->id)
                ->when($op, fn ($q) => $q->where($col, $op, $val), fn ($q) => $q->whereNull($col))->exists()) {
                return __($word);
            }
        }
        // anything else already billed on it (a dispensed medicine, a document...)
        $ours = PatientProcedure::where('visit_id', $v->id)->whereNotNull('transaction_id')->pluck('transaction_id')->push($v->fee_transaction_id)->filter()->all();
        $other = Transaction::where('business_id', $v->business_id)->where('visit_id', $v->id)->where('type', 'sell')->whereNotIn('id', $ours ?: [0])->first(['invoice_no']);

        return $other ? __('visitfee.rec_bill', ['no' => $other->invoice_no]) : null;
    }
}
