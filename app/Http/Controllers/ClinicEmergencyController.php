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
        $visits = ClinicQueue::onWaitingDay(Visit::forBusiness($business_id)->where('type', 'emergency'))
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
        // PosInnova: the coma score at the door (App\Utils\ComaScore), checked before anything is written
        $coma = \App\Utils\ComaScore::read($request->all(), $coma_err);
        if ($coma_err) {
            if ($json) {
                return response()->json(['success' => false, 'msg' => $coma_err], 422);
            }

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $coma_err]);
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
        $reading = null;
        if ($coma) {
            $reading = \App\Utils\ComaScore::record($business_id, $visit->contact_id, $coma, ['visit_id' => $visit->id], auth()->id());
            if (! $visit->vitals_taken_at) {
                $visit->forceFill(['vitals_taken_by' => auth()->id(), 'vitals_taken_at' => now()])->save();
            }
        }
        // PosInnova: the signs taken at the door are the first check; the next is due by the triage colour (App\Utils\VisitChecks)
        $tell = null;
        if (\App\Utils\VisitChecks::ready()) {
            rescue(function () use ($visit, $reading, &$tell) {
                $values = $visit->only(Visit::VITALS);
                if (array_filter($values) || $reading) {
                    $check = \App\Utils\VisitChecks::record($visit, $values, $visit->vitals_note, optional($reading)->id, auth()->id(), $visit->vitals_taken_at);
                    $tell = \App\Utils\VisitChecks::tellNow($check, \App\Utils\VisitChecks::age(optional(optional($visit->patient)->patientDetails)->date_of_birth));
                }
                $visit->forceFill(['check_every_min' => \App\Utils\VisitChecks::usualFor($visit->triage_level)])->save();
            });
        }
        // PosInnova: an accident or violence: its line in the register is there, the rest is written later
        rescue(fn () => \App\Utils\InjuryCases::fromEmergency($visit, $request->input('injury_cause'), auth()->id()));
        $file = optional(optional($visit->patient)->patientDetails)->file_number;
        $msg = __('emergency.saved', ['colour' => ClinicEmergency::label($visit->triage_level), 'file' => $file ?: '-']).($tell ? ' '.$tell : '');
        if ($json) {
            return response()->json(['success' => true, 'msg' => $msg, 'visit_id' => $visit->id,
                'board' => action([self::class, 'index']), 'visit' => action([\App\Http\Controllers\VisitController::class, 'show'], [$visit->id])]);
        }

        return redirect()->action([self::class, 'index'])->with('status', ['success' => ! $tell, 'msg' => $msg]);
    }

    /**
     * POST clinic/emergency/{visit}/person: the nurse who registered the emergency puts right the sex, the age or the
     * description, or gives the real name when papers or the family are found. Only while the patient is not identified:
     * after that the file is corrected by reception, as any other.
     */
    public function person(Request $request, $id)
    {
        $business_id = $this->guard();
        $visit = Visit::forBusiness($business_id)->where('type', 'emergency')->with('patient')->findOrFail($id);
        $pd = \App\PatientDetail::where('business_id', $business_id)->where('contact_id', $visit->contact_id)->first();
        if (! $pd || ! $pd->is_unidentified || ! $visit->patient) {
            return redirect()->back()->with('status', ['success' => false, 'msg' => __('wardcare.person_not_now')]);
        }
        $sex = in_array($request->input('sex'), ['M', 'F'], true) ? $request->input('sex') : null;
        $age = is_numeric($request->input('age')) ? max(0, min(120, (int) $request->input('age'))) : null;
        $name = trim(preg_replace('/\s+/u', ' ', (string) $request->input('name')));
        \DB::transaction(function () use ($visit, $pd, $sex, $age, $name, $request) {
            $pd->sex = $sex;
            if ($age !== null && (! $pd->date_of_birth || \Carbon::parse($pd->date_of_birth)->age !== $age)) {
                $pd->date_of_birth = \Carbon::today()->subYears($age)->startOfYear()->toDateString();
                $pd->dob_estimated = 1;
            }
            $pd->unidentified_note = mb_substr(trim((string) $request->input('description')), 0, 250) ?: null;
            $c = $visit->patient;
            if (mb_strlen($name) >= 2) {
                $parts = explode(' ', $name, 2);
                $c->prefix = null;
                $c->middle_name = null;
                $c->first_name = mb_substr($parts[0], 0, 100);
                $c->last_name = isset($parts[1]) ? mb_substr($parts[1], 0, 100) : null;
                $c->name = mb_substr($name, 0, 190);
                $pd->is_unidentified = 0;
                $pd->identified_at = now();
            } else {
                $c->name = $c->first_name = ClinicEmergency::unknownName($sex, $age);
            }
            $phone = preg_replace('/[^0-9+ ]/', '', (string) $request->input('phone'));
            if (strlen(preg_replace('/\D/', '', $phone)) >= 8) {
                $c->mobile = mb_substr(trim($phone), 0, 30);
            }
            $c->save();
            $pd->save();
        });

        return redirect()->back()->with('status', ['success' => true, 'msg' => __('wardcare.person_saved')]);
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
        // PosInnova: the time to check again follows the colour, unless the nurse chose another (App\Utils\VisitChecks)
        if (\App\Utils\VisitChecks::ready() && (int) $visit->check_every_min === (int) \App\Utils\VisitChecks::usualFor($visit->triage_level)) {
            $visit->check_every_min = \App\Utils\VisitChecks::usualFor($level);
        }
        $visit->triage_level = $level;
        $visit->triage_at = now();
        $visit->triage_by = auth()->id();
        $visit->save();

        return redirect()->back()->with('status', ['success' => true, 'msg' => __('emergency.retriaged', ['colour' => ClinicEmergency::label($level)])]);
    }
}
