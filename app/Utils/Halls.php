<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\Hall;
use App\HallBooking;
use App\HallEvent;
use App\HallExtra;
use App\HallLine;
use App\HallTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PosInnova halls: hiring a hall, a garden, a meeting room. Works alone (an events hall) or in a hotel.
 *
 * A booking goes: request (from the website) or quotation, which keep nothing > held until a day (an option) > confirmed,
 * by the advance > done, when its bill is made > or cancelled. Held, confirmed and done keep the hall, with the time to get
 * it ready and to clean it: two bookings can never overlap (free(), under a lock on the hall). An option not followed by
 * money ends by itself. The money is in HallMoney.
 */
class Halls
{
    /** The parts of a day: from, to (earlier or the same: the next morning). "hours" is asked at the booking. */
    const SLOTS = ['morning' => ['08:00', '13:00'], 'afternoon' => ['13:00', '18:00'], 'day' => ['08:00', '18:00'], 'evening' => ['18:00', '04:00'], 'full' => ['08:00', '04:00'], 'hours' => ['', '']];

    const DEFAULTS = [
        'location_id' => null,
        'prefix' => 'EV-',
        'slots' => [],               // changed hours: {"evening": ["19:00", "02:00"]}
        'weekend' => [6, 7],         // days with the weekend price (1 Monday … 7 Sunday)
        'advance_pct' => 50,         // the part of the price that confirms
        'hold_days' => 3,            // an option without money ends after so many days
        'balance_days' => 3,         // the rest is due so many days before
        'free_days' => 15,           // cancelled earlier than this: all the money goes back
        'keep_pct' => 50,            // later: this part of the advance stays with the house
        'terms_en' => '', 'terms_fr' => '',
        'pay_how' => '',             // how to pay, on the customer's paper
        'send_confirmed' => 1, 'send_reminder' => 1,
        'tpl_confirmed' => 'hall_confirmed', 'tpl_reminder' => 'hall_reminder',
        'web' => 0,                  // people can ask for a date online (HallWeb)
    ];

    const MAX_DAYS = 31;

    /** These keep the hall. */
    const KEEP = ['held', 'confirmed', 'done', 'closed'];

    const USUAL = ['chairs' => 'event', 'tables' => 'event', 'covers' => 'event', 'sound' => 'event', 'projector' => 'day', 'generator' => 'event', 'decoration' => 'event',
        'cleaning' => 'event', 'security' => 'event', 'corkage' => 'event', 'coffee' => 'guest', 'meal' => 'guest'];

    private static $cache = [];

    public static function enabled($business_id = null): bool
    {
        $business_id = $business_id ?: session('business.id');
        $mods = session('business.id') == $business_id ? (array) session('business.enabled_modules') : (array) optional(Business::find($business_id))->enabled_modules;

        return in_array('halls', $mods ?: [], true);
    }

    public static function settings($business_id): array
    {
        if (! isset(self::$cache[$business_id])) {
            $s = array_merge(self::DEFAULTS, (array) json_decode((string) DB::table('hall_settings')->where('business_id', $business_id)->value('settings'), true));
            if (empty($s['location_id']) || ! BusinessLocation::where('business_id', $business_id)->where('id', $s['location_id'])->exists()) {
                $s['location_id'] = BusinessLocation::where('business_id', $business_id)->orderBy('id')->value('id');
            }
            self::$cache[$business_id] = $s;
        }

        return self::$cache[$business_id];
    }

    public static function saveSettings($business_id, array $values): array
    {
        $s = array_merge(self::settings($business_id), array_intersect_key($values, self::DEFAULTS));
        if (DB::table('hall_settings')->where('business_id', $business_id)->exists()) {
            DB::table('hall_settings')->where('business_id', $business_id)->update(['settings' => json_encode($s), 'updated_at' => now()]);
        } else {
            DB::table('hall_settings')->insert(['business_id' => $business_id, 'settings' => json_encode($s), 'created_at' => now(), 'updated_at' => now()]);
        }
        unset(self::$cache[$business_id]);

        return self::settings($business_id);
    }

    public static function forget()
    {
        self::$cache = [];
    }

    /** slot => [from, to], with the house's own hours. */
    public static function slots($business_id): array
    {
        $out = self::SLOTS;
        foreach ((array) self::settings($business_id)['slots'] as $k => $t) {
            if (isset($out[$k]) && $k !== 'hours' && count((array) $t) === 2) {
                $out[$k] = array_values($t);
            }
        }

        return $out;
    }

    public static function halls($business_id, bool $all = false)
    {
        return Hall::where('business_id', $business_id)->when(! $all, fn ($q) => $q->where('is_active', 1))->orderBy('sort_order')->orderBy('id')->get();
    }

    public static function extras($business_id, bool $all = false)
    {
        return HallExtra::where('business_id', $business_id)->when(! $all, fn ($q) => $q->where('is_active', 1))->orderBy('sort_order')->orderBy('id')->get();
    }

    /** What is usually added to a hire in Cameroon, without prices: the house types them. */
    public static function addUsualExtras($business_id): int
    {
        $n = 0;
        foreach (self::USUAL as $k => $per) {
            $name = __('halls.usual_'.$k);
            if (! HallExtra::where('business_id', $business_id)->where('name', $name)->exists()) {
                HallExtra::create(['business_id' => $business_id, 'name' => $name, 'per' => $per, 'price' => 0, 'is_active' => 0, 'sort_order' => ++$n]);
            }
        }

        return $n;
    }

    // ------------------------------------------------------------------ dates

    /** The days of a hire: [[start, end], …]. Throws with words for the person who typed them. */
    public static function windows($business_id, $date, $slot, $days = 1, $from = null, $to = null): array
    {
        $slots = self::slots($business_id);
        if (! isset($slots[$slot])) {
            throw new HallException(__('halls.e_slot'));
        }
        try {
            $d = Carbon::createFromFormat('!Y-m-d', (string) $date);
        } catch (\Throwable $e) {
            throw new HallException(__('halls.e_date'));
        }
        if ($d->format('Y-m-d') !== (string) $date || $d->year > now()->year + 5) {
            throw new HallException(__('halls.e_date'));
        }
        $days = (int) $days ?: 1;
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new HallException(__('halls.e_days', ['n' => self::MAX_DAYS]));
        }
        [$a, $b] = $slot === 'hours' ? [substr((string) $from, 0, 5), substr((string) $to, 0, 5)] : $slots[$slot];
        if (! preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $a) || ! preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $b)) {
            throw new HallException(__('halls.e_hours'));
        }
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $s = $d->copy()->addDays($i)->setTimeFromTimeString($a);
            $e = $d->copy()->addDays($i)->setTimeFromTimeString($b);
            if ($e->lte($s)) {
                $e->addDay();
            }
            $out[] = [$s, $e];
        }

        return $out;
    }

    /** The price of the hall alone for those days, null when it is not hired that way. */
    public static function price(Hall $hall, $slot, array $windows): ?float
    {
        $weekend = array_map('intval', (array) self::settings($hall->business_id)['weekend']);
        $sum = 0.0;
        foreach ($windows as [$s, $e]) {
            $p = $hall->price($slot, in_array($s->dayOfWeekIso, $weekend, true));
            if ($p === null) {
                return null;
            }
            $sum += $slot === 'hours' ? $p * $s->diffInMinutes($e) / 60 : $p;
        }

        return round($sum, 2);
    }

    /** With the time to get the hall ready and to clean it. */
    private static function busy(Hall $hall, Carbon $s, Carbon $e): array
    {
        return [$s->copy()->subMinutes($hall->before_minutes), $e->copy()->addMinutes($hall->after_minutes)];
    }

    /** An option that has not ended. */
    private static function alive($q, $t = '')
    {
        return $q->where(fn ($x) => $x->where($t.'status', '!=', 'held')->orWhereNull($t.'hold_until')->orWhere($t.'hold_until', '>', now()));
    }

    /** The bookings that keep the hall at one of these times. */
    public static function clashes(Hall $hall, array $windows, $except = null)
    {
        return self::alive(HallBooking::where('hall_id', $hall->id)->whereIn('status', self::KEEP)->when($except, fn ($q) => $q->where('id', '!=', $except)))
            ->whereHas('times', fn ($q) => $q->where(function ($x) use ($hall, $windows) {
                foreach ($windows as [$s, $e]) {
                    [$a, $b] = self::busy($hall, $s, $e);
                    $x->orWhere(fn ($y) => $y->where('busy_from', '<', $b)->where('busy_to', '>', $a));
                }
            }))->with(['contact', 'times'])->orderBy('starts_at')->get();
    }

    public static function free(Hall $hall, array $windows, $except = null, bool $lock = false): void
    {
        if ($lock) {
            Hall::where('id', $hall->id)->lockForUpdate()->first();
        }
        $c = self::clashes($hall, $windows, $except)->first();
        if ($c) {
            throw new HallException(__('halls.e_taken', ['hall' => $hall->name, 'who' => $c->status === 'closed' ? __('halls.st_closed') : $c->name(), 'ref' => $c->ref_no, 'when' => self::when($c)])
                .($hall->before_minutes + $hall->after_minutes ? ' '.__('halls.e_taken_clean') : ''));
        }
    }

    /** The house has 200 chairs: they cannot be in two halls the same evening. Said for the first thing that is short. */
    public static function enough($business_id, array $windows, array $want, $except = null): void
    {
        foreach (HallExtra::where('business_id', $business_id)->whereNotNull('quantity')->whereIn('id', array_keys($want))->get() as $x) {
            $most = 0;
            foreach ($windows as [$s, $e]) {
                $there = self::alive(HallTime::join('hall_bookings as b', 'b.id', '=', 'hall_times.booking_id')->where('b.business_id', $business_id)->whereIn('b.status', ['held', 'confirmed']), 'b.')
                    ->when($except, fn ($q) => $q->where('b.id', '!=', $except))->where('hall_times.starts_at', '<', $e)->where('hall_times.ends_at', '>', $s)->distinct()->pluck('b.id')->all();
                $most = max($most, (float) HallLine::where('extra_id', $x->id)->whereIn('booking_id', $there)->sum('quantity'));
            }
            if ((float) $want[$x->id] + $most > $x->quantity + 0.004) {
                throw new HallException(__('halls.e_extra', ['name' => $x->name, 'n' => max(0, (float) $x->quantity - $most) + 0, 'all' => $x->quantity]));
            }
        }
    }

    // ------------------------------------------------------------------ the booking

    /** How many are billed: once, for each day, or for each guest and day. */
    public static function billed(HallLine $l, HallBooking $b): float
    {
        return (float) $l->quantity * ($l->kind === 'extra' && $l->per !== 'event' ? max(1, (int) $b->days) : 1);
    }

    /**
     * A new booking. $data: hall_id, date, slot, from, to, days, event, title, guests, contact_id | name + mobile, extras [id => how many],
     * price?, discount?, discount_why?, caution?, note, team_note, lang, source, as (quote | hold | request), hold_until?.
     * $manage: may change the price, give a discount, go over the number of guests.
     */
    public static function create($business_id, array $data, $user_id, bool $manage = false): HallBooking
    {
        $s = self::settings($business_id);
        $windows = self::windows($business_id, $data['date'] ?? '', $data['slot'] ?? '', $data['days'] ?? 1, $data['from'] ?? null, $data['to'] ?? null);
        if ($windows[0][1]->lt(now())) {
            throw new HallException(__('halls.e_past'));
        }

        return DB::transaction(function () use ($business_id, $data, $user_id, $manage, $s, $windows) {
            $hall = Hall::where('business_id', $business_id)->where('is_active', 1)->lockForUpdate()->find($data['hall_id'] ?? 0);
            if (! $hall) {
                throw new HallException(__('halls.e_hall'));
            }
            $guests = max(0, (int) ($data['guests'] ?? 0));
            self::fits($hall, $guests, $manage);
            self::free($hall, $windows);
            $price = self::agreed($hall, $data['slot'], $windows, $manage ? ($data['price'] ?? null) : null);
            if (empty($data['contact_id']) && (trim((string) ($data['name'] ?? '')) === '' || trim((string) ($data['mobile'] ?? '')) === '')) {
                throw new HallException(__('halls.e_who'));
            }
            $contact = Hotel::guestContact($business_id, ['contact_id' => $data['contact_id'] ?? null, 'name' => $data['name'] ?? '', 'mobile' => $data['mobile'] ?? ''], $user_id);
            if ($contact->is_default) {
                throw new HallException(__('halls.e_who'));
            }
            $as = in_array($data['as'] ?? '', ['quote', 'hold', 'request'], true) ? $data['as'] : 'quote';
            $seq = (new Util())->setAndGetReferenceCount('hall_booking', $business_id);
            $b = HallBooking::create([
                'business_id' => $business_id, 'seq' => $seq, 'ref_no' => $s['prefix'].str_pad($seq, 4, '0', STR_PAD_LEFT), 'hall_id' => $hall->id,
                'contact_id' => $contact->id, 'phone' => mb_substr(trim((string) ($data['mobile'] ?? '')) ?: (string) $contact->mobile, 0, 40),
                'event' => in_array($data['event'] ?? '', HallBooking::EVENTS, true) ? $data['event'] : 'other', 'title' => self::clean($data['title'] ?? '', 150),
                'guests' => $guests, 'slot' => $data['slot'], 'days' => count($windows), 'starts_at' => $windows[0][0], 'ends_at' => end($windows)[1],
                'status' => $as === 'hold' ? 'held' : $as, 'hold_until' => $as === 'hold' ? self::holdUntil($business_id, $data['hold_until'] ?? null, $windows[0][0]) : null,
                'hall_price' => $price, 'caution' => max(0, ($data['caution'] ?? '') !== '' && $data['caution'] !== null ? (float) $data['caution'] : (float) $hall->caution),
                'note' => self::clean($data['note'] ?? '', 2000), 'team_note' => self::clean($data['team_note'] ?? '', 2000),
                'source' => in_array($data['source'] ?? '', ['desk', 'phone', 'whatsapp', 'website'], true) ? $data['source'] : 'desk',
                'lang' => ($data['lang'] ?? '') === 'en' ? 'en' : 'fr', 'token' => Str::lower(Str::random(32)), 'created_by' => $user_id,
            ]);
            self::times($b, $hall, $windows);
            self::putExtras($b, (array) ($data['extras'] ?? []), $user_id);
            self::enough($business_id, $windows, self::wanted($b), $b->id);
            self::log($b, 'made', ['as' => $b->status, 'until' => optional($b->hold_until)->format('Y-m-d H:i')], $user_id);
            if ($manage && (float) ($data['discount'] ?? 0) > 0) {
                self::discount($b, $data['discount'], $data['discount_why'] ?? '', $user_id);
            }

            return $b->fresh();
        });
    }

    /** Dates, hall, guests and words changed. The price follows the hall's list when the date, the time or the hall changes. */
    public static function change(HallBooking $b, array $data, $user_id, bool $manage = false): HallBooking
    {
        return DB::transaction(function () use ($b, $data, $user_id, $manage) {
            $b = self::lock($b);
            if (! $b->open()) {
                throw new HallException(__('halls.e_closed_booking'));
            }
            $hall = Hall::where('business_id', $b->business_id)->lockForUpdate()->find($data['hall_id'] ?? $b->hall_id);
            if (! $hall || (! $hall->is_active && (int) $hall->id !== (int) $b->hall_id)) {
                throw new HallException(__('halls.e_hall'));
            }
            $was = self::when($b).' · '.optional($b->hall)->name;
            $now = ['date' => $b->starts_at->format('Y-m-d'), 'slot' => $b->slot, 'days' => (string) $b->days, 'from' => $b->starts_at->format('H:i'), 'to' => $b->times()->first()->ends_at->format('H:i')];
            $new = array_map(fn ($v) => (string) $v, array_merge($now, array_filter(array_intersect_key($data, $now), fn ($v) => $v !== null && $v !== '')));
            $keys = $new['slot'] === 'hours' ? ['date', 'slot', 'days', 'from', 'to'] : ['date', 'slot', 'days'];
            $moved = (int) $hall->id !== (int) $b->hall_id || array_intersect_key($now, array_flip($keys)) != array_intersect_key($new, array_flip($keys));
            $windows = $moved ? self::windows($b->business_id, $new['date'], $new['slot'], $new['days'], $new['from'], $new['to'])
                : $b->times()->get()->map(fn ($t) => [$t->starts_at, $t->ends_at])->all(); // the house changed its hours since: this booking keeps its own
            $guests_was = (int) $b->guests;
            $guests = max(0, (int) ($data['guests'] ?? $b->guests));
            if ($guests !== $guests_was || $moved) {
                self::fits($hall, $guests, $manage);
            }
            if ($moved) {
                if (end($windows)[1]->lt(now())) {
                    throw new HallException(__('halls.e_past'));
                }
                self::free($hall, $windows, $b->id);
            }
            $typed = $manage && ($data['price'] ?? '') !== '' && abs((float) $data['price'] - (float) $b->hall_price) > 0.004;
            $price = $moved || $typed ? self::agreed($hall, $new['slot'], $windows, $typed ? $data['price'] : null) : (float) $b->hall_price;
            if (abs($price - (float) $b->hall_price) > 0.004) {
                self::log($b, 'price', ['from' => (float) $b->hall_price, 'to' => $price], $user_id);
            }
            $b->fill(['hall_id' => $hall->id, 'slot' => $new['slot'], 'days' => count($windows), 'starts_at' => $windows[0][0], 'ends_at' => end($windows)[1], 'guests' => $guests, 'hall_price' => $price]);
            foreach (['title' => 150, 'note' => 2000, 'team_note' => 2000] as $k => $max) {
                if (array_key_exists($k, $data)) {
                    $b->$k = self::clean($data[$k], $max);
                }
            }
            if (in_array($data['event'] ?? '', HallBooking::EVENTS, true)) {
                $b->event = $data['event'];
            }
            if (in_array($data['lang'] ?? '', ['en', 'fr'], true)) {
                $b->lang = $data['lang'];
            }
            if (($data['caution'] ?? '') !== '') {
                $b->caution = max(0, (float) $data['caution']);
            }
            if ($moved) {
                $b->reminded_at = null;
            }
            $b->save();
            if ($moved) {
                self::times($b, $hall, $windows);
            }
            if (array_key_exists('extras', $data)) {
                self::putExtras($b, (array) $data['extras'], $user_id);
            }
            // a meal for each guest follows the number of guests
            HallLine::where('booking_id', $b->id)->where('kind', 'extra')->where('per', 'guest')->where('quantity', $guests_was)->update(['quantity' => $guests]);
            HallLine::where('booking_id', $b->id)->where('kind', 'extra')->where('quantity', '<=', 0)->delete();
            if (in_array($b->status, ['held', 'confirmed'], true)) {
                self::enough($b->business_id, $windows, self::wanted($b), $b->id);
            }
            if (self::total($b) < -0.004) {
                throw new HallException(__('halls.e_discount_first'));
            }
            if ($moved) {
                self::log($b, 'moved', ['from' => $was, 'to' => self::when($b->fresh()).' · '.$hall->name], $user_id);
            }

            return $b->fresh();
        });
    }

    /** What is added, from the page of the booking. */
    public static function setExtras(HallBooking $b, array $want, $user_id): HallBooking
    {
        return self::change($b, ['extras' => $want], $user_id);
    }

    /** How many of each thing: 0 takes it off. From the house's list, at its price of today for a new line. */
    private static function putExtras(HallBooking $b, array $want, $user_id): void
    {
        $have = HallLine::where('booking_id', $b->id)->where('kind', 'extra')->get()->keyBy('extra_id');
        foreach (HallExtra::where('business_id', $b->business_id)->whereIn('id', array_map('intval', array_keys($want)))->orderBy('sort_order')->get() as $x) {
            $n = round(max(0, (float) $want[$x->id]), 2);
            $line = $have[$x->id] ?? null;
            if ($n <= 0) {
                if ($line) {
                    $line->delete();
                }
            } elseif ($line) {
                $line->update(['quantity' => $n]);
            } elseif ($x->is_active && (float) $x->price > 0) {
                HallLine::create(['booking_id' => $b->id, 'extra_id' => $x->id, 'kind' => 'extra', 'name' => $x->name, 'per' => $x->per, 'quantity' => $n, 'price' => (float) $x->price, 'created_by' => $user_id]);
            }
        }
    }

    public static function discount(HallBooking $b, $amount, $why, $user_id): void
    {
        $amount = round((float) $amount, 2);
        if (! $b->open()) {
            throw new HallException(__('halls.e_closed_booking'));
        }
        if ($amount < 0 || ($amount > 0 && trim((string) $why) === '')) {
            throw new HallException(__('halls.e_discount'));
        }
        $full = self::total($b) + (float) $b->discount;
        if ($amount > $full + 0.004) {
            throw new HallException(__('halls.e_discount_more', ['n' => (new Util())->num_f($full, true)]));
        }
        $b->discount = $amount;
        $b->discount_why = $amount > 0 ? self::clean($why, 190) : null;
        $b->save();
        self::log($b, 'discount', ['n' => $amount, 'why' => $b->discount_why], $user_id);
    }

    /** What the booking costs: the hall, what was added, less the discount. */
    public static function total(HallBooking $b): float
    {
        $lines = HallLine::where('booking_id', $b->id)->where('kind', 'extra')->get();

        return round((float) $b->hall_price + $lines->sum(fn ($l) => self::billed($l, $b) * (float) $l->price) - (float) $b->discount, 2);
    }

    /** A request from the website answered: the visitor's page becomes the quotation, which they can agree with. */
    public static function quote(HallBooking $b, $user_id): HallBooking
    {
        return DB::transaction(function () use ($b, $user_id) {
            $b = self::lock($b);
            if ($b->status !== 'request') {
                throw new HallException(__('halls.e_status'));
            }
            $b->update(['status' => 'quote']);
            self::log($b, 'quoted', [], $user_id);

            return $b;
        });
    }

    /** Keeps the date for a few days, without money. */
    public static function hold(HallBooking $b, $until, $user_id): HallBooking
    {
        return DB::transaction(function () use ($b, $until, $user_id) {
            $b = self::lock($b);
            if (! in_array($b->status, ['request', 'quote', 'held'], true)) {
                throw new HallException(__('halls.e_status'));
            }
            self::keepable($b);
            $b->hold_until = self::holdUntil($b->business_id, $until, $b->starts_at);
            $b->status = 'held';
            $b->save();
            self::log($b, 'held', ['until' => $b->hold_until->format('Y-m-d H:i')], $user_id);

            return $b;
        });
    }

    /** By the advance (HallMoney::take), or by a manager who gives a reason. */
    public static function confirm(HallBooking $b, $why, $user_id): HallBooking
    {
        return DB::transaction(function () use ($b, $why, $user_id) {
            $b = self::lock($b);
            if (! in_array($b->status, ['request', 'quote', 'held'], true)) {
                throw new HallException(__('halls.e_status'));
            }
            self::keepable($b);
            $b->update(['status' => 'confirmed', 'hold_until' => null, 'confirmed_at' => now()]);
            self::log($b, 'confirmed', ['why' => self::clean($why, 190)], $user_id);

            return $b;
        });
    }

    /** The hall and what was asked are free for this booking: before keeping it, and before taking money for it. */
    public static function keepable(HallBooking $b): void
    {
        $windows = $b->times()->get()->map(fn ($t) => [$t->starts_at, $t->ends_at])->all();
        if (! $windows || end($windows)[1]->lt(now())) {
            throw new HallException(__('halls.e_past'));
        }
        self::free($b->hall, $windows, $b->id, true);
        self::enough($b->business_id, $windows, self::wanted($b), $b->id);
    }

    /** The hall is not for hire: works, the owner's own use. */
    public static function close($business_id, $hall_id, $from, $to, $why, $user_id): HallBooking
    {
        try {
            $a = Carbon::createFromFormat('!Y-m-d', (string) $from);
            $z = Carbon::createFromFormat('!Y-m-d', (string) ($to ?: $from))->addDay();
        } catch (\Throwable $e) {
            throw new HallException(__('halls.e_date'));
        }
        if ($z->lte($a) || $a->diffInDays($z) > 366 || $z->lt(now())) {
            throw new HallException(__('halls.e_date'));
        }

        return DB::transaction(function () use ($business_id, $hall_id, $a, $z, $why, $user_id) {
            $hall = Hall::where('business_id', $business_id)->lockForUpdate()->findOrFail($hall_id);
            self::free($hall, [[$a, $z]]);
            $seq = (new Util())->setAndGetReferenceCount('hall_booking', $business_id);
            $b = HallBooking::create(['business_id' => $business_id, 'seq' => $seq, 'ref_no' => self::settings($business_id)['prefix'].str_pad($seq, 4, '0', STR_PAD_LEFT), 'hall_id' => $hall->id,
                'title' => self::clean($why, 150), 'slot' => 'closed', 'days' => $a->diffInDays($z), 'starts_at' => $a, 'ends_at' => $z, 'status' => 'closed',
                'token' => Str::lower(Str::random(32)), 'created_by' => $user_id]);
            self::times($b, $hall, [[$a, $z]]);

            return $b;
        });
    }

    // ------------------------------------------------------------------ by itself (halls:daily, every hour)

    /** Options that ended give the date back; the bill of an event that is over is made. */
    public static function daily($business_id): array
    {
        $out = ['ended' => 0, 'billed' => 0, 'reminded' => 0];
        foreach (HallBooking::where('business_id', $business_id)->where('status', 'held')->whereNotNull('hold_until')->where('hold_until', '<=', now())->get() as $b) {
            $b->update(['status' => 'quote', 'hold_until' => null]);
            self::log($b, 'ended', [], null);
            $out['ended']++;
        }
        $owner = Business::where('id', $business_id)->value('owner_id');
        foreach (HallBooking::where('business_id', $business_id)->where('status', 'confirmed')->where('ends_at', '<=', now())
            ->whereDoesntHave('events', fn ($q) => $q->where('what', 'undone'))->get() as $b) { // a bill taken back by hand is made again by hand
            try {
                (new HallMoney())->bill($b, $b->created_by ?: $owner);
                $out['billed']++;
            } catch (HallException $e) {
                \Log::warning('Halls: bill of '.$b->ref_no.': '.$e->getMessage());
            }
        }
        $out['reminded'] = HallWhatsApp::sendReminders($business_id);

        return $out;
    }

    // ------------------------------------------------------------------ words

    /** "Sat 12 Dec 2026, 18:00 - 04:00", "Mon 14 Dec → Wed 16 Dec 2026, 08:00 - 18:00" */
    public static function when(HallBooking $b, $lang = null): string
    {
        $lang = ($lang ?: app()->getLocale()) === 'fr' ? 'fr' : 'en';
        $a = $b->starts_at->copy()->locale($lang);
        if ($b->slot === 'closed') {
            $z = $b->ends_at->copy()->subDay()->locale($lang);

            return $a->isSameDay($z) ? $a->isoFormat('ddd D MMM YYYY') : $a->isoFormat('ddd D MMM').' → '.$z->isoFormat('ddd D MMM YYYY');
        }
        $day = $b->days > 1 ? $a->isoFormat('ddd D MMM').' → '.$a->copy()->addDays($b->days - 1)->isoFormat('ddd D MMM YYYY') : $a->isoFormat('ddd D MMM YYYY');

        return $day.', '.$a->format('H:i').' - '.$b->ends_at->format('H:i');
    }

    public static function log(HallBooking $b, $what, array $data, $user_id): void
    {
        HallEvent::create(['booking_id' => $b->id, 'what' => $what, 'data' => array_filter($data, fn ($v) => $v !== null && $v !== ''), 'user_id' => $user_id, 'created_at' => now()]);
    }

    public static function lock(HallBooking $b): HallBooking
    {
        return HallBooking::where('business_id', $b->business_id)->lockForUpdate()->findOrFail($b->id);
    }

    /** extra id => how many */
    private static function wanted(HallBooking $b): array
    {
        return HallLine::where('booking_id', $b->id)->whereNotNull('extra_id')->pluck('quantity', 'extra_id')->all();
    }

    private static function fits(Hall $hall, int $guests, bool $manage): void
    {
        if ($hall->capacity && $guests > $hall->capacity && ! $manage) {
            throw new HallException(__('halls.e_guests', ['hall' => $hall->name, 'n' => $hall->capacity]));
        }
    }

    /** The price typed by a manager, else the hall's list. */
    private static function agreed(Hall $hall, $slot, array $windows, $typed): float
    {
        if ($typed !== null && $typed !== '') {
            return max(0, round((float) $typed, 2));
        }
        $list = self::price($hall, $slot, $windows);
        if ($list === null) {
            throw new HallException(__('halls.e_noprice', ['hall' => $hall->name, 'slot' => __('halls.slot_'.$slot)]));
        }

        return $list;
    }

    private static function times(HallBooking $b, Hall $hall, array $windows): void
    {
        HallTime::where('booking_id', $b->id)->delete();
        foreach ($windows as [$s, $e]) {
            [$x, $y] = $b->status === 'closed' ? [$s, $e] : self::busy($hall, $s, $e);
            HallTime::create(['booking_id' => $b->id, 'hall_id' => $hall->id, 'starts_at' => $s, 'ends_at' => $e, 'busy_from' => $x, 'busy_to' => $y]);
        }
    }

    /** The end of an option: the day asked or the usual days, never after the event starts. */
    private static function holdUntil($business_id, $until, Carbon $start): Carbon
    {
        try {
            $u = $until ? Carbon::createFromFormat('!Y-m-d', (string) $until)->setTime(23, 59) : now()->addDays(max(1, (int) self::settings($business_id)['hold_days']))->setTime(23, 59);
        } catch (\Throwable $e) {
            throw new HallException(__('halls.e_date'));
        }
        if ($u->lt(now())) {
            throw new HallException(__('halls.e_hold'));
        }

        return $u->gt($start) && $start->gt(now()) ? $start->copy() : $u;
    }

    private static function clean($v, int $max): ?string
    {
        $v = trim(strip_tags((string) $v));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
