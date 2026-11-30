<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use Illuminate\Http\Request;

/**
 * Each business's own staff sign-in page, /b/{slug}: its logo, name, town and
 * phone, in the colours of its type (BusinessTypes). The computer that opened
 * it remembers it (a cookie, a year), so the plain /login (after signing out,
 * when a session expires) shows that business again. On it only that
 * business's staff can sign in; "another business" goes back to the plain page.
 */
class LoginBusiness
{
    const COOKIE = 'pi_login_biz';

    /** The business of the plain /login: the form's hidden field, else the remembered one. ?b=- forgets it. */
    public static function resolve(Request $request)
    {
        // a business's own sub-address: always that business
        if ($host = BusinessHost::business($request)) {
            return $host;
        }
        if ($request->query('b') === '-') {
            self::forget();

            return null;
        }
        $slug = trim((string) $request->input('b', ''));
        if ($slug === '') {
            $slug = trim((string) $request->cookie(self::COOKIE, ''));
        }
        $biz = $slug !== '' ? self::bySlug($slug) : null;
        if (! $biz && $slug !== '' && $request->cookie(self::COOKIE)) {
            self::forget();   // renamed or switched off since
        }

        // nothing remembered here: the installation's default business (DEFAULT_BUSINESS in .env), if it has one
        return $biz ?: self::defaultBusiness();
    }

    /** The business this installation opens by default (DEFAULT_BUSINESS = its web name), or null when none / unknown. */
    public static function defaultBusiness()
    {
        $slug = trim((string) config('constants.default_business', ''));

        return $slug !== '' ? self::bySlug($slug) : null;
    }

    public static function remember($slug)
    {
        cookie()->queue(cookie(self::COOKIE, $slug, 60 * 24 * 365, null, null, null, true, false, 'lax'));
    }

    public static function forget()
    {
        cookie()->queue(cookie()->forget(self::COOKIE));
    }

    /** What the sign-in page shows of a business, or null when the slug is unknown or the business is switched off. */
    public static function bySlug($slug)
    {
        $b = Business::where('slug', (string) $slug)->first();
        if (! $b || ! $b->is_active) {
            return null;
        }
        $type = BusinessTypes::of($b);
        $loc = BusinessLocation::where('business_id', $b->id)->orderBy('id')->first();
        $phone = $loc ? trim((string) $loc->mobile) : '';
        $digits = preg_replace('/\D+/', '', $phone);
        $out = [
            'id' => (int) $b->id,
            'slug' => $b->slug,
            'name' => $b->name,
            'type' => $type,
            'look' => BusinessTypes::look($type),
            'logo' => $b->logo ? asset('uploads/business_logos/'.$b->logo) : null,
            'initials' => PortalClinic::initials($b->name),
            'tagline' => trim((string) $b->login_tagline) ?: null,
            'city' => $loc ? (trim(implode(', ', array_filter([$loc->city, $loc->state]))) ?: null) : null,
            'phone' => $phone !== '' ? $phone : null,
            'tel' => $digits !== '' ? 'tel:'.(str_starts_with($phone, '+') ? '+' : '').$digits : null,
            'portal_url' => null,
            'book_url' => null,
        ];
        // a clinic: its patients' portal and its booking page, when it has them on
        if ($type === 'clinic' && self::hasModule($b, 'hospital')) {
            if (ClinicSettings::get($b->id, 'portal_enabled')) {
                $out['portal_url'] = route('clinic-public.portal', $b->slug);
            }
            if (ClinicSettings::get($b->id, 'public_page_enabled') && ClinicAppointments::enabled($b->id)) {
                $out['book_url'] = route('clinic-public.show', $b->slug);
            }
            $out['tagline'] = $out['tagline'] ?: (ClinicSettings::get($b->id, 'public_tagline') ?: null);
        }

        return $out;
    }

    /** The business's own sign-in address (made the first time it is asked for). */
    public static function link($business_id)
    {
        $b = Business::find($business_id);

        if (! $b) {
            return null;
        }
        $slug = BusinessTypes::ensureSlug($b);

        // its own sub-address when it has one ready, else /b/{slug}
        return BusinessHost::url($slug, 'login') ?: route('business.login', $slug);
    }

    private static function hasModule(Business $b, $module)
    {
        $raw = $b->enabled_modules;
        $mods = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);

        return in_array($module, $mods, true);
    }
}
