<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\ActBill;
use App\Utils\PhysioCare as Physio;
use App\Utils\Registers;
use Illuminate\Http\Request;

/** Physiotherapy: courses, sessions, progress (App\Utils\PhysioCare). */
class PhysioController extends Controller
{
    use RegisterPages;

    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        $bid = (int) session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Physio::on($bid), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return $bid;
    }

    public function index(Request $request)
    {
        $bid = $this->open(Physio::mayLook());

        return view('physio.index', ['asked' => Physio::asked($bid), 'today' => Physio::today($bid), 'missed' => Physio::missed($bid), 'others' => Physio::others($bid), 'ended' => Physio::ended($bid), 'clinic' => session('business.name')]);
    }

    public function find(Request $request)
    {
        $bid = $this->open(Physio::mayAsk());
        $q = trim((string) $request->input('q'));

        return response()->json(['results' => mb_strlen($q) < 2 ? [] : Registers::find($bid, $q)]);
    }

    /** ?ask=1: a doctor asks, and the physiotherapist fills in the rest. */
    public function create(Request $request)
    {
        $ask = $request->boolean('ask') || ! Physio::mayWork();
        $bid = $this->open($ask ? Physio::mayAsk() : Physio::mayWork());
        $p = $request->filled('contact_id') ? Contact::where('business_id', $bid)->onlyPatients()->findOrFail((int) $request->input('contact_id')) : null;

        return view('physio.form', ['c' => null, 'p' => $p, 'ask' => $ask]);
    }

    public function store(Request $request)
    {
        $ask = $request->boolean('ask');
        $bid = $this->open($ask ? Physio::mayAsk() : Physio::mayWork());

        return $this->answer(function (&$go) use ($bid, $request, $ask) {
            $c = Physio::save($bid, $request->all(), auth()->user(), null, $ask);
            $go = url('physio/'.$c->id);

            return __($ask ? 'physio.ok_asked' : 'physio.ok_open');
        });
    }

    public function edit($id)
    {
        $c = Physio::find($this->open(Physio::mayWork()), $id);
        abort_if($c->status === 'ended', 404);

        return view('physio.form', ['c' => $c, 'p' => $c->patient, 'ask' => false]);
    }

    public function update(Request $request, $id)
    {
        $c = Physio::find($this->open(Physio::mayWork()), $id);

        return $this->answer(function (&$go) use ($c, $request) {
            Physio::save($c->business_id, $request->all(), auth()->user(), $c);
            $go = url('physio/'.$c->id);

            return __('reg.ok_saved');
        });
    }

    public function show($id)
    {
        $bid = $this->open(Physio::mayLook());
        $c = Physio::find($bid, $id);
        Physio::seen($c, auth()->user());

        return view('physio.show', ['c' => $c, 'p' => $c->patient, 'acts' => ActBill::acts($bid, 'physio'), 'work' => Physio::mayWork(), 'left' => Physio::left($c), 'list' => Physio::sessions($c), 'progress' => Physio::progress($c), 'clinic' => session('business.name')]);
    }

    /** session | buy | unbuy | bill | strike | next | end | again */
    public function act(Request $request, $id, $what)
    {
        $bid = $this->open(Physio::mayWork());
        $c = Physio::find($bid, $id);
        $u = auth()->user();
        $in = $request->all();

        return $this->answer(function () use ($c, $what, $in, $u) {
            switch ($what) {
                case 'session':
                    Physio::session($c, $in, $u);

                    return __('physio.ok_session');
                case 'buy':
                    Physio::buy($c, $in, $u);

                    return __('physio.ok_buy');
                case 'unbuy':
                    Physio::unbuy($c, $in['lot'] ?? 0, $u);

                    return __('physio.ok_unbuy');
                case 'bill':
                    Physio::billSession($c, $in['session'] ?? 0, $in, $u);

                    return __('physio.ok_buy');
                case 'strike':
                    Physio::strike($c, $in['session'] ?? 0, $in, $u);

                    return __('dental.ok_strike');
                case 'next':
                    Physio::next($c, $in);

                    return __('dental.ok_next');
                case 'end':
                    Physio::end($c, $in, $u);

                    return __('physio.ok_end');
                case 'again':
                    Physio::again($c);

                    return __('physio.ok_again');
            }
        });
    }

    /** sheet: for the patient (days, exercises at home) | report: for the doctor */
    public function paper(Request $request, $id, $what)
    {
        $c = Physio::find($this->open(Physio::mayLook()), $id);

        return view('physio.paper', ['c' => $c, 'p' => $c->patient, 'what' => $what, 'business' => $this->language($request), 'list' => Physio::sessions($c), 'progress' => Physio::progress($c)]);
    }

    public function figures(Request $request)
    {
        $bid = $this->open(Physio::mayLook());
        [$from, $to] = $this->period($request);

        return view('physio.figures', ['x' => Physio::figures($bid, $from, $to), 'from' => $from, 'to' => $to]);
    }
}
