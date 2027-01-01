<?php

namespace App\Http\Controllers;

use App\Admission;
use App\Http\Controllers\Concerns\RegisterPages;
use App\IcuStay;
use App\Utils\BloodBank;
use App\Utils\IntensiveCare as Icu;
use Illuminate\Http\Request;

/** The hourly sheet of intensive care (App\Utils\IntensiveCare). */
class IntensiveCareController extends Controller
{
    use RegisterPages;

    private function enter($ok = null): int
    {
        $mods = session('business.enabled_modules', []);
        $bid = (int) session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Icu::on($bid), 404);
        abort_unless($ok ?? Icu::maySee(), 403, 'Unauthorized action.');

        return $bid;
    }

    public function index(Request $request)
    {
        $bid = $this->enter();
        [$from, $to] = $this->period($request);

        return view('icu.index', ['board' => Icu::board($bid), 'past' => Icu::past($bid)->paginate(20)->appends($request->only('from', 'to')), 'fig' => Icu::figures($bid, $from, $to), 'from' => $from, 'to' => $to]);
    }

    /** Opens the sheet for a patient in a bed. */
    public function create($admission)
    {
        $bid = $this->enter(Icu::mayWrite());
        $a = Admission::forBusiness($bid)->whereHas('patient')->with(['patient.patientDetails', 'ward', 'bed'])->findOrFail((int) $admission);
        if ($s = Icu::of($a->id)) {
            return redirect(url('icu/'.$s->id));
        }

        return view('icu.begin', ['a' => $a, 's' => (object) Icu::usual($a)]);
    }

    public function store(Request $request, $admission)
    {
        $bid = $this->enter(Icu::mayWrite());
        $a = Admission::forBusiness($bid)->whereHas('patient')->with('patient.patientDetails')->findOrFail((int) $admission);

        return $this->answer(function (&$go) use ($a, $request) {
            $s = Icu::begin($a, $request->all(), auth()->user());
            $go = url('icu/'.$s->id);

            return __('icu.ok_begin');
        });
    }

    private function day(Request $request, IcuStay $s)
    {
        $d = BloodBank::date($request->input('day'));

        return $d && $d->lte(today()) && $d->gte($s->started_at->copy()->subDay()->startOfDay()) ? $d : ($s->ended_at ?: null);
    }

    public function show(Request $request, $id)
    {
        $s = Icu::find($this->enter(), $id);
        $last = Icu::last($s);

        return view('icu.show', ['s' => $s, 'p' => $s->patient, 'a' => $s->admission, 'last' => $last, 'due' => Icu::due($s, $last), 'work' => ! $s->ended_at, 'order' => $s->orders()->with('by')->first(),
            'sheet' => Icu::sheet($s, $this->day($request, $s)), 'pumps' => $s->pumps()->with('drip')->get(), 'day' => $s->days()->with('by')->first()]);
    }

    public function write($id)
    {
        $s = Icu::find($this->enter(Icu::mayWrite()), $id);
        if ($s->ended_at) {
            return redirect(url('icu/'.$s->id));
        }

        return view('icu.hour', ['s' => $s, 'p' => $s->patient, 'last' => Icu::last($s), 'order' => $s->orders()->first()]);
    }

    /** goals | hour | order | line | out | pump | speed | new | stop | day | strike | end */
    public function act(Request $request, $id, $what)
    {
        $s = Icu::find($this->enter(), $id);
        $u = auth()->user();
        $in = $request->all();
        abort_unless($what === 'order' ? Icu::mayOrder() : Icu::mayWrite(), 403, 'Unauthorized action.');

        return $this->answer(function (&$go) use ($s, $u, $in, $what) {
            switch ($what) {
                case 'hour':
                    [$h, $bad] = Icu::hour($s, $in, $u);
                    $go = url('icu/'.$s->id);
                    if (! empty($in['sugar'])) {
                        session(['icu_sugar' => (string) ($in['sugar_unit'] ?? 'mgdl')]);   // the meter of this ward
                    }

                    return $bad ? [__('icu.ok_hour', ['time' => $h->at->format('H:i')]).' '.__('vchecks.tell_now', ['what' => implode(' · ', $bad)])] : __('icu.ok_hour', ['time' => $h->at->format('H:i')]);
                case 'goals':
                    Icu::setGoals($s, $in);
                    break;
                case 'order':
                    Icu::order($s, $in, $u);
                    break;
                case 'line':
                    Icu::line($s, $in, $u);
                    break;
                case 'out':
                    $l = Icu::out($s, $in, $u);
                    if (in_array($l->kind, ['tube', 'trach'], true) && Icu::ventilated($s)) {
                        return [__('icu.ok_tube_out')];
                    }
                    break;
                case 'pump':
                    Icu::pump($s, $in, $u);
                    break;
                case 'speed':
                case 'new':
                case 'stop':
                    Icu::movePump($s, $in, $what, $u);
                    break;
                case 'day':
                    Icu::day($s, $in, $u);
                    break;
                case 'strike':
                    Icu::strike($s, $in['row'] ?? 0, $in, $u);

                    return __('dental.ok_strike');
                case 'end':
                    Icu::end($s, $in, $u);

                    return __('icu.ok_end');
            }

            return __('icu.ok_save');
        });
    }

    /** sheet: the 24 hours | blank: the same, empty, for when the power is off */
    public function paper(Request $request, $id, $what)
    {
        $s = Icu::find($this->enter(), $id);

        return view('icu.paper', ['s' => $s, 'p' => $s->patient, 'a' => $s->admission, 'what' => $what, 'business' => $this->language($request), 'sheet' => Icu::sheet($s, $this->day($request, $s)), 'order' => $s->orders()->first()]);
    }
}
