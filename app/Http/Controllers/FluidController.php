<?php

namespace App\Http\Controllers;

use App\Admission;
use App\FluidDrip;
use App\FluidEntry;
use App\Utils\ClinicSettings;
use App\Utils\FluidBalance;
use App\Utils\FluidException;
use App\Utils\MedicineChart;
use App\Utils\MedicineChartException;
use App\Ward;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: the fluid balance chart (what goes in, what comes out) of a stay, and the drips of a ward.
 * The rules are in App\Utils\FluidBalance.
 */
class FluidController extends Controller
{
    private function open(): int
    {
        $mods = session('business.enabled_modules', []);
        $business_id = (int) session('user.business_id');
        if (! is_array($mods) || ! in_array('hospital', $mods) || ! ClinicSettings::sectionOn($business_id, 'wards') || ! FluidBalance::ready()) {
            abort(404);
        }
        if (! FluidBalance::maySee()) {
            abort(403, 'Unauthorized action.');
        }

        return $business_id;
    }

    private function need($ok): void
    {
        if (! $ok) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function stay($business_id, $id): Admission
    {
        return Admission::forBusiness($business_id)->findOrFail($id);
    }

    /** The answer of every action: {success, msg}; what is refused stays in the window. */
    private function answer(callable $do)
    {
        try {
            $msg = $do();
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg]);
        } catch (FluidException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Illuminate\Database\QueryException $e) {
            if (str_contains($e->getMessage(), 'token')) { // pressed twice: the first one is written
                return response()->json(['success' => false, 'msg' => __('fluid.just_written')]);
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /** The ward chosen (kept for this nurse, the same as the medicine round). */
    private function ward(Request $request, $business_id): ?int
    {
        $u = auth()->user();
        if ($request->has('ward')) {
            $id = (int) $request->input('ward') ?: null;
            if ($id && ! Ward::forBusiness($business_id)->where('id', $id)->exists()) {
                $id = null;
            }
            if ((int) $u->clinic_ward_id !== (int) $id) {
                DB::table('users')->where('id', $u->id)->update(['clinic_ward_id' => $id]);
                $u->clinic_ward_id = $id;
            }
        }
        $id = $u->clinic_ward_id ? (int) $u->clinic_ward_id : null;

        return $id && Ward::forBusiness($business_id)->where('id', $id)->exists() ? $id : null;
    }

    /** Drips and fluid charts of the ward. */
    public function round(Request $request)
    {
        $business_id = $this->open();
        $ward_id = $this->ward($request, $business_id);

        return view('fluid.round', ['board' => FluidBalance::board($business_id, $ward_id), 'ward_id' => $ward_id, 'wards' => Ward::forDropdown($business_id, true),
            'on' => 'fluids', 'tab' => 'fluids']);
    }

    /** The chart of one day on paper, for the file (and to fill by hand when the power is off). */
    public function printChart(Request $request, $admission_id)
    {
        $business_id = $this->open();
        $a = Admission::forBusiness($business_id)->with(['patient.patientDetails', 'ward', 'bed'])->findOrFail($admission_id);

        return view('fluid.print', ['a' => $a, 'f' => FluidBalance::ofStay($a, $request->input('day')), 'business' => \App\Business::find($business_id)]);
    }

    public function order(Request $request, $admission_id)
    {
        $business_id = $this->open();
        $this->need(FluidBalance::mayOrder());
        $a = $this->stay($business_id, $admission_id);

        return $this->answer(fn () => FluidBalance::setOrder($a, $request->all(), auth()->id()) ? __('fluid.order_saved') : __('fluid.order_ended'));
    }

    public function start(Request $request, $admission_id)
    {
        $business_id = $this->open();
        $this->need(FluidBalance::mayRecord());
        $a = $this->stay($business_id, $admission_id);

        return $this->answer(function () use ($a, $request) {
            $d = FluidBalance::start($a, $request->all(), auth()->id());
            $msg = __('fluid.started', ['fluid' => $d->fluid, 'drops' => FluidBalance::drops(FluidBalance::rate($d), $d->drop_factor), 'time' => optional($d->due_end_at)->format('H:i')]);
            // the dose on the medicine chart is the same bag: given, when the nurse said so
            if ($d->ward_medicine_id && $request->filled('dose_due') && MedicineChart::ready() && MedicineChart::mayGive()) {
                try {
                    MedicineChart::give($a, [['m' => $d->ward_medicine_id, 'due' => $request->input('dose_due'), 'give' => 1]], $d->started_at->format('Y-m-d H:i'), false, auth()->id());
                    $msg .= ' '.__('fluid.dose_marked');
                } catch (MedicineChartException $e) {
                    $msg .= ' '.__('fluid.dose_not_marked', ['why' => $e->getMessage() ?: collect($e->ask)->flatten()->implode(' ')]);
                } catch (\Illuminate\Database\QueryException $e) {
                    $msg .= ' '.__('fluid.dose_already');
                }
            }

            return $msg;
        });
    }

    private function drip($business_id, $admission_id, $id): FluidDrip
    {
        $this->stay($business_id, $admission_id);

        return FluidDrip::where('admission_id', $admission_id)->findOrFail($id);
    }

    public function speed(Request $request, $admission_id, $id)
    {
        $business_id = $this->open();
        $this->need(FluidBalance::mayRecord());
        $d = $this->drip($business_id, $admission_id, $id);

        return $this->answer(function () use ($d, $request) {
            $d = FluidBalance::changeSpeed($d, $request->all(), auth()->id());

            return FluidBalance::rate($d) > 0
                ? __('fluid.speed_saved', ['fluid' => $d->fluid, 'drops' => FluidBalance::drops(FluidBalance::rate($d), $d->drop_factor), 'time' => optional($d->due_end_at)->format('H:i')])
                : __('fluid.paused', ['fluid' => $d->fluid]);
        });
    }

    public function stop(Request $request, $admission_id, $id)
    {
        $business_id = $this->open();
        $this->need(FluidBalance::mayRecord());
        $d = $this->drip($business_id, $admission_id, $id);

        return $this->answer(fn () => __('fluid.stopped', ['fluid' => $d->fluid, 'ml' => FluidBalance::stop($d, $request->all(), auth()->id())->in_ml]));
    }

    public function add(Request $request, $admission_id)
    {
        $business_id = $this->open();
        $this->need(FluidBalance::mayRecord());
        $a = $this->stay($business_id, $admission_id);

        return $this->answer(function () use ($a, $request) {
            $e = FluidBalance::add($a, $request->all(), auth()->id());

            return __('fluid.written', ['what' => __('fluid.w_'.$e->way), 'ml' => $e->amount_ml !== null ? $e->amount_ml.' ml' : __('fluid.not_measured_short')]);
        });
    }

    public function void(Request $request, $admission_id, $kind, $id)
    {
        $business_id = $this->open();
        $this->stay($business_id, $admission_id);
        $row = ($kind === 'drip' ? FluidDrip::query() : FluidEntry::query())->where('admission_id', $admission_id)->findOrFail($id);
        $this->need(FluidBalance::mayVoid($row));

        return $this->answer(function () use ($row, $request) {
            FluidBalance::void($row, $request->input('why'), auth()->id());

            return __('fluid.voided');
        });
    }
}
