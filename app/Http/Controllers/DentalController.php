<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\ActBill;
use App\Utils\DentalCare as Dental;
use App\Utils\Registers;
use Illuminate\Http\Request;

/** The dentist: tooth chart, treatment plan, what was done (App\Utils\DentalCare). */
class DentalController extends Controller
{
    use RegisterPages;

    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        $bid = (int) session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Dental::on($bid), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return $bid;
    }

    private function patient(int $bid, $id): Contact
    {
        return Contact::where('business_id', $bid)->onlyPatients()->with('patientDetails')->findOrFail((int) $id);
    }

    public function index()
    {
        $bid = $this->open(Dental::mayLook());

        return view('dental.index', ['today' => Dental::today($bid), 'missed' => Dental::missed($bid), 'waiting' => Dental::waiting($bid), 'clinic' => session('business.name')]);
    }

    public function find(Request $request)
    {
        $bid = $this->open(Dental::mayLook());
        $q = trim((string) $request->input('q'));

        return response()->json(['results' => mb_strlen($q) < 2 ? [] : Registers::find($bid, $q)]);
    }

    public function show($id)
    {
        $bid = $this->open(Dental::mayLook());
        $p = $this->patient($bid, $id);
        $marks = Dental::marks($bid, $p->id);
        $items = Dental::items($bid, $p->id);

        return view('dental.show', ['p' => $p, 'bid' => $bid, 'marks' => $marks, 'items' => $items, 'works' => Dental::works($bid, $p->id), 'file' => Dental::file($bid, $p->id), 'sets' => Dental::sets($p->id, $marks), 'acts' => ActBill::acts($bid, 'dental'),
            'work' => Dental::mayWork() && ! \App\Utils\Deceased::refusal($bid, $p->id), 'clinic' => session('business.name')]);
    }

    /** mark | unmark | plan | bill | drop | health | work | strike | next */
    public function act(Request $request, $id, $what)
    {
        $bid = $this->open(Dental::mayWork());
        $p = $this->patient($bid, $id);
        $u = auth()->user();
        $in = $request->all();

        return $this->answer(function () use ($bid, $p, $u, $in, $what) {
            switch ($what) {
                case 'mark':
                    return Dental::mark($bid, $p->id, $in, $u);
                case 'unmark':
                    Dental::unmark($bid, $p->id, $in['mark'] ?? 0, (string) ($in['why'] ?? ''), $u);

                    return __('dental.ok_mark');
                case 'plan':
                    return Dental::mark($bid, $p->id, ['state' => null, 'act' => ($in['act'] ?? 0) ?: 'x'] + $in, $u);
                case 'bill':
                    $n = Dental::bill($bid, $p->id, (array) ($in['items'] ?? []), $u);

                    return trans_choice('dental.ok_bill', $n, ['n' => $n]);
                case 'drop':
                    Dental::drop($bid, $p->id, $in['item'] ?? 0, $in, $u);

                    return __('dental.ok_drop');
                case 'health':
                    Dental::health($bid, $p->id, $in, $u);

                    return __('dental.ok_health');
                case 'work':
                    return Dental::work($bid, $p->id, $in, $u);
                case 'strike':
                    Dental::strike($bid, $p->id, $in['work'] ?? 0, $in, $u);

                    return __('dental.ok_strike');
                case 'next':
                    Dental::next($bid, $p->id, $in);

                    return __('dental.ok_next');
            }
        });
    }

    /** plan: what will be done and the price, for the patient to agree | advice: after a tooth is taken out */
    public function paper(Request $request, $id, $what)
    {
        $bid = $this->open(Dental::mayLook());
        $p = $this->patient($bid, $id);
        $items = Dental::items($bid, $p->id)->whereNull('dropped_at');

        return view('dental.paper', ['p' => $p, 'what' => $what, 'business' => $this->language($request), 'items' => $items->filter(fn ($i) => Dental::open($i))->values(), 'marks' => Dental::marks($bid, $p->id), 'file' => Dental::file($bid, $p->id),
            'out' => $items->filter(fn ($i) => $i->done_at && $i->done_at->gte(today()->subDays(3)) && (Dental::AFTER[Dental::code($i->act)] ?? '') === 'missing')->pluck('teeth')->implode(', ')]);
    }

    public function figures(Request $request)
    {
        $bid = $this->open(Dental::mayLook());
        [$from, $to] = $this->period($request);

        return view('dental.figures', ['x' => Dental::figures($bid, $from, $to), 'from' => $from, 'to' => $to, 'money' => auth()->user()->can('patient.view_bill')]);
    }
}
