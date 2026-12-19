<?php

namespace App\Http\Controllers;

use App\Contact;
use App\DeliveryRecord;
use App\NewbornResus as Resus;
use App\Utils\ClinicalChecks;
use App\Utils\NewbornResus as NR;
use App\Utils\Unusual;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * PosInnova maternity: a newborn helped to breathe at birth (App\Utils\NewbornResus). The list of the last weeks, the form
 * with the birth clock (from the labour ward, a birth record, or the list), a record, crossing it out.
 */
class NewbornResusController extends Controller
{
    private function bid(): int
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function on(): void
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        abort_unless(is_array($mods) && in_array('hospital', $mods) && NR::on($this->bid()), 404);
    }

    public function index()
    {
        $this->on();
        abort_unless(NR::mayView(auth()->user()), 403, 'Unauthorized action.');
        $rows = Resus::where('business_id', $this->bid())->where('born_at', '>=', now()->subDays(60))->with(['mother', 'baby', 'doneBy'])->orderByDesc('born_at')->get();

        return view('maternity.resus.index', ['rows' => $rows, 'month' => NR::monthly($this->bid(), now()->startOfMonth(), now())]);
    }

    public function create(Request $request)
    {
        $this->on();
        abort_unless(NR::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $d = $request->filled('delivery') ? DeliveryRecord::forBusiness($bid)->with('mother')->findOrFail($request->input('delivery')) : null;
        $mother = $d ? $d->mother : ($request->filled('mother') ? Contact::where('business_id', $bid)->onlyPatients()->findOrFail($request->input('mother')) : null);
        if ($d && ($r = NR::forDelivery($d->id))) {
            return redirect()->to(url('newborn-resus/'.$r->id))->with('status', ['success' => false, 'msg' => __('resus.err_twice')]);
        }

        return view('maternity.resus.create', ['d' => $d, 'mother' => $mother, 'staff' => NR::staff($bid)]);
    }

    public function store(Request $request)
    {
        $this->on();
        abort_unless(NR::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $bid = $this->bid();
        $back = fn ($m) => redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $m]);
        $d = $request->filled('delivery_record_id') ? DeliveryRecord::forBusiness($bid)->find($request->input('delivery_record_id')) : null;
        $mother = $d ? Contact::where('business_id', $bid)->find($d->mother_contact_id)
            : Contact::where('business_id', $bid)->onlyPatients()->find($request->input('mother_contact_id'));
        if (! $mother) {
            return $back(__('resus.err_mother'));
        }
        $born = $d ? Carbon::parse($d->delivery_date) : ClinicalChecks::when($request->input('born_at'));
        if (! $born) {
            return $back(__('resus.err_born'));
        }
        [$v, $err] = NR::read($request->all());
        if ($err) {
            return $back($err);
        }
        if ($why = NR::refusal($bid, $d, $mother, $v, $born)) {
            return $back($why);
        }
        $warnings = NR::unusual($v);
        if (! Unusual::cleared($request, $warnings)) {
            return Unusual::ask($warnings, '#rs_form', [], null, null, url()->previous());
        }
        if ($warnings) {
            Unusual::record($bid, 'newborn_resus', (string) $mother->name, $warnings, $request->input('unusual_reason'));
        }
        $r = NR::record($bid, $d, $mother, $v, $born, (int) auth()->id(), $warnings);

        return redirect()->to(url('newborn-resus/'.$r->id))->with('status', ['success' => $r->outcome !== 'died', 'msg' => __('resus.saved').' '.NR::after($r)]);
    }

    public function show($id)
    {
        $this->on();
        abort_unless(NR::mayView(auth()->user()), 403, 'Unauthorized action.');
        $r = Resus::where('business_id', $this->bid())->with(['mother', 'baby', 'delivery', 'doneBy', 'recordedBy', 'struckBy'])->findOrFail($id);

        return view('maternity.resus.show', ['r' => $r]);
    }

    public function strike(Request $request, $id)
    {
        $this->on();
        abort_unless(NR::mayRecord(auth()->user()), 403, 'Unauthorized action.');
        $r = Resus::where('business_id', $this->bid())->findOrFail($id);
        $to = url('newborn-resus/'.$r->id);
        if ($why = NR::strikeRefusal($r, auth()->user(), (string) $request->input('strike_reason'))) {
            return redirect()->to($to)->with('status', ['success' => false, 'msg' => $why]);
        }
        NR::strike($r, auth()->user(), (string) $request->input('strike_reason'));

        return redirect()->to($to)->with('status', ['success' => true, 'msg' => __('resus.struck')]);
    }
}
