<?php

namespace App\Utils;

use App\ChannelLink;

/**
 * E-Ride in the activity widget, exactly like the clinic's items: what waits for
 * the signed-in user, from any page.
 *
 *  - shop orders paid on the E-Ride app, not rung up yet   (E-Ride module, sell.create, his locations)
 *    -> "Ring up": on the POS it fills the cart there and then; elsewhere it opens the POS with it
 *  - orders the customer cancelled after they were rung up -> "See": the POS's E-Ride window
 *  - hotel requests: new ones, and guests who wrote again  (hotel link, reservations / front desk)
 *    -> "Answer": the request on the hotel home
 *
 * The lists come from ChannelOrders::pending / ChannelHotel::pending (E-Ride asked at
 * most every 15 s per link, whoever asks). Drawing a page uses only what is cached.
 */
class ChannelActivity
{
    /** ['shop' => links, 'hotel' => link|null], or null when none applies. */
    public static function sources($user, $business_id)
    {
        if (! $user || empty($business_id)) {
            return null;
        }
        $mods = (array) (session('business.enabled_modules') ?: []);
        $shop = collect();
        if (in_array('eride', $mods, true) && $user->can('sell.create')) {
            $shop = ChannelLink::where('business_id', $business_id)->shop()->live()->with('location')->get();
            $permitted = $user->permitted_locations();
            if ($permitted !== 'all') {
                $shop = $shop->filter(fn ($l) => in_array((int) $l->location_id, array_map('intval', (array) $permitted), true))->values();
            }
        }
        $hotel = null;
        if ($user->can('hotel.reservations') || $user->can('hotel.front_desk')) {
            $hotel = ChannelHotel::link($business_id);
        }

        return ($shop->isNotEmpty() || $hotel) ? ['shop' => $shop, 'hotel' => $hotel] : null;
    }

    /** The widget rows. $quick: only what is already cached (a page being drawn). */
    public static function items($src, $quick = false)
    {
        if (! $src) {
            return [];
        }
        $items = [];
        $util = new Util();
        $many = count($src['shop']) > 1;
        $pos = url('pos/create');

        foreach ($src['shop'] as $link) {
            $p = ChannelOrders::pending($link, $quick);
            if (! $p) {
                continue;
            }
            $where = $many ? ' · '.optional($link->location)->name : '';
            foreach ($p['orders'] as $o) {
                $n = count($o['lines']);
                $way = in_array($o['way'], ['delivery', 'eat_in', 'room'], true) ? $o['way'] : 'collect';
                $paid = $o['paid_to'] === 'eride' ? 'act_paid_eride' : ($o['paid_to'] === 'room_bill' ? 'act_paid_room' : 'act_paid_shop');
                $items[] = [
                    'key' => 'eo'.$o['order_id'], 'kind' => 'eride_order', 'group' => 'now', 'id' => $o['order_id'], 'loc' => (int) $link->location_id,
                    'icon' => 'fa-shopping-bag', 'color' => '#dc6803',
                    'title' => __('channel.act_order', ['number' => $o['number'], 'name' => $o['customer'] ?: '—']),
                    'sub' => trans_choice('channel.act_items', $n, ['n' => $n]).' · '.$util->num_f($o['total'], true)
                        .' · '.__('channel.act_way_'.$way).' · '.__('channel.'.$paid).$where,
                    'tag' => 'E-Ride',
                    'action' => 'ring', 'label' => __('channel.pos_ring'),
                    'url' => $pos.'?eride_order='.rawurlencode($o['order_id']).'&eride_loc='.$link->location_id,
                    'peek' => __('channel.act_new_order'),
                ];
            }
            foreach ($p['cancelled'] as $c) {
                $items[] = [
                    'key' => 'ec'.$c['order_id'], 'kind' => 'eride_cancel', 'group' => 'now', 'id' => $c['order_id'], 'loc' => (int) $link->location_id,
                    'icon' => 'fa-ban', 'color' => '#b42318',
                    'title' => __('channel.pos_cancelled_t', ['number' => $c['number']]),
                    'sub' => ($c['room'] ? __('channel.act_cancel_room', ['room' => $c['room']])
                        : ($c['invoice_no'] ? __('channel.act_cancel_sale', ['invoice' => $c['invoice_no']]) : __('channel.act_cancel_sub'))).$where,
                    'tag' => 'E-Ride',
                    'action' => 'pos_panel', 'label' => __('channel.act_see'),
                    'url' => $pos.'?eride_panel=1&eride_loc='.$link->location_id,
                    'peek' => __('channel.act_new_cancel'),
                ];
            }
        }

        if ($src['hotel']) {
            $h = ChannelHotel::pending($src['hotel'], $quick);
            foreach (($h['inquiries'] ?? []) as $q) {
                $unread = (int) ($q['unread'] ?? 0);
                $open = ($q['status'] ?? '') === 'open';
                if (! $open && $unread < 1) {
                    continue;   // answered or kept, nothing new: the hotel home lists it
                }
                $id = (string) ($q['inquiry_id'] ?? '');
                $name = (string) data_get($q, 'guest.name', '') ?: '—';
                $in = substr((string) ($q['check_in'] ?? ''), 0, 10);
                $out = substr((string) ($q['check_out'] ?? ''), 0, 10);
                $dm = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m') : '';
                $nights = (int) ($q['nights'] ?? 0);
                $guests = (int) ($q['guests'] ?? 0);
                $items[] = [
                    // a new message makes it new again: chime and peek
                    'key' => 'eh'.$id.':'.(data_get($q, 'last_guest_message.at') ?: $unread), 'kind' => 'eride_room', 'group' => 'now', 'id' => $id,
                    'icon' => $open ? 'fa-bed' : 'fa-comment-dots', 'color' => '#0e7490',
                    'title' => $open ? __('hotel.act_request', ['name' => $name]) : trans_choice('hotel.act_wrote', $unread, ['name' => $name, 'n' => $unread]),
                    'sub' => trim($dm($in).' → '.$dm($out).' · '.trans_choice('hotel.act_nights', $nights, ['n' => $nights])
                        .' · '.trans_choice('hotel.act_guests', $guests, ['n' => $guests])),
                    'tag' => 'E-Ride',
                    'action' => 'room', 'label' => __('hotel.act_answer'),
                    'url' => url('hotel').'?eride='.rawurlencode($id).'#ht_er',
                    'peek' => $open ? __('hotel.act_new_request') : __('hotel.act_new_message'),
                ];
            }
        }

        return $items;
    }
}
