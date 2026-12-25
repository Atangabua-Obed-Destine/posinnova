<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\ClinicPackage;
use App\Contact;
use App\Consultation;
use App\Transaction;
use App\Visit;
use App\VisitCharge;
use App\Utils\ClinicCover;
use App\Utils\ClinicPlans;
use App\Utils\ClinicQueue;
use App\Utils\ClinicSettings;
use App\Utils\HospitalBillingUtil;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Visits (hospital module). Reception checks a patient in: picks the doctor and
 * the consultation package, the patient gets the day's queue number and the
 * package price goes on their account as an invoice with a real line (clinic
 * phase 2). Consultations / lab requests / dispenses then attach to the visit.
 * The index doubles as the reception queue (today's open visits).
 */
class VisitController extends Controller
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
    }

    public function index()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.view') && ! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            $query = Visit::leftjoin('contacts AS c', 'visits.contact_id', '=', 'c.id')
                ->leftjoin('patient_details AS pd', 'c.id', '=', 'pd.contact_id')
                ->leftjoin('business_locations AS bl', 'visits.location_id', '=', 'bl.id')
                ->leftjoin('users AS u', 'visits.opened_by', '=', 'u.id')
                ->leftjoin('users AS doc', 'visits.doctor_id', '=', 'doc.id')
                ->leftjoin('clinic_packages AS pkg', 'visits.package_id', '=', 'pkg.id')
                ->leftjoin('transactions AS fee', 'visits.fee_transaction_id', '=', 'fee.id')
                ->where('visits.business_id', $business_id)
                ->select([
                    'visits.id',
                    'visits.ref_no',
                    'visits.visit_date',
                    'visits.type',
                    'visits.status',
                    'visits.queue_no',
                    'visits.queue_status',
                    'visits.fee_transaction_id',
                    'visits.covered_by_visit_id',
                    'visits.purpose',
                    'visits.fee_waived_at',
                    'visits.contact_id',
                    'visits.vitals_taken_at',
                    'fee.payment_status as fee_payment_status',
                    'fee.final_total as fee_total',
                    'pkg.name as package_name',
                    'c.name as patient_name',
                    'pd.file_number',
                    'bl.name as location_name',
                    DB::raw("TRIM(CONCAT(COALESCE(doc.surname, ''), ' ', COALESCE(doc.first_name, ''), ' ', COALESCE(doc.last_name, ''))) as doctor_name"),
                    DB::raw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) as opened_by_name"),
                ]);

            if (! empty(request()->input('status'))) {
                $query->where('visits.status', request()->input('status'));
            }
            if (! empty(request()->input('visit_type'))) {
                $query->where('visits.type', request()->input('visit_type'));
            }
            if (! empty(request()->input('location_id'))) {
                $query->where('visits.location_id', request()->input('location_id'));
            }
            if (! empty(request()->input('doctor_id'))) {
                $query->where('visits.doctor_id', request()->input('doctor_id'));
            }
            if (request()->boolean('today_only')) {
                $query->whereDate('visits.visit_date', \Carbon::today()->toDateString());
            }

            $can_pay = auth()->user()->can('sell.payments');
            $can_receipt = \App\Utils\PatientReceipt::canPrint();

            return DataTables::of($query)
                ->editColumn('visit_date', '{{ @format_date($visit_date) }}')
                ->editColumn('type', function ($row) {
                    return __('lang_v1.visit_type_'.$row->type);
                })
                ->editColumn('queue_no', function ($row) {
                    if (empty($row->queue_no)) {
                        return '-';
                    }
                    $html = '<strong style="font-size:15px;">'.$row->queue_no.'</strong>';
                    if (! empty($row->queue_status)) {
                        $cls = ['waiting' => 'label-info', 'with_doctor' => 'label-warning', 'seen' => 'label-success', 'no_show' => 'label-default', 'cancelled' => 'label-danger'][$row->queue_status] ?? 'label-default';
                        $html .= ' <span class="label '.$cls.'">'.__('clinic.queue_'.$row->queue_status).'</span>';
                    }

                    return $html;
                })
                ->editColumn('doctor_name', function ($row) {
                    $html = e($row->doctor_name ?: '-');
                    if (! empty($row->package_name)) {
                        $html .= '<br><small class="text-muted">'.e($row->package_name).'</small>';
                    } elseif ($row->procedureOnly()) {
                        $html .= '<br><small class="text-muted"><i class="fas fa-user-md"></i> '.e(__('procedures.only')).'</small>';
                    }

                    return $html;
                })
                ->addColumn('payment', function ($row) {
                    if (! empty($row->covered_by_visit_id)) {
                        return '<span class="label label-info">'.__('clinic.cover_label').'</span>';
                    }
                    // PosInnova: a procedure only: what is paid is the procedures; a consultation made free says so
                    if ($row->procedureOnly() && ($state = ClinicQueue::payState($row)) !== 'none') {
                        return '<span class="label '.(['paid' => 'label-success', 'partial' => 'label-warning'][$state] ?? 'label-danger').'">'.__('lang_v1.'.$state).'</span>';
                    }
                    if ($row->fee_waived_at) {
                        return '<span class="label label-default">'.__('visitfee.free').'</span>';
                    }
                    if (empty($row->fee_transaction_id) || $row->fee_total <= 0) {
                        return '<span class="text-muted">-</span>';
                    }
                    $state = in_array($row->fee_payment_status, ['paid', 'partial']) ? $row->fee_payment_status : 'due';
                    $cls = ['paid' => 'label-success', 'partial' => 'label-warning', 'due' => 'label-danger'][$state];

                    return '<span class="label '.$cls.'">'.__('lang_v1.'.$state).'</span>';
                })
                ->editColumn('status', function ($row) {
                    $map = [
                        'open' => 'label-success',
                        'admitted' => 'label-warning',
                        'closed' => 'label-default',
                        'cancelled' => 'label-danger',
                    ];
                    $cls = $map[$row->status] ?? 'label-default';

                    return '<span class="label '.$cls.'">'.__('lang_v1.visit_status_'.$row->status).'</span>';
                })
                ->addColumn('action', function ($row) use ($can_pay, $can_receipt) {
                    $html = '<div class="btn-group">
                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info tw-w-max dropdown-toggle"
                            data-toggle="dropdown" aria-expanded="false">'.__('messages.actions').'<span class="caret"></span></button>
                        <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                    if (auth()->user()->can('visit.view')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\VisitController::class, 'show'], [$row->id]).'"><i class="fas fa-eye"></i> '.__('messages.view').'</a></li>';
                    }
                    if ($can_receipt) {
                        // PosInnova: every bill of the visit on one receipt
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ClinicReceiptController::class, 'visit'], [$row->id]).'?print=1" target="_blank" rel="noopener" class="pr-visit-receipt"><i class="fas fa-receipt"></i> '.__('preceipt.btn_visit').'</a></li>';
                    }
                    if ($can_pay && ! empty($row->fee_transaction_id) && $row->fee_total > 0 && $row->fee_payment_status != 'paid') {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$row->fee_transaction_id]).'?post_to_register=1" class="add_payment_modal"><i class="fas fa-money-bill-alt"></i> '.__('clinic.take_payment').'</a></li>';
                    }
                    if ($can_pay && $row->procedureOnly() && in_array(ClinicQueue::payState($row), ['due', 'partial']) && auth()->user()->can('patient.view_bill')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ClinicAccountController::class, 'show'], [$row->contact_id]).'"><i class="fas fa-money-bill-alt"></i> '.__('clinic.take_payment').'</a></li>';
                    }
                    if ($row->status == 'open' && in_array($row->queue_status, ['waiting', 'with_doctor']) && auth()->user()->can('visit.record_vitals')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\VisitController::class, 'vitals'], [$row->id]).'?return=visits"><i class="fas fa-heartbeat"></i> '
                            .($row->vitals_taken_at ? __('clinic.vit_edit') : __('clinic.vit_take')).'</a></li>';
                    }
                    if ($row->status == 'open' && empty($row->queue_status) && auth()->user()->can('consultation.create')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\ConsultationController::class, 'create']).'?visit_id='.$row->id.'"><i class="fas fa-stethoscope"></i> '.__('lang_v1.new_consultation').'</a></li>';
                    }
                    // PosInnova: also once called in, while nothing is recorded (cancelCheckIn says why when it cannot be)
                    if ($row->status == 'open' && in_array($row->queue_status, ['waiting', 'no_show', 'with_doctor']) && auth()->user()->can('visit.create')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\VisitController::class, 'cancel'], [$row->id]).'" class="cancel_checkin_button"><i class="fas fa-ban"></i> '.__('clinic.cancel_checkin').'</a></li>';
                    }
                    if ($row->status == 'open' && auth()->user()->can('visit.close')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\VisitController::class, 'close'], [$row->id]).'" class="close_visit_button"><i class="fas fa-check-circle"></i> '.__('lang_v1.close_visit').'</a></li>';
                    }

                    $html .= '</ul></div>';

                    return $html;
                })
                ->editColumn('file_number', function ($row) {
                    return $row->file_number ?: '-';
                })
                ->rawColumns(['queue_no', 'doctor_name', 'payment', 'status', 'action'])
                ->make(true);
        }

        $business_locations = BusinessLocation::forDropdown($business_id, true);
        $doctors = ClinicQueue::doctors($business_id);

        return view('visit.index')->with(compact('business_locations', 'doctors'));
    }

    /** Check-in screen: patient, doctor, package. */
    /** PosInnova: what the chosen patient's file still lacks (sex, birth date), for the check-in form. */
    public function profileGaps($contact_id)
    {
        if (! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }
        $bid = (int) request()->session()->get('user.business_id');
        abort_unless(Contact::where('business_id', $bid)->onlyPatients()->where('id', (int) $contact_id)->exists(), 404);

        return response()->json(['missing' => \App\Utils\PatientProfile::missing($bid, $contact_id)]);
    }

    public function create()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\VisitController::class, 'index']));
        }

        $business_locations = BusinessLocation::forDropdown($business_id, false);

        //If a patient is preselected (e.g. from the patient profile), pass it through.
        $preselected_patient = null;
        if (request()->filled('contact_id')) {
            $preselected_patient = Contact::where('business_id', $business_id)
                ->onlyPatients()
                ->with('patientDetails')
                ->find(request()->input('contact_id'));
        }

        $doctors = ClinicQueue::doctors($business_id);
        $packages = ClinicPackage::forBusiness($business_id)->active()->perVisit()->ordered()->get();
        $default_fee = (float) (\App\Business::where('id', $business_id)->value('consultation_fee') ?: 0);
        $wards_on = ClinicSettings::sectionOn($business_id, 'wards');
        $pay_first = (bool) ClinicSettings::get($business_id, 'pay_first');

        $waiting = Visit::where('business_id', $business_id)
            ->whereDate('visit_date', \Carbon::today()->toDateString())
            ->where('status', 'open')
            ->whereIn('queue_status', ['waiting', 'with_doctor'])
            ->groupBy('doctor_id')
            ->select('doctor_id', DB::raw('COUNT(*) as n'))
            ->pluck('n', 'doctor_id');

        // monthly plans: the screen asks what the chosen patient's plan covers
        $has_plans = \App\ClinicSubscription::forBusiness($business_id)->exists();
        // return visits covered by a paid consultation: the screen asks the same way
        $has_cover = ClinicPackage::forBusiness($business_id)->where('cover_mode', '!=', 'none')->exists()
            || Visit::forBusiness($business_id)->whereDate('cover_until', '>=', \Carbon::today()->toDateString())->exists();

        // checking in from the appointments diary
        $appointment = null;
        if (request()->filled('appointment_id')) {
            $appointment = \App\ClinicAppointment::forBusiness($business_id)->open()->with('patient.patientDetails')
                ->whereDate('date', \Carbon::today()->toDateString())->find(request()->input('appointment_id'));
            if ($appointment) {
                $preselected_patient = $appointment->patient;
            }
        }

        // each doctor's specialty: the cards show it and reception can filter / search by it
        $specialties = \App\Utils\ClinicDoctors::specialties(array_keys($doctors));

        return view('visit.create')->with(compact('business_locations', 'preselected_patient', 'doctors', 'packages',
            'default_fee', 'wards_on', 'pay_first', 'waiting', 'has_plans', 'has_cover', 'appointment', 'specialties'))
            // PosInnova: a patient may come for a procedure only (no consultation fee)
            ->with('procedures', \App\Utils\ClinicProcedures::forVisits((int) $business_id) ? \App\Utils\ClinicProcedures::offered((int) $business_id) : collect())
            // doctors' own prices: the cards show the chosen doctor's
            ->with('fee_overrides', \App\Utils\ClinicFees::overrides($business_id));
    }

    /**
     * Is the patient's check-in on a date (with a doctor) a return visit covered
     * by a consultation they already paid for? (JSON for the check-in screen.)
     */
    public function cover(Request $request)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');
        $patient = Contact::where('business_id', $business_id)->onlyPatients()->find($request->input('contact_id'));
        if (! $patient) {
            return ['state' => 'none'];
        }
        $c = ClinicCover::find($business_id, $patient->id, $request->input('date') ?: \Carbon::today()->toDateString(), $request->input('doctor_id'));

        return [
            'state' => $c['state'],
            'covers' => $c['state'] == 'covers',
            'message' => $c['message'],
            'package' => isset($c['paying']) ? optional($c['paying']->package)->name : null,
            'doctor_id' => isset($c['paying']) ? $c['paying']->doctor_id : null,
        ];
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'contact_id' => 'required',
            'type' => 'required|in:opd,inpatient',
            'doctor_id' => 'nullable|integer',
            'package_id' => ['nullable', 'regex:/^(plan|cover|\d{1,10})$/'], // a package id, 'plan', or 'cover' (a covered return visit)
        ]);

        $business_id = $request->session()->get('user.business_id');
        $user_id = $request->session()->get('user.id');

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        }

        $type = $request->input('type');
        if ($type == 'inpatient' && ! ClinicSettings::sectionOn($business_id, 'wards')) {
            $type = 'opd';
        }
        $visit_date = $request->filled('visit_date') ? $request->input('visit_date') : \Carbon::today()->toDateString();

        //Ensure the contact is a patient of this business.
        $patient = Contact::where('business_id', $business_id)
            ->onlyPatients()
            ->findOrFail($request->input('contact_id'));
        // PosInnova (safety step 4): nobody checks in a patient recorded as deceased
        if ($why = \App\Utils\Deceased::refusal((int) $business_id, $patient->id)) {
            return $request->ajax() || $request->wantsJson()
                ? response()->json(['success' => false, 'msg' => $why], 422)
                : redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }
        // PosInnova: a file without the sex or the birth date (booked online, registered in a hurry) is completed here
        if ($why = \App\Utils\PatientProfile::completeAtCheckIn((int) $business_id, $patient->id, $request->only(['pf_sex', 'pf_dob_mode', 'pf_date_of_birth', 'pf_age_value', 'pf_age_unit']))) {
            return $request->ajax() || $request->wantsJson()
                ? response()->json(['success' => false, 'msg' => $why], 422)
                : redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }

        // PosInnova: a procedure only: no consultation fee; what was ticked is read before anything is saved
        $procedure_only = $type == 'opd' && $request->input('purpose') === \App\Utils\VisitFee::PROCEDURE && \App\Utils\ClinicProcedures::forVisits((int) $business_id);
        $proc_plan = null;
        if ($procedure_only) {
            [$why, $proc_plan] = \App\Utils\ClinicProcedures::readForm($request, (int) $business_id);
            if ($why) {
                return $this->fail($why);
            }
        }

        $doctor_id = null;
        $package = null;
        $plan_period = null;
        $covered_by = null;
        if ($type == 'opd') {
            $doctors = ClinicQueue::doctors($business_id);
            if (! empty($doctors)) {
                $doctor_id = (int) $request->input('doctor_id');
                if (! isset($doctors[$doctor_id])) {
                    return $this->fail(__('clinic.choose_doctor'));
                }
            }

            // Monthly plan: an unpaid plan may block check-in (Clinic
            // settings); a plan that covers today bills nothing at check-in.
            $coverage = ClinicPlans::coverage($business_id, $patient->id, $visit_date);
            if ($coverage['blocks']) {
                return $this->fail($coverage['message']);
            }
            $packages = ClinicPackage::forBusiness($business_id)->active()->perVisit()->get()->keyBy('id');
            if ($procedure_only) {
                $package = null;   // no plan, cover or package is used: nobody is consulted
            } elseif ($request->input('package_id') === 'plan') {
                if (! $coverage['covers']) {
                    return $this->fail($coverage['message'] ?: __('clinic.plan_none'));
                }
                $package = $coverage['subscription']->package;
                $plan_period = $coverage['period'];
            } elseif ($request->input('package_id') === 'cover') {
                // a return visit within the cover of a consultation already paid for: nothing to bill
                $cover = ClinicCover::find($business_id, $patient->id, $visit_date, $doctor_id);
                if ($cover['state'] != 'covers') {
                    return $this->fail($cover['message'] ?: __('clinic.cover_none'));
                }
                $covered_by = $cover['paying'];
                $package = $covered_by->package;
            } elseif ($packages->isNotEmpty()) {
                $package = $packages->get((int) $request->input('package_id'));
                if (! $package) {
                    return $this->fail(__('clinic.choose_package'));
                }
            }

            $already = ClinicQueue::activeCheckIn($business_id, $patient->id, $visit_date);
            if ($already) {
                return $this->fail(__('clinic.already_checked_in', ['no' => $already->queue_no]));
            }
        }

        // appointments: checking in a booked patient marks the booking as arrived
        $appointment = null;
        if ($type == 'opd' && $request->filled('appointment_id')) {
            $appointment = \App\ClinicAppointment::forBusiness($business_id)->open()
                ->where('contact_id', $patient->id)->whereDate('date', $visit_date)
                ->find($request->input('appointment_id'));
            if (! $appointment) {
                return $this->fail(__('clinic.appt_not_for_checkin'));
            }
        }

        $location_id = $request->input('location_id') ?: array_key_first(BusinessLocation::forDropdown($business_id, false)->toArray());

        try {
            DB::beginTransaction();

            $ref_count = $this->commonUtil->setAndGetReferenceCount('visit', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('visit', $ref_count, $business_id, 'VIS-');

            $visit = Visit::create([
                'business_id' => $business_id,
                'contact_id' => $patient->id,
                'location_id' => $location_id ?: null,
                'doctor_id' => $doctor_id,
                'package_id' => optional($package)->id,
                'subscription_period_id' => optional($plan_period)->id,
                'covered_by_visit_id' => optional($covered_by)->id,
                'appointment_id' => optional($appointment)->id,
                'queue_no' => $type == 'opd' ? ClinicQueue::nextQueueNo($business_id, $visit_date) : null,
                'queue_status' => $type == 'opd' ? 'waiting' : null,
                'checked_in_at' => $type == 'opd' ? now() : null,
                'type' => $type,
                'purpose' => $procedure_only ? \App\Utils\VisitFee::PROCEDURE : null,
                'status' => 'open',
                'visit_date' => $visit_date,
                'ref_no' => $ref_no,
                'opened_by' => $user_id,
                'notes' => $request->input('notes') ?: null,
            ]);

            //Bill the consultation now: the package price, or (no packages set
            //up) the default consultation fee. Consultations on a visit billed
            //here are never charged again.
            $fee_transaction = null;
            // a plan visit is already paid for by the month, a covered return visit by the first consultation
            if ($procedure_only) {
                // PosInnova: the procedures asked go on the bill now, done by the doctor later
                $proc_before = collect(\App\Utils\ClinicProcedures::book($proc_plan, (int) $business_id, $visit, (int) $patient->id, (int) $user_id, $location_id ?: null))->where('paid_before', true);
            } elseif ($type == 'opd' && ! empty($location_id) && ! $plan_period && ! $covered_by) {
                $fee_transaction = $this->chargeVisitFee($visit, $patient, $doctor_id, $package, $location_id, $user_id, $doctors);
            }
            if ($fee_transaction) {
                $visit->fee_transaction_id = $fee_transaction->id;
                // the fee may cover the patient's return visits for a while (the package's rules, copied)
                if ($package) {
                    ClinicCover::stamp($visit, $package);
                }
                $visit->save();
            }
            if ($appointment) {
                $appointment->status = 'checked_in';
                $appointment->visit_id = $visit->id;
                $appointment->confirmed_at = $appointment->confirmed_at ?? now();
                $appointment->confirmed_by = $appointment->confirmed_by ?? $user_id;
                $appointment->save();
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $this->fail(__('messages.something_went_wrong'));
        }

        $msg = $visit->queue_no
            ? __('clinic.checked_in_success', ['no' => $visit->queue_no, 'doctor' => optional($visit->doctor)->user_full_name ?: '-'])
            : __('lang_v1.visit_opened_success');
        if (! empty($proc_before) && $proc_before->isNotEmpty()) {
            $msg .= ' '.__('procedures.v_paid_before', ['names' => $proc_before->map(fn ($p) => e(\App\Utils\ClinicProcedures::displayName($p)))->implode(', ')]);
        }

        return redirect()
            ->action([\App\Http\Controllers\VisitController::class, 'show'], [$visit->id])
            ->with('status', ['success' => true, 'msg' => $msg]);
    }

    private function fail($msg)
    {
        return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $msg]);
    }

    public function show($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $visit = Visit::forBusiness($business_id)
            ->with(['patient.patientDetails', 'location', 'openedBy', 'doctor', 'package', 'feeTransaction', 'coveredBy', 'vitalsTakenBy'])
            ->findOrFail($id);

        $consultations = Consultation::forBusiness($business_id)
            ->where('visit_id', $visit->id)
            ->with(['consultedBy', 'prescriptions'])
            ->orderBy('created_at', 'desc')
            ->get();

        $pay_state = ClinicQueue::payState($visit);
        $pay_blocks = ClinicQueue::payGateBlocks($visit);
        // a paid visit whose fee covers return visits: how many have been used
        $cover_used = $visit->cover_until
            ? Visit::forBusiness($business_id)->where('covered_by_visit_id', $visit->id)->where('status', '!=', 'cancelled')->count() : 0;

        return view('visit.show')->with(compact('visit', 'consultations', 'pay_state', 'pay_blocks', 'cover_used'));
    }

    /** Vitals at the front desk: the form (after payment, before the doctor). */
    public function vitals($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('visit.record_vitals')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        $visit = Visit::forBusiness($business_id)->with(['patient.patientDetails', 'doctor', 'vitalsTakenBy'])->findOrFail($id);
        if ($visit->status != 'open') {
            return redirect()->action([self::class, 'show'], [$visit->id])
                ->with('status', ['success' => false, 'msg' => __('clinic.vit_visit_closed')]);
        }

        // the patient's last recorded vitals, from a visit or a consultation, to compare with
        $last = Visit::forBusiness($business_id)->where('contact_id', $visit->contact_id)->where('id', '!=', $visit->id)
            ->whereNotNull('vitals_taken_at')->orderByDesc('vitals_taken_at')->first();
        $last_consult = Consultation::forBusiness($business_id)->where('contact_id', $visit->contact_id)
            ->where('visit_id', '!=', $visit->id)
            ->where(function ($q) {
                $q->whereNotNull('vitals_weight')->orWhereNotNull('vitals_bp_systolic')->orWhereNotNull('vitals_temperature');
            })->orderByDesc('created_at')->first();
        if ($last_consult && (! $last || $last_consult->created_at->gt($last->vitals_taken_at))) {
            $last = new Visit(collect(Visit::VITALS)->mapWithKeys(fn ($f) => [$f => $last_consult->{$f}])->all());
            $last->vitals_taken_at = $last_consult->created_at;
        }
        $return = in_array(request()->input('return'), ['visit', 'visits', 'home', 'account', 'emergency']) ? request()->input('return') : 'visit';
        // PosInnova: a repeat check (App\Utils\VisitChecks): the checks so far, and the usual time to check again
        $checks = \App\Utils\VisitChecks::forVisit($visit->id);
        $repeat = $visit->hasVitals() && \App\Utils\VisitChecks::ready();
        $usual = $visit->type === 'emergency' ? \App\Utils\VisitChecks::usualFor($visit->triage_level) : null;

        return view('visit.vitals', compact('visit', 'last', 'return', 'checks', 'repeat', 'usual'));
    }

    /**
     * PosInnova: the observation chart on paper (every check since arrival, oldest first, crossed-out ones shown
     * struck through), with empty rows to go on by hand: a power cut, the ambulance to another hospital.
     */
    public function printChecks($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('visit.view') && ! auth()->user()->can('visit.record_vitals')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = request()->session()->get('user.business_id');
        $visit = Visit::forBusiness($business_id)->with(['patient.patientDetails', 'doctor'])->findOrFail($id);
        $checks = \App\Utils\VisitChecks::forVisit($visit->id);
        // nothing kept one by one yet (an old visit): its one set of signs
        if ($checks->isEmpty() && $visit->hasVitals()) {
            $c = new \App\VisitCheck(['observed_at' => $visit->vitals_taken_at, 'weight' => $visit->vitals_weight, 'height' => $visit->vitals_height,
                'bp_systolic' => $visit->vitals_bp_systolic, 'bp_diastolic' => $visit->vitals_bp_diastolic, 'temperature' => $visit->vitals_temperature,
                'pulse' => $visit->vitals_pulse, 'spo2' => $visit->vitals_spo2, 'resp_rate' => $visit->vitals_resp_rate, 'note' => $visit->vitals_note,
                'recorded_by' => $visit->vitals_taken_by]);
            $checks = collect([$c]);
        }
        $blank = request()->has('blank') ? max(0, min(30, (int) request()->input('blank'))) : ($visit->status === 'open' ? 8 : 0);

        return view('visit.print_checks', ['visit' => $visit, 'checks' => $checks, 'blank' => $blank, 'business' => \App\Business::find($business_id),
            'allergy' => \App\Utils\ClinicAllergies::summary(optional($visit->patient)->patientDetails)]);
    }

    public function saveVitals(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('visit.record_vitals')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');
        $visit = Visit::forBusiness($business_id)->findOrFail($id);
        if ($visit->status != 'open') {
            return redirect()->action([self::class, 'show'], [$visit->id])
                ->with('status', ['success' => false, 'msg' => __('clinic.vit_visit_closed')]);
        }

        // plausible human ranges: a typo (720 kg, 3.7 °C) is caught before the doctor reads it
        $request->validate([
            'vitals_weight' => 'nullable|numeric|min:0.5|max:400',
            'vitals_height' => 'nullable|numeric|min:20|max:260',
            'vitals_bp_systolic' => 'nullable|integer|min:40|max:300|required_with:vitals_bp_diastolic',
            'vitals_bp_diastolic' => 'nullable|integer|min:20|max:200|required_with:vitals_bp_systolic',
            'vitals_temperature' => 'nullable|numeric|min:30|max:45',
            'vitals_pulse' => 'nullable|integer|min:20|max:250',
            'vitals_spo2' => 'nullable|integer|min:50|max:100',
            'vitals_resp_rate' => 'nullable|integer|min:4|max:80',
            'vitals_note' => 'nullable|string|max:191',
            'check_every' => 'nullable|in:0,'.implode(',', \App\Utils\VisitChecks::EVERY),
        ], [], [
            'vitals_weight' => __('lang_v1.weight_kg'), 'vitals_height' => __('lang_v1.height_cm'),
            'vitals_bp_systolic' => __('lang_v1.systolic'), 'vitals_bp_diastolic' => __('lang_v1.diastolic'),
            'vitals_temperature' => __('lang_v1.temperature_c'), 'vitals_pulse' => __('lang_v1.pulse_bpm'), 'vitals_spo2' => __('lang_v1.spo2'), 'vitals_resp_rate' => __('coma.rr_label'),
        ]);
        // PosInnova: the coma score (App\Utils\ComaScore): a new reading each time one is given
        $coma = \App\Utils\ComaScore::read($request->all(), $coma_err);
        if ($coma_err) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $coma_err]);
        }
        $values = [];
        foreach (Visit::VITALS as $f) {
            $values[$f] = $request->filled($f) ? $request->input($f) : null;
        }
        if (! array_filter($values, fn ($v) => $v !== null) && ! $coma) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('clinic.vit_none_entered')]);
        }

        $first = ! $visit->hasVitals();
        $note = $request->filled('vitals_note') ? trim($request->input('vitals_note')) : null;
        $user_id = $request->session()->get('user.id');
        $msg = ['success' => true, 'msg' => __('clinic.vit_saved', ['name' => optional($visit->patient)->name])];
        $tell = [];
        $reading = $coma ? \App\Utils\ComaScore::record($business_id, $visit->contact_id, $coma, ['visit_id' => $visit->id], $user_id) : null;
        if (\App\Utils\VisitChecks::ready()) {
            // PosInnova: every save is a check of its own (App\Utils\VisitChecks); the visit shows the latest of each sign
            $check = null;
            \DB::transaction(function () use ($visit, $values, $note, $reading, $user_id, $request, &$check) {
                \App\Utils\VisitChecks::keepOld($visit);
                $check = \App\Utils\VisitChecks::record($visit, $values, $note, optional($reading)->id, $user_id);
                \App\Utils\VisitChecks::applyToVisit($visit);
                if ($request->has('check_every')) {
                    $visit->check_every_min = (int) $request->input('check_every') ?: null;
                }
                $visit->save();
            });
            if ($t = \App\Utils\VisitChecks::tellNow($check, \App\Utils\VisitChecks::age(optional(optional($visit->patient)->patientDetails)->date_of_birth))) {
                $tell[] = $t;
            }
        } else {
            $visit->fill($values);
            $visit->vitals_note = $note;
            $visit->vitals_taken_by = $user_id;
            $visit->vitals_taken_at = now();
            $visit->save();
        }
        $this->commonUtil->activityLog($visit, $first ? 'vitals_taken' : 'vitals_updated', null, ['ref_no' => $visit->ref_no]);
        if ($reading && ($t = \App\Utils\ComaScore::tellNow($reading))) {
            $tell[] = $t;
        }
        if ($tell) {
            $msg = ['success' => false, 'msg' => $msg['msg'].' '.implode(' ', $tell)];
        }
        switch ($request->input('return')) {
            case 'emergency':
                return redirect()->action([\App\Http\Controllers\ClinicEmergencyController::class, 'index'])->with('status', $msg);
            case 'visits':
                return redirect()->action([self::class, 'index'])->with('status', $msg);
            case 'home':
                return redirect()->action([\App\Http\Controllers\HomeController::class, 'index'])->with('status', $msg);
            case 'account':
                return redirect()->action([\App\Http\Controllers\ClinicAccountController::class, 'show'], [$visit->contact_id])->with('status', $msg);
        }

        return redirect()->action([self::class, 'show'], [$visit->id])->with('status', $msg);
    }

    /** POST visits/{id}/checks/{check}/strike: strike_reason. A check of the vital signs entered by mistake (App\Utils\VisitChecks). */
    public function strikeCheck(Request $request, $id, $check_id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('visit.record_vitals')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');
        $visit = Visit::forBusiness($business_id)->findOrFail($id);
        $check = \App\VisitCheck::where('business_id', $business_id)->where('visit_id', $visit->id)->findOrFail($check_id);
        $back = redirect()->to(action([self::class, 'show'], [$visit->id]).'#visit_checks');
        if ($err = \App\Utils\VisitChecks::strikeRefusal($check, auth()->user(), $request->input('strike_reason'))) {
            return $back->withInput()->with('status', ['success' => false, 'msg' => $err]);
        }
        \App\Utils\VisitChecks::strike($check, auth()->user(), $request->input('strike_reason'));
        $this->commonUtil->activityLog($visit, 'vitals_struck', null, ['ref_no' => $visit->ref_no]);

        return $back->with('status', ['success' => true, 'msg' => __('vchecks.struck_ok', ['time' => $check->observed_at->format('H:i')])]);
    }

    public function close($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.close')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            $visit = Visit::forBusiness($business_id)->findOrFail($id);

            if ($visit->status == 'open') {
                $visit->status = 'closed';
                $visit->closed_by = request()->session()->get('user.id');
                $visit->closed_at = now();
                if (in_array($visit->queue_status, ['waiting', 'with_doctor'])) {
                    $visit->queue_status = 'seen';
                    $visit->seen_at = $visit->seen_at ?? now();
                }
                $visit->save();
            }

            $output = [
                'success' => true,
                'msg' => __('lang_v1.visit_closed_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        if (request()->ajax()) {
            return $output;
        }

        return redirect()->action([\App\Http\Controllers\VisitController::class, 'index'])->with('status', $output);
    }

    /**
     * Cancel a check-in before the doctor has seen the patient (the patient
     * left, or was checked in by mistake). An unpaid check-in invoice is voided,
     * which needs hospital_charge.void; once the patient has paid anything the
     * money must go back through a sell return, so the check-in stays.
     */
    public function cancel($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $visit = Visit::forBusiness($business_id)->findOrFail($id);

        $output = $this->cancelCheckIn($visit, $business_id);

        if (request()->ajax()) {
            return $output;
        }

        return redirect()->action([self::class, 'show'], [$visit->id])->with('status', $output);
    }

    /**
     * PosInnova: the consultation fee of a visit (the doctor's own price when they have one, else the clinic's; a
     * package's price through its service). Null when there is nothing to charge. Used by check-in and when the
     * patient is moved to another doctor before being seen.
     */
    private function chargeVisitFee(Visit $visit, $patient, $doctor_id, $package, $location_id, $user_id, $doctors)
    {
        $business_id = $visit->business_id;
        $billing = new HospitalBillingUtil();
        // the doctor's own fee when they have one, else the clinic's price
        $fee = \App\Utils\ClinicFees::price($business_id, $doctor_id, $package);
        $doctor_name = $doctor_id ? ($doctors[$doctor_id] ?? null) : null;
        if ($package && $fee > 0) {
            $service = \App\Utils\ClinicServices::forPackage($package, $user_id);
            return $billing->chargePatientFee([
                'business_id' => $business_id,
                'contact_id' => $patient->id,
                'lines' => [['variation_id' => $service->id, 'product_id' => $service->product_id,
                    'quantity' => 1, 'unit_price' => $fee,
                    'note' => $visit->ref_no]],
                'charge_type' => 'consultation',
                'description' => implode(' · ', array_filter([__('clinic.package_product_name', ['name' => $package->name]), $doctor_name, $visit->ref_no])),
                'location_id' => $location_id,
                'visit_id' => $visit->id,
                'created_by' => $user_id,
                'reference_type' => 'visit',
            ]);
        } elseif (! $package) {
            $default_fee = $fee;
            if ($default_fee > 0) {
                return $billing->chargePatientFee([
                    'business_id' => $business_id,
                    'contact_id' => $patient->id,
                    'amount' => $default_fee,
                    'charge_type' => 'consultation',
                    'description' => implode(' · ', array_filter([__('lang_v1.consultation_fee'), $doctor_name, $visit->ref_no])),
                    'location_id' => $location_id,
                    'visit_id' => $visit->id,
                    'created_by' => $user_id,
                    'reference_type' => 'visit',
                ]);
            }
        }
    
        return null;
    }

    /**
     * PosInnova: POST visits/{id}/doctor (doctor_id): the patient waits for another doctor (the first was called away,
     * or the wrong one was chosen). Only before being seen. An unpaid fee follows the new doctor's price (the old
     * invoice is replaced); a fee already paid stays as it is.
     */
    public function changeDoctor(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('visit.create') && ! auth()->user()->can('visit.receive_patients')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = $request->session()->get('user.business_id');
        $visit = Visit::forBusiness($business_id)->with('patient', 'package')->findOrFail($id);
        $back = fn ($ok, $msg) => $request->ajax() ? ['success' => $ok, 'msg' => $msg]
            : redirect()->back()->with('status', ['success' => $ok, 'msg' => $msg]);
        if ($visit->status != 'open' || ! in_array($visit->queue_status, ['waiting', 'no_show'])) {
            return $back(false, __('clinic.chdoc_not_waiting'));
        }
        $doctors = \App\Utils\ClinicQueue::doctors($business_id);
        $doctor_id = (int) $request->input('doctor_id');
        if (! isset($doctors[$doctor_id])) {
            return $back(false, __('clinic.chdoc_choose'));
        }
        if ($doctor_id === (int) $visit->doctor_id) {
            return $back(true, __('clinic.chdoc_same'));
        }
        $old_doctor = $doctors[(int) $visit->doctor_id] ?? '-';
        $note = '';
        try {
            DB::beginTransaction();
            $tx = $visit->fee_transaction_id ? Transaction::where('business_id', $business_id)->find($visit->fee_transaction_id) : null;
            $new_fee = \App\Utils\ClinicFees::price($business_id, $doctor_id, $visit->package);
            // PosInnova: a price given to this patient (App\Utils\VisitFee) stays, whoever the doctor is
            $own_price = $tx && \App\Utils\PatientPrice::available()
                && DB::table('patient_price_changes')->where('business_id', $business_id)->where('kind', 'consult')->where('transaction_id', $tx->id)->exists();
            if ($tx && ! $own_price && ! $visit->subscription_period_id && ! $visit->covered_by_visit_id && abs((float) $tx->final_total - (float) $new_fee) > 0.009) {
                $paid = (float) $tx->payment_lines()->sum('amount');
                $blocked = $paid > 0.0001 || \App\Utils\ClinicInsurance::voidBlocker($tx->id);
                if ($blocked) {
                    $note = ' '.__('clinic.chdoc_fee_kept');
                } else {
                    $r = \App\Utils\ClinicInsurance::voidFor($business_id, $tx->id);
                    if ($r !== true) {
                        DB::rollBack();

                        return $back(false, is_array($r) ? ($r['msg'] ?? __('messages.something_went_wrong')) : __('messages.something_went_wrong'));
                    }
                    $r = (new TransactionUtil())->deleteSale($business_id, $tx->id);
                    if (isset($r['success']) && ! $r['success']) {
                        DB::rollBack();

                        return $back(false, $r['msg'] ?? __('messages.something_went_wrong'));
                    }
                    VisitCharge::where('business_id', $business_id)->where('reference_id', $tx->id)->where('reference_type', 'visit')->delete();
                    $visit->doctor_id = $doctor_id;
                    $fee = $this->chargeVisitFee($visit, $visit->patient, $doctor_id, $visit->package, $visit->location_id, auth()->id(), $doctors);
                    $visit->fee_transaction_id = optional($fee)->id;
                    $note = ' '.__('clinic.chdoc_fee_new', ['amount' => $this->commonUtil->num_f((float) $new_fee, true)]);
                }
            }
            $visit->doctor_id = $doctor_id;
            $visit->save();
            $this->commonUtil->activityLog($visit, 'doctor_changed', null, ['ref_no' => $visit->ref_no, 'from' => $old_doctor, 'to' => $doctors[$doctor_id]]);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('Change doctor File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $back(false, __('messages.something_went_wrong'));
        }

        return $back(true, __('clinic.chdoc_done', ['doctor' => $doctors[$doctor_id]]).$note);
    }

    private function cancelCheckIn(Visit $visit, $business_id)
    {
        // PosInnova: read again under lock and decided inside the transaction: the doctor may be saving at this very moment
        try {
            DB::beginTransaction();
            $output = $this->cancelLocked(Visit::lockForUpdate()->findOrFail($visit->id), $business_id);
            $output['success'] ? DB::commit() : DB::rollBack();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    /** Inside the transaction of cancelCheckIn: {success, msg}; anything but success is rolled back. */
    private function cancelLocked(Visit $visit, $business_id)
    {
        // PosInnova: also a patient already called in, as long as nothing was recorded for them
        if ($visit->status != 'open' || ! in_array($visit->queue_status, ['waiting', 'no_show', 'with_doctor'])) {
            return ['success' => false, 'msg' => __('clinic.cannot_cancel_checkin')];
        }
        if ($what = \App\Utils\VisitFee::recorded($visit)) {
            return ['success' => false, 'msg' => __('visitfee.cancel_recorded', ['what' => $what])];
        }
        // an emergency already with the doctor: only whoever may cancel charges
        if ($visit->type === 'emergency' && $visit->queue_status === 'with_doctor' && ! auth()->user()->can('hospital_charge.void')) {
            return ['success' => false, 'msg' => __('visitfee.cancel_emergency')];
        }
        // a procedure paid at an earlier visit goes back there, it is not cancelled with this check-in
        $asked = \App\Utils\ClinicProcedures::bookedOf($visit->id)->reject(fn ($p) => \App\Utils\ClinicProcedures::giveBack($p))->values();

        $transaction = $visit->fee_transaction_id
            ? Transaction::where('business_id', $business_id)->find($visit->fee_transaction_id)
            : null;
        $refunded = \App\Utils\ClinicProcedures::refunded($transaction);   // its money went back at the cashier: the bill stays with its return

        if ($transaction || $asked->whereNotNull('transaction_id')->isNotEmpty()) {
            // PosInnova: the person who made the check-in may undo her own mistake within 30 minutes, nothing paid
            // (checked just below); anyone else needs the right to void charges, and is told so
            $own = (int) $visit->opened_by === (int) auth()->id() && $visit->created_at && $visit->created_at->gt(now()->subMinutes(30));
            if (! auth()->user()->can('hospital_charge.void') && ! $own) {
                return ['success' => false, 'msg' => __('clinic.void_needs_permission').' '.__('clinic.void_ask_manager')];
            }
            foreach ($asked as $p) {
                if ($blocker = \App\Utils\ClinicProcedures::strikeBlocker($p)) {
                    return ['success' => false, 'msg' => $p->name.': '.$blocker];
                }
            }
        }
        if ($transaction && ! $refunded) {
            $paid = (float) $transaction->payment_lines()->sum('amount');
            if ($paid - \App\Utils\ClinicInsurance::legacyInsurerPaid($transaction->id) > 0.0001) {
                return ['success' => false, 'msg' => __('clinic.paid_cannot_void')];
            }
            // the insurer's part goes too, unless it was already claimed or paid
            if ($blocker = \App\Utils\ClinicInsurance::voidBlocker($transaction->id)) {
                return ['success' => false, 'msg' => $blocker];
            }
        }

        if ($transaction && ! $refunded) {
            $result = \App\Utils\ClinicInsurance::voidFor($business_id, $transaction->id);
            if ($result !== true) {
                return $result;
            }
            $result = (new TransactionUtil())->deleteSale($business_id, $transaction->id);
            if (isset($result['success']) && ! $result['success']) {
                return $result;
            }
            VisitCharge::where('business_id', $business_id)->where('reference_id', $transaction->id)
                ->where('reference_type', 'visit')->delete();
        }
        if ($transaction) {
            // nothing is billed any more: should the doctor save after all, the visit is opened again with its fee to type
            $visit->fee_transaction_id = null;
            $visit->package_id = $visit->subscription_period_id ? $visit->package_id : null;
        }
        foreach ($asked as $p) {
            \App\Utils\ClinicProcedures::strike($p, __('clinic.checkin_cancelled'), (int) request()->session()->get('user.id'));
        }

        if ($visit->appointment_id) {
            \App\ClinicAppointment::where('id', $visit->appointment_id)->where('status', 'checked_in')
                ->update(['status' => 'confirmed', 'visit_id' => null]);
        }

        $visit->status = 'cancelled';
        $visit->queue_status = 'cancelled';
        $visit->closed_by = request()->session()->get('user.id');
        $visit->closed_at = now();
        $visit->save();

        $this->commonUtil->activityLog($visit, 'checkin_cancelled', null, [
            'ref_no' => $visit->ref_no,
            'voided_invoice' => $refunded ? null : optional($transaction)->invoice_no,
        ]);

        return ['success' => true, 'msg' => __('clinic.checkin_cancelled')];
    }
}
