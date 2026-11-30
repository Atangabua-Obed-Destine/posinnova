<?php

namespace App\Utils;

use App\Business;
use Illuminate\Http\Request;

/**
 * Each business at its own sub-address: {web name}.{BUSINESS_SUBDOMAINS}, e.g.
 * gents-clinic.pos.innovakickstarter.com. To a phone that is another site, so every
 * business installs as its own app; its sign-in page shows that business and only its
 * staff sign in. Off when BUSINESS_SUBDOMAINS is empty (local installations).
 *
 * A sub-address is only handed out once the server's certificate covers it: the root
 * script that extends the certificate writes the names it covers to
 * storage/app/subdomains_covered.txt. Without that file (a developer's PC, or a real
 * wildcard certificate) every business's sub-address counts as ready.
 */
class BusinessHost
{
    const COVERED = 'app/subdomains_covered.txt';

    /** The base domain ("pos.innovakickstarter.com"), or '' when off. */
    public static function base()
    {
        return strtolower(trim((string) config('constants.business_subdomains', ''), " .\t\n\r"));
    }

    /** The web name in this request's sub-address (null on the main address or when off). */
    public static function slugOf(Request $request)
    {
        $base = self::base();
        if ($base === '') {
            return null;
        }
        $host = strtolower($request->getHost());
        $suffix = '.'.$base;
        if (! str_ends_with($host, $suffix)) {
            return null;
        }
        $sub = substr($host, 0, -strlen($suffix));

        return $sub !== '' && $sub !== 'www' && ! str_contains($sub, '.') ? $sub : null;
    }

    /** The business of this request's sub-address (LoginBusiness's view of it), or null. */
    public static function business(Request $request)
    {
        if ($request->attributes->has('host_business')) {
            return $request->attributes->get('host_business');
        }
        $slug = self::slugOf($request);
        $biz = $slug ? LoginBusiness::bySlug($slug) : null;
        $request->attributes->set('host_business', $biz);

        return $biz;
    }

    /** Is the server's certificate ready for this business's sub-address? */
    public static function covered($slug)
    {
        $file = storage_path(self::COVERED);
        if (! is_file($file)) {
            return true;
        }
        static $names = null;
        if ($names === null) {
            $names = array_filter(array_map('trim', file($file) ?: []));
        }

        return in_array(strtolower($slug.'.'.self::base()), $names, true);
    }

    /** https://{slug}.{base}{path}, or null when sub-addresses are off or not ready for it. */
    public static function url($slug, $path = '/')
    {
        $base = self::base();
        if ($base === '' || ! $slug || ! self::covered($slug)) {
            return null;
        }
        $app = parse_url((string) config('app.url'));
        $scheme = $app['scheme'] ?? 'https';
        $port = isset($app['port']) ? ':'.$app['port'] : '';

        return $scheme.'://'.$slug.'.'.$base.$port.'/'.ltrim($path, '/');
    }

    /** The main address (https://{base}{path}), for a sub-address that sends someone away. */
    public static function mainUrl($path = '/')
    {
        $app = parse_url((string) config('app.url'));
        $scheme = $app['scheme'] ?? 'https';
        $port = isset($app['port']) ? ':'.$app['port'] : '';

        return $scheme.'://'.self::base().$port.'/'.ltrim($path, '/');
    }

    /** Every business's sub-address the certificate should cover (for innova:subdomains). */
    public static function wanted()
    {
        $base = self::base();
        if ($base === '') {
            return [];
        }

        return Business::where('is_active', 1)->whereNotNull('slug')->orderBy('id')->pluck('slug')
            ->filter(fn ($s) => preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $s))
            ->map(fn ($s) => $s.'.'.$base)->values()->all();
    }
}
