<?php

namespace App\Http\Controllers;

use App\ClinicDocument;
use App\Http\Controllers\Concerns\RegisterPages;
use App\InjuryCase;
use App\Utils\CareFollow;
use App\Utils\HivTesting;
use App\Utils\InjuryCases as Cases;
use App\Utils\MindCare;
use App\Utils\Registers as R;
use App\Utils\SickleCare;
use App\Utils\Vaccines;
use Illuminate\Http\Request;

/** The registers (the first page, the numbers) and the register of accidents and violence (App\Utils\InjuryCases). */
class RegisterInjuryController extends Controller
{
    use RegisterPages;

    // ------------------------------------------------------------------ all the registers

    public function home()
    {
        $business_id = $this->open(R::mayAny());
        $mine = array_values(array_filter(R::ALL, fn ($k) => R::may($k)));
        $count = array_filter(R::ALL, fn ($k) => R::mayCount($k));
        if (count($mine) === 1 && ! auth()->user()->can('registers.figures')) {
            return redirect(url(R::URL[$mine[0]]));
        }
        $wait = [];
        foreach ($mine as $k) {
            $wait[$k] = ['injury' => fn () => [['reg.h_papers', Cases::paperWaiting($business_id)->count()]],
                'tb' => fn () => [['reg.h_late', CareFollow::late($business_id, 'tb')->count()], ['reg.h_enter', count(CareFollow::toEnter($business_id, 'tb'))]],
                'hiv' => fn () => [['reg.h_late', CareFollow::late($business_id, 'hiv')->count() + CareFollow::late($business_id, 'baby')->count()], ['reg.h_enter', count(CareFollow::toEnter($business_id, 'hiv')) + count(CareFollow::toEnter($business_id, 'baby'))], ['reg.h_tell', HivTesting::toTell($business_id)->count()]],
                'sickle' => fn () => [['sickle.h_crisis', SickleCare::inCrisis($business_id)->count()], ['reg.h_late', SickleCare::late($business_id)->count()], ['reg.h_enter', count(SickleCare::toEnter($business_id))]],
                'mind' => fn () => [['mind.h_asked', MindCare::asked($business_id)->count()], ['reg.h_late', MindCare::late($business_id)->count()]],
                'vaccine' => fn () => [['reg.h_late', Vaccines::late($business_id)->count()]], ][$k]();
        }

        return view('registers.home', ['mine' => $mine, 'count' => $count, 'wait' => $wait, 'keepers' => count(R::hivPeople($business_id))]);
    }

    /** Patients by name, phone or file number. */
    public function findPatient(Request $request)
    {
        $business_id = $this->open(R::may('injury') || R::may('hiv') || R::may('tb') || R::may('vaccine') || R::may('sickle') || R::may('mind'));
        $q = trim((string) $request->input('q'));

        return response()->json(['results' => mb_strlen($q) < 2 ? [] : R::find($business_id, $q, $request->input('only'))]);
    }

    /** The numbers of a register, without any name. */
    public function figures(Request $request, $what)
    {
        abort_unless(in_array($what, R::ALL, true), 404);
        $business_id = $this->open(R::mayCount($what));
        [$from, $to] = $this->period($request);
        $x = ['injury' => fn () => Cases::figures($business_id, $from, $to), 'vaccine' => fn () => Vaccines::figures($business_id, $from, $to), 'tb' => fn () => CareFollow::figures($business_id, 'tb', $from, $to),
            'sickle' => fn () => SickleCare::figures($business_id, $from, $to), 'mind' => fn () => MindCare::figures($business_id, $from, $to, R::may('mind')),
            'hiv' => fn () => ['tests' => HivTesting::figures($business_id, $from, $to), 'hiv' => CareFollow::figures($business_id, 'hiv', $from, $to), 'baby' => CareFollow::figures($business_id, 'baby', $from, $to)], ][$what]();

        return view('registers.figures', ['what' => $what, 'x' => $x, 'from' => $from, 'to' => $to, 'business' => $this->language($request), 'tabs' => array_values(array_filter(R::ALL, fn ($k) => R::mayCount($k)))]);
    }

    // ------------------------------------------------------------------ accidents and violence

    public function index(Request $request)
    {
        $business_id = $this->open(R::may('injury'));
        $f = $request->only('q', 'cause', 'show') + $this->between($request);

        return view('registers.injury.index', ['list' => Cases::page($business_id, $f)->paginate(40)->appends($f), 'f' => $f, 'waiting' => Cases::paperWaiting($business_id)->count()]);
    }

    public function create(Request $request)
    {
        $business_id = $this->open(R::may('injury'));

        return view('registers.injury.form', ['c' => null, 'p' => R::patient($business_id, $request->input('contact_id')), 'ids' => array_filter($request->only('visit_id', 'admission_id', 'paper'), 'is_scalar')]);
    }

    public function store(Request $request)
    {
        $business_id = $this->open(R::may('injury'));

        return $this->answer(function (&$go) use ($business_id, $request) {
            $c = Cases::open($business_id, $request->all(), auth()->id());
            $go = url('registers/accidents/'.$c->id.(in_array($request->input('paper'), Cases::PAPERS, true) && R::mayCertify() ? '/certificate?type='.$request->input('paper') : ''));

            return __('reg.ok_case', ['no' => $c->number]);
        });
    }

    private function injury($id): InjuryCase
    {
        $c = Cases::find($this->open(R::may('injury')), $id);
        Cases::linkStay($c);

        return $c;
    }

    public function show($id)
    {
        $c = $this->injury($id);

        return view('registers.injury.show', ['c' => $c, 'care' => Cases::care($c), 'todo' => Cases::todo($c), 'fee' => Cases::fee($c->business_id)]);
    }

    public function edit($id)
    {
        $c = $this->injury($id);
        abort_if($c->voided_at, 404);

        return view('registers.injury.form', ['c' => $c, 'p' => $c->patient, 'ids' => []]);
    }

    public function update(Request $request, $id)
    {
        $c = $this->injury($id);

        return $this->answer(function (&$go) use ($c, $request) {
            Cases::change($c, $request->all());
            $go = url('registers/accidents/'.$c->id);

            return __('reg.ok_saved');
        });
    }

    public function care(Request $request, $id)
    {
        $c = $this->injury($id);

        return $this->answer(function () use ($c, $request) {
            Cases::setCare($c, $request->all(), auth()->id());

            return __('reg.ok_saved');
        });
    }

    public function void(Request $request, $id)
    {
        $c = $this->injury($id);

        return $this->answer(function () use ($c, $request) {
            Cases::void($c, $request->all(), auth()->id());

            return __('reg.ok_void');
        });
    }

    /** The form of a certificate; ?again=ID begins with what was written on a cancelled one. */
    public function paperForm(Request $request, $id)
    {
        $c = $this->injury($id);
        abort_unless(R::mayCertify(), 403, 'Unauthorized action.');
        abort_if($c->voided_at, 404);
        $type = in_array($request->input('type'), Cases::PAPERS, true) ? $request->input('type') : Cases::PAPERS[0];
        $again = $request->filled('again') ? $c->papers->firstWhere('id', (int) $request->input('again')) : null;

        return view('registers.injury.paper', ['c' => $c, 'type' => $type, 'v' => Cases::start($c, $type, auth()->user(), $again && $again->type === $type ? $again : null), 'bed' => Cases::bedDays($c), 'fee' => Cases::fee($c->business_id)]);
    }

    public function writePaper(Request $request, $id)
    {
        $c = $this->injury($id);
        abort_unless(R::mayCertify(), 403, 'Unauthorized action.');
        $type = $request->input('type');
        abort_unless(in_array($type, Cases::PAPERS, true), 404);

        return $this->answer(function (&$go) use ($c, $type, $request) {
            $doc = Cases::write($c, $type, $request->all(), auth()->user());
            $go = url('registers/accidents/'.$c->id);

            return __('reg.ok_paper', ['no' => $doc->number]);
        });
    }

    public function handed(Request $request, $id)
    {
        $business_id = $this->open(R::may('injury'));
        $doc = ClinicDocument::where('business_id', $business_id)->whereIn('type', Cases::PAPERS)->findOrFail($id);

        return $this->answer(function () use ($doc, $request) {
            Cases::hand($doc, $request->all(), auth()->id());

            return __('reg.ok_handed');
        });
    }
}
