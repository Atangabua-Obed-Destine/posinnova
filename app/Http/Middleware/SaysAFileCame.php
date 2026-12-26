<?php

namespace App\Http\Middleware;

use Closure;

/**
 * PosInnova: a page asked for that turns out to be a file (an export, a PDF) leaves the person on the page they were on, and
 * nothing tells that page so. A short-lived cookie does, sent with the file itself: the loading screen
 * (layouts/partials/page_wait.blade.php) sees it and goes. Asked just before the headers leave, so it also knows the files
 * written directly by a PDF or Excel library.
 */
class SaysAFileCame
{
    public const COOKIE = 'pi_file';

    public function handle($request, Closure $next)
    {
        if (! $request->ajax() && str_contains((string) $request->header('Accept'), 'text/html')) {
            header_register_callback(function () {
                if (self::isFile(headers_list(), (int) http_response_code())) {
                    header('Set-Cookie: '.self::COOKIE.'=1; Path=/; Max-Age=60; SameSite=Lax', false);
                }
            });
        }

        return $next($request);
    }

    /** Would a browser save this, or show it as something else than a page? */
    public static function isFile(array $headers, int $status = 200): bool
    {
        if ($status >= 300 && $status < 400) {
            return false;
        }
        foreach ($headers as $h) {
            if (preg_match('/^content-disposition:\s*attachment/i', $h)) {
                return true;
            }
            if (preg_match('/^content-type:\s*([^;\s]+)/i', $h, $m)) {
                $type = strtolower($m[1]);
            }
        }

        return isset($type) && ! in_array($type, ['text/html', 'application/xhtml+xml', 'application/json', 'text/plain'], true);
    }
}
