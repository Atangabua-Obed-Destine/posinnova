<?php

namespace App\Http\Controllers;

use App\Contact;
use App\GrowthVisit;
use App\Utils\ChildGrowth as G;
use App\Utils\Registers;
use App\Utils\Unusual;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * PosInnova: the growth of children under five (App\Utils\ChildGrowth). The board (to see the doctor, in treatment for
 * malnutrition, not growing, late, coming, weighed today, vaccinated today but not weighed), a child's page with the WHO
 * charts, a weighing, crossing out, the end of the follow-up, the child's card on paper.
 */
class ChildGrowthController extends Controller
{
    private function bid(): int
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function on(): void
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && G::on($this->bid()), 404);
    }

    private function child($id): Contact
    {
        return Contact::where('business_id', $this->bid())->onlyPatients()->with('patientDetails')->findOrFail($id);
    }

    public function index()
    {
        $this->on();
        abort_unless(G::mayView(auth()->user()), 403, 'Unauthorized action.');

        return view('child_growth.index', ['board' => G::board($this->bid()), 'business' => \App\Business::find($this->bid())]);
    }

    /** From the search on the board. */
    public function find(Request $request)
    {
        $this->on();
        abort_unless(G::mayView(auth()->user()), 403, 'Unauthorized action.');

        return redirect()->to(url('child-growth/child/'.$this->child($request->input('contact_id'))->id));
    }

    /** Children under five, for the search. */
    public function search(Request $request)
    {
        $this->on();
        abort_unless(G::mayView(auth()->user()), 403, 'Unauthorized action.');
        $q = trim((string) $request->input('q'));

        return response()->json(['results' => mb_strlen($q) < 1 ? [] : Registers::find($this->bid(), $q, 'young')->values()]);
    }

    public function show($id)
    {
        $this->on();
        abort_unless(G::mayView(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $c = $this->child($id);
        $visits = G::visits($bid, $c->id);
        $live = G::live($visits);

        return view('child_growth.child', ['c' => $c, 'visits' => $visits, 'live' => $live, 'last' => $live->last(), 'state' => G::child($bid, $c->id),
            'vitA' => G::supplement($c, 'vit_a'), 'worm' => G::supplement($c, 'deworm'), 'business' => \App\Business::find($bid), 'rec' => G::mayRecord(auth()->user())]);
    }

    public function create($id)
    {
        $this->on();
        abort_unless(G::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $c = $this->child($id);
        $live = G::live(G::visits($bid, $c->id));

        return view('child_growth.weigh', ['c' => $c, 'last' => $live->last(), 'state' => G::child($bid, $c->id),
            'vitA' => G::supplement($c, 'vit_a'), 'worm' => G::supplement($c, 'deworm')]);
    }

    public function store(Request $request, $id)
    {
        $this->on();
        abort_unless(G::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $c = $this->child($id);
        $back = fn ($m) => redirect()->to(url('child-growth/child/'.$c->id.'/weigh'))->withInput()->with('status', ['success' => false, 'msg' => $m]);
        $at = now();
        if ($request->input('when') === 'other') {
            try {
                $at = Carbon::parse((string) $request->input('measured_at'));
            } catch (\Throwable $e) {
                return $back(__('cgrowth.err_date'));
            }
        }
        $born = Registers::born($c);
        [$v, $err] = G::read($request->all(), $born ? G::age($born, $at) : 0);
        if ($err) {
            return $back($err);
        }
        if ($why = G::refusal($c, $v, $at)) {
            return $back($why);
        }
        $warnings = G::unusual($c, $v, $at);
        if (! Unusual::cleared($request, $warnings)) {
            return Unusual::ask($warnings, '#gr_weigh_form', [], null, null, url('child-growth/child/'.$c->id.'/weigh'));
        }
        if ($warnings) {
            Unusual::record($this->bid(), 'growth', (string) $c->name, $warnings, $request->input('unusual_reason'));
        }
        $g = G::record($c, $v, (int) auth()->id(), $at, $warnings);
        $msg = __('cgrowth.saved', ['name' => $c->name]).' '.G::advice($g);
        if ($g->next_due) {
            $msg .= ' '.__('cgrowth.saved_next', ['date' => $g->next_due->format('d/m/Y')]);
        }
        $bad = G::urgent($g) || in_array($g->status, ['sam', 'mam'], true);

        return redirect()->to(url('child-growth/child/'.$c->id))->with('status', ['success' => ! $bad, 'msg' => $msg]);
    }

    /** From the activity log: a weighing's own address. */
    public function showVisit($id)
    {
        $this->on();
        abort_unless(G::mayView(auth()->user()), 403, 'Unauthorized action.');
        $v = GrowthVisit::where('business_id', $this->bid())->findOrFail($id);

        return redirect()->to(url('child-growth/child/'.$v->contact_id).'#gv'.$v->id);
    }

    public function strike(Request $request, $id)
    {
        $this->on();
        abort_unless(G::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $v = GrowthVisit::where('business_id', $this->bid())->findOrFail($id);
        $to = url('child-growth/child/'.$v->contact_id).'#gr_history';
        if ($why = G::strikeRefusal($v, auth()->user(), (string) $request->input('strike_reason'))) {
            return redirect()->to($to)->with('status', ['success' => false, 'msg' => $why]);
        }
        G::strike($v, auth()->user(), (string) $request->input('strike_reason'));

        return redirect()->to($to)->with('status', ['success' => true, 'msg' => __('cgrowth.struck')]);
    }

    public function end(Request $request, $id)
    {
        $this->on();
        abort_unless(G::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $c = $this->child($id);
        if ($why = G::end($this->bid(), $c->id, (string) $request->input('end_reason'), $request->input('end_note'), (int) auth()->id())) {
            return redirect()->to(url('child-growth/child/'.$c->id).'#gr_end')->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }

        return redirect()->to(url('child-growth'))->with('status', ['success' => true, 'msg' => __('cgrowth.ended_ok', ['name' => $c->name])]);
    }

    /** The child's growth card on paper (kept with the child health booklet). */
    public function card($id)
    {
        $this->on();
        abort_unless(G::mayView(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $c = $this->child($id);
        $live = G::live(G::visits($bid, $c->id));

        return view('child_growth.card', ['c' => $c, 'live' => $live, 'last' => $live->last(), 'state' => G::child($bid, $c->id), 'business' => \App\Business::find($bid),
            'vitA' => G::supplement($c, 'vit_a'), 'worm' => G::supplement($c, 'deworm')]);
    }
}
