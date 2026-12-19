<?php

namespace App\Http\Controllers;

use App\Contact;
use App\FpVisit;
use App\Utils\FamilyPlanning as FP;
use App\Utils\Registers;
use App\Utils\Unusual;
use App\Utils\WardStock;
use App\Utils\WardStockException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PosInnova maternity: the family planning clinic (App\Utils\FamilyPlanning). The board (seen today, coming this week,
 * late, lost, implants/IUDs to remove, methods chosen after a birth), a client's page and card, a visit, crossing out,
 * the end of the follow-up, the cupboard the methods come from.
 */
class FamilyPlanningController extends Controller
{
    private function bid(): int
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function on(): void
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && FP::on($this->bid()), 404);
    }

    private function person($id): Contact
    {
        return Contact::where('business_id', $this->bid())->onlyPatients()->with('patientDetails')->findOrFail($id);
    }

    public function index()
    {
        $this->on();
        abort_unless(FP::mayView(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $wards = FP::mayManage(auth()->user()) && class_exists(\App\Ward::class) ? \App\Ward::where('business_id', $bid)->where('is_active', 1)->orderBy('name')->get(['id', 'name']) : collect();

        return view('family_planning.index', ['board' => FP::board($bid), 'business' => \App\Business::find($bid), 'ward' => FP::ward($bid), 'wards' => $wards]);
    }

    /** From the patient search on the board. */
    public function find(Request $request)
    {
        $this->on();
        abort_unless(FP::mayView(auth()->user()), 403, 'Unauthorized action.');

        return redirect()->to(url('family-planning/client/'.$this->person($request->input('contact_id'))->id));
    }

    public function settings(Request $request)
    {
        $this->on();
        abort_unless(FP::mayManage(auth()->user()), 403, 'Unauthorized action.');
        $w = (int) $request->input('fp_ward_id');
        if ($w && ! \App\Ward::where('business_id', $this->bid())->where('is_active', 1)->whereKey($w)->exists()) {
            abort(404);
        }
        \App\Utils\ClinicSettings::setFpWard($this->bid(), $w);

        return redirect()->to(url('family-planning'))->with('status', ['success' => true, 'msg' => __('fp.settings_saved')]);
    }

    public function client($id)
    {
        $this->on();
        abort_unless(FP::mayView(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $c = $this->person($id);
        $visits = FP::visits($bid, $c->id);
        $state = FP::compute(FP::live($visits));
        $client = FP::client($bid, $c->id);

        return view('family_planning.client', ['c' => $c, 'visits' => $visits, 'state' => $state, 'client' => $client,
            'due' => FP::dueState($client), 'out' => FP::removalState($client), 'birth' => FP::lastBirth($bid, $c->id),
            'business' => \App\Business::find($bid), 'rec' => FP::mayRecord(auth()->user())]);
    }

    public function visit(Request $request, $id)
    {
        $this->on();
        abort_unless(FP::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $c = $this->person($id);
        $state = FP::compute(FP::live(FP::visits($bid, $c->id)));
        $ward = FP::ward($bid);
        $cupboard = $ward ? array_values(array_filter(WardStock::cupboard($ward), fn ($r) => $r['usable'] > 0)) : [];
        $match = [];
        foreach (array_keys(FP::METHODS) as $m) {
            $match[$m] = FP::itemsFor($m, $cupboard);
        }
        $action = in_array($request->input('action'), FP::ACTIONS, true) ? $request->input('action') : null;
        $method = isset(FP::METHODS[$request->input('method')]) ? $request->input('method') : null;

        return view('family_planning.visit', ['c' => $c, 'state' => $state, 'ward' => $ward, 'cupboard' => $cupboard, 'match' => $match,
            'inCare' => $ward ? (bool) WardStock::careOf($bid, $c->id) : false, 'ctx' => FP::context($bid, $c, []),
            'seenHere' => FP::live(FP::visits($bid, $c->id))->isNotEmpty(), 'action' => old('action', $action), 'method' => old('method', $method)]);
    }

    public function saveVisit(Request $request, $id)
    {
        $this->on();
        abort_unless(FP::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $c = $this->person($id);
        $back = fn ($m) => redirect()->to(url('family-planning/client/'.$c->id.'/visit'))->withInput()->with('status', ['success' => false, 'msg' => $m]);
        [$v, $err] = FP::read($request->all());
        if ($err) {
            return $back($err);
        }
        $at = now();
        if ($request->input('when') === 'other') {
            try {
                $at = Carbon::parse((string) $request->input('visit_at'));
            } catch (\Throwable $e) {
                return $back(__('fp.err_date'));
            }
            if ($at->gt(now()->addMinutes(2)) || $at->lt(now()->subDays(30))) {
                return $back(__('fp.err_when'));
            }
        }
        if ($why = FP::refusal($bid, $c, $v, $at)) {
            return $back($why);
        }
        // from the cupboard
        $ward = FP::ward($bid);
        $lines = [];
        if ($ward) {
            foreach ($request->all() as $k => $q) {
                if (preg_match('/^item_(\d+)$/', (string) $k, $mm) && trim((string) $q) !== '' && (float) str_replace(',', '.', (string) $q) > 0) {
                    $lines[] = ['v' => (int) $mm[1], 'qty' => str_replace(',', '.', (string) $q), 'how' => $request->input('how_'.$mm[1]) === 'free' ? 'free' : 'bill'];
                }
            }
            if ($lines && ! WardStock::careOf($bid, $c->id)) {
                return $back(__('fp.err_check_in'));
            }
        }
        $warnings = FP::unusual($bid, $c, $v, $at);
        if (! Unusual::cleared($request, $warnings)) {
            return Unusual::ask($warnings, '#fp_visit_form', [], null, null, url('family-planning/client/'.$c->id.'/visit'));
        }
        try {
            $visit = DB::transaction(function () use ($bid, $c, $v, $at, $ward, $lines) {
                $extra = [];
                if ($lines) {
                    $token = 'fp-'.Str::random(24);
                    $r = WardStock::useFor($ward, $c->id, $lines, __('fp.stock_note', ['method' => FP::label($v['method'] ?? null) ?: __('fp.a_'.$v['action'])]), '', (int) auth()->id(), $token, $at);
                    $extra = ['stock_token' => $token, 'transaction_id' => optional($r['invoice'])->id];
                }

                return FP::record($bid, $c, $v, (int) auth()->id(), $at, $extra);
            });
        } catch (WardStockException $e) {
            return $back($e->ask ? implode(' ', $e->ask).' '.__('fp.err_allergy') : $e->getMessage());
        }
        if ($warnings) {
            Unusual::record($bid, 'family_planning', (string) $c->name, $warnings, $request->input('unusual_reason'));
            $visit->update(['warnings' => array_column($warnings, 'text')]);
        }
        $msg = __('fp.saved', ['name' => $c->name, 'what' => __('fp.a_'.$visit->action).($visit->method ? ': '.FP::label($visit->method) : '')]);
        if ($visit->next_due) {
            $msg .= ' '.__('fp.saved_next', ['date' => $visit->next_due->format('d/m/Y')]);
        }
        if ($visit->removal_due && $visit->action === 'start') {
            $msg .= ' '.__('fp.saved_out', ['date' => $visit->removal_due->format('d/m/Y')]);
        }
        if ($adv = FP::advice($visit)) {
            $msg .= ' '.$adv;
        }

        return redirect()->to(url('family-planning/client/'.$c->id))->with('status', ['success' => true, 'msg' => $msg]);
    }

    /** From the activity log: a visit's own address. */
    public function showVisit($id)
    {
        $this->on();
        abort_unless(FP::mayView(auth()->user()), 403, 'Unauthorized action.');
        $v = FpVisit::where('business_id', $this->bid())->findOrFail($id);

        return redirect()->to(url('family-planning/client/'.$v->contact_id).'#fp_v'.$v->id);
    }

    public function strike(Request $request, $id)
    {
        $this->on();
        abort_unless(FP::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $v = FpVisit::where('business_id', $this->bid())->findOrFail($id);
        $to = url('family-planning/client/'.$v->contact_id);
        if ($why = FP::strikeRefusal($v, auth()->user(), (string) $request->input('strike_reason'))) {
            return redirect()->to($to)->with('status', ['success' => false, 'msg' => $why]);
        }
        try {
            FP::strike($v, auth()->user(), (string) $request->input('strike_reason'));
        } catch (WardStockException $e) {
            return redirect()->to($to)->with('status', ['success' => false, 'msg' => __('fp.err_strike_stock', ['why' => $e->getMessage()])]);
        }

        return redirect()->to($to)->with('status', ['success' => true, 'msg' => __('fp.struck')]);
    }

    public function end(Request $request, $id)
    {
        $this->on();
        abort_unless(FP::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $c = $this->person($id);
        if ($why = FP::end($this->bid(), $c->id, (string) $request->input('end_reason'), $request->input('end_note'), (int) auth()->id())) {
            return redirect()->to(url('family-planning/client/'.$c->id).'#fp_end')->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }

        return redirect()->to(url('family-planning'))->with('status', ['success' => true, 'msg' => __('fp.ended_ok', ['name' => $c->name])]);
    }

    /** The client's card: her method and the dates to remember (printed, kept by her). */
    public function card($id)
    {
        $this->on();
        abort_unless(FP::mayView(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $c = $this->person($id);
        $live = FP::live(FP::visits($bid, $c->id));

        return view('family_planning.card', ['c' => $c, 'state' => FP::compute($live), 'visits' => $live->reverse()->take(8), 'business' => \App\Business::find($bid),
            'location' => \App\BusinessLocation::where('business_id', $bid)->first()]);
    }
}
