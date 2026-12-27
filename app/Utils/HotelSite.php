<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\HotelReservation;
use App\HotelRoomType;
use App\HotelSitePhoto;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PosInnova: each hotel's own website, at /h/{slug} and on its own domain name.
 *
 * What it shows comes from the hotel's own screens: rooms, prices and what is free from the hotel module, the menu from
 * the products, the passes from the gym, the price list from the pressing. The hotel only adds photos and a few words
 * (Hotel setup > Website). A booking made there is a "tentative" stay like a WhatsApp one: it keeps the room for some
 * hours, the front desk confirms it or not, and the guest follows it on his own page (web_token), without an account.
 */
class HotelSite
{
    const DEFAULTS = [
        'on' => 0,
        'accent' => '#c8901c',
        'headline_en' => '', 'headline_fr' => '', 'lead_en' => '', 'lead_fr' => '', 'about_en' => '', 'about_fr' => '',
        'phone' => '', 'whatsapp' => '', 'email' => '', 'address' => '', 'lat' => '', 'lng' => '', 'map' => '',
        'facebook' => '', 'instagram' => '',
        'has' => [],                  // what the hotel has: self::HAS
        'food_categories' => [], 'bar_categories' => [],
        'show_food' => 1, 'show_bar' => 1, 'show_gym' => 1, 'show_pressing' => 1, 'show_free' => 1,
        'gym_hours' => '', 'food_hours' => '', 'bar_hours' => '', 'pressing_hours' => '',
        'hold_hours' => 24,           // how long a booking made here keeps the room before the hotel answers (0: until it does)
        'max_nights' => 30, 'days_ahead' => 365,
    ];

    /** What a hotel can say it has: key => icon. */
    const HAS = ['wifi' => 'wifi', 'tv' => 'tv', 'security' => 'shield', 'parking' => 'car', 'reception24' => 'clock', 'hot_water' => 'drop', 'ac' => 'snow',
        'generator' => 'bolt', 'breakfast' => 'cup', 'garden' => 'leaf', 'lounge' => 'sofa', 'hall' => 'glass', 'pool' => 'wave', 'lift' => 'lift', 'airport' => 'plane', 'family' => 'family'];

    const ROOM_HAS = ['wifi' => 'wifi', 'tv' => 'tv', 'ac' => 'snow', 'fan' => 'snow', 'hot_water' => 'drop', 'desk' => 'desk', 'sitting' => 'sofa', 'balcony' => 'leaf', 'fridge' => 'box', 'wardrobe' => 'box'];

    const WIDTHS = [480, 960, 1920];

    public static function settings($business_id): array
    {
        return array_merge(self::DEFAULTS, (array) (Hotel::settings($business_id)['site'] ?? []));
    }

    public static function save($business_id, array $values): array
    {
        $s = array_merge(self::settings($business_id), $values);
        Hotel::saveSettings($business_id, ['site' => $s]);

        return $s;
    }

    /** Is the website open to everybody? */
    public static function available($business): bool
    {
        return $business && $business->is_active && $business->slug && Hotel::enabled($business->id) && self::settings($business->id)['on'] && self::readyToOpen($business->id);
    }

    public static function readyToOpen($business_id): bool
    {
        return HotelRoomType::where('business_id', $business_id)->where('is_active', 1)->whereHas('rooms', fn ($q) => $q->where('is_active', 1))->exists();
    }

    /** Its address: the hotel's own domain when it is working, else /h/{slug}. */
    public static function url($business): string
    {
        $domain = $business->custom_domain ?? null;

        return $domain && BusinessHost::domainCovered($domain) ? 'https://'.$domain : (BusinessHost::base() !== '' ? BusinessHost::mainUrl('/h/'.$business->slug) : url('h/'.$business->slug));
    }

    public static function lang(): string
    {
        return app()->getLocale() === 'fr' ? 'fr' : 'en';
    }

    /** A text written by the hotel in the visitor's language, else in the other one. */
    public static function say(array $s, string $key): string
    {
        $l = self::lang();

        return trim((string) ($s[$key.'_'.$l] ?? '')) ?: trim((string) ($s[$key.'_'.($l === 'fr' ? 'en' : 'fr')] ?? ''));
    }

    public static function location($business_id)
    {
        return BusinessLocation::where('business_id', $business_id)->find(Hotel::settings($business_id)['location_id']) ?: BusinessLocation::where('business_id', $business_id)->orderBy('id')->first();
    }

    /** Prices as the visitor reads them: 35 000 FCFA. */
    public static function money($business_id, $n): string
    {
        static $sym = [];
        $sym[$business_id] = $sym[$business_id] ?? (DB::table('business')->join('currencies', 'currencies.id', '=', 'business.currency_id')->where('business.id', $business_id)->value('currencies.code') ?: 'XAF');
        $code = in_array($sym[$business_id], ['XAF', 'XOF'], true) ? 'FCFA' : $sym[$business_id];
        $n = (float) $n;

        return number_format($n, $n == floor($n) ? 0 : 2, self::lang() === 'fr' ? ',' : '.', self::lang() === 'fr' ? "\u{202F}" : ',')."\u{00A0}".$code;
    }

    /* ------------------------------------------------------------------ what the page shows */

    public static function photos($business_id)
    {
        return HotelSitePhoto::where('business_id', $business_id)->orderBy('sort')->orderBy('id')->get();
    }

    public static function rooms($business_id)
    {
        return HotelRoomType::where('business_id', $business_id)->where('is_active', 1)->withCount(['rooms' => fn ($q) => $q->where('is_active', 1)])
            ->orderBy('sort_order')->orderBy('id')->get()->filter(fn ($t) => $t->rooms_count > 0 && empty($t->site['hide']))->values();
    }

    /** Dishes or drinks: the products on sale of the chosen categories, by category. */
    public static function menu($business_id, array $categories)
    {
        $categories = array_filter(array_map('intval', $categories));
        if (! $categories) {
            return collect();
        }
        $place = optional(self::location($business_id))->id;

        return DB::table('products as p')->join('variations as v', 'v.product_id', '=', 'p.id')->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.business_id', $business_id)->whereIn('p.category_id', $categories)->where('p.is_inactive', 0)->where('p.not_for_selling', 0)
            ->whereNull('v.deleted_at')->whereNull('c.deleted_at')->where('v.sell_price_inc_tax', '>', 0)
            ->when($place, fn ($q) => $q->whereExists(fn ($x) => $x->select(DB::raw(1))->from('product_locations as pl')->whereColumn('pl.product_id', 'p.id')->where('pl.location_id', $place)))
            ->orderBy('p.id')->orderBy('v.id')->limit(300)
            ->get(['p.name', 'v.name as variation', 'v.sell_price_inc_tax as price', 'c.name as category', 'c.id as category_id'])
            ->sortBy(fn ($r) => array_search((int) $r->category_id, array_values($categories), true))->groupBy('category');
    }

    public static function modules($business_id): array
    {
        $m = Business::where('id', $business_id)->value('enabled_modules');

        return is_array($m) ? $m : (json_decode((string) $m, true) ?: []);
    }

    /** The passes on sale at the gym. */
    public static function gym($business_id)
    {
        return in_array('gym', self::modules($business_id), true) ? \App\GymPlan::where('business_id', $business_id)->where('is_active', 1)->where('price', '>', 0)->orderBy('sort_order')->orderBy('id')->get() : collect();
    }

    /** The pressing's price list: items, services, prices. */
    public static function pressing($business_id): array
    {
        if (! in_array('pressing', self::modules($business_id), true)) {
            return ['services' => collect(), 'items' => collect()];
        }
        $services = \App\PressingService::where('business_id', $business_id)->where('is_active', 1)->orderBy('sort_order')->orderBy('id')->get();
        $items = \App\PressingItem::where('business_id', $business_id)->where('is_active', 1)->with('prices')->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn ($i) => $i->prices->contains(fn ($p) => $p->price > 0 && $services->contains('id', $p->service_id)))->values();

        return ['services' => $services->filter(fn ($s) => $items->contains(fn ($i) => $i->prices->contains(fn ($p) => $p->service_id == $s->id && $p->price > 0)))->values(), 'items' => $items];
    }

    /* ------------------------------------------------------------------ dates and booking */

    /** @return array [Carbon arrival, Carbon departure] or throws with words for the guest */
    public static function dates($business_id, $arrival, $departure): array
    {
        $s = self::settings($business_id);
        try {
            $a = Carbon::createFromFormat('!Y-m-d', (string) $arrival);
            $d = Carbon::createFromFormat('!Y-m-d', (string) $departure);
        } catch (\Throwable $e) {
            throw new HotelException(__('hsite.e_dates'));
        }
        if ($a->lt(Hotel::hotelDay($business_id)->startOfDay()) || $d->lte($a)) {
            throw new HotelException(__('hsite.e_dates'));
        }
        if ($a->diffInDays($d) > (int) $s['max_nights']) {
            throw new HotelException(__('hsite.e_long', ['n' => (int) $s['max_nights']]));
        }
        if ($a->gt(now()->addDays((int) $s['days_ahead']))) {
            throw new HotelException(__('hsite.e_far'));
        }

        return [$a, $d];
    }

    /** What can be booked for those dates, for each kind of room. */
    public static function free($business_id, $arrival, $departure, $people = 1): array
    {
        [$a, $d] = self::dates($business_id, $arrival, $departure);
        $n = $a->diffInDays($d);
        $show = self::settings($business_id)['show_free'];
        $out = [];
        $all = Hotel::availability($business_id, $a, $d);
        foreach (self::rooms($business_id) as $t) {
            $free = max(0, (int) ($all[$t->id]['free'] ?? 0));
            $night = (float) $t->rateFor('room_only') + (float) $t->tourist_tax;
            $bb = $t->rate_bb !== null ? (float) $t->rate_bb + (float) $t->tourist_tax : null;
            $out[$t->id] = [
                'free' => $free > 0, 'left' => $show && $free > 0 && $free <= 3 ? $free : null, 'fits' => (int) $people <= (int) $t->capacity,
                'total' => self::money($business_id, $night * $n), 'total_bb' => $bb === null ? null : self::money($business_id, $bb * $n),
                'deposit' => self::money($business_id, self::deposit($business_id, $night, $n)), 'deposit_bb' => $bb === null ? null : self::money($business_id, self::deposit($business_id, $bb, $n)),
            ];
        }

        return ['nights' => $n, 'rooms' => $out, 'when' => self::day($a).' → '.self::day($d)];
    }

    public static function deposit($business_id, $night, $nights): float
    {
        $rule = Hotel::settings($business_id)['deposit_rule'] ?? 'first_night';

        return $rule === 'none' ? 0 : round($rule === 'full' ? $night * $nights : $night, 2);
    }

    public static function day($d): string
    {
        return Carbon::parse($d)->locale(self::lang())->isoFormat('ddd D MMM');
    }

    /** 14:00 as the visitor says it: 2 pm, 14 h. */
    public static function hour($t): string
    {
        [$h, $m] = array_map('intval', explode(':', $t.':0'));
        if ($h === 12 && ! $m) {
            return __('hsite.noon');
        }
        if (self::lang() === 'fr') {
            return $h.' h'.($m ? sprintf(' %02d', $m) : '');
        }

        return (($h + 11) % 12 + 1).($m ? sprintf(':%02d', $m) : '').($h < 12 ? ' am' : ' pm');
    }

    /** Opening hours typed in one language, read in the other: "6 am to 9 pm" is "6 h à 21 h". Anything else stays as typed. */
    public static function hoursSaid($text): string
    {
        $text = trim((string) $text);
        $one = '(midnight|minuit|noon|midi|\d{1,2}(?::\d{2})?\s*[ap]m|\d{1,2}\s*h\s*(?:\d{2})?|\d{1,2}:\d{2})';
        if (! preg_match('/^(?:from |de )?'.$one.'\s*(?:to|à|a|-|–)\s*'.$one.'$/iu', $text, $x)) {
            return $text;
        }
        $read = function ($t) {
            $t = mb_strtolower($t);
            if (in_array($t, ['midnight', 'minuit'], true)) {
                return __('hsite.midnight');
            }
            if (in_array($t, ['noon', 'midi'], true)) {
                return __('hsite.noon');
            }
            preg_match('/^(\d{1,2})\D*(\d{2})?/', $t, $n);
            $h = (int) $n[1];
            if (preg_match('/[ap]m$/', $t)) {
                $h = $h % 12 + (str_ends_with($t, 'pm') ? 12 : 0);
            }

            return $h % 24 === 0 && empty((int) ($n[2] ?? 0)) ? __('hsite.midnight') : self::hour(($h % 24).':'.($n[2] ?? '00'));
        };

        return __('hsite.from_to', ['a' => $read($x[1]), 'b' => $read($x[2])]);
    }

    /** The usual pieces, services and passes in the visitor's language; the hotel's own names stay as typed. */
    public static function word($name): string
    {
        static $map = [];
        $to = self::lang();
        if (! isset($map[$to])) {
            $map[$to] = [];
            foreach (['pressing', 'gym'] as $file) {
                foreach (['en', 'fr'] as $from) {
                    foreach ((array) trans($file, [], $from) as $k => $w) {
                        if (is_string($w) && $k !== 'usual_added' && preg_match('/^(usual|svc)_/', $k)) {
                            $map[$to][mb_strtolower($w)] = __($file.'.'.$k, [], $to);
                        }
                    }
                }
            }
        }

        return $map[$to][mb_strtolower(trim((string) $name))] ?? (string) $name;
    }

    /** A booking from the website: the room is kept, the front desk answers. */
    public static function book($business, array $in): HotelReservation
    {
        $bid = $business->id;
        $s = self::settings($bid);
        [$a, $d] = self::dates($bid, $in['arrival'] ?? '', $in['departure'] ?? '');
        $type = self::rooms($bid)->firstWhere('id', (int) ($in['room_type_id'] ?? 0));
        if (! $type) {
            throw new HotelException(__('hsite.e_room'));
        }
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($in['name'] ?? ''))));
        if (mb_strlen($name) < 3) {
            throw new HotelException(__('hsite.e_name'));
        }
        $wa = ClinicWhatsApp::waNumber($bid, (string) ($in['phone'] ?? '')) ?: '';
        if (strlen($wa) === 9 && preg_match('/^[26]/', $wa)) {
            $wa = '237'.$wa; // a Cameroonian number written without its country
        }
        if (strlen($wa) < 9 || strlen($wa) > 15) {
            throw new HotelException(__('hsite.e_phone'));
        }
        $people = max(1, (int) ($in['people'] ?? 1));
        if ($people > (int) $type->capacity) {
            throw new HotelException(__('hsite.e_people', ['n' => (int) $type->capacity]));
        }
        // the same telephone cannot keep the whole hotel
        $open = HotelReservation::where('business_id', $bid)->where('source', 'website')->where('status', 'tentative')->where('wa_number', $wa);
        if ($same = (clone $open)->where('room_type_id', $type->id)->whereDate('arrival', $a)->whereDate('departure', $d)->where('created_at', '>', now()->subMinutes(10))->first()) {
            return $same; // sent twice: it is the same booking
        }
        if ($open->count() >= 3) {
            throw new HotelException(__('hsite.e_many'));
        }
        $known = HotelWhatsApp::contactsByNumber($bid, $wa)->first();
        $plan = ($in['plan'] ?? '') === 'bb' && $type->rate_bb !== null ? 'bb' : 'room_only';
        $hours = max(0, (int) $s['hold_hours']);
        $note = trim(mb_substr(strip_tags((string) ($in['note'] ?? '')), 0, 300));

        $res = Hotel::createReservation($bid, [
            'room_type_id' => $type->id, 'arrival' => $a->toDateString(), 'departure' => $d->toDateString(), 'adults' => $people, 'rate_plan' => $plan,
            'source' => 'website', 'status' => 'tentative', 'hold_until' => $hours ? now()->addHours($hours)->format('Y-m-d H:i:s') : null,
            'notes' => trim(($in['time'] ?? '') !== '' ? __('hsite.note_time', ['t' => mb_substr(strip_tags($in['time']), 0, 20)], self::staffLang($bid)).($note !== '' ? ' · '.$note : '') : $note),
        ] + ($known ? ['contact_id' => $known->id] : ['name' => mb_substr($name, 0, 150), 'mobile' => '+'.$wa]), $business->owner_id);

        // booked for somebody else, or the file has another name: the name given sleeps there
        if ($known && mb_strtolower($name) !== mb_strtolower(trim((string) $known->name))) {
            $res->occupant = mb_substr($name, 0, 150);
        }
        $res->web_token = Str::lower(Str::random(32));
        $res->wa_number = $wa;
        $res->wa_opt_in = HotelWhatsApp::stopped($bid, $wa) ? 0 : 1;
        $res->wa_lang = self::lang();
        $res->save();

        return $res;
    }

    private static function staffLang($business_id): string
    {
        return DB::table('users')->join('business', 'business.owner_id', '=', 'users.id')->where('business.id', $business_id)->value('users.language') === 'fr' ? 'fr' : 'en';
    }

    /* ------------------------------------------------------------------ photos */

    public static function folder($business_id): string
    {
        return public_path('uploads/hotel_site/'.(int) $business_id);
    }

    /** Keeps a photo in the sizes a telephone and a big screen need. Never made larger than it is. */
    public static function addPhoto($business_id, string $path, string $section, $room_type_id = null, $user_id = null, array $says = [], $hall_id = null): HotelSitePhoto
    {
        $info = @getimagesize($path);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new HotelException(__('hsite.e_photo'));
        }
        if ($info[0] * $info[1] > 50000000) {
            throw new HotelException(__('hsite.e_photo_big'));
        }
        @ini_set('memory_limit', '512M');
        $im = @imagecreatefromstring((string) file_get_contents($path));
        if (! $im) {
            throw new HotelException(__('hsite.e_photo'));
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1)] ?? 0;
            $im = $turn ? imagerotate($im, $turn, 0) : $im;
        }
        [$w, $h] = [imagesx($im), imagesy($im)];
        $dir = self::folder($business_id);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new HotelException(__('hsite.e_photo'));
        }
        $file = $section.'-'.Str::lower(Str::random(12));
        $widths = [];
        foreach (self::WIDTHS as $to) {
            $to = min($to, $w);
            if (in_array($to, $widths, true)) {
                continue;
            }
            $th = max(1, (int) round($h * $to / $w));
            $c = imagecreatetruecolor($to, $th);
            imagefill($c, 0, 0, imagecolorallocate($c, 255, 255, 255));
            imagecopyresampled($c, $im, 0, 0, 0, 0, $to, $th, $w, $h);
            if (! imagewebp($c, $dir.'/'.$file.'-'.$to.'.webp', $to > 1000 ? 76 : 80)) {
                throw new HotelException(__('hsite.e_photo'));
            }
            imagedestroy($c);
            $widths[] = $to;
        }
        imagedestroy($im);

        return HotelSitePhoto::create(['business_id' => $business_id, 'section' => $section, 'room_type_id' => $section === 'room' ? $room_type_id : null, 'hall_id' => $section === 'hall' ? $hall_id : null, 'file' => $file, 'widths' => implode(',', $widths),
            'w' => end($widths), 'h' => max(1, (int) round($h * end($widths) / $w)), 'says_en' => $says['en'] ?? null, 'says_fr' => $says['fr'] ?? null,
            'sort' => (int) HotelSitePhoto::where('business_id', $business_id)->where('section', $section)->max('sort') + 1, 'created_by' => $user_id]);
    }

    public static function removePhoto(HotelSitePhoto $p): void
    {
        foreach (explode(',', $p->widths) as $w) {
            @unlink(self::folder($p->business_id).'/'.$p->file.'-'.(int) $w.'.webp');
        }
        $p->delete();
    }
}
