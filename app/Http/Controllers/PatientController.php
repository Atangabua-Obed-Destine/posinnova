<?php

namespace App\Http\Controllers;

use App\Business;
use App\Contact;
use App\PatientDetail;
use App\Transaction;
use App\Utils\ContactUtil;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;
use App\Events\ContactCreatedOrModified;

/**
 * Patients (hospital module).
 *
 * A patient is an ordinary customer contact (type='customer', is_patient=1)
 * with a 1:1 patient_details row holding the clinical fields. This controller
 * reuses ContactUtil for the contact side and manages patient_details + the
 * auto-generated file number alongside.
 *
 * Every action is gated by `hospital` being in enabled_modules (the middleware
 * group) plus the granular patient.* permission.
 */
class PatientController extends Controller
{
    protected $commonUtil;

    protected $contactUtil;

    protected $transactionUtil;

    protected $moduleUtil;

    public function __construct(
        Util $commonUtil,
        ModuleUtil $moduleUtil,
        TransactionUtil $transactionUtil,
        ContactUtil $contactUtil
    ) {
        $this->commonUtil = $commonUtil;
        $this->contactUtil = $contactUtil;
        $this->moduleUtil = $moduleUtil;
        $this->transactionUtil = $transactionUtil;
    }

    /**
     * Ensure the hospital module is enabled, else 404.
     */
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

        if (! auth()->user()->can('patient.view') && ! auth()->user()->can('patient.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            $query = Contact::leftjoin('patient_details AS pd', 'contacts.id', '=', 'pd.contact_id')
                ->where('contacts.business_id', $business_id)
                ->onlyPatients()
                ->select([
                    'contacts.id',
                    'contacts.name',
                    'contacts.mobile',
                    'contacts.contact_status',
                    'contacts.is_default',
                    'pd.file_number',
                    'pd.sex',
                    'pd.blood_group',
                    'pd.date_of_birth',
                    'pd.dob_estimated',
                    'pd.insurance_provider',
                ]);

            if (! empty(request()->input('contact_status'))) {
                $query->where('contacts.contact_status', request()->input('contact_status'));
            }

            if (! empty(request()->input('sex'))) {
                $query->where('pd.sex', request()->input('sex'));
            }

            return DataTables::of($query)
                ->addColumn('age', function ($row) {
                    if (empty($row->date_of_birth)) {
                        return '';
                    }

                    // an age given instead of a birth date is marked as approximate
                    return ($row->dob_estimated ? '≈ ' : '').\Carbon::parse($row->date_of_birth)->age;
                })
                ->editColumn('name', function ($row) {
                    $name = e($row->name);
                    if ($row->contact_status == 'inactive') {
                        $name .= ' <small class="label pull-right bg-red no-print">'.__('lang_v1.inactive').'</small>';
                    }

                    return $name;
                })
                ->editColumn('file_number', function ($row) {
                    return $row->file_number ?: '<span class="text-muted">-</span>';
                })
                ->addColumn('action', function ($row) {
                    $html = '<div class="btn-group">
                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info tw-w-max dropdown-toggle"
                            data-toggle="dropdown" aria-expanded="false">'.
                            __('messages.actions').
                            '<span class="caret"></span></button>
                        <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                    if (auth()->user()->can('patient.view')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PatientController::class, 'show'], [$row->id]).'"><i class="fas fa-eye" aria-hidden="true"></i> '.__('messages.view').'</a></li>';
                    }
                    if (auth()->user()->can('patient.update')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PatientController::class, 'edit'], [$row->id]).'" class="edit_patient_button"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</a></li>';
                    }
                    if (! $row->is_default && auth()->user()->can('patient.delete')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\PatientController::class, 'destroy'], [$row->id]).'" class="delete_patient_button"><i class="glyphicon glyphicon-trash"></i> '.__('messages.delete').'</a></li>';
                    }

                    $html .= '</ul></div>';

                    return $html;
                })
                ->removeColumn('id')
                ->removeColumn('is_default')
                ->removeColumn('contact_status')
                ->removeColumn('date_of_birth')
                ->rawColumns(['name', 'file_number', 'action'])
                ->make(true);
        }

        return view('patient.index');
    }

    public function create()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('patient.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\PatientController::class, 'index']));
        }

        $business = Business::find($business_id);
        $next_file_number = $this->previewNextFileNumber($business);

        return view('patient.create')
            ->with(compact('next_file_number'));
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('patient.create')) {
            abort(403, 'Unauthorized action.');
        }

        if ($age_error = $this->ageError($request)) {
            return $age_error;
        }
        if ($missing = $this->requiredError($request)) {
            return $missing;
        }
        // PosInnova: the same person already has a file? Reception sees it before a second file is opened
        if (! $request->boolean('not_duplicate') && ($dups = $this->possibleDuplicates($request, $request->session()->get('user.business_id')))) {
            return redirect()->back()->withInput($request->except('portal_pin'))->with('dup_matches', $dups)
                ->with('status', ['success' => false, 'msg' => __('clinic.dup_found')]);
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse();
            }

            $input = $request->only([
                'prefix', 'first_name', 'middle_name', 'last_name', 'mobile',
                'landline', 'alternate_number', 'email', 'city', 'state', 'country',
                'address_line_1', 'address_line_2', 'zip_code',
            ]);

            $name_array = array_filter([
                $input['prefix'] ?? null,
                $input['first_name'] ?? null,
                $input['middle_name'] ?? null,
                $input['last_name'] ?? null,
            ]);
            $input['name'] = trim(implode(' ', $name_array));

            $input['type'] = 'customer';
            $input['is_patient'] = 1;
            $input['contact_type'] = 'individual';
            $input['business_id'] = $business_id;
            $input['created_by'] = $request->session()->get('user.id');

            //PosInnova: portal PIN, always made by the system (temporary: the patient chooses his own at
            //his first sign-in); shown once to reception and sent to the patient's WhatsApp.
            $portal_pin = PatientDetail::generatePin();

            $ins_choice = $request->filled('insurer_id') ? \App\ClinicInsurer::forBusiness($business_id)->find($request->input('insurer_id')) : null;

            DB::beginTransaction();

            $output = $this->contactUtil->createNewContact($input);
            $contact = $output['data'];

            //Generate file number atomically and create the clinical row.
            $file_number = $this->generateFileNumber($business_id);

            [$dob, $dob_estimated] = $this->dobFromRequest($request);
            $details = PatientDetail::create($this->contactPerson($request) + [
                'contact_id' => $contact->id,
                'business_id' => $business_id,
                'file_number' => $file_number,
                'date_of_birth' => $dob,
                'dob_estimated' => $dob_estimated,
                'sex' => $request->input('sex') ?: null,
                'blood_group' => $request->input('blood_group') ?: null,
                'occupation' => mb_substr(trim((string) $request->input('occupation')), 0, 120) ?: null,
                'marital_status' => in_array($request->input('marital_status'), \App\PatientDetail::MARITAL_STATUSES, true) ? $request->input('marital_status') : null,
                'known_allergies' => $request->input('known_allergies') ?: null,
                'next_of_kin_name' => $request->input('next_of_kin_name') ?: null,
                'next_of_kin_phone' => $request->input('next_of_kin_phone') ?: null,
                'next_of_kin_relationship' => $request->input('next_of_kin_relationship') ?: null,
                'insurer_id' => optional($ins_choice)->id,
                'insurance_provider' => $ins_choice ? $ins_choice->name : (trim((string) $request->input('insurance_provider')) ?: null),
                'insurance_number' => $request->input('insurance_number') ?: null,
                'insurance_coverage_pct' => $request->filled('insurance_coverage_pct') ? $this->commonUtil->num_uf($request->input('insurance_coverage_pct')) : null,
                'insurance_expiry_date' => $request->filled('insurance_expiry_date') ? $request->input('insurance_expiry_date') : null,
                'notes' => $request->input('notes') ?: null,
            ]);
            $details->setPortalPin($portal_pin);
            // every patient agrees to the automatic WhatsApp messages about appointments (STOP ends them)
            $details->setWhatsappConsent(true);
            $details->whatsapp_language = in_array($request->input('whatsapp_language'), ['en', 'fr']) ? $request->input('whatsapp_language') : null;
            // PosInnova step 3: "no known allergy" ticked
            if ($request->boolean('no_known_allergies')) {
                $details->markNoAllergy(auth()->id());
            } elseif (trim((string) $details->known_allergies) !== '') {
                $details->allergies_checked_at = now();
                $details->allergies_checked_by = auth()->id();
            }
            $details->save();

            event(new ContactCreatedOrModified($input, 'added'));
            $this->contactUtil->activityLog($contact, 'added');

            DB::commit();

            // the patient's portal sign-in on his WhatsApp (when the clinic sends it and he agreed)
            $wa = \App\Utils\ClinicWhatsApp::sendPortalAccess($contact, $portal_pin, $request->session()->get('user.id'));

            $output = [
                'success' => true,
                'msg' => __('lang_v1.patient_added_success').'. '.__('clinic.portal_pin_saved', ['file' => $file_number, 'pin' => $portal_pin])
                    .($wa['status'] === 'sent' ? ' '.__('clinic.pa_sent_short') : ''),
                'id' => $contact->id,
                'wa_status' => $wa['status'],
                // for the quick registration at check-in: the new patient goes straight into the search box
                'name' => $contact->name,
                'file_number' => $file_number,
                'pin' => $portal_pin,
                'text' => $contact->name.' ('.implode(' · ', array_filter([$file_number, $contact->mobile])).')',
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        if ($request->ajax()) {
            return $output;
        }

        //PosInnova: open the new patient's file, where the file number and PIN stay on screen
        //(a toast vanished before reception could read them out) next to "Check in patient".
        if (! empty($output['success']) && ! empty($output['id'])) {
            return redirect()
                ->action([\App\Http\Controllers\PatientController::class, 'show'], [$output['id']])
                ->with('status', $output)
                ->with('patient_created', ['file' => $file_number, 'pin' => $portal_pin, 'wa' => $wa['status'], 'wa_error' => $wa['error'],
                    'wa_link' => \App\Utils\ClinicWhatsApp::manualLink($wa['to'], $wa['text'])]);
        }

        return redirect()
            ->action([\App\Http\Controllers\PatientController::class, 'index'])
            ->with('status', $output);
    }

    /**
     * PosInnova (safety step 4): a patient marked deceased by mistake (wrong patient on a morgue intake or a
     * discharge) is unmarked, with a reason kept in the activity log.
     */
    public function notDeceased(Request $request, $id)
    {
        if (! auth()->user()->can('patient.update') && ! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = (int) $request->session()->get('user.business_id');
        $contact = Contact::where('business_id', $business_id)->onlyPatients()->findOrFail($id);
        $reason = trim((string) $request->input('reason'));
        if (mb_strlen($reason) < 5) {
            return redirect()->back()->with('status', ['success' => false, 'msg' => __('checks.void_reason_required')]);
        }
        $was = \App\Utils\Deceased::at($business_id, $contact->id);
        \App\Utils\Deceased::unmark($business_id, $contact->id);
        $this->commonUtil->activityLog($contact, 'not_deceased', null, ['was' => optional($was)->toDateTimeString(), 'reason' => $reason]);

        return redirect()->back()->with('status', ['success' => true, 'msg' => __('checks.not_deceased_done')]);
    }

    public function show($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('patient.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $contact = Contact::where('business_id', $business_id)
            ->onlyPatients()
            ->with(['patientDetails', 'patientDetails.mother'])
            ->findOrFail($id);

        $contact_info = $this->contactUtil->getContactInfo($business_id, $id);

        $view_type = request()->get('view', 'info');

        $activities = Activity::forSubject($contact)
            ->with(['causer', 'subject'])
            ->latest()
            ->get();

        //Hospital module data (visits + prescriptions) — only when those tables/relations exist.
        $visits = \App\Visit::forBusiness($business_id)
            ->where('contact_id', $contact->id)
            ->with('location')
            ->orderBy('visit_date', 'desc')
            ->get();

        $prescriptions = \App\ConsultationPrescription::whereHas('consultation', function ($q) use ($business_id, $contact) {
            $q->where('business_id', $business_id)->where('contact_id', $contact->id);
        })
            ->with(['product', 'variation', 'consultation'])
            ->orderBy('created_at', 'desc')
            ->get();
        \App\Utils\Dispensing::attach($prescriptions);

        $lab_requests = \App\LabRequest::forBusiness($business_id)
            ->where('contact_id', $contact->id)
            ->with('lines')
            ->orderBy('requested_at', 'desc')
            ->get();

        $imaging_requests = \App\ImagingRequest::forBusiness($business_id)
            ->where('contact_id', $contact->id)
            ->orderBy('requested_at', 'desc')
            ->get();

        $admissions = \App\Admission::forBusiness($business_id)
            ->where('contact_id', $contact->id)
            ->with(['ward', 'bed'])
            ->orderBy('admission_date', 'desc')
            ->get();

        //Billing: outstanding due (= customer due) + the patient's charge transactions.
        $total_invoice = $contact_info->total_invoice ?? 0;
        $invoice_received = $contact_info->invoice_received ?? 0;
        $total_due = $total_invoice - $invoice_received;

        $charge_transactions = \App\Transaction::where('business_id', $business_id)
            ->where('contact_id', $contact->id)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->orderBy('transaction_date', 'desc')
            ->get();

        //Patient 360° timeline — merge every clinical & financial event into one stream.
        $timeline = collect();
        foreach ($visits as $v) {
            $timeline->push(['t' => $v->visit_date, 'icon' => 'fa-stethoscope', 'cls' => 'sky', 'title' => __('lang_v1.visit_type_' . $v->type), 'sub' => optional($v->location)->name, 'url' => auth()->user()->can('visit.view') ? action([\App\Http\Controllers\VisitController::class, 'show'], [$v->id]) : null]);
        }
        foreach ($prescriptions as $rx) {
            $timeline->push(['t' => optional($rx->consultation)->created_at, 'icon' => 'fa-pills', 'cls' => 'indigo', 'title' => __('lang_v1.prescription') . ': ' . $rx->displayName(), 'sub' => trim(($rx->dosage ?? '') . ' ' . ($rx->frequency ?? '')), 'url' => null]);
        }
        foreach ($lab_requests as $lr) {
            $timeline->push(['t' => $lr->requested_at, 'icon' => 'fa-vial', 'cls' => 'amber', 'title' => __('lang_v1.lab_request') . ' · ' . $lr->ref_no, 'sub' => __('lang_v1.lab_status_' . $lr->status), 'url' => auth()->user()->can('lab_request.view') ? action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lr->id]) : null]);
        }
        foreach ($imaging_requests as $ir) {
            $timeline->push(['t' => $ir->requested_at, 'icon' => 'fa-x-ray', 'cls' => 'purple', 'title' => __('lang_v1.imaging') . ' · ' . $ir->ref_no, 'sub' => $ir->status, 'url' => auth()->user()->can('imaging_request.view') ? action([\App\Http\Controllers\ImagingController::class, 'show'], [$ir->id]) : null]);
        }
        foreach ($admissions as $a) {
            $timeline->push(['t' => $a->admission_date, 'icon' => 'fa-procedures', 'cls' => 'green', 'title' => __('lang_v1.admission') . ' · ' . optional($a->ward)->name, 'sub' => $a->discharge_date ? __('lang_v1.admission_status_' . $a->status) : __('lang_v1.currently_admitted'), 'url' => auth()->user()->can('admission.view') ? action([\App\Http\Controllers\AdmissionController::class, 'show'], [$a->id]) : null]);
        }
        // PosInnova: procedures done in the room (App\Utils\ClinicProcedures), in a consultation or without one
        if (\App\Utils\ClinicProcedures::available()) {
            foreach (\App\PatientProcedure::forBusiness($business_id)->where('contact_id', $contact->id)->whereNotNull('done_at')->whereNull('struck_at')->with('doneBy')->get() as $pp) {
                $timeline->push(['t' => $pp->done_at, 'icon' => 'fa-user-md', 'cls' => 'rose', 'title' => __('procedures.procedure') . ' · ' . \App\Utils\ClinicProcedures::displayName($pp), 'sub' => trim((string) optional($pp->doneBy)->user_full_name),
                    'url' => $pp->consultation_id ? (auth()->user()->can('consultation.view_all') || (int) $pp->done_by === (int) auth()->id() ? url('consultations/' . $pp->consultation_id) : null) : ($pp->visit_id && auth()->user()->can('visit.view') ? url('visits/' . $pp->visit_id) : null)]);
            }
        }
        // and those paid, not done yet
        foreach (\App\Utils\ClinicProcedures::paidWaiting((int) $business_id, (int) $contact->id) as $pp) {
            $timeline->push(['t' => $pp->booked_at ?: $pp->created_at, 'icon' => 'fa-user-md', 'cls' => 'amber', 'title' => __('procedures.procedure') . ' · ' . \App\Utils\ClinicProcedures::displayName($pp), 'sub' => __('procedures.paid_to_do'),
                'url' => $pp->visit_id && auth()->user()->can('visit.view') ? url('visits/' . $pp->visit_id) : null]);
        }
        // PosInnova: operations (App\Utils\TheatreSafety), for those who care for the patient
        if (\App\Utils\TheatreSafety::maySee()) {
            foreach (\App\TheatreBooking::forBusiness($business_id)->where('contact_id', $contact->id)->where('status', '!=', 'cancelled')->with('surgeon')->get() as $op) {
                $timeline->push(['t' => $op->started_at ?: $op->scheduled_at, 'icon' => 'fa-cut', 'cls' => 'rose', 'title' => __('theatre.operation') . ' · ' . ($op->done_name ?: $op->procedure_name) . ($op->side && $op->side !== 'none' ? ' (' . __('theatre.side_' . $op->side) . ')' : ''),
                    'sub' => trim(($op->status === 'completed' ? __('theatre.o_' . ($op->outcome ?: 'done')) : __('lang_v1.theatre_status_' . $op->status)) . ' · ' . trim((string) optional($op->surgeon)->user_full_name), ' ·'), 'url' => url('theatre/' . $op->id)]);
            }
        }
        // PosInnova: the pieces taken in an operation (App\Utils\TissueCare)
        if (\App\Utils\TissueCare::on($business_id) && \App\Utils\TissueCare::maySee()) {
            foreach (\App\TissueSample::forBusiness($business_id)->where('contact_id', $contact->id)->where(fn ($q) => $q->whereNull('close_reason')->orWhere('close_reason', '!=', 'mistake'))->with(\App\Utils\TissueCare::WITH)->get() as $ts) {
                $timeline->push(['t' => $ts->taken_at, 'icon' => 'fa-microscope', 'cls' => 'amber', 'title' => __('tissue.piece_taken') . ' · ' . $ts->piece, 'sub' => \App\Utils\TissueCare::line($ts), 'url' => url('theatre/' . $ts->theatre_booking_id) . '#th_samples']);
            }
        }
        // PosInnova: physiotherapy (App\Utils\PhysioCare); what the dentist does is a procedure, already there
        if (\App\Utils\PhysioCare::ready() && \App\Utils\PhysioCare::mayLook()) {
            foreach (\App\PhysioCourse::forBusiness($business_id)->where('contact_id', $contact->id)->get() as $pc) {
                $timeline->push(['t' => $pc->started_on ?: $pc->created_at, 'icon' => 'fa-walking', 'cls' => 'amber', 'title' => __('physio.menu') . ' · ' . \App\Utils\PhysioCare::partWords($pc), 'sub' => $pc->outcome ? __('physio.o_' . $pc->outcome) : __('physio.st_' . $pc->status), 'url' => url('physio/' . $pc->id)]);
            }
        }
        // PosInnova: a wound infected after an operation (App\Utils\WoundCare)
        if (\App\Utils\WoundCare::ready() && \App\Utils\WoundCare::maySee()) {
            foreach (\App\WoundFollow::forBusiness($business_id)->where('contact_id', $contact->id)->whereNotNull('infected_on')->with('booking')->get() as $wf) {
                $timeline->push(['t' => $wf->infected_on, 'icon' => 'fa-band-aid', 'cls' => 'rose', 'title' => __('wound.l_treat', ['depth' => __('wound.d_' . $wf->depth), 'date' => $wf->infected_on->format('d/m/Y')]),
                    'sub' => implode(' · ', array_filter([optional($wf->booking)->procedure_name, $wf->germ, $wf->healed_on ? __('wound.l_healed', ['date' => $wf->healed_on->format('d/m/Y')]) : null])), 'url' => url('theatre/' . $wf->theatre_booking_id) . '#th_wound']);
            }
        }
        // PosInnova: an operation asked for, without a day yet (App\Utils\SurgeryPlan)
        if (\App\Utils\SurgeryPlan::on($business_id) && \App\Utils\TheatreSafety::maySee()) {
            foreach (\App\Utils\SurgeryPlan::waitingList($business_id, $contact->id) as $oq) {
                $timeline->push(['t' => $oq->asked_at, 'icon' => 'fa-calendar-plus', 'cls' => 'amber', 'title' => __('oppre.needs', ['op' => $oq->procedure_name]), 'sub' => $oq->waiting ? __('oppre.wait_for') . ' ' . __('oppre.wt_' . $oq->waiting) : __('oppre.no_day'),
                    'url' => \App\Utils\TheatreSafety::mayPlan() ? url('theatre/before') . '#ask' . $oq->id : null]);
            }
        }
        // PosInnova: the blood received (App\Utils\BloodCare)
        if (\App\Utils\BloodBank::on($business_id) && \App\Utils\BloodCare::maySee()) {
            foreach (\App\BloodIssue::forBusiness($business_id)->where('contact_id', $contact->id)->whereNotNull('started_at')->with('bag')->get() as $bi) {
                $timeline->push(['t' => $bi->started_at, 'icon' => 'fa-tint', 'cls' => 'rose', 'title' => __('blood.transfusion') . ' · ' . __('blood.p_' . $bi->bag->product) . ' ' . $bi->bag->blood_group,
                    'sub' => trim(__('blood.is_' . $bi->status) . ($bi->reaction_at ? ' · ' . __('blood.reaction') : '')), 'url' => url('blood-bank/requests/' . $bi->request_id)]);
            }
        }
        //PosInnova: bills only for roles with "View patient bills"
        if (! auth()->user()->can('patient.view_bill')) {
            $charge_transactions = collect();
            $total_due = 0;
        }
        foreach ($charge_transactions as $ct) {
            $timeline->push(['t' => $ct->transaction_date, 'icon' => 'fa-file-invoice-dollar', 'cls' => 'rose', 'title' => __('lang_v1.bill') . ' · ' . $ct->invoice_no, 'sub' => $ct->payment_status, 'url' => null]);
        }
        $timeline = $timeline->filter(fn ($e) => ! empty($e['t']))->sortByDesc('t')->values();

        return view('patient.show')
            ->with(compact('contact', 'contact_info', 'view_type', 'activities', 'visits', 'prescriptions', 'lab_requests', 'imaging_requests', 'admissions', 'total_due', 'charge_transactions', 'timeline'));
    }

    public function edit($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('patient.update')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse();
        }

        $contact = Contact::where('business_id', $business_id)
            ->onlyPatients()
            ->with('patientDetails')
            ->findOrFail($id);

        return view('patient.edit')
            ->with(compact('contact'));
    }

    public function update(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('patient.update')) {
            abort(403, 'Unauthorized action.');
        }

        if ($age_error = $this->ageError($request)) {
            return $age_error;
        }
        if ($missing = $this->requiredError($request)) {
            return $missing;
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse();
            }

            $contact = Contact::where('business_id', $business_id)
                ->onlyPatients()
                ->findOrFail($id);

            $input = $request->only([
                'prefix', 'first_name', 'middle_name', 'last_name', 'mobile',
                'landline', 'alternate_number', 'email', 'city', 'state', 'country',
                'address_line_1', 'address_line_2', 'zip_code',
            ]);

            $name_array = array_filter([
                $input['prefix'] ?? null,
                $input['first_name'] ?? null,
                $input['middle_name'] ?? null,
                $input['last_name'] ?? null,
            ]);
            $input['name'] = trim(implode(' ', $name_array));

            //PosInnova: a new portal PIN ("Give a new PIN" ticked), made by the system, only for a role
            //allowed to reset one; otherwise the current PIN stays.
            $new_pin = $request->boolean('portal_pin_new') && auth()->user()->can('patient.reset_portal_pin')
                ? PatientDetail::generatePin() : '';

            $ins_choice = $request->filled('insurer_id') ? \App\ClinicInsurer::forBusiness($business_id)->find($request->input('insurer_id')) : null;

            DB::beginTransaction();

            foreach ($input as $key => $value) {
                $contact->$key = $value;
            }
            $contact->save();

            [$dob, $dob_estimated] = $this->dobFromRequest($request, PatientDetail::where('contact_id', $contact->id)->first());
            $clinical = $this->contactPerson($request) + [
                'date_of_birth' => $dob,
                'dob_estimated' => $dob_estimated,
                'sex' => $request->input('sex') ?: null,
                'blood_group' => $request->input('blood_group') ?: null,
                'occupation' => mb_substr(trim((string) $request->input('occupation')), 0, 120) ?: null,
                'marital_status' => in_array($request->input('marital_status'), \App\PatientDetail::MARITAL_STATUSES, true) ? $request->input('marital_status') : null,
                'known_allergies' => $request->input('known_allergies') ?: null,
                'next_of_kin_name' => $request->input('next_of_kin_name') ?: null,
                'next_of_kin_phone' => $request->input('next_of_kin_phone') ?: null,
                'next_of_kin_relationship' => $request->input('next_of_kin_relationship') ?: null,
                'insurer_id' => optional($ins_choice)->id,
                'insurance_provider' => $ins_choice ? $ins_choice->name : (trim((string) $request->input('insurance_provider')) ?: null),
                'insurance_number' => $request->input('insurance_number') ?: null,
                'insurance_coverage_pct' => $request->filled('insurance_coverage_pct') ? $this->commonUtil->num_uf($request->input('insurance_coverage_pct')) : null,
                'insurance_expiry_date' => $request->filled('insurance_expiry_date') ? $request->input('insurance_expiry_date') : null,
                'notes' => $request->input('notes') ?: null,
            ];

            $details = PatientDetail::firstOrNew(['contact_id' => $contact->id]);
            $details->business_id = $business_id;
            //Preserve any previously generated file number; generate if missing.
            if (empty($details->file_number)) {
                $details->file_number = $this->generateFileNumber($business_id);
            }
            foreach ($clinical as $key => $value) {
                $details->$key = $value;
            }
            if ($new_pin !== '') {
                $details->setPortalPin($new_pin);
            }
            // the WhatsApp messages stay on; a patient who replied STOP is only switched back on when he asks
            // (reception ticks "turn back on"); a file that never had the row agrees, like every patient
            if (! $details->exists || ! $details->whatsapp_opt_out_at || $request->boolean('whatsapp_resume')) {
                $details->setWhatsappConsent(true);
            }
            $details->whatsapp_language = in_array($request->input('whatsapp_language'), ['en', 'fr']) ? $request->input('whatsapp_language') : null;
            // PosInnova emergency: an unidentified patient now has a real name and details
            if ($details->is_unidentified && $request->boolean('identified')) {
                $details->is_unidentified = 0;
                $details->identified_at = now();
            }
            // PosInnova step 3: "no known allergy" ticked; unticked with nothing typed → not asked
            if ($request->has('allergy_form')) {
                if ($request->boolean('no_known_allergies')) {
                    $details->markNoAllergy(auth()->id());
                } elseif (trim((string) $details->known_allergies) === '' && $details->allergy_status === 'none') {
                    $details->allergy_status = 'unknown';
                }
                if ($details->isDirty('known_allergies') && trim((string) $details->known_allergies) !== '') {
                    $details->allergies_checked_at = now();
                    $details->allergies_checked_by = auth()->id();
                }
            }
            $details->save();

            $this->contactUtil->activityLog($contact, 'edited');
            if ($new_pin !== '') {
                $this->contactUtil->activityLog($contact, 'portal_pin_reset');
            }

            DB::commit();

            // a new PIN: on the patient's WhatsApp too (when the clinic sends it and he agreed)
            $wa = $new_pin !== '' ? \App\Utils\ClinicWhatsApp::sendPortalAccess($contact->fresh(), $new_pin, $request->session()->get('user.id')) : null;
            $output = [
                'success' => true,
                'msg' => __('lang_v1.patient_updated_success')
                    .($new_pin !== '' ? '. '.__('clinic.portal_pin_saved', ['file' => $details->file_number, 'pin' => $new_pin]) : '')
                    .($wa && $wa['status'] === 'sent' ? ' '.__('clinic.pa_sent_short') : ''),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        if ($request->ajax()) {
            return $output;
        }

        return redirect()
            ->action([\App\Http\Controllers\PatientController::class, 'index'])
            ->with('status', $output);
    }

    public function destroy($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('patient.delete')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            try {
                $business_id = request()->session()->get('user.business_id');

                //Block deletion if the patient has any transactions (sales, visits, etc.)
                $count = Transaction::where('business_id', $business_id)
                    ->where('contact_id', $id)
                    ->count();

                if ($count == 0) {
                    $contact = Contact::where('business_id', $business_id)
                        ->onlyPatients()
                        ->findOrFail($id);

                    if (! $contact->is_default) {
                        $this->contactUtil->activityLog($contact, 'contact_deleted', [
                            'id' => $contact->id,
                            'name' => $contact->name,
                        ]);

                        PatientDetail::where('contact_id', $contact->id)->delete();
                        $contact->delete();
                    }

                    $output = [
                        'success' => true,
                        'msg' => __('lang_v1.patient_deleted_success'),
                    ];
                } else {
                    $output = [
                        'success' => false,
                        'msg' => __('lang_v1.you_cannot_delete_this_patient'),
                    ];
                }
            } catch (\Exception $e) {
                \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

                $output = [
                    'success' => false,
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }

    /**
     * Select2 AJAX search for patients (used by the visit/consultation pickers).
     */
    public function search()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('patient.view') && ! auth()->user()->can('visit.create')) {
            abort(403, 'Unauthorized action.');
        }

        $term = request()->input('q', '');
        $business_id = request()->session()->get('user.business_id');

        $patients = Contact::leftjoin('patient_details AS pd', 'contacts.id', '=', 'pd.contact_id')
            ->where('contacts.business_id', $business_id)
            ->onlyPatients()
            ->where(function ($q) use ($term) {
                $q->where('contacts.name', 'like', "%{$term}%")
                    ->orWhere('contacts.mobile', 'like', "%{$term}%")
                    ->orWhere('pd.file_number', 'like', "%{$term}%");
            })
            ->select([
                'contacts.id',
                'contacts.name',
                'contacts.mobile',
                'pd.file_number',
                'pd.contact_person_name',
                'pd.contact_person_relationship',
                'pd.sex',
            ])
            ->limit(20)
            ->get();

        $results = $patients->map(function ($p) {
            $label = $p->name;
            // a child's number is the parent's: say whose it is
            $via = \App\Utils\ClinicFamily::line($p->contact_person_name, $p->contact_person_relationship);
            $meta = array_filter([$p->file_number, $p->mobile, $via ? __('clinic.cp_via', ['line' => $via]) : null]);
            if (! empty($meta)) {
                $label .= ' ('.implode(' · ', $meta).')';
            }

            return ['id' => $p->id, 'text' => $label, 'sex' => $p->sex];
        });

        return response()->json(['results' => $results]);
    }

    /**
     * PosInnova: first name and mobile are required on the form; the server checks them too, so a
     * request without them gets a message instead of a database error (contacts.mobile is NOT NULL).
     */
    private function requiredError(Request $request)
    {
        // "someone else answers this number": who it is is required
        if ($request->input('phone_owner') === 'other' && trim((string) $request->input('contact_person_name')) === '') {
            $output = ['success' => false, 'msg' => __('clinic.cp_name_required')];
            if ($request->ajax()) {
                return $output;
            }

            return redirect()->back()->withInput($request->except('portal_pin'))->with('status', $output);
        }
        foreach (['first_name' => __('business.first_name'), 'mobile' => __('contact.mobile')] as $field => $label) {
            if (trim((string) $request->input($field)) === '') {
                $output = ['success' => false, 'msg' => __('validation.required', ['attribute' => $label])];
                if ($request->ajax()) {
                    return $output;
                }

                return redirect()->back()->withInput($request->except('portal_pin'))->with('status', $output);
            }
        }

        return null;
    }

    /**
     * PosInnova: files that may be this same person: the same phone and the same full name (either way round), or the
     * same full name and date of birth. (The same phone alone is not enough: children are registered on a parent's number.)
     *
     * @return array [['id', 'name', 'file', 'mobile', 'dob']]
     */
    private function possibleDuplicates(Request $request, $business_id)
    {
        $norm = fn ($s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $s)));
        $first = $norm($request->input('first_name'));
        $last = $norm($request->input('last_name'));
        if ($first === '') {
            return [];
        }
        $digits = preg_replace('/\D+/', '', (string) $request->input('mobile'));
        $tail = strlen($digits) >= 8 ? substr($digits, -8) : null;
        $dob = $request->input('date_of_birth');
        $q = Contact::where('contacts.business_id', $business_id)->onlyPatients()
            ->leftJoin('patient_details as pd', 'pd.contact_id', '=', 'contacts.id')
            ->where(function ($w) use ($tail, $first, $last, $dob) {
                if ($tail) {
                    $w->orWhere(function ($x) use ($tail, $first, $last) {
                        $x->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(contacts.mobile, ' ', ''), '+', ''), '-', ''), '.', '') LIKE ?", ['%'.$tail])
                            // the same full name, also written the other way round (a family on one phone shares
                            // its last name: that alone is no duplicate)
                            ->where(function ($n) use ($first, $last) {
                                $n->where(function ($k) use ($first, $last) {
                                    $k->whereRaw('LOWER(TRIM(contacts.first_name)) = ?', [$first])->whereRaw("LOWER(TRIM(COALESCE(contacts.last_name, ''))) = ?", [$last]);
                                });
                                if ($last !== '') {
                                    $n->orWhere(function ($k) use ($first, $last) {
                                        $k->whereRaw('LOWER(TRIM(contacts.first_name)) = ?', [$last])->whereRaw("LOWER(TRIM(COALESCE(contacts.last_name, ''))) = ?", [$first]);
                                    });
                                }
                            });
                    });
                }
                if ($dob && $last !== '') {
                    $w->orWhere(function ($x) use ($first, $last, $dob) {
                        $x->whereRaw('LOWER(contacts.first_name) = ?', [$first])->whereRaw('LOWER(contacts.last_name) = ?', [$last])->whereDate('pd.date_of_birth', $dob);
                    });
                }
            });
        if (! $tail && ! ($dob && $last !== '')) {
            return [];
        }

        return $q->orderByDesc('contacts.id')->limit(5)->get(['contacts.id', 'contacts.name', 'contacts.mobile', 'pd.file_number', 'pd.date_of_birth'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'file' => $c->file_number, 'mobile' => $c->mobile,
                'dob' => $c->date_of_birth ? \Carbon::parse($c->date_of_birth)->format('d/m/Y') : null])->all();
    }

    /**
     * PosInnova: who answers the patient's mobile when it is not the patient (a
     * parent, a carer). Only when the form sent the choice, so other forms
     * (the portal profile) leave it as it is.
     */
    private function contactPerson(Request $request)
    {
        if (! $request->has('phone_owner')) {
            return [];
        }
        $other = $request->input('phone_owner') === 'other';
        $name = trim(preg_replace('/\s+/u', ' ', (string) $request->input('contact_person_name')));

        return [
            'contact_person_name' => $other && $name !== '' ? mb_substr($name, 0, 150) : null,
            'contact_person_relationship' => $other && $name !== '' ? \App\Utils\ClinicFamily::cleanRelationship($request->input('contact_person_relationship')) : null,
        ];
    }

    /**
     * PosInnova: an invalid portal PIN sends the form back with the message.
     */
    private function pinError(Request $request)
    {
        $output = ['success' => false, 'msg' => __('clinic.portal_pin_invalid')];
        if ($request->ajax()) {
            return $output;
        }

        return redirect()->back()->withInput($request->except('portal_pin'))->with('status', $output);
    }

    /**
     * PosInnova: the birth date to store, and whether it is an estimate. Reception can give the age
     * (years, or months for a baby) when the patient does not know the date; the date is then worked
     * out from today. Saving again with the same age keeps the stored estimate (no drift).
     *
     * @return array [date string|null, bool estimated]
     */
    private function dobFromRequest(Request $request, $current = null)
    {
        if ($request->input('dob_mode') === 'age' && $request->filled('age_value')) {
            $n = (int) $request->input('age_value');
            $months = $request->input('age_unit') === 'months';
            if ($current && $current->dob_estimated && $current->date_of_birth) {
                $had = $months ? $current->date_of_birth->diffInMonths(now()) : $current->date_of_birth->age;
                if ($had == $n) {
                    return [$current->date_of_birth->toDateString(), true];
                }
            }
            $date = $months ? \Carbon::today()->subMonths($n) : \Carbon::today()->subYears($n);

            return [$date->toDateString(), true];
        }

        return [$request->filled('date_of_birth') ? $request->input('date_of_birth') : null, false];
    }

    /**
     * PosInnova: an age that is not a whole number from 0 to 150 is refused, with the form kept.
     */
    private function ageError(Request $request)
    {
        if ($request->input('dob_mode') !== 'age' || ! $request->filled('age_value')) {
            return null;
        }
        $v = trim((string) $request->input('age_value'));
        if (ctype_digit($v) && (int) $v <= 150) {
            return null;
        }
        $output = ['success' => false, 'msg' => __('clinic.pf_age_invalid')];
        if ($request->ajax()) {
            return $output;
        }

        return redirect()->back()->withInput($request->except('portal_pin'))->with('status', $output);
    }

    /**
     * Atomically increment the business file counter and return the formatted
     * file number, e.g. PMI-0001.
     */
    private function generateFileNumber($business_id)
    {
        return PatientDetail::generateFileNumber($business_id);
    }

    /**
     * Non-mutating preview of what the next file number would look like.
     */
    private function previewNextFileNumber($business)
    {
        $prefix = $business->hospital_file_prefix ?: 'PMI';
        $next = ($business->hospital_file_counter ?? 0) + 1;

        return $prefix.'-'.str_pad($next, 4, '0', STR_PAD_LEFT);
    }
}
