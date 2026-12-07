<?php

namespace App\Http\Controllers;

use App\Utils\CustomerPaymentAssistant;
use Illuminate\Http\Request;

/**
 * PosInnova: "Receive a payment" in the activity bubble (App\Utils\CustomerPaymentAssistant): what the flow
 * needs, the customers who owe, one customer's invoices, the check (problems, warnings, the split and the
 * summary to tick) and the save. Everyone allowed to take payments on sales.
 */
class CustomerPaymentAssistantController extends Controller
{
    /** The side: customers paying (CustomerPaymentAssistant) or paying suppliers (SupplierPaymentAssistant, its own controller). */
    protected $cls = CustomerPaymentAssistant::class;

    protected function assistant()
    {
        return new $this->cls();
    }

    protected function guard()
    {
        if (! ($this->cls)::available(auth()->user(), session('user.business_id'))) {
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

        return response()->json(($this->assistant())->setup(auth()->user(), session('user.business_id')));
    }

    public function customers(Request $request)
    {
        $this->guard();
        $a = $this->assistant();
        $bid = session('user.business_id');
        if ($request->filled('id')) {
            $c = $a->customer(auth()->user(), $bid, (int) $request->input('id'));

            return response()->json(['ok' => (bool) $c, 'customer' => $c]);
        }

        return response()->json(['rows' => $a->customers(auth()->user(), $bid, $request->input('q'))]);
    }

    public function check(Request $request)
    {
        $this->guard();
        $r = ($this->assistant())->check(auth()->user(), session('user.business_id'), $this->draft($request));
        unset($r['plan']);

        return response()->json($r);
    }

    public function create(Request $request)
    {
        $this->guard();
        if (! $request->boolean('checked')) {
            return response()->json(['ok' => false, 'errors' => [['step' => 3, 'msg' => __(($this->cls)::LANG . '.e_tick')]], 'warnings' => []]);
        }

        return response()->json(($this->assistant())->create(auth()->user(), session('user.business_id'), $this->draft($request)));
    }
}
