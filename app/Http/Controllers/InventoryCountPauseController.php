<?php

namespace App\Http\Controllers;

use App\User;
use App\Utils\InventoryCountPause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * PosInnova: the till and the notice on every page, while an inventory count is going on (App\Utils\InventoryCountPause).
 */
class InventoryCountPauseController extends Controller
{
    private function location(Request $request): int
    {
        $loc = (int) $request->input('location_id');
        $ok = $loc && DB::table('business_locations')->where('id', $loc)->where('business_id', $request->session()->get('user.business_id'))->exists();
        $permitted = auth()->user()->permitted_locations();
        if (! $ok || ($permitted !== 'all' && ! in_array($loc, $permitted))) {
            abort(403, __('inventory_count.e_location'));
        }

        return $loc;
    }

    /** What is being counted at a branch now, what is paused, what a manager allowed. */
    public function watch(Request $request)
    {
        $loc = $this->location($request);

        return response()->json(InventoryCountPause::watch((int) $request->session()->get('user.business_id'), $loc)
            + ['can_allow' => InventoryCountPause::canAllow(auth()->user()), 'minutes' => InventoryCountPause::ALLOW_MINUTES]);
    }

    /** Products held back at a branch, found by name or code (the notice's "allow a product"). */
    public function paused(Request $request)
    {
        $loc = $this->location($request);
        $sessions = InventoryCountPause::pausedSessions($loc);
        if (! $sessions) {
            return response()->json(['results' => []]);
        }
        $term = trim((string) $request->input('q', ''));
        $rows = DB::table('inventory_count_session_lines as l')->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->whereIn('l.session_id', $sessions)->whereNull('l.counted_qty')
            ->when($term !== '', fn ($q) => $q->where(fn ($x) => $x->where('p.name', 'like', "%$term%")->orWhere('v.sub_sku', 'like', "%$term%")))
            ->groupBy('v.id', 'p.name', 'p.type', 'v.name', 'v.sub_sku')->orderBy('p.name')->limit(20)
            ->get(['v.id', 'p.name', 'p.type', 'v.name as vname', 'v.sub_sku']);

        return response()->json(['results' => $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'text' => $r->name.($r->type === 'variable' ? ' - '.$r->vname : '').' ['.$r->sub_sku.']',
        ])->values()]);
    }

    /**
     * A manager lets one paused product leave the branch for a few minutes. The manager is the user signed in when
     * they may approve counts; otherwise one types their username and password at this screen (a cashier's till).
     */
    public function allow(Request $request)
    {
        $loc = $this->location($request);
        $request->validate(['variation_id' => 'required|integer', 'username' => 'nullable|string|max:191', 'password' => 'nullable|string|max:191']);
        $business_id = (int) $request->session()->get('user.business_id');
        $me = auth()->user();
        $manager = InventoryCountPause::canAllow($me) ? $me : null;
        if (! $manager) {
            $u = trim((string) $request->input('username'));
            if ($u === '' || (string) $request->input('password') === '') {
                return response()->json(['success' => 0, 'need_manager' => 1, 'msg' => __('inventory_count.pause_need_manager')], 422);
            }
            $cand = User::where('business_id', $business_id)->where('username', $u)->where('status', 'active')->first();
            if (! $cand || ! Hash::check((string) $request->input('password'), $cand->password)) {
                return response()->json(['success' => 0, 'need_manager' => 1, 'msg' => __('inventory_count.pause_bad_manager')], 422);
            }
            if (! InventoryCountPause::canAllow($cand)) {
                return response()->json(['success' => 0, 'need_manager' => 1, 'msg' => __('inventory_count.pause_not_manager')], 422);
            }
            $manager = $cand;
        }
        $done = InventoryCountPause::allow($business_id, $loc, (int) $request->input('variation_id'), $manager, $me);
        if (! $done) {
            return response()->json(['success' => 1, 'msg' => __('inventory_count.pause_not_paused')]);
        }
        try {
            activity()->performedOn(\App\InventoryCountSession::find($done['session_id']))->causedBy($manager)
                ->withProperties(['variation_id' => (int) $request->input('variation_id'), 'location_id' => $loc, 'requested_by' => $me->id, 'until' => $done['until']])
                ->log('inventory_count_pause_allowed');
        } catch (\Throwable $e) {
            \Log::warning('Count pause allowance not logged: '.$e->getMessage());
        }

        return response()->json(['success' => 1, 'until' => $done['until'],
            'msg' => __('inventory_count.pause_allowed', ['until' => $done['until'], 'manager' => trim($manager->first_name.' '.$manager->surname)])]);
    }
}
