<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Contact;
use App\Consultation;
use App\LabRequest;
use App\LabRequestLine;
use App\LabTest;
use App\Visit;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Laboratory requests (hospital module). A doctor raises a request for one or
 * more tests; the lab collects the sample, enters results and validates them.
 */
class LabRequestController extends Controller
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

        if (! auth()->user()->can('lab_request.view') && ! auth()->user()->can('lab_request.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            $query = LabRequest::leftjoin('contacts AS c', 'lab_requests.contact_id', '=', 'c.id')
                ->leftjoin('patient_details AS pd', 'c.id', '=', 'pd.contact_id')
                ->leftjoin('users AS u', 'lab_requests.requested_by', '=', 'u.id')
                ->where('lab_requests.business_id', $business_id)
                ->select([
                    'lab_requests.id',
                    'lab_requests.ref_no',
                    'lab_requests.status',
                    'lab_requests.requested_at',
                    'c.name as patient_name',
                    DB::raw('(SELECT ev.type FROM visits ev WHERE ev.id = lab_requests.visit_id) as visit_type'),
                    'pd.file_number',
                    DB::raw("CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')) as requested_by_name"),
                    DB::raw('(SELECT COUNT(*) FROM lab_request_lines WHERE lab_request_lines.lab_request_id = lab_requests.id) as tests_count'),
                    'lab_requests.transaction_id',
                ])
                // PosInnova: is the fee paid (invoice total and what was paid on it)
                ->addSelect(\App\Utils\ClinicRequestPayment::listSelects('lab_requests', '(SELECT COALESCE(SUM(lrl.fee), 0) FROM lab_request_lines lrl WHERE lrl.lab_request_id = lab_requests.id)'));
            if (\App\Utils\SharedTests::available()) {
                $query->addSelect('lab_requests.price_pending');
            }

            if (! empty(request()->input('status'))) {
                $query->where('lab_requests.status', request()->input('status'));
            }
            if (request()->boolean('today_only')) {
                $query->whereDate('lab_requests.requested_at', \Carbon::today()->toDateString());
            }

            return DataTables::of($query)
                ->editColumn('requested_at', '{{ @format_datetime($requested_at) }}')
                ->editColumn('file_number', function ($row) {
                    return $row->file_number ?: '-';
                })
                ->editColumn('status', function ($row) {
                    $map = [
                        'pending' => 'label-default',
                        'sample_collected' => 'label-info',
                        'processing' => 'label-warning',
                        'resulted' => 'label-primary',
                        'validated' => 'label-success',
                    ];
                    $cls = $map[$row->status] ?? 'label-default';

                    return '<span class="label '.$cls.'">'.__('lang_v1.lab_status_'.$row->status).'</span>';
                })
                ->addColumn('payment', function ($row) {
                    // PosInnova: asked "done here" before the hospital set its price (App\Utils\SharedTests)
                    if (! empty($row->price_pending)) {
                        return '<span class="label label-warning" title="'.e(__('shared_tests.badge_pending_help')).'">'.__('shared_tests.badge_pending').'</span>';
                    }
                    return \App\Utils\ClinicRequestPayment::badge(\App\Utils\ClinicRequestPayment::ofRow($row), $this->commonUtil);
                })
                ->addColumn('action', function ($row) {
                    $html = '<div class="btn-group">
                        <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-info tw-w-max dropdown-toggle"
                            data-toggle="dropdown" aria-expanded="false">'.__('messages.actions').'<span class="caret"></span></button>
                        <ul class="dropdown-menu dropdown-menu-left" role="menu">';

                    if (auth()->user()->can('lab_request.view')) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\LabRequestController::class, 'show'], [$row->id]).'"><i class="fas fa-eye"></i> '.__('messages.view').'</a></li>';
                    }
                    if (auth()->user()->can('lab_result.enter') && in_array($row->status, ['pending', 'sample_collected', 'processing', 'resulted'])) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\LabRequestController::class, 'enterResult'], [$row->id]).'"><i class="fas fa-vial"></i> '.__('lang_v1.enter_results').'</a></li>';
                    }
                    if (in_array($row->status, ['resulted', 'validated'])) {
                        $html .= '<li><a href="'.action([\App\Http\Controllers\LabRequestController::class, 'print'], [$row->id]).'" target="_blank"><i class="fas fa-print"></i> '.__('lang_v1.print_result').'</a></li>';
                    }

                    $html .= '</ul></div>';

                    return $html;
                })
                ->editColumn('patient_name', fn ($row) => \App\Utils\WardCare::emergencyMark($row->visit_type).e($row->patient_name))
                ->rawColumns(['patient_name', 'status', 'payment', 'action'])
                ->make(true);
        }

        return view('lab.request_index');
    }

    public function create(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_request.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        $lab_tests = LabTest::forBusiness($business_id)->active()->orderBy('name')->get();
        $business_locations = BusinessLocation::forDropdown($business_id, true);

        //Optional preselected visit/patient/consultation (when launched from a consultation).
        $visit = null;
        $consultation = null;
        if ($request->filled('visit_id')) {
            $visit = Visit::forBusiness($business_id)->with('patient.patientDetails')->find($request->input('visit_id'));
        }
        if ($request->filled('consultation_id')) {
            $consultation = Consultation::forBusiness($business_id)->find($request->input('consultation_id'));
        }

        return view('lab.request_create')->with(compact('lab_tests', 'business_locations', 'visit', 'consultation'));
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_request.create')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'contact_id' => 'required',
            'lab_test_ids' => 'required|array|min:1',
        ]);

        try {
            $business_id = $request->session()->get('user.business_id');

            $patient = Contact::where('business_id', $business_id)->onlyPatients()->findOrFail($request->input('contact_id'));

            DB::beginTransaction();

            $ref_count = $this->commonUtil->setAndGetReferenceCount('lab_request', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('lab_request', $ref_count, $business_id, 'LAB-');

            $lab_request = LabRequest::create([
                'business_id' => $business_id,
                'visit_id' => $request->input('visit_id') ?: null,
                'consultation_id' => $request->input('consultation_id') ?: null,
                'contact_id' => $patient->id,
                'requested_by' => $request->session()->get('user.id'),
                'location_id' => $request->input('location_id') ?: null,
                'ref_no' => $ref_no,
                'status' => 'pending',
                'clinical_notes' => $request->input('clinical_notes') ?: null,
                'requested_at' => now(),
            ]);

            $test_ids = $request->input('lab_test_ids', []);
            $tests = LabTest::forBusiness($business_id)->whereIn('id', $test_ids)->get()->keyBy('id');

            foreach ($test_ids as $tid) {
                $test = $tests->get($tid);
                if (! $test) {
                    continue;
                }
                LabRequestLine::create([
                    'lab_request_id' => $lab_request->id,
                    'lab_test_id' => $test->id,
                    'test_name' => $test->name,
                    'normal_range' => $test->normal_range,
                    'unit' => $test->unit,
                    'fee' => $test->fee,
                ]);
            }

            //Bill the lab fee to the patient (Phase 8).
            (new \App\Utils\HospitalBillingUtil())->chargeLabRequest($lab_request->load('lines'), $request->session()->get('user.id'));

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.lab_request_created_success')];

            return redirect()
                ->action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lab_request->id])
                ->with('status', $output);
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

        if (! auth()->user()->can('lab_request.view') && ! auth()->user()->can('lab_result.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $lab_request = LabRequest::forBusiness($business_id)
            ->with(['patient.patientDetails', 'requestedBy', 'validatedBy', 'lines.labTest', 'location'])
            ->findOrFail($id);

        $amendments = $this->amendmentsFor($lab_request->id);
        $pay = \App\Utils\ClinicRequestPayment::of($lab_request);
        if (in_array($lab_request->status, ['resulted', 'validated']) && \App\Utils\ClinicQueue::isDoctor(auth()->user(), $business_id)) {
            \App\Utils\WardCare::markSeen($business_id, auth()->id(), ['lab'.$lab_request->id]); // it stops calling
        }

        return view('lab.request_show')->with(compact('lab_request', 'amendments', 'pay'));
    }

    /**
     * PosInnova: correct a VALIDATED result. The line takes the new value and
     * flag; lab_result_amendments keeps the old ones, the reason, who and when.
     */
    public function amendResult(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_result.amend')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $lab_request = LabRequest::forBusiness($business_id)->with(['lines.labTest', 'patient.patientDetails'])->findOrFail($id);
        $back = redirect()->action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lab_request->id]);

        $line = $lab_request->lines->firstWhere('id', (int) $request->input('line_id'));
        $new_value = mb_substr(trim(str_replace(["\r\n", "\r"], "\n", (string) $request->input('new_value'))), 0, 5000);
        $reason = trim((string) $request->input('reason'));
        $new_flag = $request->input('new_flag');
        $new_flag = in_array($new_flag, ['normal', 'high', 'low', 'critical'], true) ? $new_flag : null;

        // PosInnova: a blood count (kidneys, liver, one number) is corrected value by value; the text and flag follow from the
        // values. A result typed as words before the test had boxes keeps the ordinary correction.
        $panel = null;
        $warnings = [];
        if ($line && \App\Utils\BloodCount::isLine($line) && ($request->has('amend_p') || \App\Utils\BloodCount::valuesFor([$line->id]))) {
            $err = null;
            $panel = \App\Utils\BloodCount::read(\App\Utils\BloodCount::testOf($line), (array) $request->input('amend_p', []), optional($lab_request->patient)->patientDetails, $err, $warnings, $line->resulted_at);
            $refuse = fn ($m) => redirect()->action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lab_request->id])->withInput()->with('status', ['success' => false, 'msg' => $m]);
            if ($err) {
                return $refuse($err);
            }
            if ($panel && ($miss = \App\Utils\BloodCount::missing($panel, \App\Utils\BloodCount::panelOfLine($line) ?? 'fbc'))) {
                return $refuse(__('bloodcount.err_required', ['test' => implode(', ', $miss)]));
            }
            $new_value = $panel ? \App\Utils\BloodCount::text($panel) : '';
            $new_flag = \App\Utils\BloodCount::lineFlag($panel);
            if (\App\Utils\BloodCount::sameText($new_value, $line->result_value) && $reason !== '') {
                return $refuse(__('bloodcount.amend_same'));
            }
            if ($new_value === '' || $reason === '') {
                return $refuse(__('clinic.amend_required'));
            }
        }

        if ($lab_request->status !== 'validated' || ! $line || $new_value === '' || $reason === '') {
            return $back->with('status', ['success' => false, 'msg' => __('clinic.amend_required')]);
        }
        if (! \App\Utils\Unusual::cleared($request, $warnings)) {
            return \App\Utils\Unusual::ask($warnings, '#amend_form_'.$line->id, [], null, null, action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lab_request->id]));
        }

        try {
            DB::beginTransaction();
            DB::table('lab_result_amendments')->insert([
                'business_id' => $business_id,
                'lab_request_id' => $lab_request->id,
                'lab_request_line_id' => $line->id,
                'old_value' => $line->result_value,
                'old_flag' => $line->result_flag,
                'new_value' => $new_value,
                'new_flag' => $new_flag,
                'reason' => $reason,
                'amended_by' => $request->session()->get('user.id'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($panel !== null) {
                \App\Utils\BloodCount::save($line, $panel, $lab_request->contact_id, $business_id, null, true);
                \App\Utils\Unusual::record((int) $business_id, 'lab', (string) ($lab_request->ref_no ?: 'lab #'.$lab_request->id), $warnings, $request->input('unusual_reason'));
            } else {
                $line->result_value = $new_value;
                $line->result_flag = $new_flag;
                $line->save();
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $back->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }

        return $back->with('status', ['success' => true, 'msg' => __('clinic.amend_saved')]);
    }

    /**
     * PosInnova: the amendment history of one lab request, newest first.
     */
    private function amendmentsFor($lab_request_id)
    {
        return DB::table('lab_result_amendments as a')
            ->join('lab_request_lines as l', 'a.lab_request_line_id', '=', 'l.id')
            ->leftJoin('users as u', 'a.amended_by', '=', 'u.id')
            ->where('a.lab_request_id', $lab_request_id)
            ->orderBy('a.id', 'desc')
            ->select('a.*', 'l.test_name', DB::raw("TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as amended_by_name"))
            ->get();
    }

    public function enterResult($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_result.enter')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $lab_request = LabRequest::forBusiness($business_id)
            ->with(['patient.patientDetails', 'lines.labTest'])
            ->findOrFail($id);

        //PosInnova: a validated result is locked; corrections are amendments.
        if ($lab_request->status === 'validated') {
            return redirect()->action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lab_request->id])
                ->with('status', ['success' => false, 'msg' => __('clinic.result_locked')]);
        }

        $pay = \App\Utils\ClinicRequestPayment::of($lab_request);

        return view('lab.enter_result')->with(compact('lab_request', 'pay'));
    }

    public function saveResult(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_result.enter')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            $lab_request = LabRequest::forBusiness($business_id)->with(['lines.labTest', 'patient.patientDetails'])->findOrFail($id);

            //PosInnova: a validated result is locked. Before this, saving here
            //overwrote a validated value silently and dropped the status back.
            if ($lab_request->status === 'validated') {
                return redirect()->action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lab_request->id])
                    ->with('status', ['success' => false, 'msg' => __('clinic.result_locked')]);
            }

            // PosInnova: results for a request whose fee is not paid go in only when the user chose to
            // go on (recorded with their name, the amount still due and the reason). Asked once per request.
            $results = $request->input('results', []);
            $back = redirect()->back()->withInput($request->except('unpaid_ack'));

            // PosInnova: a blood count, kidneys/salts or liver tests are typed value by value (BloodCount): read, checked against the patient's
            // normal ranges and flagged here; its short text stands for the value everywhere else.
            $panels = [];
            $warnings = [];
            foreach ($lab_request->lines as $l) {
                if (! is_array($results[$l->id]['p'] ?? null) || ! \App\Utils\BloodCount::isLine($l)) {
                    continue;
                }
                $err = null;
                $w = [];
                $vals = \App\Utils\BloodCount::read(\App\Utils\BloodCount::testOf($l), $results[$l->id]['p'], optional($lab_request->patient)->patientDetails, $err, $w);
                if ($err) {
                    return $back->with('status', ['success' => false, 'msg' => $l->test_name.': '.$err]);
                }
                if ($vals && $request->input('action') === 'validate' && ($miss = \App\Utils\BloodCount::missing($vals, \App\Utils\BloodCount::panelOfLine($l) ?? 'fbc'))) {
                    return $back->with('status', ['success' => false, 'msg' => __('bloodcount.err_required', ['test' => implode(', ', $miss)])]);
                }
                $panels[$l->id] = $vals;
                foreach ($w as $x) {
                    $warnings[] = $x;
                }
                $results[$l->id]['value'] = $vals ? \App\Utils\BloodCount::text($vals) : '';
            }

            // nothing to save without a result; validating needs every test to have one
            $filled_now = collect($results)->filter(function ($r) {
                return trim((string) ($r['value'] ?? '')) !== '';
            })->count();
            if ($filled_now == 0) {
                return $back->with('status', ['success' => false, 'msg' => __('clinic.lab_enter_one')]);
            }
            if ($request->input('action') === 'validate') {
                $missing = $lab_request->lines->filter(function ($l) use ($results) {
                    $v = array_key_exists($l->id, $results) ? ($results[$l->id]['value'] ?? '') : $l->result_value;

                    return trim((string) $v) === '';
                })->count();
                if ($missing > 0) {
                    return $back->with('status', ['success' => false, 'msg' => __('clinic.lab_fill_all', ['n' => $missing])]);
                }
            }

            $pay = \App\Utils\ClinicRequestPayment::of($lab_request);
            if (empty($lab_request->unpaid_ack_at) && \App\Utils\ClinicRequestPayment::needsDecision($pay)) {
                if (! $request->boolean('unpaid_ack')) {
                    return $back->with('status', ['success' => false,
                        'msg' => __('clinic.pay_ack_required', ['due' => $this->commonUtil->num_f($pay['due'], true)])]);
                }
                $lab_request->unpaid_ack_by = $request->session()->get('user.id');
                $lab_request->unpaid_ack_at = now();
                $lab_request->unpaid_ack_due = $pay['due'];
                $lab_request->unpaid_ack_reason = mb_substr(trim((string) $request->input('unpaid_reason')), 0, 191) ?: null;
            }

            // a blood count that does not add up: asked once, the answer kept
            if (! \App\Utils\Unusual::cleared($request, $warnings)) {
                return \App\Utils\Unusual::ask($warnings, '#lab_result_form', ['action' => (string) $request->input('action')]);
            }

            DB::beginTransaction();

            // the choice is written now: the request is re-read further down
            if ($lab_request->isDirty()) {
                $lab_request->save();
            }

            foreach ($lab_request->lines as $line) {
                if (! isset($results[$line->id])) {
                    continue;
                }
                $r = $results[$line->id];
                // a result can be several lines (findings written as points): kept as typed, tidy line ends
                $clean = fn ($v, $max) => ($v = trim(str_replace(["\r\n", "\r"], "\n", (string) $v))) === '' ? null : mb_substr($v, 0, $max);
                if (array_key_exists($line->id, $panels)) {
                    $line->result_notes = $clean($r['notes'] ?? null, 2000);
                    \App\Utils\BloodCount::save($line, $panels[$line->id], $lab_request->contact_id, $business_id, $request->session()->get('user.id'));

                    continue;
                }
                $line->result_value = $clean($r['value'] ?? null, 5000);
                $line->result_flag = ! empty($r['flag']) ? $r['flag'] : null;
                $line->result_notes = $clean($r['notes'] ?? null, 2000);
                if (! empty($line->result_value)) {
                    $line->resulted_by = $request->session()->get('user.id');
                    $line->resulted_at = now();
                }
                $line->save();
            }

            //Advance status: resulted when every line has a value, else processing.
            $lab_request->refresh();
            $total = $lab_request->lines->count();
            $resulted = $lab_request->lines->filter(fn ($l) => ! empty($l->result_value))->count();

            if ($resulted == 0) {
                $lab_request->status = 'sample_collected';
            } elseif ($resulted < $total) {
                $lab_request->status = 'processing';
            } else {
                $lab_request->status = 'resulted';
                $lab_request->resulted_at = now();
            }

            //Optional validation in the same action (lab scientist).
            if ($request->input('action') === 'validate' && auth()->user()->can('lab_result.validate') && $resulted == $total && $total > 0) {
                $lab_request->status = 'validated';
                $lab_request->validated_by = $request->session()->get('user.id');
            }

            $lab_request->save();

            \App\Utils\Unusual::record((int) $business_id, 'lab', (string) ($lab_request->ref_no ?: 'lab #'.$lab_request->id), $warnings, $request->input('unusual_reason'));

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.lab_result_saved_success')];

            return redirect()
                ->action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lab_request->id])
                ->with('status', $output);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', [
                'success' => false,
                'msg' => __('messages.something_went_wrong'),
            ]);
        }
    }

    public function validateResult($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_result.validate')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = request()->session()->get('user.business_id');
            $lab_request = LabRequest::forBusiness($business_id)->with('lines')->findOrFail($id);

            $total = $lab_request->lines->count();
            $resulted = $lab_request->lines->filter(fn ($l) => ! empty($l->result_value))->count();

            if ($total > 0 && $resulted == $total) {
                $lab_request->status = 'validated';
                $lab_request->validated_by = request()->session()->get('user.id');
                $lab_request->save();
                $output = ['success' => true, 'msg' => __('lang_v1.lab_result_validated_success')];
            } else {
                $output = ['success' => false, 'msg' => __('lang_v1.lab_result_incomplete')];
            }
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        if (request()->ajax()) {
            return $output;
        }

        return redirect()->action([\App\Http\Controllers\LabRequestController::class, 'show'], [$id])->with('status', $output);
    }

    public function print($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_request.view') && ! auth()->user()->can('lab_result.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $lab_request = LabRequest::forBusiness($business_id)
            ->with(['patient.patientDetails', 'requestedBy', 'validatedBy', 'lines', 'location'])
            ->findOrFail($id);

        // PosInnova: printing hands the result to the patient. Not paid yet: ask first (once per request).
        $pay = \App\Utils\ClinicRequestPayment::of($lab_request);
        if (\App\Utils\ClinicRequestPayment::needsDecision($pay) && empty($lab_request->unpaid_print_at)) {
            return view('lab.print_unpaid')->with(compact('lab_request', 'pay'));
        }

        $business = \App\Business::find($business_id);

        $amendments = $this->amendmentsFor($lab_request->id);

        return view('lab.result_print')->with(compact('lab_request', 'business', 'amendments'));
    }

    /**
     * PosInnova: "print anyway" for a result that is not paid yet. Records who chose to, when, how much
     * was due and why, then goes on to the print.
     */
    public function printUnpaid(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_request.view') && ! auth()->user()->can('lab_result.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');
        $lab_request = LabRequest::forBusiness($business_id)->with('lines')->findOrFail($id);
        $print = action([\App\Http\Controllers\LabRequestController::class, 'print'], [$lab_request->id]);

        $pay = \App\Utils\ClinicRequestPayment::of($lab_request);
        if (\App\Utils\ClinicRequestPayment::needsDecision($pay) && empty($lab_request->unpaid_print_at)) {
            if (! $request->boolean('unpaid_ack')) {
                return redirect($print)->with('status', ['success' => false,
                    'msg' => __('clinic.pay_ack_required', ['due' => $this->commonUtil->num_f($pay['due'], true)])]);
            }
            $lab_request->unpaid_print_by = $request->session()->get('user.id');
            $lab_request->unpaid_print_at = now();
            $lab_request->unpaid_print_due = $pay['due'];
            $lab_request->unpaid_print_reason = mb_substr(trim((string) $request->input('unpaid_reason')), 0, 191) ?: null;
            $lab_request->save();
        }

        return redirect($print);
    }
}
