<?php

namespace App\Http\Controllers;

use App\CareCase;
use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\CareFollow as Care;
use App\Utils\HivTesting as Tests;
use App\Utils\Registers as R;
use Illuminate\Http\Request;

/**
 * People followed for months: HIV, tuberculosis, the children of mothers living with HIV (App\Utils\CareFollow), and the
 * HIV tests (App\Utils\HivTesting). The HIV pages open only for the people named in Clinic settings.
 */
class RegisterCareController extends Controller
{
    use RegisterPages;

    private function enter($program): int
    {
        abort_unless(in_array($program, Care::PROGRAMS, true), 404);

        return $this->open(R::may($program === 'baby' ? 'hiv' : $program));
    }

    private function case($program, $id): CareCase
    {
        return Care::find($this->enter($program), $program, $id);
    }

    public function index($program)
    {
        $business_id = $this->enter($program);

        return view('registers.care.board', ['program' => $program, 'b' => Care::board($business_id, $program), 'tell' => $program === 'hiv' ? $this->tests($business_id) : null]);
    }

    private function tests($business_id): array
    {
        Tests::sync($business_id);

        return ['tell' => Tests::toTell($business_id)->with('patient.patientDetails')->orderByDesc('tested_on')->get(), 'again' => Tests::again($business_id)];
    }

    public function all(Request $request, $program)
    {
        $business_id = $this->enter($program);
        $f = ['status' => in_array($request->input('status'), array_merge(['open', 'all', 'void'], Care::ENDS[$program]), true) ? $request->input('status') : 'open'] + $request->only('q') + $this->between($request);

        return view('registers.care.list', ['program' => $program, 'f' => $f, 'list' => Care::page($business_id, $program, $f)->paginate(50)->appends($f)]);
    }

    public function create(Request $request, $program)
    {
        $business_id = $this->enter($program);

        return view('registers.care.form', ['program' => $program, 'c' => null, 'p' => R::patient($business_id, $request->input('contact_id')), 'mother' => $program === 'baby' ? R::patient($business_id, $request->input('mother')) : null]);
    }

    public function store(Request $request, $program)
    {
        $business_id = $this->enter($program);

        return $this->answer(function (&$go) use ($business_id, $program, $request) {
            $c = Care::open($business_id, $program, $request->all(), auth()->id());
            $go = url('registers/'.$program.'/'.$c->id);

            return __('reg.ok_case', ['no' => $c->number]);
        });
    }

    public function pass(Request $request, $program)
    {
        $business_id = $this->enter($program);

        return $this->answer(function () use ($business_id, $program, $request) {
            Care::pass($business_id, $program, $request->all(), auth()->id());

            return __('reg.ok_saved');
        });
    }

    public function show($program, $id)
    {
        $c = $this->case($program, $id);
        if ($c->status === 'open' && ! $c->voided_at) {
            Care::sync($c->business_id, $program, $c);
            $c = $c->fresh(['patient.patientDetails', 'mother.patientDetails', 'visits.by', 'results.by', 'people', 'by']);
        }
        if ($c->secret()) {
            \App\Utils\AuditSweep::openedQuietly($c->business_id, $c->number);
        }
        $baby = $program === 'hiv' && R::sex($c->patient) !== 'M' ? CareCase::forBusiness($c->business_id)->valid()->where('program', 'baby')->where('mother_contact_id', $c->contact_id)->with('patient')->get() : collect();

        return view('registers.care.show', ['program' => $program, 'c' => $c, 'due' => Care::due($c), 'babies' => $baby]);
    }

    public function edit($program, $id)
    {
        $c = $this->case($program, $id);
        abort_if($c->voided_at, 404);

        return view('registers.care.form', ['program' => $program, 'c' => $c, 'p' => $c->patient, 'mother' => $c->mother]);
    }

    public function update(Request $request, $program, $id)
    {
        $c = $this->case($program, $id);

        return $this->answer(function (&$go) use ($c, $program, $request) {
            Care::change($c, $request->all());
            $go = url('registers/'.$program.'/'.$c->id);

            return __('reg.ok_saved');
        });
    }

    /** visit | call | result | person | end | reopen | void */
    public function act(Request $request, $program, $id, $what)
    {
        $c = $this->case($program, $id);

        return $this->answer(function (&$go) use ($c, $program, $what, $request) {
            $in = $request->all();
            switch ($what) {
                case 'visit':
                    Care::visit($c, $in, auth()->id());

                    return __('reg.ok_visit');
                case 'call':
                    Care::call($c, $in, auth()->id());

                    return $in['said'] === 'died' ? [__('reg.ok_call_died')] : ($in['said'] === 'moved' ? [__('reg.ok_call_moved')] : __('reg.ok_saved'));
                case 'result':
                    $r = Care::result($c, $in, auth()->id());

                    return $r->kind === 'vl' && $r->value >= Care::HIGH ? [__('reg.ok_high')] : ($r->result === 'res' ? [__('reg.du_res')] : __('reg.ok_saved'));
                case 'person':
                    Care::person($c, $in, auth()->id());

                    return __('reg.ok_saved');
                case 'end':
                    Care::end($c, $in, auth()->id());
                    if ($c->status === 'infected') {
                        $go = url('registers/hiv/new?contact_id='.$c->contact_id);
                    }

                    return __('reg.ok_end');
                case 'reopen':
                    Care::reopen($c, $in);

                    return __('reg.ok_reopen');
                case 'void':
                    Care::void($c, $in, auth()->id());

                    return __('reg.ok_void');
            }
            abort(404);
        });
    }

    /** visits/ID/remove | results/ID/remove | people/ID/check */
    public function part(Request $request, $program, $id, $part, $pid, $what)
    {
        $c = $this->case($program, $id);
        abort_unless(in_array($part.'.'.$what, ['visits.remove', 'results.remove', 'people.check'], true), 404);

        return $this->answer(function () use ($c, $part, $pid, $request) {
            if ($part === 'people') {
                Care::checkPerson($c, $pid, $request->all());
            } else {
                $part === 'visits' ? Care::removeVisit($c, $pid) : Care::removeResult($c, $pid);
            }

            return __('reg.ok_saved');
        });
    }

    /** card: the next appointment, given to the person (it names no illness); letter: to the centre that goes on. */
    public function paper(Request $request, $program, $id, $what)
    {
        abort_unless(in_array($what, ['card', 'letter'], true), 404);
        $c = $this->case($program, $id);

        return view('registers.care.paper_'.$what, ['business' => $this->language($request), 'c' => $c, 'program' => $program]);
    }

    // ------------------------------------------------------------------ the HIV tests

    public function testList(Request $request)
    {
        $business_id = $this->enter('hiv');
        Tests::sync($business_id);
        $f = $request->only('q', 'result', 'point') + $this->between($request);

        return view('registers.care.tests', ['f' => $f, 'list' => Tests::page($business_id, $f)->paginate(50)->appends($f), 'in' => \App\CareCase::forBusiness($business_id)->valid()->where('program', 'hiv')->pluck('id', 'contact_id')]);
    }

    public function testStore(Request $request)
    {
        $business_id = $this->enter('hiv');

        return $this->answer(function () use ($business_id, $request) {
            $t = Tests::record($business_id, $request->all(), auth()->id());

            return $t->result === 'pos' ? [__($t->contact_id ? 'reg.ok_test_pos' : 'reg.ok_test_pos_code')] : __('reg.ok_saved');
        });
    }

    public function testAct(Request $request, $id, $what)
    {
        $t = Tests::find($this->enter('hiv'), $id);
        abort_unless(in_array($what, ['told', 'void'], true), 404);

        return $this->answer(function () use ($t, $what, $request) {
            if ($t->voided_at) {
                throw new \App\Utils\TheatreException(__('reg.e_voided'));
            }
            $what === 'told' ? Tests::told($t, auth()->id()) : Tests::void($t, $request->all(), auth()->id());

            return __($what === 'told' ? 'reg.ok_told' : 'reg.ok_void');
        });
    }
}
