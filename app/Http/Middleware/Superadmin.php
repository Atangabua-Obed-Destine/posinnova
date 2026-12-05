<?php

namespace App\Http\Middleware;

use Closure;

class Superadmin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $administrator_list = config('constants.administrator_usernames');

        // PosInnova: a user with no username never matches an empty entry of the list (e.g. a trailing comma)
        $username = ! empty($request->user()) ? strtolower(trim((string) $request->user()->username)) : '';
        if ($username !== '' && in_array($username, array_map('trim', explode(',', strtolower((string) $administrator_list))), true)) {
            return $next($request);
        } else {
            abort(403, 'Unauthorized action.');
        }
    }
}
