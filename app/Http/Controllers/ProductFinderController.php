<?php

namespace App\Http\Controllers;

use App\Utils\ProductFinder;
use Illuminate\Http\Request;

/** PosInnova: "Find a product" in the activity bubble (App\Utils\ProductFinder). */
class ProductFinderController extends Controller
{
    public function search(Request $request)
    {
        $user = auth()->user();
        $bid = session('user.business_id');
        if (! ProductFinder::available($user, $bid)) {
            abort(403, 'Unauthorized action.');
        }

        // one more than shown, to say when there are more than these
        $rows = ProductFinder::search($user, $bid, $user->permitted_locations(), (string) $request->input('q', ''), 16);

        return response()->json(['rows' => array_slice($rows, 0, 15), 'more' => count($rows) > 15]);
    }
}
