<?php

namespace App\Http\Controllers;

use App\Payroll\PayrollRules;
use App\Procedure;
use App\StaffShare;
use App\StaffSharePay;
use App\StaffShareRule;
use App\TheatreBooking;
use App\User;
use App\Utils\ClinicCashier;
use App\Utils\ClinicSettings;
use App\Utils\StaffShares as Shares;
use App\Utils\TheatreException;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** PosInnova hospital: what the staff earns on operations: rules, amounts, payments (App\Utils\StaffShares). */
class StaffShareController extends Controller
{
    private function open($ok = null): int
    {
        $bid = (int) session('user.business_id');
        $mods = session('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && ClinicSettings::sectionOn($bid, 'theatre') && Shares::ready(), 404);
        abort_unless($ok ?? Shares::mayManage(), 403, 'Unauthorized action.');

        return $bid;
    }

    private function answer(callable $do)
    {
        $no = fn ($msg, $more = []) => response()->json($more + ['success' => false, 'msg' => $msg, 'errors' => (object) [], 'ask' => []]);
        try {
            $r = $do();
            [$msg, $go] = is_array($r) ? $r : [$r, null];
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => $go]);
        } catch (TheatreException $e) {
            return $no($e->getMessage(), ['errors' => (object) $e->items]);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $no(__('messages.something_went_wrong'));
        }
    }

    private function month(Request $request): Carbon
    {
        $m = (string) $request->input('month');
        $d = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $m) ? Carbon::createFromFormat('!Y-m', $m) : now()->startOfMonth();

        return $d->gt(now()) ? now()->startOfMonth() : $d->startOfMonth();
    }

    public function board(Request $request)
    {
        $bid = $this->open();
        if (! Shares::on($bid)) {
            return redirect('theatre/shares/rules');
        }
        $m = $this->month($request);
        $people = Shares::perPerson(Shares::ofMonth($bid, $m), $m);

        return view('theatre.shares.board', ['bid' => $bid, 'm' => $m, 'people' => $people, 'sum' => fn ($k) => collect($people)->sum($k)]);
    }

    /** One person: what they earned, and paying it. */
    public function person(Request $request, $key)
    {
        $bid = $this->open();
        $m = $this->month($request);
        $list = Shares::ofMonth($bid, $m)->filter(fn ($s) => Shares::key($s) === $key)->values();
        $any = $list->first() ?: StaffShare::where('business_id', $bid)->with('person')->when($key[0] === 'u', fn ($q) => $q->where('user_id', (int) substr($key, 1)), fn ($q) => $q->whereNull('user_id'))->get()->first(fn ($s) => Shares::key($s) === $key);
        abort_unless($any, 404);

        return $this->page($bid, $m, $list, $any, $key, true);
    }

    /** Each person their own, only to look at. */
    public function mine(Request $request)
    {
        $bid = $this->open(true);
        abort_unless(Shares::maySeeOwn($bid), 403, 'Unauthorized action.');
        $m = $this->month($request);
        $list = Shares::ofMonth($bid, $m, auth()->id());

        return $this->page($bid, $m, $list, null, 'u'.auth()->id(), false);
    }

    private function page($bid, Carbon $m, $list, $any, $key, $manage)
    {
        $uid = $any ? $any->user_id : auth()->id();
        $why = $manage ? Shares::salaryProblem($bid, $uid) : null;

        return view('theatre.shares.person', ['bid' => $bid, 'm' => $m, 'list' => $list, 'who' => $any ? Shares::who($any) : trim(auth()->user()->user_full_name), 'key' => $key, 'manage' => $manage,
            'sum' => Shares::perPerson($list, $m)[0] ?? ['n' => 0, 'earned' => 0, 'wait' => 0, 'left' => 0, 'paid' => 0], 'salary' => $manage && ! $why, 'why_not' => $manage && PayrollRules::enabled($bid) ? $why : null,
            'methods' => $manage ? collect((new TransactionUtil())->payment_types(null, false, $bid))->except('advance')->all() : [], 'register' => $manage && ClinicCashier::openRegister(auth()->id())]);
    }

    public function paper(Request $request, $key)
    {
        $bid = (int) session('user.business_id');
        $own = $key === 'u'.auth()->id();
        $this->open(Shares::mayManage() || ($own && Shares::maySeeOwn($bid)));
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang'));
        }
        $m = $this->month($request);
        $list = Shares::ofMonth($bid, $m)->filter(fn ($s) => Shares::key($s) === $key)->values();
        abort_if($list->isEmpty(), 404);

        return view('theatre.shares.paper', ['m' => $m, 'list' => $list, 'who' => Shares::who($list->first()), 'key' => $key, 'business' => \App\Business::find($bid), 'back' => url(Shares::mayManage() ? 'theatre/shares/'.$key : 'theatre/my-shares').'?month='.$m->format('Y-m')]);
    }

    // ------------------------------------------------------------------ the rules

    public function rules()
    {
        $bid = $this->open();
        $all = StaffShareRule::where('business_id', $bid)->with(['procedure', 'person'])->orderBy('id')->get();
        [$usual, $more] = $all->partition(fn ($r) => ! $r->procedure_id && ! $r->user_id);

        return view('theatre.shares.rules', ['bid' => $bid, 'usual' => $usual->keyBy('role'), 'more' => $more, 'procedures' => $p = Procedure::forBusiness($bid)->active()->orderBy('name')->get(['id', 'name', 'fee', 'anaesthesia_fee']),
            'example' => $p->sortByDesc(fn ($x) => ((float) $x->anaesthesia_fee > 0 ? 1e9 : 0) + (float) $x->fee)->first(), 'people' => User::where('business_id', $bid)->where('status', 'active')->orderBy('first_name')->get(['id', 'surname', 'first_name', 'last_name']),
            'payroll' => PayrollRules::enabled($bid), 'taxed' => PayrollRules::enabled($bid) ? (bool) (\App\Payroll\PayrollLineType::where('business_id', $bid)->where('code', 'shares')->value('is_taxable') ?? 1) : true]);
    }

    public function saveRules(Request $request)
    {
        $bid = $this->open();

        return $this->answer(function () use ($bid, $request) {
            $was = Shares::on($bid);
            Shares::saveHabits($bid, $request->all(), auth()->id());
            if (! Shares::on($bid)) {
                return __('opshare.saved_off');
            }
            if (! $was) { // just switched on: the operations already finished this month
                Shares::workOut($bid, now()->startOfMonth(), now());
            }

            return [__($was ? 'opshare.saved' : 'opshare.saved_on'), $was ? null : url('theatre/shares')];
        });
    }

    public function exception(Request $request)
    {
        $bid = $this->open();

        return $this->answer(function () use ($bid, $request) {
            Shares::saveException($bid, $request->all(), auth()->id());

            return [__('opshare.saved'), url('theatre/shares/rules').'?x='.time().'#more'];
        });
    }

    public function removeException($id)
    {
        $bid = $this->open();
        $r = StaffShareRule::where('business_id', $bid)->where(fn ($q) => $q->whereNotNull('procedure_id')->orWhereNotNull('user_id'))->findOrFail($id);

        return $this->answer(function () use ($r) {
            $r->delete();

            return __('opshare.removed');
        });
    }

    public function workOut(Request $request)
    {
        $bid = $this->open();
        $m = $this->month($request);

        return $this->answer(fn () => trans_choice('opshare.worked_out', $n = Shares::workOut($bid, $m, $m->copy()->endOfMonth()), ['n' => $n]));
    }

    // ------------------------------------------------------------------ amounts and payments

    public function change(Request $request, $id)
    {
        $bid = $this->open();
        $s = StaffShare::where('business_id', $bid)->findOrFail($id);

        return $this->answer(function () use ($s, $request) {
            Shares::change($s, $request->input('amount'), $request->input('why'), auth()->id());

            return __('opshare.changed');
        });
    }

    public function add(Request $request, $id)
    {
        $bid = $this->open();
        $b = TheatreBooking::forBusiness($bid)->findOrFail($id);

        return $this->answer(function () use ($b, $request) {
            Shares::add($b, $request->all(), auth()->id());

            return __('opshare.added');
        });
    }

    public function pay(Request $request)
    {
        $bid = $this->open();

        return $this->answer(fn () => Shares::payNow($bid, (array) $request->input('ids', []), $request->all(), auth()->user())[0]);
    }

    public function salary(Request $request)
    {
        $bid = $this->open();

        return $this->answer(fn () => Shares::onSalary($bid, (array) $request->input('ids', []), $request->input('salary_month'), $request->input('token'), auth()->id()));
    }

    public function offSalary($pay)
    {
        $bid = $this->open();
        $p = StaffSharePay::where('business_id', $bid)->findOrFail($pay);

        return $this->answer(function () use ($p) {
            Shares::offSalary($p, auth()->id());

            return __('opshare.taken_off');
        });
    }
}
