<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Utils\ClinicProcedures;
use App\Utils\ClinicQueue;
use App\Utils\Deceased;
use App\Utils\ModuleUtil;
use App\Utils\PatientProfile;
use App\Utils\Util;
use App\Utils\VisitFee;
use App\Utils\WardCare;
use App\Visit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: a procedure without a consultation, and the consultation fee of one patient (App\Utils\VisitFee).
 *
 *  visits/{id}/procedure        the doctor's short page: what was asked at the front desk (done / not done), what else he
 *                               did, what he found. A patient checked in for a consultation becomes "procedure only"
 *                               when it is saved: the unpaid fee comes off the bill.
 *  visits/{id}/procedure-only   the front desk's (or the doctor's, while the fee is unpaid): the check-in becomes
 *                               "procedure only", the procedures asked go on the bill, the patient still waits.
 *  clinic/procedures/new        the patient went straight to the doctor: nobody checked them in.
 *  visits/{id}/fee              the consultation free, cheaper or dearer for this patient.
 */
class VisitProcedureController extends Controller
{
    private function on(): int
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        if (! is_array($mods) || ! in_array('hospital', $mods) || ! ClinicProcedures::available() || ! VisitFee::ready()) {
            abort(404);
        }

        return (int) request()->session()->get('user.business_id');
    }

    private function recorder(): void
    {
        if (! ClinicProcedures::canRecord()) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function visit(int $bid, $id): Visit
    {
        return Visit::forBusiness($bid)->with(['patient.patientDetails', 'doctor', 'package', 'feeTransaction'])->findOrFail((int) $id);
    }

    private function refuse(string $msg)
    {
        return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $msg]);
    }

    /** The page of the visit, or (someone who may not open visits) the queue. */
    private function toVisit(Visit $v, bool $ok, string $msg)
    {
        $u = auth()->user();
        $to = $u->can('visit.view') ? url('visits/'.$v->id) : url($u->can('visit.receive_patients') ? 'clinic/queue' : 'clinic/procedures/done');

        return redirect()->to($to)->with('status', ['success' => $ok, 'msg' => $msg]);
    }

    private function money(float $n): string
    {
        return (new Util())->num_f($n, true);
    }

    /**
     * One save per form sent: a second press of the button (or a slow network's second try) records nothing twice. The
     * same page sent with something else in it (back button, then another patient) is another save.
     */
    private function once(Request $r, callable $work)
    {
        $t = (string) $r->input('vp_token');
        $key = preg_match('/^[A-Za-z0-9]{20,64}$/', $t) ? 'vp_form_'.$t.'_'.md5($r->path().json_encode($r->except(['_token', 'vp_token']))) : null;
        if ($key && ! Cache::add($key, 1, 900)) {
            return null;
        }
        try {
            return DB::transaction($work);
        } catch (\Throwable $e) {
            if ($key) {
                Cache::forget($key);
            }
            throw $e;
        }
    }

    private function failed(\Throwable $e)
    {
        if ($e instanceof \DomainException) {
            return $this->refuse($e->getMessage());
        }
        \Log::emergency('VisitProcedureController: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

        return $this->refuse(__('messages.something_went_wrong'));
    }

    /** "When it was done" for a day gone by: kept between the start of that day (or $min) and now. */
    private function doneAt(Request $r, ?Carbon $min): ?Carbon
    {
        if (! $min || ! $r->filled('seen_at')) {
            return null;
        }
        try {
            $at = Carbon::parse(str_replace('T', ' ', (string) $r->input('seen_at')));
        } catch (\Exception $e) {
            return null;
        }

        return $at->lt($min) ? $min->copy() : ($at->gt(now()) ? now() : $at);
    }

    // ------------------------------------------------------------------ the doctor's short page

    /** Why the short page cannot be used for this visit: a redirect, or null. */
    private function closedTo(Visit $v)
    {
        if ($v->status === 'cancelled') {
            return $this->toVisit($v, false, __('visitfee.po_cancelled'));
        }
        if (! $v->procedureOnly() && ($why = VisitFee::procedureOnlyBlocker($v))) {
            $c = \App\Consultation::where('visit_id', $v->id)->where('status', 'final')->orderByDesc('id')->first(['id']);

            // already consulted: a procedure is added to that consultation
            return $c ? redirect('consultations/'.$c->id.'/procedures')->with('status', ['success' => false, 'msg' => $why]) : $this->toVisit($v, false, $why);
        }

        return null;
    }

    public function form($id)
    {
        $bid = $this->on();
        $this->recorder();
        $visit = $this->visit($bid, $id);
        if ($closed = $this->closedTo($visit)) {
            request()->session()->reflash();   // what was ticked on the page before goes along

            return $closed;
        }
        if (ClinicQueue::payGateBlocks($visit)) {
            request()->session()->reflash();
            // the clinic takes the money first: a consultation is first changed to a procedure, whose price is then paid
            return $visit->procedureOnly() ? $this->toVisit($visit, false, __('clinic.pay_first_blocked'))
                : redirect('visits/'.$visit->id.'/procedure-only');
        }
        $waits = $visit->status === 'open' && in_array($visit->queue_status, ['waiting', 'with_doctor'], true);
        $late = $waits ? ConsultationController::lateInfo($visit) : null;
        if ($waits && $visit->queue_status === 'waiting') {
            $visit->queue_status = 'with_doctor';
            if (! $late) {
                $visit->called_at = now();
            }
            $visit->doctor_id = $visit->doctor_id ?: auth()->id();
            $visit->save();
        }

        return view('clinic.procedures.visit', ['visit' => $visit, 'late' => $late, 'booked' => ClinicProcedures::bookedOf($visit->id),
            'fee' => $this->feeOf($visit), 'can_go_back' => $waits && ! VisitFee::recorded($visit)]);
    }

    /**
     * What happens to the consultation fee when the visit becomes "procedure only": {amount, why it stays} or null. A visit
     * that is already: the fee paid then, whose money was given back since, can come off now.
     */
    private function feeOf(Visit $v): ?array
    {
        $b = VisitFee::bills($v)->firstWhere('kind', 'checkin');
        if (! $b || $b->state === 'refunded') {
            return null;
        }
        $kept = VisitFee::blocker($b->tx);

        return $kept && $v->procedureOnly() ? null : ['amount' => (float) $b->amount, 'kept' => $kept, 'paid' => $b->state !== 'due'];
    }

    /** The front desk cancelled the check-in while the doctor was writing: everything goes to the page without a check-in. */
    private function cancelledMeanwhile(Request $r, Visit $v)
    {
        $in = $r->except(['_token', 'vp_token', 'proc_booked', 'proc_booked_findings']);
        $done = array_keys(array_filter((array) $r->input('proc_booked', []), fn ($x) => $x === 'done'));
        foreach (\App\PatientProcedure::where('visit_id', $v->id)->whereIn('id', $done ?: [0])->whereNotNull('struck_at')->get() as $p) {
            $in['proc_ids'][] = (int) $p->clinic_procedure_id;
            $in['proc_new_findings'][$p->clinic_procedure_id] = (string) $r->input('proc_booked_findings.'.$p->id);
        }
        $in['contact_id'] = $v->contact_id;
        $in['location_id'] = $v->location_id;

        return redirect('clinic/procedures/new?contact_id='.$v->contact_id)->withInput($in)->with('status', ['success' => false, 'msg' => __('visitfee.po_cancelled_new')]);
    }

    public function save(Request $request, $id)
    {
        $bid = $this->on();
        $this->recorder();
        $visit = $this->visit($bid, $id);
        if ($visit->status === 'cancelled') {
            return $this->cancelledMeanwhile($request, $visit);
        }
        if ($closed = $this->closedTo($visit)) {
            return $closed;
        }
        if (ClinicQueue::payGateBlocks($visit)) {
            return $this->toVisit($visit, false, __('clinic.pay_first_blocked'));
        }
        [$why, $plan] = ClinicProcedures::readForm($request, $bid);
        if ($why) {
            return $this->refuse($why);
        }
        $say = (array) $request->input('proc_booked', []);
        foreach (ClinicProcedures::bookedOf($visit->id) as $p) {
            if (! in_array($say[$p->id] ?? '', ['done', 'not'], true)) {
                return $this->refuse(__('procedures.err_say_booked', ['name' => ClinicProcedures::displayName($p)]));
            }
        }
        if (! $plan['ticked'] && ! $plan['add'] && ! $say) {
            return $this->refuse(__('procedures.err_none_ticked'));
        }
        $waits = $visit->status === 'open' && in_array($visit->queue_status, ['waiting', 'with_doctor', 'no_show'], true);
        $late = $waits ? ConsultationController::lateInfo($visit) : null;
        $at = $late ? $this->doneAt($request, Carbon::parse($late['day'])->startOfDay()) : null;
        try {
            $r = $this->once($request, function () use ($bid, $visit, $request, $plan, $at, $waits) {
                $v = Visit::lockForUpdate()->findOrFail($visit->id);
                if ($why = $v->status === 'cancelled' ? __('visitfee.po_cancelled') : ($v->procedureOnly() ? null : VisitFee::procedureOnlyBlocker($v))) {
                    throw new \DomainException($why);
                }
                $uid = (int) auth()->id();
                $fee = VisitFee::procedureOnly($v, $uid);
                $said = ClinicProcedures::finishBooked($v, $request, null, $uid, $at);
                $new = ClinicProcedures::saveForm($plan, $bid, null, $v, (int) $v->contact_id, $uid, $v->location_id, $at, array_merge($said['done'], $said['kept']));
                if ($waits) {
                    $v->queue_status = 'seen';
                    $v->seen_at = $at ?? now();
                    $v->doctor_id = $v->doctor_id ?: $uid;
                    $v->save();
                }

                return ['fee' => $fee, 'said' => $said, 'new' => $new];
            });
        } catch (\Throwable $e) {
            return $e instanceof \DomainException && $visit->fresh()->status === 'cancelled' ? $this->cancelledMeanwhile($request, $visit) : $this->failed($e);
        }
        if ($r === null) {
            return $this->toVisit($visit, true, __('procedures.already_saved'));
        }

        return $this->toVisit($visit, true, $this->told($visit->id, array_merge($r['said']['done'], $r['new']), $r['said'], $r['fee']));
    }

    /** What was saved, in words: done, taken off, kept because paid, what is left to pay. */
    private function told(int $visit_id, array $done, array $said = [], array $fee = []): string
    {
        $names = fn (array $l) => collect($l)->map(fn ($p) => e(ClinicProcedures::displayName($p)))->unique()->implode(', ');
        $m = [$done ? __('procedures.v_recorded', ['names' => $names($done)]) : __('procedures.v_nothing_done')];
        if ($before = array_filter($done, fn ($p) => $p->paid_before)) {
            $m[] = __('procedures.v_paid_before', ['names' => $names($before)]);
        }
        if (! empty($said['off'])) {
            $m[] = __('procedures.v_off', ['names' => $names($said['off'])]);
        }
        if (! empty($said['kept'])) {
            $m[] = __('procedures.v_kept', ['names' => $names($said['kept'])]);
        }
        if (($fee['off'] ?? 0) > 0) {
            $m[] = __('visitfee.po_fee_off', ['amount' => $this->money($fee['off'])]);
        } elseif (! empty($fee['kept'])) {
            $m[] = __('visitfee.po_fee_kept', ['why' => $fee['kept']]);
        }
        $due = ClinicProcedures::ofVisit($visit_id)->whereNull('struck_at')->sum(fn ($p) => \App\Utils\ClinicInsurance::invoiceDue($p->transaction_id));
        if ($due > 0) {
            $m[] = __('procedures.v_to_pay', ['amount' => $this->money((float) $due)]);
        }

        return implode(' ', $m);
    }

    // ------------------------------------------------------------------ the check-in becomes "procedure only"

    /** Who may do it: the front desk and the doctors; taking an unpaid fee off needs the same right as undoing a check-in. */
    private function mayTakeOff(Visit $v): bool
    {
        $u = auth()->user();
        $own = (int) $v->opened_by === (int) $u->id && $v->created_at && $v->created_at->gt(now()->subMinutes(30));

        return $own || ClinicProcedures::canRecord($u) || VisitFee::mayChange($u);
    }

    /** A refusal (redirect) for changeForm/change, or null. */
    private function changeRefused(Visit $v)
    {
        $u = auth()->user();
        if (! $u->can('visit.create') && ! ClinicProcedures::canRecord($u)) {
            abort(403, 'Unauthorized action.');
        }
        if ($v->status !== 'open' || ! in_array($v->queue_status, ['waiting', 'with_doctor', 'no_show'], true)) {
            return $this->toVisit($v, false, __('visitfee.po_not_open'));
        }
        if ($why = VisitFee::procedureOnlyBlocker($v)) {   // (null when it already is: more procedures are asked)
            return $this->toVisit($v, false, $why);
        }
        $fee = $this->feeOf($v);

        return $fee && ! $fee['kept'] && ! $this->mayTakeOff($v) ? $this->toVisit($v, false, __('clinic.void_needs_permission').' '.__('clinic.void_ask_manager')) : null;
    }

    public function changeForm($id)
    {
        $bid = $this->on();
        $visit = $this->visit($bid, $id);
        if ($refused = $this->changeRefused($visit)) {
            return $refused;
        }

        return view('clinic.procedures.change', ['visit' => $visit, 'fee' => $this->feeOf($visit), 'booked' => ClinicProcedures::bookedOf($visit->id)]);
    }

    public function change(Request $request, $id)
    {
        $bid = $this->on();
        $visit = $this->visit($bid, $id);
        if ($refused = $this->changeRefused($visit)) {
            return $refused;
        }
        [$why, $plan] = ClinicProcedures::readForm($request, $bid);
        if ($why) {
            return $this->refuse($why);
        }
        if ($visit->procedureOnly() && ! $plan['ticked'] && ! $this->feeOf($visit)) {
            return $this->refuse(__('procedures.err_none_ticked'));
        }
        try {
            $r = $this->once($request, function () use ($bid, $visit, $plan) {
                $v = Visit::lockForUpdate()->findOrFail($visit->id);
                if ($v->status !== 'open' || ($why = $v->procedureOnly() ? null : VisitFee::procedureOnlyBlocker($v))) {
                    throw new \DomainException($why ?? __('visitfee.po_not_open'));
                }
                $fee = VisitFee::procedureOnly($v, (int) auth()->id());

                return ['fee' => $fee, 'new' => ClinicProcedures::book($plan, $bid, $v, (int) $v->contact_id, (int) auth()->id(), $v->location_id)];
            });
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
        $m = [__('visitfee.po_done')];
        if ($before = array_filter($r['new'] ?? [], fn ($p) => $p->paid_before)) {
            $m[] = __('procedures.v_paid_before', ['names' => collect($before)->map(fn ($p) => e(ClinicProcedures::displayName($p)))->implode(', ')]);
        }
        if (($r['fee']['off'] ?? 0) > 0) {
            $m[] = __('visitfee.po_fee_off', ['amount' => $this->money($r['fee']['off'])]);
        } elseif (! empty($r['fee']['kept'])) {
            $m[] = __('visitfee.po_fee_kept', ['why' => $r['fee']['kept']]);
        }
        $line = ClinicProcedures::visitLine($visit->id);
        if ($line !== '') {
            $m[] = __('procedures.v_asked', ['names' => $line]);
        }

        return $this->toVisit($visit, true, implode(' ', $m));
    }

    // ------------------------------------------------------------------ the consultation fee of one patient

    /** POST visits/{id}/fee: tx (the bill; 0 = made free by mistake, back on the bill), vf_mode free|other, vf_amount, vf_reason. */
    public function fee(Request $request, $id)
    {
        $bid = $this->on();
        if (! VisitFee::mayChange()) {
            abort(403, 'Unauthorized action.');
        }
        $visit = $this->visit($bid, $id);
        $back = fn (bool $ok, string $msg) => redirect()->to(url('visits/'.$visit->id).'#visit_fee')->withInput($ok ? [] : $request->all())->with('status', ['success' => $ok, 'msg' => $msg]);
        [$new, $why] = $request->input('vf_mode') === 'free' ? [0.0, null] : VisitFee::readAmount($request->input('vf_amount'));
        $reason = trim((string) $request->input('vf_reason'));
        if ($why || mb_strlen($reason) < 3) {
            return $back(false, $why ?: __('visitfee.err_reason'));
        }
        if ($request->input('tx') === '0') {
            return $this->feeBack($visit, $new, $reason, $back);
        }
        try {
            $old = DB::transaction(function () use ($visit, $request, $new, $reason) {
                $v = Visit::lockForUpdate()->findOrFail($visit->id);
                $b = VisitFee::bills($v)->first(fn ($x) => (int) $x->tx->id === (int) $request->input('tx'));
                if (! $b) {
                    throw new \DomainException(__('visitfee.err_no_bill'));
                }
                if (abs($b->amount - $new) < 0.005) {
                    throw new \DomainException(__('visitfee.err_same'));
                }
                if ($why = VisitFee::blocker($b->tx)) {
                    throw new \DomainException($why);
                }
                VisitFee::change($v, $b, $new, $reason, (int) auth()->id());

                return (float) $b->amount;
            });
        } catch (\DomainException $e) {
            return $back(false, $e->getMessage());
        } catch (\Throwable $e) {
            \Log::emergency('VisitProcedureController fee: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $back(false, __('messages.something_went_wrong'));
        }

        return $back(true, $new > 0 ? __('visitfee.changed', ['from' => $this->money($old), 'to' => $this->money($new)]) : __('visitfee.made_free', ['from' => $this->money($old)]));
    }

    /** A fee made free by mistake (the wrong patient): on the bill again. */
    private function feeBack(Visit $visit, float $amount, string $reason, callable $back)
    {
        if ($amount <= 0) {
            return $back(false, __('visitfee.err_amount_back'));
        }
        try {
            DB::transaction(function () use ($visit, $amount, $reason) {
                $v = Visit::lockForUpdate()->findOrFail($visit->id);
                if (! VisitFee::mayPutBack($v)) {
                    throw new \DomainException(__('visitfee.err_no_bill'));
                }
                VisitFee::putBack($v, $amount, $reason, (int) auth()->id());
            });
        } catch (\DomainException $e) {
            return $back(false, $e->getMessage());
        } catch (\Throwable $e) {
            \Log::emergency('VisitProcedureController feeBack: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $back(false, __('messages.something_went_wrong'));
        }

        return $back(true, __('visitfee.put_back_done', ['amount' => $this->money($amount)]));
    }

    // ------------------------------------------------------------------ straight to the doctor, nobody checked them in

    public function create(Request $request)
    {
        $bid = $this->on();
        $this->recorder();
        $patient = $request->filled('contact_id') || old('contact_id')
            ? Contact::where('business_id', $bid)->onlyPatients()->with('patientDetails')->find((int) old('contact_id', $request->input('contact_id'))) : null;

        return view('clinic.procedures.new', ['patient' => $patient, 'locations' => \App\BusinessLocation::forDropdown($bid, false)]);
    }

    /** What the page must know once the patient is picked (JSON). */
    public function patient($contact)
    {
        $bid = $this->on();
        $this->recorder();
        $c = Contact::where('business_id', $bid)->onlyPatients()->with('patientDetails')->findOrFail((int) $contact);
        $in = ClinicQueue::activeCheckIn($bid, $c->id, Carbon::today()->toDateString());
        $stay = WardCare::activeAdmission($bid, $c->id);
        $a = \App\Utils\ClinicAllergies::summary($c->patientDetails);

        return response()->json([
            'missing' => PatientProfile::missing($bid, $c->id),
            'refused' => Deceased::refusal($bid, $c->id),
            'allergy' => $a['status'] === 'known' ? __('lang_v1.known_allergies').': '.$a['text'] : null,
            'checked_in' => $in ? ['text' => __('procedures.n_checked_in', ['no' => $in->queue_no]), 'url' => url('visits/'.$in->id.'/procedure')] : null,
            'stay' => $stay ? __('procedures.n_in_bed', ['ward' => optional($stay->ward)->name ?: '-']) : null,
            'paid' => ($l = ClinicProcedures::paidWaitingLine($bid, $c->id)) !== '' ? __('procedures.n_paid_waiting', ['names' => $l]) : null,
        ]);
    }

    /** What this patient paid earlier and is still to be done (the check-in page): the procedures, as ids of the clinic's list. */
    public function paid($contact)
    {
        $bid = $this->on();
        $u = auth()->user();
        if (! $u->can('visit.create') && ! ClinicProcedures::canRecord($u)) {
            abort(403, 'Unauthorized action.');
        }
        $c = Contact::where('business_id', $bid)->onlyPatients()->findOrFail((int) $contact);

        return response()->json(['ids' => ClinicProcedures::paidWaiting($bid, $c->id)->pluck('clinic_procedure_id')->map(fn ($x) => (int) $x)->unique()->values()]);
    }

    public function store(Request $request)
    {
        $bid = $this->on();
        $this->recorder();
        $module = app(ModuleUtil::class);
        if (! $module->isSubscribed($bid)) {
            return $module->expiredResponse();
        }
        $patient = Contact::where('business_id', $bid)->onlyPatients()->find((int) $request->input('contact_id'));
        if (! $patient) {
            return $this->refuse(__('procedures.n_pick_patient'));
        }
        if ($why = Deceased::refusal($bid, $patient->id)) {
            return $this->refuse($why);
        }
        $at = $this->doneAt($request, now()->subDays(30)->startOfDay()) ?? now();
        $stay = WardCare::activeAdmission($bid, $patient->id);
        // checked in meanwhile: written on that visit (its consultation fee is looked at there), what was ticked is kept
        if (! $stay && ($in = ClinicQueue::activeCheckIn($bid, $patient->id, $at->toDateString()))) {
            return redirect('visits/'.$in->id.'/procedure')->withInput()->with('status', ['success' => false, 'msg' => __('procedures.n_go_checked_in', ['no' => $in->queue_no])]);
        }
        [$why, $plan] = ClinicProcedures::readForm($request, $bid);
        $why = $why ?: (! $plan['ticked'] && ! $plan['add'] ? __('procedures.err_none_ticked') : null)
            ?: PatientProfile::completeAtCheckIn($bid, $patient->id, $request->only(['pf_sex', 'pf_dob_mode', 'pf_date_of_birth', 'pf_age_value', 'pf_age_unit']));
        if ($why) {
            return $this->refuse($why);
        }
        $locations = \App\BusinessLocation::forDropdown($bid, false)->toArray();
        $loc = isset($locations[(int) $request->input('location_id')]) ? (int) $request->input('location_id') : array_key_first($locations);
        try {
            $r = $this->once($request, function () use ($bid, $patient, $plan, $at, $stay, $loc) {
                $uid = (int) auth()->id();
                if ($stay) {
                    $v = WardCare::visitOf($stay, $uid);
                } else {
                    $util = new Util();
                    $day = $at->toDateString();
                    $v = Visit::create([
                        'business_id' => $bid, 'contact_id' => $patient->id, 'location_id' => $loc ?: null, 'type' => 'opd', 'purpose' => VisitFee::PROCEDURE,
                        'doctor_id' => ClinicQueue::isDoctor(auth()->user(), $bid) ? $uid : null, 'status' => 'open',
                        'queue_no' => ClinicQueue::nextQueueNo($bid, $day), 'queue_status' => 'seen', 'checked_in_at' => $at, 'seen_at' => $at, 'visit_date' => $day,
                        'ref_no' => $util->generateReferenceNumber('visit', $util->setAndGetReferenceCount('visit', $bid), $bid, 'VIS-'), 'opened_by' => $uid,
                    ]);
                }

                return ['visit' => $v, 'done' => ClinicProcedures::saveForm($plan, $bid, null, $v, (int) $patient->id, $uid, $v->location_id ?: $loc, $at)];
            });
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
        if ($r === null) {
            return redirect('clinic/procedures/done')->with('status', ['success' => true, 'msg' => __('procedures.already_saved')]);
        }

        return $this->toVisit($r['visit'], true, e($patient->name).': '.$this->told($r['visit']->id, $r['done']));
    }
}
