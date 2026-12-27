<?php

namespace App\Http\Controllers;

use App\Admission;
use App\AdmissionCaretaker;
use App\Bed;
use App\Contact;
use App\User;
use App\Ward;
use App\WardTransfer;
use App\HospitalService;
use App\Utils\AdmissionBill;
use App\Utils\AdmissionBillException;
use App\Utils\ClinicSettings;
use App\Utils\ModuleUtil;
use App\Utils\WardCare;
use Carbon\Carbon;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Inpatient admissions (hospital module): admit a patient to a ward/bed,
 * record caretakers, transfer wards, and discharge (freeing the bed).
 */
class AdmissionController extends Controller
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

    public function index()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('admission.view') && ! auth()->user()->can('admission.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            $query = Admission::leftjoin('contacts AS c', 'admissions.contact_id', '=', 'c.id')
                ->leftjoin('patient_details AS pd', 'c.id', '=', 'pd.contact_id')
                ->leftjoin('wards AS w', 'admissions.ward_id', '=', 'w.id')
                ->leftjoin('beds AS b', 'admissions.bed_id', '=', 'b.id')
                ->where('admissions.business_id', $business_id)
                ->select([
                    'admissions.id',
                    'admissions.ref_no',
                    'admissions.admission_date',
                    'admissions.discharge_date',
                    'admissions.status',
                    'c.name as patient_name',
                    'pd.file_number',
                    'w.name as ward_name',
                    'b.bed_number',
                ]);

            if (! empty(request()->input('status'))) {
                $query->where('admissions.status', request()->input('status'));
            }
            if (! empty(request()->input('ward_id'))) {
                $query->where('admissions.ward_id', request()->input('ward_id'));
            }

            return DataTables::of($query)
                ->editColumn('admission_date', '{{ @format_datetime($admission_date) }}')
                ->editColumn('discharge_date', function ($row) {
                    return $row->discharge_date ? \Carbon::parse($row->discharge_date)->format(session('business.date_format', 'd-m-Y').' H:i') : '-';
                })
                ->editColumn('file_number', function ($row) {
                    return $row->file_number ?: '-';
                })
                ->editColumn('bed_number', function ($row) {
                    return $row->bed_number ?: '-';
                })
                ->editColumn('status', function ($row) {
                    $map = ['active' => 'label-success', 'discharged' => 'label-default', 'transferred' => 'label-info', 'absconded' => 'label-danger'];

                    return '<span class="label '.($map[$row->status] ?? 'label-default').'">'.__('lang_v1.admission_status_'.$row->status).'</span>';
                })
                ->addColumn('action', function ($row) {
                    $html = '<div class="btn-group">
                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info tw-w-max dropdown-toggle"
                            data-toggle="dropdown" aria-expanded="false">'.__('messages.actions').'<span class="caret"></span></button>
                        <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                    if (auth()->user()->can('admission.view')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\AdmissionController::class, 'show'], [$row->id]).'"><i class="fas fa-eye"></i> '.__('messages.view').'</a></li>';
                    }
                    if ($row->status == 'active' && auth()->user()->can('admission.discharge')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\AdmissionController::class, 'dischargeForm'], [$row->id]).'"><i class="fas fa-sign-out-alt"></i> '.__('lang_v1.discharge').'</a></li>';
                    }

                    $html .= '</ul></div>';

                    return $html;
                })
                ->rawColumns(['status', 'action'])
                ->make(true);
        }

        $wards = Ward::forDropdown($business_id, true);
        // PosInnova: asked by a doctor, in no bed yet ("Request admission" used to reach nobody)
        $to_admit = WardCare::knowsBeds(auth()->user()) ? WardCare::toAdmit($business_id) : collect();

        return view('admission.index')->with(compact('wards', 'to_admit'));
    }

    public function create(Request $request)
    {
        $this->checkHospitalEnabled();

        $business_id = $request->session()->get('user.business_id');
        // PosInnova: the ward's nurse too, for a patient a doctor asked to admit
        if (! WardCare::mayAdmit(auth()->user(), $business_id, $request->input('contact_id'))) {
            abort(403, 'Unauthorized action.');
        }

        $wards = Ward::forBusiness($business_id)->active()->with(['beds' => function ($q) {
            $q->where('status', 'available');
        }])->orderBy('name')->get();

        $doctors = WardCare::staffOptions($business_id);

        //Optional preselected patient (from patient profile / consultation).
        $preselected_patient = null;
        if ($request->filled('contact_id')) {
            $preselected_patient = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($request->input('contact_id'));
        }
        $visit_id = $request->input('visit_id');
        if ($preselected_patient && ($now = WardCare::activeAdmission($business_id, $preselected_patient->id))) {
            return redirect()->action([self::class, 'show'], [$now->id])->with('status', ['success' => false, 'msg' => __('lang_v1.patient_already_admitted')]);
        }
        // PosInnova: filled in from the consultation the admission comes from: its visit, doctor and diagnosis
        $from = null;
        if ($preselected_patient) {
            $visit_id = $visit_id ?: optional(WardCare::visitForStay($business_id, $preselected_patient->id))->id;
            $from = \App\Consultation::forBusiness($business_id)->where('contact_id', $preselected_patient->id)
                ->when($request->filled('consultation_id'), fn ($q) => $q->where('id', $request->input('consultation_id')), fn ($q) => $q->where('visit_id', $visit_id ?: 0))
                ->orderByDesc('id')->first();
        }
        $from_visit = $visit_id ? \App\Visit::forBusiness($business_id)->find($visit_id) : null;
        $prefill = [
            'doctor' => optional($from)->consulted_by ?: (optional($from_visit)->doctor_id ?: (\App\Utils\ClinicQueue::isDoctor(auth()->user(), $business_id) ? auth()->id() : null)),
            'reason' => trim((string) (optional($from)->diagnosis ?: optional($from_visit)->chief_complaint)),
            'sex' => optional(optional($preselected_patient)->patientDetails)->sex,
        ];
        $ward_sex = $wards->mapWithKeys(fn ($w) => [$w->id => WardCare::wardSex($w->name)])->filter();

        $pay_methods = $this->payMethods($business_id);

        return view('admission.create')->with(compact('wards', 'doctors', 'preselected_patient', 'visit_id', 'pay_methods', 'prefill', 'ward_sex'));
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! WardCare::mayAdmit(auth()->user(), $request->session()->get('user.business_id'), $request->input('contact_id'))) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'contact_id' => 'required',
            'ward_id' => 'required',
        ]);

        try {
            $business_id = $request->session()->get('user.business_id');

            $patient = Contact::where('business_id', $business_id)->onlyPatients()->findOrFail($request->input('contact_id'));
            $ward = Ward::forBusiness($business_id)->findOrFail($request->input('ward_id'));

            // PosInnova (safety step 1): an admission date that has come; the visit it comes from is one of this
            // patient (any visit id was marked "admitted", even another business's) and the doctor one of this business.
            $refused = \App\Utils\ClinicalChecks::pastDateRefusal($request->input('admission_date'), __('checks.the_admission_date'))
                ?: \App\Utils\Deceased::refusal((int) $business_id, $patient->id); // safety step 4
            if (! $refused && $request->filled('visit_id')
                && ! \App\Visit::forBusiness($business_id)->where('contact_id', $patient->id)->where('id', $request->input('visit_id'))->exists()) {
                $refused = __('checks.visit_not_of_patient');
            }
            if (! $refused && $request->filled('admitting_doctor_id')
                && ! \App\User::where('business_id', $business_id)->where('id', $request->input('admitting_doctor_id'))->exists()) {
                $refused = __('checks.doctor_not_of_business');
            }
            if ($refused) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $refused]);
            }

            //Block double-admitting the same patient.
            $already = Admission::forBusiness($business_id)->active()->where('contact_id', $patient->id)->exists();
            if ($already) {
                return redirect()->back()->withInput()->with('status', [
                    'success' => false,
                    'msg' => __('lang_v1.patient_already_admitted'),
                ]);
            }

            DB::beginTransaction();

            $bed = null;
            if ($request->filled('bed_id')) {
                $bed = Bed::where('business_id', $business_id)->where('ward_id', $ward->id)->find($request->input('bed_id'));
                if ($bed && $bed->status !== 'available') {
                    DB::rollBack();

                    return redirect()->back()->withInput()->with('status', [
                        'success' => false,
                        'msg' => __('lang_v1.bed_not_available'),
                    ]);
                }
            }

            $ref_count = $this->commonUtil->setAndGetReferenceCount('admission', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('admission', $ref_count, $business_id, 'ADM-');

            // PosInnova: admitted straight from the waiting room (no visit given): today's check-in of this patient is
            // the stay's visit. It used to stay "waiting" in the doctors' queues and on the home page for ever.
            // And one whose consultation is finished (an emergency) too: the stay was tied to nothing and lost its costs.
            $visit_id = $request->input('visit_id') ?: optional(WardCare::visitForStay($business_id, $patient->id))->id;

            $admission = Admission::create([
                'business_id' => $business_id,
                'visit_id' => $visit_id ?: null,
                'contact_id' => $patient->id,
                'ward_id' => $ward->id,
                'bed_id' => $bed->id ?? null,
                'admitted_by' => $request->session()->get('user.id'),
                'admitting_doctor_id' => $request->input('admitting_doctor_id') ?: null,
                'admission_date' => $request->filled('admission_date') ? $request->input('admission_date') : now(),
                'reason_for_admission' => $request->input('reason_for_admission') ?: null,
                'deposit_amount' => 0, // PosInnova: the total of deposits really received (AdmissionBill::receive)
                'status' => 'active',
                'ref_no' => $ref_no,
            ]);

            if ($bed) {
                $bed->status = 'occupied';
                $bed->save();
            }

            //Mark the originating visit as admitted (if linked).
            if ($admission->visit_id) {
                // PosInnova: out of the queue (seen); an emergency stays an emergency (its board, the Ministry's count)
                $v = \App\Visit::find($admission->visit_id);
                $upd = ['status' => 'admitted', 'queue_status' => 'seen'];
                if ($v && $v->type !== 'emergency') {
                    $upd['type'] = 'inpatient';
                }
                \App\Visit::where('id', $admission->visit_id)->update($upd);
                WardCare::carryVitals($admission, $v);
            }

            //Primary caretaker (optional).
            if ($request->filled('caretaker_name')) {
                AdmissionCaretaker::create([
                    'admission_id' => $admission->id,
                    'name' => $request->input('caretaker_name'),
                    'phone' => $request->input('caretaker_phone'),
                    'relationship' => $request->input('caretaker_relationship'),
                    'is_primary' => 1,
                ]);
            }

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.admission_created_success').($bed ? '' : ' '.__('wardcare.no_bed_yet'))];

            // PosInnova inpatient billing: the ward's admission fee, any bed days already spent (an admission
            // entered late), then the deposit as money really received (into the register, held as credit).
            $uid = $request->session()->get('user.id');
            $bill = new AdmissionBill();
            try {
                $bill->chargeAdmissionFee($admission, $uid);
                $bill->catchUp($admission->fresh(), $uid);
                $deposit = (float) $this->commonUtil->num_uf($request->input('deposit_amount') ?: 0);
                if ($deposit > 0) {
                    if (! auth()->user()->can('sell.payments')) {
                        $output['msg'] .= ' '.__('messages.unauthorized_action');
                    } else {
                        $r = $bill->receive($admission->fresh(), $deposit, $request->input('deposit_method', 'cash'), null, $uid, 'deposit', $this->payExtra($request, 'deposit_'));
                        $output['msg'] .= ' '.__('inpatient.deposit_taken', ['amount' => $this->commonUtil->num_f($deposit, true), 'ref' => $r['ref']]);
                    }
                }
            } catch (AdmissionBillException $e) {
                $output = ['success' => false, 'msg' => __('lang_v1.admission_created_success').' '.$e->getMessage()];
            } catch (\Exception $e) {
                \Log::emergency('Admission billing File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
                $output = ['success' => false, 'msg' => __('lang_v1.admission_created_success').' '.__('messages.something_went_wrong')];
            }

            return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$admission->id])->with('status', $output);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ]);
        }
    }

    public function show($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('admission.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $admission = Admission::forBusiness($business_id)
            ->with(['patient.patientDetails', 'ward', 'bed', 'admittedBy', 'admittingDoctor', 'caretakers', 'transfers.fromWard', 'transfers.toWard'])
            ->findOrFail($id);

        //PosInnova inpatient billing: bed days up to now, then the stay's bill (App\Utils\AdmissionBill).
        $bill = new AdmissionBill();
        if ($admission->status === 'active') {
            try {
                $bill->catchUp($admission, auth()->id());
                $admission->refresh();
            } catch (\Exception $e) {
                \Log::warning('Admission catch-up '.$admission->id.': '.$e->getMessage());
            }
        }
        $statement = $bill->statement($admission);
        $charges = collect();
        $services = HospitalService::forBusiness($business_id)->where('is_active', 1)->where('price', '>', 0)->orderBy('name')->get();
        $pay_methods = $this->payMethods($business_id);

        //Patient's total outstanding due (= customer due across all their charges).
        $info = app(\App\Utils\ContactUtil::class)->getContactInfo($business_id, $admission->contact_id);
        $patient_total_due = ($info->total_invoice ?? 0) - ($info->invoice_received ?? 0);

        //PosInnova: bills only for roles with "View patient bills"
        if (! auth()->user()->can('patient.view_bill')) {
            $charges = collect();
            $patient_total_due = 0;
            $statement = null;
        }

        //Nursing layer: vitals series + KPIs, MAR, notes, ordered drugs (Phase 12).
        $nursing = \App\Http\Controllers\NursingController::nursingData($admission);

        // PosInnova: the doctor's side of the stay: consultations and rounds, tests, operations; the free beds
        $care = WardCare::ofStay($admission);
        $free_beds = $admission->status === 'active' && (auth()->user()->can('ward_transfer.create') || auth()->user()->can('admission.update'))
            ? Bed::where('business_id', $business_id)->where('status', 'available')->orderBy('bed_number')->get(['id', 'ward_id', 'bed_number']) : collect();
        // what the patient must take, with its hours (the day asked for, else today)
        $chart = \App\Utils\MedicineChart::ofStay($admission, request()->input('chart'));
        // what went in and came out, the drips up (App\Utils\FluidBalance)
        $fluid = \App\Utils\FluidBalance::ready() && \App\Utils\FluidBalance::maySee() ? \App\Utils\FluidBalance::ofStay($admission, request()->input('fluid')) : null;
        // the doctor is looking at the patient: their danger signs stop calling
        if ($nursing['latest_vital'] && \App\Utils\ClinicQueue::isDoctor(auth()->user(), $business_id)) {
            WardCare::markSeen($business_id, auth()->id(), ['vit'.$nursing['latest_vital']->id]);
        }

        return view('admission.show')->with(compact('admission', 'charges', 'patient_total_due', 'nursing', 'statement', 'services', 'pay_methods', 'care', 'free_beds', 'chart', 'fluid'));
    }

    /** PosInnova: "Write a ward round": the consultation form on the visit of this stay (a note begun is continued). */
    public function round($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('consultation.create')) {
            abort(403, 'Unauthorized action.');
        }
        $admission = Admission::forBusiness(request()->session()->get('user.business_id'))->findOrFail($id);
        if ($admission->status !== 'active') {
            return redirect()->action([self::class, 'show'], [$id])->with('status', ['success' => false, 'msg' => __('lang_v1.admission_not_active')]);
        }
        $visit = WardCare::visitOf($admission, auth()->id());

        return redirect()->action([ConsultationController::class, 'create'], ['visit_id' => $visit->id]);
    }

    /** PosInnova: give the patient a bed, or another bed of the same ward (a stay opened without one could never get one). */
    public function setBed(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('admission.update') && ! auth()->user()->can('ward_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');
        $output = DB::transaction(function () use ($request, $id, $business_id) {
            $admission = Admission::forBusiness($business_id)->lockForUpdate()->findOrFail($id);
            if ($admission->status !== 'active') {
                return ['success' => false, 'msg' => __('lang_v1.admission_not_active')];
            }
            $bed = Bed::where('business_id', $business_id)->where('ward_id', $admission->ward_id)->lockForUpdate()->find($request->input('bed_id'));
            if (! $bed || $bed->status !== 'available') {
                return ['success' => false, 'msg' => __('lang_v1.bed_not_available')];
            }
            if ($admission->bed_id) {
                Bed::where('id', $admission->bed_id)->update(['status' => 'available']);
            }
            $bed->status = 'occupied';
            $bed->save();
            $admission->bed_id = $bed->id;
            $admission->save();

            return ['success' => true, 'msg' => __('wardcare.bed_given', ['bed' => $bed->bed_number])];
        });

        return redirect()->action([self::class, 'show'], [$id])->with('status', $output);
    }

    public function addCaretaker(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('admission.update')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate(['name' => 'required|string|max:191']);

        try {
            $business_id = $request->session()->get('user.business_id');
            $admission = Admission::forBusiness($business_id)->findOrFail($id);

            $is_primary = $request->boolean('is_primary');
            if ($is_primary) {
                AdmissionCaretaker::where('admission_id', $admission->id)->update(['is_primary' => 0]);
            }

            AdmissionCaretaker::create([
                'admission_id' => $admission->id,
                'name' => $request->input('name'),
                'phone' => $request->input('phone'),
                'relationship' => $request->input('relationship'),
                'is_primary' => $is_primary ? 1 : 0,
            ]);

            $output = ['success' => true, 'msg' => __('lang_v1.caretaker_added_success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$id])->with('status', $output);
    }

    public function transferWard(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('ward_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate(['to_ward_id' => 'required']);

        try {
            $business_id = $request->session()->get('user.business_id');
            $admission = Admission::forBusiness($business_id)->findOrFail($id);

            if ($admission->status !== 'active') {
                return redirect()->back()->with('status', ['success' => false, 'msg' => __('lang_v1.admission_not_active')]);
            }

            $to_ward = Ward::forBusiness($business_id)->findOrFail($request->input('to_ward_id'));

            DB::beginTransaction();

            $from_ward_id = $admission->ward_id;
            $from_bed_id = $admission->bed_id;

            //Free the old bed.
            if ($from_bed_id) {
                Bed::where('id', $from_bed_id)->update(['status' => 'available']);
            }

            //Occupy the new bed (if selected).
            $to_bed = null;
            if ($request->filled('to_bed_id')) {
                $to_bed = Bed::where('business_id', $business_id)->where('ward_id', $to_ward->id)->find($request->input('to_bed_id'));
                if (! $to_bed || $to_bed->status !== 'available') {
                    // PosInnova: taken meanwhile: said, not moved without a bed
                    DB::rollBack();

                    return redirect()->back()->with('status', ['success' => false, 'msg' => __('lang_v1.bed_not_available')]);
                }
                $to_bed->status = 'occupied';
                $to_bed->save();
            }

            $admission->ward_id = $to_ward->id;
            $admission->bed_id = $to_bed->id ?? null;
            $admission->save();

            WardTransfer::create([
                'business_id' => $business_id,
                'admission_id' => $admission->id,
                'from_ward_id' => $from_ward_id,
                'to_ward_id' => $to_ward->id,
                'from_bed_id' => $from_bed_id,
                'to_bed_id' => $to_bed->id ?? null,
                'transferred_by' => $request->session()->get('user.id'),
                'transfer_date' => now(),
                'reason' => $request->input('reason') ?: null,
            ]);

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.ward_transfer_success')];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$id])->with('status', $output);
    }

    public function dischargeForm($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('admission.discharge')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $admission = Admission::forBusiness($business_id)->with(['patient.patientDetails', 'ward', 'bed'])->findOrFail($id);

        if ($admission->status !== 'active') {
            return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$id]);
        }

        $info = app(\App\Utils\ContactUtil::class)->getContactInfo($business_id, $admission->contact_id);
        $patient_total_due = ($info->total_invoice ?? 0) - ($info->invoice_received ?? 0);

        // PosInnova: the stay's bill as it will stand at discharge (the bed days up to now are added on confirm)
        $bill = new AdmissionBill();
        $bill->catchUp($admission, auth()->id());
        $admission->refresh();
        $statement = $bill->statement($admission);
        $posted = \App\AdmissionBedDay::where('admission_id', $admission->id)->pluck('day_key')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $to_add = array_values(array_diff($bill->dayKeys($admission, Carbon::now(), true), $posted));
        $to_add_amount = round(count($to_add) * $bill->currentRate($admission), 4);
        $owed_at_discharge = round($statement['balance'] + $to_add_amount, 4);
        $needs_payment = (bool) ClinicSettings::get($business_id, 'discharge_needs_payment');
        $pay_methods = $this->payMethods($business_id);
        // PosInnova: the family cannot pay: somebody allowed this patient to leave owing, or has been asked to
        $help_leave = \App\Utils\SocialHelp::leaveFor($admission);
        $help_waiting = \App\Utils\SocialHelp::waitingFor($business_id, $admission->contact_id);

        return view('admission.discharge')->with(compact('help_leave', 'help_waiting', 'admission', 'patient_total_due', 'statement', 'to_add', 'to_add_amount', 'owed_at_discharge', 'needs_payment', 'pay_methods'));
    }

    public function discharge(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('admission.discharge')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');
            $admission = Admission::forBusiness($business_id)->findOrFail($id);

            if ($admission->status !== 'active') {
                return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$id]);
            }

            // PosInnova (safety step 1): a discharge still to come billed bed days that had not happened
            if ($refused = \App\Utils\ClinicalChecks::pastDateRefusal($request->input('discharge_date'), __('lang_v1.discharge_date'))) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $refused]);
            }

            // PosInnova: still on oxygen: written as stopped first, its last hours are on the bill (App\Utils\OxygenCare)
            if ($refused = \App\Utils\OxygenCare::dischargeRefusal($admission, $request->input('discharge_outcome'))) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $refused]);
            }

            DB::beginTransaction();

            // PosInnova inpatient billing: close the bill before the patient leaves.
            $uid = $request->session()->get('user.id');
            $when = $request->filled('discharge_date') ? Carbon::parse($request->input('discharge_date')) : Carbon::now();
            if ($when->lt(Carbon::parse($admission->admission_date))) {
                $when = Carbon::parse($admission->admission_date);
            }
            // PosInnova: a death written late: the bed days billed after it come off (unless already paid)
            if ($request->input('discharge_outcome') === 'died' && \App\Utils\BodyRelease::ready()) {
                \App\Utils\BodyRelease::dropDaysAfter($admission, $when->copy());
            }
            $last_billed = \App\AdmissionBedDay::where('admission_id', $admission->id)->max('day_key');
            $min_date = $last_billed ? Carbon::parse($last_billed)->addDays(AdmissionBill::rule($business_id) === 'nights' ? 1 : 0)->startOfDay() : null;
            if ($min_date && $when->copy()->startOfDay()->lt($min_date)) {
                DB::rollBack();

                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('inpatient.err_discharge_before', ['date' => $min_date->format('d/m/Y')])]);
            }
            $bill = new AdmissionBill();
            $bill->catchUp($admission, $uid, $when);
            $admission->refresh();

            $pay = (float) $this->commonUtil->num_uf($request->input('pay_amount') ?: 0);
            if ($pay > 0) {
                if (! auth()->user()->can('sell.payments')) {
                    DB::rollBack();
                    abort(403, 'Unauthorized action.');
                }
                $bill->receive($admission, $pay, $request->input('pay_method', 'cash'), null, $uid, 'payment', $this->payExtra($request, 'pay_'));
                $admission->refresh();
            }

            $owed = $bill->balance($admission);
            // PosInnova: a help file allowed this patient to go home owing: whoever discharges needs nothing else
            $help_leave = $owed > 0.004 ? \App\Utils\SocialHelp::leaveFor($admission) : null;
            if ($help_leave && trim((string) $request->input('unpaid_reason')) === '') {
                $request->merge(['unpaid_reason' => __('social.leave_reason', ['ref' => $help_leave->ref_no, 'by' => optional($help_leave->decidedBy)->user_full_name])]);
            }
            // PosInnova: a death ends the stay at once; what is owed is settled with the family at the release of the body
            $died = $request->input('discharge_outcome') === 'died';
            if ($died && $owed > 0.004 && trim((string) $request->input('unpaid_reason')) === '') {
                $request->merge(['unpaid_reason' => __('morgue.died_balance')]);
            }
            if ($owed > 0.004 && ! $help_leave && ! $died && ClinicSettings::get($business_id, 'discharge_needs_payment')) {
                $reason = trim((string) $request->input('unpaid_reason'));
                if (! $request->boolean('discharge_unpaid') || ! auth()->user()->can('admission.discharge_unpaid')) {
                    DB::rollBack();

                    return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('inpatient.err_unpaid', ['amount' => $this->commonUtil->num_f($owed, true)])]);
                }
                if ($reason === '') {
                    DB::rollBack();

                    return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('inpatient.err_reason')]);
                }
            }
            if ($owed > 0.004) {
                $admission->discharge_balance = $owed;
                $admission->discharge_balance_reason = trim((string) $request->input('unpaid_reason')) ?: null;
                $admission->discharge_balance_by = $uid;
            }

            // what is left of the deposit: given back now, or kept on the patient's account
            $extra_msg = '';
            if ((float) $admission->credit > 0.004) {
                if ($request->input('credit_action') === 'refund') {
                    if (! auth()->user()->can('sell.payments')) {
                        DB::rollBack();
                        abort(403, 'Unauthorized action.');
                    }
                    $p = $bill->refund($admission, (float) $admission->credit, $request->input('refund_method', 'cash'), null, $uid);
                    $extra_msg = ' '.__('inpatient.refund_done', ['amount' => $this->commonUtil->num_f($p->amount, true), 'ref' => $p->payment_ref_no]);
                } else {
                    $kept = $bill->keepCreditOnAccount($admission);
                    $extra_msg = ' '.__('inpatient.credit_kept', ['amount' => $this->commonUtil->num_f($kept, true)]);
                }
                $admission->refresh();
            }

            $admission->status = 'discharged';
            $admission->discharge_date = $when;
            $admission->discharge_authorized_by = $request->session()->get('user.id');
            $admission->discharge_notes = $request->input('discharge_notes') ?: null;
            // PosInnova step 3: how the stay ended (the ministry's monthly report counts it)
            $admission->discharge_outcome = in_array($request->input('discharge_outcome'), ['recovered', 'improved', 'referred', 'against_advice', 'absconded', 'died'], true)
                ? $request->input('discharge_outcome') : null;
            if ($owed > 0.004) {
                $admission->discharge_balance = $owed;
                $admission->discharge_balance_reason = trim((string) $request->input('unpaid_reason')) ?: null;
                $admission->discharge_balance_by = $uid;
            }
            $admission->save();
            // PosInnova (safety step 4): died in the ward: marked deceased, coming appointments cancelled
            if ($admission->discharge_outcome === 'died') {
                \App\Utils\Deceased::mark((int) $admission->business_id, $admission->contact_id, $when, 'admission', $request->session()->get('user.id'));
            }

            //Free the bed.
            if ($admission->bed_id) {
                Bed::where('id', $admission->bed_id)->update(['status' => 'available']);
            }

            //Close the linked visit.
            if ($admission->visit_id) {
                \App\Visit::where('id', $admission->visit_id)->where('status', '!=', 'closed')
                    ->update(['status' => 'closed', 'closed_by' => $request->session()->get('user.id'), 'closed_at' => now()]);
            }

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.discharge_success').$extra_msg];

            return redirect()->action([\App\Http\Controllers\AdmissionController::class, 'show'], [$id])->with('status', $output);
        } catch (AdmissionBillException $e) {
            DB::rollBack();

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->with('status', [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ]);
        }
    }

    // ------------------------------------------------------------------ PosInnova inpatient billing

    /** How money can be received (the business's payment methods, not "advance"). */
    private function payMethods($business_id)
    {
        $types = $this->commonUtil->payment_types(null, false, $business_id);
        unset($types['advance']);
        // PosInnova: "Custom Payment 1…7" that nobody named say nothing to a cashier
        for ($i = 1; $i < 8; $i++) {
            if (($types['custom_pay_'.$i] ?? null) === __('lang_v1.custom_payment', ['number' => $i])) {
                unset($types['custom_pay_'.$i]);
            }
        }

        return $types;
    }

    /** The optional details of a payment method (card / cheque / bank / custom transaction no), from fields prefixed $p. */
    private function payExtra(Request $request, $p)
    {
        $out = [];
        foreach (['card_number', 'card_transaction_number', 'cheque_number', 'bank_account_number', 'transaction_no'] as $k) {
            if ($request->filled($p.$k)) {
                $out[$k] = mb_substr((string) $request->input($p.$k), 0, 100);
            }
        }
        for ($i = 1; $i < 8; $i++) {
            if ($request->input($p.'method') === 'custom_pay_'.$i && $request->filled($p.'transaction_no')) {
                $out['transaction_no_'.$i] = mb_substr((string) $request->input($p.'transaction_no'), 0, 100);
            }
        }

        return $out;
    }

    private function billAdmission(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        $business_id = $request->session()->get('user.business_id');

        return Admission::forBusiness($business_id)->findOrFail($id);
    }

    /** A deposit or payment for the stay (POST admissions/{id}/payment: amount, method, kind deposit|payment, note). */
    public function takePayment(Request $request, $id)
    {
        if (! auth()->user()->can('sell.payments') || ! auth()->user()->can('admission.view')) {
            abort(403, 'Unauthorized action.');
        }
        $admission = $this->billAdmission($request, $id);
        $kind = $request->input('kind') === 'deposit' ? 'deposit' : 'payment';
        try {
            $amount = (float) $this->commonUtil->num_uf($request->input('amount') ?: 0);
            $r = (new AdmissionBill())->receive($admission, $amount, $request->input('method', 'cash'), $request->input('note'), auth()->id(), $kind, $this->payExtra($request, ''));
            $output = ['success' => true, 'msg' => __($kind === 'deposit' ? 'inpatient.deposit_taken' : 'inpatient.payment_taken', ['amount' => $this->commonUtil->num_f($amount, true), 'ref' => $r['ref']])];
        } catch (AdmissionBillException $e) {
            $output = ['success' => false, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            \Log::emergency('Admission payment File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->to(action([self::class, 'show'], [$id]).'#adm_bill')->with('status', $output);
    }

    /** A stay service (POST admissions/{id}/service: service_id, quantity, note). Nurses chart and charge in one go. */
    public function addService(Request $request, $id)
    {
        if (! auth()->user()->can('admission.update') && ! auth()->user()->can('nursing.add_notes')) {
            abort(403, 'Unauthorized action.');
        }
        $admission = $this->billAdmission($request, $id);
        try {
            $service = HospitalService::forBusiness($admission->business_id)->findOrFail($request->input('service_id'));
            $qty = (float) $this->commonUtil->num_uf($request->input('quantity') ?: 1);
            (new AdmissionBill())->chargeService($admission, $service, $qty, trim((string) $request->input('note')) ?: null, auth()->id());
            $output = ['success' => true, 'msg' => __('inpatient.service_added', ['name' => $service->name])];
        } catch (AdmissionBillException $e) {
            $output = ['success' => false, 'msg' => $e->getMessage()];
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $output = ['success' => false, 'msg' => __('inpatient.err_service')];
        } catch (\Exception $e) {
            \Log::emergency('Admission service File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->to(action([self::class, 'show'], [$id]).'#adm_bill')->with('status', $output);
    }

    /** Gives held deposit back (POST admissions/{id}/refund: amount, method). */
    public function refund(Request $request, $id)
    {
        if (! auth()->user()->can('sell.payments') || ! auth()->user()->can('admission.view')) {
            abort(403, 'Unauthorized action.');
        }
        $admission = $this->billAdmission($request, $id);
        try {
            $amount = (float) $this->commonUtil->num_uf($request->input('amount') ?: 0);
            $p = (new AdmissionBill())->refund($admission, $amount, $request->input('method', 'cash'), $request->input('note'), auth()->id());
            $output = ['success' => true, 'msg' => __('inpatient.refund_done', ['amount' => $this->commonUtil->num_f($amount, true), 'ref' => $p->payment_ref_no])];
        } catch (AdmissionBillException $e) {
            $output = ['success' => false, 'msg' => $e->getMessage()];
        } catch (\Exception $e) {
            \Log::emergency('Admission refund File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->to(action([self::class, 'show'], [$id]).'#adm_bill')->with('status', $output);
    }

    /** The printable hospital bill (GET admissions/{id}/bill): by category, insurer part, money received, balance. */
    public function printBill(Request $request, $id)
    {
        if (! auth()->user()->can('patient.view_bill')) {
            abort(403, 'Unauthorized action.');
        }
        $admission = $this->billAdmission($request, $id);
        $admission->load(['patient.patientDetails', 'ward', 'bed']);
        $bill = new AdmissionBill();
        if ($admission->status === 'active') {
            $bill->catchUp($admission, auth()->id());
            $admission->refresh();
        }
        $statement = $bill->statement($admission);
        $business = \App\Business::find($admission->business_id);
        $insurer = \App\Utils\ClinicInsurance::coverFor($admission->business_id, $admission->contact_id);

        return view('admission.bill')->with(compact('admission', 'statement', 'business', 'insurer'));
    }
}
