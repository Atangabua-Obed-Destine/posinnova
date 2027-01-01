<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\EyeCare as Eye;
use App\Utils\Registers as R;
use Illuminate\Http\Request;

/** Eye exams and glasses (App\Utils\EyeCare). */
class EyeController extends Controller
{
    use RegisterPages;

    private function enter($ok = null): int
    {
        $mods = session('business.enabled_modules', []);
        $bid = (int) session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Eye::on($bid), 404);
        abort_unless($ok ?? Eye::mayLook(), 403, 'Unauthorized action.');

        return $bid;
    }

    public function index(Request $request)
    {
        $bid = $this->enter();

        return view('eye.index', ['today' => Eye::today($bid), 'missed' => Eye::missed($bid), 'ordered' => Eye::making($bid, 'ordered'), 'ready' => Eye::making($bid, 'ready'), 'recent' => Eye::recent($bid)->paginate(30), 'clinic' => session('business.name')]);
    }

    public function find(Request $request)
    {
        $bid = $this->enter();
        $q = trim((string) $request->input('q'));

        return response()->json(['results' => mb_strlen($q) < 2 ? [] : R::find($bid, $q)]);
    }

    public function figures(Request $request)
    {
        $bid = $this->enter();
        [$from, $to] = $this->period($request);

        return view('eye.figures', ['x' => Eye::figures($bid, $from, $to), 'from' => $from, 'to' => $to]);
    }

    /** The eyes of one patient: every exam. */
    public function show($id)
    {
        $bid = $this->enter();
        $p = R::patient($bid, $id);
        abort_unless($p, 404);

        return view('eye.show', ['p' => $p, 'exams' => Eye::of($bid, $p->id), 'work' => Eye::mayWork(), 'dead' => R::dead($p), 'clinic' => session('business.name')]);
    }

    /** From the activity log: one exam, on the page of its patient. */
    public function exam($id)
    {
        return redirect('eyes/'.Eye::find($this->enter(), $id)->contact_id);
    }

    public function create($id)
    {
        $bid = $this->enter(Eye::mayWork());
        $p = R::patient($bid, $id);
        abort_unless($p, 404);

        return view('eye.form', ['p' => $p, 'last' => Eye::before($bid, $p->id)]);
    }

    public function store(Request $request, $id)
    {
        $bid = $this->enter(Eye::mayWork());
        $p = R::patient($bid, $id);
        abort_unless($p, 404);

        return $this->answer(function (&$go) use ($bid, $request, $p) {
            $x = Eye::save($bid, ['contact_id' => $p->id] + $request->all(), auth()->user());
            $go = url('eyes/'.$p->id);
            $bad = collect(Eye::worries($x->fresh('patient')))->pluck(1);

            return $bad->isNotEmpty() ? [__('eye.ok_save').' '.$bad->implode(' · ')] : __('eye.ok_save');
        });
    }

    /** order | ready | given | dropped | undo | next | strike */
    public function act(Request $request, $id, $what)
    {
        $x = Eye::find($this->enter(Eye::mayWork()), $id);
        $u = auth()->user();
        $in = $request->all();

        return $this->answer(function () use ($x, $u, $in, $what) {
            if ($what === 'next') {
                Eye::next($x, $in);

                return __('dental.ok_next');
            }
            if ($what === 'strike') {
                Eye::strike($x, $in, $u);

                return __('dental.ok_strike');
            }
            Eye::make($x, $what, $in, $u);

            return __('eye.ok_make_'.$what);
        });
    }

    /** glasses: for any optician | sight: the result of the exam */
    public function paper(Request $request, $id, $what)
    {
        $x = Eye::find($this->enter(), $id);
        abort_if($x->struck_at || ($what === 'glasses' && ! $x->glasses), 404);

        return view('eye.paper', ['x' => $x, 'p' => $x->patient, 'what' => $what, 'business' => $this->language($request)]);
    }
}
