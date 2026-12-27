<?php

namespace App\EdutrustPay\Trade;

use App\EdutrustPay\Models\SisterMove;
use App\Utils\BranchTransfers;

/** The floating bubble's lines about the owner's other shops: what waits for someone here, and what went wrong over there. */
class MoveBubble
{
    /** Days a refusal or a loss on the road stays in the bubble when nobody says "seen". */
    private const DAYS = 7;

    /** Days after which goods entered from a delivery note, whose message never came, are asked about. */
    private const EARLY = 2;

    public static function on($user, $business_id): bool
    {
        return $user && $user->can('stock_transfer.update') && Moves::on((int) $business_id);
    }

    public static function items($user, int $bid): array
    {
        $rows = SisterMove::where('business_id', $bid)->where(function ($q) {
            $q->where(fn ($w) => $w->where('direction', 'in')->where('state', 'sent'))
                ->orWhere(fn ($w) => $w->where('direction', 'out')->where('state', 'asked'))
                ->orWhere(fn ($w) => $w->whereNull('seen_at')->where('updated_at', '>=', now()->subDays(self::DAYS))
                    ->where(fn ($x) => $x->where(fn ($y) => $y->where('direction', 'in')->where('state', 'refused'))->orWhere(fn ($y) => $y->where('direction', 'out')->where('state', 'received'))));
        })->orderBy('id')->limit(40)->get();
        $items = [];
        foreach (SisterMove::where('business_id', $bid)->where('state', 'early')->where('received_at', '<', now()->subDays(self::EARLY))->limit(10)->get() as $m) {
            $items[] = ['key' => 'sis'.$m->id.'early', 'kind' => 'sister_early', 'group' => 'info', 'id' => $m->id, 'icon' => 'fa-question-circle', 'color' => '#b54708',
                'title' => __('shopmoves.bub_early', ['shop' => $m->sister_name, 'code' => $m->code]), 'sub' => $m->summary(),
                'action' => 'link', 'label' => __('shopmoves.bub_open'), 'url' => url('shop-moves?record='.$m->id), 'peek' => __('shopmoves.title')];
        }
        foreach ($rows as $m) {
            $what = [
                'sent' => ['receive', 'fa-truck', '#0e7490', 'now'], 'asked' => ['asked', 'fa-hand-paper', '#b54708', 'now'],
                'refused' => ['refused', 'fa-times-circle', '#b42318', 'info'], 'received' => ['short', 'fa-exclamation-triangle', '#b42318', 'info'],
            ][$m->state];
            if ($m->state === 'received' && $m->missing() <= 0) {
                continue;
            }
            // asked of one place, or on its way to it: only the people of that place, when it is known
            if ($m->location_id && ! BranchTransfers::mine($user, (int) $m->location_id)) {
                continue;
            }
            $items[] = ['key' => 'sis'.$m->id.$m->state, 'kind' => 'sister_'.$what[0], 'group' => $what[3], 'id' => $m->id, 'icon' => $what[1], 'color' => $what[2],
                'title' => __('shopmoves.bub_'.($what[0] === 'asked' && $m->origin === 'owner' ? 'owner' : $what[0]), ['shop' => $m->sister_name, 'n' => Doc::qty($m->missing())]),
                'sub' => $m->summary().(in_array($m->state, ['refused', 'received'], true) && $m->note ? ' · “'.$m->note.'”' : ''),
                'action' => 'link', 'label' => __('shopmoves.bub_open'), 'url' => url('shop-moves?record='.$m->id), 'peek' => __('shopmoves.title')];
        }

        return $items;
    }
}
