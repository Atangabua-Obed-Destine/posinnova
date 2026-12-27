<?php

namespace App\Utils;

use App\Business;
use App\HallBooking;

/**
 * PosInnova halls: what the customer is told on WhatsApp, in their language: the quotation, the date confirmed, the rest to
 * pay before the event, thank you. "Confirmed" and "reminder" go by themselves when the business has its WhatsApp account
 * and Meta approved the template; without it every text is ready behind a button (a wa.me link).
 */
class HallWhatsApp
{
    const KINDS = ['quote', 'confirmed', 'reminder', 'thanks'];

    const AUTO = ['confirmed', 'reminder'];

    /** {{1}} name, {{2}} the house, {{3}} hall, {{4}} when, {{5}} amount, {{6}} the page of the booking */
    public static function params(HallBooking $b, $kind): array
    {
        $f = HallMoney::figures($b);
        $was = app()->getLocale();
        app()->setLocale($b->lang);
        try {
            return [optional($b->contact)->name, Business::where('id', $b->business_id)->value('name'), $b->hall->name, Halls::when($b, $b->lang),
                HotelSite::money($b->business_id, $kind === 'quote' ? $f['total'] : $f['left']), self::page($b)];
        } finally {
            app()->setLocale($was);
        }
    }

    /** The page of the booking, without an account. */
    public static function page(HallBooking $b): string
    {
        return BusinessHost::base() !== '' ? BusinessHost::mainUrl('/hall/'.$b->token) : url('hall/'.$b->token);
    }

    public static function text(HallBooking $b, $kind): string
    {
        $text = __('halls.wa_'.$kind, [], $b->lang);
        foreach (self::params($b, $kind) as $i => $p) {
            $text = str_replace('{{'.($i + 1).'}}', trim((string) $p), $text);
        }

        return $text;
    }

    public static function number(HallBooking $b): ?string
    {
        return ClinicWhatsApp::waNumber($b->business_id, $b->phone ?: optional($b->contact)->mobile) ?: null;
    }

    public static function link(HallBooking $b, $kind): ?string
    {
        $to = self::number($b);

        return $to ? 'https://wa.me/'.$to.'?text='.rawurlencode(self::text($b, $kind)) : null;
    }

    public static function canSend($business_id, $kind, $lang): bool
    {
        $s = Halls::settings($business_id);
        $acc = ClinicWhatsApp::account($business_id);
        if (! in_array($kind, self::AUTO, true) || ! $acc || ! $acc->ready() || empty($s['send_'.$kind]) || empty($s['tpl_'.$kind])) {
            return false;
        }
        $status = $acc->templateStatus($s['tpl_'.$kind], $lang);

        return $status === null || strtoupper((string) $status) === 'APPROVED';
    }

    /** Never stops the work of the desk: null when it did not go. */
    public static function send(HallBooking $b, $kind, $user_id = null)
    {
        try {
            $to = self::number($b);
            if (! $to || ! self::canSend($b->business_id, $kind, $b->lang)) {
                return null;
            }
            $params = array_map(fn ($p) => trim(preg_replace('/\s+/u', ' ', (string) $p)) ?: '-', self::params($b, $kind));
            $msg = ClinicWhatsApp::sendTemplate(ClinicWhatsApp::account($b->business_id), $to, Halls::settings($b->business_id)['tpl_'.$kind], $b->lang, $params,
                ['kind' => 'hall_'.$kind, 'contact_id' => $b->contact_id, 'created_by' => $user_id, 'body' => self::text($b, $kind)]);
            if ($msg && $msg->status !== 'failed') {
                Halls::log($b, 'told', ['kind' => $kind], $user_id);

                return $msg;
            }
        } catch (\Throwable $e) {
            \Log::warning('Halls WhatsApp: '.$e->getMessage());
        }

        return null;
    }

    /** The rest is asked a day before it is due: once, in the daytime, only when something is left to pay. */
    public static function sendReminders($business_id): int
    {
        if (now()->hour < 8 || now()->hour >= 20 || (! self::canSend($business_id, 'reminder', 'fr') && ! self::canSend($business_id, 'reminder', 'en'))) {
            return 0;
        }
        $n = 0;
        foreach (HallBooking::where('business_id', $business_id)->where('status', 'confirmed')->whereNull('reminded_at')->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addDays((int) Halls::settings($business_id)['balance_days'] + 1)->endOfDay())->with(['contact', 'hall'])->get() as $b) {
            if (HallMoney::figures($b)['left'] > 0.004 && self::send($b, 'reminder')) {
                $b->update(['reminded_at' => now()]);
                $n++;
            }
        }

        return $n;
    }
}
