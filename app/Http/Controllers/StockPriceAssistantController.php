<?php

namespace App\Http\Controllers;

use App\Utils\PriceAssistant;
use App\Utils\StockCheckAssistant;
use Illuminate\Http\Request;

/**
 * PosInnova: "Check stock" (App\Utils\StockCheckAssistant) and "Change a price" (App\Utils\PriceAssistant) in the
 * activity bubble: what each flow needs, finding a product, one product's details, the check and the save.
 * Check stock: everyone who may see products (correcting: stock adjustment or inventory count rights);
 * Change a price: everyone who may edit products.
 */
class StockPriceAssistantController extends Controller
{
    protected function draft(Request $request)
    {
        $d = $request->input('draft');
        if (is_string($d)) {
            $d = json_decode($d, true);
        }

        return is_array($d) ? $d : [];
    }

    protected function stock()
    {
        if (! StockCheckAssistant::available(auth()->user(), session('user.business_id'))) {
            abort(403, 'Unauthorized action.');
        }

        return new StockCheckAssistant();
    }

    protected function price()
    {
        if (! PriceAssistant::available(auth()->user(), session('user.business_id'))) {
            abort(403, 'Unauthorized action.');
        }

        return new PriceAssistant();
    }

    public function stockSetup()
    {
        return response()->json($this->stock()->setup(auth()->user(), session('user.business_id')));
    }

    public function stockProducts(Request $request)
    {
        $a = $this->stock();
        $bid = session('user.business_id');
        if ($request->filled('vid')) {
            $it = $a->item(auth()->user(), $bid, (int) $request->input('vid'));

            return response()->json(['ok' => (bool) $it, 'item' => $it]);
        }

        return response()->json(['rows' => $a->products(auth()->user(), $bid, $request->input('q'), (int) $request->input('location_id'))]);
    }

    public function stockCheck(Request $request)
    {
        $r = $this->stock()->check(auth()->user(), session('user.business_id'), $this->draft($request));
        unset($r['plan']);

        return response()->json($r);
    }

    public function stockCreate(Request $request)
    {
        $a = $this->stock();
        if (! $request->boolean('checked')) {
            return response()->json(['ok' => false, 'errors' => [['step' => 3, 'msg' => __('pstk.e_tick')]], 'warnings' => []]);
        }

        return response()->json($a->create(auth()->user(), session('user.business_id'), $this->draft($request)));
    }

    public function priceSetup()
    {
        return response()->json($this->price()->setup(auth()->user(), session('user.business_id')));
    }

    public function priceProducts(Request $request)
    {
        $a = $this->price();
        $bid = session('user.business_id');
        if ($request->filled('vid')) {
            $it = $a->item(auth()->user(), $bid, (int) $request->input('vid'));

            return response()->json(['ok' => (bool) $it, 'item' => $it]);
        }

        return response()->json(['rows' => $a->products(auth()->user(), $bid, $request->input('q'))]);
    }

    public function priceCheck(Request $request)
    {
        $r = $this->price()->check(auth()->user(), session('user.business_id'), $this->draft($request));
        unset($r['plan']);

        return response()->json($r);
    }

    public function priceCreate(Request $request)
    {
        $a = $this->price();
        if (! $request->boolean('checked')) {
            return response()->json(['ok' => false, 'errors' => [['step' => 3, 'msg' => __('pprc.e_tick')]], 'warnings' => []]);
        }

        return response()->json($a->create(auth()->user(), session('user.business_id'), $this->draft($request)));
    }
}
