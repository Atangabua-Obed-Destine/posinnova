<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Procedure;
use App\TheatreBooking;
use App\Utils\ModuleUtil;
use App\Utils\TheatreException;
use App\Utils\TheatreSafety as Theatre;
use App\Utils\Util;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Theatre / operating room (hospital module). One controller for the procedure
 * catalogue (modal CRUD) and the operations, step by step (App\Utils\TheatreSafety).
 */
class TheatreController extends Controller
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
        if (! \App\Utils\ClinicSettings::sectionOn(request()->session()->get('user.business_id'), 'theatre')) {
            abort(404);
        }
    }

    /* ---------------- Procedure catalogue ---------------- */

    public function catalogue()
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('theatre.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $items = Procedure::where('business_id', $business_id)
                ->select(['id', 'name', 'category', 'fee', 'anaesthesia_fee', 'is_active']);

            return DataTables::of($items)
                ->editColumn('category', function ($row) {
                    return __('lang_v1.procedure_cat_'.$row->category);
                })
                ->editColumn('fee', function ($row) {
                    return '<span class="display_currency" data-currency_symbol="true">'.$row->fee.'</span>';
                })
                ->editColumn('anaesthesia_fee', function ($row) {
                    return '<span class="display_currency" data-currency_symbol="true">'.$row->anaesthesia_fee.'</span>';
                })
                ->editColumn('is_active', function ($row) {
                    return $row->is_active
                        ? '<span class="label label-success">'.__('lang_v1.active').'</span>'
                        : '<span class="label label-danger">'.__('lang_v1.inactive').'</span>';
                })
                ->addColumn('action', function ($row) {
                    $html = '<button data-href="'.action([\App\Http\Controllers\TheatreController::class, 'editProcedure'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-primary edit_procedure_button"><i class="glyphicon glyphicon-edit"></i> '.__('messages.edit').'</button>';
                    if (\App\Utils\TheatreCosts::ready()) { // PosInnova: what this operation needs
                        $html .= ' <a href="'.url('theatre-procedures/'.$row->id.'/kit').'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline"><i class="fas fa-briefcase-medical"></i> '.__('opcost.kit').'</a>';
                    }
                    $html .= ' <button data-href="'.action([\App\Http\Controllers\TheatreController::class, 'destroyProcedure'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-xs tw-dw-btn-error delete_procedure_button"><i class="glyphicon glyphicon-trash"></i> '.__('messages.delete').'</button>';

                    return $html;
                })
                ->rawColumns(['fee', 'anaesthesia_fee', 'is_active', 'action'])
                ->make(true);
        }

        return view('theatre.catalogue');
    }

    public function createProcedure()
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('theatre.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        return view('theatre.procedure_create');
    }

    public function storeProcedure(Request $request)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('theatre.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            $validated = $request->validate([
                'name' => 'required|string|max:191',
                'category' => 'required|in:surgery,obstetric,dental,other',
                'fee' => 'nullable|numeric|min:0',
                'anaesthesia_fee' => 'nullable|numeric|min:0',
            ]);

            Procedure::create([
                'business_id' => $business_id,
                'name' => $validated['name'],
                'category' => $validated['category'],
                'fee' => $request->filled('fee') ? $request->input('fee') : 0,
                'anaesthesia_fee' => $request->filled('anaesthesia_fee') ? $request->input('anaesthesia_fee') : 0,
                'is_active' => 1,
                'created_by' => $request->session()->get('user.id'),
            ] + $this->caesarean($request, $validated['name'], true));

            $output = ['success' => true, 'msg' => __('lang_v1.procedure_added_success')];
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'msg' => collect($e->errors())->flatten()->first()]);
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    /** PosInnova: is this operation a caesarean? As ticked; a new one named so is one (App\Utils\CaesareanCare). */
    private function caesarean(Request $request, $name, $new = false): array
    {
        $C = \App\Utils\CaesareanCare::class;

        return $C::ready() && $request->has('cs_asked') ? ['is_caesarean' => $request->boolean('is_caesarean') || ($new && $C::looksLike($name)) ? 1 : 0] : [];
    }

    public function editProcedure($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('theatre.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $procedure = Procedure::where('business_id', $business_id)->findOrFail($id);

            return view('theatre.procedure_edit')->with(compact('procedure'));
        }
    }

    public function updateProcedure(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('theatre.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (! request()->ajax()) {
            return;
        }

        try {
            $business_id = $request->session()->get('user.business_id');
            $procedure = Procedure::where('business_id', $business_id)->findOrFail($id);

            $validated = $request->validate([
                'name' => 'required|string|max:191',
                'category' => 'required|in:surgery,obstetric,dental,other',
                'fee' => 'nullable|numeric|min:0',
                'anaesthesia_fee' => 'nullable|numeric|min:0',
            ]);

            $procedure->fill([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'fee' => $request->filled('fee') ? $request->input('fee') : 0,
                'anaesthesia_fee' => $request->filled('anaesthesia_fee') ? $request->input('anaesthesia_fee') : 0,
                'is_active' => $request->has('is_active') ? 1 : 0,
            ] + $this->caesarean($request, $validated['name']));
            $procedure->save();

            $output = ['success' => true, 'msg' => __('lang_v1.procedure_updated_success')];
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['success' => false, 'msg' => collect($e->errors())->flatten()->first()]);
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    public function destroyProcedure($id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('theatre.manage_catalogue')) {
            abort(403, 'Unauthorized action.');
        }

        if (! request()->ajax()) {
            return;
        }

        try {
            $business_id = request()->session()->get('user.business_id');
            $procedure = Procedure::where('business_id', $business_id)->findOrFail($id);

            $in_use = TheatreBooking::where('procedure_id', $id)->exists();
            if ($in_use) {
                return ['success' => false, 'msg' => __('lang_v1.procedure_in_use_cannot_delete')];
            }

            $procedure->delete();

            $output = ['success' => true, 'msg' => __('lang_v1.procedure_deleted_success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => false, 'msg' => __('messages.something_went_wrong')];
        }

        return $output;
    }

    /* ---------------- Operations (the rules: App\Utils\TheatreSafety) ---------------- */

    private function open($ok): int
    {
        $this->checkHospitalEnabled();
        if (! $ok) {
            abort(403, 'Unauthorized action.');
        }

        return (int) session('user.business_id');
    }

    private function booking($business_id, $id): TheatreBooking
    {
        return TheatreBooking::forBusiness($business_id)->with(Theatre::WITH)->findOrFail($id);
    }

    /** A date of the address, or the default. */
    private function day(Request $request, $key, Carbon $default): Carbon
    {
        try {
            return $request->filled($key) ? Carbon::createFromFormat('Y-m-d', (string) $request->input($key))->startOfDay() : $default;
        } catch (\Exception $e) {
            return $default;
        }
    }

    /** The programme of a day. */
    public function index(Request $request)
    {
        $business_id = $this->open(Theatre::mayPlan());
        if ($request->ajax()) {
            return $this->allRows($request, $business_id);
        }
        $day = $this->day($request, 'day', today());

        return view('theatre.index', ['day' => $day, 'p' => Theatre::programme($business_id, $day)]);
    }

    public function all()
    {
        $this->open(Theatre::mayPlan());

        return view('theatre.all');
    }

    private function allRows(Request $request, $business_id)
    {
        $query = TheatreBooking::leftjoin('contacts AS c', 'theatre_bookings.contact_id', '=', 'c.id')
            ->leftjoin('patient_details AS pd', 'c.id', '=', 'pd.contact_id')
            ->leftjoin('users AS s', 'theatre_bookings.surgeon_id', '=', 's.id')
            ->where('theatre_bookings.business_id', $business_id)
            ->select(['theatre_bookings.id', 'theatre_bookings.ref_no', 'theatre_bookings.procedure_name', 'theatre_bookings.scheduled_at', 'theatre_bookings.status', 'c.name as patient_name', 'pd.file_number',
                DB::raw("CONCAT(COALESCE(s.surname, ''), ' ', COALESCE(s.first_name, ''), ' ', COALESCE(s.last_name, '')) as surgeon_name"), ]);
        if ($request->filled('status')) {
            $query->where('theatre_bookings.status', $request->input('status'));
        }

        return DataTables::of($query)
            ->editColumn('scheduled_at', '{{ @format_datetime($scheduled_at) }}')
            ->editColumn('file_number', fn ($row) => $row->file_number ?: '-')
            ->editColumn('status', function ($row) {
                $map = ['scheduled' => 'label-info', 'in_progress' => 'label-warning', 'completed' => 'label-success', 'cancelled' => 'label-danger'];

                return '<span class="label '.($map[$row->status] ?? 'label-default').'">'.__('lang_v1.theatre_status_'.$row->status).'</span>';
            })
            ->addColumn('action', fn ($row) => '<a href="'.action([self::class, 'show'], [$row->id]).'" class="btn btn-xs btn-info"><i class="fas fa-eye"></i> '.__('messages.view').'</a>')
            ->rawColumns(['status', 'action'])
            ->make(true);
    }

    private function form($business_id, $booking, $patient, $ask = null)
    {
        // PosInnova: what the doctor asked, and what the anaesthetist already said (App\Utils\SurgeryPlan)
        $pre = $booking;
        if (! $booking && $ask) {
            $v = $ask->anaesthesiaVisits->first();
            $pre = new TheatreBooking(['procedure_id' => $ask->procedure_id, 'side' => $ask->side, 'urgency' => $ask->urgency, 'diagnosis' => $ask->diagnosis, 'preop_notes' => $ask->note,
                'anaesthesia' => optional($v)->anaesthesia, 'blood_units' => (int) optional($v)->blood_units, 'anaesthetist_id' => optional($v)->done_by,
                'surgeon_id' => \App\Utils\ClinicQueue::isDoctor($ask->by, $business_id) ? $ask->asked_by : null]);
        }
        $procedures = Procedure::forBusiness($business_id)->where(fn ($q) => $q->where('is_active', 1)->when($booking, fn ($w) => $w->orWhere('id', $booking->procedure_id)))->orderBy('name')->get();

        return view('theatre.form', ['b' => $booking, 'f' => $pre, 'ask' => $ask, 'patient' => $patient, 'procedures' => $procedures, 'staff' => \App\Utils\WardCare::staffOptions($business_id), 'rooms' => Theatre::rooms($business_id)]);
    }

    public function create(Request $request)
    {
        $business_id = $this->open(Theatre::mayBook());
        $asks = \App\Utils\SurgeryPlan::ready() && ($request->filled('ask') || $request->filled('contact_id'))
            ? \App\SurgeryAsk::forBusiness($business_id)->where('status', 'open')->when($request->filled('ask'), fn ($q) => $q->whereKey((int) $request->input('ask')), fn ($q) => $q->where('contact_id', (int) $request->input('contact_id')))->with(['by', 'anaesthesiaVisits'])->orderByDesc('id')->first() : null;
        if ($asks) {
            $request->merge(['contact_id' => $asks->contact_id]);
        }
        $patient = $request->filled('contact_id') ? Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($request->input('contact_id')) : null;

        return $this->form($business_id, null, $patient, $asks);
    }

    public function edit($id)
    {
        $business_id = $this->open(Theatre::mayBook());
        $b = $this->booking($business_id, $id);
        if ($b->status !== 'scheduled') {
            return redirect()->action([self::class, 'show'], [$id])->with('status', ['success' => false, 'msg' => __('theatre.e_started')]);
        }

        return $this->form($business_id, $b, $b->patient);
    }

    /** The answer of every action: {success, msg, go} or what is refused ({errors}) or asked first ({ask, why}). */
    private function answer(callable $do, $go = null)
    {
        try {
            $msg = $do($go); // an action may say where to go next
            $warn = false;
            if (is_array($msg)) { // [words, true]: saved, but the words are a warning (shown in red)
                [$msg, $warn] = $msg;
            }
            session()->flash('status', ['success' => ! $warn, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => $go]);
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), 'theatre_checks_theatre_booking_id_step_unique')) {
                return response()->json(['success' => false, 'msg' => __('theatre.e_just'), 'errors' => (object) [], 'ask' => []]);
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    public function store(Request $request)
    {
        $business_id = $this->open(Theatre::mayBook());

        return $this->answer(function (&$go) use ($business_id, $request) {
            $b = Theatre::book($business_id, $request->all(), auth()->id(), $request->boolean('sure'));
            $go = action([self::class, 'show'], [$b->id]);

            return __('lang_v1.theatre_booked_success');
        });
    }

    public function update(Request $request, $id)
    {
        $business_id = $this->open(Theatre::mayBook());
        $b = $this->booking($business_id, $id);

        return $this->answer(function () use ($b, $request) {
            Theatre::change($b, $request->all(), auth()->id(), $request->boolean('sure'));

            return __('theatre.changed');
        }, action([self::class, 'show'], [$id]));
    }

    public function show($id)
    {
        $business_id = $this->open(Theatre::maySee());
        $b = $this->booking($business_id, $id);
        $b->load(['team.by', 'readings.by', 'notesAdded.by', 'attachments.uploadedBy', 'reporter', 'canceller', 'consentRecorder', 'procedure', 'anaesthesiaVisits.by', 'anaesthesiaVisits.condBy']);

        return view('theatre.show', ['b' => $b, 'checks' => $b->checks->keyBy('step'), 'next' => Theatre::next($b), 'facts' => Theatre::facts($b), 'staff' => \App\Utils\WardCare::staffOptions($business_id)]);
    }

    public function check(Request $request, $id, $step)
    {
        $business_id = $this->open($step === 'ready' ? Theatre::mayPrepare() : Theatre::mayRun());
        $b = $this->booking($business_id, $id);

        return $this->answer(function () use ($b, $step, $request) {
            $check = Theatre::record($b, $step, $request->all(), auth()->id(), $request->boolean('fix'));
            // a coma score that is worse than before, or deep: tell the doctor now
            $tell = $check->relationLoaded('coma') && $check->coma ? \App\Utils\ComaScore::tellNow($check->coma) : null;

            return $tell ? [__('theatre.done_'.$step).' '.$tell, true] : __('theatre.done_'.$step);
        });
    }

    public function startNow(Request $request, $id)
    {
        $b = $this->booking($this->open(Theatre::mayRun()), $id);

        return $this->answer(function () use ($b, $request) {
            Theatre::startNow($b, $request->input('why'), auth()->id());

            return __('theatre.started_now');
        });
    }

    public function consent(Request $request, $id)
    {
        $b = $this->booking($this->open(Theatre::mayPrepare()), $id);

        return $this->answer(function () use ($b, $request) {
            Theatre::consent($b, $request->all(), auth()->id());

            return __($request->input('by') === 'refused' ? 'theatre.consent_refused' : 'theatre.consent_saved');
        });
    }

    public function cancel(Request $request, $id)
    {
        $b = $this->booking($this->open(Theatre::mayBook() || Theatre::mayRun()), $id);

        return $this->answer(function () use ($b, $request) {
            Theatre::cancel($b, $request->input('reason'), $request->input('note'), auth()->id());

            return __('theatre.cancelled');
        });
    }

    public function restore($id)
    {
        $b = $this->booking($this->open(Theatre::mayBook()), $id);

        return $this->answer(function () use ($b) {
            Theatre::restore($b);

            return __('theatre.restored');
        });
    }

    public function reading(Request $request, $id)
    {
        $b = $this->booking($this->open(Theatre::mayRun()), $id);

        return $this->answer(function () use ($b, $request) {
            $r = Theatre::reading($b, $request->all(), auth()->id());
            $tell = $r->relationLoaded('coma') && $r->coma ? \App\Utils\ComaScore::tellNow($r->coma) : null;

            return $tell ? [__('theatre.reading_saved').' '.$tell, true] : __('theatre.reading_saved');
        });
    }

    /** A reading written wrongly: whoever wrote it, the same day. */
    public function removeReading($id, $reading_id)
    {
        $b = $this->booking($this->open(Theatre::mayRun()), $id);
        $r = $b->readings()->findOrFail($reading_id);

        return $this->answer(function () use ($r) {
            if ((int) $r->recorded_by !== (int) auth()->id() || $r->created_at->lt(now()->subDay())) {
                throw new TheatreException(__('theatre.e_reading_mine'));
            }
            // its coma score goes with it
            if (\App\Utils\ComaScore::ready()) {
                \App\ComaScore::where('business_id', $r->business_id)->where('theatre_booking_id', $r->theatre_booking_id)
                    ->whereBetween('observed_at', [$r->taken_at->copy()->startOfMinute(), $r->taken_at->copy()->endOfMinute()])
                    ->whereNotIn('id', [(int) (optional(\App\TheatreCheck::where('theatre_booking_id', $r->theatre_booking_id)->where('step', 'recovery')->first())->notes['coma_id'] ?? 0)])->delete();
            }
            $r->delete();

            return __('theatre.reading_removed');
        });
    }

    public function report(Request $request, $id)
    {
        $b = $this->booking($this->open(Theatre::mayRun()), $id);

        return $this->answer(function () use ($b, $request) {
            Theatre::report($b, $request->all(), auth()->id());

            return __('theatre.report_saved');
        });
    }

    public function note(Request $request, $id)
    {
        $b = $this->booking($this->open(Theatre::mayRun()), $id);

        return $this->answer(function () use ($b, $request) {
            Theatre::note($b, $request->input('body'), auth()->id());

            return __('theatre.note_saved');
        });
    }

    /** On paper: consent (to sign), checklist (for a power cut), report. */
    public function paper(Request $request, $id, $what)
    {
        $business_id = $this->open(Theatre::maySee());
        abort_unless(in_array($what, ['consent', 'checklist', 'report'], true), 404);
        $b = $this->booking($business_id, $id);
        $b->load(['team.by', 'readings.by', 'notesAdded.by', 'reporter']);
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang')); // the language of the patient
        }

        return view('theatre.paper_'.$what, ['b' => $b, 'checks' => $b->checks->keyBy('step'), 'business' => \App\Business::find($business_id), 'facts' => Theatre::facts($b)]);
    }

    public function printDay(Request $request)
    {
        $business_id = $this->open(Theatre::mayPlan());
        $day = $this->day($request, 'day', today());

        return view('theatre.paper_day', ['day' => $day, 'list' => Theatre::programme($business_id, $day)['list']->where('status', '!=', 'cancelled'), 'business' => \App\Business::find($business_id)]);
    }

    public function followUp(Request $request)
    {
        $business_id = $this->open(Theatre::mayPlan());
        $to = $this->day($request, 'to', today());
        $from = $this->day($request, 'from', today()->subDays(29));
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $from = $from->max($to->copy()->subDays(366));

        return view('theatre.follow', ['r' => Theatre::followUp($business_id, $from, $to)]);
    }
}
