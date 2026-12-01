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

    /** The business of this request's sub-address or own domain (LoginBusiness's view of it), or null. */
    public static function business(Request $request)
    {
        if ($request->attributes->has('host_business')) {
            return $request->attributes->get('host_business');
        }
        $slug = self::slugOf($request) ?: self::customSlugOf($request);
        $biz = $slug ? LoginBusiness::bySlug($slug) : null;
        $request->attributes->set('host_business', $biz);

        return $biz;
    }

    // ------------------------------------------------------------------ a business's own domain name

    const DOMAINS_COVERED = 'app/domains_covered.txt';

    const DOMAINS_STATE = 'app/domains_state.txt';

    /** Is this request's host the platform's own (main address, a sub-address, or none configured)? */
    private static function platformHost($host)
    {
        $base = self::base();

        return $base === '' || $host === $base || str_ends_with($host, '.'.$base);
    }

    /** The web name of the business whose own domain this request came to (or its www. form), else null. */
    public static function customSlugOf(Request $request)
    {
        $host = strtolower($request->getHost());
        if (self::platformHost($host)) {
            return null;
        }
        if ($request->attributes->has('host_custom_slug')) {
            return $request->attributes->get('host_custom_slug');
        }
        $bare = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        try {
            $b = Business::whereIn('custom_domain', array_unique([$host, $bare]))->where('is_active', 1)->first(['slug', 'custom_domain']);
        } catch (\Throwable $e) {
            return null;   // before the migration
        }
        $slug = $b && $b->slug ? $b->slug : null;
        $request->attributes->set('host_custom_slug', $slug);

        return $slug;
    }

    /**
     * Did this request come to a business's own domain (not the platform's addresses)? Only reads the domain:
     * safe to call while the business itself is being looked up (LoginBusiness::bySlug -> PortalClinic::shortUrl).
     */
    public static function onCustomDomain(Request $request)
    {
        return self::customSlugOf($request) !== null;
    }

    /** The own domain set for a business (by web name), or null. */
    public static function domainOf($slug)
    {
        if (! $slug || self::base() === '') {
            return null;
        }
        if (! array_key_exists($slug, self::$domains)) {
            try {
                self::$domains[$slug] = Business::where('slug', $slug)->value('custom_domain') ?: null;
            } catch (\Throwable $e) {
                self::$domains[$slug] = null;
            }
        }

        return self::$domains[$slug];
    }

    /** Forget the domains read so far (after the superadmin changes one). */
    public static function forgetDomains()
    {
        self::$domains = [];
    }

    private static $domains = [];

    /** Is the server's certificate ready for this domain (storage/app/domains_covered.txt; no file = ready)? */
    public static function domainCovered($domain)
    {
        $file = storage_path(self::DOMAINS_COVERED);
        if (! is_file($file)) {
            return true;
        }

        return in_array(strtolower($domain), array_filter(array_map('trim', file($file) ?: [])), true);
    }

    /** https://{own domain}{path} when the business has its own domain and it is ready, else null. */
    public static function domainUrl($slug, $path = '/')
    {
        $d = self::domainOf($slug);
        if (! $d || ! self::domainCovered($d)) {
            return null;
        }
        $app = parse_url((string) config('app.url'));
        $scheme = $app['scheme'] ?? 'https';
        // a developer's PC (*.localhost test names) keeps the app's port
        $port = isset($app['port']) && str_ends_with($d, '.localhost') ? ':'.$app['port'] : '';

        return $scheme.'://'.$d.$port.'/'.ltrim($path, '/');
    }

    /**
     * "Pharmacie-Espoir.com/", "https://www.pharmacieespoir.com" -> "pharmacieespoir.com" (the www. form
     * follows by itself). Returns [domain, null] or [null, error key in lang/domains.php].
     */
    public static function normalizeDomain($input)
    {
        $d = strtolower(trim((string) $input));
        $d = preg_replace('#^[a-z]+://#', '', $d);
        $d = preg_replace('#[/?\#].*$#', '', $d);
        $d = preg_replace('#:\d+$#', '', $d);
        $d = rtrim($d, '.');
        if (str_starts_with($d, 'www.')) {
            $d = substr($d, 4);
        }
        if ($d === '') {
            return [null, null];
        }
        if (strlen($d) > 190 || filter_var($d, FILTER_VALIDATE_IP)
            || ! preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $d)) {
            return [null, 'err_invalid'];
        }
        $base = self::base();
        $app = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if (($base !== '' && ($d === $base || str_ends_with($d, '.'.$base))) || ($app !== '' && $d === $app)) {
            return [null, 'err_ours'];
        }
        if ((str_ends_with($d, '.localhost') || $d === 'localhost') && ! app()->environment('local', 'testing')) {
            return [null, 'err_invalid'];
        }

        return [$d, null];
    }

    /** The names a domain is served under: itself, and www. for a bare domain (pharmacieespoir.com, espoir.co.cm). */
    public static function namesFor($domain)
    {
        $labels = explode('.', $domain);
        $n = count($labels);
        $bare = $n === 2 || ($n === 3 && strlen($labels[2]) === 2 && in_array($labels[1], ['co', 'com', 'net', 'org', 'gov', 'edu', 'ac'], true));

        return $bare ? [$domain, 'www.'.$domain] : [$domain];
    }

    /** Every business's own domain, one line each "domain [www.domain]" (for innova:domains / the server script). */
    public static function wantedDomains()
    {
        if (self::base() === '') {
            return [];
        }

        return Business::where('is_active', 1)->whereNotNull('custom_domain')->where('custom_domain', '!=', '')->orderBy('id')
            ->pluck('custom_domain')->map(fn ($d) => implode(' ', self::namesFor($d)))->values()->all();
    }

    /** What the server script last found for each domain: [domain => [state, note, time]] (live, dns, failed). */
    public static function domainStates()
    {
        $file = storage_path(self::DOMAINS_STATE);
        $out = [];
        foreach (is_file($file) ? (file($file) ?: []) : [] as $line) {
            $p = explode("\t", rtrim($line, "\r\n"), 4);
            if (count($p) >= 3) {
                $out[$p[0]] = ['state' => $p[1], 'time' => $p[2], 'note' => $p[3] ?? ''];
            }
        }

        return $out;
    }

    /** The server's public IP address (what a domain's DNS must point to). */
    public static function serverIp()
    {
        $ip = trim((string) config('constants.server_ip', ''));
        if ($ip === '' && str_ends_with(self::base(), 'localhost')) {
            return '127.0.0.1';   // a developer's PC
        }
        if ($ip === '' && self::base() !== '') {
            $r = @gethostbyname(self::base());
            $ip = filter_var($r, FILTER_VALIDATE_IP) ? $r : '';
        }

        return $ip;
    }

    /** Where a name points now (IPv4 addresses), [] when it does not resolve. */
    public static function resolve($name)
    {
        if (str_ends_with($name, '.localhost')) {
            return ['127.0.0.1'];
        }
        $ips = @gethostbynamel($name.'.');

        return $ips ?: [];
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

    /**
     * The business's own address: its own domain when it has one ready, else https://{slug}.{base}{path};
     * null when sub-addresses are off or not ready for it.
     */
    public static function url($slug, $path = '/')
    {
        if ($own = self::domainUrl($slug, $path)) {
            return $own;
        }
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
