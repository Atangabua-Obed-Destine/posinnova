<?php

namespace App\Utils;

use App\Business;
use App\ClinicWaSession;
use App\ClinicWhatsappAccount;
use App\ClinicWhatsappMessage;
use App\HotelGuestRequest;
use App\HotelReservation;
use App\HotelRoom;
use App\HotelRoomType;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * The hotel's WhatsApp chat (buttons and lists), on the business's one WhatsApp number:
 *
 *  - book a room: arrival, nights, people, a room type that is free (price per night and total), the
 *    name, then a booking "to confirm" (tentative, source whatsapp) held for the hotel's hold time. The
 *    front desk confirms it (activity bubble); with a deposit rule the guest is told how much to send by
 *    Mobile Money, and their reference or screenshot is kept on the booking for the front desk;
 *  - my bookings: see them, cancel one with no money on it;
 *  - in the hotel: towels, cleaning, soap / toilet paper, laundry, food, late check-out, one more night,
 *    the bill, anything else: each request goes to the staff who do it (App\Utils\HotelWhatsApp) and the
 *    guest is told when it is done;
 *  - after the stay: the rating 1-5 (and a comment) answering the thanks message.
 * Conversation state lives in clinic_wa_sessions (states "h:…", 30 minutes). Never throws: on an error
 * the message is left for a person.
 */
class HotelWhatsAppBot
{
    const TTL_MINUTES = 30;

    const MAX_REPLIES = 60;

    /** The hotel takes WhatsApp messages: the module on and the WhatsApp connection switched on. */
    public static function enabled(ClinicWhatsappAccount $acc)
    {
        try {
            return $acc->enabled && Hotel::enabled($acc->business_id);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Takes one message. True: handled here; false: for the clinic's bot and inbox. */
    public static function handle(ClinicWhatsappAccount $acc, $from, $text, $payload, $type, ClinicWhatsappMessage $in, array $m = [])
    {
        try {
            $bid = $acc->business_id;
            $cfg = HotelWhatsApp::cfg($bid);
            $session = ClinicWaSession::current($bid, $from);
            if ($session && ! str_starts_with((string) $session->state, 'h:')) {
                return false; // a clinic chat in progress
            }
            $t = trim((string) $text);
            $id = (string) $payload;
            $stay = HotelWhatsApp::inHouseFor($bid, $from);

            // a picture or a PDF: the proof of a deposit for a booking waiting for the front desk
            if (in_array($type, ['image', 'document'], true)) {
                $res = self::awaitingDeposit($bid, $from);
                if ($res) {
                    return self::proof($acc, $res, $from, trim((string) ($m[$type]['caption'] ?? '')) ?: null, $m[$type]['id'] ?? null);
                }
                if ($session) {
                    return self::say($acc, $session, __('hotelwa.bot_text_only', [], self::lang($acc, $session)));
                }
                if (! $stay && self::isClinic($bid)) {
                    return false;
                }

                return self::keepMessage($acc, $from, $stay, '['.__('hotelwa.a_'.$type).']', null, $m[$type]['id'] ?? null);
            }

            // a language asked for by name: the menu again in that language
            $want = self::langWord($t);
            if ($want) {
                $s = self::fresh($bid, $from, $want);

                return $stay && $cfg['wa_requests'] ? self::stayMenu($acc, $s, $stay) : self::menu($acc, $s);
            }

            if ($session) {
                if ((int) $session->replies >= self::MAX_REPLIES) {
                    return true; // stays quiet until the conversation expires
                }

                return self::route($acc, $session, $t, $id, $stay);
            }

            // the rating after the stay, answering the thanks message
            if (preg_match('/^([1-5])(\s*\/\s*5)?\s*[.!]?$/u', $t, $rm) && ($res = self::recentlyThanked($bid, $from))) {
                return self::rate($acc, $from, $res, (int) $rm[1], $t);
            }
            // a payment reference for a booking waiting for its deposit
            if ($t !== '' && self::looksLikeRef($t) && ($res = self::awaitingDeposit($bid, $from))) {
                return self::proof($acc, $res, $from, $t, null);
            }

            // "ok", "thanks" (after a request was done, say): nothing to do, no menu back
            // (a clinic that is also a hotel: a patient's "ok" stays for the clinic's inbox)
            if ($id === '' && self::isThanks($t) && ($stay || ! self::isClinic($bid))) {
                return true;
            }

            if ($stay && $cfg['wa_requests']) {
                return self::inStay($acc, self::fresh($bid, $from, self::guessLang($t, $stay->wa_lang ?: null)), $stay, $t, $id);
            }

            if ($cfg['wa_bot'] && self::isTrigger($t, $id)) {
                return self::menu($acc, self::fresh($bid, $from, self::guessLang($t)));
            }

            // anything else, in a hotel that is not also a clinic: a message for the front desk
            if (! self::isClinic($bid) && $t !== '') {
                return self::keepMessage($acc, $from, $stay, $t, self::guessLang($t));
            }

            return false;
        } catch (\Throwable $e) {
            Log::warning('Hotel WhatsApp chat error', ['business_id' => $acc->business_id, 'error' => $e->getMessage(), 'line' => $e->getLine()]);

            return false;
        }
    }

    /* ------------------------------------------------------------------ routing */

    private static function route(ClinicWhatsappAccount $acc, ClinicWaSession $s, $t, $id, $stay)
    {
        $lang = self::lang($acc, $s);
        $cfg = HotelWhatsApp::cfg($s->business_id);
        $low = mb_strtolower($t);
        if (in_array($low, ['menu', 'hi', 'hello', 'bonjour', 'bonsoir', 'salut', 'start'], true) || $id === 'HTL:MENU') {
            return $stay && $cfg['wa_requests'] ? self::stayMenu($acc, $s, $stay) : self::menu($acc, $s);
        }
        $d = (array) $s->data;
        if ($id === 'HTL:TALK') {
            self::to($s, 'reception');

            return self::say($acc, $s, __('hotelwa.bot_write_msg', [], $lang));
        }

        switch (substr($s->state, 2)) {
            case 'menu':
                if ($id === 'HTL:BOOK' && $cfg['wa_bot']) {
                    return self::askArrival($acc, $s);
                }
                if ($id === 'HTL:MINE') {
                    return self::mine($acc, $s);
                }

                return self::menu($acc, $s);

            case 'arrival':
                if ($id === 'HTL:ARR:OTHER') {
                    self::to($s, 'arrival_typed');

                    return self::say($acc, $s, __('hotelwa.bot_type_date', [], $lang));
                }
                if (preg_match('/^HTL:ARR:(\d{8})$/', $id, $mm)) {
                    return self::setArrival($acc, $s, Carbon::createFromFormat('Ymd', $mm[1])->toDateString());
                }
                if ($t !== '' && ($date = self::parseGuestDate($t))) {
                    return self::setArrival($acc, $s, $date);
                }

                return self::askArrival($acc, $s);

            case 'arrival_typed':
                $date = self::parseGuestDate($t);
                if (! $date) {
                    return self::say($acc, $s, __('hotelwa.bot_bad_date', [], $lang));
                }

                return self::setArrival($acc, $s, $date);

            case 'nights':
                if ($id === 'HTL:N:MORE') {
                    self::to($s, 'nights_typed');

                    return self::say($acc, $s, __('hotelwa.bot_type_nights', [], $lang));
                }
                if (preg_match('/^HTL:N:(\d{1,2})$/', $id, $mm)) {
                    return self::setNights($acc, $s, (int) $mm[1]);
                }
                if (preg_match('/^\d{1,2}$/', $t)) {
                    return self::setNights($acc, $s, (int) $t);
                }

                return self::askNights($acc, $s);

            case 'nights_typed':
                if (! preg_match('/^\d{1,2}$/', $t) || (int) $t < 1 || (int) $t > 60) {
                    return self::say($acc, $s, __('hotelwa.bot_type_nights', [], $lang));
                }

                return self::setNights($acc, $s, (int) $t);

            case 'guests':
                if ($id === 'HTL:G:MORE') {
                    self::to($s, 'guests_typed');

                    return self::say($acc, $s, __('hotelwa.bot_type_guests', [], $lang));
                }
                if (preg_match('/^HTL:G:(\d{1,2})$/', $id, $mm)) {
                    return self::setGuests($acc, $s, (int) $mm[1]);
                }
                if (preg_match('/^\d{1,2}$/', $t)) {
                    return self::setGuests($acc, $s, (int) $t);
                }

                return self::askGuests($acc, $s);

            case 'guests_typed':
                if (! preg_match('/^\d{1,2}$/', $t) || (int) $t < 1 || (int) $t > 30) {
                    return self::say($acc, $s, __('hotelwa.bot_type_guests', [], $lang));
                }

                return self::setGuests($acc, $s, (int) $t);

            case 'type':
                if ($id === 'HTL:DATES') {
                    return self::askArrival($acc, $s);
                }
                if (preg_match('/^HTL:T:(\d+):(room_only|bb)$/', $id, $mm)) {
                    return self::setType($acc, $s, (int) $mm[1], $mm[2]);
                }

                return self::askType($acc, $s);

            case 'name_pick':
                if ($id === 'HTL:NAME:SAME' && ! empty($d['known_name'])) {
                    self::to($s, 'confirm', ['name' => $d['known_name']]);

                    return self::confirm($acc, $s);
                }
                if ($id === 'HTL:NAME:OTHER') {
                    self::to($s, 'name');

                    return self::say($acc, $s, __('hotelwa.bot_ask_name', [], $lang));
                }

                return self::askName($acc, $s);

            case 'name':
                $name = trim(preg_replace('/\s+/u', ' ', $t));
                if (mb_strlen($name) < 2 || preg_match('/^\d+$/', $name)) {
                    return self::say($acc, $s, __('hotelwa.bot_ask_name', [], $lang));
                }
                self::to($s, 'confirm', ['name' => mb_substr($name, 0, 150)]);

                return self::confirm($acc, $s);

            case 'confirm':
                if ($id === 'HTL:OK') {
                    return self::book($acc, $s);
                }
                if ($id === 'HTL:DATES') {
                    return self::askArrival($acc, $s);
                }
                if ($id === 'HTL:STOPBOOK') {
                    self::clear($s);

                    return self::out($acc, $s, __('hotelwa.bot_book_dropped', [], $lang));
                }

                return self::confirm($acc, $s);

            case 'mine':
                if (preg_match('/^HTL:RES:(\d+)$/', $id, $mm)) {
                    return self::mineOne($acc, $s, (int) $mm[1]);
                }

                return self::mine($acc, $s);

            case 'mine_one':
                if ($id === 'HTL:CXL') {
                    return self::askCancel($acc, $s);
                }

                return self::menu($acc, $s);

            case 'cancel':
                if ($id === 'HTL:CXL:YES') {
                    return self::doCancel($acc, $s);
                }

                return self::menu($acc, $s);

            case 'reception':
                if ($t === '') {
                    return self::say($acc, $s, __('hotelwa.bot_write_msg', [], $lang));
                }
                self::clear($s);

                return self::keepMessage($acc, $s->wa_number, $stay, $t, $lang);

            case 'stay':
                if (! $stay) {
                    return self::menu($acc, $s);
                }
                if (preg_match('/^HTL:S:([a-z_]+)$/', $id, $mm)) {
                    return self::stayPick($acc, $s, $stay, $mm[1]);
                }

                return self::inStay($acc, $s, $stay, $t, $id);

            case 'food':
            case 'other':
                if (! $stay) {
                    return self::menu($acc, $s);
                }
                if ($t === '') {
                    return self::say($acc, $s, __($s->state === 'h:food' ? 'hotelwa.bot_food_what' : 'hotelwa.bot_write_msg', [], $lang));
                }

                return self::request($acc, $s, $stay, substr($s->state, 2), $t);

            case 'late':
                if ($stay && preg_match('/^HTL:L:(\d{2}:\d{2})$/', $id, $mm)) {
                    return self::request($acc, $s, $stay, 'late_checkout', null, ['until' => $mm[1], 'fee' => self::lateFee($stay, $mm[1])]);
                }

                return $stay ? self::askLate($acc, $s, $stay) : self::menu($acc, $s);

            case 'extend':
                if ($stay && preg_match('/^HTL:X:(\d)$/', $id, $mm)) {
                    return self::confirmExtend($acc, $s, $stay, (int) $mm[1]);
                }

                return $stay ? self::askExtend($acc, $s, $stay) : self::menu($acc, $s);

            case 'extend_ok':
                if ($stay && $id === 'HTL:X:YES') {
                    $n = (int) ($d['nights'] ?? 1);

                    return self::request($acc, $s, $stay, 'extend', null, [
                        'nights' => $n, 'price' => round($n * (new HotelFolio())->nightCost($stay), 2),
                        'departure_was' => $stay->departure->toDateString(), 'new_departure' => $stay->departure->copy()->addDays($n)->toDateString(),
                    ]);
                }
                self::clear($s);

                return self::out($acc, $s, __('hotelwa.bot_ok_nothing', [], $lang));

            case 'comment':
                $res = HotelReservation::where('business_id', $s->business_id)->find((int) ($d['res_id'] ?? 0));
                self::clear($s);
                if ($res && $t !== '') {
                    $res->wa_comment = mb_substr($t, 0, 500);
                    $res->save();

                    return self::out($acc, $s, __('hotelwa.bot_comment_thanks', [], $lang));
                }

                return true;
        }

        return self::menu($acc, $s);
    }

    /* ------------------------------------------------------------------ booking */

    private static function menu(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $cfg = HotelWhatsApp::cfg($s->business_id);
        self::to($s, 'menu');
        $hotel = Business::where('id', $s->business_id)->value('name');
        $btn = [];
        if ($cfg['wa_bot']) {
            $btn[] = ['id' => 'HTL:BOOK', 'title' => __('hotelwa.btn_book', [], $lang)];
        }
        $btn[] = ['id' => 'HTL:MINE', 'title' => __('hotelwa.btn_mine', [], $lang)];
        $btn[] = ['id' => 'HTL:TALK', 'title' => __('hotelwa.btn_talk', [], $lang)];

        return self::buttons($acc, $s, __('hotelwa.bot_welcome', ['hotel' => $hotel], $lang), $btn);
    }

    private static function askArrival(ClinicWhatsappAccount $acc, ClinicWaSession $s, $note = null)
    {
        $lang = self::lang($acc, $s);
        self::note($acc, $s, $note);
        $today = Hotel::today();
        $rows = [];
        for ($i = 0; $i < 9; $i++) {
            $d = $today->copy()->addDays($i);
            $rows[] = ['id' => 'HTL:ARR:'.$d->format('Ymd'), 'title' => $d->copy()->locale($lang)->isoFormat('ddd D MMM'),
                'description' => $i === 0 ? __('hotelwa.today', [], $lang) : ($i === 1 ? __('hotelwa.tomorrow', [], $lang) : null)];
        }
        $rows[] = ['id' => 'HTL:ARR:OTHER', 'title' => __('hotelwa.other_date', [], $lang)];
        self::to($s, 'arrival');

        return self::list($acc, $s, __('hotelwa.bot_when', [], $lang), __('hotelwa.btn_dates', [], $lang), $rows);
    }

    private static function setArrival(ClinicWhatsappAccount $acc, ClinicWaSession $s, $date)
    {
        $lang = self::lang($acc, $s);
        $d = Carbon::parse($date)->startOfDay();
        if ($d->lt(Hotel::today()) || $d->gt(Hotel::today()->addDays(365))) {
            self::to($s, 'arrival_typed');

            return self::say($acc, $s, __('hotelwa.bot_bad_date', [], $lang));
        }
        self::to($s, 'nights', ['arrival' => $d->toDateString()]);

        return self::askNights($acc, $s);
    }

    private static function askNights(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $arr = Carbon::parse($s->data['arrival'] ?? Hotel::today());
        $rows = [];
        foreach (range(1, 7) as $n) {
            $rows[] = ['id' => 'HTL:N:'.$n, 'title' => trans_choice('hotelwa.n_nights', $n, ['n' => $n], $lang),
                'description' => __('hotelwa.leave_on', ['date' => $arr->copy()->addDays($n)->locale($lang)->isoFormat('ddd D MMM')], $lang)];
        }
        $rows[] = ['id' => 'HTL:N:MORE', 'title' => __('hotelwa.more_nights', [], $lang)];
        self::to($s, 'nights');

        return self::list($acc, $s, __('hotelwa.bot_nights', ['date' => $arr->locale($lang)->isoFormat('dddd D MMMM')], $lang), __('hotelwa.btn_nights', [], $lang), $rows);
    }

    private static function setNights(ClinicWhatsappAccount $acc, ClinicWaSession $s, $n)
    {
        if ($n < 1 || $n > 60) {
            return self::askNights($acc, $s);
        }
        self::to($s, 'guests', ['nights' => $n]);

        return self::askGuests($acc, $s);
    }

    private static function askGuests(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        self::to($s, 'guests');

        return self::buttons($acc, $s, __('hotelwa.bot_guests', [], $lang), [
            ['id' => 'HTL:G:1', 'title' => __('hotelwa.one_person', [], $lang)],
            ['id' => 'HTL:G:2', 'title' => __('hotelwa.two_people', [], $lang)],
            ['id' => 'HTL:G:MORE', 'title' => __('hotelwa.more_people', [], $lang)],
        ]);
    }

    private static function setGuests(ClinicWhatsappAccount $acc, ClinicWaSession $s, $n)
    {
        if ($n < 1 || $n > 30) {
            return self::askGuests($acc, $s);
        }
        self::to($s, 'type', ['guests' => $n]);

        return self::askType($acc, $s);
    }

    /** The room types free for the dates and big enough, with the price per night and the total. */
    private static function askType(ClinicWhatsappAccount $acc, ClinicWaSession $s, $note = null)
    {
        $lang = self::lang($acc, $s);
        $bid = $s->business_id;
        $d = (array) $s->data;
        if (empty($d['arrival']) || empty($d['nights'])) {
            return self::askArrival($acc, $s);
        }
        $arr = Carbon::parse($d['arrival']);
        $dep = $arr->copy()->addDays((int) $d['nights']);
        $guests = max(1, (int) ($d['guests'] ?? 1));
        self::note($acc, $s, $note);
        $rows = [];
        $free_any = false;
        foreach (Hotel::availability($bid, $arr, $dep) as $a) {
            if ($a['free'] < 1) {
                continue;
            }
            $free_any = true;
            $type = $a['type'];
            if ((int) $type->capacity < $guests) {
                continue;
            }
            foreach (['room_only', 'bb'] as $plan) {
                if ($plan === 'bb' && ($type->rate_bb === null || (float) $type->rate_bb === (float) $type->rate_room_only)) {
                    continue;
                }
                $night = (float) $type->rateFor($plan) + (float) $type->tourist_tax;
                $rows[] = ['id' => 'HTL:T:'.$type->id.':'.$plan,
                    'title' => mb_substr($type->name.($plan === 'bb' ? ' + '.__('hotelwa.breakfast_short', [], $lang) : ''), 0, 24),
                    'description' => __('hotelwa.type_price', ['night' => HotelWhatsApp::money($bid, $night), 'total' => HotelWhatsApp::money($bid, $night * (int) $d['nights'])], $lang)];
                if (count($rows) >= 10) {
                    break 2;
                }
            }
        }
        if (! $rows) {
            self::to($s, 'type');
            $why = $free_any ? __('hotelwa.bot_too_many', ['n' => $guests], $lang) : __('hotelwa.bot_full', [], $lang);

            return self::buttons($acc, $s, $why, [
                ['id' => 'HTL:DATES', 'title' => __('hotelwa.btn_other_dates', [], $lang)],
                ['id' => 'HTL:TALK', 'title' => __('hotelwa.btn_talk', [], $lang)],
            ]);
        }
        self::to($s, 'type');
        $body = __('hotelwa.bot_types', ['from' => $arr->locale($lang)->isoFormat('ddd D MMM'), 'to' => $dep->locale($lang)->isoFormat('ddd D MMM'),
            'n' => (int) $d['nights'], 'people' => $guests], $lang);

        return self::list($acc, $s, $body, __('hotelwa.btn_rooms', [], $lang), $rows);
    }

    private static function setType(ClinicWhatsappAccount $acc, ClinicWaSession $s, $type_id, $plan)
    {
        $type = HotelRoomType::where('business_id', $s->business_id)->where('is_active', 1)->find($type_id);
        if (! $type) {
            return self::askType($acc, $s);
        }
        self::to($s, 'name_pick', ['type_id' => $type->id, 'plan' => $plan]);

        return self::askName($acc, $s);
    }

    /** "Book as Jean?" when the number is known, else "your name, please". */
    private static function askName(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $known = HotelWhatsApp::contactsByNumber($s->business_id, $s->wa_number)->first();
        if ($known && trim((string) $known->name) !== '') {
            self::to($s, 'name_pick', ['known_name' => $known->name, 'contact_id' => $known->id]);

            return self::buttons($acc, $s, __('hotelwa.bot_name_known', ['name' => $known->name], $lang), [
                ['id' => 'HTL:NAME:SAME', 'title' => mb_substr(__('hotelwa.btn_as', ['name' => HotelWhatsApp::firstName($known->name)], $lang), 0, 20)],
                ['id' => 'HTL:NAME:OTHER', 'title' => __('hotelwa.btn_other_name', [], $lang)],
            ]);
        }
        self::to($s, 'name');

        return self::say($acc, $s, __('hotelwa.bot_ask_name', [], $lang));
    }

    /** What the deposit would be under the hotel's rule. */
    private static function deposit($business_id, $night_cost, $nights)
    {
        $rule = Hotel::settings($business_id)['deposit_rule'] ?? 'first_night';

        return $rule === 'none' ? 0 : round($rule === 'full' ? $night_cost * $nights : $night_cost, 2);
    }

    private static function confirm(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $bid = $s->business_id;
        $d = (array) $s->data;
        $type = HotelRoomType::where('business_id', $bid)->find((int) ($d['type_id'] ?? 0));
        if (! $type || empty($d['arrival']) || empty($d['nights'])) {
            return self::askArrival($acc, $s);
        }
        $arr = Carbon::parse($d['arrival']);
        $n = (int) $d['nights'];
        $plan = ($d['plan'] ?? 'room_only') === 'bb' ? 'bb' : 'room_only';
        $night = (float) $type->rateFor($plan) + (float) $type->tourist_tax;
        $dep = self::deposit($bid, $night, $n);
        self::to($s, 'confirm');
        $body = __('hotelwa.bot_summary', [
            'name' => $d['name'] ?? '', 'type' => $type->name.($plan === 'bb' ? ' + '.__('hotelwa.breakfast_short', [], $lang) : ''),
            'from' => $arr->locale($lang)->isoFormat('ddd D MMM'), 'to' => $arr->copy()->addDays($n)->locale($lang)->isoFormat('ddd D MMM'),
            'n' => $n, 'people' => (int) ($d['guests'] ?? 1), 'night' => HotelWhatsApp::money($bid, $night), 'total' => HotelWhatsApp::money($bid, $night * $n),
        ], $lang).($dep > 0 ? "\n".__('hotelwa.bot_summary_deposit', ['amount' => HotelWhatsApp::money($bid, $dep)], $lang) : '');

        return self::buttons($acc, $s, $body, [
            ['id' => 'HTL:OK', 'title' => __('hotelwa.btn_send_request', [], $lang)],
            ['id' => 'HTL:DATES', 'title' => __('hotelwa.btn_change', [], $lang)],
            ['id' => 'HTL:STOPBOOK', 'title' => __('hotelwa.btn_drop', [], $lang)],
        ]);
    }

    private static function book(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $bid = $s->business_id;
        $d = (array) $s->data;
        $cfg = HotelWhatsApp::cfg($bid);
        if (! $cfg['wa_bot'] || empty($d['type_id']) || empty($d['arrival']) || empty($d['nights'])) {
            return self::menu($acc, $s);
        }
        $owner = Business::where('id', $bid)->value('owner_id');
        $arr = Carbon::parse($d['arrival']);
        $hours = max(0, (int) $cfg['wa_hold_hours']);
        $data = [
            'room_type_id' => (int) $d['type_id'], 'arrival' => $arr->toDateString(), 'departure' => $arr->copy()->addDays((int) $d['nights'])->toDateString(),
            'adults' => max(1, (int) ($d['guests'] ?? 1)), 'rate_plan' => ($d['plan'] ?? 'room_only') === 'bb' ? 'bb' : 'room_only',
            'source' => 'whatsapp', 'status' => 'tentative', 'hold_until' => $hours > 0 ? now()->addHours($hours)->format('Y-m-d H:i:s') : null,
            'notes' => __('hotelwa.note_whatsapp', ['n' => max(1, (int) ($d['guests'] ?? 1))], self::staffLang($acc)),
        ];
        // the guest already known on this number (booking for someone else: that name sleeps there), else a new guest
        $known = HotelWhatsApp::contactsByNumber($bid, $s->wa_number)->first();
        $data += $known ? ['contact_id' => $known->id] : ['name' => (string) ($d['name'] ?? ''), 'mobile' => '+'.$s->wa_number];
        try {
            $res = Hotel::createReservation($bid, $data, $owner);
        } catch (HotelException $e) {
            // taken a moment ago: the free rooms again
            return self::askType($acc, $s, __('hotelwa.bot_taken', [], $lang));
        }
        if ($known && trim((string) ($d['name'] ?? '')) !== '' && mb_strtolower(trim($d['name'])) !== mb_strtolower(trim((string) $known->name))) {
            $res->occupant = mb_substr(trim($d['name']), 0, 150);
        }
        $res->wa_number = $s->wa_number;
        $res->wa_opt_in = 1;
        $res->wa_lang = $lang;
        $res->save();
        self::clear($s);
        $night = (new HotelFolio())->nightCost($res);
        $dep = self::deposit($bid, $night, $res->nights());
        $text = __('hotelwa.bot_booked', ['ref' => $res->ref_no], $lang);
        if ($dep > 0) {
            $text .= "\n\n".(trim((string) $cfg['wa_pay_info']) !== ''
                ? __('hotelwa.bot_pay_how', ['amount' => HotelWhatsApp::money($bid, $dep), 'how' => trim($cfg['wa_pay_info']), 'ref' => $res->ref_no], $lang)
                : __('hotelwa.bot_pay_desk', ['amount' => HotelWhatsApp::money($bid, $dep)], $lang));
        }
        if ($res->hold_until) {
            $text .= "\n\n".__('hotelwa.bot_hold', ['h' => $hours], $lang);
        }

        return self::out($acc, $s, $text, $res->id);
    }

    /* ------------------------------------------------------------------ my bookings */

    private static function mine(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $list = HotelWhatsApp::bookingsFor($s->business_id, $s->wa_number);
        if ($list->isEmpty()) {
            self::clear($s);
            $cfg = HotelWhatsApp::cfg($s->business_id);

            return self::out($acc, $s, __('hotelwa.bot_no_bookings', [], $lang).($cfg['wa_bot'] ? ' '.__('hotelwa.bot_write_book', [], $lang) : ''));
        }
        $rows = $list->map(fn ($r) => ['id' => 'HTL:RES:'.$r->id, 'title' => mb_substr($r->ref_no.' · '.$r->arrival->copy()->locale($lang)->isoFormat('D MMM'), 0, 24),
            'description' => implode(' · ', array_filter([optional($r->roomType)->name, trans_choice('hotelwa.n_nights', $r->nights(), ['n' => $r->nights()], $lang),
                __('hotelwa.st_'.$r->status, [], $lang)]))])->all();
        self::to($s, 'mine');

        return self::list($acc, $s, __('hotelwa.bot_mine', [], $lang), __('hotelwa.btn_bookings', [], $lang), $rows);
    }

    private static function mineOne(ClinicWhatsappAccount $acc, ClinicWaSession $s, $id)
    {
        $lang = self::lang($acc, $s);
        $res = HotelWhatsApp::bookingsFor($s->business_id, $s->wa_number)->firstWhere('id', $id);
        if (! $res) {
            return self::mine($acc, $s);
        }
        $bid = $s->business_id;
        $text = __('hotelwa.bot_booking_detail', [
            'ref' => $res->ref_no, 'type' => optional($res->roomType)->name, 'room' => optional($res->room)->number ?: '-',
            'from' => HotelWhatsApp::day($res->arrival, $lang), 'to' => HotelWhatsApp::day($res->departure, $lang),
            'status' => __('hotelwa.st_'.$res->status, [], $lang), 'due' => HotelWhatsApp::money($bid, HotelWhatsApp::stillToPay($res)),
        ], $lang);
        self::to($s, 'mine_one', ['res_id' => $res->id]);
        if (in_array($res->status, ['tentative', 'confirmed'], true)) {
            return self::buttons($acc, $s, $text, [
                ['id' => 'HTL:CXL', 'title' => __('hotelwa.btn_cancel_booking', [], $lang)],
                ['id' => 'HTL:MENU', 'title' => __('hotelwa.btn_menu', [], $lang)],
            ]);
        }

        return self::buttons($acc, $s, $text, [['id' => 'HTL:MENU', 'title' => __('hotelwa.btn_menu', [], $lang)]]);
    }

    private static function askCancel(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $res = HotelWhatsApp::bookingsFor($s->business_id, $s->wa_number)->firstWhere('id', (int) ($s->data['res_id'] ?? 0));
        if (! $res || ! in_array($res->status, ['tentative', 'confirmed'], true)) {
            return self::menu($acc, $s);
        }
        self::to($s, 'cancel');

        return self::buttons($acc, $s, __('hotelwa.bot_cancel_sure', ['ref' => $res->ref_no, 'date' => HotelWhatsApp::day($res->arrival, $lang)], $lang), [
            ['id' => 'HTL:CXL:YES', 'title' => __('hotelwa.btn_yes_cancel', [], $lang)],
            ['id' => 'HTL:MENU', 'title' => __('hotelwa.btn_keep', [], $lang)],
        ]);
    }

    /** Cancels a booking with no money on it; with money paid, the front desk is asked to sort it out. */
    private static function doCancel(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $lang = self::lang($acc, $s);
        $bid = $s->business_id;
        $res = HotelWhatsApp::bookingsFor($bid, $s->wa_number)->firstWhere('id', (int) ($s->data['res_id'] ?? 0));
        self::clear($s);
        if (! $res || ! in_array($res->status, ['tentative', 'confirmed'], true)) {
            return self::out($acc, $s, __('hotelwa.bot_ok_nothing', [], $lang));
        }
        $paid = (float) $res->credit > 0.004 || (new HotelFolio())->invoices($res)->sum('paid_amount') > 0.004;
        if ($paid) {
            HotelWhatsApp::addRequest($bid, $res, 'cancel', __('hotelwa.req_cancel_paid', [], self::staffLang($acc)), ['lang' => $lang], $s->wa_number);

            return self::out($acc, $s, __('hotelwa.bot_cancel_paid', ['ref' => $res->ref_no], $lang), $res->id);
        }
        // the chat says it: no second "cancelled" message
        HotelReservation::where('id', $res->id)->update(['wa_cancel_msg_at' => now()]);
        $res->refresh();
        Hotel::cancel($res, null, __('hotelwa.reason_guest', [], $lang));
        HotelWhatsApp::addRequest($bid, $res, 'cancel', __('hotelwa.req_cancel_done', [], self::staffLang($acc)), ['lang' => $lang], $s->wa_number);

        return self::out($acc, $s, __('hotelwa.bot_cancel_done', ['ref' => $res->ref_no], $lang), $res->id);
    }

    /* ------------------------------------------------------------------ in the hotel */

    /** What a guest in the hotel writes: a word we know goes straight to it; a sentence goes to the front desk. */
    private static function inStay(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay, $t, $id)
    {
        // a guest writing from their phone: the messages of the stay go to it
        if (! $stay->wa_number || ! $stay->wa_opt_in) {
            $stay->wa_number = $stay->wa_number ?: $s->wa_number;
            $stay->wa_opt_in = 1;
            $stay->wa_lang = $stay->wa_lang ?: self::lang($acc, $s);
            $stay->save();
        }
        if ($id === 'HTL:EXT') {
            return self::askExtend($acc, $s, $stay);
        }
        if ($id === 'HTL:BILL') {
            return self::bill($acc, $s, $stay);
        }
        if (preg_match('/^HTL:S:([a-z_]+)$/', $id, $mm)) {
            return self::stayPick($acc, $s, $stay, $mm[1]);
        }
        $kind = self::keyword($t);
        $words = count(preg_split('/\s+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY));
        if ($kind === 'menu' || ($kind === null && $words < 3)) {
            return self::stayMenu($acc, $s, $stay);
        }
        if ($kind === null) {
            return self::request($acc, $s, $stay, 'other', $t);
        }
        if (in_array($kind, ['towels', 'cleaning', 'supplies', 'laundry'], true) || ($kind === 'food' && $words >= 3)) {
            return self::request($acc, $s, $stay, $kind, $words >= 3 ? $t : null);
        }

        return self::stayPick($acc, $s, $stay, $kind);
    }

    private static function stayMenu(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay)
    {
        $lang = self::lang($acc, $s);
        $rows = [];
        foreach (['towels', 'cleaning', 'supplies', 'laundry', 'food', 'late', 'extend', 'bill', 'other'] as $k) {
            $rows[] = ['id' => 'HTL:S:'.$k, 'title' => mb_substr(__('hotelwa.menu_'.$k, [], $lang), 0, 24), 'description' => __('hotelwa.menu_'.$k.'_d', [], $lang)];
        }
        self::to($s, 'stay');

        return self::list($acc, $s, __('hotelwa.bot_stay_menu', ['name' => HotelWhatsApp::firstName($stay->sleeperName()), 'room' => optional($stay->room)->number], $lang),
            __('hotelwa.btn_ask', [], $lang), $rows);
    }

    private static function stayPick(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay, $k)
    {
        $lang = self::lang($acc, $s);
        switch ($k) {
            case 'towels':
            case 'cleaning':
            case 'supplies':
            case 'laundry':
                return self::request($acc, $s, $stay, $k, null);
            case 'food':
                self::to($s, 'food');

                return self::say($acc, $s, __('hotelwa.bot_food_what', [], $lang));
            case 'late':
                return self::askLate($acc, $s, $stay);
            case 'extend':
                return self::askExtend($acc, $s, $stay);
            case 'bill':
                return self::bill($acc, $s, $stay);
            case 'other':
                self::to($s, 'other');

                return self::say($acc, $s, __('hotelwa.bot_write_msg', [], $lang));
        }

        return self::stayMenu($acc, $s, $stay);
    }

    /** Records the request for the staff and tells the guest. */
    private static function request(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay, $kind, $details, array $data = [])
    {
        $lang = self::lang($acc, $s);
        $data['lang'] = $lang;
        HotelWhatsApp::addRequest($s->business_id, $stay, $kind, $details, $data, $s->wa_number);
        self::clear($s);
        $vars = ['room' => optional($stay->room)->number ?: '-', 'what' => HotelWhatsApp::kindLabel($kind, $lang), 'until' => $data['until'] ?? '',
            'price' => isset($data['price']) ? HotelWhatsApp::money($s->business_id, $data['price']) : '',
            'fee' => ! empty($data['fee']) ? HotelWhatsApp::money($s->business_id, $data['fee']) : __('hotelwa.no_fee', [], $lang)];
        $key = in_array($kind, ['late_checkout', 'extend', 'other'], true) ? 'hotelwa.bot_req_'.$kind : 'hotelwa.bot_req_sent';

        return self::out($acc, $s, __($key, $vars, $lang), $stay->id);
    }

    /** The late check-out fee for leaving at that time on the departure day (the hotel's rule). */
    private static function lateFee(HotelReservation $stay, $until)
    {
        $s = Hotel::settings($stay->business_id);
        if (($s['late_checkout'] ?? 'half') === 'none') {
            return 0;
        }

        return round((float) $stay->rate * ($until > '18:00' ? 1 : 0.5), 2);
    }

    private static function askLate(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay)
    {
        $lang = self::lang($acc, $s);
        $bid = $s->business_id;
        $out = Hotel::settings($bid)['checkout_time'] ?: '12:00';
        $rows = [];
        foreach (['14:00', '16:00', '18:00', '20:00'] as $h) {
            if ($h <= $out) {
                continue;
            }
            $fee = self::lateFee($stay, $h);
            $rows[] = ['id' => 'HTL:L:'.$h, 'title' => __('hotelwa.until', ['time' => $h], $lang),
                'description' => $fee > 0 ? __('hotelwa.fee', ['amount' => HotelWhatsApp::money($bid, $fee)], $lang) : __('hotelwa.no_fee', [], $lang)];
        }
        self::to($s, 'late');

        return self::list($acc, $s, __('hotelwa.bot_late', ['time' => $out, 'date' => HotelWhatsApp::day($stay->departure, $lang)], $lang), __('hotelwa.btn_times', [], $lang), $rows);
    }

    /** One, two or three more nights in the same room, when it is free. */
    private static function askExtend(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay)
    {
        $lang = self::lang($acc, $s);
        $bid = $s->business_id;
        $room = $stay->room_id ? HotelRoom::find($stay->room_id) : null;
        $cost = (new HotelFolio())->nightCost($stay);
        $rows = [];
        foreach ([1, 2, 3] as $n) {
            if (! $room || ! Hotel::roomFree($room, $stay->departure, $stay->departure->copy()->addDays($n), $stay->id)) {
                break;
            }
            $rows[] = ['id' => 'HTL:X:'.$n, 'title' => trans_choice('hotelwa.n_more_nights', $n, ['n' => $n], $lang),
                'description' => __('hotelwa.extend_row', ['amount' => HotelWhatsApp::money($bid, $n * $cost), 'date' => $stay->departure->copy()->addDays($n)->locale($lang)->isoFormat('ddd D MMM')], $lang)];
        }
        if (! $rows) {
            // the room is taken from the departure day: the front desk may find another one
            return self::request($acc, $s, $stay, 'other', __('hotelwa.req_extend_taken', ['date' => $stay->departure->format('d/m')], self::staffLang($acc)));
        }
        self::to($s, 'extend');

        return self::list($acc, $s, __('hotelwa.bot_extend', ['date' => HotelWhatsApp::day($stay->departure, $lang)], $lang), __('hotelwa.btn_nights', [], $lang), $rows);
    }

    private static function confirmExtend(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay, $n)
    {
        $lang = self::lang($acc, $s);
        $n = max(1, min(3, $n));
        $price = $n * (new HotelFolio())->nightCost($stay);
        self::to($s, 'extend_ok', ['nights' => $n]);

        return self::buttons($acc, $s, __('hotelwa.bot_extend_sure', ['n' => $n, 'amount' => HotelWhatsApp::money($s->business_id, $price),
            'date' => HotelWhatsApp::day($stay->departure->copy()->addDays($n), $lang)], $lang), [
            ['id' => 'HTL:X:YES', 'title' => __('hotelwa.btn_yes_please', [], $lang)],
            ['id' => 'HTL:X:NO', 'title' => __('hotelwa.btn_no', [], $lang)],
        ]);
    }

    private static function bill(ClinicWhatsappAccount $acc, ClinicWaSession $s, HotelReservation $stay)
    {
        $lang = self::lang($acc, $s);
        $bid = $s->business_id;
        $folio = new HotelFolio();
        $st = $folio->statement($stay);
        $cover = $folio->coverage($stay);
        $text = __('hotelwa.bot_bill', [
            'room' => optional($stay->room)->number ?: '-', 'ref' => $stay->ref_no,
            'charges' => HotelWhatsApp::money($bid, $st['charges']), 'paid' => HotelWhatsApp::money($bid, $st['payments']),
            'due' => HotelWhatsApp::money($bid, HotelWhatsApp::stillToPay($stay)),
        ], $lang);
        if ($cover && $cover['paid_until']) {
            $text .= "\n".__('hotelwa.bot_paid_until', ['date' => HotelWhatsApp::day(Carbon::parse($cover['paid_until'])->addDay(), $lang)], $lang);
        }
        self::clear($s);

        return self::out($acc, $s, $text, $stay->id);
    }

    /* ------------------------------------------------------------------ after the stay, deposits, messages */

    /** A stay that got the thanks message in the last 7 days and has no rating yet. */
    private static function recentlyThanked($business_id, $from)
    {
        $ids = HotelWhatsApp::contactsByNumber($business_id, $from)->pluck('id')->all();

        return HotelReservation::where('business_id', $business_id)->where('status', 'checked_out')->whereNull('wa_rating')
            ->where('wa_thanked_at', '>=', now()->subDays(7))
            ->where(fn ($q) => $q->where('wa_number', $from)->orWhereIn('contact_id', $ids ?: [0]))
            ->orderByDesc('wa_thanked_at')->first();
    }

    private static function rate(ClinicWhatsappAccount $acc, $from, HotelReservation $res, $n, $t)
    {
        $res->wa_rating = $n;
        $res->wa_rated_at = now();
        $res->save();
        $s = self::fresh($res->business_id, $from, HotelWhatsApp::lang($res, $acc));
        self::to($s, 'comment', ['res_id' => $res->id]);

        return self::say($acc, $s, __($n >= 4 ? 'hotelwa.bot_rated_good' : 'hotelwa.bot_rated_low', [], self::lang($acc, $s)));
    }

    /** The latest WhatsApp booking of this number still waiting for the front desk, with nothing paid yet. */
    private static function awaitingDeposit($business_id, $from)
    {
        if ((Hotel::settings($business_id)['deposit_rule'] ?? 'first_night') === 'none') {
            return null;
        }

        return HotelReservation::where('business_id', $business_id)->where('status', 'tentative')->where('source', 'whatsapp')
            ->where('wa_number', $from)->where('credit', '<=', 0)->orderByDesc('id')->first();
    }

    private static function looksLikeRef($t)
    {
        return (bool) (preg_match('/\d{6,}/', $t) || preg_match('/\b(?=[A-Z0-9.]*\d)(?=[A-Z0-9.]*[A-Z])[A-Z0-9.]{8,}\b/i', $t));
    }

    private static function proof(ClinicWhatsappAccount $acc, HotelReservation $res, $from, $ref, $media_id)
    {
        $lang = HotelWhatsApp::lang($res, $acc);
        if ($media_id) {
            $path = ClinicWhatsApp::downloadMedia($acc, $media_id, 'hotel_wa/'.$res->business_id);
            if ($path) {
                $res->wa_pay_media = $path;
            }
        }
        if ($ref) {
            $res->wa_pay_ref = mb_substr(trim(($res->wa_pay_ref ? $res->wa_pay_ref.' | ' : '').$ref), 0, 191);
        }
        $res->wa_pay_at = now();
        $res->save();
        ClinicWhatsApp::sendText($acc, $from, __('hotelwa.bot_proof_thanks', ['ref' => $res->ref_no], $lang),
            ['kind' => 'hotel_bot', 'contact_id' => $res->contact_id, 'reservation_id' => $res->id]);

        return true;
    }

    /** A message for the front desk (the requests page), and a short "we have it" to the person. */
    private static function keepMessage(ClinicWhatsappAccount $acc, $from, $stay, $t, $lang = null, $media_id = null)
    {
        $bid = $acc->business_id;
        $lang = $lang ?: ($stay ? HotelWhatsApp::lang($stay, $acc) : (in_array($acc->language, ['en', 'fr'], true) ? $acc->language : 'fr'));
        $contact = $stay ? null : HotelWhatsApp::contactsByNumber($bid, $from)->first();
        $data = ['lang' => $lang] + ($contact ? ['contact_id' => $contact->id] : []);
        if ($media_id && ($path = ClinicWhatsApp::downloadMedia($acc, $media_id, 'hotel_wa/'.$bid))) {
            $data['media'] = $path;
        }
        // several lines in a row from the same person: one request, the lines added to it
        $open = HotelGuestRequest::forBusiness($bid)->where('status', 'open')->whereIn('kind', ['message', 'other'])->where('wa_number', $from)
            ->where('updated_at', '>=', now()->subMinutes(30))->orderByDesc('id')->first();
        if ($open) {
            $open->details = mb_substr(trim(($open->details ? $open->details."\n" : '').$t), 0, 500);
            if (! empty($data['media'])) {
                $open->data = array_merge((array) $open->data, ['media' => $data['media']]);
            }
            $open->save();

            return true;
        }
        HotelWhatsApp::addRequest($bid, $stay, $stay ? 'other' : 'message', $t, $data, $from);
        $cfg = HotelWhatsApp::cfg($bid);
        ClinicWhatsApp::sendText($acc, $from, __('hotelwa.bot_msg_kept', [], $lang).($cfg['wa_bot'] && ! $stay ? ' '.__('hotelwa.bot_write_book', [], $lang) : ''),
            ['kind' => 'hotel_bot', 'contact_id' => optional($stay)->contact_id ?: optional($contact)->id, 'reservation_id' => optional($stay)->id]);

        return true;
    }

    /* ------------------------------------------------------------------ words */

    /** What a guest in the hotel asks for, from the words they use (English and French). */
    private static function keyword($t)
    {
        $t = ' '.mb_strtolower(trim((string) $t)).' ';
        $map = [
            'menu' => ['/^\s*(menu|hi|hello|hey|bonjour|bonsoir|salut|good (morning|evening|afternoon))\s*[.!]?\s*$/u'],
            'towels' => ['/towel/u', '/serviette/u'],
            'cleaning' => ['/\bclean/u', '/m[ée]nage/u', '/nettoy/u'],
            'supplies' => ['/\bsoap/u', '/savon/u', '/toilet paper/u', '/papier/u', '/\bwater\b/u', '/\beau\b/u', '/shampo/u'],
            'laundry' => ['/laundry/u', '/\blinge/u', '/pressing/u', '/lessive/u', '/repass/u', '/\biron/u', '/wash my/u'],
            'food' => ['/\bfood\b/u', '/\beat\b/u', '/hungry/u', '/manger/u', '/repas/u', '/restaurant/u', '/\bdrink/u', '/boisson/u', '/breakfast/u', '/petit[- ]d[ée]j/u', '/\bdinner/u', '/d[îi]ner/u', '/\blunch/u', '/d[ée]jeuner/u'],
            'late' => ['/late check/u', '/check[- ]?out late/u', '/\btard\b/u', '/plus tard/u'],
            'extend' => ['/extend/u', '/prolong/u', '/one more night/u', '/another night/u', '/une nuit de plus/u', '/encore une nuit/u', '/rester/u', '/stay longer/u'],
            'bill' => ['/\bbill\b/u', '/facture/u', '/\bnote\b/u', '/addition/u', '/how much/u', '/combien/u', '/balance/u', '/\bsolde/u'],
        ];
        foreach ($map as $kind => $patterns) {
            foreach ($patterns as $p) {
                if (preg_match($p, $t)) {
                    return $kind;
                }
            }
        }

        return null;
    }

    private static function isTrigger($t, $id)
    {
        if (str_starts_with((string) $id, 'HTL:')) {
            return true;
        }
        $t = mb_strtolower(trim((string) $t));
        if ($t === '') {
            return false;
        }
        foreach (['book', 'reserv', 'réserv', 'room', 'chambre', 'price', 'prix', 'tarif', 'available', 'disponib'] as $kw) {
            if (str_contains($t, $kw)) {
                return true;
            }
        }

        return (bool) preg_match('/^(hi|hello|hey|bonjour|bonsoir|salut|menu|start|good (morning|evening|afternoon))\b/u', $t);
    }

    private static function isThanks($t)
    {
        return (bool) preg_match('/^(ok|okay|oki|merci( beaucoup)?|thanks?( you)?|thank you( very much)?|d\'?accord|bien reçu|noted|👍|🙏)\s*[.!]*$/iu', trim((string) $t));
    }

    /** "English" / "Français" typed on its own. */
    private static function langWord($t)
    {
        $t = mb_strtolower(trim((string) $t));
        if (in_array($t, ['english', 'anglais', 'en', 'eng'], true)) {
            return 'en';
        }
        if (in_array($t, ['français', 'francais', 'french', 'fr'], true)) {
            return 'fr';
        }

        return null;
    }

    /** The language of a first message, when it says something. */
    private static function guessLang($t, $default = null)
    {
        $t = ' '.mb_strtolower((string) $t).' ';
        if (preg_match('/\b(bonjour|bonsoir|salut|réserv|reserver|chambre|je |voudrais|svp|merci|serviette|ménage|linge|facture|nuit)/u', $t)) {
            return 'fr';
        }
        if (preg_match('/\b(hi|hello|hey|good|book|room|please|want|need|towel|clean|laundry|bill|night|thanks)\b/u', $t)) {
            return 'en';
        }

        return $default;
    }

    /** A date the guest typed: 25/12, 25/12/2026, 25-12, 2026-12-25, today, tomorrow… */
    public static function parseGuestDate($t)
    {
        $t = mb_strtolower(trim((string) $t));
        $today = Hotel::today();
        if (in_array($t, ['today', "aujourd'hui", 'aujourdhui', 'ce soir', 'tonight'], true)) {
            return $today->toDateString();
        }
        if (in_array($t, ['tomorrow', 'demain'], true)) {
            return $today->copy()->addDay()->toDateString();
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $t, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
        } elseif (preg_match('#^(\d{1,2})[/.\- ](\d{1,2})(?:[/.\- ](\d{2,4}))?$#', $t, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = isset($m[3]) ? (int) $m[3] : null;
            if ($y !== null && $y < 100) {
                $y += 2000;
            }
        } else {
            return null;
        }
        if (! checkdate($mo, $d, $y ?? (int) $today->year)) {
            return null;
        }
        $date = Carbon::create($y ?? $today->year, $mo, $d)->startOfDay();
        if ($y === null && $date->lt($today)) {
            $date->addYear(); // "05/01" typed in December: next January
        }

        return $date->toDateString();
    }

    private static function isClinic($business_id)
    {
        $raw = Business::where('id', $business_id)->value('enabled_modules');
        $mods = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);

        return in_array('hospital', $mods, true);
    }

    /* ------------------------------------------------------------------ the conversation */

    private static function lang(ClinicWhatsappAccount $acc, ClinicWaSession $s)
    {
        $l = $s->data['lang'] ?? null;

        return in_array($l, ['en', 'fr'], true) ? $l : (in_array($acc->language, ['en', 'fr'], true) ? $acc->language : 'fr');
    }

    /** The language of the notes the staff read: the business's WhatsApp language. */
    private static function staffLang(ClinicWhatsappAccount $acc)
    {
        return in_array($acc->language, ['en', 'fr'], true) ? $acc->language : 'fr';
    }

    private static function fresh($business_id, $from, $lang = null)
    {
        $data = in_array($lang, ['en', 'fr'], true) ? ['lang' => $lang] : [];

        return ClinicWaSession::updateOrCreate(['business_id' => $business_id, 'wa_number' => $from],
            ['contact_id' => null, 'state' => 'h:menu', 'data' => $data, 'replies' => 0, 'expires_at' => now()->addMinutes(self::TTL_MINUTES)]);
    }

    private static function to(ClinicWaSession $s, $state, array $data = [])
    {
        $s->state = 'h:'.$state;
        $s->data = array_merge((array) $s->data, $data);
        $s->expires_at = now()->addMinutes(self::TTL_MINUTES);
        $s->save();

        return true;
    }

    private static function clear(ClinicWaSession $s)
    {
        if ($s->exists) {
            $s->delete();
        }
    }

    private static function used(ClinicWaSession $s)
    {
        if ($s->exists) {
            $s->replies = (int) $s->replies + 1;
            $s->save();
        }
    }

    private static function meta(ClinicWaSession $s, $res_id = null)
    {
        return ['kind' => 'hotel_bot', 'contact_id' => $s->contact_id] + ($res_id ? ['reservation_id' => $res_id] : []);
    }

    private static function buttons(ClinicWhatsappAccount $acc, ClinicWaSession $s, $body, array $buttons)
    {
        self::used($s);
        ClinicWhatsApp::sendButtons($acc, $s->wa_number, $body, $buttons, self::meta($s));

        return true;
    }

    private static function list(ClinicWhatsappAccount $acc, ClinicWaSession $s, $body, $label, array $rows)
    {
        self::used($s);
        ClinicWhatsApp::sendList($acc, $s->wa_number, $body, $label, $rows, self::meta($s));

        return true;
    }

    private static function say(ClinicWhatsappAccount $acc, ClinicWaSession $s, $text)
    {
        self::used($s);
        ClinicWhatsApp::sendText($acc, $s->wa_number, $text, self::meta($s));

        return true;
    }

    private static function note(ClinicWhatsappAccount $acc, ClinicWaSession $s, $note)
    {
        if ($note) {
            self::say($acc, $s, $note);
        }
    }

    /** The last message of a conversation (already cleared). */
    private static function out(ClinicWhatsappAccount $acc, ClinicWaSession $s, $text, $res_id = null)
    {
        ClinicWhatsApp::sendText($acc, $s->wa_number, $text, self::meta($s, $res_id));

        return true;
    }
}
