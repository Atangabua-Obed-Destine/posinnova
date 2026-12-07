<?php

namespace App\Http\Controllers;

use App\Utils\AdmissionBillException;
use App\Utils\ClinicEmergency;
use App\Utils\ClinicQueue;
use App\Visit;
use Illuminate\Http\Request;

/**
 * PosInnova hospital: emergency arrivals (App\Utils\ClinicEmergency). The board of today's emergencies,
 * the arrival form (a known patient or one not identified, the triage colour), and changing the triage.
 */
class ClinicEmergencyController extends Controller
{
    private function guard($perm = 'emergency.register')
    {
        if (! in_array('hospital', (array) (request()->session()->get('business.enabled_modules') ?: []), true)) {
            abort(404);
        }
        $u = auth()->user();
        if (! $u->can($perm) && ! $u->can('visit.receive_patients')) {
            abort(403, 'Unauthorized action.');
        }

        return request()->session()->get('user.business_id');
    }

    /** Today's emergencies, most urgent first. */
    public function index()
    {
        $business_id = $this->guard();
        $visits = Visit::forBusiness($business_id)->where('type', 'emergency')
            ->whereDate('visit_date', \Carbon::today()->toDateString())
            ->with(['patient.patientDetails', 'doctor'])->get()
            ->sortBy(fn ($v) => (in_array($v->queue_status, ['waiting', 'with_doctor']) && $v->status === 'open' ? '0' : '1').$v->triage_level.sprintf('%06d', $v->queue_no))
            ->values();

        return view('clinic.emergency.index')->with(compact('visits'));
    }

    public function create(Request $request)
    {
        $business_id = $this->guard();
        $doctors = ClinicQueue::doctors($business_id);
        $preselected = null;
        if ($request->filled('contact_id')) {
            $preselected = \App\Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($request->input('contact_id'));
        }

        return view('clinic.emergency.create')->with(compact('doctors', 'preselected'));
    }

    public function store(Request $request)
    {
        $business_id = $this->guard();
        $json = $request->ajax() || $request->wantsJson();   // the quick window on every page (layouts/partials/emergency_quick)
        // PosInnova: the same unknown person registered a second time? Asked once; "another person" goes on.
        if ($request->input('who') === 'unknown' && ! $request->boolean('not_duplicate')) {
            $dup = ClinicEmergency::possibleDuplicate($business_id, in_array($request->input('sex'), ['M', 'F'], true) ? $request->input('sex') : null, $request->input('age'));
            if ($dup) {
                $msg = __('emergency.dup_unknown', ['name' => optional($dup->patient)->name, 'time' => $dup->created_at->format('H:i'),
                    'file' => optional(optional($dup->patient)->patientDetails)->file_number ?: '-']);
                if ($json) {
                    return response()->json(['success' => false, 'duplicate' => true, 'msg' => $msg, 'url' => action([\App\Http\Controllers\VisitController::class, 'show'], [$dup->id])]);
                }

                return redirect()->back()->withInput()->with('em_dup', ['msg' => $msg, 'url' => action([\App\Http\Controllers\VisitController::class, 'show'], [$dup->id])])
                    ->with('status', ['success' => false, 'msg' => $msg]);
            }
        }
        try {
            $visit = ClinicEmergency::register($business_id, [
                'unknown' => $request->input('who') === 'unknown',
                'contact_id' => $request->input('contact_id'),
                'sex' => $request->input('sex'), 'age' => $request->input('age'), 'description' => $request->input('description'),
                'triage_level' => $request->input('triage_level'), 'complaint' => $request->input('complaint'),
                'arrival_mode' => $request->input('arrival_mode'), 'doctor_id' => $request->input('doctor_id'),
            ] + $request->only(Visit::VITALS), auth()->id());
        } catch (AdmissionBillException $e) {
            if ($json) {
                return response()->json(['success' => false, 'msg' => $e->getMessage()], 422);
            }

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Exception $e) {
            \Log::emergency('Emergency register File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            if ($json) {
                return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong')], 500);
            }

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
        $file = optional(optional($visit->patient)->patientDetails)->file_number;
        $msg = __('emergency.saved', ['colour' => ClinicEmergency::label($visit->triage_level), 'file' => $file ?: '-']);
        if ($json) {
            return response()->json(['success' => true, 'msg' => $msg, 'visit_id' => $visit->id,
                'board' => action([self::class, 'index']), 'visit' => action([\App\Http\Controllers\VisitController::class, 'show'], [$visit->id])]);
        }

        return redirect()->action([self::class, 'index'])->with('status', ['success' => true, 'msg' => $msg]);
    }

    /** POST clinic/emergency/{visit}/triage: triage_level (a nurse re-assesses). */
    public function retriage(Request $request, $id)
    {
        $business_id = $this->guard();
        $visit = Visit::forBusiness($business_id)->where('type', 'emergency')->findOrFail($id);
        $level = (int) $request->input('triage_level');
        if (! in_array($level, ClinicEmergency::LEVELS, true)) {
            return redirect()->back()->with('status', ['success' => false, 'msg' => __('emergency.err_triage')]);
        }
        $visit->triage_level = $level;
        $visit->triage_at = now();
        $visit->triage_by = auth()->id();
        $visit->save();

        return redirect()->back()->with('status', ['success' => true, 'msg' => __('emergency.retriaged', ['colour' => ClinicEmergency::label($level)])]);
    }
}
