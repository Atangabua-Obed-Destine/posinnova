<?php

namespace App\Http\Middleware;

use App\Utils\QuietSessionHandler;
use Closure;
use Illuminate\Http\Request;

/**
 * PosInnova: a background read (the bubble asking for news, the bell, a search list, a table) leaves the waiting
 * messages alone.
 *
 * When a form is refused, the reason and what was typed wait in the session for the next page. Any request served in
 * between used them up: the person saw an empty form and no reason. And a background read that began before the form
 * was sent saved its older copy of the session over the new one when it ended.
 *
 * So a background GET that changed nothing in the session does not save its own copy: what is stored is written back
 * as it is (the sign-in stays alive as before). One that did change something saves it, keeping the waiting messages.
 */
class QuietBackgroundReads
{
    protected const FOLLOWED = '_pi_followed';

    public function handle(Request $request, Closure $next)
    {
        if (! ($request->ajax() || $request->wantsJson()) || ! $request->hasSession() || $request->session()->handlerNeedsRequest()) {
            return $next($request);
        }
        $store = $request->session();
        if (! $request->isMethod('GET')) {
            $response = $next($request);
            // sent in the background and answered by "go to this page": the browser opens it in the background too,
            // so its messages end there, as always (what was typed must not come back in another form later)
            if ($response->isRedirection()) {
                $store->flash(self::FOLLOWED, 1);
            }

            return $response;
        }
        if ($store->has(self::FOLLOWED)) {
            return $next($request);
        }
        $id = $store->getId();
        $stored = $store->getHandler()->read($id);
        $before = $this->mark($store);
        $waiting = (array) $store->get('_flash.old', []);

        $response = $next($request);

        if ($stored && $store->getId() === $id && $store->isStarted() && $this->mark($store) === $before) {
            $store->setHandler(new QuietSessionHandler($store->getHandler()));
        } elseif ($waiting && $store->getId() === $id) {
            $store->keep(array_values(array_filter($waiting, fn ($k) => $store->has($k))));
        }

        return $response;
    }

    /** What the session holds, without the bookkeeping of the waiting messages. */
    protected function mark($store): string
    {
        $all = $store->all();
        $flash = $all['_flash'] ?? [];
        unset($all['_flash']);
        ksort($all);

        return md5(serialize([$all, $flash['new'] ?? []]));
    }
}
