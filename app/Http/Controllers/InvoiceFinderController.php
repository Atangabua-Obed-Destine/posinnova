<?php

namespace App\Http\Controllers;

use App\Utils\DocumentFinder;
use Illuminate\Http\Request;

/** PosInnova: "Find an invoice" in the activity bubble (App\Utils\DocumentFinder). */
class InvoiceFinderController extends Controller
{
    public function search(Request $request)
    {
        $user = auth()->user();
        $bid = session('user.business_id');
        if (! DocumentFinder::available($user, $bid)) {
            abort(403, 'Unauthorized action.');
        }
        $kinds = DocumentFinder::kinds($user);
        $kind = in_array($request->input('kind'), $kinds, true) ? $request->input('kind') : ($kinds[0] ?? 'sell');

        return response()->json(['kind' => $kind, 'rows' => DocumentFinder::search($user, $bid, $user->permitted_locations(), (string) $request->input('q', ''), $kind)]);
    }
}
