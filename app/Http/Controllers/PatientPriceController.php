<?php

namespace App\Http\Controllers;

use App\Utils\PatientPrice;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Prices changed for a patient" (App\Utils\PatientPrice). The manager sees every procedure, lab test and
 * scan billed at another price than the clinic's, with who and why, and marks them seen. A doctor who may change
 * prices sees his own.
 */
class PatientPriceController extends Controller
{
    private function access(): array
    {
        $bid = (int) session('user.business_id');
        if (! PatientPrice::available()) {
            abort(404);
        }
        if (PatientPrice::canReview()) {
            return [$bid, true];
        }
        if (PatientPrice::canSet()) {
            return [$bid, false];
        }
        abort(403, 'Unauthorized action.');
    }

    public function index(Request $request)
    {
        [$bid, $all] = $this->access();
        try {
            $from = Carbon::parse($request->input('from', now()->startOfMonth()->toDateString()))->toDateString();
            $to = Carbon::parse($request->input('to', now()->toDateString()))->toDateString();
        } catch (\Exception $e) {
            [$from, $to] = [now()->startOfMonth()->toDateString(), now()->toDateString()];
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $kind = in_array($request->input('kind'), PatientPrice::KINDS, true) ? $request->input('kind') : null;
        $by = $all ? ((int) $request->input('by') ?: null) : null;
        $unseen = $all && (bool) $request->input('unseen');
        // "only not yet seen" from the bubble: whatever the dates
        if ($unseen && ! $request->has('from')) {
            $from = (string) (DB::table('patient_price_changes')->where('business_id', $bid)->whereNull('seen_at')->min('created_at') ?: $from);
            $from = substr($from, 0, 10);
        }
        $d = PatientPrice::list($bid, $from, $to, $kind, $by, $unseen, $all ? null : (int) auth()->id());
        $people = $all ? DB::table('patient_price_changes as c')->join('users as u', 'u.id', '=', 'c.changed_by')->where('c.business_id', $bid)
            ->groupBy('u.id', 'u.surname', 'u.first_name', 'u.last_name')->orderBy('u.first_name')
            ->get(['u.id', DB::raw("TRIM(CONCAT(COALESCE(u.surname,''),' ',COALESCE(u.first_name,''),' ',COALESCE(u.last_name,''))) as name")]) : collect();

        return view('clinic.patient_prices.index', compact('d', 'from', 'to', 'kind', 'by', 'unseen', 'all', 'people'));
    }

    public function seen(Request $request)
    {
        [$bid, $all] = $this->access();
        if (! $all) {
            abort(403, 'Unauthorized action.');
        }
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        $n = $ids ? PatientPrice::markSeen($bid, $ids, (int) auth()->id()) : 0;

        return redirect()->back()->with('status', ['success' => true, 'msg' => trans_choice('pprice.marked', max($n, 1), ['n' => $n])]);
    }
}
