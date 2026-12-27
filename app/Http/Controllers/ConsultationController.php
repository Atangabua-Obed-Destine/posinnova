<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Consultation;
use App\ConsultationPrescription;
use App\Department;
use App\Visit;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;

/**
 * Consultations (hospital module). A doctor/nurse records vitals, complaint,
 * examination, diagnosis and writes a prescription within a visit.
 */
class ConsultationController extends Controller
{
    protected $commonUtil;

    protected $moduleUtil;

    /** PosInnova: shared-list tests the doctor said "we do it here" (App\Utils\SharedTests), by kind. */
    private $picksHere = ['lab' => [], 'imaging' => []];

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
    }

    public function create(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\VisitController::class, 'index']));
        }

        $visit = Visit::forBusiness($business_id)
            ->with(['patient.patientDetails', 'package'])
            ->findOrFail($request->input('visit_id'));

        //PosInnova clinic: pay-first gate and queue status.
        if ($blocked = $this->payGateResponse($visit)) {
            return $blocked;
        }
        // PosInnova: a consultation saved to go on later (e.g. while the lab works) is continued, not
        // started again: the doctor lands back in it, with the results that came in meanwhile.
        if (! $request->boolean('new')) {
            $draft = Consultation::forBusiness($business_id)->where('visit_id', $visit->id)->where('status', 'draft')->orderByDesc('id')->first();
            if ($draft && $this->mayContinue($draft)) {
                return redirect()->action([self::class, 'edit'], [$draft->id]);
            }
        }

        return $this->formView($visit, null);
    }

    /**
     * PosInnova: continue a consultation saved as a draft (the same form, filled in, with the lab and
     * imaging results of the tests asked for in it).
     */
    public function edit($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        $consultation = Consultation::forBusiness($business_id)->findOrFail($id);
        if ($consultation->status != 'draft' || ! $this->mayContinue($consultation)) {
            return redirect()->action([self::class, 'show'], [$consultation->id])
                ->with('status', ['success' => false, 'msg' => __('clinic.cons_not_editable')]);
        }
        $visit = Visit::forBusiness($business_id)->with(['patient.patientDetails', 'package'])->findOrFail($consultation->visit_id);

        return $this->formView($visit, $consultation);
    }

    /** The doctor who wrote it, or someone who sees every consultation. */
    private function mayContinue(Consultation $consultation)
    {
        return $consultation->consulted_by == auth()->id() || auth()->user()->can('consultation.view_all');
    }

    /**
     * The consultation form, empty (new) or filled in (continuing a draft).
     */
    private function formView($visit, $consultation, $correcting = false)
    {
        $business_id = $visit->business_id;
        // PosInnova: a patient checked in on an earlier day, seen without the system, recorded now
        $late = $correcting ? null : self::lateInfo($visit, $consultation);
        if (! $correcting && $visit->status == 'open' && $visit->queue_status == 'waiting') {
            $visit->queue_status = 'with_doctor';
            if (! $late) {
                $visit->called_at = now(); // (a late record leaves the waiting times as they were)
            }
            $visit->save();
        }
        //The consultation was billed at check-in (package or default fee).
        $fee_billed = $visit->billedAtCheckin();
        // PosInnova: the patient is in a bed: this is a ward round (no new fee, the vital signs of the ward)
        $stay = $correcting ? null : \App\Utils\WardCare::activeAdmission($business_id, $visit->contact_id);
        $on_chart = $stay ? \App\Utils\MedicineChart::current($stay) : collect(); // what the patient receives now
        $ward_vital = $stay ? \App\NursingVital::where('admission_id', $stay->id)->with('recordedBy')->orderByDesc('observed_at')->first() : null;
        $fluid_sum = $stay ? \App\Utils\FluidBalance::summary($stay) : null; // the last 24 hours in and out, the drips up
        if ($consultation && ! $correcting) {
            \App\Utils\WardCare::seenWithConsultation($consultation, auth()->id());
        }

        $departments = Department::forDropdown($business_id, true);
        // the fee proposed when nothing was billed at check-in: the visit's doctor's own (or this doctor's), else the clinic's
        // PosInnova: nor for a patient here for a procedure only: the doctor types his fee when he did consult too
        $default_fee = $stay || $visit->procedureOnly() ? 0 : \App\Utils\ClinicFees::price($business_id, $visit->doctor_id ?: auth()->id());

        //Lab tests available to request from within the consultation (Phase 4).
        $lab_tests = auth()->user()->can('lab_request.create')
            ? \App\LabTest::forBusiness($business_id)->active()->orderBy('name')->get()
            : collect();

        //Imaging studies available to request from within the consultation (Phase 5).
        $imaging_catalogue = auth()->user()->can('imaging_request.create')
            ? \App\ImagingCatalogue::forBusiness($business_id)->active()->orderBy('name')->get()
            : collect();
        if ($correcting) {
            // a correction asks for no new test (those are requested from the consultation's page)
            $lab_tests = collect();
            $imaging_catalogue = collect();
        }

        //PosInnova: the patient's history beside the form - last consultations and lab results.
        $history = Consultation::forBusiness($business_id)->where('contact_id', $visit->contact_id)
            // (what was written earlier in this same visit too: each day of a stay reads the day before)
            ->when($consultation, fn ($q) => $q->where('id', '!=', $consultation->id))->where('status', 'final')
            ->with(['consultedBy', 'prescriptions.product', 'prescriptions.variation', 'exam'])
            ->orderByDesc('created_at')->limit(5)->get();
        $history_labs = \App\LabRequest::forBusiness($business_id)->where('contact_id', $visit->contact_id)
            ->whereIn('status', ['resulted', 'validated'])->with('lines')
            ->orderByDesc('requested_at')->limit(3)->get();

        // PosInnova: the lists doctors pick from (specialty, complaint, findings, diagnosis, dosage...)
        // (the ready-made entries in the doctor's language: App\Utils\ClinicOptions::forReader)
        $doctor_lists = \App\Utils\ClinicOptions::forReader($business_id);

        // continuing: the prescription lines as they are, and what the lab / imaging sent back
        $rx_rows = $consultation ? $this->rxRowsForForm($consultation, $visit) : [];
        [$lab_requests, $imaging_requests] = $consultation ? $this->requestsOf($consultation) : [collect(), collect()];

        // PosInnova: the examination forms (ENT, eye...) - opened by the specialty or picked - and the one filled in so far
        $exam_templates = \App\Utils\ClinicExamTemplates::forConsultation($business_id);
        $exam = $consultation ? \App\ConsultationExam::where('consultation_id', $consultation->id)->first() : null;
        // photos / videos taken before the consultation is first saved wait under this token
        // a new consultation starts as the consulting doctor's kind: his specialty, else general
        $default_type = 'general';
        $default_specialty = null;
        if (! $consultation) {
            $consulting = \App\Utils\ClinicQueue::isDoctor(auth()->user(), $business_id) ? auth()->id() : ($visit->doctor_id ?: auth()->id());
            $default_specialty = \App\Utils\ClinicDoctors::specialty($consulting);
            $default_type = $default_specialty ? 'specialist' : 'general';
        }
        $attach_token = $consultation ? null : (preg_match('/^[A-Za-z0-9]{32}$/', (string) old('attach_token')) ? old('attach_token') : \Illuminate\Support\Str::random(32));

        // PosInnova hospital step 3: the ICD-10 codes so far (or those sent back after a refused save) and the allergies
        $dx_rows = $consultation ? \App\Utils\ClinicIcd10::forConsultation($consultation->id) : [];
        if (is_array(old('dx'))) {
            $dx_rows = [];
            foreach (old('dx') as $d) {
                if (is_array($d) && ($icd = \App\Utils\ClinicIcd10::find($business_id, strtoupper((string) ($d['code'] ?? ''))))) {
                    $dx_rows[] = ['code' => $icd->code, 'title' => \App\Utils\ClinicIcd10::title($icd), 'certainty' => ($d['certainty'] ?? '') === 'suspected' ? 'suspected' : 'confirmed',
                        'new' => isset($d['new']) && $d['new'] !== '' ? (int) $d['new'] : null, 'mape' => $icd->mape,
                        'immediate' => $icd->mape ? (bool) (\App\Utils\ClinicIcd10::MAPE[$icd->mape] ?? false) : false,
                        'mape_label' => $icd->mape ? __('phealth.mape_'.$icd->mape) : null];
                }
            }
        }
        $allergy = \App\Utils\ClinicAllergies::summary(\App\PatientDetail::where('contact_id', $visit->contact_id)->first());
        $allergy_rules = \App\Utils\ClinicAllergies::rulesFromText($allergy['text']);

        return view('consultation.create')
            ->with(compact('visit', 'departments', 'default_fee', 'lab_tests', 'imaging_catalogue', 'fee_billed', 'history', 'history_labs',
                'consultation', 'doctor_lists', 'rx_rows', 'lab_requests', 'imaging_requests', 'exam_templates', 'exam', 'attach_token', 'correcting',
                'default_type', 'default_specialty', 'dx_rows', 'allergy', 'allergy_rules', 'late', 'stay', 'ward_vital', 'on_chart', 'fluid_sum'));
    }

    /**
     * PosInnova: a visit from an earlier day being recorded now: the day, the time to propose as "seen at" (the
     * consultation's own when continuing a draft, else when the patient was called in or checked in), and whether
     * that month's health report was already confirmed. Null for a visit of today.
     */
    public static function lateInfo($visit, $consultation = null): ?array
    {
        $day = \Carbon\Carbon::parse($visit->visit_date ?: $visit->checked_in_at ?: $visit->created_at)->toDateString();
        if ($day >= now()->toDateString()) {
            return null;
        }
        // PosInnova: not late: a round of a patient in a bed (it was dated to the day of admission), or an emergency brought
        // in before midnight and seen after
        if ($visit->status === 'admitted' || \App\Utils\WardCare::activeAdmission($visit->business_id, $visit->contact_id)
            || ($visit->type === 'emergency' && $visit->checked_in_at && \Carbon\Carbon::parse($visit->checked_in_at)->gte(now()->subHours(12)))) {
            return null;
        }
        $at = $consultation && $consultation->consulted_at && $consultation->consulted_at->toDateString() < now()->toDateString() ? $consultation->consulted_at
            : ($visit->called_at && \Carbon\Carbon::parse($visit->called_at)->toDateString() === $day ? \Carbon\Carbon::parse($visit->called_at)
            : ($visit->checked_in_at ? \Carbon\Carbon::parse($visit->checked_in_at) : \Carbon\Carbon::parse($day.' 10:00:00')));
        $period = substr($day, 0, 7);
        $confirmed = \Illuminate\Support\Facades\Schema::hasTable('health_indicator_confirmations')
            && \Illuminate\Support\Facades\DB::table('health_indicator_confirmations')->where('business_id', $visit->business_id)->where('period', $period)->exists();

        return ['day' => $day, 'at' => $at, 'min' => $day.'T00:00', 'max' => now()->format('Y-m-d\TH:i'), 'confirmed' => $confirmed,
            'month' => \Carbon\Carbon::parse($day)->locale(app()->getLocale())->isoFormat('MMMM YYYY')];
    }

    /** The "seen at" typed for a late record, kept between the start of the visit's day and now; null when not late. */
    private function seenAt(Request $request, $visit): ?\Carbon\Carbon
    {
        $late = self::lateInfo($visit);
        if (! $late || ! $request->filled('seen_at')) {
            return null;
        }
        try {
            $at = \Carbon\Carbon::parse(str_replace('T', ' ', (string) $request->input('seen_at')));
        } catch (\Exception $e) {
            return null;
        }
        $min = \Carbon\Carbon::parse($late['day'])->startOfDay();
        if ($at->lt($min)) {
            $at = $min;
        }

        return $at->gt(now()) ? now() : $at;
    }

    /**
     * PosInnova: who may correct a FINISHED consultation: the doctor who wrote it (or someone who sees
     * every consultation), allowed to consult and to finish. See App\Utils\ConsultationCorrections.
     */
    private function mayCorrect(Consultation $consultation)
    {
        $u = auth()->user();

        return $consultation->status == 'final' && $u->can('consultation.create') && $u->can('consultation.finalize') && $this->mayContinue($consultation);
    }

    /** The form of a finished consultation, to correct it (the reason is asked before saving). */
    public function correct($id)
    {
        $this->checkHospitalEnabled();
        $business_id = request()->session()->get('user.business_id');
        $consultation = Consultation::forBusiness($business_id)->findOrFail($id);
        if ($consultation->status == 'draft' && $this->mayContinue($consultation) && auth()->user()->can('consultation.create')) {
            return redirect()->action([self::class, 'edit'], [$consultation->id]); // not finished yet: simply continued
        }
        if (! $this->mayCorrect($consultation)) {
            return redirect()->action([self::class, 'show'], [$consultation->id])
                ->with('status', ['success' => false, 'msg' => __('clinic.corr_not_allowed')]);
        }
        $visit = Visit::forBusiness($business_id)->with(['patient.patientDetails', 'package'])->findOrFail($consultation->visit_id);

        return $this->formView($visit, $consultation, true);
    }

    /**
     * Saves a correction: the notes, vitals, examination form and the prescription lines not yet
     * given take what was sent; the consultation as it was is kept with the reason, who and when.
     * The fee, the status and the tests already asked for are not touched. Nothing changed: nothing recorded.
     */
    public function saveCorrection(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        $request->validate(['consultation_type' => 'required|in:general,specialist']);
        $business_id = $request->session()->get('user.business_id');
        $consultation = Consultation::forBusiness($business_id)->findOrFail($id);
        $show = redirect()->action([self::class, 'show'], [$consultation->id]);
        if (! $this->mayCorrect($consultation)) {
            return $show->with('status', ['success' => false, 'msg' => __('clinic.corr_not_allowed')]);
        }
        $reason = trim(str_replace(["\r\n", "\r"], "\n", (string) $request->input('correction_reason')));
        if (mb_strlen($reason) < 3) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('clinic.corr_reason_required')]);
        }
        if ($refused = $this->vitalsRefused($request)) {
            return $refused;
        }

        try {
            $visit = Visit::forBusiness($business_id)->findOrFail($consultation->visit_id);

            DB::beginTransaction();
            $consultation = Consultation::where('id', $consultation->id)->lockForUpdate()->first();
            if ($consultation->status != 'final') {
                DB::rollBack();

                return $show->with('status', ['success' => false, 'msg' => __('clinic.corr_not_allowed')]);
            }
            $before = \App\Utils\ConsultationCorrections::snapshot($consultation);

            $fields = $this->consultationFields($request, $visit);
            unset($fields['consultation_fee']); // billed when it was finished: a correction never changes money
            $consultation->fill($fields)->save();
            if ($request->filled('rx_present') && auth()->user()->can('consultation.prescribe')) {
                $this->savePrescriptions($request, $consultation, true);
            }
            if ($request->has('dx_present')) {
                \App\Utils\ClinicIcd10::saveFor($consultation, $request->input('dx'), auth()->id());
            }
            // drawings replaced keep their files: the earlier version still shows them
            ConsultationExamController::save($consultation, $request->input('exam'), auth()->id(), true);
            $this->saveComa($request, $consultation);

            $changed = \App\Utils\ConsultationCorrections::diff($before, \App\Utils\ConsultationCorrections::snapshot($consultation));
            if (empty($changed)) {
                DB::rollBack();

                return $show->with('status', ['success' => false, 'msg' => __('clinic.corr_nothing')]);
            }
            \App\ConsultationCorrection::create([
                'business_id' => $business_id,
                'consultation_id' => $consultation->id,
                'corrected_by' => auth()->id(),
                'reason' => mb_substr($reason, 0, 2000),
                'changed' => $changed,
                'before' => $before,
            ]);
            DB::commit();

            return $show->with('status', ['success' => true, 'msg' => __('clinic.corr_saved')]);
        } catch (\App\Utils\ClinicAllergyException $e) {
            DB::rollBack();

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /** A consultation's corrections, for whoever may read the consultation. */
    private function readableConsultation($id)
    {
        $this->checkHospitalEnabled();
        $u = auth()->user();
        if (! $u->can('consultation.view_own') && ! $u->can('consultation.view_all')) {
            abort(403, 'Unauthorized action.');
        }
        $consultation = Consultation::forBusiness(request()->session()->get('user.business_id'))
            ->with(['visit', 'patient.patientDetails', 'consultedBy'])->findOrFail($id);
        if (! $u->can('consultation.view_all') && $consultation->consulted_by != $u->id) {
            abort(403, 'Unauthorized action.');
        }

        return $consultation;
    }

    /**
     * PosInnova: one correction: what was changed (before / after) and the consultation as it was before it.
     */
    public function correction($id, $correction_id)
    {
        $consultation = $this->readableConsultation($id);
        $all = \App\Utils\ConsultationCorrections::of($consultation->id);
        $correction = $all->firstWhere('id', (int) $correction_id);
        abort_unless($correction, 404);
        // what it became: the picture kept by the next correction, or the consultation as it is now
        $next = $all->first(fn ($x) => $x->id > $correction->id);
        $after = $next ? $next->before : \App\Utils\ConsultationCorrections::snapshot($consultation);

        return view('consultation.correction')->with(['consultation' => $consultation, 'correction' => $correction, 'before' => $correction->before,
            'after' => $after, 'exam_before' => $correction->examBefore(), 'total' => $all->count()]);
    }

    /** What was drawn on a picture of the examination form, as it was before a correction. */
    public function correctionDrawing($correction_id, $block)
    {
        $correction = \App\ConsultationCorrection::where('business_id', request()->session()->get('user.business_id'))->findOrFail($correction_id);
        $this->readableConsultation($correction->consultation_id);
        $exam = $correction->examBefore();
        $f = $exam ? $exam->drawing($block) : null;
        abort_unless($f, 404);

        return response()->file(\App\ConsultationExam::drawingDir().DIRECTORY_SEPARATOR.$f, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** Lab and imaging requests made from a consultation, with results and files. */
    private function requestsOf(Consultation $consultation)
    {
        $lab = \App\LabRequest::forBusiness($consultation->business_id)->where('consultation_id', $consultation->id)
            ->with(['lines', 'attachments.uploadedBy'])->orderBy('id')->get();
        $img = \App\ImagingRequest::forBusiness($consultation->business_id)->where('consultation_id', $consultation->id)
            ->with(['attachments.uploadedBy'])->orderBy('id')->get();

        return [$lab, $img];
    }

    /**
     * PosInnova: the results panel alone, to refresh it while the doctor waits for the lab.
     */
    public function results($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.view_own') && ! auth()->user()->can('consultation.view_all') && ! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }
        $consultation = Consultation::forBusiness(request()->session()->get('user.business_id'))->findOrFail($id);
        if (! auth()->user()->can('consultation.view_all') && $consultation->consulted_by != auth()->id()) {
            abort(403, 'Unauthorized action.');
        }
        [$lab_requests, $imaging_requests] = $this->requestsOf($consultation);

        return view('consultation.partials.results', compact('lab_requests', 'imaging_requests'));
    }

    /**
     * Prescription lines of a draft, for the form: values, availability, and whether they can still be
     * changed (a line already given, or closed by the dispensary, stays as it is).
     */
    private function rxRowsForForm(Consultation $consultation, $visit)
    {
        $rxs = \App\Utils\Dispensing::attach(ConsultationPrescription::where('consultation_id', $consultation->id)
            ->with(['product', 'variation'])->orderBy('id')->get());
        $avail = \App\Utils\DrugAvailability::forVariations($consultation->business_id, $rxs->pluck('variation_id')->filter()->all(), $visit->location_id);
        $units = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->whereIn('v.id', $rxs->pluck('variation_id')->filter()->all())->pluck('u.short_name', 'v.id');

        return $rxs->map(function ($rx) use ($avail, $units) {
            $row = [
                'id' => $rx->id,
                'variation_id' => $rx->variation_id,
                'free_text' => $rx->isFreeText(),
                'name' => $rx->displayName(),
                'strength' => $rx->strength, 'route' => $rx->route,
                'dosage' => $rx->dosage, 'frequency' => $rx->frequency, 'duration' => $rx->duration,
                'quantity' => (float) $rx->quantity, 'notes' => $rx->notes,
                'outside' => $rx->closeReasonKey() == 'prescribed_outside',
                'locked' => $this->rxLocked($rx),
                'state' => $rx->dispense_state,
                'state_label' => __('clinic.rx_state_'.$rx->dispense_state).' · '.__('clinic.rx_given_of', ['given' => $rx->given_qty + 0, 'qty' => $rx->quantity + 0]),
                'unit' => $units[$rx->variation_id] ?? null,
                'can_give' => true,
                'allergy_reason' => $rx->allergy_reason,
            ];

            return array_merge($row, $avail[$rx->variation_id] ?? []);
        })->values()->all();
    }

    /** A line the doctor can no longer change: something was given, or the dispensary closed it. */
    private function rxLocked(ConsultationPrescription $rx)
    {
        return $rx->given_qty > 0 || ($rx->closed_at && ! in_array($rx->closeReasonKey(), ['prescribed_outside', 'not_stocked']));
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'visit_id' => 'required',
            'consultation_type' => 'required|in:general,specialist',
        ]);

        try {
            $business_id = $request->session()->get('user.business_id');

            $visit = Visit::forBusiness($business_id)->findOrFail($request->input('visit_id'));

            if ($blocked = $this->payGateResponse($visit)) {
                return $blocked;
            }

            $is_final = $request->input('action') === 'final';
            if ($is_final && ! auth()->user()->can('consultation.finalize')) {
                $is_final = false;
            }
            if ($is_final && ($need = $this->codesMissing($request, $business_id))) {
                return $need;
            }
            if ($refused = $this->vitalsRefused($request)) {
                return $refused;
            }
            [$outside_refused, $outside] = $this->readOutside($request, $business_id, $visit->contact_id);
            if ($outside_refused) {
                return $outside_refused;
            }
            [$proc_refused, $proc_plan] = $this->readProcedures($request, $business_id);
            if ($proc_refused) {
                return $proc_refused;
            }
            // PosInnova: "this patient needs an operation" (App\Utils\SurgeryPlan)
            [$op_refused, $op] = \App\Utils\SurgeryPlan::readForm($business_id, $request->input('op'));
            if ($op_refused) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $op_refused]);
            }
            if ($refused = $this->bookedUnsaid($request, $visit, $is_final)) {
                return $refused;
            }
            if ($changed = $this->visitChanged($request, $visit)) {
                return $changed;
            }
            [$fee_refused, $fee_plan] = $this->readFee($request, $visit);
            if ($fee_refused) {
                return $fee_refused;
            }

            DB::beginTransaction();
            $visit = $this->lockVisit($request, $visit);
            $this->saveFee($fee_plan, $visit);

            $ref_count = $this->commonUtil->setAndGetReferenceCount('consultation', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('consultation', $ref_count, $business_id, 'CONS-');

            $seen = $this->seenAt($request, $visit);
            $consultation = Consultation::create(array_merge([
                'business_id' => $business_id,
                'visit_id' => $visit->id,
                'contact_id' => $visit->contact_id,
                'consulted_by' => $request->session()->get('user.id'),
                'location_id' => $visit->location_id,
                'ref_no' => $ref_no,
                'status' => $is_final ? 'final' : 'draft',
                'consulted_at' => $seen ?? now(),
            ], $this->consultationFields($request, $visit)));

            $this->savePrescriptions($request, $consultation);
            \App\Utils\ClinicIcd10::saveFor($consultation, $request->input('dx'), auth()->id());
            \App\Utils\SharedTests::markAsked((int) $business_id, $this->picksHere, auth()->id());
            $this->saveLabRequest($request, $consultation, $visit);
            $this->saveImagingRequests($request, $consultation, $visit);
            $this->saveProcedures($proc_plan, $consultation, $visit, $request, $is_final, $seen);
            $this->saveOutside($request, $consultation, $visit, $outside);
            \App\Utils\SurgeryPlan::saveForm($consultation, $op, (int) auth()->id());
            // PosInnova: the examination form (ENT, eye...) and the photos / videos taken meanwhile
            ConsultationExamController::save($consultation, $request->input('exam'), auth()->id());
            $this->saveComa($request, $consultation);
            ClinicAttachmentController::claimDraft($request->input('attach_token'), $consultation);

            //Bill the consultation fee to the patient (only once it is final).
            if ($is_final) {
                $this->chargeConsultationFee($consultation, $visit);
                $this->markSeen($visit, $seen);
            }
            \App\EdutrustPay\Indicators\Workflow::forget($business_id, $consultation->consulted_at->format('Y-m'));

            DB::commit();
            \App\Utils\MedicineChart::syncPatient($business_id, $consultation->contact_id);

            $output = [
                'success' => true,
                'msg' => $is_final ? __('lang_v1.consultation_finalized_success') : __('lang_v1.consultation_saved_draft'),
            ];

            return redirect()
                ->action([\App\Http\Controllers\ConsultationController::class, 'show'], [$consultation->id])
                ->with('status', $output);
        } catch (\App\Utils\ClinicAllergyException|\App\Utils\TheatreException|\DomainException $e) {
            DB::rollBack();

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ]);
        }
    }

    /**
     * PosInnova: save a consultation being continued (still a draft): the notes, the prescription
     * (lines changed, added or removed, except lines already given), more lab / imaging requests,
     * and finish it when asked.
     */
    public function update(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }
        $request->validate(['consultation_type' => 'required|in:general,specialist']);
        $business_id = $request->session()->get('user.business_id');
        $consultation = Consultation::forBusiness($business_id)->findOrFail($id);
        if ($consultation->status != 'draft' || ! $this->mayContinue($consultation)) {
            return redirect()->action([self::class, 'show'], [$consultation->id])
                ->with('status', ['success' => false, 'msg' => __('clinic.cons_not_editable')]);
        }

        try {
            $visit = Visit::forBusiness($business_id)->findOrFail($consultation->visit_id);
            $is_final = $request->input('action') === 'final' && auth()->user()->can('consultation.finalize');
            if ($is_final && ($need = $this->codesMissing($request, $business_id))) {
                return $need;
            }
            if ($refused = $this->vitalsRefused($request)) {
                return $refused;
            }
            [$outside_refused, $outside] = $this->readOutside($request, $business_id, $consultation->contact_id, $consultation->id);
            if ($outside_refused) {
                return $outside_refused;
            }
            [$proc_refused, $proc_plan] = $this->readProcedures($request, $business_id, $consultation->id);
            if ($proc_refused) {
                return $proc_refused;
            }
            [$op_refused, $op] = \App\Utils\SurgeryPlan::readForm($business_id, $request->input('op'));
            if ($op_refused) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $op_refused]);
            }
            if ($refused = $this->bookedUnsaid($request, $visit, $is_final)) {
                return $refused;
            }
            if ($changed = $this->visitChanged($request, $visit)) {
                return $changed;
            }
            [$fee_refused, $fee_plan] = $this->readFee($request, $visit);
            if ($fee_refused) {
                return $fee_refused;
            }

            DB::beginTransaction();
            $visit = $this->lockVisit($request, $visit);
            // re-read under lock: two saves at once must not both finish it
            $consultation = Consultation::where('id', $consultation->id)->lockForUpdate()->first();
            if ($consultation->status != 'draft') {
                DB::rollBack();

                return redirect()->action([self::class, 'show'], [$consultation->id])
                    ->with('status', ['success' => false, 'msg' => __('clinic.cons_not_editable')]);
            }
            $this->saveFee($fee_plan, $visit);
            $consultation->fill($this->consultationFields($request, $visit));
            if ($seen = $this->seenAt($request, $visit)) {
                $consultation->consulted_at = $seen;
            }
            if ($is_final) {
                $consultation->status = 'final';
            }
            $consultation->save();

            $this->savePrescriptions($request, $consultation, true);
            if ($request->has('dx_present')) {
                \App\Utils\ClinicIcd10::saveFor($consultation, $request->input('dx'), auth()->id());
            }
            \App\Utils\SharedTests::markAsked((int) $business_id, $this->picksHere, auth()->id());
            $this->saveLabRequest($request, $consultation, $visit);
            $this->saveImagingRequests($request, $consultation, $visit);
            $this->saveProcedures($proc_plan, $consultation, $visit, $request, $is_final, $seen);
            $this->saveOutside($request, $consultation, $visit, $outside);
            \App\Utils\SurgeryPlan::saveForm($consultation, $op, (int) auth()->id());
            ConsultationExamController::save($consultation, $request->input('exam'), auth()->id());
            $this->saveComa($request, $consultation);

            if ($is_final) {
                $this->chargeConsultationFee($consultation, $visit);
                $this->markSeen($visit, $seen);
            }
            \App\EdutrustPay\Indicators\Workflow::forget($business_id, $consultation->consulted_at->format('Y-m'));
            DB::commit();
            \App\Utils\MedicineChart::syncPatient($business_id, $consultation->contact_id);

            return redirect()->action([self::class, 'show'], [$consultation->id])->with('status', ['success' => true,
                'msg' => $is_final ? __('lang_v1.consultation_finalized_success') : __('lang_v1.consultation_saved_draft')]);
        } catch (\App\Utils\ClinicAllergyException|\App\Utils\TheatreException|\DomainException $e) {
            DB::rollBack();

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /**
     * PosInnova: Clinic settings › "a coded diagnosis (ICD-10) is needed to finish": back to the form when none was picked.
     */
    private function codesMissing(Request $request, $business_id)
    {
        if (! \App\Utils\ClinicSettings::get($business_id, 'icd_required')) {
            return null;
        }
        foreach ((array) $request->input('dx', []) as $d) {
            if (is_array($d) && \App\Utils\ClinicIcd10::find($business_id, strtoupper((string) ($d['code'] ?? '')))) {
                return null;
            }
        }

        return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('phealth.dx_required')]);
    }

    /** PosInnova (safety step 1): vital signs that cannot be true are refused (the same limits as triage). */
    /**
     * PosInnova: what is to be done in another facility (App\Utils\OutsideTests), checked before anything is
     * saved: [a redirect back with the reason, or null; the items].
     */
    private function readOutside(Request $request, $business_id, $contact_id, $consultation_id = null)
    {
        // PosInnova: tests and exams found in the whole shared list (App\Utils\SharedTests) join the form's own
        // ticks first: "done elsewhere" ones are then read below with the others, "done here" ones wait for a price
        $this->picksHere = ['lab' => [], 'imaging' => []];
        [$why, $here] = \App\Utils\SharedTests::resolvePicks($request, (int) $business_id, auth()->id());
        if ($why) {
            return [redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]), []];
        }
        $this->picksHere = $here;
        if (! \App\Utils\OutsideTests::available() || ! \App\Utils\OutsideTests::canRequest()) {
            return [null, []];
        }
        [$why, $items] = \App\Utils\OutsideTests::read((int) $business_id, $request, $contact_id, $consultation_id);

        return [$why ? redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]) : null, $items];
    }

    /**
     * PosInnova: the procedures done in the room (App\Utils\ClinicProcedures), checked before anything is saved:
     * [a redirect back with the reason, or null; the plan, or null].
     */
    private function readProcedures(Request $request, $business_id, $consultation_id = null)
    {
        // PosInnova: a price typed for one patient (App\Utils\PatientPrice), checked before anything is saved
        if ($why = \App\Utils\PatientPrice::check($request, $this->pricedItems($request, (int) $business_id))) {
            return [redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]), null];
        }
        if (! \App\Utils\ClinicProcedures::available() || ! \App\Utils\ClinicProcedures::canRecord()) {
            return [null, null];
        }
        [$why, $plan] = \App\Utils\ClinicProcedures::readForm($request, (int) $business_id, $consultation_id);

        return [$why ? redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]) : null, $plan];
    }

    /** What was ticked and is billed at a price: kind => [id => [name, the clinic's price]] (PatientPrice). */
    private function pricedItems(Request $request, int $business_id): array
    {
        $ids = fn ($k) => array_values(array_filter(array_map('intval', (array) $request->input($k, []))));
        $out = ['proc' => [], 'lab' => [], 'imaging' => []];
        if ($p = $ids('proc_ids')) {
            foreach (\App\ClinicProcedure::forBusiness($business_id)->where('is_active', 1)->whereIn('id', $p)->get() as $r) {
                $out['proc'][$r->id] = [\App\Utils\ClinicProcedures::displayName($r), (float) $r->fee];
            }
        }
        $lab = array_diff($ids('lab_test_ids'), $ids('lab_outside_ids'));
        if ($lab) {
            $pending = \App\Utils\SharedTests::available() ? \App\Utils\SharedTests::pendingIds($business_id, 'lab') : [];
            foreach (\App\LabTest::forBusiness($business_id)->active()->whereIn('id', $lab)->get() as $t) {
                if (! in_array((int) $t->id, $pending, true)) {
                    $out['lab'][$t->id] = [$t->name, (float) $t->fee];
                }
            }
        }
        $img = array_diff($ids('imaging_catalogue_ids'), $ids('imaging_outside_ids'));
        if ($img) {
            $pending = \App\Utils\SharedTests::available() ? \App\Utils\SharedTests::pendingIds($business_id, 'imaging') : [];
            foreach (\App\ImagingCatalogue::forBusiness($business_id)->active()->whereIn('id', $img)->get() as $t) {
                if (! in_array((int) $t->id, $pending, true)) {
                    $out['imaging'][$t->id] = [$t->name, (float) $t->fee];
                }
            }
        }

        return $out;
    }

    /** Records and bills the procedures ticked (one invoice each), and the findings of those recorded before. */
    private function saveProcedures($plan, Consultation $consultation, $visit, ?Request $request = null, bool $is_final = false, $at = null)
    {
        if ($plan) {
            // those asked at the front desk first: done, or not done after all (said when the consultation is finished)
            if ($request && $visit) {
                \App\Utils\ClinicProcedures::finishBooked($visit, $request, $consultation, (int) auth()->id(), $at, $is_final);
            }
            \App\Utils\ClinicProcedures::saveForm($plan, (int) $consultation->business_id, $consultation, $visit, (int) $consultation->contact_id,
                (int) auth()->id(), $visit->location_id ?? null, $at);
        }
    }

    /** Finishing a consultation says what became of each procedure asked at the front desk: a redirect back, or null. */
    private function bookedUnsaid(Request $request, $visit, bool $is_final)
    {
        if (! $is_final || ! $visit || ! \App\Utils\ClinicProcedures::available() || ! \App\Utils\ClinicProcedures::canRecord()) {
            return null;
        }
        $say = (array) $request->input('proc_booked', []);
        foreach (\App\Utils\ClinicProcedures::bookedOf($visit->id) as $p) {
            if (! in_array($say[$p->id] ?? '', ['done', 'not'], true)) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('procedures.err_say_booked', ['name' => \App\Utils\ClinicProcedures::displayName($p)])]);
            }
        }

        return null;
    }

    /**
     * PosInnova: what the front desk did while the doctor was writing: the check-in cancelled, or its fee taken off the
     * bill ("procedure only"). The form comes back with every word kept, says so, and now has the fee to type: a
     * consultation is never saved on a cancelled visit, nor free without anybody knowing. A redirect back, or null.
     */
    private function visitChanged(Request $request, $visit)
    {
        $no = fn ($msg) => redirect()->back()->withInput($request->except(['visit_reopen', 'fee_tx_shown']))->with('status', ['success' => false, 'msg' => $msg]);
        if ($visit->status === 'cancelled' && ! $request->boolean('visit_reopen')) {
            return $no(__('visitfee.was_cancelled', ['name' => e(optional(\App\User::find($visit->closed_by))->user_full_name ?: '—'), 'time' => optional($visit->closed_at)->format('H:i')]));
        }

        return $request->filled('fee_tx_shown') && ! $visit->billedAtCheckin() ? $no(__('visitfee.was_taken_off')) : null;
    }

    /** Inside the save's transaction: the visit read again under lock; one cancelled meanwhile is opened again. */
    private function lockVisit(Request $request, $visit)
    {
        $v = Visit::lockForUpdate()->findOrFail($visit->id);
        if (($v->status === 'cancelled' && ! $request->boolean('visit_reopen')) || ($request->filled('fee_tx_shown') && ! $v->billedAtCheckin())) {
            throw new \DomainException(__('visitfee.was_changed'));
        }
        if ($v->status === 'cancelled') {
            $v->status = 'open';
            $v->queue_status = 'with_doctor';
            $v->closed_by = $v->closed_at = null;
            $v->save();
            \App\ClinicAppointment::where('id', $v->appointment_id ?: 0)->where('status', 'confirmed')->whereNull('visit_id')->update(['status' => 'checked_in', 'visit_id' => $v->id]);
            $this->commonUtil->activityLog($v, 'checkin_reopened', null, ['ref_no' => $v->ref_no]);
        }

        return $v;
    }

    /**
     * PosInnova: the consultation fee billed at check-in, made free or changed for this patient in the form
     * (App\Utils\VisitFee), checked before anything is saved: [a redirect back, or null; {tx, new, reason}, or null].
     */
    private function readFee(Request $request, $visit)
    {
        $mode = $request->input('vf_mode');
        if (! $visit || ! in_array($mode, ['free', 'other'], true) || ! \App\Utils\VisitFee::ready()) {
            return [null, null];
        }
        $no = fn ($msg) => [redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $msg]), null];
        $b = \App\Utils\VisitFee::bills($visit)->firstWhere('kind', 'checkin');
        if (! $b) {
            return [null, null];   // changed or cancelled meanwhile: nothing left to change
        }
        if (! \App\Utils\VisitFee::mayChange()) {
            return $no(__('visitfee.err_perm'));
        }
        [$new, $why] = $mode === 'free' ? [0.0, null] : \App\Utils\VisitFee::readAmount($request->input('vf_amount'));
        $reason = trim((string) $request->input('vf_reason'));
        if ($why = $why ?: (mb_strlen($reason) < 3 ? __('visitfee.err_reason') : null)) {
            return $no($why);
        }
        if (abs($b->amount - $new) < 0.005) {
            return [null, null];
        }

        return ($why = \App\Utils\VisitFee::blocker($b->tx)) ? $no($why) : [null, ['new' => $new, 'reason' => $reason]];
    }

    /** Inside the save's transaction. $visit is changed in place: the consultation then knows its fee is settled. */
    private function saveFee($plan, $visit)
    {
        if ($plan && ($b = \App\Utils\VisitFee::bills($visit)->firstWhere('kind', 'checkin'))) {
            \App\Utils\VisitFee::change($visit, $b, $plan['new'], $plan['reason'], (int) auth()->id());
        }
    }

    private function saveOutside(Request $request, Consultation $consultation, $visit, array $items)
    {
        if ($items) {
            \App\Utils\OutsideTests::save((int) $consultation->business_id, $consultation, $request, $items, (int) $request->session()->get('user.id'), $visit->location_id ?? null);
        }
    }

    /** PosInnova: the doctor's coma score (App\Utils\ComaScore), when the form had the picker. */
    private function saveComa(Request $request, Consultation $consultation)
    {
        if ($request->has('gcs_present')) {
            \App\Utils\ComaScore::forConsultation($consultation, \App\Utils\ComaScore::read($request->all(), $err), auth()->id());
        }
    }

    private function vitalsRefused(Request $request)
    {
        $v = [];
        foreach (array_keys(\App\Utils\ClinicalChecks::VITALS) as $k) {
            $v[$k] = $request->input('vitals_'.$k);
        }
        \App\Utils\ComaScore::read($request->all(), $coma_err);
        $refused = $coma_err ?: \App\Utils\ClinicalChecks::vitalsRefusal($v)
            ?: \App\Utils\ClinicalChecks::amountRefusal($request->filled('consultation_fee') ? $this->commonUtil->num_uf($request->input('consultation_fee')) : null, __('checks.fee'));

        return $refused ? redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $refused]) : null;
    }

    /** The fields of the consultation form (new or continued). */
    private function consultationFields(Request $request, $visit)
    {
        $num = fn ($f) => $request->filled($f) ? $request->input($f) : null;
        // the review date: a real date (from the date picker), today or later
        $review_date = null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('review_date'))) {
            try {
                $d = \Carbon::createFromFormat('Y-m-d', $request->input('review_date'))->startOfDay();
                $review_date = $d->format('Y-m-d');
            } catch (\Exception $e) {
                $review_date = null;
            }
        }

        return [
            'consultation_type' => $request->input('consultation_type'),
            'specialty' => $request->input('consultation_type') == 'specialist' ? (mb_substr(trim((string) $request->input('specialty')), 0, 100) ?: null) : null,
            'chief_complaint' => $request->input('chief_complaint') ?: null,
            'history_of_complaint' => $request->input('history_of_complaint') ?: null,
            'vitals_weight' => $num('vitals_weight'),
            'vitals_height' => $num('vitals_height'),
            'vitals_bp_systolic' => $num('vitals_bp_systolic'),
            'vitals_bp_diastolic' => $num('vitals_bp_diastolic'),
            'vitals_temperature' => $num('vitals_temperature'),
            'vitals_pulse' => $num('vitals_pulse'),
            'vitals_resp_rate' => $num('vitals_resp_rate'),
            'vitals_spo2' => $num('vitals_spo2'),
            // PosInnova: '' = not asked (NULL), 1 = pregnant, 0 = not pregnant
            // (safety step 1: never for a patient recorded as a man - it fed the pregnancy indicators)
            'pregnant' => in_array((string) $request->input('pregnant'), ['0', '1'], true)
                && \App\Utils\ClinicalChecks::sexOf($visit->patient) !== 'M' ? (int) $request->input('pregnant') : null,
            'examination_notes' => $request->input('examination_notes') ?: null,
            'diagnosis' => $request->input('diagnosis') ?: null,
            'differential_diagnosis' => $request->input('differential_diagnosis') ?: null,
            'management_plan' => $request->input('management_plan') ?: null,
            'review_date' => $review_date,
            'review_notes' => mb_substr(trim((string) $request->input('review_notes')), 0, 191) ?: null,
            'referral_to' => $request->input('referral_to') ?: null,
            'admission_requested' => $request->boolean('admission_requested') ? 1 : 0,
            'consultation_fee' => $visit->billedAtCheckin() ? 0
                : ($request->filled('consultation_fee') ? $this->commonUtil->num_uf($request->input('consultation_fee')) : 0),
        ];
    }

    /**
     * PosInnova: the list of consultations (the menu's "Consultations"). A doctor with
     * consultation.view_own sees their own; consultation.view_all sees everyone's.
     */
    public function index(Request $request)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.view_own') && ! auth()->user()->can('consultation.view_all')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');
        $search = trim((string) $request->input('q'));
        $query = Consultation::forBusiness($business_id)
            ->join('contacts as c', 'c.id', '=', 'consultations.contact_id')
            ->leftJoin('patient_details as pd', 'pd.contact_id', '=', 'consultations.contact_id')
            ->with('consultedBy')
            ->select('consultations.*', 'c.name as patient_name', 'pd.file_number',
                DB::raw('(SELECT COUNT(*) FROM consultation_corrections cc WHERE cc.consultation_id = consultations.id) as corrections_count'));
        if (! auth()->user()->can('consultation.view_all')) {
            $query->where('consultations.consulted_by', auth()->user()->id);
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('c.name', 'like', '%'.$search.'%')->orWhere('pd.file_number', 'like', '%'.$search.'%')
                    ->orWhere('consultations.diagnosis', 'like', '%'.$search.'%')->orWhere('consultations.ref_no', 'like', '%'.$search.'%');
            });
        }
        $consultations = $query->orderByDesc(DB::raw('COALESCE(consultations.consulted_at, consultations.created_at)'))->paginate(30)->withQueryString();

        return view('consultation.index', compact('consultations', 'search'));
    }

    public function show($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('consultation.view_own') && ! auth()->user()->can('consultation.view_all')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $consultation = Consultation::forBusiness($business_id)
            ->with(['visit', 'patient.patientDetails', 'consultedBy', 'referralDepartment', 'prescriptions.variation', 'prescriptions.product', 'exam', 'attachments.uploadedBy'])
            ->findOrFail($id);
        \App\Utils\Dispensing::attach($consultation->prescriptions);

        //If user can only view own, enforce it.
        if (! auth()->user()->can('consultation.view_all') && auth()->user()->can('consultation.view_own')) {
            if ($consultation->consulted_by != auth()->user()->id) {
                abort(403, 'Unauthorized action.');
            }
        }

        [$lab_requests, $imaging_requests] = $this->requestsOf($consultation);
        $can_continue = $consultation->status == 'draft' && auth()->user()->can('consultation.create') && $this->mayContinue($consultation);
        $can_correct = $this->mayCorrect($consultation);
        $corrections = \App\Utils\ConsultationCorrections::of($consultation->id);
        $report_invoice = \App\Utils\ConsultationReportFee::invoice($consultation);
        $report_state = \App\Utils\ConsultationReportFee::state($consultation, $report_invoice);
        $report_fee = \App\Utils\ConsultationReportFee::fee($business_id);
        $may_staff_copy = in_array($report_state, ['not_charged', 'due']) && \App\Utils\ConsultationReportFee::mayPrintStaffCopy();
        $staff_copies = \App\Utils\ConsultationReportFee::staffCopies($consultation);
        $dx_rows = \App\Utils\ClinicIcd10::forConsultation($consultation->id);

        return view('consultation.show')->with(compact('consultation', 'lab_requests', 'imaging_requests', 'can_continue', 'can_correct', 'corrections', 'report_invoice', 'report_state', 'report_fee', 'may_staff_copy', 'staff_copies', 'dx_rows'));
    }

    public function finalize($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('consultation.finalize')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = request()->session()->get('user.business_id');
            $consultation = Consultation::forBusiness($business_id)->findOrFail($id);

            if ($consultation->status == 'draft') {
                $consultation->status = 'final';
                $consultation->save();
                //Bill the consultation fee now that it is finalized.
                $this->chargeConsultationFee($consultation, $consultation->visit);
                $this->markSeen($consultation->visit);
            }

            $output = ['success' => true, 'msg' => __('lang_v1.consultation_finalized_success')];
            // PosInnova: a procedure asked at the front desk that nobody said was done
            if ($consultation->visit_id && ($left = \App\Utils\ClinicProcedures::bookedOf($consultation->visit_id))->isNotEmpty()) {
                $output['msg'] .= ' '.__('procedures.v_unsaid', ['names' => $left->map(fn ($p) => \App\Utils\ClinicProcedures::displayName($p))->implode(', ')]);
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        if (request()->ajax()) {
            return $output;
        }

        return redirect()->action([\App\Http\Controllers\ConsultationController::class, 'show'], [$id])->with('status', $output);
    }

    public function prescription($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('consultation.view_own') && ! auth()->user()->can('consultation.view_all')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $consultation = Consultation::forBusiness($business_id)
            ->with(['visit', 'patient.patientDetails', 'consultedBy', 'prescriptions.variation', 'prescriptions.product'])
            ->findOrFail($id);
        \App\Utils\Dispensing::attach($consultation->prescriptions);

        $business = \App\Business::find($business_id);

        return view('consultation.prescription_print')->with(compact('consultation', 'business'));
    }

    /**
     * PosInnova: the consultation as a printed clinical record - the clinic's name and logo, the patient,
     * complaint, history, vitals, the examination form with its drawings, diagnoses, tests, treatment and
     * the review date.
     */
    public function report($id)
    {
        $consultation = $this->reportConsultation($id);
        // the full report can be a paid extra: closed until its fee is paid (the prescription stays free)
        if (! \App\Utils\ConsultationReportFee::mayPrint($consultation)) {
            return redirect()->action([self::class, 'show'], [$consultation->id])
                ->with('status', ['success' => 0, 'msg' => __('clinic.rpt_unpaid_blocked')]);
        }

        return view('consultation.report_print')->with(self::reportViewData($consultation));
    }

    /**
     * PosInnova: a clinic admin prints the full report without charge (referral, transfer...). The reason
     * is asked for and kept, with who printed it, in the activity log, and listed on the consultation.
     */
    public function staffCopy(Request $request, $id)
    {
        $consultation = $this->reportConsultation($id);
        if (! \App\Utils\ConsultationReportFee::mayPrintStaffCopy()) {
            abort(403, 'Unauthorized action.');
        }
        $reason = trim((string) $request->input('reason'));
        if (mb_strlen($reason) < 3) {
            return redirect()->action([self::class, 'show'], [$consultation->id])
                ->with('status', ['success' => 0, 'msg' => __('clinic.rpt_staff_reason_needed')]);
        }
        \App\Utils\ConsultationReportFee::recordStaffCopy($consultation, mb_substr($reason, 0, 255));

        return view('consultation.report_print')->with(self::reportViewData($consultation));
    }

    /** The consultation behind a report print, with the same access checks as viewing it. */
    private function reportConsultation($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.view_own') && ! auth()->user()->can('consultation.view_all')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        $consultation = Consultation::forBusiness($business_id)->findOrFail($id);
        if (! auth()->user()->can('consultation.view_all') && $consultation->consulted_by != auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        return $consultation;
    }

    /**
     * What the full report shows, for staff and for the patient portal. In the portal ($portal = true) a
     * lab or imaging result the patient may not see yet (unpaid) is left out, and photos use portal links.
     */
    public static function reportViewData(Consultation $consultation, $portal = false)
    {
        $consultation->load(['visit.location', 'patient.patientDetails', 'consultedBy', 'referralDepartment', 'prescriptions.variation', 'prescriptions.product', 'exam', 'attachments']);
        $lab_requests = \App\LabRequest::forBusiness($consultation->business_id)->where('consultation_id', $consultation->id)
            ->with(['lines'])->orderBy('id')->get();
        $imaging_requests = \App\ImagingRequest::forBusiness($consultation->business_id)->where('consultation_id', $consultation->id)
            ->orderBy('id')->get();
        if ($portal) {
            $released = fn ($r) => \App\Utils\ClinicRequestPayment::releasedToPatient(\App\Utils\ClinicRequestPayment::of($r));
            foreach ($lab_requests as $lr) {
                if (! $released($lr)) {
                    $lr->setRelation('lines', $lr->lines->map(function ($l) {
                        $l->result_value = null;

                        return $l;
                    }));
                }
            }
            foreach ($imaging_requests as $ir) {
                if (! $released($ir)) {
                    $ir->report = null;
                }
            }
        }
        $business = \App\Business::find($consultation->business_id);
        $corrections = \App\Utils\ConsultationCorrections::of($consultation->id);
        $photo_url = $portal ? fn ($a) => $a->portalUrl() : fn ($a) => $a->url();

        return compact('consultation', 'business', 'lab_requests', 'imaging_requests', 'corrections', 'photo_url');
    }

    /**
     * PosInnova: a patient asks for the full consultation report: its fee (Clinic settings) goes on the
     * patient's bill, once. The report prints once that invoice is paid. See App\Utils\ConsultationReportFee.
     */
    public function chargeReportFee($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.view_own') && ! auth()->user()->can('consultation.view_all')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        $consultation = Consultation::forBusiness($business_id)->with('visit')->findOrFail($id);
        if (! auth()->user()->can('consultation.view_all') && $consultation->consulted_by != auth()->id()) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $invoice = \App\Utils\ConsultationReportFee::charge($consultation, auth()->id());
            $output = $invoice
                ? ['success' => 1, 'msg' => __('clinic.rpt_charged')]
                : ['success' => 1, 'msg' => __('clinic.rpt_no_fee')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => 0, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->action([self::class, 'show'], [$consultation->id])->with('status', $output);
    }

    /**
     * PosInnova: the doctor's medicine search, with what the clinic can give at the visit's location
     * (stock, expired stock, nearest expiry, other locations). See App\Utils\DrugAvailability.
     */
    public function drugSearch(Request $request)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.prescribe')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');

        $location_id = $request->input('location_id');
        if ($request->filled('visit_id')) {
            $location_id = optional(Visit::forBusiness($business_id)->find($request->input('visit_id')))->location_id ?: $location_id;
        }
        $location_id = BusinessLocation::where('business_id', $business_id)->where('id', $location_id)->value('id');

        return response()->json(\App\Utils\DrugAvailability::search($business_id, $request->input('term'), $location_id));
    }

    /**
     * Persist prescription rows from the dynamic table. A row is either a product of the clinic
     * (variation_id; product_id is taken from the variation, never from the form) or a medicine the
     * doctor typed (drug_name). A typed medicine is closed as "not_stocked" and a ticked "buys
     * outside" row as "prescribed_outside": both are to buy at another pharmacy and never wait at
     * the dispensary.
     *
     * Continuing a draft ($existing = true): a row carrying the id of one of the consultation's lines
     * updates it, a line no longer in the form is removed, the rest are added. A line already given
     * (or closed by the dispensary) is left as it is, and is never removed.
     */
    private function savePrescriptions(Request $request, Consultation $consultation, $existing = false)
    {
        $rows = $request->input('prescriptions', []);
        $rows = is_array($rows) ? $rows : [];
        $user_id = auth()->user()->id;
        $current = $existing
            ? \App\Utils\Dispensing::attach(ConsultationPrescription::where('consultation_id', $consultation->id)->get())->keyBy('id')
            : collect();
        if (empty($rows) && $current->isEmpty()) {
            return;
        }

        $variation_ids = collect($rows)->pluck('variation_id')->filter()->map(fn ($v) => (int) $v)->unique()->all();
        // PosInnova: aliased — pluck('p.id', 'v.id') selects two columns both named "id", the database hands back only
        // the variation's, and every prescription was saved with the variation id as its product (another medicine's
        // name on the dispensary as soon as a business's product and variation ids differ).
        $products = empty($variation_ids) ? collect() : DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $consultation->business_id)->whereIn('v.id', $variation_ids)
            ->select('v.id as vid', 'p.id as pid')->pluck('pid', 'vid');
        $product_names = empty($variation_ids) ? collect() : DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $consultation->business_id)->whereIn('v.id', $variation_ids)
            ->select('v.id', DB::raw("CONCAT(p.name, IF(v.name IS NULL OR v.name = 'DUMMY', '', CONCAT(' ', v.name))) as n"))->pluck('n', 'v.id');

        // PosInnova: a medicine the patient is allergic to needs the doctor's reason (App\Utils\ClinicAllergies)
        $allergy_rules = \App\Utils\ClinicAllergies::rulesFor($consultation->contact_id);
        $allergyCheck = function ($name, $row, $had_reason = null) use ($allergy_rules, $user_id) {
            $hit = $allergy_rules ? \App\Utils\ClinicAllergies::match($allergy_rules, $name) : null;
            if (! $hit) {
                return ['allergy_reason' => null, 'allergy_reason_by' => null];
            }
            $reason = trim((string) ($row['allergy_reason'] ?? ''));
            if ($reason === '' && $had_reason) {
                return [];
            }
            if (mb_strlen($reason) < 3) {
                throw new \App\Utils\ClinicAllergyException(__('phealth.alg_reason_needed', ['drug' => $name, 'why' => $hit['message']]));
            }

            return ['allergy_reason' => mb_substr($reason, 0, 191), 'allergy_reason_by' => $user_id];
        };

        $kept = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $line = [
                'strength' => isset($row['strength']) ? (mb_substr(trim((string) $row['strength']), 0, 60) ?: null) : null,
                'route' => isset($row['route']) ? (mb_substr(trim((string) $row['route']), 0, 60) ?: null) : null,
                'dosage' => isset($row['dosage']) ? (mb_substr(trim((string) $row['dosage']), 0, 100) ?: null) : null,
                'frequency' => isset($row['frequency']) ? (mb_substr(trim((string) $row['frequency']), 0, 100) ?: null) : null,
                'duration' => isset($row['duration']) ? (mb_substr(trim((string) $row['duration']), 0, 100) ?: null) : null,
                'quantity' => ! empty($row['quantity']) ? max(0, $this->commonUtil->num_uf($row['quantity'])) : 1,
                'notes' => isset($row['notes']) ? (trim((string) $row['notes']) ?: null) : null,
            ];

            // a line of this consultation, changed
            if (! empty($row['id'])) {
                $rx = $current->get((int) $row['id']);
                if (! $rx) {
                    continue; // not a line of this consultation
                }
                $kept[] = $rx->id;
                if ($this->rxLocked($rx)) {
                    continue;
                }
                if ($rx->isFreeText()) {
                    $name = trim(preg_replace('/\s+/u', ' ', (string) ($row['drug_name'] ?? '')));
                    if ($name !== '') {
                        $line['drug_name'] = mb_substr($name, 0, 191);
                    }
                }
                $line += $allergyCheck($line['drug_name'] ?? $rx->displayName(), $row, $rx->allergy_reason);
                if ($rx->isFreeText()) {
                    // the name is done
                } elseif (! empty($row['outside']) && ! $rx->closed_at) {
                    $line += ['closed_at' => now(), 'closed_by' => $user_id, 'close_reason' => 'prescribed_outside'];
                } elseif (empty($row['outside']) && $rx->closeReasonKey() == 'prescribed_outside') {
                    $line += ['closed_at' => null, 'closed_by' => null, 'close_reason' => null];
                }
                $rx->fill($line)->save();

                continue;
            }

            $line['consultation_id'] = $consultation->id;
            if (! empty($row['variation_id'])) {
                $product_id = $products[(int) $row['variation_id']] ?? null;
                if (! $product_id) {
                    continue; // not a product of this business
                }
                $line += ['product_id' => $product_id, 'variation_id' => (int) $row['variation_id']];
                $line += $allergyCheck((string) ($product_names[(int) $row['variation_id']] ?? ''), $row);
                if (! empty($row['outside'])) {
                    $line += ['closed_at' => now(), 'closed_by' => $user_id, 'close_reason' => 'prescribed_outside'];
                }
            } else {
                $name = trim(preg_replace('/\s+/u', ' ', (string) ($row['drug_name'] ?? '')));
                if ($name === '') {
                    continue;
                }
                $line += ['product_id' => null, 'variation_id' => null, 'drug_name' => mb_substr($name, 0, 191),
                    'closed_at' => now(), 'closed_by' => $user_id, 'close_reason' => 'not_stocked'];
                $line += $allergyCheck($name, $row);
            }

            ConsultationPrescription::create($line);
        }

        // lines taken off the prescription (never one already given, sold, or recorded on a ward chart)
        foreach ($current as $rx) {
            if (in_array($rx->id, $kept) || $this->rxLocked($rx)) {
                continue;
            }
            $linked = DB::table('transaction_sell_lines')->where('consultation_prescription_id', $rx->id)->exists()
                || DB::table('medication_administrations')->where('consultation_prescription_id', $rx->id)->exists();
            if (! $linked) {
                $rx->delete();
            }
        }
    }

    /**
     * If the doctor selected lab tests on the consultation form, raise a lab
     * request linked to this consultation/visit. No-op when none selected or
     * the user lacks lab_request.create.
     */
    private function saveLabRequest(Request $request, Consultation $consultation, $visit)
    {
        $test_ids = $request->input('lab_test_ids', []);
        // PosInnova: a test ticked "done outside" is not asked of this lab (App\Utils\OutsideTests)
        if (is_array($test_ids) && \App\Utils\OutsideTests::available() && \App\Utils\OutsideTests::canRequest()) {
            $test_ids = array_values(array_diff(array_map('intval', $test_ids), array_map('intval', (array) $request->input('lab_outside_ids', []))));
        }
        if (empty($test_ids) || ! is_array($test_ids) || ! auth()->user()->can('lab_request.create')) {
            return;
        }

        $business_id = $consultation->business_id;

        // only what the hospital does (a test switched off, or only on the shared list, is done elsewhere)
        $tests = \App\LabTest::forBusiness($business_id)->active()->whereIn('id', $test_ids)->get();
        if ($tests->isEmpty()) {
            return;
        }

        // PosInnova: tests still waiting for their price (App\Utils\SharedTests) go on a request of their own, so the
        // others are billed now and this one when the hospital sets the price
        $pending = \App\Utils\SharedTests::pendingIds((int) $business_id, 'lab');
        $groups = $pending ? $tests->partition(fn ($t) => ! in_array((int) $t->id, $pending, true)) : [$tests];

        foreach ($groups as $group) {
            if ($group->isEmpty()) {
                continue;
            }
            $ref_count = $this->commonUtil->setAndGetReferenceCount('lab_request', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('lab_request', $ref_count, $business_id, 'LAB-');

            $lab_request = \App\LabRequest::create([
                'business_id' => $business_id,
                'visit_id' => $consultation->visit_id,
                'consultation_id' => $consultation->id,
                'contact_id' => $consultation->contact_id,
                'requested_by' => $request->session()->get('user.id'),
                'location_id' => $visit->location_id ?? null,
                'ref_no' => $ref_no,
                'status' => 'pending',
                'clinical_notes' => $request->input('lab_clinical_notes') ?: null,
                'requested_at' => now(),
            ]);

            $priced = [];
            foreach ($group as $test) {
                // PosInnova: another price for this patient (App\Utils\PatientPrice); never on a test still waiting for its price
                $pp = in_array((int) $test->id, $pending ?: [], true) ? null : \App\Utils\PatientPrice::pick($request, 'lab', (int) $test->id, (float) $test->fee);
                $line = \App\LabRequestLine::create([
                    'lab_request_id' => $lab_request->id,
                    'lab_test_id' => $test->id,
                    'test_name' => $test->name,
                    'normal_range' => $test->normal_range,
                    'unit' => $test->unit,
                    'fee' => $pp ? $pp['fee'] : $test->fee,
                ]);
                if ($pp) {
                    $priced[] = [$line, $pp];
                }
            }

            //Bill the lab fee to the patient (Phase 8); one waiting for a price is only marked so.
            (new \App\Utils\HospitalBillingUtil())->chargeLabRequest($lab_request->load('lines'), $request->session()->get('user.id'));
            foreach ($priced as [$line, $pp]) {
                \App\Utils\PatientPrice::log((int) $business_id, 'lab', (int) $line->id, $pp, (string) $line->test_name, (int) $consultation->contact_id,
                    (int) $consultation->id, $lab_request->fresh()->transaction_id, (int) auth()->id());
            }
        }
    }

    /**
     * If the doctor selected imaging studies on the consultation form, raise an
     * imaging request per study linked to this consultation/visit. No-op
     * otherwise.
     */
    private function saveImagingRequests(Request $request, Consultation $consultation, $visit)
    {
        $study_ids = $request->input('imaging_catalogue_ids', []);
        if (is_array($study_ids) && \App\Utils\OutsideTests::available() && \App\Utils\OutsideTests::canRequest()) {
            $study_ids = array_values(array_diff(array_map('intval', $study_ids), array_map('intval', (array) $request->input('imaging_outside_ids', []))));
        }
        if (empty($study_ids) || ! is_array($study_ids) || ! auth()->user()->can('imaging_request.create')) {
            return;
        }

        $business_id = $consultation->business_id;

        $studies = \App\ImagingCatalogue::forBusiness($business_id)->active()->whereIn('id', $study_ids)->get();
        $img_pending = \App\Utils\SharedTests::available() ? \App\Utils\SharedTests::pendingIds((int) $business_id, 'imaging') : [];

        foreach ($studies as $study) {
            $ref_count = $this->commonUtil->setAndGetReferenceCount('imaging_request', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('imaging_request', $ref_count, $business_id, 'IMG-');

            $imaging_request = \App\ImagingRequest::create([
                'business_id' => $business_id,
                'visit_id' => $consultation->visit_id,
                'consultation_id' => $consultation->id,
                'contact_id' => $consultation->contact_id,
                'imaging_catalogue_id' => $study->id,
                'study_name' => $study->name,
                'requested_by' => $request->session()->get('user.id'),
                'location_id' => $visit->location_id ?? null,
                'ref_no' => $ref_no,
                'status' => 'pending',
                'clinical_notes' => $request->input('lab_clinical_notes') ?: null,
                'fee' => ($pp = in_array((int) $study->id, $img_pending, true) ? null : \App\Utils\PatientPrice::pick($request, 'imaging', (int) $study->id, (float) $study->fee)) ? $pp['fee'] : $study->fee,
                'requested_at' => now(),
            ]);

            //Bill the imaging fee to the patient (Phase 8).
            (new \App\Utils\HospitalBillingUtil())->chargeImagingRequest($imaging_request, $request->session()->get('user.id'));
            if ($pp) {
                \App\Utils\PatientPrice::log((int) $business_id, 'imaging', (int) $imaging_request->id, $pp, (string) $study->name, (int) $consultation->contact_id,
                    (int) $consultation->id, $imaging_request->fresh()->transaction_id, (int) auth()->id());
            }
        }
    }

    /**
     * PosInnova clinic: when the clinic takes payment before the doctor, an
     * unpaid check-in keeps the consultation closed (see App\Utils\ClinicQueue).
     */
    private function payGateResponse($visit)
    {
        if (! \App\Utils\ClinicQueue::payGateBlocks($visit)) {
            return null;
        }

        return redirect()
            ->action([\App\Http\Controllers\VisitController::class, 'show'], [$visit->id])
            ->with('status', ['success' => false, 'msg' => __('clinic.pay_first_blocked')]);
    }

    /** The doctor has finished with the patient: out of the queue. */
    private function markSeen($visit, $at = null)
    {
        if ($visit && in_array($visit->queue_status, ['waiting', 'with_doctor'])) {
            $visit->queue_status = 'seen';
            $visit->seen_at = $at ?? now();
            $visit->save();
        }
    }

    /**
     * Post the consultation fee to the patient's account as a sell/due (Phase 8
     * billing). Idempotent via the consultations.fee_charged flag, so finalizing
     * the same consultation twice never double-charges.
     */
    private function chargeConsultationFee(Consultation $consultation, $visit)
    {
        if ($consultation->fee_charged || $consultation->consultation_fee <= 0) {
            if ($visit && $visit instanceof Visit) {
                \App\Utils\VisitFee::consultedToo($visit, $consultation, (int) auth()->id());   // PosInnova: came for a procedure only
            }

            return;
        }
        //Billed at check-in already (clinic phase 2): never charge twice.
        if ($visit && $visit->billedAtCheckin()) {
            return;
        }

        $location_id = optional($visit)->location_id
            ?? \App\BusinessLocation::where('business_id', $consultation->business_id)->value('id');

        if (empty($location_id)) {
            return; // cannot invoice without a location
        }

        $billing = new \App\Utils\HospitalBillingUtil();
        $billing->chargePatientFee([
            'business_id' => $consultation->business_id,
            'contact_id' => $consultation->contact_id,
            'amount' => (float) $consultation->consultation_fee,
            'charge_type' => 'consultation',
            'description' => __('lang_v1.consultation_fee').' · '.$consultation->ref_no,
            'location_id' => $location_id,
            'visit_id' => $consultation->visit_id,
            'admission_id' => null,
            'created_by' => auth()->id() ?? $consultation->consulted_by,
            'reference_type' => 'consultation',
        ]);

        $consultation->fee_charged = 1;
        $consultation->save();
    }
}
