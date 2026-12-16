<?php

namespace App\Http\Controllers;

use App\Admission;
use App\Contact;
use App\SocialCase;
use App\Utils\AdmissionBill;
use App\Utils\ClinicCashier;
use App\Utils\ClinicWhatsApp;
use App\Utils\SocialHelp;
use App\Utils\SocialHelpException;
use App\Utils\Util;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: patients who cannot pay (App\Utils\SocialHelp): the requests to decide, the payment plans and who
 * is late, the files, the help given; opening a file, deciding it, its printed agreement.
 */
class SocialHelpController extends Controller
{
    protected $help;

    protected $util;

    public function __construct(SocialHelp $help, Util $util)
    {
        $this->help = $help;
        $this->util = $util;
    }

    private function on(bool $allowed): int
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        if (! SocialHelp::available() || ! is_array($mods) || ! in_array('hospital', $mods)) {
            abort(404);
        }
        abort_unless($allowed, 403, __('messages.unauthorized_action'));

        return (int) request()->session()->get('user.business_id');
    }

    private function find(int $bid, $id): SocialCase
    {
        return SocialCase::forBusiness($bid)->with(['patient.patientDetails', 'admission.ward', 'askedBy', 'decidedBy', 'shares', 'instalments'])->findOrFail($id);
    }

    /** Runs $do; what the user must correct comes back as a message, with what was typed. */
    private function attempt(\Closure $do)
    {
        try {
            return $do();
        } catch (SocialHelpException $e) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    public function index(Request $request)
    {
        $bid = $this->on(SocialHelp::canView());
        $asked = SocialCase::forBusiness($bid)->where('status', 'asked')->with(['patient.patientDetails', 'askedBy'])->orderBy('id')->get();
        $tabs = SocialHelp::canAsk() ? ['decide', 'plans', 'files', 'given'] : ['plans'];
        $tab = in_array($request->input('tab'), $tabs, true) ? $request->input('tab') : ($asked->isNotEmpty() ? $tabs[0] : 'plans');
        $plans = $this->help->plans($bid);
        $data = compact('tab', 'tabs', 'asked', 'plans') + ['late_n' => $plans->filter(fn ($c) => $c->standing['late'] > 0.004)->count()];

        if ($tab === 'files') {
            $q = SocialCase::forBusiness($bid)->with(['patient.patientDetails', 'askedBy', 'decidedBy'])->orderByDesc('id');
            if ($term = trim((string) $request->input('q'))) {
                $q->where(fn ($w) => $w->where('ref_no', 'like', '%'.$term.'%')->orWhereHas('patient', fn ($p) => $p->where('name', 'like', '%'.$term.'%')->orWhere('mobile', 'like', '%'.$term.'%')
                    ->orWhereHas('patientDetails', fn ($d) => $d->where('file_number', 'like', '%'.$term.'%'))));
            }
            $data['files'] = $q->paginate(30)->withQueryString();
        }
        if ($tab === 'given') {
            $data += $this->given($bid, $request);
        }

        return view('clinic.social.index', $data);
    }

    /** The help given between two dates: to whom, why, by whom; what the sponsors promised and paid. */
    private function given(int $bid, Request $request): array
    {
        $day = function ($v, $else) {
            try {
                return $v ? Carbon::parse($v) : $else;
            } catch (\Throwable $e) {
                return $else;
            }
        };
        $from = $day($request->input('from'), Carbon::today()->startOfMonth());
        $to = $day($request->input('to'), Carbon::today());
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $cases = SocialCase::forBusiness($bid)->where('status', 'approved')->whereBetween('decided_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->whereHas('shares')->with(['patient.patientDetails', 'shares', 'decidedBy'])->orderByDesc('decided_at')->get();
        $sum = ['help' => 0, 'promised' => 0, 'paid' => 0, 'patients' => $cases->pluck('contact_id')->unique()->count()];
        $why = $by = [];
        foreach ($cases as $c) {
            $c->given = round($c->shares->where('kind', 'reduction')->sum(fn ($r) => $r->left()), 4);
            $st = $this->help->sponsorStanding($c);
            $c->promised = $st['total'] ?? 0;
            $c->sponsor_paid = $st['paid'] ?? 0;
            $sum['help'] += $c->given;
            $sum['promised'] += $c->promised;
            $sum['paid'] += $c->sponsor_paid;
            foreach ($c->reasons ?: ['other'] as $r) {
                $why[$r]['n'] = ($why[$r]['n'] ?? 0) + 1;
                $why[$r]['amount'] = ($why[$r]['amount'] ?? 0) + $c->given + $c->promised;
            }
            $name = optional($c->decidedBy)->user_full_name ?: '—';
            $by[$name]['n'] = ($by[$name]['n'] ?? 0) + 1;
            $by[$name]['amount'] = ($by[$name]['amount'] ?? 0) + $c->given;
        }
        uasort($why, fn ($a, $b) => $b['n'] <=> $a['n']);
        uasort($by, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        // what each sponsor owes in all, whatever the dates
        $owed = DB::table('social_case_shares as s')->join('transactions as t', 't.id', '=', 's.sponsor_transaction_id')->join('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('s.business_id', $bid)->where('t.status', 'final')->distinct()
            ->select('t.id', 'c.id as cid', 'c.name', 't.final_total', DB::raw('(SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id) as paid'))
            ->get()->groupBy('cid')->map(fn ($g) => ['id' => $g[0]->cid, 'name' => $g[0]->name, 'total' => $g->sum('final_total'), 'paid' => $g->sum('paid'), 'due' => max(0, $g->sum('final_total') - $g->sum('paid'))])
            ->sortByDesc('due')->values();

        return ['from' => $from, 'to' => $to, 'cases' => $cases, 'sum' => $sum, 'why' => $why, 'by' => $by, 'sponsors' => $owed];
    }

    public function create(Request $request)
    {
        $bid = $this->on(SocialHelp::canAsk());
        $patient = $request->filled('contact') ? $this->patient($bid, $request->input('contact')) : null;
        if (! $patient) {
            return view('clinic.social.form', ['patient' => null, 'case' => null]);
        }
        if ($w = SocialHelp::waitingFor($bid, $patient->id)) {
            return redirect('clinic/social/'.$w->id);
        }

        return view('clinic.social.form', $this->formData($bid, $patient, null));
    }

    private function patient(int $bid, $id): Contact
    {
        return Contact::where('business_id', $bid)->where('is_patient', 1)->with('patientDetails')->findOrFail($id);
    }

    private function formData(int $bid, Contact $patient, ?SocialCase $case): array
    {
        $stay = \App\Utils\WardCare::activeAdmission($bid, $patient->id);
        if ($stay) {
            (new AdmissionBill())->catchUp($stay, auth()->id());   // the bed days up to now
        }
        $invoices = ClinicCashier::dueInvoices($bid, $patient->id);
        // who answered for this patient last time, or the contact person on the file
        $last = $case ?: SocialCase::forBusiness($bid)->where('contact_id', $patient->id)->latest('id')->first();

        return ['patient' => $patient, 'case' => $case, 'stay' => $stay, 'invoices' => $invoices, 'due' => round($invoices->sum('due'), 4), 'last' => $last,
            'sponsors' => SocialHelp::sponsors($bid), 'running' => $case ? null : $this->help->planFor($bid, $patient->id)];
    }

    public function store(Request $request)
    {
        $bid = $this->on(SocialHelp::canAsk());
        $patient = $this->patient($bid, $request->input('contact_id'));

        return $this->attempt(function () use ($bid, $patient, $request) {
            $c = $this->help->ask($bid, $patient, $request->all(), auth()->id(), \App\Utils\WardCare::activeAdmission($bid, $patient->id));

            return $this->to($c, $c->status === 'approved' ? 'social.msg_plan' : 'social.msg_asked');
        });
    }

    public function edit($id)
    {
        $bid = $this->on(SocialHelp::canAsk());
        $c = $this->find($bid, $id);
        if ($c->status !== 'asked') {
            return redirect('clinic/social/'.$c->id);
        }

        return view('clinic.social.form', $this->formData($bid, $c->patient, $c));
    }

    public function update(Request $request, $id)
    {
        $bid = $this->on(SocialHelp::canAsk());
        $c = $this->find($bid, $id);

        return $this->attempt(fn () => $this->to($this->help->change($c, $request->all()), 'social.msg_changed'));
    }

    private function to(SocialCase $c, string $msg, array $say = [])
    {
        return redirect('clinic/social/'.$c->id)->with('status', ['success' => true, 'msg' => __($msg, $say + ['ref' => $c->ref_no, 'name' => optional($c->patient)->name])]);
    }

    /** The dates and amounts of a plan, while it is being typed. */
    public function schedule(Request $request)
    {
        $bid = $this->on(SocialHelp::canAsk());
        $num = fn ($k) => max(0, (float) $this->util->num_uf($request->input($k) ?: 0));
        try {
            $rows = SocialHelp::schedule($num('total'), $num('plan_down'), (int) $request->input('plan_count'), (string) $request->input('plan_every', 'month'),
                $request->input('plan_first') ?: now()->addMonth()->toDateString(), (int) session('business.currency_precision', 0));
        } catch (\Throwable $e) {
            $rows = [];   // a date half typed
        }

        return response()->json(array_map(fn ($r) => ['date' => $this->util->format_date($r[0]), 'today' => $r[0] === Carbon::today()->toDateString(), 'amount' => $this->util->num_f($r[1], true)], $rows));
    }

    public function show($id)
    {
        $bid = $this->on(SocialHelp::canView());
        $c = $this->find($bid, $id);
        if ($c->status !== 'asked' && ! $c->answer_seen_at && (int) $c->asked_by === (int) auth()->id()) {
            DB::table('social_cases')->where('id', $c->id)->update(['answer_seen_at' => now()]);
        }
        $due = SocialHelp::due($bid, $c->contact_id);
        $plan = $c->plan_total > 0 ? $this->help->progress($c) : null;
        $earlier = SocialCase::forBusiness($bid)->where('contact_id', $c->contact_id)->where('id', '!=', $c->id)->orderByDesc('id')->limit(10)->get();
        $numbers = DB::table('transactions')->whereIn('id', $c->shares->pluck('transaction_id'))->pluck('invoice_no', 'id');

        return view('clinic.social.show', ['c' => $c, 'due' => $due, 'plan' => $plan, 'earlier' => $earlier, 'numbers' => $numbers, 'private' => SocialHelp::canAsk(),
            'decide' => $c->status === 'asked' && SocialHelp::mayDecide($c), 'own' => $c->status === 'asked' && SocialHelp::canApprove() && ! SocialHelp::mayDecide($c),
            'sponsor' => $this->help->sponsorStanding($c), 'sponsors' => $c->status === 'asked' ? SocialHelp::sponsors($bid) : collect(), 'whatsapp' => $this->reminder($c, $plan)]);
    }

    /** The reminder to the person who answers for the debt, ready to send from the hospital's own WhatsApp. */
    private function reminder(SocialCase $c, ?array $plan): ?string
    {
        if (! $plan || $plan['done'] || $c->plan_ended_at) {
            return null;
        }
        $f = fn ($n) => $this->util->num_f($n, true);
        $say = ['name' => $c->family_name, 'patient' => optional($c->patient)->name, 'hospital' => session('business.name'), 'left' => $f($plan['left']), 'ref' => $c->ref_no];
        $text = $plan['late'] > 0.004
            ? __('social.wa_late', $say + ['amount' => $f($plan['late']), 'date' => $plan['late_since']->format('d/m/Y')])
            : __('social.wa_next', $say + ['amount' => $f($plan['next']['amount'] ?? 0), 'date' => optional($plan['next']['date'] ?? null)->format('d/m/Y')]);

        return ClinicWhatsApp::manualLink(ClinicWhatsApp::waNumber($c->business_id, $c->family_phone ?: optional($c->patient)->mobile), $text);
    }

    public function approve(Request $request, $id)
    {
        $bid = $this->on(SocialHelp::canApprove());
        $c = $this->find($bid, $id);
        if (! SocialHelp::mayDecide($c)) {
            return redirect()->back()->with('status', ['success' => false, 'msg' => __('social.err_own')]);
        }

        return $this->attempt(fn () => $this->to($this->help->approve($c, $request->all(), auth()->id()), 'social.msg_approved'));
    }

    public function refuse(Request $request, $id)
    {
        $bid = $this->on(SocialHelp::canApprove());
        $c = $this->find($bid, $id);
        if (! SocialHelp::mayDecide($c)) {
            return redirect()->back()->with('status', ['success' => false, 'msg' => __('social.err_own')]);
        }

        return $this->attempt(function () use ($c, $request) {
            $this->help->refuse($c, $request->input('decision_note'), auth()->id());

            return $this->to($c, 'social.msg_refused');
        });
    }

    public function cancel($id)
    {
        $bid = $this->on(SocialHelp::canAsk());
        $c = $this->find($bid, $id);

        return $this->attempt(function () use ($c) {
            $this->help->cancel($c);

            return $this->to($c, 'social.msg_cancelled');
        });
    }

    public function putBack(Request $request, $id)
    {
        $bid = $this->on(SocialHelp::canApprove());
        $c = $this->find($bid, $id);
        $kind = $request->input('kind') === 'sponsor' ? 'sponsor' : 'reduction';

        return $this->attempt(fn () => $this->to($c, 'social.msg_back', ['amount' => $this->util->num_f($this->help->putBack($c, $kind, $request->input('why'), auth()->id()), true)]));
    }

    public function reminded($id)
    {
        $bid = $this->on(SocialHelp::canView());
        $c = $this->find($bid, $id);
        $c->update(['reminded_at' => now()]);

        return response()->json(['success' => true]);
    }

    /** The paper the family signs. */
    public function agreement($id)
    {
        $bid = $this->on(SocialHelp::canView());
        $c = $this->find($bid, $id);
        abort_unless($c->status === 'approved', 404);

        return view('clinic.social.agreement', ['c' => $c, 'plan' => $c->plan_total > 0 ? $this->help->progress($c) : null, 'business' => \App\Business::findOrFail($bid),
            'location' => \App\BusinessLocation::find($c->location_id), 'reduction' => round($c->shares->where('kind', 'reduction')->sum(fn ($r) => $r->left()), 4),
            'sponsor' => round($c->shares->where('kind', 'sponsor')->sum(fn ($r) => $r->left()), 4), 'due' => SocialHelp::due($bid, $c->contact_id)]);
    }
}
