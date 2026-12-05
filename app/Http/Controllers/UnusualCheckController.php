<?php

namespace App\Http\Controllers;

use App\Utils\MoneyChecks;
use App\Utils\Unusual;
use Illuminate\Http\Request;

/**
 * PosInnova (safety step 3): the page asks "does this look unusual?" before sending a form (PosConfirm.check in
 * public/js/record-confirm.js). The answer is the warnings and their token; nothing is saved. The action itself
 * works the warnings out again and refuses until they were acknowledged.
 */
class UnusualCheckController extends Controller
{
    public function check(Request $request, string $area)
    {
        if (! MoneyChecks::allowed($area)) {
            abort(403, 'Unauthorized action.');
        }

        return response()->json(Unusual::payload(MoneyChecks::for($area, $request, (int) $request->session()->get('user.business_id'))));
    }
}
