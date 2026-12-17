<?php

namespace App\Http\Controllers;

use App\Admission;
use App\MedicationAdministration;
use App\Utils\ClinicSettings;
use App\Utils\MedicineChart;
use App\Utils\MedicineChartException;
use App\Ward;
use App\WardMedicine;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: the medicine round of a ward (what is late, to give now, coming), what was not given, and what a
 * nurse or a doctor does on the chart of a stay. The rules are in App\Utils\MedicineChart.
 */
class MedicineChartController extends Controller
{
    private function open(): int
    {
        $mods = session('business.enabled_modules', []);
        $business_id = (int) session('user.business_id');
        if (! is_array($mods) || ! in_array('hospital', $mods) || ! ClinicSettings::sectionOn($business_id, 'wards') || ! MedicineChart::ready()) {
            abort(404);
        }
        if (! MedicineChart::maySee()) {
            abort(403, 'Unauthorized action.');
        }

        return $business_id;
    }

    /** The ward looked at: the one chosen now (kept for this nurse, for the bubble too), else the one kept. 0 = all. */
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

    public function round(Request $request)
    {
        $business_id = $this->open();
        $ward_id = $this->ward($request, $business_id);
        $tab = $request->input('tab') === 'next' ? 'next' : 'now';
        $board = MedicineChart::board($business_id, $ward_id);

        return view('medicine_chart.round', [
            'tab' => $tab, 'board' => $board, 'ward_id' => $ward_id, 'wards' => Ward::forDropdown($business_id, true),
            'same_names' => MedicineChart::sameNames($board),
            'in_bed' => Admission::forBusiness($business_id)->active()->when($ward_id, fn ($q) => $q->where('ward_id', $ward_id))->count(),
            'n' => ['late' => array_sum(array_column($board, 'late')), 'now' => collect($board)->sum(fn ($p) => count($p['now'])), 'patients' => collect($board)->filter(fn ($p) => $p['now'])->count()],
        ]);
    }

    /** On paper, for the night without electricity: the next 12 hours, with a box to fill for each dose. */
    public function printRound(Request $request)
    {
        $business_id = $this->open();
        $ward_id = $this->ward($request, $business_id);

        return view('medicine_chart.print_round', ['board' => MedicineChart::board($business_id, $ward_id), 'business' => \App\Business::find($business_id),
            'ward' => $ward_id ? Ward::find($ward_id) : null]);
    }

    public function followUp(Request $request)
    {
        $business_id = $this->open();
        $ward_id = $this->ward($request, $business_id);
        $day = function ($k, $default) use ($request) {
            try {
                return $request->filled($k) ? Carbon::parse($request->input($k))->min(now()) : $default;
            } catch (\Exception $e) {
                return $default;
            }
        };
        $to = $day('to', now());
        $from = $day('from', now()->subDays(6));
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $from = $from->max($to->copy()->subDays(92)); // three months at once

        return view('medicine_chart.follow', ['r' => MedicineChart::followUp($business_id, $from, $to, $ward_id), 'ward_id' => $ward_id, 'wards' => Ward::forDropdown($business_id, true)]);
    }

    private function stay($business_id, $id): Admission
    {
        return Admission::forBusiness($business_id)->findOrFail($id);
    }

    /** The answer of every action: {success, msg} or what is refused ({errors}) or asked first ({ask}). */
    private function answer(callable $do)
    {
        try {
            $msg = $do();
            session()->flash('status', ['success' => true, 'msg' => $msg]);

            return response()->json(['success' => true, 'msg' => $msg]);
        } catch (MedicineChartException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage(), 'errors' => (object) $e->items, 'ask' => (object) $e->ask]);
        } catch (\Illuminate\Database\QueryException $e) {
            // pressed twice, or by two people at the same second: the other one is recorded
            if (str_contains($e->getMessage(), 'slot_key')) {
                return response()->json(['success' => false, 'msg' => __('medchart.just_recorded'), 'errors' => (object) [], 'ask' => (object) []]);
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong'), 'errors' => (object) [], 'ask' => (object) []]);
        }
    }

    private function need($ok): void
    {
        if (! $ok) {
            abort(403, 'Unauthorized action.');
        }
    }

    public function give(Request $request, $admission_id)
    {
        $business_id = $this->open();
        $this->need(MedicineChart::mayGive());
        $a = $this->stay($business_id, $admission_id);

        return $this->answer(function () use ($a, $request) {
            $items = array_filter((array) $request->input('items', []), fn ($x) => is_array($x) && isset($x['give']) && $x['give'] !== '');
            $n = MedicineChart::give($a, $items, $request->input('at'), $request->boolean('sure'), auth()->id(), $request->input('token'));

            return trans_choice('medchart.recorded', $n, ['n' => $n]);
        });
    }

    public function add(Request $request, $admission_id)
    {
        $business_id = $this->open();
        $this->need(MedicineChart::mayGive());
        $a = $this->stay($business_id, $admission_id);

        return $this->answer(fn () => __('medchart.added', ['drug' => MedicineChart::add($a, $request->all(), auth()->user())->drug_name]));
    }

    private function medicine($business_id, $admission_id, $id): WardMedicine
    {
        $this->stay($business_id, $admission_id);

        return WardMedicine::where('admission_id', $admission_id)->findOrFail($id);
    }

    public function change(Request $request, $admission_id, $id)
    {
        $business_id = $this->open();
        $this->need(MedicineChart::mayGive() || MedicineChart::mayPrescribe());
        $m = $this->medicine($business_id, $admission_id, $id);

        return $this->answer(function () use ($m, $request) {
            $m = MedicineChart::change($m, $request->all(), auth()->id());

            return $m->drug_name.' · '.MedicineChart::scheduleText($m);
        });
    }

    public function stop(Request $request, $admission_id, $id)
    {
        $business_id = $this->open();
        $this->need(MedicineChart::mayGive() || MedicineChart::mayPrescribe());
        $m = $this->medicine($business_id, $admission_id, $id);

        return $this->answer(function () use ($m, $request) {
            MedicineChart::stop($m, $request->input('reason'), $request->input('note'), $request->input('doctor_id'), auth()->user());

            return __('medchart.stopped', ['drug' => $m->drug_name]);
        });
    }

    public function resume($admission_id, $id)
    {
        $business_id = $this->open();
        $this->need(MedicineChart::mayGive() || MedicineChart::mayPrescribe());
        $m = $this->medicine($business_id, $admission_id, $id);

        return $this->answer(fn () => __('medchart.resumed', ['drug' => MedicineChart::resume($m, auth()->id())->drug_name]));
    }

    /** The doctor signs what was given on their word. */
    public function confirm($admission_id, $id)
    {
        $business_id = $this->open();
        $this->need(MedicineChart::mayPrescribe());
        $m = $this->medicine($business_id, $admission_id, $id);

        return $this->answer(function () use ($m) {
            $m->fill(['confirmed_at' => $m->confirmed_at ?: now(), 'confirmed_by' => $m->confirmed_by ?: auth()->id()])->save();

            return __('medchart.confirmed', ['drug' => $m->drug_name]);
        });
    }

    public function void(Request $request, $admission_id, $id)
    {
        $business_id = $this->open();
        $this->stay($business_id, $admission_id);
        $r = MedicationAdministration::where('admission_id', $admission_id)->findOrFail($id);
        $this->need(MedicineChart::mayVoid($r));

        return $this->answer(function () use ($r, $request) {
            MedicineChart::void($r, $request->input('why'), auth()->id());

            return __('medchart.voided');
        });
    }

    /** The chart on paper, seven days to a sheet, for the patient's file. */
    public function printChart(Request $request, $admission_id)
    {
        $business_id = $this->open();
        $a = Admission::forBusiness($business_id)->with(['patient.patientDetails', 'ward', 'bed'])->findOrFail($admission_id);
        $chart = MedicineChart::ofStay($a, $request->input('day'));
        $until = $chart['day']->copy()->endOfDay();
        $from = $until->copy()->subDays(6)->startOfDay()->max($chart['first']);
        $meds = WardMedicine::where('admission_id', $a->id)->where('starts_at', '<=', $until)->where(fn ($q) => $q->whereNull('stopped_at')->orWhere('stopped_at', '>=', $from))->orderBy('id')->get()
            ->reject(fn ($m) => $m->stop_reason === 'not_ward')->values();
        if ($a->discharge_date) {
            $end = Carbon::parse($a->discharge_date);
            $meds->each(function ($m) use ($end) {
                $m->ends_at = $m->ends_at ? $m->ends_at->min($end) : $end;
            });
        }

        return view('medicine_chart.print_chart', ['a' => $a, 'business' => \App\Business::find($business_id), 'from' => $from, 'until' => $until, 'meds' => $meds, 'doses' => MedicineChart::doses($meds, $from, $until),
            'loose' => MedicationAdministration::valid()->where('admission_id', $a->id)->whereNull('due_at')->whereBetween('administered_at', [$from, $until])->with('administeredBy')->orderBy('administered_at')->get(),
            'first' => $chart['first'], 'allergy' => \App\Utils\ClinicAllergies::summary(optional($a->patient)->patientDetails)]);
    }
}
