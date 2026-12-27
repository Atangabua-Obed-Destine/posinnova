<?php

namespace App\Utils;

use App\Business;
use App\HallBooking;
use App\HotelSitePhoto;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * PosInnova halls: asked for online, at /hall/book/{slug}, by anybody, for a hotel or a house that has only halls.
 *
 * It shows the halls on the website, their prices and whether they are free on a date, never who has them. What is sent
 * is a "request": it keeps nothing, the house answers it. The visitor follows it on the booking's own page.
 */
class HallWeb
{
    const DAYS_AHEAD = 730;

    public static function halls($business_id)
    {
        return Halls::halls($business_id)->filter(fn ($h) => $h->on_site && $h->from() !== null)->values();
    }

    /** Open to everybody? */
    public static function available($business): bool
    {
        return $business && $business->is_active && $business->slug && Halls::enabled($business->id) && Halls::settings($business->id)['web'] && self::halls($business->id)->isNotEmpty();
    }

    /** Its address, on the house's own domain name when that works. */
    public static function url($business): string
    {
        $domain = $business->custom_domain ?? null;
        $path = '/hall/book/'.$business->slug;

        return $domain && BusinessHost::domainCovered($domain) ? 'https://'.$domain.$path : (BusinessHost::base() !== '' ? BusinessHost::mainUrl($path) : url($path));
    }

    /** hall id => its photos */
    public static function photos($business_id)
    {
        return HotelSitePhoto::where('business_id', $business_id)->where('section', 'hall')->orderBy('sort')->orderBy('id')->get()->groupBy('hall_id');
    }

    private static function windows($business_id, array $in): array
    {
        $w = Halls::windows($business_id, $in['date'] ?? '', $in['slot'] ?? '', $in['days'] ?? 1, $in['from'] ?? null, $in['to'] ?? null);
        if ($w[0][0]->lt(now())) {
            throw new HallException(__('halls.e_past'));
        }
        if ($w[0][0]->gt(now()->addDays(self::DAYS_AHEAD))) {
            throw new HallException(__('halls.w_far'));
        }

        return $w;
    }

    /** Each hall for that date: free or not, its price. */
    public static function free($business_id, array $in): array
    {
        $w = self::windows($business_id, $in);
        $out = [];
        foreach (self::halls($business_id) as $h) {
            $p = Halls::price($h, $in['slot'], $w);
            $out[$h->id] = ['price' => $p === null ? null : HotelSite::money($business_id, $p), 'free' => $p !== null && Halls::clashes($h, $w)->isEmpty()];
        }

        return $out;
    }

    public static function ask($business, array $in): HallBooking
    {
        $bid = $business->id;
        $w = self::windows($bid, $in);
        $hall = self::halls($bid)->firstWhere('id', (int) ($in['hall_id'] ?? 0));
        if (! $hall) {
            throw new HallException(__('halls.e_hall'));
        }
        if (Halls::price($hall, $in['slot'], $w) === null) {
            throw new HallException(__('halls.w_not_this', ['hall' => $hall->name]));
        }
        $guests = max(0, (int) ($in['guests'] ?? 0));
        if ($hall->capacity && $guests > $hall->capacity) {
            throw new HallException(__('halls.w_guests', ['hall' => $hall->name, 'n' => $hall->capacity]));
        }
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($in['name'] ?? ''))));
        if (mb_strlen($name) < 3) {
            throw new HallException(__('halls.w_name'));
        }
        $wa = ClinicWhatsApp::waNumber($bid, (string) ($in['phone'] ?? '')) ?: '';
        if (strlen($wa) === 9 && preg_match('/^[26]/', $wa)) {
            $wa = '237'.$wa; // a Cameroonian number written without its country
        }
        if (strlen($wa) < 9 || strlen($wa) > 15) {
            throw new HallException(__('halls.w_phone'));
        }
        $open = HallBooking::where('business_id', $bid)->where('source', 'website')->where('status', 'request')->where('phone', '+'.$wa);
        if ($same = (clone $open)->where('hall_id', $hall->id)->where('starts_at', $w[0][0])->where('created_at', '>', now()->subMinutes(10))->first()) {
            return $same; // sent twice
        }
        if ($open->where('ends_at', '>', now())->count() >= 3) {
            throw new HallException(__('halls.w_many'));
        }
        if (Halls::clashes($hall, $w)->isNotEmpty()) { // never says by whom
            throw new HallException(__('halls.w_taken', ['hall' => $hall->name]));
        }
        $known = HotelWhatsApp::contactsByNumber($bid, $wa)->first();
        $b = Halls::create($bid, [
            'hall_id' => $hall->id, 'date' => $in['date'], 'slot' => $in['slot'], 'days' => $in['days'] ?? 1, 'from' => $in['from'] ?? null, 'to' => $in['to'] ?? null, 'event' => $in['event'] ?? 'other', 'guests' => $guests,
            'name' => mb_substr($name, 0, 150), 'mobile' => '+'.$wa, 'contact_id' => optional($known)->id, 'extras' => array_map(fn ($n) => max(0, min(100000, (float) $n)), (array) ($in['extras'] ?? [])),
            'note' => mb_substr((string) ($in['note'] ?? ''), 0, 500), 'as' => 'request', 'source' => 'website', 'lang' => app()->getLocale(),
        ], $business->owner_id);
        // the file of that number has another name: the visitor sees only the one typed
        if ($known && Str::lower($name) !== Str::lower(trim((string) $known->name))) {
            $b->update(['who' => mb_substr($name, 0, 150)]);
        }

        return $b;
    }
}
