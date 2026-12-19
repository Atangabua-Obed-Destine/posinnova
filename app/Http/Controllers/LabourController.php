<?php

namespace App\Http\Controllers;

use App\AntenatalRecord;
use App\Contact;
use App\LabourCheck;
use App\LabourWatch;
use App\Utils\ClinicalChecks;
use App\Utils\ClinicQueue;
use App\Utils\Partograph;
use App\Utils\Unusual;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PosInnova maternity: the labour ward (App\Utils\Partograph). The board of the women in labour, a watch started for a
 * woman, each check recorded (only what was measured), the partograph on screen and on paper, "Record the birth".
 */
class LabourController extends Controller
{
    private function bid(): int
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function on(): void
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Partograph::on($this->bid()), 404);
    }

    private function watch($id): LabourWatch
    {
        return LabourWatch::where('business_id', $this->bid())->with(['mother.patientDetails', 'doctor', 'delivery'])->findOrFail($id);
    }

    public function index()
    {
        $this->on();
        abort_unless(Partograph::mayView(auth()->user()), 403, 'Unauthorized action.');
        $board = Partograph::board($this->bid());
        $recent = LabourWatch::where('business_id', $this->bid())->where('status', '!=', 'open')->where('ended_at', '>=', now()->subDays(3))
            ->with(['mother', 'delivery'])->orderByDesc('ended_at')->limit(15)->get();

        // the cupboard oxytocin and the delivery medicines come from (who may choose it)
        $wards = Partograph::mayManage(auth()->user()) && \App\Utils\WardStock::on($this->bid()) ? \App\Ward::where('business_id', $this->bid())->where('is_active', 1)->orderBy('name')->get(['id', 'name']) : collect();
        $cupboard = (int) \App\Utils\ClinicSettings::get($this->bid(), 'labour_ward_id');

        return view('maternity.labour.index', compact('board', 'recent', 'wards', 'cupboard'));
    }

    public function settings(Request $request)
    {
        $this->on();
        abort_unless(Partograph::mayManage(auth()->user()), 403, 'Unauthorized action.');
        $w = (int) $request->input('labour_ward_id');
        if ($w && ! \App\Ward::where('business_id', $this->bid())->where('is_active', 1)->whereKey($w)->exists()) {
            abort(404);
        }
        \App\Utils\ClinicSettings::setLabourWard($this->bid(), $w);

        return redirect()->to(url('labour'))->with('status', ['success' => true, 'msg' => __('labour.settings_saved')]);
    }

    public function create(Request $request)
    {
        $this->on();
        abort_unless(Partograph::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $anc = $request->filled('antenatal_record_id') ? AntenatalRecord::forBusiness($bid)->with('mother.patientDetails')->find($request->input('antenatal_record_id')) : null;
        $mother = $anc ? $anc->mother : ($request->filled('contact_id') ? Contact::where('business_id', $bid)->onlyPatients()->with('patientDetails')->find($request->input('contact_id')) : null);
        if ($mother && ! $anc) {
            $anc = AntenatalRecord::forBusiness($bid)->where('contact_id', $mother->id)->where('status', 'active')->latest('id')->first();
        }
        if ($mother && ($open = LabourWatch::where('business_id', $bid)->where('contact_id', $mother->id)->where('status', 'open')->first())) {
            return redirect()->to(url('labour/'.$open->id))->with('status', ['success' => false, 'msg' => __('labour.already_open')]);
        }
        $weeks = $anc && $anc->lmp ? (int) floor(Carbon::parse($anc->lmp)->diffInDays(now()) / 7) : null;
        $doctors = ClinicQueue::doctors($bid);

        return view('maternity.labour.create', compact('mother', 'anc', 'weeks', 'doctors'));
    }

    public function store(Request $request)
    {
        $this->on();
        abort_unless(Partograph::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $back = fn ($m) => redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $m]);
        $mother = Contact::where('business_id', $bid)->onlyPatients()->with('patientDetails')->find($request->input('contact_id'));
        if (! $mother) {
            return $back(__('labour.err_mother'));
        }
        if ($r = ClinicalChecks::motherRefusal($mother)) {
            return $back($r);
        }
        if ($open = LabourWatch::where('business_id', $bid)->where('contact_id', $mother->id)->where('status', 'open')->first()) {
            return redirect()->to(url('labour/'.$open->id))->with('status', ['success' => false, 'msg' => __('labour.already_open')]);
        }
        $started = ClinicalChecks::when($request->input('started_at'));
        if ($started === false) {
            return $back(__('labour.err_when'));
        }
        $started = $started ?: now();
        if ($started->gt(now()->addMinutes(2))) {
            return $back(__('labour.err_future'));
        }
        if ($started->lt(now()->subDays(3))) {
            return $back(__('labour.err_started_old'));
        }
        $membranes = null;
        if ($request->input('membranes') === 'yes') {
            $membranes = ClinicalChecks::when($request->input('membranes_at'));
            if ($membranes === false) {
                return $back(__('labour.err_when'));
            }
            $membranes = $membranes ?: $started;
            if ($membranes->gt(now()->addMinutes(2))) {
                return $back(__('labour.err_future'));
            }
        }
        foreach (['gravida' => [1, 25], 'para' => [0, 25], 'gest_weeks' => [20, 45]] as $f => [$lo, $hi]) {
            $x = $request->input($f);
            if ($x !== null && $x !== '' && (! ctype_digit((string) $x) || (int) $x < $lo || (int) $x > $hi)) {
                return $back(__('labour.err_range', ['what' => __('labour.f_'.$f), 'min' => $lo, 'max' => $hi]));
            }
        }
        if ($request->filled('gravida') && $request->filled('para') && (int) $request->input('para') >= (int) $request->input('gravida')) {
            return $back(__('labour.err_para'));
        }
        $in = $request->only(array_merge(array_keys(Partograph::FIELDS), ['note']));
        [$vals, $err] = Partograph::read($in);
        $first = (bool) array_filter($in, fn ($x) => trim((string) $x) !== '');
        if ($first && $err) {
            return $back($err);
        }
        $doctor = $request->filled('doctor_id') && array_key_exists((int) $request->input('doctor_id'), (array) ClinicQueue::doctors($bid)) ? (int) $request->input('doctor_id') : null;
        $anc = AntenatalRecord::forBusiness($bid)->where('contact_id', $mother->id)->where('status', 'active')->latest('id')->first();
        $adm = \App\Admission::where('business_id', $bid)->where('contact_id', $mother->id)->where('status', 'active')->value('id');
        $w = LabourWatch::create(['business_id' => $bid, 'contact_id' => $mother->id, 'antenatal_record_id' => optional($anc)->id, 'admission_id' => $adm, 'doctor_id' => $doctor,
            'ref_no' => Partograph::nextRef($bid), 'started_at' => $started->copy()->second(0), 'gravida' => $request->input('gravida') ?: null,
            'para' => $request->filled('para') ? (int) $request->input('para') : null, 'gest_weeks' => $request->input('gest_weeks') ?: null,
            'membranes_at' => $membranes ? $membranes->copy()->second(0) : null, 'risks' => mb_substr(trim((string) $request->input('risks')), 0, 255) ?: null,
            'status' => 'open', 'created_by' => auth()->id()]);
        $msg = __('labour.started', ['name' => $mother->name]);
        $ok = true;
        if ($first) {
            $c = Partograph::record($w, $vals, $request->input('note'), (int) auth()->id(), $started);
            if ($tell = Partograph::tellNow($c, $w)) {
                $msg .= ' '.$tell;
                $ok = false;
            }
        }

        return redirect()->to(url('labour/'.$w->id))->with('status', ['success' => $ok, 'msg' => $msg]);
    }

    public function show($id)
    {
        $this->on();
        abort_unless(Partograph::mayView(auth()->user()), 403, 'Unauthorized action.');
        $w = $this->watch($id);
        $checks = Partograph::checks($w);

        return view('maternity.labour.show', ['w' => $w, 'checks' => $checks, 'live' => Partograph::live($checks)]);
    }

    public function check($id)
    {
        $this->on();
        abort_unless(Partograph::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $w = $this->watch($id);
        if ($w->status !== 'open') {
            return redirect()->to(url('labour/'.$w->id))->with('status', ['success' => false, 'msg' => __('labour.err_closed')]);
        }
        $live = Partograph::live(Partograph::checks($w));
        $ward = Partograph::ward($this->bid(), $w->contact_id);

        return view('maternity.labour.check', ['w' => $w, 'live' => $live, 'due' => Partograph::due($w, $live), 'ward' => $ward,
            'cupboard' => Partograph::cupboard($ward), 'inCare' => $ward ? (bool) \App\Utils\WardStock::careOf($this->bid(), $w->contact_id) : false]);
    }

    public function saveCheck(Request $request, $id)
    {
        $this->on();
        abort_unless(Partograph::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $w = $this->watch($id);
        $back = fn ($m) => redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $m]);
        [$vals, $err] = Partograph::read($request->only(array_merge(array_keys(Partograph::FIELDS), ['note'])));
        if ($err) {
            return $back($err);
        }
        $at = $request->input('when') === 'other' ? ClinicalChecks::when($request->input('observed_at')) : now();
        if (! $at) {
            return $back(__('labour.err_when'));
        }
        if ($r = Partograph::refusal($w, $vals, $at)) {
            return $back($r);
        }
        $warnings = Partograph::unusual($w, $vals, $at);
        if (! Unusual::cleared($request, $warnings)) {
            return Unusual::ask($warnings, '#lbr_check_form', [], null, null, url('labour/'.$w->id.'/check'));
        }
        // oxytocin, drips, medicines taken from the cupboard: out of the stock and on her bill, with the check
        $ward = Partograph::ward($this->bid(), $w->contact_id);
        $lines = $ward ? Partograph::stockLines($request->all()) : [];
        if ($lines && ! \App\Utils\WardStock::careOf($this->bid(), $w->contact_id)) {
            return $back(__('labour.cb_err_care'));
        }
        if ($warnings) {
            Unusual::record($this->bid(), 'labour', (string) $w->ref_no, $warnings, $request->input('unusual_reason'));
        }
        $taken = null;
        try {
            $c = DB::transaction(function () use ($w, $vals, $request, $at, $ward, $lines, &$taken) {
                $c = Partograph::record($w, $vals, $request->input('note'), (int) auth()->id(), $at);
                if ($lines) {
                    $token = 'lbr-'.Str::random(24);
                    $taken = \App\Utils\WardStock::useFor($ward, $w->contact_id, $lines, __('labour.cb_note', ['ref' => $w->ref_no, 'time' => $at->format('H:i')]), $request->input('allergy_reason'), (int) auth()->id(), $token, $at);
                    $c->forceFill(['stock_token' => $token, 'transaction_id' => optional($taken['invoice'])->id])->save();
                }

                return $c;
            });
        } catch (\App\Utils\WardStockException $e) {
            return $back($e->ask ? implode(' ', $e->ask).' '.__('labour.cb_err_allergy') : $e->getMessage());
        }
        $tell = Partograph::tellNow($c, $w);
        $to = $request->input('return') === 'board' ? url('labour') : url('labour/'.$w->id);
        $msg = __('labour.saved', ['time' => $c->observed_at->format('H:i')]);
        if ($taken) {
            $msg .= ' '.__('labour.cb_taken', ['n' => count($taken['moves'])]).($taken['total'] > 0 ? ' '.__('labour.cb_billed', ['amount' => \App\Utils\WardStock::money($this->bid(), $taken['total'])]) : '');
        }

        return redirect()->to($to)->with('status', ['success' => ! $tell, 'msg' => trim($msg.' '.($tell ?? ''))]);
    }

    public function strike(Request $request, $id, $check)
    {
        $this->on();
        abort_unless(Partograph::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $w = $this->watch($id);
        $c = LabourCheck::where('business_id', $this->bid())->where('labour_watch_id', $w->id)->findOrFail($check);
        if ($why = Partograph::strikeRefusal($c, auth()->user(), $request->input('strike_reason'))) {
            return redirect()->to(url('labour/'.$w->id).'#lbr_checks')->with('status', ['success' => false, 'msg' => $why]);
        }
        try {
            Partograph::strike($c, auth()->user(), $request->input('strike_reason'));
        } catch (\App\Utils\WardStockException $e) {
            return redirect()->to(url('labour/'.$w->id).'#lbr_checks')->with('status', ['success' => false, 'msg' => __('labour.cb_err_strike', ['why' => $e->getMessage()])]);
        }

        return redirect()->to(url('labour/'.$w->id).'#lbr_checks')->with('status', ['success' => true, 'msg' => __('labour.struck_ok', ['time' => $c->observed_at->format('H:i')])]);
    }

    public function end(Request $request, $id)
    {
        $this->on();
        abort_unless(Partograph::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $w = $this->watch($id);
        if ($why = Partograph::end($w, (string) $request->input('how'), $request->input('end_reason'), (int) auth()->id())) {
            return redirect()->to(url('labour/'.$w->id).'#lbr_end')->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }

        return redirect()->to(url('labour'))->with('status', ['success' => true, 'msg' => __('labour.ended_'.$w->status, ['name' => optional($w->mother)->name])]);
    }

    public function printChart($id)
    {
        $this->on();
        abort_unless(Partograph::mayView(auth()->user()), 403, 'Unauthorized action.');
        $w = $this->watch($id);
        $checks = Partograph::checks($w);

        return view('maternity.labour.print', ['w' => $w, 'checks' => $checks, 'live' => Partograph::live($checks), 'business' => \App\Business::find($this->bid())]);
    }
}
