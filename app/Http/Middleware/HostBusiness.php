<?php

namespace App\Http\Middleware;

use App\Utils\BusinessHost;
use Closure;
use Illuminate\Http\Request;

/**
 * A business's own sub-address ({web name}.{BUSINESS_SUBDOMAINS}): an unknown or switched-off
 * business's sub-address goes to the main address; "Use the general sign-in" asked for on a
 * sub-address opens the main address's general page. Does nothing when sub-addresses are off.
 */
class HostBusiness
{
    public function handle(Request $request, Closure $next)
    {
        if (BusinessHost::base() === '' || BusinessHost::slugOf($request) === null) {
            return $next($request);
        }
        if (! BusinessHost::business($request)) {
            return redirect()->away(BusinessHost::mainUrl('/'));
        }
        if ($request->query('b') === '-') {
            return redirect()->away(BusinessHost::mainUrl('login?b=-'));
        }

        return $next($request);
    }
}
