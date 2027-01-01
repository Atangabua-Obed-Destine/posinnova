<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\Registers as R;
use App\Utils\SickleCare as Sickle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The register of people living with sickle cell disease (App\Utils\SickleCare). */
class RegisterSickleController extends Controller
{
    use RegisterPages;

    private function enter(): int
    {
        abort_unless(Sickle::ready(), 404);

        return $this->open(R::may('sickle'));
    }

    public function index()
    {
        $bid = $this->enter();

        return view('registers.sickle.index', ['crises' => Sickle::inCrisis($bid), 'today' => Sickle::today($bid), 'late' => Sickle::late($bid), 'enter' => Sickle::toEnter($bid), 'clinic' => session('business.name')]);
    }

    public function all(Request $request)
    {
        $bid = $this->enter();
        $f = ['status' => in_array($request->input('status'), ['open', 'ended', 'all'], true) ? $request->input('status') : 'open', 'q' => is_scalar($request->input('q')) ? (string) $request->input('q') : ''];

        return view('registers.sickle.list', ['list' => Sickle::page($bid, $f)->paginate(50)->appends($f), 'f' => $f]);
    }

    public function create(Request $request)
    {
        $bid = $this->enter();
        $p = R::patient($bid, $request->input('contact_id'));
        if ($p && ($had = \App\SickleFile::forBusiness($bid)->where('contact_id', $p->id)->where('status', 'open')->value('id'))) {
            return redirect(url('registers/sickle/'.$had));
        }

        return view('registers.sickle.form', ['f' => null, 'p' => $p]);
    }

    public function store(Request $request)
    {
        $bid = $this->enter();

        return $this->answer(function (&$go) use ($bid, $request) {
            $f = Sickle::save($bid, $request->all(), auth()->user());
            $go = url('registers/sickle/'.$f->id);

            return __('sickle.ok_open', ['n' => $f->number]);
        });
    }

    public function show($id)
    {
        $f = Sickle::find($this->enter(), $id);

        return view('registers.sickle.show', ['f' => $f, 'p' => $f->patient, 'work' => $f->status === 'open' && ! R::dead($f->patient), 'due' => Sickle::due($f), 'clinic' => session('business.name')]);
    }

    public function edit($id)
    {
        $f = Sickle::find($this->enter(), $id);
        abort_unless($f->status === 'open', 404);

        return view('registers.sickle.form', ['f' => $f, 'p' => $f->patient]);
    }

    public function update(Request $request, $id)
    {
        $f = Sickle::find($bid = $this->enter(), $id);

        return $this->answer(function (&$go) use ($bid, $f, $request) {
            Sickle::save($bid, $request->all(), auth()->user(), $f);
            $go = url('registers/sickle/'.$f->id);

            return __('sickle.ok_save');
        });
    }

    /** Followed elsewhere, or refuses: said once, with the reason. */
    public function pass(Request $request)
    {
        $bid = $this->enter();

        return $this->answer(function () use ($bid, $request) {
            $why = R::text($request->all(), 'pass_why', 190);
            if (mb_strlen((string) $why) < 4) {
                throw \App\Utils\TheatreException::items(['pass_why' => __('theatre.e_why_words')]);
            }
            $p = R::patient($bid, $request->input('contact_id'));
            abort_unless($p, 404);
            DB::table('care_passed')->insert(['business_id' => $bid, 'program' => 'sickle', 'contact_id' => $p->id, 'why' => $why, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);

            return __('sickle.ok_pass');
        });
    }

    /** visit | crisis | move | check | next | strike | end | again */
    public function act(Request $request, $id, $what)
    {
        $f = Sickle::find($this->enter(), $id);
        $u = auth()->user();
        $in = $request->all();

        return $this->answer(function () use ($f, $u, $in, $what) {
            switch ($what) {
                case 'visit':
                    Sickle::visit($f, $in, $u);

                    return __('sickle.ok_visit');
                case 'crisis':
                    $c = Sickle::crisis($f, $in, $u);

                    return $c->danger && ! $c->seen_at ? [__('sickle.ok_crisis_hot')] : __('sickle.ok_crisis');
                case 'move':
                    Sickle::move($f, $in['crisis'] ?? 0, (string) ($in['to'] ?? ''), $u);

                    return __('sickle.ok_save');
                case 'check':
                    Sickle::check($f, $in, $u);

                    return __('sickle.ok_save');
                case 'next':
                    Sickle::next($f, $in);

                    return __('dental.ok_next');
                case 'strike':
                    abort_unless(isset(Sickle::PARTS[$in['part'] ?? '']), 404);
                    Sickle::strike($f, $in['part'], $in['row'] ?? 0, $in, $u);

                    return __('dental.ok_strike');
                case 'end':
                    Sickle::end($f, $in, $u);

                    return __('sickle.ok_end');
                case 'again':
                    Sickle::again($f);

                    return __('sickle.ok_save');
            }
        });
    }

    /** card: to carry always, for any hospital | advice: for the family */
    public function paper(Request $request, $id, $what)
    {
        $f = Sickle::find($this->enter(), $id);

        return view('registers.sickle.paper', ['f' => $f, 'p' => $f->patient, 'what' => $what, 'business' => $this->language($request)]);
    }
}
