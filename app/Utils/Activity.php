<?php

namespace App\Utils;

/**
 * Everything that needs the signed-in user, for the one floating activity
 * widget on every page (layouts/partials/activity_widget, GET activity):
 * the clinic's items (ClinicActivity), E-Ride's (ChannelActivity) and the
 * business's reminders (BusinessReminders: who owes, what runs out or expires,
 * money being lost), side by side, with the same chime, peek and badge.
 */
class Activity
{
    /** ['clinic' => …|null, 'channel' => …|null, 'remind' => …|null], or null when the widget is not for him. */
    public static function sources($user, $business_id)
    {
        $clinic = ClinicActivity::sources($user, $business_id);
        $channel = ChannelActivity::sources($user, $business_id);
        $remind = self::remindOn($business_id) ? BusinessReminders::sources($user, $business_id) : null;
        // health indicators: last month's report, from the 1st until it is confirmed (App\EdutrustPay\Indicators\Workflow)
        $hi = false;
        try {
            $hi = now()->day <= 10 && \App\EdutrustPay\Indicators\Workflow::access($user, (int) $business_id) !== null
                && \Illuminate\Support\Facades\Schema::hasTable('health_indicator_catalogues')
                && \Illuminate\Support\Facades\DB::table('health_indicator_catalogues')->where('business_id', $business_id)->exists();
        } catch (\Throwable $e) {
            $hi = false;
        }

        // inventory counts: waiting for approval, sent back, in progress, left open, to count again, due (CountActivity)
        $count = null;
        try {
            $count = CountActivity::sources($user, $business_id);
        } catch (\Throwable $e) {
            $count = null;
        }

        // tests and scans a doctor asked "done here" before the hospital priced them; slips for the doctor (SharedTests)
        $tests = null;
        try {
            $tests = SharedTests::activitySources($user, $business_id);
        } catch (\Throwable $e) {
            $tests = null;
        }

        // hotel guests on WhatsApp: bookings to confirm, what guests ask for, low ratings (HotelWhatsApp)
        $hotel = HotelWhatsApp::bubbleOn($user, $business_id);

        // halls: requests, dates kept that end, events of the day, money to receive or give back (HallActivity)
        $halls = HallActivity::on($user, $business_id);

        // price requests: suppliers' answers, requests to approve, answers closed to choose from (PriceRequests)
        $rfq = PriceRequests::bubbleOn($user, $business_id);

        // online shop: new orders to answer, paid ones to ring up, money to send back (Shop)
        $shop = Shop::bubbleOn($user, $business_id);

        // branches: goods on the road to receive, items another branch asks for (BranchTransfers)
        $branch = BranchTransfers::bubbleOn($user, $business_id);

        // the owner's other shops, each on its own install: goods on the way, asked for, refused, lost on the road (Trade\Moves)
        $sister = \App\EdutrustPay\Trade\MoveBubble::on($user, $business_id);

        // the business's own subscription ending; for the administrator, a Mobile Money payment to look at (SubscriptionPay)
        $plan = SubscriptionPay::bubbleOn($user, $business_id);

        return ($clinic || $channel || $remind || $hi || $count || $tests || $hotel || $halls || $rfq || $shop || $branch || $sister || $plan) ? ['clinic' => $clinic, 'channel' => $channel, 'remind' => $remind, 'hi' => $hi, 'count' => $count, 'tests' => $tests, 'hotel' => $hotel, 'halls' => $halls, 'rfq' => $rfq, 'shop' => $shop, 'branch' => $branch, 'sister' => $sister, 'plan' => $plan] : null;
    }

    /** Reminders are on unless the business switched them off (Business settings). */
    public static function remindOn($business_id)
    {
        $s = session('business.common_settings');
        if (! is_array($s)) {
            $s = json_decode((string) \App\Business::where('id', $business_id)->value('common_settings'), true) ?: [];
        }

        return empty($s['pi_reminders_off']);
    }

    /** {items, needs, total}, or null. $quick: E-Ride and the reminders only from the cache (a page being drawn). */
    public static function build($user, $business_id, $src = null, $quick = false)
    {
        $src = $src ?? self::sources($user, $business_id);
        if ($src === null) {
            return null;
        }
        $items = [];
        if ($src['channel']) {
            try {
                $items = ChannelActivity::items($src['channel'], $quick);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: E-Ride items failed', ['error' => $e->getMessage()]);
            }
        }
        if ($src['clinic']) {
            $items = array_merge($items, ClinicActivity::build($user, $business_id, $src['clinic'])['items']);
        }
        if (! empty($src['remind'])) {
            try {
                $items = array_merge($items, (new BusinessReminders())->items($user, $business_id, $src['remind'], $quick));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: reminders failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['count'])) {
            try {
                $items = array_merge($items, CountActivity::items($user, $business_id, $src['count']));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: inventory count items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['tests'])) {
            try {
                $items = array_merge($items, SharedTests::activityItems($user, $business_id, $src['tests']));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: shared tests items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['hotel'])) {
            try {
                $items = array_merge($items, HotelWhatsApp::bubble($user, $business_id));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: hotel WhatsApp items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['halls'])) {
            try {
                $items = array_merge($items, HallActivity::items($user, $business_id));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: hall items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['rfq'])) {
            try {
                $items = array_merge($items, PriceRequests::bubble($user, $business_id));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: price request items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['shop'])) {
            try {
                $items = array_merge($items, Shop::bubble($user, $business_id, $src['shop']));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: online shop items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['branch'])) {
            try {
                $items = array_merge($items, BranchTransfers::bubble($user, $business_id));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: branch transfer items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['sister'])) {
            try {
                $items = array_merge($items, \App\EdutrustPay\Trade\MoveBubble::items($user, (int) $business_id));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: items from the other shops failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['plan'])) {
            try {
                $items = array_merge($items, SubscriptionPay::bubble($src['plan']));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: subscription items failed', ['error' => $e->getMessage()]);
            }
        }
        if (! empty($src['hi'])) {
            try {
                $items = array_merge($items, \App\EdutrustPay\Indicators\Workflow::reminders($user, (int) $business_id, $quick));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Activity: health indicator reminders failed', ['error' => $e->getMessage()]);
            }
        }
        $needs = count(array_filter($items, fn ($i) => $i['group'] === 'now'));

        // PosInnova: how soon the widget asks again. Every 5 s only for live work (E-Ride orders and
        // hotel requests, the clinic's queues and bookings); reminders alone change slowly: 30 s.
        $poll = ($src['channel'] || $src['clinic'] || ! empty($src['hotel']) || ! empty($src['shop'])) ? 5 : 30;

        return ['items' => $items, 'needs' => $needs, 'total' => count($items), 'poll' => $poll];
    }
}
