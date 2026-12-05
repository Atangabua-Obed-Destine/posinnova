<?php

namespace App\Http\Controllers;

use App\ClinicOutsideTest;
use App\ClinicPartnerFacility;
use App\Utils\OutsideTests;
use Illuminate\Http\Request;

/**
 * PosInnova: tests and scans done in another facility (App\Utils\OutsideTests): what is awaited, recording the
 * result brought back, cancelling one, the printed request slip, and the hospital's partner facilities.
 */
class OutsideTestController extends Controller
{
    private function on()
    {
        $mods = request()->session()->get('business.enabled_modules', []);
        if (! OutsideTests::available() || ! is_array($mods) || ! in_array('hospital', $mods)) {
            abort(404);
        }
    }

    private function bid(): int
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function test($id): ClinicOutsideTest
    {
        return ClinicOutsideTest::forBusiness($this->bid())->with(['patient.patientDetails', 'partner', 'requestedBy', 'receivedBy'])->findOrFail($id);
    }

    /** Awaited (default), received or cancelled; a doctor sees his own unless he may see all consultations. */
    public function index(Request $request)
    {
        $this->on();
        abort_unless(OutsideTests::canView(), 403, 'Unauthorized action.');
        $status = in_array($request->input('status'), ['awaited', 'received', 'cancelled', 'all'], true) ? $request->input('status') : 'awaited';
        $mine = $request->boolean('mine');
        $q = ClinicOutsideTest::forBusiness($this->bid())->with(['patient.patientDetails', 'partner', 'requestedBy'])
            ->when($status !== 'all', fn ($w) => $w->where('status', $status))
            ->when($mine, fn ($w) => $w->where('requested_by', auth()->id()));
        if ($term = trim((string) $request->input('q'))) {
            $q->where(function ($w) use ($term) {
                $w->where('clinic_outside_tests.name', 'like', '%'.$term.'%')->orWhere('slip_no', 'like', '%'.$term.'%')
                    ->orWhereHas('patient', fn ($p) => $p->where('name', 'like', '%'.$term.'%')->orWhere('mobile', 'like', '%'.$term.'%'));
            });
        }
        $tests = $q->orderBy($status === 'awaited' ? 'requested_at' : 'updated_at', $status === 'awaited' ? 'asc' : 'desc')->paginate(30)->withQueryString();

        return view('clinic.outside.index', compact('tests', 'status', 'mine'));
    }

    public function show($id)
    {
        $this->on();
        abort_unless(OutsideTests::canView(), 403, 'Unauthorized action.');
        $t = $this->test($id);
        $same_slip = ClinicOutsideTest::forBusiness($this->bid())->where('slip_no', $t->slip_no)->where('id', '!=', $t->id)->orderBy('id')->get();

        return view('clinic.outside.show', compact('t', 'same_slip'));
    }

    public function saveResult(Request $request, $id)
    {
        $this->on();
        abort_unless(OutsideTests::canRecord(), 403, 'Unauthorized action.');
        $t = $this->test($id);
        $why = OutsideTests::recordResult($t, $request->only(['done_at_facility', 'result_date', 'result_text', 'result_flag']), (int) auth()->id());
        if ($why) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }

        return redirect()->action([self::class, 'show'], [$t->id])->with('status', ['success' => true, 'msg' => __('outside.result_saved')]);
    }

    public function cancel(Request $request, $id)
    {
        $this->on();
        abort_unless(OutsideTests::canRecord(), 403, 'Unauthorized action.');
        $t = $this->test($id);
        if ($why = OutsideTests::cancel($t, $request->input('cancel_reason'), (int) auth()->id())) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }

        return redirect()->action([self::class, 'show'], [$t->id])->with('status', ['success' => true, 'msg' => __('outside.cancelled')]);
    }

    /** The slip the patient takes to the other facility (one per consultation): the slip of this test. */
    public function slip($id)
    {
        $this->on();
        abort_unless(OutsideTests::canView(), 403, 'Unauthorized action.');
        $slip = $this->test($id)->slip_no;
        $tests = ClinicOutsideTest::forBusiness($this->bid())->where('slip_no', $slip)->where('status', '!=', 'cancelled')
            ->with(['patient.patientDetails', 'partner', 'requestedBy'])->orderBy('kind')->orderBy('id')->get();
        abort_if($tests->isEmpty(), 404);
        $business = \App\Business::find($this->bid());
        $location = \App\BusinessLocation::where('business_id', $this->bid())->orderBy('id')->first();

        return view('clinic.outside.slip', compact('tests', 'business', 'location'));
    }

    // ------------------------------------------------------------------ partner facilities

    private function manage()
    {
        $this->on();
        abort_unless(auth()->user()->can('clinic_settings.manage'), 403, 'Unauthorized action.');
    }

    public function partners()
    {
        $this->manage();
        $partners = ClinicPartnerFacility::forBusiness($this->bid())->orderByDesc('is_active')->orderBy('name')->get();

        return view('clinic.outside.partners', compact('partners'));
    }

    public function savePartner(Request $request, $id = null)
    {
        $this->manage();
        $p = $id ? ClinicPartnerFacility::forBusiness($this->bid())->findOrFail($id) : null;
        $in = $request->only(['name', 'does', 'town', 'phone']);
        if ($why = OutsideTests::partnerRefusal($this->bid(), $in, $p ? $p->id : null)) {
            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }
        $clean = fn ($v) => trim(preg_replace('/\s+/u', ' ', (string) $v)) ?: null;
        $data = ['name' => $clean($in['name']), 'does' => $in['does'], 'town' => $clean($in['town'] ?? null), 'phone' => $clean($in['phone'] ?? null)];
        if ($p) {
            $p->update($data);
        } else {
            ClinicPartnerFacility::create($data + ['business_id' => $this->bid(), 'is_active' => 1, 'created_by' => auth()->id()]);
        }

        return redirect()->action([self::class, 'partners'])->with('status', ['success' => true, 'msg' => __('outside.partner_saved')]);
    }

    /** Taken off the list (kept: slips already printed name it), or back on it. */
    public function togglePartner($id)
    {
        $this->manage();
        $p = ClinicPartnerFacility::forBusiness($this->bid())->findOrFail($id);
        $p->is_active = ! $p->is_active;
        $p->save();

        return redirect()->action([self::class, 'partners'])->with('status', ['success' => true, 'msg' => __($p->is_active ? 'outside.partner_on' : 'outside.partner_off')]);
    }
}
