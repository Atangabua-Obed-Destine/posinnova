<?php

namespace App\Http\Middleware;

use App\Utils\BusinessHost;
use Closure;
use Illuminate\Http\Request;

/**
 * A business's own sub-address ({web name}.{BUSINESS_SUBDOMAINS}) or own domain name: an unknown or
 * switched-off business's sub-address goes to the main address; "Use the general sign-in" asked for there
 * opens the main address's general page. A business with its own domain ready: its sub-address and the
 * www. form of the domain go to the domain. Does nothing when sub-addresses are off.
 */
class HostBusiness
{
    public function handle(Request $request, Closure $next)
    {
        if (BusinessHost::base() === '') {
            return $next($request);
        }
        $sub = BusinessHost::slugOf($request);
        if ($sub === null) {
            // a business's own domain
            if (BusinessHost::customSlugOf($request) !== null && BusinessHost::business($request)) {
                if ($request->query('b') === '-') {
                    return redirect()->away(BusinessHost::mainUrl('login?b=-'));
                }
                $host = strtolower($request->getHost());
                if (str_starts_with($host, 'www.') && $request->isMethod('GET')) {
                    return redirect()->away(BusinessHost::domainUrl(BusinessHost::business($request)['slug'], $request->getRequestUri())
                        ?: $request->getScheme().'://'.substr($host, 4).$request->getRequestUri(), 301);
                }
            }

            return $next($request);
        }
        if (! BusinessHost::business($request)) {
            return redirect()->away(BusinessHost::mainUrl('/'));
        }
        if ($request->query('b') === '-') {
            return redirect()->away(BusinessHost::mainUrl('login?b=-'));
        }
        // its own domain is ready: the sub-address leads there (pages only; a form sent here still works)
        if ($request->isMethod('GET') && ($own = BusinessHost::domainUrl($sub, $request->getRequestUri()))) {
            return redirect()->away($own);
        }

        return $next($request);
    }
}
