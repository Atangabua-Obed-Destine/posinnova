<?php

namespace App\Http\Controllers;

use App\ClinicOutsideTest;
use App\ClinicPartnerFacility;
use App\Utils\BloodCount;
use App\Utils\OutsideTests;
use App\Utils\Unusual;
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
        // a blood count, kidney or liver result: typed value by value, in the units / differential printed on the paper
        $panel = BloodCount::panelOfOutside($t);
        $paper = $panel ? $this->paper($t, request()) : null;
        // a received result: its corrections, and the correction form in the units the values were typed in
        $amendments = OutsideTests::amendments($t);
        $amend = $panel && $t->status === 'received' ? $this->amendPaper($t, request()) : null;

        return view('clinic.outside.show', compact('t', 'same_slip', 'panel', 'paper', 'amendments', 'amend'));
    }

    /** The correction's units / differential: chosen (?amend_units=, the form sent back), else those of the saved values; and the values to start from. */
    private function amendPaper(ClinicOutsideTest $t, Request $request): array
    {
        $rows = BloodCount::valuesForOutside($t->id);
        $was = BloodCount::paperOf($rows);
        $units = $request->input('amend_units', old('amend_units')) ?: $was['units'];
        $diff = $request->input('amend_diff', old('amend_diff')) ?: $was['diff'];
        $test = BloodCount::testForOutside($t, $units, $diff);
        $o = BloodCount::options($test);
        $vals = old('amend_p');
        if (! is_array($vals)) {
            // the saved numbers, only when they are in the units shown
            $vals = $o['units'] === $was['units'] ? collect($rows)->map(fn ($r, $k) => BloodCount::out($r->value, BloodCount::decFor($k, $r->unit)))->all() : [];
        }

        return ['units' => $o['units'], 'diff' => $o['diff'], 'test' => $test, 'vals' => $vals,
            'open' => $request->has('amend_units') || $request->has('amend_diff') || old('amend_reason') !== null];
    }

    /** The units / differential of the paper being typed (?paper_units=, ?paper_diff=, or the form sent back): [units, diff, test]. */
    private function paper(ClinicOutsideTest $t, Request $request): array
    {
        $units = $request->input('paper_units', old('paper_units'));
        $diff = $request->input('paper_diff', old('paper_diff'));
        $test = BloodCount::testForOutside($t, $units, $diff);
        $o = BloodCount::options($test);

        return ['units' => $o['units'], 'diff' => $o['diff'], 'test' => $test];
    }

    public function saveResult(Request $request, $id)
    {
        $this->on();
        abort_unless(OutsideTests::canRecord(), 403, 'Unauthorized action.');
        $t = $this->test($id);
        $back = fn ($m) => redirect()->action([self::class, 'show'], [$t->id])->withInput()->with('status', ['success' => false, 'msg' => $m]);
        $vals = null;
        $warnings = [];
        if (BloodCount::panelOfOutside($t) && is_array($request->input('p')) && $t->status === 'awaited') {
            $err = null;
            $date = OutsideTests::date($request->input('result_date'));
            $vals = BloodCount::read($this->paper($t, $request)['test'], $request->input('p'), optional($t->patient)->patientDetails, $err, $warnings, $date);
            if ($err) {
                return $back($err);
            }
            // a paper: the sample is not here to look at; the other questions are about copying the numbers right
            $warnings = array_values(array_filter($warnings, fn ($w) => ($w['code'] ?? '') !== 'k_haem'));
            if ($vals && ! Unusual::cleared($request, $warnings)) {
                return Unusual::ask($warnings, '#out_result_form', [], null, null, action([self::class, 'show'], [$t->id]));
            }
        }
        $why = OutsideTests::recordResult($t, $request->only(['done_at_facility', 'result_date', 'result_text', 'result_flag']), (int) auth()->id(), $vals);
        if ($why) {
            return $back($why);
        }
        if ($vals) {
            Unusual::record($this->bid(), 'outside', (string) $t->slip_no, $warnings, $request->input('unusual_reason'));
        }

        return redirect()->action([self::class, 'show'], [$t->id])->with('status', ['success' => true, 'msg' => __('outside.result_saved')]);
    }

    /** A recorded result corrected (with a reason); the old one is kept. */
    public function amend(Request $request, $id)
    {
        $this->on();
        abort_unless(OutsideTests::canRecord(), 403, 'Unauthorized action.');
        $t = $this->test($id);
        $back = fn ($m) => redirect()->to(url('clinic/outside-tests/'.$t->id).'#out_amend')->withInput()->with('status', ['success' => false, 'msg' => $m]);
        $vals = null;
        $warnings = [];
        $in = ['done_at_facility' => $request->input('amend_where'), 'result_date' => $request->input('amend_date'), 'result_text' => $request->input('amend_text'),
            'result_flag' => $request->input('amend_flag'), 'reason' => $request->input('amend_reason')];
        if (BloodCount::panelOfOutside($t) && $t->status === 'received') {
            $err = null;
            $test = BloodCount::testForOutside($t, $request->input('amend_units'), $request->input('amend_diff'));
            $vals = BloodCount::read($test, (array) $request->input('amend_p', []), optional($t->patient)->patientDetails, $err, $warnings, OutsideTests::date($in['result_date']));
            if ($err) {
                return $back($err);
            }
            $warnings = array_values(array_filter($warnings, fn ($w) => ($w['code'] ?? '') !== 'k_haem'));
        }
        if ($why = OutsideTests::amendRefusal($t, $in, $vals)) {
            return $back($why);
        }
        if ($vals && ! Unusual::cleared($request, $warnings)) {
            return Unusual::ask($warnings, '#out_amend_form', [], null, null, url('clinic/outside-tests/'.$t->id));
        }
        if ($why = OutsideTests::amend($t, $in, (int) auth()->id(), $vals)) {
            return $back($why);
        }
        if ($vals) {
            Unusual::record($this->bid(), 'outside', (string) $t->slip_no, $warnings, $request->input('unusual_reason'));
        }

        return redirect()->action([self::class, 'show'], [$t->id])->with('status', ['success' => true, 'msg' => __('outside.amend_saved')]);
    }

    /** A result recorded on the wrong test: taken back, the test awaited again. */
    public function undo(Request $request, $id)
    {
        $this->on();
        abort_unless(OutsideTests::canRecord(), 403, 'Unauthorized action.');
        $t = $this->test($id);
        $to = $request->input('paper');
        if ($why = OutsideTests::undo($t, $request->input('undo_reason'), (int) auth()->id(), $to)) {
            return redirect()->to(url('clinic/outside-tests/'.$t->id).'#out_undo')->withInput()->with('status', ['success' => false, 'msg' => $why]);
        }
        $moved = $to && $to !== 'keep' ? \App\ClinicOutsideTest::where('business_id', $t->business_id)->find((int) $to) : null;

        return redirect()->action([self::class, 'show'], [$t->id])->with('status', ['success' => true,
            'msg' => $moved && $moved->attachments()->exists() ? __('outside.undone_moved', ['test' => OutsideTests::testLabel($moved)]) : __('outside.undone')]);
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
