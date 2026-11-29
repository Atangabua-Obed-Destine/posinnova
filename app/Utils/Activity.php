<?php

namespace App\Utils;

/**
 * Everything that needs the signed-in user, for the one floating activity
 * widget on every page (layouts/partials/activity_widget, GET activity):
 * the clinic's items (ClinicActivity) and E-Ride's (ChannelActivity) side by
 * side, in the same groups, with the same chime, peek and badge.
 */
class Activity
{
    /** ['clinic' => …|null, 'channel' => …|null], or null when the widget is not for him. */
    public static function sources($user, $business_id)
    {
        $clinic = ClinicActivity::sources($user, $business_id);
        $channel = ChannelActivity::sources($user, $business_id);

        return ($clinic || $channel) ? ['clinic' => $clinic, 'channel' => $channel] : null;
    }

    /** {items, needs, total}, or null. $quick: E-Ride only from the cache (a page being drawn). */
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
        $needs = count(array_filter($items, fn ($i) => $i['group'] === 'now'));

        return ['items' => $items, 'needs' => $needs, 'total' => count($items)];
    }
}
