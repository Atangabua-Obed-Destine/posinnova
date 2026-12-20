<?php

namespace App\Http\Controllers;

use App\LabTest;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Laboratory test catalogue (hospital module). Modal-based CRUD mirroring the
 * department catalogue.
 */
class LabTestController extends Controller
{
    protected $moduleUtil;

    public function __construct(ModuleUtil $moduleUtil)
    {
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

        if (! auth()->user()->can('lab_test.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');

            $tests = LabTest::where('business_id', $business_id)
                ->select(['id', 'name', 'code', 'category', 'normal_range', 'unit', 'fee', 'turnaround_hours', 'is_active']);

            return DataTables::of($tests)
                ->editColumn('fee', function ($row) {
                    return '<span class="display_currency" data-currency_symbol="true">'.$row->fee.'</span>';
                })
                ->editColumn('is_active', function ($row) {
                    return $row->is_active
                        ? '<span class="label label-success">'.__('lang_v1.active').'</span>'
                        : '<span class="label label-danger">'.__('lang_v1.inactive').'</span>';
                })
                ->editColumn('turnaround_hours', function ($row) {
                    return $row->turnaround_hours ? $row->turnaround_hours.'h' : '-';
                })
                ->addColumn('action', function ($row) {
                    $html = '<button data-href="'.action([\App\Http\Controllers\LabTestController::class, 'edit'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary edit_lab_test_button"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</button>';
                    $html .= ' <button data-href="'.action([\App\Http\Controllers\LabTestController::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error delete_lab_test_button"><i class="glyphicon glyphicon-trash"></i> '.__('messages.delete').'</button>';

                    return $html;
                })
                ->rawColumns(['fee', 'is_active', 'action'])
                ->make(true);
        }

        return view('lab.test_catalogue');
    }

    public function create()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_test.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        return view('lab.test_create');
    }

    /**
     * PosInnova: how the result is typed (BloodCount): automatic, blood count or free text; for a blood count, the
     * differential, RDW / MPV and the machine's own normal ranges (only those that differ from the usual ones).
     */
    private function panelFields(Request $request, $lab_test = null): array
    {
        if (! \App\Utils\BloodCount::ready() || ! $request->has('panel')) {
            return [];
        }
        $B = \App\Utils\BloodCount::class;
        $panel = in_array($request->input('panel'), ['fbc', 'renal', 'liver', 'text'], true) ? $request->input('panel') : null;
        $probe = new LabTest(['name' => (string) $request->input('name'), 'code' => (string) $request->input('code'), 'panel' => $panel]);
        $kind = $B::panelOf($probe);
        if (! $kind) {
            return ['panel' => $panel, 'panel_options' => $lab_test->panel_options ?? null]; // kept as they were
        }
        if ($kind === 'fbc') {
            $diff = in_array((string) $request->input('panel_diff'), ['5', '3', 'none'], true) ? (string) $request->input('panel_diff') : '5';
            $extra = array_values(array_intersect((array) $request->input('panel_extra', []), ['rdw', 'mpv']));

            return ['panel' => $panel, 'panel_options' => json_encode(['diff' => $diff, 'extra' => $extra,
                'ranges' => $B::cleanRanges((array) $request->input('panel_ranges', []))]) ?: null];
        }
        // kidneys / liver: the laboratory's units; the ranges typed in them (kept in SI)
        $units = in_array((string) $request->input('panel_units_'.$kind), $B::SYSTEMS, true) ? (string) $request->input('panel_units_'.$kind) : 'si';
        $probe->panel_options = json_encode(['units' => $units]);

        return ['panel' => $panel, 'panel_options' => json_encode(['units' => $units,
            'ranges' => $B::cleanRanges((array) $request->input('panel_ranges_'.$kind, []), $probe)]) ?: null];
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_test.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            $validated = $request->validate([
                'name' => 'required|string|max:191',
                'code' => 'nullable|string|max:50',
                'category' => 'nullable|string|max:100',
                'normal_range' => 'nullable|string|max:191',
                'unit' => 'nullable|string|max:50',
                'fee' => 'nullable|numeric|min:0',
                'turnaround_hours' => 'nullable|integer|min:0',
                'result_options' => 'nullable|string|max:500',
            ]);
            // PosInnova: an endoscopy, a hearing test, stitches are procedures, not lab tests: said where they go
            if (\App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::looksLikeProcedure((string) $validated['name'])) {
                return response()->json(['success' => false, 'msg' => __('procedures.not_a_lab_test', ['name' => $validated['name']])]);
            }

            $validated['business_id'] = $business_id;
            $validated['created_by'] = $request->session()->get('user.id');
            $validated['fee'] = $request->filled('fee') ? $request->input('fee') : 0;
            $validated['is_active'] = 1;
            $validated += $this->panelFields($request);

            LabTest::create($validated);
            // PosInnova: a test that is on the shared list is linked to it (statistics, the doctor's search)
            if (\App\Utils\SharedTests::available()) {
                \App\Utils\SharedTests::linkExisting((int) $business_id);
            }

            $output = ['success' => true, 'msg' => __('lang_v1.lab_test_added_success')];
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'msg' => collect($e->errors())->flatten()->first()]);
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    public function edit($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_test.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $lab_test = LabTest::where('business_id', $business_id)->findOrFail($id);

            return view('lab.test_edit')->with(compact('lab_test'));
        }
    }

    public function update(Request $request, $id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_test.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (! request()->ajax()) {
            return;
        }

        try {
            $business_id = $request->session()->get('user.business_id');
            $lab_test = LabTest::where('business_id', $business_id)->findOrFail($id);

            $validated = $request->validate([
                'name' => 'required|string|max:191',
                'code' => 'nullable|string|max:50',
                'category' => 'nullable|string|max:100',
                'normal_range' => 'nullable|string|max:191',
                'unit' => 'nullable|string|max:50',
                'fee' => 'nullable|numeric|min:0',
                'turnaround_hours' => 'nullable|integer|min:0',
                'result_options' => 'nullable|string|max:500',
            ]);
            // PosInnova: an endoscopy, a hearing test, stitches are procedures, not lab tests: said where they go
            if (\App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::looksLikeProcedure((string) $validated['name'])) {
                return response()->json(['success' => false, 'msg' => __('procedures.not_a_lab_test', ['name' => $validated['name']])]);
            }

            $was_pending = ! empty($lab_test->price_pending);
            $lab_test->fill([
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'category' => $validated['category'] ?? null,
                'normal_range' => $validated['normal_range'] ?? null,
                'unit' => $validated['unit'] ?? null,
                'fee' => $request->filled('fee') ? $request->input('fee') : 0,
                'turnaround_hours' => $request->filled('turnaround_hours') ? $request->input('turnaround_hours') : null,
                'result_options' => $validated['result_options'] ?? null,
                'is_active' => $request->has('is_active') ? 1 : 0,
            ] + $this->panelFields($request, $lab_test));
            $lab_test->save();
            // PosInnova: a test asked "done here" gets its price here: the requests that waited are billed (SharedTests)
            if ($was_pending && $lab_test->is_active && (float) $lab_test->fee > 0) {
                \DB::transaction(fn () => \App\Utils\SharedTests::setPrice((int) $business_id, 'lab', (int) $lab_test->id, (float) $lab_test->fee, (int) auth()->id()));
            }

            $output = ['success' => true, 'msg' => __('lang_v1.lab_test_updated_success')];
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'msg' => collect($e->errors())->flatten()->first()]);
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    public function destroy($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('lab_test.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (! request()->ajax()) {
            return;
        }

        try {
            $business_id = request()->session()->get('user.business_id');
            $lab_test = LabTest::where('business_id', $business_id)->findOrFail($id);

            //Block delete if referenced by any lab request line.
            $in_use = \App\LabRequestLine::where('lab_test_id', $id)->exists();
            if ($in_use) {
                return ['success' => false, 'msg' => __('lang_v1.lab_test_in_use_cannot_delete')];
            }

            $lab_test->delete();

            $output = ['success' => true, 'msg' => __('lang_v1.lab_test_deleted_success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }
}
