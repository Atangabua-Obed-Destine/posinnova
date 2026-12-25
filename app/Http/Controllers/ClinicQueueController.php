<?php

namespace App\Http\Controllers;

use App\Utils\ClinicQueue;
use App\Utils\Util;
use App\Visit;
use Illuminate\Http\Request;

/**
 * The doctor's queue (clinic phase 2): today's checked-in patients for a
 * doctor, in queue order, with the package and whether the check-in invoice
 * is paid. The doctor calls the next patient in, which opens the consultation.
 *
 * When the clinic takes payment before the doctor (Clinic settings), an unpaid
 * patient cannot be called in until the cashier takes the payment, or someone
 * with visit.override_pay_first lets them through (logged).
 */
class ClinicQueueController extends Controller
{
    protected $commonUtil;

    public function __construct(Util $commonUtil)
    {
        $this->commonUtil = $commonUtil;
    }

    private function checkHospitalEnabled()
    {
        $enabled_modules = request()->session()->get('business.enabled_modules', []);
        if (! is_array($enabled_modules) || ! in_array('hospital', $enabled_modules)) {
            abort(404);
        }
    }

    public function index(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.receive_patients')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $user_id = (int) $request->session()->get('user.id');
        $doctors = ClinicQueue::doctors($business_id);
        $see_all = auth()->user()->can('consultation.view_all');

        // Doctors see their own queue; with consultation.view_all they may
        // look at another doctor's or at everyone's ('all').
        $doctor_id = $see_all ? $request->input('doctor_id', isset($doctors[$user_id]) ? $user_id : 'all') : $user_id;

        $query = ClinicQueue::onWaitingDay(Visit::forBusiness($business_id))
            ->whereNotNull('queue_no')
            ->with(['patient.patientDetails', 'package', 'feeTransaction', 'doctor', 'appointment']);
        if ($doctor_id !== 'all') {
            // PosInnova emergency: one nobody has taken yet is in every doctor's queue
            $query->where(function ($q) use ($doctor_id) {
                $q->where('doctor_id', (int) $doctor_id)
                    ->orWhere(function ($q) {
                        $q->where('type', 'emergency')->whereNull('doctor_id')->where('queue_status', 'waiting');
                    });
            });
        }
        $visits = $query->orderBy('queue_no')->get();

        $booked_first = (bool) \App\Utils\ClinicSettings::get($business_id, 'appointments_booked_first');
        $active = $visits->filter(function ($v) {
            return $v->status == 'open' && in_array($v->queue_status, ['with_doctor', 'waiting']);
        })->sortBy(fn ($v) => ClinicQueue::orderKey($v, $booked_first))->values();
        $done = $visits->filter(function ($v) {
            return ! ($v->status == 'open' && in_array($v->queue_status, ['with_doctor', 'waiting']));
        })->values();

        foreach ($active as $v) {
            $v->pay_state = ClinicQueue::payState($v);
            $v->pay_blocks = ClinicQueue::payGateBlocks($v);
        }

        $data = compact('active', 'done', 'doctors', 'doctor_id', 'see_all');

        if ($request->ajax() || $request->boolean('partial')) {
            return view('clinic.queue.partials.list', $data);
        }
        // PosInnova: patients of earlier days seen without the system, to record now (dated the day they were seen)
        $data['not_recorded'] = ClinicQueue::notRecorded($business_id, $doctor_id);

        return view('clinic.queue.index', $data);
    }

    /**
     * The waiting alert's refresh (every page, doctors only): who is waiting for the signed-in doctor.
     * See App\Utils\ClinicQueue::waitingFor; the activity widget now reads it through App\Utils\ClinicActivity.
     */
    public function waiting(Request $request)
    {
        $this->checkHospitalEnabled();
        $business_id = $request->session()->get('user.business_id');
        if (! ClinicQueue::isDoctor(auth()->user(), $business_id)) {
            return response()->json(['doctor' => false]);
        }

        return response()->json(['doctor' => true] + ClinicQueue::waitingFor($business_id, auth()->id()));
    }

    /** Call the patient in: opens the consultation. */
    public function start($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.receive_patients') || ! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }

        $visit = $this->queuedVisit($id);

        // A refused call-in lands on the queue, never on the page before it.
        if (! in_array($visit->queue_status, ['waiting', 'with_doctor']) || $visit->status != 'open') {
            return redirect()->action([self::class, 'index'])->with('status', ['success' => false, 'msg' => __('clinic.not_in_queue')]);
        }
        if (ClinicQueue::payGateBlocks($visit)) {
            return redirect()->action([self::class, 'index'])->with('status', ['success' => false, 'msg' => __('clinic.pay_first_blocked')]);
        }

        if ($visit->queue_status == 'waiting') {
            $visit->queue_status = 'with_doctor';
            $visit->called_at = now();
            // PosInnova emergency: the doctor who calls in an emergency nobody had takes it
            if (empty($visit->doctor_id)) {
                $visit->doctor_id = auth()->id();
            }
            $visit->save();
        }

        // PosInnova: here for a procedure only: the short page, not the consultation form
        return redirect()->to(ClinicQueue::recordUrl($visit));
    }

    /**
     * PosInnova: called in by mistake (the wrong patient, or not paid yet): back to the waiting room. Only while
     * nothing is written about the visit; the check-in can then be cancelled as usual.
     */
    public function uncall($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('visit.receive_patients') && ! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }
        $this->queuedVisit($id);
        // read under lock: the doctor may be saving at this very moment
        [$visit, $why] = \DB::transaction(function () use ($id) {
            $visit = Visit::with('patient')->lockForUpdate()->findOrFail((int) $id);
            if ($visit->status != 'open' || $visit->queue_status != 'with_doctor') {
                return [$visit, __('visitfee.uncall_not_in')];
            }
            if ($what = \App\Utils\VisitFee::recorded($visit)) {
                return [$visit, __('visitfee.uncall_recorded', ['what' => $what])];
            }
            $visit->queue_status = 'waiting';
            $visit->called_at = null;
            if ($visit->type === 'emergency') {
                $visit->doctor_id = null;   // the call-in gave it to this doctor: every doctor is called again
            }
            $visit->save();
            $this->commonUtil->activityLog($visit, 'called_back', null, ['ref_no' => $visit->ref_no, 'queue_no' => $visit->queue_no]);

            return [$visit, null];
        });
        if ($why) {
            return $this->back(false, $why);
        }
        // (the page of the consultation or the procedure would call the patient in again)
        $output = ['success' => true, 'msg' => __('visitfee.uncall_done', ['name' => e(optional($visit->patient)->name)])];
        if (request()->ajax()) {
            return $output;
        }

        return auth()->user()->can('visit.receive_patients') ? redirect()->action([self::class, 'index'])->with('status', $output)
            : redirect()->action([VisitController::class, 'show'], [$visit->id])->with('status', $output);
    }

    /** Let an unpaid patient see the doctor when the clinic takes payment first. */
    public function letThrough($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.override_pay_first')) {
            abort(403, 'Unauthorized action.');
        }

        $visit = $this->queuedVisit($id);
        if ($visit->status == 'open' && empty($visit->pay_override_at)) {
            $visit->pay_override_by = request()->session()->get('user.id');
            $visit->pay_override_at = now();
            $visit->save();
            $this->commonUtil->activityLog($visit, 'pay_first_override', null, ['ref_no' => $visit->ref_no, 'queue_no' => $visit->queue_no]);
        }

        return $this->back(true, __('clinic.let_through_done'));
    }

    /** The patient was called and is not there. */
    public function noShow($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.receive_patients') && ! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $visit = $this->queuedVisit($id);
        if ($visit->status == 'open' && $visit->queue_status == 'waiting') {
            $visit->queue_status = 'no_show';
            $visit->save();
        }

        return $this->back(true, __('clinic.marked_no_show'));
    }

    /** A no-show patient turned up after all: back in the queue. */
    public function requeue($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.receive_patients') && ! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $visit = $this->queuedVisit($id);
        if ($visit->status == 'open' && $visit->queue_status == 'no_show') {
            $visit->queue_status = 'waiting';
            $visit->save();
        }

        return $this->back(true, __('clinic.back_in_queue'));
    }

    private function queuedVisit($id)
    {
        return Visit::forBusiness(request()->session()->get('user.business_id'))
            ->whereNotNull('queue_no')
            ->findOrFail($id);
    }

    private function back($success, $msg)
    {
        $output = ['success' => $success, 'msg' => $msg];
        if (request()->ajax()) {
            return $output;
        }

        return redirect()->back()->with('status', $output);
    }
}
