<?php

namespace App\Http\Controllers;

use App\Procedure;
use App\ProcedureKit;
use App\TheatreBooking;
use App\Utils\AdmissionBillException;
use App\Utils\ClinicAppointments;
use App\Utils\ClinicCashier;
use App\Utils\ClinicSettings;
use App\Utils\TheatreCosts as Costs;
use App\Utils\TheatreException;
use App\Utils\TransactionUtil;
use App\Utils\WardStock;
use App\Ward;
use Illuminate\Http\Request;

/** PosInnova hospital: what an operation costs and needs: kit, estimate, deposit, what was used (App\Utils\TheatreCosts). */
class TheatreCostController extends Controller
{
    protected $tu;

    public function __construct(TransactionUtil $tu)
    {
        $this->tu = $tu;
    }

    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && ClinicSettings::sectionOn(session('user.business_id'), 'theatre') && Costs::ready(), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) session('user.business_id');
    }

    private function booking($business_id, $id): TheatreBooking
    {
        return TheatreBooking::forBusiness($business_id)->with(['patient.patientDetails', 'surgeon', 'admission.ward', 'admission.bed', 'checks', 'kitLines.gotBy', 'money.by', 'estimates.by'])->findOrFail($id);
    }

    /** As TheatreController::answer: {success, msg, go}, or what is refused / asked first. */
    private function answer(callable $do)
    {
        $no = fn ($msg, $more = []) => response()->json($more + ['success' => false, 'msg' => $msg, 'errors' => (object) [], 'ask' => []]);
        try {
            $r = $do();
            [$msg, $go] = is_array($r) ? $r : [$r, null];
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg, 'go' => $go]);
        } catch (TheatreException $e) {
            return $no($e->getMessage(), ['errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why]);
        } catch (AdmissionBillException $e) {
            return $no($e->getMessage());
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $no(__('messages.something_went_wrong'));
        }
    }

    // ------------------------------------------------------------------ the hospital: money to come, kits, habits

    public function board()
    {
        $business_id = $this->open(Costs::mayCash() || Costs::mayManage() || \App\Utils\TheatreSafety::mayPlan());
        $kits = Costs::mayManage() ? Procedure::forBusiness($business_id)->active()->orderBy('name')->get(['id', 'name', 'fee', 'anaesthesia_fee']) : collect();
        $counts = $kits->isEmpty() ? collect() : ProcedureKit::where('business_id', $business_id)->groupBy('procedure_id')->selectRaw('procedure_id, COUNT(*) as n')->pluck('n', 'procedure_id');

        return view('theatre.costs.board', ['r' => Costs::board($business_id), 'kits' => $kits, 'counts' => $counts, 'bid' => $business_id,
            'wards' => Costs::mayManage() && WardStock::on($business_id) ? Ward::forBusiness($business_id)->active()->orderBy('name')->get(['id', 'name']) : collect()]);
    }

    public function settings(Request $request)
    {
        $business_id = $this->open(Costs::mayManage());

        return $this->answer(function () use ($business_id, $request) {
            $w = (int) $request->input('theatre_ward_id');
            if ($w && ! Ward::forBusiness($business_id)->active()->whereKey($w)->exists()) {
                throw new TheatreException(__('opcost.e_ward'));
            }
            $pct = str_replace(',', '.', trim((string) $request->input('theatre_deposit_pct')));
            if ($pct !== '' && (! is_numeric($pct) || $pct < 0 || $pct > 100)) {
                throw TheatreException::items(['theatre_deposit_pct' => __('opcost.e_pct')]);
            }
            if (! in_array($request->input('theatre_kit_mode'), Costs::MODES, true)) {
                throw new TheatreException(__('opcost.e_mode'));
            }
            ClinicSettings::put($business_id, ['theatre_ward_id' => $w ?: null, 'theatre_kit_mode' => $request->input('theatre_kit_mode'), 'theatre_deposit_pct' => (float) $pct, 'theatre_deposit_ask' => $request->boolean('theatre_deposit_ask')]);

            return __('opcost.settings_saved');
        });
    }

    public function items(Request $request)
    {
        $business_id = $this->open(Costs::mayPlan() || Costs::mayManage());

        return response()->json(Costs::findItems($business_id, $request->input('q')));
    }

    // ------------------------------------------------------------------ the kit of an operation of the list

    private function procedure($business_id, $id): Procedure
    {
        return Procedure::forBusiness($business_id)->findOrFail($id);
    }

    public function template($id)
    {
        $business_id = $this->open(Costs::mayManage());
        $p = $this->procedure($business_id, $id);
        $from = Procedure::forBusiness($business_id)->whereIn('id', ProcedureKit::where('business_id', $business_id)->where('procedure_id', '!=', $p->id)->select('procedure_id'))->orderBy('name')->get(['id', 'name']);

        return view('theatre.costs.template', ['p' => $p, 'lines' => ProcedureKit::where('procedure_id', $p->id)->with('variation')->orderBy('id')->get(), 'from' => $from]);
    }

    public function saveTemplate(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayManage());
        $p = $this->procedure($business_id, $id);

        return $this->answer(function () use ($business_id, $p, $request) {
            $n = Costs::saveTemplate($p, Costs::readLines($business_id, $request->input('lines')));

            return [$n ? trans_choice('opcost.kit_saved', $n, ['n' => $n, 'op' => $p->name]) : __('opcost.kit_emptied', ['op' => $p->name]), url('theatre/money').'#kits'];
        });
    }

    public function copyTemplate(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayManage());
        $p = $this->procedure($business_id, $id);

        return $this->answer(function () use ($business_id, $p, $request) {
            $from = Procedure::forBusiness($business_id)->where('id', '!=', $p->id)->find((int) $request->input('from'));
            if (! $from) {
                throw new TheatreException(__('opcost.e_from'));
            }

            return trans_choice('opcost.kit_copied', $n = Costs::copyTemplate($from, $p), ['n' => $n]);
        });
    }

    // ------------------------------------------------------------------ one patient

    public function show($id)
    {
        $business_id = $this->open(Costs::maySee());
        $b = $this->booking($business_id, $id);
        $e = $b->estimates->first();
        $open = Costs::open($b);
        $cash = Costs::mayCash();
        $phone = optional($b->patient)->mobile;

        return view('theatre.costs.show', [
            'b' => $b, 'open' => $open, 'e' => $e, 'kit' => Costs::kit($b), 'd' => Costs::deposit($b), 'cash' => $cash,
            'used' => Costs::used($b), 'shelf' => Costs::mayUse() && Costs::takesUse($b) ? Costs::shelf($b) : [], 'cupboard' => Costs::cupboard($business_id),
            'start' => $open ? Costs::start($b) : null, 'wards' => $open ? Costs::wards($business_id) : collect(), 'invoices' => Costs::invoices($b),
            'methods' => collect($this->tu->payment_types(null, false, $business_id))->except('advance')->all(), 'register' => (bool) ClinicCashier::openRegister(auth()->id()),
            'wa' => $e && $phone ? ClinicAppointments::whatsappLink($business_id, $phone, Costs::message($b, $e)) : null,
        ]);
    }

    public function saveKit(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayPlan());
        $b = $this->booking($business_id, $id);

        return $this->answer(function () use ($business_id, $b, $request) {
            Costs::saveKit($b, $request->input('kit_mode'), Costs::readLines($business_id, $request->input('lines')));

            return __('opcost.kit_saved_patient');
        });
    }

    public function got(Request $request, $id, $line = null)
    {
        $business_id = $this->open(Costs::mayTick());
        $b = $this->booking($business_id, $id);
        $yes = ! $request->boolean('no');

        return $this->answer(function () use ($b, $line, $yes) {
            Costs::got($b, $line ? (int) $line : null, $yes, auth()->id());

            return __($yes ? 'opcost.got_saved' : 'opcost.not_got_saved');
        });
    }

    /** The figures while the estimate is being written: nothing saved. */
    public function preview(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayPlan());
        $b = $this->booking($business_id, $id);
        try {
            $c = Costs::calculate($b, $request->all());
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items]);
        }

        return response()->json(['success' => true, 'total' => Costs::money($c['total']), 'insurer' => $c['insurer_total'] > 0 ? $c['insurer'].': -'.Costs::money($c['insurer_total']) : null,
            'patient' => Costs::money($c['patient']), 'usual' => $u = Costs::usualDeposit($business_id, $c['patient']), 'usual_words' => $this->tu->num_f($u)]);
    }

    public function estimate(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayPlan());
        $b = $this->booking($business_id, $id);

        return $this->answer(function () use ($b, $request) {
            Costs::estimate($b, $request->all(), auth()->id());

            return __('opcost.estimate_saved');
        });
    }

    /** The references of a payment that is not cash. */
    private function extra(Request $request): array
    {
        $out = [];
        $ref = mb_substr(trim((string) $request->input('transaction_no')), 0, 100);
        if ($ref !== '') {
            $m = (string) $request->input('method');
            $out[preg_match('/^custom_pay_([1-7])$/', $m, $x) ? 'transaction_no_'.$x[1] : (['card' => 'card_transaction_number', 'cheque' => 'cheque_number', 'bank_transfer' => 'bank_account_number'][$m] ?? 'transaction_no')] = $ref;
        }

        return $out;
    }

    public function deposit(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayCash());
        $b = $this->booking($business_id, $id);

        return $this->answer(fn () => Costs::receive($b, $this->tu->num_uf($request->input('amount') ?: 0), $request->input('method'), $request->input('note'), auth()->id(), $this->extra($request), $request->input('token')));
    }

    public function refund(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayCash());
        $b = $this->booking($business_id, $id);

        return $this->answer(fn () => Costs::refund($b, $this->tu->num_uf($request->input('amount') ?: 0), $request->input('method'), $request->input('note'), auth()->id()));
    }

    public function used(Request $request, $id)
    {
        $business_id = $this->open(Costs::mayUse());
        $b = $this->booking($business_id, $id);

        return $this->answer(fn () => Costs::useItems($b, $request->all(), auth()->id()));
    }

    public function cross(Request $request, $id, $move)
    {
        $business_id = $this->open(Costs::mayUse());
        $b = $this->booking($business_id, $id);
        $m = \App\WardStockMove::where('business_id', $business_id)->where('theatre_booking_id', $b->id)->findOrFail($move);
        abort_unless(WardStock::mayVoid($m), 403, 'Unauthorized action.');

        return $this->answer(function () use ($b, $m, $request) {
            Costs::crossOut($b, $m, $request->input('why'), auth()->id());

            return __('opcost.crossed');
        });
    }

    /** On paper, in the language of the family: the estimate, the list to buy, the receipt of the deposit. */
    public function paper(Request $request, $id, $what)
    {
        $business_id = $this->open(Costs::maySee());
        $b = $this->booking($business_id, $id);
        if (in_array($request->input('lang'), ['en', 'fr'], true)) {
            app()->setLocale($request->input('lang'));
        }
        $e = $b->estimates->first();
        abort_if($what === 'estimate' && ! $e, 404);
        $m = $what === 'receipt' ? $b->money->whereIn('kind', ['deposit', 'refund'])->firstWhere('id', (int) $request->input('m')) : null;
        abort_if($what === 'receipt' && ! $m, 404);

        return view('theatre.costs.paper_'.$what, ['b' => $b, 'e' => $e, 'm' => $m, 'kit' => Costs::kit($b), 'd' => Costs::deposit($b), 'business' => \App\Business::find($business_id),
            'methods' => $this->tu->payment_types(null, false, $business_id)]);
    }
}
