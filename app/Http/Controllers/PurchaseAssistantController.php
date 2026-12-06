<?php

namespace App\Http\Controllers;

use App\Utils\PurchaseAssistant;
use Illuminate\Http\Request;

/**
 * PosInnova: "Record a purchase" in the activity bubble (App\Utils\PurchaseAssistant): what the flow needs,
 * suppliers and products to pick, the AI reading a description and answering a step's question, the check
 * (problems, warnings and the summary to tick) and the save itself. Everyone allowed to add purchases.
 */
class PurchaseAssistantController extends Controller
{
    protected function guard()
    {
        if (! PurchaseAssistant::available(auth()->user(), session('user.business_id'))) {
            abort(403, 'Unauthorized action.');
        }
    }

    protected function draft(Request $request)
    {
        $d = $request->input('draft');
        if (is_string($d)) {
            $d = json_decode($d, true);
        }

        return is_array($d) ? $d : [];
    }

    public function setup()
    {
        $this->guard();

        return response()->json((new PurchaseAssistant())->setup(auth()->user(), session('user.business_id')));
    }

    public function suppliers(Request $request)
    {
        $this->guard();

        return response()->json(['rows' => (new PurchaseAssistant())->suppliers(auth()->user(), session('user.business_id'), $request->input('q'))]);
    }

    public function products(Request $request)
    {
        $this->guard();
        $pa = new PurchaseAssistant();
        $bid = session('user.business_id');
        if ($request->filled('vids')) {
            return response()->json(['rows' => $pa->items($bid, array_slice((array) $request->input('vids'), 0, PurchaseAssistant::MAX_LINES), (int) $request->input('location_id'))]);
        }

        return response()->json(['rows' => $pa->products(auth()->user(), $bid, $request->input('q'), (int) $request->input('location_id'))]);
    }

    public function read(Request $request)
    {
        $this->guard();
        $pa = new PurchaseAssistant();
        $bid = session('user.business_id');
        $r = $pa->read(auth()->user(), $bid, $request->input('text'), $pa->setup(auth()->user(), $bid));
        if (! $r['ok']) {
            $r['message'] = __('ai.err_' . ($r['error'] ?? 'busy'));
        }

        return response()->json($r);
    }

    public function ask(Request $request)
    {
        $this->guard();
        $r = (new PurchaseAssistant())->answer(auth()->user(), session('user.business_id'), $request->input('question'), (int) $request->input('step'), $this->draft($request));
        if (! $r['ok']) {
            $r['message'] = __('ai.err_' . ($r['error'] ?? 'busy'));
        }

        return response()->json($r);
    }

    public function check(Request $request)
    {
        $this->guard();
        $r = (new PurchaseAssistant())->check(auth()->user(), session('user.business_id'), $this->draft($request));
        unset($r['plan']);

        return response()->json($r);
    }

    public function create(Request $request)
    {
        $this->guard();
        if (! $request->boolean('checked')) {
            return response()->json(['ok' => false, 'errors' => [['step' => 5, 'msg' => __('pbuy.e_tick')]], 'warnings' => []]);
        }

        return response()->json((new PurchaseAssistant())->create(auth()->user(), session('user.business_id'), $this->draft($request),
            $request->input('unusual_ack'), $request->input('unusual_reason')));
    }
}
