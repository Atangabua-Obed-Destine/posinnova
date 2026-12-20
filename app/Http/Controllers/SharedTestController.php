<?php

namespace App\Http\Controllers;

use App\Utils\SharedTests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Tests and scans we offer" (App\Utils\SharedTests). The shared list with the hospital's choices: what it
 * does and at what price, its own tests, and the tests doctors asked "done here" that wait for a price.
 * Also the doctor's search in the whole list from the consultation form.
 */
class SharedTestController extends Controller
{
    private function hospitalOn(): void
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        if (! is_array($mods) || ! in_array('hospital', $mods) || ! SharedTests::available()) {
            abort(404);
        }
    }

    /** The kind asked for, if this user manages it; else the other one he manages; else 403. */
    private function kind(Request $request): string
    {
        $bid = (int) $request->session()->get('user.business_id');
        $want = $request->input('kind') === 'imaging' ? 'imaging' : 'lab';
        $can = fn ($k) => SharedTests::canManage($k) && ($k === 'lab' || SharedTests::imagingOn($bid));
        if ($can($want)) {
            return $want;
        }
        $other = $want === 'lab' ? 'imaging' : 'lab';
        if ($can($other) && ! $request->filled('kind')) {
            return $other;
        }
        abort(403, 'Unauthorized action.');
    }

    public function index(Request $request)
    {
        $this->hospitalOn();
        $kind = $this->kind($request);
        $bid = (int) $request->session()->get('user.business_id');
        $board = SharedTests::board($bid, $kind);
        $pending = $board['shared']->filter(fn ($s) => $s->row && $s->row->price_pending)->map(fn ($s) => $s->row)
            ->concat($board['own']->where('price_pending', 1))->values();
        foreach ($pending as $p) {
            $p->waiting = SharedTests::waiting($bid, $kind, (int) $p->id);
        }
        $tabs = array_values(array_filter(['lab', 'imaging'], fn ($k) => SharedTests::canManage($k) && ($k === 'lab' || SharedTests::imagingOn($bid))));

        return view('clinic.shared_tests.index', compact('kind', 'board', 'pending', 'tabs'));
    }

    /**
     * Saves the changed lines (JSON "changes": [{sid|id, on, fee, free, range, hours}]). Everything is checked first;
     * nothing is saved when one line is refused.
     */
    public function save(Request $request)
    {
        $this->hospitalOn();
        $kind = $this->kind($request);
        $bid = (int) $request->session()->get('user.business_id');
        $uid = (int) auth()->id();
        $changes = json_decode((string) $request->input('changes'), true);
        if (! is_array($changes) || ! $changes) {
            return $this->back($kind, false, __('shared_tests.err_nothing'));
        }
        if (count($changes) > 500) {
            return $this->back($kind, false, __('shared_tests.err_too_many'));
        }
        $table = SharedTests::table($kind);
        $plan = [];
        foreach ($changes as $c) {
            if (! is_array($c)) {
                return $this->back($kind, false, __('shared_tests.err_pick'));
            }
            $sid = (int) ($c['sid'] ?? 0);
            $id = (int) ($c['id'] ?? 0);
            $shared = $sid ? DB::table(SharedTests::sharedTable($kind))->where('id', $sid)->where('is_active', 1)->first() : null;
            $row = $sid ? SharedTests::rowFor($bid, $kind, $sid) : ($id ? DB::table($table)->where('business_id', $bid)->whereNull('deleted_at')->where('id', $id)->first() : null);
            if (($sid && ! $shared) || (! $sid && ! $row)) {
                return $this->back($kind, false, __('shared_tests.err_pick'));
            }
            $name = $row->name ?? SharedTests::sharedName($shared);
            $on = ! empty($c['on']);
            $free = ! empty($c['free']);
            $fee = $c['fee'] ?? null;
            if ($on && ($why = SharedTests::priceRefusal($fee, $free))) {
                return $this->back($kind, false, $name.': '.$why);
            }
            $range = mb_substr(trim((string) ($c['range'] ?? '')), 0, 191);
            $hours = trim((string) ($c['hours'] ?? ''));
            if ($hours !== '' && (! ctype_digit($hours) || (int) $hours > 2000)) {
                return $this->back($kind, false, $name.': '.__('shared_tests.err_hours'));
            }
            if (! $on && $row && $row->price_pending && SharedTests::waiting($bid, $kind, (int) $row->id)->isNotEmpty()) {
                return $this->back($kind, false, __('shared_tests.err_off_waiting', ['name' => $name]));
            }
            $plan[] = compact('sid', 'row', 'on', 'free', 'fee', 'range', 'hours') + ['has_range' => array_key_exists('range', $c), 'has_hours' => array_key_exists('hours', $c)];
        }

        $billed = 0;
        DB::beginTransaction();
        try {
            foreach ($plan as $p) {
                if (! $p['on']) {
                    if ($p['row']) {
                        DB::table($table)->where('id', $p['row']->id)->update(['is_active' => 0, 'price_pending' => 0, 'updated_at' => now()]);
                    }
                    continue;
                }
                $id = $p['row'] ? (int) $p['row']->id : SharedTests::ensureRow($bid, $kind, $p['sid'], $uid);
                $set = ['updated_at' => now()];
                if ($kind === 'lab' && $p['has_range']) {
                    $set['normal_range'] = $p['range'] !== '' ? $p['range'] : null;
                }
                if ($kind === 'lab' && $p['has_hours']) {
                    $set['turnaround_hours'] = $p['hours'] !== '' ? (int) $p['hours'] : null;
                }
                DB::table($table)->where('id', $id)->update($set);
                $billed += SharedTests::setPrice($bid, $kind, $id, $p['free'] ? 0.0 : round((float) $p['fee'], 4), $uid);
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('SharedTestController save: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $this->back($kind, false, __('messages.something_went_wrong'));
        }

        return $this->back($kind, true, trans_choice('shared_tests.saved', count($plan), ['n' => count($plan)])
            .($billed ? ' '.trans_choice('shared_tests.billed_n', $billed, ['n' => $billed]) : ''));
    }

    /** A test asked "done here": the hospital sets its price; the requests that waited are billed. */
    public function price(Request $request, string $kind, int $id)
    {
        $this->hospitalOn();
        $kind = $kind === 'imaging' ? 'imaging' : 'lab';
        $request->merge(['kind' => $kind]);
        $this->kind($request);
        $bid = (int) $request->session()->get('user.business_id');
        $row = DB::table(SharedTests::table($kind))->where('business_id', $bid)->whereNull('deleted_at')->where('id', $id)->first();
        if (! $row) {
            abort(404);
        }
        $free = $request->boolean('free');
        if ($why = SharedTests::priceRefusal($request->input('fee'), $free)) {
            return $this->back($kind, false, $row->name.': '.$why);
        }
        DB::beginTransaction();
        try {
            $billed = SharedTests::setPrice($bid, $kind, $id, $free ? 0.0 : round((float) $request->input('fee'), 4), (int) auth()->id());
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('SharedTestController price: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $this->back($kind, false, __('messages.something_went_wrong'));
        }

        return $this->back($kind, true, __('shared_tests.priced', ['name' => $row->name])
            .($billed ? ' '.trans_choice('shared_tests.billed_n', $billed, ['n' => $billed]) : ''));
    }

    /** The hospital does not do it after all: the waiting requests become slips for another facility. */
    public function notHere(Request $request, string $kind, int $id)
    {
        $this->hospitalOn();
        $kind = $kind === 'imaging' ? 'imaging' : 'lab';
        $request->merge(['kind' => $kind]);
        $this->kind($request);
        $bid = (int) $request->session()->get('user.business_id');
        $row = DB::table(SharedTests::table($kind))->where('business_id', $bid)->whereNull('deleted_at')->where('id', $id)->first();
        if (! $row) {
            abort(404);
        }
        if ($why = SharedTests::notDoneRefusal($bid, $kind, $id)) {
            return $this->back($kind, false, $why);
        }
        DB::beginTransaction();
        try {
            $slips = SharedTests::notDoneHere($bid, $kind, $id, (int) auth()->id());
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('SharedTestController notHere: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());

            return $this->back($kind, false, __('messages.something_went_wrong'));
        }
        if ($slips) {
            session()->flash('stp_slips', $slips);
        }

        return $this->back($kind, true, __('shared_tests.not_here_done', ['name' => $row->name])
            .($slips ? ' '.trans_choice('shared_tests.slips_n', count($slips), ['n' => count($slips)]) : ''));
    }

    /** The doctor's search in the whole list (consultation form). */
    public function search(Request $request)
    {
        $this->hospitalOn();
        $kind = $request->input('kind') === 'imaging' ? 'imaging' : 'lab';
        $bid = (int) $request->session()->get('user.business_id');
        if (! auth()->user()->can('consultation.create') && ! SharedTests::canAsk($kind)) {
            abort(403, 'Unauthorized action.');
        }
        if ($kind === 'imaging' && ! SharedTests::imagingOn($bid)) {
            return response()->json(['items' => []]);
        }
        $q = mb_substr(trim((string) $request->input('q')), 0, 80);
        $items = SharedTests::search($bid, $kind, $q);
        // PosInnova: a procedure typed in the lab / imaging search (an endoscopy, a hearing test) is shown as one, to be
        // ticked under "Procedures done" - never asked of the lab (App\Utils\ClinicProcedures)
        if (\App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::canRecord()) {
            foreach (\App\Utils\ClinicProcedures::notOffered($bid, $q, 5) as $p) {
                $items[] = ['key' => 'proc'.$p['sid'], 'proc' => 1, 'sid' => $p['sid'], 'name' => $p['name'], 'other' => $p['other'], 'group' => __('procedures.finder_is_proc'), 'note' => null];
            }
        }

        return response()->json(['items' => $items]);
    }

    private function back(string $kind, bool $ok, string $msg)
    {
        return redirect('clinic/tests-offered?kind='.$kind)->with('status', ['success' => $ok, 'msg' => $msg]);
    }
}
