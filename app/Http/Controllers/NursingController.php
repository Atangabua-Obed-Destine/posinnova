<?php

namespace App\Http\Controllers;

use App\Admission;
use App\MedicationAdministration;
use App\NursingNote;
use App\NursingVital;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;

/**
 * Nursing (hospital module): bedside vitals charting and nursing/shift notes for
 * an admitted patient (the medicine chart: MedicineChartController).
 * All actions are scoped to one admission and gated by the relevant
 * nursing.* permission.
 */
class NursingController extends Controller
{
    protected $commonUtil;

    protected $moduleUtil;

    public function __construct(Util $commonUtil, ModuleUtil $moduleUtil)
    {
        $this->commonUtil = $commonUtil;
        $this->moduleUtil = $moduleUtil;
    }

    private function checkHospitalEnabled()
    {
        $enabled_modules = request()->session()->get('business.enabled_modules', []);
        if (! is_array($enabled_modules) || ! in_array('hospital', $enabled_modules)) {
            abort(404);
        }
        //PosInnova: section switched off in Clinic settings
        if (! \App\Utils\ClinicSettings::sectionOn(request()->session()->get('user.business_id'), 'wards')) {
            abort(404);
        }
    }

    private function admissionOrFail($admission_id)
    {
        $business_id = request()->session()->get('user.business_id');

        return Admission::forBusiness($business_id)->findOrFail($admission_id);
    }

    /* ---------------- Vitals ---------------- */

    public function storeVitals(Request $request, $admission_id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('nursing.chart_vitals')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $admission = $this->admissionOrFail($admission_id);

            // PosInnova (safety step 1): observed while admitted, at a time that has come, with values that can be true
            $C = \App\Utils\ClinicalChecks::class;
            $refused = $C::pastDateRefusal($request->input('observed_at'), __('checks.the_observation_time'), $admission->admission_date, __('checks.the_admission_lower'))
                ?: $C::vitalsRefusal([
                    'temperature' => $request->input('temperature'), 'pulse' => $request->input('pulse'),
                    'resp_rate' => $request->input('respiratory_rate'), 'bp_systolic' => $request->input('bp_systolic'),
                    'bp_diastolic' => $request->input('bp_diastolic'), 'spo2' => $request->input('spo2'),
                    'weight' => $request->input('weight'),
                ])
                ?: $C::rangeRefusal($request->input('pain_score'), 0, 10, __('lang_v1.pain_score'), true);
            // PosInnova: the coma score (App\Utils\ComaScore)
            $coma = \App\Utils\ComaScore::read($request->all(), $coma_err);
            $refused = $refused ?: $coma_err;
            if ($refused) {
                return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$admission_id])
                    ->withInput()->with('status', ['success' => false, 'msg' => $refused])->with('open_tab', 'adm_vitals');
            }

            $vital = NursingVital::create([
                'business_id' => $admission->business_id,
                'admission_id' => $admission->id,
                'contact_id' => $admission->contact_id,
                'observed_at' => $request->filled('observed_at') ? $request->input('observed_at') : now(),
                'temperature' => $request->filled('temperature') ? $request->input('temperature') : null,
                'pulse' => $request->input('pulse') ?: null,
                'respiratory_rate' => $request->input('respiratory_rate') ?: null,
                'bp_systolic' => $request->input('bp_systolic') ?: null,
                'bp_diastolic' => $request->input('bp_diastolic') ?: null,
                'spo2' => $request->input('spo2') ?: null,
                'pain_score' => $request->input('pain_score') !== null && $request->input('pain_score') !== '' ? $request->input('pain_score') : null,
                'weight' => $request->filled('weight') ? $request->input('weight') : null,
                'blood_sugar' => $request->input('blood_sugar') ?: null,
                'notes' => $request->input('notes') ?: null,
                'recorded_by' => $request->session()->get('user.id'),
            ]);

            $output = ['success' => true, 'msg' => rtrim(__('lang_v1.vitals_recorded_success'), '. ').'.'];
            // PosInnova: dangerous for the patient's age, or falling since the reading before: the nurse calls the doctor
            $age = \App\Utils\VisitChecks::ageOf($admission->contact_id);
            $prev = NursingVital::where('admission_id', $admission->id)->where('id', '!=', $vital->id)->where('observed_at', '<=', $vital->observed_at)
                ->orderByDesc('observed_at')->orderByDesc('id')->first();
            $worry = array_merge(array_values(\App\Utils\VisitChecks::signs($vital, $age)), $prev ? \App\Utils\VisitChecks::falls($vital, $prev, $age) : []);
            if ($worry) {
                $output = ['success' => false, 'msg' => $output['msg'].' '.__('vchecks.tell_now', ['what' => implode(' · ', $worry)])];
            }
            if ($coma) {
                $reading = \App\Utils\ComaScore::record($admission->business_id, $admission->contact_id, $coma,
                    ['admission_id' => $admission->id, 'visit_id' => $admission->visit_id, 'nursing_vital_id' => $vital->id], $request->session()->get('user.id'), $vital->observed_at);
                if ($tell = \App\Utils\ComaScore::tellNow($reading)) {
                    $output = ['success' => false, 'msg' => $output['msg'].' '.$tell];
                }
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$admission_id])
            ->with('status', $output)
            ->with('open_tab', 'adm_vitals');
    }

    /* ---------------- Notes ---------------- */

    public function storeNote(Request $request, $admission_id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('nursing.add_notes')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate(['note' => 'required|string']);

        try {
            $admission = $this->admissionOrFail($admission_id);

            NursingNote::create([
                'business_id' => $admission->business_id,
                'admission_id' => $admission->id,
                'contact_id' => $admission->contact_id,
                'shift' => $request->input('shift') ?: null,
                'note_type' => $request->input('note_type') ?: 'general',
                'note' => $request->input('note'),
                'noted_at' => $request->filled('noted_at') ? $request->input('noted_at') : now(),
                'recorded_by' => $request->session()->get('user.id'),
            ]);

            $output = ['success' => true, 'msg' => __('lang_v1.nursing_note_added_success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$admission_id])
            ->with('status', $output)
            ->with('open_tab', 'adm_notes');
    }

    /* ---------------- Data assembly (used by AdmissionController::show) ---------------- */

    /**
     * Assemble all nursing data + derived KPIs/series for an admission, so the
     * admission view can render the vitals chart and notes in one pass.
     */
    public static function nursingData(Admission $admission)
    {
        $vitals = NursingVital::where('admission_id', $admission->id)
            ->orderBy('observed_at')
            ->get();

        $notes = NursingNote::where('admission_id', $admission->id)
            ->with('recordedBy')
            ->orderBy('noted_at', 'desc')
            ->get();

        // PosInnova: the chart's ranges follow the patient's age (App\Utils\VisitChecks)
        $age = \App\Utils\VisitChecks::ageOf($admission->contact_id);
        $vitals->each(fn ($v) => $v->ageYears = $age);
        $n = \App\Utils\VisitChecks::normal($age);
        $child = $age !== null && $age < 12;
        $bands = ['pulse' => $child ? $n['pulse'] : [60, 100], 'bp_systolic' => $child ? [$n['sbp'][0], $n['sbp'][0] + 40] : [90, 130]];

        //Latest vitals + KPI snapshot.
        $latest = $vitals->last();

        //Trend series for the SVG sparklines (chronological numeric arrays).
        $series = [
            'temperature' => $vitals->map(fn ($v) => ['t' => $v->observed_at->format('d/m H:i'), 'y' => $v->temperature !== null ? (float) $v->temperature : null]),
            'pulse' => $vitals->map(fn ($v) => ['t' => $v->observed_at->format('d/m H:i'), 'y' => $v->pulse]),
            'spo2' => $vitals->map(fn ($v) => ['t' => $v->observed_at->format('d/m H:i'), 'y' => $v->spo2]),
            'bp_systolic' => $vitals->map(fn ($v) => ['t' => $v->observed_at->format('d/m H:i'), 'y' => $v->bp_systolic]),
        ];

        return [
            'vitals' => $vitals,
            'notes' => $notes,
            'latest_vital' => $latest,
            'vital_series' => $series,
            'bands' => $bands,
            'age' => $age,
            'coma' => \App\Utils\ComaScore::forStay($admission),
            'kpis' => [
                'meds_given_today' => MedicationAdministration::valid()->where('admission_id', $admission->id)->where('status', 'given')->whereDate('administered_at', today())->count(),
                'vitals_today' => $vitals->filter(fn ($v) => $v->observed_at->isToday())->count(),
                'abnormal_latest' => $latest ? $latest->is_abnormal : false,
                'notes_count' => $notes->count(),
            ],
        ];
    }
}
