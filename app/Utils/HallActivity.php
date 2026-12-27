<?php

namespace App\Utils;

use App\HallBooking;

/** PosInnova halls in the activity bubble: requests, quotations agreed with, dates kept that end, events of the day, money to receive or give back. */
class HallActivity
{
    public static function on($user, $business_id): bool
    {
        try {
            return $user && Halls::enabled($business_id) && ($user->can('halls.book') || $user->can('halls.manage'));
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function items($user, $business_id): array
    {
        $s = Halls::settings($business_id);
        $q = fn () => HallBooking::where('business_id', $business_id)->whereNotNull('contact_id')->with(['contact', 'hall'])->orderBy('starts_at');
        $out = [];
        $done = [];
        $add = function (HallBooking $b, $key, $words, $icon, $color, $group = 'now', array $more = []) use (&$out, &$done) {
            if (isset($done[$b->id])) {
                return;
            }
            $done[$b->id] = 1;
            $out[] = $more + ['key' => 'hal'.$key.$b->id, 'kind' => 'hall', 'group' => $group, 'id' => $b->id, 'icon' => $icon, 'color' => $color, 'title' => $words,
                'sub' => $b->hall->name.' · '.Halls::when($b), 'action' => 'link', 'label' => __('halls.bub_open'), 'url' => url('halls/bookings/'.$b->id), 'peek' => __('halls.bub_peek')];
        };
        foreach ($q()->where('status', 'request')->where('ends_at', '>', now())->limit(20)->get() as $b) {
            $add($b, 'r', __('halls.bub_request', ['name' => $b->asked()]), 'fa-calendar-plus', '#be185d');
        }
        foreach ($q()->whereIn('status', ['quote', 'held'])->whereNotNull('accepted_at')->where('starts_at', '>', now())->limit(20)->get() as $b) {
            $add($b, 'a', __('halls.bub_accepted', ['name' => $b->asked()]), 'fa-thumbs-up', '#067647');
        }
        foreach ($q()->where('status', 'held')->where('hold_until', '>', now())->where('hold_until', '<=', now()->addDay()->endOfDay())->limit(20)->get() as $b) {
            $add($b, 'e', __('halls.bub_ending', ['name' => $b->asked()]), 'fa-hourglass-half', '#b54708');
        }
        foreach ($q()->where('status', 'confirmed')->where('starts_at', '<=', now()->endOfDay())->where('ends_at', '>', now())->limit(10)->get() as $b) {
            $left = HallMoney::figures($b)['left'];
            $add($b, 't', __('halls.bub_today', ['name' => $b->name()]).($left > 0 ? ' · '.__('halls.left').': '.HotelSite::money($business_id, $left) : ''), 'fa-glass-cheers', '#1d4ed8', 'progress');
        }
        // the rest is due, or the event is over and something is still owed
        $list = $q()->where(fn ($x) => $x->where(fn ($y) => $y->where('status', 'confirmed')->where('starts_at', '<=', now()->addDays((int) $s['balance_days'])->endOfDay()))
            ->orWhere(fn ($y) => $y->whereIn('status', ['done', 'cancelled'])->where('updated_at', '>', now()->subMonths(3))))->limit(200)->get();
        $sums = HallMoney::sums($list->pluck('id')->all());
        foreach ($list as $b) {
            if (isset($done[$b->id])) {
                continue;
            }
            $f = HallMoney::figures($b, $sums[$b->id]);
            $back = $b->status === 'confirmed' ? 0 : $f['back'] + $f['caution_held'];
            if ($back > 0.004) {
                $add($b, 'b', __('halls.bub_back', ['name' => $b->asked(), 'n' => HotelSite::money($business_id, $back)]), 'fa-hand-holding-usd', '#b54708', 'now', ['snooze' => true]);
            } elseif ($f['left'] > 0.004) {
                $add($b, 'l', __('halls.bub_left', ['name' => $b->asked(), 'n' => HotelSite::money($business_id, $f['left'])]), 'fa-coins', '#b42318', 'now', ['snooze' => true]);
            }
        }

        return $out;
    }
}
