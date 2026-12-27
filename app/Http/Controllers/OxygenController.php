<?php

namespace App\Http\Controllers;

use App\Business;
use App\OxygenCourse;
use App\OxygenSource;
use App\Utils\OutsideTests;
use App\Utils\OxygenCare as Care;
use App\Utils\TheatreException;
use App\Utils\WardStock;
use Illuminate\Http\Request;

/** PosInnova hospital: oxygen: who is on it, what is left, the bottles, the bill (App\Utils\OxygenCare). */
class OxygenController extends Controller
{
    private function open($ok): int
    {
        $bid = session('user.business_id');
        abort_unless(Care::on($bid), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return (int) $bid;
    }

    /** {success, msg, go}, or what is refused / asked first. The work gives its words, or [words, is it worrying]. */
    private function answer(callable $do)
    {
        try {
            $r = (array) $do();
            session()->flash('status', ['success' => empty($r[1]), 'msg' => $r[0]]);

            return response()->json(['success' => true, 'msg' => $r[0], 'go' => $r[2] ?? null]);
        } catch (TheatreException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => $e->ask, 'why' => $e->why]);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong'), 'errors' => (object) [], 'ask' => []]);
        }
    }

    /** Who is on oxygen. */
    public function board()
    {
        $bid = $this->open(Care::maySee());
        Care::sweep($bid);

        return view('oxygen.board', ['bid' => $bid, 'list' => Care::running($bid)->map(fn ($c) => ['c' => $c, 's' => Care::state($c)])->sortBy(fn ($x) => [collect($x['s']['alerts'])->contains('red', true) ? 0 : ($x['s']['alerts'] ? 1 : 2), optional($x['s']['end'])->timestamp ?: PHP_INT_MAX])->values(),
            'stock' => Care::stock($bid), 'used' => Care::used($bid)]);
    }

    /** The bottles and the machines. */
    public function bottles()
    {
        $bid = $this->open(Care::maySee());
        Care::sweep($bid);
        $all = Care::sources($bid);

        return view('oxygen.bottles', ['bid' => $bid, 'groups' => $all->groupBy(fn ($s) => $s->kind === 'bottle' ? Care::sourceState($s) : 'machines'), 'stock' => Care::stock($bid, $all), 'wards' => WardStock::wards($bid)->pluck('name', 'id'),
            'last' => OxygenSource::forBusiness($bid)->where('kind', 'bottle')->latest('id')->first(), 'suppliers' => OxygenSource::forBusiness($bid)->whereNotNull('supplier')->distinct()->limit(30)->pluck('supplier'),
            'came' => OxygenSource::forBusiness($bid)->where('kind', 'bottle')->where(fn ($q) => $q->whereNull('gone_why')->orWhere('gone_why', '!=', 'mistake'))->whereNotNull('delivery')
                ->selectRaw('delivery, MIN(received_on) d, COUNT(*) n, MAX(size_l) size_l, MAX(full_bar) full_bar, MAX(supplier) supplier, SUM(cost) cost, SUM(empty_at IS NULL AND gone_at IS NULL) still, MIN(CAST(name AS UNSIGNED)) a, MAX(CAST(name AS UNSIGNED)) b')
                ->groupBy('delivery')->orderByDesc('d')->orderByDesc('delivery')->limit(12)->get(), ]);
    }

    /** The oxygen of a period: this month, when no dates are asked. */
    public function month(Request $request)
    {
        $bid = $this->open(Care::mayKeep() || Care::mayOrder());
        $to = (OutsideTests::date($request->input('to')) ?: today())->min(today());
        $from = OutsideTests::date($request->input('from')) ?: $to->copy()->startOfMonth();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return view('oxygen.month', ['r' => Care::month($bid, $from->startOfDay(), $to), 'money' => Care::mayMoney()]);
    }

    public function start(Request $request)
    {
        $bid = $this->open(Care::mayGive());

        return $this->answer(function () use ($bid, $request) {
            [, $tell] = Care::start($bid, $request->all(), auth()->user(), $request->boolean('sure'));

            return [trim(__('oxygen.ok_start').' '.$tell), (bool) $tell];
        });
    }

    /** What is done about one patient. */
    public function step(Request $request, $id, $what)
    {
        $bid = $this->open($what === 'order' ? Care::mayOrder() : Care::mayGive());
        $c = OxygenCourse::forBusiness($bid)->with(Care::WITH)->findOrFail($id);

        return $this->answer(function () use ($c, $what, $request) {
            $u = auth()->user();
            $sure = $request->boolean('sure');
            switch ($what) {
                case 'check':
                    return Care::check($c, $request->all(), $u, $sure);
                case 'change':
                    return Care::change($c, $request->all(), $u, $sure);
                case 'stop':
                    return Care::stop($c, $request->all(), $u, $sure);
            }
            Care::order($c, $request->all(), $u);

            return __('oxygen.ok_order');
        });
    }

    /** The sheet of one patient, for the paper file. */
    public function sheet($id)
    {
        $bid = $this->open(Care::maySee());
        $c = OxygenCourse::forBusiness($bid)->with(Care::WITH)->with(['flows.setter', 'ender'])->findOrFail($id);

        return view('oxygen.sheet', ['c' => $c, 'business' => Business::find($bid), 'spo2' => array_reverse(Care::spo2($c, 200))]);
    }

    // ------------------------------------------------------------------ the bottles

    public function receive(Request $request)
    {
        $bid = $this->open(Care::mayKeep());

        return $this->answer(function () use ($bid, $request) {
            [$a, $b] = Care::receive($bid, $request->all(), auth()->user());

            return $a === $b ? __('oxygen.ok_receive_1', ['n' => $a]) : __('oxygen.ok_receive', ['a' => $a, 'b' => $b]);
        });
    }

    public function machine(Request $request, $id = null)
    {
        $bid = $this->open(Care::mayKeep());
        $s = $id ? OxygenSource::forBusiness($bid)->where('kind', '!=', 'bottle')->whereNull('gone_at')->findOrFail($id) : null;

        return $this->answer(function () use ($bid, $s, $request) {
            Care::machine($bid, $s, $request->all(), auth()->user());

            return __('oxygen.ok_machine');
        });
    }

    /** One bottle or machine: the gauge and the place are the nurses' too. */
    public function source(Request $request, $id, $what)
    {
        $bid = $this->open(in_array($what, ['read', 'place', 'broken'], true) ? Care::maySee() : Care::mayKeep());
        $s = OxygenSource::forBusiness($bid)->whereNull('gone_at')->findOrFail($id);

        return $this->answer(fn () => Care::step($s, $what, $request->all(), auth()->user(), $request->boolean('sure')));
    }

    public function back(Request $request)
    {
        $bid = $this->open(Care::mayKeep());

        return $this->answer(function () use ($bid, $request) {
            $n = Care::sendBack($bid, (array) $request->input('ids', []), $request->input('note'), auth()->user());

            return trans_choice('oxygen.ok_back', $n, ['n' => $n]);
        });
    }

    public function settings(Request $request)
    {
        $bid = $this->open(Care::mayMoney());

        return $this->answer(function () use ($bid, $request) {
            Care::settings($bid, $request->all());

            return __('oxygen.ok_settings');
        });
    }
}
