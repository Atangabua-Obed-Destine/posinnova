<?php

namespace App\Http\Controllers;

use App\Utils\ExpenseAssistant;
use Illuminate\Http\Request;

/**
 * PosInnova: "Record an expense" in the activity bubble (App\Utils\ExpenseAssistant): what the flow needs (the
 * business's categories, ready-made ones, ways of paying), the check and the save. Everyone allowed to add expenses.
 */
class ExpenseAssistantController extends Controller
{
    protected function guard()
    {
        if (! ExpenseAssistant::available(auth()->user(), session('user.business_id'))) {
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

        return response()->json((new ExpenseAssistant())->setup(auth()->user(), session('user.business_id')));
    }

    public function check(Request $request)
    {
        $this->guard();
        $r = (new ExpenseAssistant())->check(auth()->user(), session('user.business_id'), $this->draft($request));
        unset($r['plan']);

        return response()->json($r);
    }

    public function create(Request $request)
    {
        $this->guard();
        if (! $request->boolean('checked')) {
            return response()->json(['ok' => false, 'errors' => [['step' => 3, 'msg' => __('pexp.e_tick')]], 'warnings' => []]);
        }

        return response()->json((new ExpenseAssistant())->create(auth()->user(), session('user.business_id'), $this->draft($request)));
    }
}
