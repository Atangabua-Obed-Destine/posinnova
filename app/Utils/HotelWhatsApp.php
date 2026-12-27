<?php

namespace App\Utils;

use App\Business;
use App\Contact;
use App\HotelGuestRequest;
use App\HotelReservation;
use App\HotelRoom;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * PosInnova hotel on WhatsApp: the automatic messages to guests and what guests ask for during the stay.
 * The hotel uses the business's one WhatsApp connection (App\Utils\ClinicWhatsApp, set up at
 * /clinic/whatsapp); the chat itself is App\Utils\HotelWhatsAppBot.
 *
 * Messages (each switched on or off in Hotel setup › WhatsApp, and only to a guest who agreed, never
 * after STOP, never to a group room or an E-Ride guest):
 *   confirmed  the booking is confirmed (front desk Confirm, or a booking made confirmed for a later day)
 *   reminder   the day before arrival, from the reminder time
 *   welcome    at check-in: room, check-out day, Wi-Fi, "ask us anything here"
 *   checkout   the morning of departure: check-out time, what is still to pay, "stay one more night?"
 *   thanks     after check-out: the total, "how was your stay? 1 to 5"
 *   cancelled  the booking is cancelled (by the hotel, or a WhatsApp request not confirmed in time)
 * Inside 24 hours of the guest's last message a plain message is sent (no approval needed); otherwise
 * Meta wants the approved template of that message, in the guest's language, or nothing is sent.
 */
class HotelWhatsApp
{
    const KINDS = ['confirmed', 'reminder', 'welcome', 'checkout', 'thanks', 'cancelled'];

    /** When each message went (hotel_reservations). */
    const STAMP = ['confirmed' => 'wa_confirmed_msg_at', 'reminder' => 'wa_reminded_at', 'welcome' => 'wa_welcomed_at',
        'checkout' => 'wa_checkout_msg_at', 'thanks' => 'wa_thanked_at', 'cancelled' => 'wa_cancel_msg_at'];

    const DEFAULTS = [
        'wa_bot' => 0,                 // booking by WhatsApp
        'wa_requests' => 0,            // guests ask for things during the stay
        'wa_hold_hours' => 24,         // a WhatsApp booking waits this long for the front desk (0: until it decides)
        'wa_pay_info' => '',           // how to pay the deposit (Mobile Money numbers and names)
        'wa_wifi' => '',
        'wa_map' => '',                // a map link (directions)
        'wa_breakfast' => '',
        'wa_reminder_time' => '18:00',
        'wa_checkout_msg_time' => '08:00',
        'wa_send' => ['confirmed' => 1, 'reminder' => 1, 'welcome' => 1, 'checkout' => 1, 'thanks' => 1, 'cancelled' => 1],
        'wa_tpl' => [],                // template names, when not the default ones
        'wa_stopped' => [],            // numbers that wrote STOP
    ];

    const TPL_DEFAULTS = ['confirmed' => 'posinnova_hotel_confirmed', 'reminder' => 'posinnova_hotel_reminder', 'welcome' => 'posinnova_hotel_welcome',
        'checkout' => 'posinnova_hotel_checkout', 'thanks' => 'posinnova_hotel_thanks', 'cancelled' => 'posinnova_hotel_cancelled'];

    /* ------------------------------------------------------------------ settings */

    public static function cfg($business_id)
    {
        $s = Hotel::settings($business_id);
        $c = array_merge(self::DEFAULTS, $s);
        $c['wa_send'] = array_merge(self::DEFAULTS['wa_send'], (array) ($s['wa_send'] ?? []));
        $c['wa_tpl'] = (array) ($s['wa_tpl'] ?? []);
        $c['wa_stopped'] = array_values((array) ($s['wa_stopped'] ?? []));

        return $c;
    }

    public static function templateName($business_id, $kind)
    {
        $t = self::cfg($business_id)['wa_tpl'][$kind] ?? null;

        return is_string($t) && preg_match('/^[a-z0-9_]{1,100}$/', $t) ? $t : self::TPL_DEFAULTS[$kind];
    }

    /** The hotel's template names (none when the hotel module is off). */
    public static function templateNames($business_id)
    {
        if (! Hotel::enabled($business_id)) {
            return [];
        }

        return array_map(fn ($k) => self::templateName($business_id, $k), self::KINDS);
    }

    public static function account($business_id)
    {
        return ClinicWhatsApp::account($business_id);
    }

    /** The hotel can send on WhatsApp at all. */
    public static function ready($business_id)
    {
        $acc = self::account($business_id);

        return $acc && $acc->ready() && Hotel::enabled($business_id);
    }

    public static function sends($business_id, $kind)
    {
        return self::ready($business_id) && ! empty(self::cfg($business_id)['wa_send'][$kind]);
    }

    /** Is every message switched on approved in the default language? (the set-up checklist) */
    public static function templatesReady($acc)
    {
        $cfg = self::cfg($acc->business_id);
        foreach (self::KINDS as $kind) {
            if (! empty($cfg['wa_send'][$kind]) && $acc->templateStatus(self::templateName($acc->business_id, $kind), $acc->language) !== 'APPROVED') {
                return false;
            }
        }

        return true;
    }

    /* ------------------------------------------------------------------ the guest */

    /** The guest's WhatsApp number: the one they wrote from, else the booking's phone. */
    public static function number(HotelReservation $res)
    {
        if ($res->wa_number) {
            return $res->wa_number;
        }
        $res->loadMissing('contact');

        return ClinicWhatsApp::waNumber($res->business_id, optional($res->contact)->mobile);
    }

    public static function stopped($business_id, $number)
    {
        return $number && in_array((string) $number, self::cfg($business_id)['wa_stopped'], true);
    }

    /** May this stay receive automatic messages? */
    public static function mayMessage(HotelReservation $res)
    {
        $to = self::number($res);

        return $res->wa_opt_in && $to && ! self::stopped($res->business_id, $to) && empty($res->group_id) && $res->source !== 'eride';
    }

    public static function lang(HotelReservation $res, $acc = null)
    {
        if (in_array($res->wa_lang, ['en', 'fr'], true)) {
            return $res->wa_lang;
        }
        $acc = $acc ?: self::account($res->business_id);

        return $acc && in_array($acc->language, ['en', 'fr'], true) ? $acc->language : 'fr';
    }

    /** "STOP": no more automatic messages to that number (its stays, and stays to come). */
    public static function stop($business_id, $number)
    {
        try {
            if (! Hotel::enabled($business_id) || ! $number) {
                return false;
            }
            $stopped = self::cfg($business_id)['wa_stopped'];
            if (! in_array($number, $stopped, true)) {
                $stopped[] = (string) $number;
                Hotel::saveSettings($business_id, ['wa_stopped' => array_slice($stopped, -2000)]);
            }
            $ids = self::contactsByNumber($business_id, $number)->pluck('id')->all();
            HotelReservation::where('business_id', $business_id)
                ->where(fn ($q) => $q->where('wa_number', $number)->orWhereIn('contact_id', $ids ?: [0]))
                ->update(['wa_opt_in' => 0]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Hotel WhatsApp stop failed', ['business_id' => $business_id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** The front desk switches the messages on or off for a stay (on: the number is taken off the STOP list). */
    public static function setOptIn(HotelReservation $res, $on)
    {
        $res->wa_opt_in = $on ? 1 : 0;
        if ($on) {
            $to = self::number($res);
            $stopped = self::cfg($res->business_id)['wa_stopped'];
            if ($to && in_array($to, $stopped, true)) {
                Hotel::saveSettings($res->business_id, ['wa_stopped' => array_values(array_diff($stopped, [$to]))]);
            }
        }
        $res->save();
    }

    /** Customers of the business whose mobile is this WhatsApp number. */
    public static function contactsByNumber($business_id, $wa_number)
    {
        $tail = substr((string) $wa_number, -9);
        if (strlen($tail) < 8) {
            return collect();
        }

        return Contact::where('business_id', $business_id)->whereIn('type', ['customer', 'both'])
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(mobile, ' ', ''), '-', ''), '.', ''), '+', '') LIKE ?", ['%'.$tail])
            ->orderByDesc('id')->get()
            ->filter(fn ($c) => ClinicWhatsApp::waNumber($business_id, $c->mobile) === $wa_number)->values();
    }

    /** The stay in the hotel of whoever writes from this number (the latest one), or null. */
    public static function inHouseFor($business_id, $wa_number)
    {
        $ids = self::contactsByNumber($business_id, $wa_number)->pluck('id')->all();

        return HotelReservation::where('business_id', $business_id)->where('status', 'checked_in')
            ->where(fn ($q) => $q->where('wa_number', $wa_number)->orWhereIn('contact_id', $ids ?: [0]))
            ->with(['room', 'roomType', 'contact'])->orderByDesc('checked_in_at')->orderByDesc('id')->first();
    }

    /** Open bookings (not arrived yet, or in the hotel) of this number, soonest first. */
    public static function bookingsFor($business_id, $wa_number)
    {
        $ids = self::contactsByNumber($business_id, $wa_number)->pluck('id')->all();

        return HotelReservation::where('business_id', $business_id)->whereIn('status', HotelReservation::HOLDING)
            ->where(fn ($q) => $q->where('wa_number', $wa_number)->orWhereIn('contact_id', $ids ?: [0]))
            ->with(['room', 'roomType', 'contact'])->orderBy('arrival')->orderBy('id')->limit(10)->get();
    }

    /* ------------------------------------------------------------------ words */

    public static function money($business_id, $v)
    {
        $v = round((float) $v, 2);
        $sym = trim((string) optional(optional(Business::find($business_id))->currency)->symbol) ?: 'FCFA';
        $txt = number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2, '.', ' ');

        return $txt.' '.$sym;
    }

    public static function day($date, $lang)
    {
        $t = Carbon::parse($date)->locale($lang)->translatedFormat('l j F');

        return $lang === 'en' ? ucfirst($t) : $t;
    }

    /** Meta refuses empty values, line breaks and long runs of spaces in a variable. */
    public static function clean($text)
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

        return $text === '' ? '-' : mb_substr($text, 0, 200);
    }

    /** The guest's first name, as messages greet them. */
    public static function firstName($name)
    {
        $name = trim((string) $name);

        return $name === '' ? '' : (preg_split('/\s+/u', $name)[0] ?? $name);
    }

    public static function render($kind, $lang, array $params)
    {
        return ClinicWhatsApp::renderKey('hotelwa.tpl_'.$kind, $lang, $params);
    }

    /** What the stay still owes: in the hotel, the pay-first figure; before arrival, the nights less what was paid. */
    public static function stillToPay(HotelReservation $res)
    {
        $folio = new HotelFolio();
        if ($res->status === 'checked_in') {
            $cover = $folio->coverage($res);

            return max(0, (float) ($cover['to_collect'] ?? 0), $folio->balance($res));
        }
        if (in_array($res->status, ['tentative', 'confirmed'], true)) {
            return max(0, round($res->nights() * $folio->nightCost($res) - (float) $res->credit, 2));
        }

        return max(0, $folio->balance($res));
    }

    /** The values of a message, in the order of its {{1}}, {{2}}… */
    public static function params(HotelReservation $res, $kind, $lang)
    {
        $res->loadMissing(['contact', 'roomType', 'room']);
        $bid = $res->business_id;
        $cfg = self::cfg($bid);
        $hotel = Business::where('id', $bid)->value('name');
        $name = self::firstName($res->sleeperName()) ?: optional($res->contact)->name;
        switch ($kind) {
            case 'confirmed':
                $p = [$name, $hotel, self::day($res->arrival, $lang), self::day($res->departure, $lang), optional($res->roomType)->name, $res->ref_no,
                    self::money($bid, self::stillToPay($res))];
                break;
            case 'reminder':
                $p = [$name, $hotel, self::day($res->arrival, $lang), $cfg['checkin_time'], $res->ref_no, $cfg['wa_map'] ?: '-'];
                break;
            case 'welcome':
                $p = [$name, $hotel, optional($res->room)->number, self::day($res->departure, $lang), $cfg['checkout_time'], $cfg['wa_wifi'] ?: '-'];
                break;
            case 'checkout':
                $p = [$name, $hotel, $cfg['checkout_time'], self::money($bid, self::stillToPay($res))];
                break;
            case 'thanks':
                $p = [$name, $hotel, self::money($bid, (new HotelFolio())->statement($res)['charges'])];
                break;
            default: // cancelled
                $p = [$name, $res->ref_no, $hotel, self::day($res->arrival, $lang), $res->cancel_reason ?: '-'];
        }

        return array_map([self::class, 'clean'], $p);
    }

    /** Example values of a message, for Meta's template form (it asks for a sample of each variable). */
    public static function sampleParams($business_id, $kind, $lang)
    {
        $hotel = Business::where('id', $business_id)->value('name') ?: 'Hotel';
        $cfg = self::cfg($business_id);
        $d1 = self::day(Carbon::today()->addDays(3), $lang);
        $d2 = self::day(Carbon::today()->addDays(5), $lang);
        $money = self::money($business_id, 30000);

        return array_map([self::class, 'clean'], [
            'confirmed' => ['Jean', $hotel, $d1, $d2, 'Standard', 'RES-0042', $money],
            'reminder' => ['Jean', $hotel, $d1, $cfg['checkin_time'] ?? '14:00', 'RES-0042', $cfg['wa_map'] ?: 'https://maps.google.com/?q=Douala'],
            'welcome' => ['Jean', $hotel, '12', $d2, $cfg['checkout_time'] ?? '12:00', $cfg['wa_wifi'] ?: 'HOTEL-GUEST / 12345678'],
            'checkout' => ['Jean', $hotel, $cfg['checkout_time'] ?? '12:00', $money],
            'thanks' => ['Jean', $hotel, self::money($business_id, 60000)],
            'cancelled' => ['Jean', 'RES-0042', $hotel, $d1, __('hotelwa.reason_lapsed', [], $lang)],
        ][$kind]);
    }

    /* ------------------------------------------------------------------ sending */

    /**
     * Sends one automatic message of a stay, once. Returns the logged message, or null when nothing was
     * sent (switched off, no consent, no number, already sent, outside 24 hours without an approved
     * template). Never throws: WhatsApp must not stop the front desk.
     */
    public static function notify(HotelReservation $res, $kind, $user_id = null, $force = false)
    {
        try {
            $bid = $res->business_id;
            if (! isset(self::STAMP[$kind]) || ! self::sends($bid, $kind) || ! self::mayMessage($res)) {
                return null;
            }
            $col = self::STAMP[$kind];
            if ($res->{$col} && ! $force) {
                return null;
            }
            $acc = self::account($bid);
            $to = self::number($res);
            $lang = self::lang($res, $acc);
            $params = self::params($res, $kind, $lang);
            $text = self::render($kind, $lang, $params);
            $meta = ['kind' => 'hotel_'.$kind, 'contact_id' => $res->contact_id, 'reservation_id' => $res->id, 'created_by' => $user_id, 'body' => $text];
            if (ClinicWhatsApp::canReply($bid, $to)) {
                // the guest wrote in the last 24 hours: a plain message (the departure morning with its two buttons)
                $msg = $kind === 'checkout' && ! empty(self::cfg($bid)['wa_requests'])
                    ? ClinicWhatsApp::sendButtons($acc, $to, $text, [
                        ['id' => 'HTL:EXT', 'title' => __('hotelwa.btn_one_more', [], $lang)],
                        ['id' => 'HTL:BILL', 'title' => __('hotelwa.btn_bill', [], $lang)],
                    ], $meta)
                    : ClinicWhatsApp::sendText($acc, $to, $text, $meta);
            } else {
                $tpl = self::templateName($bid, $kind);
                if ($acc->templateStatus($tpl, $lang) !== 'APPROVED') {
                    return null;
                }
                $msg = ClinicWhatsApp::sendTemplate($acc, $to, $tpl, $lang, $params, $meta + ['template' => $tpl, 'language' => $lang]);
            }
            // tried once: not again every quarter of an hour (a failure shows on the stay page)
            $now = now();
            HotelReservation::where('id', $res->id)->update([$col => $now]);
            $res->setAttribute($col, $now);
            $res->syncOriginalAttribute($col);

            return $msg;
        } catch (\Throwable $e) {
            Log::warning('Hotel WhatsApp message failed', ['reservation_id' => $res->id, 'kind' => $kind, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * A moment of a stay: created | confirmed | cancelled | checked_in | checked_out. $why: why it was
     * cancelled (lapsed: a request nobody confirmed in time). Never throws.
     */
    public static function event(HotelReservation $res, $what, $why = null, $user_id = null)
    {
        try {
            if (! self::ready($res->business_id)) {
                return null;
            }
            switch ($what) {
                case 'created':
                    // a booking made confirmed for a later day (a walk-in is welcomed at check-in instead)
                    if ($res->status === 'confirmed' && ($res->source === 'whatsapp' || $res->arrival->gt(Hotel::today()))) {
                        return self::notify($res, 'confirmed', $user_id);
                    }

                    return null;
                case 'confirmed':
                    return self::notify($res, 'confirmed', $user_id);
                case 'cancelled':
                    if ($res->status !== 'cancelled' || $why === 'released_by_eride') {
                        return null;
                    }
                    if ($why === 'lapsed') {
                        // the guest reads why in their language (the stay keeps the front desk's words)
                        $res->setAttribute('cancel_reason', __('hotelwa.reason_lapsed', [], self::lang($res)));
                        $res->syncOriginalAttribute('cancel_reason');
                    }

                    return self::notify($res, 'cancelled', $user_id);
                case 'checked_in':
                    return self::notify($res, 'welcome', $user_id);
                case 'checked_out':
                    return self::notify($res, 'thanks', $user_id);
            }
        } catch (\Throwable $e) {
            Log::warning('Hotel WhatsApp event failed', ['reservation_id' => $res->id, 'what' => $what, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * The messages that go at a time of day (with the night audit task, every 15 minutes): the day-before
     * reminders from the reminder time, the departure-morning messages from their time until check-out.
     *
     * @return array ['reminder' => n, 'checkout' => n]
     */
    public static function runScheduled($business_id, ?Carbon $now = null)
    {
        $done = ['reminder' => 0, 'checkout' => 0];
        if (! self::ready($business_id)) {
            return $done;
        }
        $now = $now ?: now();
        $cfg = self::cfg($business_id);
        $hm = $now->format('H:i');
        if (! empty($cfg['wa_send']['reminder']) && $hm >= ($cfg['wa_reminder_time'] ?: '18:00')) {
            $tomorrow = $now->copy()->addDay()->toDateString();
            foreach (HotelReservation::where('business_id', $business_id)->where('status', 'confirmed')->whereDate('arrival', $tomorrow)
                ->where('wa_opt_in', 1)->whereNull('wa_reminded_at')->limit(200)->get() as $res) {
                $done['reminder'] += self::notify($res, 'reminder') ? 1 : 0;
            }
        }
        if (! empty($cfg['wa_send']['checkout']) && $hm >= ($cfg['wa_checkout_msg_time'] ?: '08:00') && $hm < ($cfg['checkout_time'] ?: '12:00')) {
            foreach (HotelReservation::where('business_id', $business_id)->where('status', 'checked_in')->whereDate('departure', $now->toDateString())
                ->where('wa_opt_in', 1)->whereNull('wa_checkout_msg_at')->limit(200)->get() as $res) {
                $done['checkout'] += self::notify($res, 'checkout') ? 1 : 0;
            }
        }

        return $done;
    }

    /** A plain message to a guest who wrote in the last 24 hours (Meta's rule). True when it went. */
    public static function sayToGuest($business_id, $number, $text, array $meta = [])
    {
        $acc = self::account($business_id);
        if (! $acc || ! $acc->ready() || ! $number || ! ClinicWhatsApp::canReply($business_id, $number)) {
            return false;
        }

        return ClinicWhatsApp::sendText($acc, $number, $text, $meta + ['kind' => 'hotel_reply'])->status !== 'failed';
    }

    /* ------------------------------------------------------------------ guest requests */

    public static function addRequest($business_id, ?HotelReservation $res, $kind, $details, array $data, $wa_number)
    {
        return HotelGuestRequest::create([
            'business_id' => $business_id,
            'reservation_id' => optional($res)->id,
            'contact_id' => optional($res)->contact_id ?: ($data['contact_id'] ?? null),
            'room_id' => optional($res)->room_id,
            'wa_number' => $wa_number,
            'kind' => in_array($kind, HotelGuestRequest::KINDS, true) ? $kind : 'other',
            'details' => $details !== null && trim((string) $details) !== '' ? mb_substr(trim((string) $details), 0, 500) : null,
            'data' => array_diff_key($data, ['contact_id' => 1]) ?: null,
            'status' => 'open',
        ]);
    }

    /** The kinds of requests this person deals with: the front desk all of them; housekeeping its own and laundry; the pressing laundry. */
    public static function kindsFor($user, $business_id)
    {
        if (! $user) {
            return [];
        }
        if ($user->can('hotel.front_desk') || $user->can('hotel.reservations') || $user->can('hotel.manager')) {
            return HotelGuestRequest::KINDS;
        }
        $k = [];
        if ($user->can('hotel.housekeeping')) {
            $k = array_merge(HotelGuestRequest::HOUSEKEEPING, ['laundry']);
        }
        $mods = (array) optional(Business::find($business_id))->enabled_modules;
        if (in_array('pressing', $mods, true) && $user->can('pressing.counter')) {
            $k[] = 'laundry';
        }

        return array_values(array_unique($k));
    }

    public static function kindLabel($kind, $lang = null)
    {
        return __('hotelwa.kind_'.$kind, [], $lang);
    }

    /**
     * The staff answer a request: done or refused, with what the guest is told (typed, or the usual words).
     * An extension is done only once the stay's departure was moved. Returns [ok, message for the staff].
     */
    public static function finish(HotelGuestRequest $r, $status, $answer, $user_id)
    {
        if ($r->status !== 'open') {
            return [false, __('hotelwa.req_already')];
        }
        $res = $r->reservation_id ? HotelReservation::with(['room', 'contact', 'roomType'])->find($r->reservation_id) : null;
        $data = (array) $r->data;
        if ($status === 'done' && $r->kind === 'extend') {
            $was = $data['departure_was'] ?? null;
            if (! $res || ! $was || $res->departure->toDateString() <= $was) {
                return [false, __('hotelwa.req_extend_first')];
            }
        }
        $bid = $r->business_id;
        $lang = $res ? self::lang($res) : (in_array($data['lang'] ?? null, ['en', 'fr'], true) ? $data['lang']
            : (optional(self::account($bid))->language === 'en' ? 'en' : 'fr'));
        $answer = trim((string) $answer);
        if ($answer === '') {
            $vars = ['room' => optional(optional($res)->room)->number ?: '-', 'until' => $data['until'] ?? '-',
                'fee' => isset($data['fee']) && (float) $data['fee'] > 0 ? self::money($bid, $data['fee']) : __('hotelwa.no_fee', [], $lang),
                'departure' => $res ? self::day($res->departure, $lang) : '-', 'due' => $res ? self::money($bid, self::stillToPay($res)) : '-'];
            $key = $status === 'refused' ? 'hotelwa.refused_any' : 'hotelwa.done_'.$r->kind;
            $answer = \Illuminate\Support\Facades\Lang::has($key, $lang) ? __($key, $vars, $lang) : __('hotelwa.done_other', $vars, $lang);
        } elseif ($status === 'refused') {
            $answer = __('hotelwa.refused_with', ['reason' => $answer], $lang);
        }
        $r->status = $status === 'refused' ? 'refused' : 'done';
        $r->answer = mb_substr($answer, 0, 500);
        $r->done_by = $user_id;
        $r->done_at = now();
        $sent = false;
        if ($r->kind !== 'cancel' && $r->wa_number) {
            $sent = self::sayToGuest($bid, $r->wa_number, $answer, ['contact_id' => $r->contact_id, 'reservation_id' => $r->reservation_id, 'created_by' => $user_id]);
        }
        $r->answer_sent = $sent;
        $r->save();

        return [true, $r->kind === 'cancel' ? __('hotelwa.req_seen_ok') : ($sent ? __('hotelwa.req_done_sent') : __('hotelwa.req_done_not_sent'))];
    }

    /** Open requests this person deals with, oldest first. */
    public static function openFor($user, $business_id, $limit = 100)
    {
        $kinds = self::kindsFor($user, $business_id);
        if (! $kinds) {
            return collect();
        }

        return HotelGuestRequest::forBusiness($business_id)->where('status', 'open')->whereIn('kind', $kinds)
            ->with(['room', 'contact', 'reservation'])->orderBy('id')->limit($limit)->get();
    }

    /* ------------------------------------------------------------------ the activity bubble */

    /** Is the bubble's hotel WhatsApp part for this person? */
    public static function bubbleOn($user, $business_id)
    {
        try {
            return $user && Hotel::enabled($business_id) && (self::kindsFor($user, $business_id) || $user->can('hotel.manager'));
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function bubble($user, $business_id)
    {
        $items = [];
        $desk = $user->can('hotel.front_desk') || $user->can('hotel.reservations');
        $ago = function ($at) {
            $m = (int) max(0, $at->diffInMinutes(now()));

            return $m < 1 ? __('hotelwa.just_now') : ($m < 60 ? __('hotelwa.min_ago', ['n' => $m]) : __('hotelwa.h_ago', ['n' => intdiv($m, 60)]));
        };
        if ($desk) {
            foreach (HotelReservation::where('business_id', $business_id)->where('status', 'tentative')->whereIn('source', ['whatsapp', 'website'])
                ->with(['contact', 'roomType'])->orderBy('id')->limit(20)->get() as $res) {
                $items[] = [
                    'key' => 'hwb'.$res->id, 'kind' => 'hotel_wa', 'group' => 'now', 'id' => $res->id, 'icon' => 'fa-bed', 'color' => '#16a34a',
                    'title' => __($res->source === 'website' ? 'hsite.bub_booking' : 'hotelwa.bub_booking', ['name' => $res->sleeperName()]),
                    'sub' => implode(' · ', array_filter([optional($res->roomType)->name, $res->arrival->format('d/m').' → '.$res->departure->format('d/m'),
                        $res->wa_pay_at ? __('hotelwa.bub_paid_proof') : null, $ago($res->created_at)])),
                    'tag' => $res->wa_pay_at ? __('hotelwa.bub_tag_proof') : null,
                    'action' => 'link', 'label' => __('hotelwa.bub_open_booking'), 'url' => url('hotel/reservations/'.$res->id),
                    'peek' => __($res->source === 'website' ? 'hsite.bub_peek' : 'hotelwa.bub_peek_booking'),
                ];
            }
        }
        foreach (self::openFor($user, $business_id, 30) as $r) {
            $room = optional($r->room)->number;
            $items[] = [
                'key' => 'hgr'.$r->id, 'kind' => 'hotel_req', 'group' => 'now', 'id' => $r->id, 'icon' => self::icon($r->kind), 'color' => '#0e7490',
                'title' => ($room ? __('hotelwa.bub_room', ['room' => $room]).' · ' : '').self::kindLabel($r->kind),
                'sub' => implode(' · ', array_filter([optional($r->contact)->name ?: ($r->wa_number ? '+'.$r->wa_number : null),
                    $r->details ? \Illuminate\Support\Str::limit($r->details, 60) : null, $ago($r->created_at)])),
                'action' => 'link', 'label' => __('hotelwa.bub_open_req'), 'url' => url('hotel/requests').'#hr'.$r->id,
                'peek' => __('hotelwa.bub_peek_req'),
            ];
        }
        if ($user->can('hotel.manager')) {
            foreach (HotelReservation::where('business_id', $business_id)->whereNotNull('wa_rating')->where('wa_rating', '<=', 3)
                ->whereNull('wa_rating_seen_at')->with('contact')->orderByDesc('wa_rated_at')->limit(10)->get() as $res) {
                $items[] = [
                    'key' => 'hrt'.$res->id, 'kind' => 'hotel_rating', 'group' => 'progress', 'id' => $res->id, 'icon' => 'fa-star-half-alt', 'color' => '#b54708',
                    'title' => __('hotelwa.bub_rating', ['name' => optional($res->contact)->name, 'n' => $res->wa_rating]),
                    'sub' => $res->wa_comment ? \Illuminate\Support\Str::limit($res->wa_comment, 80) : $res->ref_no,
                    'action' => 'link', 'label' => __('hotelwa.bub_open_rating'), 'url' => url('hotel/requests?tab=ratings').'#rt'.$res->id,
                    'peek' => __('hotelwa.bub_peek_rating'), 'snooze' => true,
                ];
            }
        }

        return $items;
    }

    public static function icon($kind)
    {
        return ['towels' => 'fa-bath', 'cleaning' => 'fa-broom', 'supplies' => 'fa-pump-soap', 'laundry' => 'fa-tshirt', 'food' => 'fa-utensils',
            'late_checkout' => 'fa-clock', 'extend' => 'fa-calendar-plus', 'cancel' => 'fa-calendar-times'][$kind] ?? 'fa-comment-dots';
    }
}
