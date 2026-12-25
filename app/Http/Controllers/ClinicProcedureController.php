<?php

namespace App\Http\Controllers;

use App\ClinicProcedure;
use App\Consultation;
use App\PatientProcedure;
use App\Utils\ClinicProcedures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Procedures we do" (App\Utils\ClinicProcedures): the shared list with the clinic's choices and prices,
 * its own procedures, the lab tests that are really procedures (moved over), the procedures done, and adding one to
 * a consultation after it is finished.
 */
class ClinicProcedureController extends Controller
{
    private function on(): int
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        if (! is_array($mods) || ! in_array('hospital', $mods) || ! ClinicProcedures::available()) {
            abort(404);
        }

        return (int) request()->session()->get('user.business_id');
    }

    private function manager(): void
    {
        if (! ClinicProcedures::canManage()) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function back(bool $ok, string $msg)
    {
        return redirect('clinic/procedures')->with('status', ['success' => $ok, 'msg' => $msg]);
    }

    /** The setup page. */
    public function index()
    {
        $bid = $this->on();
        $this->manager();
        $board = ClinicProcedures::board($bid);
        $candidates = ClinicProcedures::labCandidates($bid);
        $tabs = \App\Utils\SharedTests::available() ? array_values(array_filter(['lab', 'imaging'], fn ($k) => \App\Utils\SharedTests::canManage($k) && ($k === 'lab' || \App\Utils\SharedTests::imagingOn($bid)))) : [];

        return view('clinic.procedures.index', compact('board', 'candidates', 'tabs'));
    }

    /** Saves the changed lines (JSON "changes": [{sid|id, on, fee, free}]); nothing is saved when one is refused. */
    public function save(Request $request)
    {
        $bid = $this->on();
        $this->manager();
        $changes = json_decode((string) $request->input('changes'), true);
        if (! is_array($changes) || ! $changes) {
            return $this->back(false, __('procedures.err_nothing'));
        }
        $plan = [];
        foreach (array_slice($changes, 0, 300) as $c) {
            $sid = (int) ($c['sid'] ?? 0);
            $id = (int) ($c['id'] ?? 0);
            $shared = $sid ? DB::table('shared_procedures')->where('id', $sid)->where('is_active', 1)->first() : null;
            $row = $sid ? ClinicProcedure::forBusiness($bid)->where('shared_id', $sid)->orderBy('id')->first() : ($id ? ClinicProcedure::forBusiness($bid)->find($id) : null);
            if (($sid && ! $shared) || (! $sid && ! $row)) {
                return $this->back(false, __('procedures.err_pick'));
            }
            $on = ! empty($c['on']);
            $free = ! empty($c['free']);
            $name = $row->name ?? ClinicProcedures::sharedName($shared);
            if ($on && ($why = ClinicProcedures::priceRefusal($c['fee'] ?? null, $free))) {
                return $this->back(false, $name.': '.$why);
            }
            $plan[] = ['sid' => $sid, 'row' => $row, 'on' => $on, 'fee' => $free ? 0.0 : round((float) ($c['fee'] ?? 0), 4)];
        }
        DB::beginTransaction();
        try {
            foreach ($plan as $p) {
                if (! $p['on']) {
                    if ($p['row']) {
                        $p['row']->update(['is_active' => 0]);
                    }
                    continue;
                }
                $row = $p['row'] ?: ClinicProcedures::ensureRow($bid, $p['sid'], $p['fee'], (int) auth()->id());
                $row->update(['is_active' => 1, 'fee' => $p['fee']]);
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('ClinicProcedureController save: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $this->back(false, __('messages.something_went_wrong'));
        }

        return $this->back(true, trans_choice('procedures.saved', count($plan), ['n' => count($plan)]));
    }

    /** One of the clinic's own (not on the shared list). */
    public function addOwn(Request $request)
    {
        $bid = $this->on();
        $this->manager();
        $name = mb_substr(trim((string) $request->input('name')), 0, 191);
        if (mb_strlen($name) < 3) {
            return $this->back(false, __('procedures.err_name'));
        }
        if (ClinicProcedure::forBusiness($bid)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            return $this->back(false, __('procedures.err_exists', ['name' => $name]));
        }
        if ($s = ClinicProcedures::matchShared($name)) {
            return $this->back(false, __('procedures.err_on_list', ['name' => ClinicProcedures::sharedName($s)]));
        }
        $free = $request->boolean('free');
        if ($why = ClinicProcedures::priceRefusal($request->input('fee'), $free)) {
            return $this->back(false, $name.': '.$why);
        }
        $sp = in_array($request->input('specialty'), ClinicProcedures::SPECIALTIES, true) ? $request->input('specialty') : null;
        ClinicProcedure::create(['business_id' => $bid, 'name' => $name, 'specialty' => $sp, 'fee' => $free ? 0 : round((float) $request->input('fee'), 4),
            'is_active' => 1, 'created_by' => auth()->id()]);

        return $this->back(true, __('procedures.own_added', ['name' => $name]));
    }

    /** A lab test that is a procedure: moved over, with everything asked of it. */
    public function moveLab(Request $request, int $id)
    {
        $bid = $this->on();
        $this->manager();
        DB::beginTransaction();
        try {
            $r = ClinicProcedures::moveLabTest($bid, $id, (int) auth()->id());
            DB::commit();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            DB::rollBack();

            return $this->back(false, __('procedures.err_pick'));
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('ClinicProcedureController moveLab: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $this->back(false, __('messages.something_went_wrong'));
        }

        return $this->back(true, trans_choice('procedures.moved', count($r['moved']), ['name' => $r['test'], 'n' => count($r['moved'])]));
    }

    /** The procedures done, for any dates (the doctor sees his own unless he sees every consultation). */
    public function done(Request $request)
    {
        $bid = $this->on();
        $u = auth()->user();
        $all = $u->can('consultation.view_all') || ClinicProcedures::canManage();
        if (! $all && ! $u->can('consultation.view_own')) {
            abort(403, 'Unauthorized action.');
        }
        try {
            $from = \Carbon\Carbon::parse($request->input('from', now()->startOfMonth()->toDateString()))->startOfDay();
            $to = \Carbon\Carbon::parse($request->input('to', now()->toDateString()))->endOfDay();
        } catch (\Exception $e) {
            [$from, $to] = [now()->startOfMonth(), now()->endOfDay()];
        }
        $rows = PatientProcedure::forBusiness($bid)->whereBetween('done_at', [$from, $to])->when(! $all, fn ($q) => $q->where('done_by', $u->id))
            ->with(['contact', 'doneBy', 'transaction'])->orderByDesc('done_at')->orderByDesc('id')->get();
        foreach ($rows as $p) {
            $p->pay = ClinicProcedures::payState($p);
        }

        $waiting = ClinicProcedures::paidWaiting($bid);   // paid, never done: whatever the dates

        return view('clinic.procedures.done', compact('rows', 'from', 'to', 'all', 'waiting'));
    }

    /** The doctor's search of the shared list from the form (procedures the clinic has not set up). */
    public function search(Request $request)
    {
        $bid = $this->on();
        if (! ClinicProcedures::canRecord()) {
            abort(403, 'Unauthorized action.');
        }

        return response()->json(['items' => ClinicProcedures::notOffered($bid, mb_substr(trim((string) $request->input('q')), 0, 80)),
            'manage' => ClinicProcedures::canManage()]);
    }

    private function consultationFor(int $bid, int $id): Consultation
    {
        $c = Consultation::forBusiness($bid)->findOrFail($id);
        $u = auth()->user();
        if (! ClinicProcedures::canRecord() || ((int) $c->consulted_by !== (int) $u->id && ! $u->can('consultation.view_all'))) {
            abort(403, 'Unauthorized action.');
        }

        return $c;
    }

    /** Adding a procedure to a consultation (a finished one too: done after the notes were closed). */
    public function create(int $id)
    {
        $bid = $this->on();
        $consultation = $this->consultationFor($bid, $id);
        $consultation->load('patient');
        if (ClinicProcedures::offered($bid)->isEmpty() && ! ClinicProcedures::canManage()) {
            return redirect()->action([ConsultationController::class, 'show'], [$consultation->id])
                ->with('status', ['success' => false, 'msg' => __('procedures.none_doctor')]);
        }

        $visit = $consultation->visit_id ? \App\Visit::find($consultation->visit_id) : null;
        $booked = $visit && \App\Utils\VisitFee::ready() ? ClinicProcedures::bookedOf($visit->id) : collect();   // asked at the front desk, nobody said yet

        return view('clinic.procedures.add', compact('consultation', 'visit', 'booked'));
    }

    public function store(Request $request, int $id)
    {
        $bid = $this->on();
        $c = $this->consultationFor($bid, $id);
        [$why, $plan] = ClinicProcedures::readForm($request, $bid);
        if ($why) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }
        $visit = $c->visit_id ? \App\Visit::find($c->visit_id) : null;
        $say = $visit && \App\Utils\VisitFee::ready() ? (array) $request->input('proc_booked', []) : [];
        foreach ($say ? ClinicProcedures::bookedOf($visit->id) : [] as $p) {
            if (! in_array($say[$p->id] ?? '', ['done', 'not'], true)) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('procedures.err_say_booked', ['name' => e(ClinicProcedures::displayName($p))])]);
            }
        }
        if (! $plan['ticked'] && ! $plan['add'] && ! $say) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('procedures.err_none_ticked')]);
        }
        DB::beginTransaction();
        try {
            $said = $say ? ClinicProcedures::finishBooked($visit, $request, $c, (int) auth()->id()) : ['done' => [], 'off' => [], 'kept' => []];
            $new = ClinicProcedures::saveForm($plan, $bid, $c, $visit, (int) $c->contact_id, (int) auth()->id(), $visit->location_id ?? $c->location_id, null, array_merge($said['done'], $said['kept']));
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('ClinicProcedureController store: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }

        $names = fn (array $l) => collect($l)->map(fn ($p) => e(ClinicProcedures::displayName($p)))->unique()->implode(', ');
        $before = array_filter($new, fn ($p) => $p->paid_before);
        $billed = array_filter($new, fn ($p) => ! $p->paid_before);
        $m = array_filter([
            $billed ? trans_choice('procedures.recorded', count($billed), ['n' => count($billed)]) : null,
            $said['done'] ? __('procedures.v_recorded', ['names' => $names($said['done'])]) : null,
            $before ? __('procedures.v_paid_before', ['names' => $names($before)]) : null,
            $said['off'] ? __('procedures.v_off', ['names' => $names($said['off'])]) : null,
            $said['kept'] ? __('procedures.v_kept', ['names' => $names($said['kept'])]) : null,
        ]);

        // the same procedure, already in this consultation: nothing was added, and it says so
        return redirect()->action([ConsultationController::class, 'show'], [$c->id])
            ->with('status', ['success' => (bool) $m, 'msg' => $m ? implode(' ', $m) : __('procedures.nothing_new')]);
    }

    /** A procedure recorded by mistake: crossed out, its invoice voided (nothing paid). */
    public function strike(Request $request, int $id)
    {
        $bid = $this->on();
        $p = PatientProcedure::forBusiness($bid)->findOrFail($id);
        $back = $p->consultation_id ? redirect()->action([ConsultationController::class, 'show'], [$p->consultation_id])
            : redirect($p->visit_id && auth()->user()->can('visit.view') ? 'visits/'.$p->visit_id : 'clinic/procedures/done');
        if (! ClinicProcedures::mayStrike($p)) {
            return $back->with('status', ['success' => false, 'msg' => __('procedures.err_strike_who')]);
        }
        $reason = trim((string) $request->input('reason'));
        if (mb_strlen($reason) < 3) {
            return $back->with('status', ['success' => false, 'msg' => __('procedures.err_strike_reason')]);
        }
        if ($why = ClinicProcedures::strikeBlocker($p)) {
            return $back->with('status', ['success' => false, 'msg' => $why]);
        }
        DB::beginTransaction();
        try {
            ClinicProcedures::strike($p, $reason, (int) auth()->id());
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('ClinicProcedureController strike: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $back->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }

        return $back->with('status', ['success' => true, 'msg' => __('procedures.struck', ['name' => $p->name])]);
    }

    /** From the activity log: a procedure opens on its consultation, else on its visit, else in the list. */
    public function showDone(int $id)
    {
        $bid = $this->on();
        $p = PatientProcedure::forBusiness($bid)->findOrFail($id);

        if (! $p->consultation_id && $p->visit_id && auth()->user()->can('visit.view')) {
            return redirect('visits/'.$p->visit_id);
        }
        $day = ($p->done_at ?: $p->created_at)->toDateString();

        return $p->consultation_id ? redirect()->action([ConsultationController::class, 'show'], [$p->consultation_id])
            : redirect('clinic/procedures/done?from='.$day.'&to='.$day);
    }
}
