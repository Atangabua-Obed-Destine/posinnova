<?php

namespace App\Http\Controllers;

use App\AntenatalRecord;
use App\AntenatalVisit;
use App\Contact;
use App\User;
use App\Utils\HospitalBillingUtil;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Antenatal care (hospital module, maternity). Tracks a pregnancy and its ANC
 * visits; each ANC visit fee is billed to the mother (Phase 8 billing reuse).
 */
class AntenatalController extends Controller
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
        if (! \App\Utils\ClinicSettings::sectionOn(request()->session()->get('user.business_id'), 'maternity')) {
            abort(404);
        }
    }

    public function index()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('antenatal.view') && ! auth()->user()->can('antenatal.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            $query = AntenatalRecord::leftjoin('contacts AS c', 'antenatal_records.contact_id', '=', 'c.id')
                ->leftjoin('patient_details AS pd', 'c.id', '=', 'pd.contact_id')
                ->where('antenatal_records.business_id', $business_id)
                ->select([
                    'antenatal_records.id',
                    'antenatal_records.ref_no',
                    'antenatal_records.lmp',
                    'antenatal_records.edd',
                    'antenatal_records.status',
                    'c.name as mother_name',
                    'pd.file_number',
                    DB::raw('(SELECT COUNT(*) FROM antenatal_visits WHERE antenatal_visits.antenatal_record_id = antenatal_records.id) as visits_count'),
                ]);

            if (! empty(request()->input('status'))) {
                $query->where('antenatal_records.status', request()->input('status'));
            }

            return DataTables::of($query)
                ->editColumn('lmp', function ($row) {
                    return $row->lmp ? \Carbon::parse($row->lmp)->format(session('business.date_format', 'd-m-Y')) : '-';
                })
                ->editColumn('edd', function ($row) {
                    return $row->edd ? \Carbon::parse($row->edd)->format(session('business.date_format', 'd-m-Y')) : '-';
                })
                ->editColumn('file_number', function ($row) {
                    return $row->file_number ?: '-';
                })
                ->editColumn('status', function ($row) {
                    $map = ['active' => 'label-success', 'delivered' => 'label-info', 'terminated' => 'label-default'];

                    return '<span class="label '.($map[$row->status] ?? 'label-default').'">'.__('lang_v1.anc_status_'.$row->status).'</span>';
                })
                ->addColumn('action', function ($row) {
                    $html = '<a href="'.action([\App\Http\Controllers\AntenatalController::class, 'show'], [$row->id]).'" class="btn btn-xs btn-info"><i class="fas fa-eye"></i> '.__('messages.view').'</a>';

                    return $html;
                })
                ->rawColumns(['status', 'action'])
                ->make(true);
        }

        return view('maternity.antenatal_index');
    }

    public function create(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('antenatal.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\AntenatalController::class, 'index']));
        }

        $preselected_patient = null;
        if ($request->filled('contact_id')) {
            $preselected_patient = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($request->input('contact_id'));
        }

        return view('maternity.antenatal_create')->with(compact('preselected_patient'));
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('antenatal.create')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate(['contact_id' => 'required']);

        try {
            $tx_level = DB::transactionLevel(); // PosInnova: the catch undoes only what this action began
            $business_id = $request->session()->get('user.business_id');

            $mother = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->findOrFail($request->input('contact_id'));

            // PosInnova (safety step 1): what cannot be true is refused.
            if ($refused = $this->pregnancyRefusal($request, $mother)) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $refused]);
            }

            //Block duplicate active pregnancy.
            $active = AntenatalRecord::forBusiness($business_id)->where('contact_id', $mother->id)->where('status', 'active')->exists();
            if ($active) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('lang_v1.active_pregnancy_exists')]);
            }

            // PosInnova (safety step 2): a woman already well into her pregnancy has often been seen elsewhere: her
            // first visit here would be counted as ANC1 in the report to the diocese. Asked, not refused.
            $lmpDate = \App\Utils\ClinicalChecks::when($request->input('lmp'));
            $weeks = $lmpDate ? (int) floor($lmpDate->diffInDays(now()) / 7) : null;
            $warnings = [];
            if ($weeks !== null && $weeks >= 16 && ! $request->filled('prior_visits')) {
                $warnings[] = \App\Utils\Unusual::warning('anc_prior', __('checks.w_prior_visits', ['weeks' => $weeks]));
            }
            if (! \App\Utils\Unusual::cleared($request, $warnings)) {
                return \App\Utils\Unusual::ask($warnings, '#antenatal_form');
            }

            DB::beginTransaction();

            $ref_count = $this->commonUtil->setAndGetReferenceCount('antenatal', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('antenatal', $ref_count, $business_id, 'ANC-');

            $lmp = $request->filled('lmp') ? $request->input('lmp') : null;

            AntenatalRecord::create([
                'business_id' => $business_id,
                'contact_id' => $mother->id,
                'ref_no' => $ref_no,
                'lmp' => $lmp,
                'edd' => $lmp ? AntenatalRecord::eddFromLmp($lmp) : null,
                'gravida' => $request->input('gravida') ?: null,
                'para' => $request->input('para') ?: null,
                'prior_visits' => $request->filled('prior_visits') ? (int) $request->input('prior_visits') : null,
                'blood_group_mother' => $request->input('blood_group_mother') ?: null,
                'blood_group_father' => $request->input('blood_group_father') ?: null,
                'hiv_status' => $request->input('hiv_status') ?: null,
                'status' => 'active',
                'notes' => $request->input('notes') ?: null,
                'created_by' => $request->session()->get('user.id'),
            ]);
            \App\Utils\Unusual::record($business_id, 'antenatal', $ref_no, $warnings, $request->input('unusual_reason'));

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.antenatal_created_success')];

            return redirect()->action([\App\Http\Controllers\AntenatalController::class, 'index'])->with('status', $output);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > $tx_level) {
                DB::rollBack();
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    public function show($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('antenatal.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $record = AntenatalRecord::forBusiness($business_id)
            ->with(['mother.patientDetails', 'antenatalVisits.attendedBy', 'delivery'])
            ->findOrFail($id);

        return view('maternity.antenatal_show')->with(compact('record'));
    }

    public function recordVisit(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('antenatal.update')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate(['visit_date' => 'required']);

        try {
            $tx_level = DB::transactionLevel(); // PosInnova: the catch undoes only what this action began
            $business_id = $request->session()->get('user.business_id');
            $record = AntenatalRecord::forBusiness($business_id)->findOrFail($id);

            // PosInnova (safety step 1): visits only to an open pregnancy, on a date that has happened and is not
            // before the last period, with values that can be true.
            if ($refused = $this->visitRefusal($request, $record)) {
                return redirect()->action([\App\Http\Controllers\AntenatalController::class, 'show'], [$id])->withInput()
                    ->with('status', ['success' => false, 'msg' => $refused]);
            }

            DB::beginTransaction();

            // PosInnova (safety step 2): numbered on from the visits she had elsewhere before (her first visit here
            // after two elsewhere is ANC3, not ANC1)
            $next_number = max((int) AntenatalVisit::where('antenatal_record_id', $record->id)->max('visit_number'), (int) $record->prior_visits) + 1;

            $visit = AntenatalVisit::create([
                'antenatal_record_id' => $record->id,
                'visit_number' => $next_number,
                'visit_date' => $request->input('visit_date'),
                'attended_by' => $request->session()->get('user.id'),
                'gestational_age_weeks' => $request->input('gestational_age_weeks') ?: null,
                'weight' => $request->filled('weight') ? $request->input('weight') : null,
                'bp_systolic' => $request->input('bp_systolic') ?: null,
                'bp_diastolic' => $request->input('bp_diastolic') ?: null,
                'fundal_height' => $request->filled('fundal_height') ? $request->input('fundal_height') : null,
                'fetal_heart_rate' => $request->input('fetal_heart_rate') ?: null,
                'presentation' => $request->input('presentation') ?: null,
                'complications' => $request->input('complications') ?: null,
                'next_visit_date' => $request->filled('next_visit_date') ? $request->input('next_visit_date') : null,
                'notes' => $request->input('notes') ?: null,
                'fee' => $request->filled('fee') ? $this->commonUtil->num_uf($request->input('fee')) : 0,
            ]);

            //Bill the ANC visit fee to the mother (reuse Phase 8 billing).
            if ($visit->fee > 0) {
                $location_id = \App\BusinessLocation::where('business_id', $business_id)->value('id');
                if ($location_id) {
                    (new HospitalBillingUtil())->chargePatientFee([
                        'business_id' => $business_id,
                        'contact_id' => $record->contact_id,
                        'amount' => (float) $visit->fee,
                        'charge_type' => 'anc',
                        'description' => __('lang_v1.anc_visit').' #'.$next_number.' · '.$record->ref_no,
                        'location_id' => $location_id,
                        'visit_id' => null,
                        'admission_id' => null,
                        'created_by' => $request->session()->get('user.id'),
                        'reference_type' => 'antenatal_visit',
                    ]);
                }
            }

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.anc_visit_recorded_success')];
        } catch (\Exception $e) {
            if (DB::transactionLevel() > $tx_level) {
                DB::rollBack();
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return redirect()->action([\App\Http\Controllers\AntenatalController::class, 'show'], [$id])->with('status', $output);
    }

    /** PosInnova (safety step 1): why this pregnancy cannot be opened, or null. */
    private function pregnancyRefusal(Request $request, Contact $mother): ?string
    {
        $C = \App\Utils\ClinicalChecks::class;
        if ($r = $C::motherRefusal($mother)) {
            return $r;
        }
        if ($r = $C::pastDateRefusal($request->input('lmp'), __('checks.the_lmp'), null, null, true)) {
            return $r;
        }
        $lmp = $C::when($request->input('lmp'));
        if ($lmp && ($weeks = (int) floor($lmp->diffInDays(now()) / 7)) > 45) {
            return __('checks.lmp_too_old', ['weeks' => $weeks]);
        }
        foreach ([
            $C::rangeRefusal($request->input('prior_visits'), 0, 15, __('checks.prior_visits'), true),
            $C::rangeRefusal($request->input('gravida'), 0, 25, __('checks.gravida'), true),
            $C::rangeRefusal($request->input('para'), 0, 25, __('checks.para'), true),
        ] as $r) {
            if ($r) {
                return $r;
            }
        }
        $g = $C::number($request->input('gravida'));
        $p = $C::number($request->input('para'));
        if ($g && $p && $p > $g) {
            return __('checks.para_above_gravida');
        }

        return null;
    }

    /** PosInnova (safety step 1): why this antenatal visit cannot be recorded, or null. */
    private function visitRefusal(Request $request, AntenatalRecord $record): ?string
    {
        $C = \App\Utils\ClinicalChecks::class;
        if ($record->status !== 'active') {
            return __('checks.pregnancy_not_active', ['status' => \Lang::has('lang_v1.'.$record->status) ? __('lang_v1.'.$record->status) : $record->status]);
        }
        if ($r = $C::pastDateRefusal($request->input('visit_date'), __('checks.the_visit_date'), $record->lmp, __('checks.the_lmp_lower'), true)) {
            return $r;
        }
        $visit_date = $C::when($request->input('visit_date'));
        $next = $C::when($request->input('next_visit_date'));
        if ($next === false) {
            return __('checks.date_unreadable', ['what' => __('checks.the_next_visit_date')]);
        }
        if ($next && $visit_date && $next->lt($visit_date)) {
            return __('checks.date_before', ['what' => __('checks.the_next_visit_date'), 'other' => __('checks.the_visit_date_lower')]);
        }
        foreach ([
            $C::rangeRefusal($request->input('gestational_age_weeks'), 1, 45, __('checks.gestational_age'), true),
            $C::rangeRefusal($request->input('weight'), 25, 250, __('checks.mother_weight')),
            $C::rangeRefusal($request->input('fundal_height'), 1, 50, __('checks.fundal_height')),
            $C::rangeRefusal($request->input('fetal_heart_rate'), 50, 250, __('checks.fetal_heart_rate'), true),
            $C::vitalsRefusal($request->only(['bp_systolic', 'bp_diastolic'])),
            $C::amountRefusal($request->filled('fee') ? $this->commonUtil->num_uf($request->input('fee')) : null, __('checks.fee')),
        ] as $r) {
            if ($r) {
                return $r;
            }
        }

        return null;
    }
}
