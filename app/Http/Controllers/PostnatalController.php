<?php

namespace App\Http\Controllers;

use App\DeliveryRecord;
use App\PostnatalCheck;
use App\Utils\ClinicalChecks;
use App\Utils\Postnatal;
use App\Utils\Unusual;
use Illuminate\Http\Request;

/**
 * PosInnova maternity: care after the birth (App\Utils\Postnatal). The board (the first days, visits due, visits
 * missed), the page of a mother and her baby (or twins), a check of either, crossing out, the end of the follow-up.
 */
class PostnatalController extends Controller
{
    private function bid(): int
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function on(): void
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Postnatal::on($this->bid()), 404);
    }

    private function delivery($id): DeliveryRecord
    {
        return DeliveryRecord::where('business_id', $this->bid())->with(['mother.patientDetails', 'baby.patientDetails'])->findOrFail($id);
    }

    public function index()
    {
        $this->on();
        abort_unless(Postnatal::mayView(auth()->user()), 403, 'Unauthorized action.');

        return view('postnatal.index', ['board' => Postnatal::board($this->bid()), 'business' => \App\Business::find($this->bid())]);
    }

    public function show($id)
    {
        $this->on();
        abort_unless(Postnatal::mayView(auth()->user()), 403, 'Unauthorized action.');
        $d = $this->delivery($id);
        $main = Postnatal::main($d);
        if ($main->id !== $d->id) {
            return redirect()->to(url('postnatal/'.$main->id));
        }
        $births = Postnatal::births($main);
        $mChecks = Postnatal::checks($main, 'mother');
        $babies = Postnatal::babies($births)->map(fn ($b) => (object) ['d' => $b, 'checks' => Postnatal::checks($b, 'baby')]);
        $all = Postnatal::live($mChecks);
        foreach ($babies as $b) {
            $all = $all->merge(Postnatal::live($b->checks));
        }

        return view('postnatal.show', ['main' => $main, 'births' => $births, 'mChecks' => $mChecks, 'babies' => $babies,
            'visits' => Postnatal::visits($main, $all), 'business' => \App\Business::find($this->bid())]);
    }

    /** Which person: [main, the record (the mother's or the baby's), who] */
    private function person(Request $request, $id): array
    {
        $d = $this->delivery($id);
        $main = Postnatal::main($d);
        $who = $request->input('who') === 'baby' ? 'baby' : 'mother';
        $rec = $main;
        if ($who === 'baby') {
            $rec = Postnatal::births($main)->firstWhere('id', (int) $request->input('baby', $d->id)) ?: $d;
        }

        return [$main, $rec, $who];
    }

    public function check(Request $request, $id)
    {
        $this->on();
        abort_unless(Postnatal::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        [$main, $rec, $who] = $this->person($request, $id);
        if ($why = Postnatal::refusal($main, $rec, $who, now())) {
            return redirect()->to(url('postnatal/'.$main->id))->with('status', ['success' => false, 'msg' => $why]);
        }
        $live = Postnatal::live(Postnatal::checks($rec, $who));
        $births = Postnatal::births($main);

        return view('postnatal.check', ['main' => $main, 'rec' => $rec, 'who' => $who, 'live' => $live, 'twins' => Postnatal::babies($births)->count() > 1,
            'due' => Postnatal::due($main, $rec, $who, $live), 'given' => $who === 'baby' ? collect(Postnatal::B_GIVEN)->filter(fn ($g) => $live->contains(fn ($c) => $c->$g))->values()->all() : []]);
    }

    public function saveCheck(Request $request, $id)
    {
        $this->on();
        abort_unless(Postnatal::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        [$main, $rec, $who] = $this->person($request, $id);
        $back = fn ($m) => redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $m]);
        $fields = $who === 'mother' ? array_merge(array_keys(Postnatal::M_NUM), array_keys(Postnatal::M_CHOICE), Postnatal::M_BOOL) : array_merge(array_keys(Postnatal::B_NUM), array_keys(Postnatal::B_CHOICE), Postnatal::B_BOOL);
        [$vals, $err] = Postnatal::read($who, $request->only(array_merge($fields, ['note'])));
        if ($err) {
            return $back($err);
        }
        $at = $request->input('when') === 'other' ? ClinicalChecks::when($request->input('observed_at')) : now();
        if (! $at) {
            return $back(__('postnatal.err_when'));
        }
        if ($why = Postnatal::refusal($main, $rec, $who, $at)) {
            return $back($why);
        }
        $warnings = $who === 'baby' ? Postnatal::unusual($rec, $vals) : [];
        $to = url('postnatal/'.$main->id.'/check').'?'.http_build_query(array_filter(['who' => $who, 'baby' => $who === 'baby' ? $rec->id : null, 'return' => $request->input('return')]));
        if (! Unusual::cleared($request, $warnings)) {
            return Unusual::ask($warnings, '#pnc_check_form', [], null, null, $to);
        }
        if ($warnings) {
            Unusual::record($this->bid(), 'postnatal', (string) $main->ref_no, $warnings, $request->input('unusual_reason'));
        }
        $c = Postnatal::record($rec, $who, $vals, $request->input('note'), (int) auth()->id(), $at);
        $tell = Postnatal::tellNow($c);
        $name = $who === 'mother' ? optional($main->mother)->name : __('postnatal.the_baby');

        return redirect()->to($request->input('return') === 'board' ? url('postnatal') : url('postnatal/'.$main->id))
            ->with('status', ['success' => ! $tell, 'msg' => trim(__('postnatal.saved', ['who' => $name, 'time' => $c->observed_at->format('H:i')]).' '.($tell ?? ''))]);
    }

    public function strike(Request $request, $id, $check)
    {
        $this->on();
        abort_unless(Postnatal::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $main = Postnatal::main($this->delivery($id));
        $ids = Postnatal::births($main)->pluck('id');
        $c = PostnatalCheck::where('business_id', $this->bid())->whereIn('delivery_record_id', $ids)->findOrFail($check);
        if ($why = Postnatal::strikeRefusal($c, auth()->user(), $request->input('strike_reason'))) {
            return redirect()->to(url('postnatal/'.$main->id).'#pnc_'.$c->who)->with('status', ['success' => false, 'msg' => $why]);
        }
        Postnatal::strike($c, auth()->user(), $request->input('strike_reason'));

        return redirect()->to(url('postnatal/'.$main->id).'#pnc_'.$c->who)->with('status', ['success' => true, 'msg' => __('postnatal.struck_ok', ['time' => $c->observed_at->format('d/m H:i')])]);
    }

    public function end(Request $request, $id)
    {
        $this->on();
        abort_unless(Postnatal::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $main = Postnatal::main($this->delivery($id));
        if ($why = Postnatal::end($main, (string) $request->input('end_reason'), $request->input('end_note'), (int) auth()->id())) {
            return redirect()->to(url('postnatal/'.$main->id).'#pnc_end')->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }

        return redirect()->to(url('postnatal'))->with('status', ['success' => true, 'msg' => __('postnatal.ended_ok', ['name' => optional($main->mother)->name])]);
    }
}
