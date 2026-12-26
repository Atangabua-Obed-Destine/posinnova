<?php

namespace App\Http\Controllers;

use App\Business;
use App\Utils\StockCheckAssistant;
use App\Utils\StockHealth;
use Illuminate\Http\Request;

/**
 * PosInnova: "Check and fix the stock" (App\Utils\StockHealth). One page for a business, all its places at once, and one
 * for the platform's administrators, all businesses under each other. The pages ask for the check, then send what is to be
 * put right a few products at a time, so that a large shop never waits on one long request. What the page sends only says
 * which product and place: every figure is worked out here again.
 */
class StockHealthController extends Controller
{
    /** How many products one request puts right. */
    const STEP = 20;

    /** How many rows of each kind the page shows. */
    const SHOW = 200;

    private function mine(): int
    {
        abort_unless(auth()->user()->can('report.stock_details'), 403, 'Unauthorized action.');

        return (int) request()->session()->get('user.business_id');
    }

    public function index(Request $request)
    {
        $places = StockHealth::placesOf($this->mine());
        $at = (int) $request->input('location_id');

        return view('stock_health.index', ['business' => null, 'places' => $places, 'base' => url('/reports/check-stock'), 'at' => isset($places[$at]) ? $at : null]);
    }

    /** Where the list of one place was. */
    public function moved(Request $request)
    {
        $at = (int) $request->input('location_id');

        return redirect('/reports/check-stock'.($at ? '?location_id='.$at : ''));
    }

    public function check(Request $request)
    {
        return $this->result($this->mine(), true, (int) $request->input('location_id'));
    }

    public function fix(Request $request)
    {
        $business_id = $this->mine();

        return $this->put($business_id, StockHealth::placesOf($business_id), $request);
    }

    /** What somebody counted on the shelf, for a product only the shelf can settle. */
    public function count(Request $request)
    {
        $business_id = $this->mine();
        $location_id = (int) $request->input('location_id');
        abort_unless(isset(StockHealth::placesOf($business_id)[$location_id]), 404);
        $counted = StockCheckAssistant::num($request->input('counted'));
        if ($counted === null || $counted < 0 || $counted > 99999999) {
            return ['success' => 0, 'msg' => __('pstk.e_counted')];
        }
        $r = StockHealth::counted($business_id, $location_id, (int) $request->input('variation_id'), round($counted, 4), (float) $request->input('seen'), auth()->user());

        return ['success' => $r['ok'] ? 1 : 0, 'msg' => $r['msg']];
    }

    // ------------------------------------------------------------------ the platform's administrators

    public function businesses()
    {
        return view('stock_health.businesses', ['rows' => Business::where('is_active', 1)->orderBy('name')->get(['id', 'name'])]);
    }

    public function business($id)
    {
        $business = Business::findOrFail($id);

        return view('stock_health.index', ['business' => $business, 'places' => StockHealth::placesOf($business->id, false), 'base' => url('/superadmin/stock-check/'.$business->id), 'at' => null]);
    }

    public function businessCheck(Request $request, $id)
    {
        $business_id = (int) Business::findOrFail($id)->id;
        if ($request->boolean('short')) {
            return $this->figures(StockHealth::check($business_id, StockHealth::placesOf($business_id, false)));
        }

        return $this->result($business_id, false, (int) $request->input('location_id'));
    }

    public function businessFix(Request $request, $id)
    {
        $business_id = (int) Business::findOrFail($id)->id;

        return $this->put($business_id, StockHealth::placesOf($business_id, false), $request);
    }

    // ------------------------------------------------------------------ both

    /** How many of each kind, and the products that can be put right ("place:product"). */
    private function figures(array $c): array
    {
        $sure = [];
        foreach (StockHealth::SURE as $need) {
            foreach ($c['rows'][$need] as $r) {
                $sure[] = $r['location_id'].':'.$r['variation_id'];
            }
        }

        return ['products' => $c['products'], 'sure' => $sure, 'count' => count($c['rows']['count']), 'below' => count($c['rows']['below'])];
    }

    private function result(int $business_id, bool $mine, int $location_id): array
    {
        $places = StockHealth::placesOf($business_id, $mine);
        $some = isset($places[$location_id]) ? [$location_id => $places[$location_id]] : $places;
        $c = StockHealth::check($business_id, $some);
        $f = $this->figures($c);

        return $f + ['html' => view('stock_health.result', [
            'rows' => $c['rows'], 'products' => $c['products'], 'sure' => count($f['sure']), 'show' => self::SHOW, 'many_places' => count($places) > 1,
            'may_count' => $mine, 'time' => (new \App\Utils\Util())->format_date(now()->format('Y-m-d H:i:s'), true),
        ])->render()];
    }

    private function put(int $business_id, array $places, Request $request): array
    {
        $out = ['done' => 0, 'counting' => 0, 'none' => 0, 'failed' => 0];
        foreach (array_slice((array) $request->input('items', []), 0, self::STEP) as $item) {
            [$l, $v] = array_map('intval', explode(':', is_string($item) ? $item : '', 2) + [1 => 0]);
            if (isset($places[$l]) && $v > 0) {
                $out[StockHealth::fix($business_id, $l, $v)]++;
            }
        }

        return $out;
    }
}
