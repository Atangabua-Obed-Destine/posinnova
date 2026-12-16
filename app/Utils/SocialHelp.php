<?php

namespace App\Utils;

use App\Admission;
use App\Contact;
use App\SocialCase;
use App\SocialCaseShare;
use App\SocialInstalment;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: patients who cannot pay.
 *
 *  - A help file says why the family cannot pay, who answers for the debt, and what is asked: a reduction given by the
 *    hospital, a part paid by someone else (council, church, association, employer), a payment plan for the rest.
 *  - A reduction or a sponsor's part is decided by someone with social_help.approve, never by the person who asked
 *    (an Admin may). A payment plan alone gives nothing away: it is agreed on the spot.
 *  - A reduction is taken off the patient's unpaid invoices as a fixed discount, oldest first (as the hotel does on a
 *    folio), so what is owed, the reports and the books follow. It never enters a cash register: nobody paid anything.
 *  - A sponsor's part is taken off the patient's invoices the same way and put on an invoice of the sponsor's own
 *    account, owed until they pay. What they do not pay can be put back on the patient.
 *  - A plan covers the invoices unpaid on the day it is agreed. What was paid is read from those invoices: the cashier
 *    takes the money as always, on whatever screen, and the plan follows.
 */
class SocialHelp
{
    const REASONS = ['no_income', 'displaced', 'orphan', 'widow', 'elderly', 'student', 'disabled', 'abandoned', 'prisoner', 'long_illness', 'disaster', 'other'];

    const EVERY = ['week', 'two_weeks', 'month'];

    const MAX_PAYMENTS = 24;

    const NOTE_MAX = 2000;

    /** @var TransactionUtil */
    protected $tu;

    public function __construct()
    {
        $this->tu = new TransactionUtil();
    }

    public static function available(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('social_cases');
    }

    // ------------------------------------------------------------------ who may do what

    public static function canAsk($user = null): bool
    {
        $user = $user ?: auth()->user();

        return $user && ($user->can('social_help.ask') || $user->can('social_help.approve'));
    }

    public static function canApprove($user = null): bool
    {
        $user = $user ?: auth()->user();

        return $user && $user->can('social_help.approve');
    }

    /** The amounts and the plan: whoever sees patients' bills. The family's situation: only those who handle the files. */
    public static function canView($user = null): bool
    {
        $user = $user ?: auth()->user();

        return $user && (self::canAsk($user) || $user->can('patient.view_bill'));
    }

    /** Somebody else decides than the person who asked; an Admin may decide alone (a small hospital has one). */
    public static function mayDecide(SocialCase $c, $user = null): bool
    {
        $user = $user ?: auth()->user();

        return self::canApprove($user) && ((int) $c->asked_by !== (int) $user->id || $user->hasRole('Admin#'.$c->business_id));
    }

    // ------------------------------------------------------------------ what is owed

    public static function due($business_id, $contact_id): float
    {
        return round(ClinicCashier::dueInvoices($business_id, $contact_id)->sum('due'), 4);
    }

    /** The file waiting for a decision, if any. */
    public static function waitingFor($business_id, $contact_id)
    {
        return self::available() ? SocialCase::forBusiness($business_id)->where('contact_id', $contact_id)->where('status', 'asked')->latest('id')->first() : null;
    }

    /** The payment plan running for this patient, with where it stands, or null. */
    public function planFor($business_id, $contact_id): ?array
    {
        if (! self::available()) {
            return null;
        }
        $c = SocialCase::forBusiness($business_id)->where('contact_id', $contact_id)->where('status', 'approved')
            ->where('plan_total', '>', 0)->whereNull('plan_ended_at')->latest('id')->first();

        return $c ? ['case' => $c] + $this->progress($c) : null;
    }

    /** May this stay end with a balance because somebody allowed it? The file, or null. */
    public static function leaveFor(Admission $a): ?SocialCase
    {
        if (! self::available()) {
            return null;
        }

        return SocialCase::forBusiness($a->business_id)->where('contact_id', $a->contact_id)->where('status', 'approved')->where('may_leave', 1)
            ->where(fn ($q) => $q->where('admission_id', $a->id)->orWhere(fn ($q) => $q->whereNull('admission_id')->where('decided_at', '>=', $a->admission_date)))->latest('id')->first();
    }

    // ------------------------------------------------------------------ the plan

    /**
     * The dates and amounts of a plan for $total: $down today, the rest in $count payments. Amounts are round figures
     * (nobody brings 8,333); the last one takes what is left.
     *
     * @return array [[date Y-m-d, amount], ...]
     */
    public static function schedule(float $total, float $down, int $count, string $every, $first, int $precision = 0): array
    {
        $total = round($total, $precision);
        $down = round(max(0, min($down, $total)), $precision);
        $rows = [];
        if ($down > 0) {
            $rows[] = [Carbon::today()->toDateString(), $down];
        }
        $rest = round($total - $down, $precision);
        $count = max(0, min(self::MAX_PAYMENTS, $count));
        if ($rest <= 0 || $count < 1) {
            return $rows;
        }
        $each = $rest / $count;
        $step = $each >= 10000 ? 1000 : ($each >= 2000 ? 500 : ($each >= 200 ? 50 : ($precision > 0 ? 1 / pow(10, $precision) : 1)));
        $each = round(ceil(round($each / $step, 6)) * $step, $precision);
        $start = Carbon::parse($first)->startOfDay();
        for ($i = 0; $i < $count && $rest > 0.004; $i++) {
            $amount = $i === $count - 1 ? $rest : min($each, $rest);
            $at = $every === 'month' ? $start->copy()->addMonthsNoOverflow($i) : $start->copy()->addDays($i * ($every === 'week' ? 7 : 14));
            $rows[] = [$at->toDateString(), round($amount, $precision)];
            $rest = round($rest - $amount, $precision);
        }

        return $rows;
    }

    private function precision($business_id): int
    {
        return (int) DB::table('business')->where('id', $business_id)->value('currency_precision');
    }

    /** Starts the plan of a file on everything the patient owes now; an earlier plan is replaced by it. */
    private function startPlan(SocialCase $c): void
    {
        $due = ClinicCashier::dueInvoices($c->business_id, $c->contact_id);
        $total = round($due->sum('due'), 4);
        if ($total <= 0.004) {
            return;   // nothing left to pay
        }
        $rows = self::schedule($total, (float) $c->plan_down, (int) $c->plan_count, $c->plan_every ?: 'month', $c->plan_first ?: now()->addMonth(), $this->precision($c->business_id));
        if (! $rows || abs(array_sum(array_column($rows, 1)) - $total) > 1) {
            throw new SocialHelpException(__('social.err_plan'));
        }
        $rows[count($rows) - 1][1] = round(end($rows)[1] + $total - array_sum(array_column($rows, 1)), 4);   // cents lost to rounding
        SocialCase::forBusiness($c->business_id)->where('contact_id', $c->contact_id)->where('id', '!=', $c->id)->where('plan_total', '>', 0)->whereNull('plan_ended_at')
            ->get()->each(fn ($old) => $old->update(['plan_ended_at' => now(), 'plan_ended_why' => __('social.replaced_by', ['ref' => $c->ref_no])]));
        foreach ($due as $inv) {
            DB::table('social_plan_invoices')->insert(['case_id' => $c->id, 'transaction_id' => $inv->id, 'due' => $inv->due]);
        }
        foreach ($rows as $i => [$date, $amount]) {
            SocialInstalment::create(['business_id' => $c->business_id, 'case_id' => $c->id, 'contact_id' => $c->contact_id, 'no' => $i + 1, 'due_date' => $date, 'amount' => $amount]);
        }
        $c->plan_total = $total;
        $c->save();
        self::forget($c->business_id);
    }

    /**
     * Where a plan stands: what was paid on its invoices is counted on the payments promised, in order of date.
     *
     * @return array rows [{no, date, amount, paid, left, state: paid|late|today|partly|coming}], total, paid, left, late, late_since, next, done
     */
    public function progress(SocialCase $c): array
    {
        $now = DB::table('social_plan_invoices as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')
            ->where('p.case_id', $c->id)->where('t.type', 'sell')->where('t.status', 'final')
            ->select('p.due', 'p.extra', 't.final_total', DB::raw('(SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id) as paid'))->get();
        // extra: put back on the patient since, owed besides the plan
        $left = round($now->sum(fn ($r) => max(0, min((float) $r->due, (float) $r->final_total - (float) $r->paid - (float) $r->extra))), 4);
        $total = round((float) $c->plan_total, 4);
        $paid = $pot = max(0, round($total - $left, 4));
        $rows = [];
        $late = 0;
        $since = $next = null;
        $today = Carbon::today();
        foreach ($c->instalments as $i) {
            $take = round(min($pot, (float) $i->amount), 4);
            $pot = round($pot - $take, 4);
            $rest = round((float) $i->amount - $take, 4);
            $state = $rest <= 0.004 ? 'paid' : ($i->due_date->lt($today) ? 'late' : ($i->due_date->isSameDay($today) ? 'today' : ($take > 0 ? 'partly' : 'coming')));
            if ($state === 'late') {
                $late = round($late + $rest, 4);
                $since = $since ?: $i->due_date;
            } elseif ($rest > 0.004 && ! $next) {
                $next = ['date' => $i->due_date, 'amount' => $rest, 'today' => $state === 'today'];
            }
            $rows[] = ['no' => $i->no, 'date' => $i->due_date, 'amount' => (float) $i->amount, 'paid' => $take, 'left' => $rest, 'state' => $state];
        }

        return ['rows' => $rows, 'total' => $total, 'paid' => $paid, 'left' => $left, 'late' => $late, 'late_since' => $since, 'next' => $next, 'done' => $left <= 0.004];
    }

    /** Every running plan of the business with where it stands, the latest first. */
    public function plans($business_id)
    {
        return SocialCase::forBusiness($business_id)->where('status', 'approved')->where('plan_total', '>', 0)->whereNull('plan_ended_at')
            ->with(['patient.patientDetails', 'instalments'])->orderByDesc('id')->limit(1000)->get()
            ->map(function ($c) {
                $c->setRelation('standing', collect($this->progress($c)));

                return $c;
            })
            ->reject(fn ($c) => $c->standing['done'])
            ->sort(fn ($a, $b) => [$b->standing['late'] > 0, optional($a->standing['late_since'] ?: ($a->standing['next']['date'] ?? null))->timestamp]
                <=> [$a->standing['late'] > 0, optional($b->standing['late_since'] ?: ($b->standing['next']['date'] ?? null))->timestamp])
            ->values();
    }

    /** {n, amount} of payments that did not come, for the bubble: worked out at most every few minutes. */
    public static function lateSummary($business_id): array
    {
        return Cache::remember('pi_social_late:'.$business_id, 300, function () use ($business_id) {
            $late = (new self())->plans($business_id)->filter(fn ($c) => $c->standing['late'] > 0.004);

            return ['n' => $late->count(), 'amount' => round($late->sum(fn ($c) => $c->standing['late']), 4), 'first' => optional(optional($late->first())->patient)->name];
        });
    }

    public static function forget($business_id): void
    {
        Cache::forget('pi_social_late:'.$business_id);
    }

    // ------------------------------------------------------------------ asking

    /** What was typed, checked. Throws SocialHelpException with what to correct. */
    public function read($business_id, array $in, float $due): array
    {
        $num = fn ($k) => max(0, round((float) $this->tu->num_uf($in[$k] ?? 0), 4));
        $text = fn ($k, $max = 191) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max) ?: null;
        $d = [
            'reasons' => array_values(array_intersect(self::REASONS, (array) ($in['reasons'] ?? []))),
            'household' => ($h = (int) ($in['household'] ?? 0)) > 0 ? min(99, $h) : null,
            'situation' => $text('situation', self::NOTE_MAX),
            'family_name' => $text('family_name'), 'family_phone' => $text('family_phone', 60),
            'family_link' => $text('family_link', 100), 'family_place' => $text('family_place'),
        ] + $this->readAmounts($in, $due, 'ask_reduction', 'ask_sponsor');

        // a plan alone gives nothing away: no reason is needed
        if (! $d['reasons'] && ! $d['situation'] && ($d['ask_reduction'] > 0 || $d['ask_sponsor'] > 0)) {
            throw new SocialHelpException(__('social.err_why'));
        }
        if (! $d['family_name'] || ! $d['family_phone']) {
            throw new SocialHelpException(__('social.err_family'));
        }
        if (strlen(preg_replace('/\D+/', '', $d['family_phone'])) < 8) {
            throw new SocialHelpException(__('social.err_phone'));
        }

        return $d;
    }

    /** The amounts and the plan, as asked (ask_*) or as decided (reduction, sponsor_amount). */
    private function readAmounts(array $in, float $due, string $kr, string $ks): array
    {
        $num = fn ($k) => max(0, round((float) $this->tu->num_uf($in[$k] ?? 0), 4));
        $d = [$kr => $num($kr), $ks => $num($ks), 'sponsor_name' => null, 'sponsor_phone' => null, 'plan_down' => 0, 'plan_count' => 0, 'plan_every' => null, 'plan_first' => null];
        if ($due <= 0.004) {
            throw new SocialHelpException(__('social.err_nothing_owed'));
        }
        if ($d[$kr] + $d[$ks] > $due + 0.004) {
            throw new SocialHelpException(__('social.err_too_much', ['due' => $this->tu->num_f($due, true)]));
        }
        if ($d[$ks] > 0) {
            $d['sponsor_name'] = mb_substr(trim((string) ($in['sponsor_name'] ?? '')), 0, 191) ?: null;
            $d['sponsor_phone'] = mb_substr(trim((string) ($in['sponsor_phone'] ?? '')), 0, 60) ?: null;
            if (! $d['sponsor_name']) {
                throw new SocialHelpException(__('social.err_sponsor'));
            }
        }
        $rest = round($due - $d[$kr] - $d[$ks], 4);
        if (! empty($in['plan']) && $rest > 0.004) {
            $d['plan_down'] = $num('plan_down');
            $d['plan_count'] = (int) ($in['plan_count'] ?? 0);
            $d['plan_every'] = in_array($in['plan_every'] ?? '', self::EVERY, true) ? $in['plan_every'] : 'month';
            if ($d['plan_down'] > $rest + 0.004) {
                throw new SocialHelpException(__('social.err_down', ['rest' => $this->tu->num_f($rest, true)]));
            }
            if ($rest - $d['plan_down'] > 0.004) {
                if ($d['plan_count'] < 1 || $d['plan_count'] > self::MAX_PAYMENTS) {
                    throw new SocialHelpException(__('social.err_count', ['max' => self::MAX_PAYMENTS]));
                }
                try {
                    $first = Carbon::parse($in['plan_first'] ?? '')->startOfDay();
                } catch (\Throwable $e) {
                    $first = null;
                }
                if (! $first || empty($in['plan_first']) || $first->lt(Carbon::today()) || $first->gt(Carbon::today()->addMonths(6))) {
                    throw new SocialHelpException(__('social.err_first'));
                }
                $d['plan_first'] = $first->toDateString();
            } else {
                $d['plan_count'] = 0;
                $d['plan_first'] = Carbon::today()->toDateString();
            }
        } elseif ($d[$kr] <= 0 && $d[$ks] <= 0) {
            throw new SocialHelpException(__('social.err_nothing_asked'));
        }

        return $d;
    }

    /** Opens the file. A payment plan alone is agreed at once; the rest waits for a decision. */
    public function ask($business_id, Contact $patient, array $in, $user_id, ?Admission $stay = null): SocialCase
    {
        if ($w = self::waitingFor($business_id, $patient->id)) {
            throw new SocialHelpException(__('social.err_waiting', ['ref' => $w->ref_no]));
        }
        $due = self::due($business_id, $patient->id);
        $d = $this->read($business_id, $in, $due);

        return DB::transaction(function () use ($business_id, $patient, $d, $due, $user_id, $stay) {
            $c = SocialCase::create($d + [
                'business_id' => $business_id, 'contact_id' => $patient->id, 'admission_id' => optional($stay)->id,
                'location_id' => $stay ? (new AdmissionBill())->locationFor($stay) : \App\BusinessLocation::where('business_id', $business_id)->orderBy('id')->value('id'),
                'ref_no' => $this->tu->generateReferenceNumber('social_case', $this->tu->setAndGetReferenceCount('social_case', $business_id), $business_id, 'SOC-'),
                'status' => 'asked', 'debt' => $due, 'asked_by' => $user_id,
            ]);
            if ($c->planOnly()) {
                $this->startPlan($c);
                $c->update(['status' => 'approved', 'decided_at' => now(), 'answer_seen_at' => now()]);
            }

            return $c->fresh();
        });
    }

    /** What was asked is corrected while nobody has decided. */
    public function change(SocialCase $c, array $in): SocialCase
    {
        $this->mustWait($c);
        $due = self::due($c->business_id, $c->contact_id);
        $d = $this->read($c->business_id, $in, $due);

        return DB::transaction(function () use ($c, $d, $due) {
            $c->update($d + ['debt' => $due]);
            if ($c->planOnly()) {
                $this->startPlan($c);
                $c->update(['status' => 'approved', 'decided_at' => now(), 'answer_seen_at' => now()]);
            }

            return $c->fresh();
        });
    }

    private function mustWait(SocialCase $c): void
    {
        if ($c->status !== 'asked') {
            throw new SocialHelpException(__('social.err_decided'));
        }
    }

    // ------------------------------------------------------------------ deciding

    /** Agreed, as asked or with other amounts: the invoices are reduced, the sponsor is billed, the plan starts. */
    public function approve(SocialCase $c, array $in, $user_id): SocialCase
    {
        return DB::transaction(function () use ($c, $in, $user_id) {
            $c = SocialCase::lockForUpdate()->findOrFail($c->id);
            $this->mustWait($c);
            $due = self::due($c->business_id, $c->contact_id);
            $d = $this->readAmounts($in, $due, 'reduction', 'sponsor_amount');
            $note = mb_substr(trim((string) ($in['decision_note'] ?? '')), 0, self::NOTE_MAX) ?: null;

            $c->fill($d + ['debt' => $due]);
            $c->decision_note = $note;
            $c->may_leave = ! empty($in['may_leave']);
            $c->status = 'approved';
            $c->decided_by = $user_id;
            $c->decided_at = now();
            $c->save();

            if ($c->sponsor_amount > 0) {
                $this->giveToSponsor($c, (float) $c->sponsor_amount, $user_id);
            }
            if ($c->reduction > 0) {
                $this->takeOff($c, (float) $c->reduction, 'reduction', $user_id);
            }
            if ($c->plan_every) {
                $this->startPlan($c);
            }
            self::forget($c->business_id);

            return $c->fresh();
        });
    }

    public function refuse(SocialCase $c, $note, $user_id): void
    {
        $this->mustWait($c);
        $note = mb_substr(trim((string) $note), 0, self::NOTE_MAX);
        if (mb_strlen($note) < 3) {
            throw new SocialHelpException(__('social.err_why_not'));
        }
        $c->update(['status' => 'refused', 'decision_note' => $note, 'decided_by' => $user_id, 'decided_at' => now()]);
    }

    /** The family found the money, or it was opened by mistake. */
    public function cancel(SocialCase $c): void
    {
        $this->mustWait($c);
        $c->update(['status' => 'cancelled']);
    }

    /** Takes $amount off the patient's unpaid invoices, oldest first. Returns the rows written. */
    private function takeOff(SocialCase $c, float $amount, string $kind, $user_id): array
    {
        $rows = [];
        $left = round($amount, 4);
        foreach (ClinicCashier::dueInvoices($c->business_id, $c->contact_id) as $inv) {
            if ($left <= 0.004) {
                break;
            }
            $take = round(min($left, $inv->due), 4);
            $this->discount((int) $inv->id, $take);
            $rows[] = SocialCaseShare::create(['business_id' => $c->business_id, 'case_id' => $c->id, 'contact_id' => $c->contact_id,
                'transaction_id' => $inv->id, 'kind' => $kind, 'amount' => $take, 'created_by' => $user_id]);
            $left = round($left - $take, 4);
        }
        if ($left > 0.004) {
            throw new SocialHelpException(__('social.err_too_much', ['due' => $this->tu->num_f(self::due($c->business_id, $c->contact_id), true)]));
        }

        return $rows;
    }

    /** $amount more (or, negative, less) off one invoice. */
    private function discount(int $transaction_id, float $amount): void
    {
        $tx = Transaction::lockForUpdate()->findOrFail($transaction_id);
        AuditTrail::remember($tx);
        $had = (float) $tx->discount_amount;
        if ($tx->discount_type === 'percentage') {
            $had = round((float) $tx->total_before_tax * $had / 100, 4);   // the same discount, written as an amount
        }
        $tx->discount_type = 'fixed';
        $tx->discount_amount = max(0, round($had + $amount, 4));
        $tx->final_total = max(0, round((float) $tx->final_total - $amount, 4));
        $tx->save();
        $this->tu->updatePaymentStatus($tx->id, $tx->final_total);
    }

    /** The part somebody else will pay: off the patient's invoices, onto an invoice of their own account. */
    private function giveToSponsor(SocialCase $c, float $amount, $user_id): void
    {
        $sponsor = $this->sponsor($c, $user_id);
        $rows = $this->takeOff($c, $amount, 'sponsor', $user_id);
        $name = optional($c->patient)->name;
        $tx = (new HospitalBillingUtil())->invoiceTo($c->business_id, $sponsor->id, $c->location_id, $user_id, 'sponsor', $amount,
            __('social.sponsor_line', ['name' => $name, 'ref' => $c->ref_no]));
        foreach ($rows as $r) {
            $r->update(['sponsor_transaction_id' => $tx->id]);
        }
        $c->update(['sponsor_contact_id' => $sponsor->id]);
    }

    /** The sponsor's account: the one used before under that name, else a new customer. */
    private function sponsor(SocialCase $c, $user_id): Contact
    {
        $ids = SocialCase::forBusiness($c->business_id)->whereNotNull('sponsor_contact_id')->pluck('sponsor_contact_id');
        $known = Contact::where('business_id', $c->business_id)->whereIn('id', $ids)->where('name', $c->sponsor_name)->first();
        if ($known) {
            return $known;
        }
        $out = app(ContactUtil::class)->createNewContact(['business_id' => $c->business_id, 'type' => 'customer', 'name' => $c->sponsor_name,
            'mobile' => $c->sponsor_phone ?: '', 'contact_status' => 'active', 'created_by' => $user_id]);

        return $out['data'];
    }

    /** Sponsors used before, for the list offered while typing. */
    public static function sponsors($business_id)
    {
        return Contact::where('business_id', $business_id)->whereIn('id', SocialCase::forBusiness($business_id)->whereNotNull('sponsor_contact_id')->select('sponsor_contact_id'))
            ->orderBy('name')->get(['id', 'name', 'mobile']);
    }

    // ------------------------------------------------------------------ putting it back

    /** What the sponsor paid and still owes for this file: {tx, total, paid, due} or null. */
    public function sponsorStanding(SocialCase $c): ?array
    {
        $id = $c->shares->where('kind', 'sponsor')->pluck('sponsor_transaction_id')->filter()->first();
        $tx = $id ? Transaction::find($id) : null;
        if (! $tx) {
            return null;
        }
        $paid = round((float) $this->tu->getTotalPaid($tx->id), 4);

        return ['tx' => $tx, 'total' => (float) $tx->final_total, 'paid' => $paid, 'due' => max(0, round((float) $tx->final_total - $paid, 4))];
    }

    /**
     * The reduction is withdrawn, or the sponsor will not pay the rest: it goes back on the patient's invoices.
     *
     * @return float what was put back
     */
    public function putBack(SocialCase $c, string $kind, $why, $user_id): float
    {
        $why = mb_substr(trim((string) $why), 0, 250);
        if (mb_strlen($why) < 3) {
            throw new SocialHelpException(__('social.err_why_back'));
        }

        return DB::transaction(function () use ($c, $kind, $why, $user_id) {
            $c = SocialCase::lockForUpdate()->findOrFail($c->id);
            $rows = $c->shares()->where('kind', $kind)->get()->filter(fn ($r) => $r->left() > 0.004);
            $amount = round($rows->sum(fn ($r) => $r->left()), 4);
            if ($kind === 'sponsor' && $rows->isNotEmpty()) {
                $amount = min($amount, $this->sponsorStanding($c)['due'] ?? $amount);   // what they paid stays paid
            }
            if ($amount <= 0.004) {
                throw new SocialHelpException(__($kind === 'sponsor' ? 'social.err_sponsor_paid' : 'social.err_nothing_back'));
            }
            $left = $amount;
            foreach ($rows->reverse() as $r) {
                if ($left <= 0.004) {
                    break;
                }
                $take = round(min($left, $r->left()), 4);
                if (Transaction::where('id', $r->transaction_id)->exists()) {
                    $this->discount((int) $r->transaction_id, -$take);
                    DB::table('social_plan_invoices')->where('transaction_id', $r->transaction_id)->increment('extra', $take);
                }
                $r->update(['undone' => round((float) $r->undone + $take, 4), 'undone_why' => $why, 'undone_by' => $user_id, 'undone_at' => now()]);
                $left = round($left - $take, 4);
            }
            if ($kind === 'sponsor') {
                $this->lessForSponsor($c->business_id, (int) $rows->first()->sponsor_transaction_id, $amount);
            }
            self::forget($c->business_id);

            return $amount;
        });
    }

    /** The sponsor's invoice loses $amount; with nothing left on it, it goes. */
    private function lessForSponsor($business_id, ?int $tx_id, float $amount): void
    {
        $tx = $tx_id ? Transaction::where('business_id', $business_id)->find($tx_id) : null;
        if (! $tx) {
            return;
        }
        if ((float) $tx->final_total - $amount > 0.004) {
            $this->discount($tx->id, $amount);

            return;
        }
        $out = $this->tu->deleteSale($business_id, $tx->id);
        if (isset($out['success']) && ! $out['success']) {
            throw new SocialHelpException($out['msg']);
        }
    }

    // ------------------------------------------------------------------ an invoice being cancelled

    /** Why an invoice cannot be cancelled, or null: it is a sponsor's, or a sponsor already paid their part of it. */
    public static function voidBlocker($transaction_id): ?string
    {
        if (! self::available()) {
            return null;
        }
        $own = SocialCaseShare::where('sponsor_transaction_id', $transaction_id)->whereColumn('undone', '<', 'amount')->with('case')->first();
        if ($own) {
            return __('social.err_is_sponsors', ['ref' => optional($own->case)->ref_no]);
        }
        $share = SocialCaseShare::where('transaction_id', $transaction_id)->where('kind', 'sponsor')->whereColumn('undone', '<', 'amount')->with('case')->first();
        if ($share && (float) (new TransactionUtil())->getTotalPaid($share->sponsor_transaction_id) > 0.004) {
            return __('social.err_sponsor_has_paid', ['ref' => optional($share->case)->ref_no]);
        }

        return null;
    }

    /** The help given on an invoice goes with it when it is cancelled. */
    public static function voidFor($business_id, $transaction_id): void
    {
        if (! self::available()) {
            return;
        }
        $me = new self();
        foreach (SocialCaseShare::where('business_id', $business_id)->where('transaction_id', $transaction_id)->whereColumn('undone', '<', 'amount')->get() as $r) {
            if ($r->kind === 'sponsor') {
                $me->lessForSponsor($business_id, (int) $r->sponsor_transaction_id, $r->left());
            }
            $r->update(['undone' => $r->amount, 'undone_why' => __('social.why_cancelled'), 'undone_by' => auth()->id(), 'undone_at' => now()]);
        }
        self::forget($business_id);
    }

    // ------------------------------------------------------------------ read by other screens

    /** [invoice id => [reduction, sponsor]] still off these invoices (a stay's bill, the discounts an owner checks). */
    public static function offInvoices(array $ids): array
    {
        if (! $ids || ! self::available()) {
            return [];
        }
        $out = [];
        foreach (DB::table('social_case_shares')->whereIn('transaction_id', $ids)->groupBy('transaction_id', 'kind')->selectRaw('transaction_id, kind, SUM(amount - undone) as amt')->get() as $r) {
            $out[$r->transaction_id][$r->kind] = round((float) $r->amt, 4);
        }

        return $out;
    }

    /** The bubble: requests to decide, answers received, payments that did not come. */
    public static function forBubble($user, $business_id): array
    {
        if (! self::available()) {
            return [];
        }
        $items = [];
        $f = fn ($n) => (new Util())->num_f($n, true);
        if (self::canApprove($user)) {
            foreach (SocialCase::forBusiness($business_id)->where('status', 'asked')->with(['patient', 'askedBy'])->orderBy('id')->limit(8)->get() as $c) {
                if (! self::mayDecide($c, $user)) {
                    continue;
                }
                $items[] = ['key' => 'soc'.$c->id, 'kind' => 'social', 'group' => 'now', 'id' => $c->id, 'icon' => 'fa-hands-helping', 'color' => '#0e7490',
                    'title' => __('social.act_ask', ['name' => optional($c->patient)->name]),
                    'sub' => __('social.act_ask_sub', ['due' => $f($c->debt), 'by' => optional($c->askedBy)->user_full_name]),
                    'action' => 'link', 'label' => __('social.act_decide'), 'url' => url('clinic/social/'.$c->id), 'peek' => __('social.act_peek')];
            }
        }
        if (self::canAsk($user)) {
            foreach (SocialCase::forBusiness($business_id)->where('asked_by', $user->id)->whereIn('status', ['approved', 'refused'])->whereNull('answer_seen_at')
                ->whereNotNull('decided_by')->where('decided_by', '!=', $user->id)->with('patient')->orderByDesc('id')->limit(5)->get() as $c) {
                $yes = $c->status === 'approved';
                $items[] = ['key' => 'soca'.$c->id, 'kind' => 'social', 'group' => 'now', 'id' => $c->id, 'icon' => $yes ? 'fa-check-circle' : 'fa-times-circle', 'color' => $yes ? '#15803d' : '#b54708',
                    'title' => __($yes ? 'social.act_yes' : 'social.act_no', ['name' => optional($c->patient)->name]), 'sub' => $c->ref_no.' · '.optional($c->decided_at)->format('d/m H:i'),
                    'action' => 'link', 'label' => __('social.act_open'), 'url' => url('clinic/social/'.$c->id), 'peek' => __('social.act_peek_answer')];
            }
        }
        if ($user->can('patient.view_bill') || self::canAsk($user)) {
            $late = self::lateSummary($business_id);
            if ($late['n'] > 0) {
                $items[] = ['key' => 'soclate', 'kind' => 'social', 'group' => 'unfinished', 'icon' => 'fa-calendar-times', 'color' => '#b42318',
                    'title' => trans_choice('social.act_late', $late['n'], ['n' => $late['n'], 'name' => $late['first']]), 'sub' => __('social.act_late_sub', ['amount' => $f($late['amount'])]),
                    'action' => 'link', 'label' => __('social.act_open'), 'url' => url('clinic/social?tab=plans'), 'snooze' => true];
            }
        }

        return $items;
    }
}
