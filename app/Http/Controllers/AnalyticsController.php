<?php

namespace App\Http\Controllers;

use App\Analytics\Dashboards\Registry;
use App\Analytics\Period;
use App\BusinessLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * PosInnova dashboards (App\Analytics): the page (filters, presentation mode) and its figures as JSON, worked out at
 * most every 10 minutes for the same dates, branch and person's branches (Refresh works them out again).
 */
class AnalyticsController extends Controller
{
    const CACHE_MINUTES = 10;

    public function index(Request $request)
    {
        $have = Registry::available(auth()->user(), $request->session()->get('user.business_id'));
        if (! $have) {
            abort(403, 'Unauthorized action.');
        }

        return redirect('dashboards/' . array_key_first($have));
    }

    public function show(Request $request, $key)
    {
        $bid = $request->session()->get('user.business_id');
        $have = Registry::available(auth()->user(), $bid);
        if (! isset($have[$key])) {
            abort(403, 'Unauthorized action.');
        }
        $locations = BusinessLocation::forDropdown($bid)->toArray();
        $p = Period::fromRequest($request);

        return view('analytics.show', [
            'key' => $key, 'have' => $have, 'locations' => $locations, 'p' => $p,
            'location_id' => $this->location($request, $locations),
            'tv' => (bool) $request->input('tv'),
        ]);
    }

    public function data(Request $request, $key)
    {
        $user = auth()->user();
        $bid = $request->session()->get('user.business_id');
        $have = Registry::available($user, $bid);
        if (! isset($have[$key])) {
            abort(403, 'Unauthorized action.');
        }
        $locations = BusinessLocation::forDropdown($bid)->toArray();
        $location_id = $this->location($request, $locations);
        $permitted = $user->permitted_locations();
        $p = Period::fromRequest($request);
        $ck = 'pi_dash:' . $key . ':' . $bid . ':' . md5(json_encode([$permitted, $location_id, $p->key(), app()->getLocale(), $user->id]));
        if ($request->input('fresh')) {
            Cache::forget($ck);
        }
        $data = Cache::remember($ck, now()->addMinutes(self::CACHE_MINUTES), function () use ($have, $key, $user, $bid, $location_id, $permitted, $p) {
            $cls = $have[$key];
            $dash = new $cls($user, $bid, $location_id, $permitted);

            return ['period' => $p->toArray(), 'widgets' => $dash->build($p), 'at' => now()->format('H:i')];
        });

        return response()->json($data);
    }

    protected function location(Request $request, array $locations)
    {
        $id = $request->input('location_id');
        if (count($locations) === 1) {
            return (int) array_key_first($locations);
        }

        return ($id !== null && $id !== '' && isset($locations[$id])) ? (int) $id : null;
    }
}
