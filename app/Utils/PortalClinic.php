<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use Illuminate\Http\Request;

/**
 * Each clinic's own patient portal. The portal itself is shared (/portal), so
 * the clinic comes from its own link (/c/{slug}/portal, or ?c={slug}) and is
 * remembered on the patient's phone (a cookie, a year), so the login page
 * shows that clinic's logo, name and phone, and only its patients sign in
 * there. Without one, the page is a neutral "Patient portal".
 */
class PortalClinic
{
    const COOKIE = 'pi_portal_clinic';

    /** The clinic of this request: ?c=, else the remembered one. Remembers a ?c= it finds. */
    public static function resolve(Request $request)
    {
        $slug = trim((string) $request->input('c', ''));   // the link (?c=), or the sign-in form's hidden field
        $from_link = $slug !== '';
        if (! $from_link) {
            $slug = trim((string) $request->cookie(self::COOKIE, ''));
        }
        $clinic = $slug !== '' ? self::bySlug($slug) : null;
        if ($from_link && $clinic) {
            cookie()->queue(cookie(self::COOKIE, $clinic['slug'], 60 * 24 * 365, null, null, null, true, false, 'lax'));
        }

        return $clinic;
    }

    /** What the login page shows of a clinic, or null when the slug is not a clinic. */
    public static function bySlug($slug)
    {
        $b = Business::where('slug', $slug)->first();
        if (! $b) {
            return null;
        }
        $raw = $b->enabled_modules;
        $mods = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        if (! in_array('hospital', $mods, true)) {
            return null;
        }
        $loc = BusinessLocation::where('business_id', $b->id)->orderBy('id')->first();
        $phone = $loc ? trim((string) $loc->mobile) : '';
        $tel = $phone !== '' ? ClinicWhatsApp::waNumber($b->id, $phone) : null;
        $public = ClinicSettings::get($b->id, 'public_page_enabled') && ClinicAppointments::enabled($b->id);

        return [
            'id' => (int) $b->id,
            'slug' => $b->slug,
            'name' => $b->name,
            'logo' => $b->logo ? asset('uploads/business_logos/'.$b->logo) : null,
            'initials' => self::initials($b->name),
            'tagline' => ClinicSettings::get($b->id, 'public_tagline') ?: null,
            'city' => $loc ? trim(implode(', ', array_filter([$loc->city, $loc->state]))) : null,
            'phone' => $phone !== '' ? $phone : null,
            'tel' => $tel ? 'tel:+'.$tel : null,
            'book_url' => $public ? route('clinic-public.show', $b->slug) : null,
            'prefix' => $b->hospital_file_prefix ?: 'PMI',
            'portal_on' => (bool) ClinicSettings::get($b->id, 'portal_enabled'),
        ];
    }

    /** This clinic's own portal address (for staff to share), or null without a slug: the short one, /p/{slug}. */
    public static function link($business_id)
    {
        $slug = Business::where('id', $business_id)->value('slug');

        return $slug ? self::shortUrl($slug) : null;
    }

    /**
     * The short portal address, /p/{slug}, always on the main address (the portal lives there,
     * also when the page asking is on a business's own sub-address); on the clinic's own domain name, there.
     */
    public static function shortUrl($slug)
    {
        if (! app()->runningInConsole() && BusinessHost::customSlugOf(request()) === $slug) {
            return url('p/'.$slug);
        }

        return BusinessHost::base() !== '' ? BusinessHost::mainUrl('p/'.$slug) : url('p/'.$slug);
    }

    /** "GENT'S Doctor's PLAZA" -> "GD" (when the clinic has no logo). */
    public static function initials($name)
    {
        $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', (string) $name), fn ($w) => mb_strlen($w) > 1));
        $out = '';
        foreach (array_slice($words, 0, 2) as $w) {
            $out .= mb_strtoupper(mb_substr($w, 0, 1));
        }

        return $out ?: '+';
    }
}
