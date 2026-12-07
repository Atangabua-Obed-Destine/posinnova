<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: inventory counts in the activity widget (App\Utils\Activity), so nobody forgets one.
 *
 *  for approvers (inventory_count.approve)
 *    - a count waiting for approval                          "Needs you now"
 *  for counters (inventory_count.create)
 *    - a count sent back to be counted again                 "Needs you now"
 *    - a count in progress: how far it has got, Continue     "Not finished"
 *    - a count left open with nothing entered for days       "Not finished" ("Needs you now" while it pauses sales)
 *  for both (inventory_count.view / create)
 *    - products flagged to be counted again                  reminder (can be put off till tomorrow)
 *    - the quarter's count not done yet, the last month      reminder
 * Only the branches the user works in. Texts in the user's language (lang/{en,fr}/inventory_count.php: act_*).
 */
class CountActivity
{
    /** The last month of the quarter: the "count due" reminder shows from then. */
    public const DUE_DAYS = 30;

    /** What this user may be shown, or null. */
    public static function sources($user, $business_id)
    {
        if (! $user || empty($business_id)) {
            return null;
        }
        $mods = session('business.enabled_modules');
        if (is_array($mods) && ! in_array('stock_adjustment', $mods)) {
            return null;   // no inventory count menu in this business
        }
        $src = [
            'approve' => $user->can('inventory_count.approve'),
            'count' => $user->can('inventory_count.create'),
            'view' => $user->can('inventory_count.view') || $user->can('inventory_count.create'),
        ];

        return in_array(true, $src, true) ? $src : null;
    }

    private static function where($q, $user, string $col)
    {
        $permitted = $user->permitted_locations();
        if ($permitted !== 'all') {
            $q->whereIn($col, $permitted ?: [0]);
        }

        return $q;
    }

    private static function who($first, $last): string
    {
        return trim(($first ?? '').' '.($last ?? ''));
    }

    public static function items($user, $business_id, array $src): array
    {
        $items = [];
        $now = Carbon::now();
        $base = fn () => self::where(DB::table('inventory_count_sessions as s')
            ->leftJoin('business_locations as bl', 'bl.id', '=', 's.location_id')->where('s.business_id', $business_id), $user, 's.location_id');
        $scope = fn ($s) => $s->scope_type && $s->scope_type !== 'all' && $s->scope_label ? $s->scope_label : __('inventory_count.scope_all');
        $when = fn ($t) => ($t = Carbon::parse($t))->isToday() ? $t->format('H:i') : $t->format('d/m H:i');

        if ($src['approve']) {
            $rows = $base()->leftJoin('users as u', 'u.id', '=', 's.posted_by')->where('s.status', 'pending_approval')
                ->orderBy('s.posted_at')->limit(10)->get(['s.id', 's.reference_no', 's.posted_at', 's.scope_type', 's.scope_label', 'bl.name as loc', 'u.first_name', 'u.surname']);
            foreach ($rows as $s) {
                $items[] = [
                    'key' => 'ica'.$s->id, 'kind' => 'resume', 'group' => 'now', 'icon' => 'fa-clipboard-check', 'color' => '#7c3aed',
                    'title' => __('inventory_count.act_approve_t', ['location' => $s->loc]),
                    'sub' => __('inventory_count.act_approve_s', ['what' => $scope($s), 'who' => self::who($s->first_name, $s->surname) ?: '—', 'when' => $when($s->posted_at)]),
                    'action' => 'link', 'label' => __('inventory_count.act_review'), 'url' => url('inventory-count/'.$s->id),
                    'peek' => __('inventory_count.act_approve_peek'),
                ];
            }
        }

        if ($src['count']) {
            $pause = InventoryCountPause::ready();
            $rows = $base()->where('s.status', 'draft')->orderBy('s.started_at')->limit(10)->get([
                's.id', 's.reference_no', 's.started_at', 's.scope_type', 's.scope_label', 's.lines_total', 's.lines_counted', 's.rejection_notes',
                $pause ? 's.pause_sales' : DB::raw('0 as pause_sales'), 'bl.name as loc',
                DB::raw('(SELECT MAX(l.counted_at) FROM inventory_count_session_lines l WHERE l.session_id = s.id) as last_counted_at'),
            ]);
            foreach ($rows as $s) {
                $url = url('inventory-count/'.$s->id);
                $last = $s->last_counted_at ? Carbon::parse($s->last_counted_at) : Carbon::parse($s->started_at);
                $stale = $last->lt($now->copy()->subDays(InventoryCountPause::STALE_DAYS));
                if ($s->rejection_notes) {
                    $items[] = [
                        'key' => 'icr'.$s->id, 'kind' => 'resume', 'group' => 'now', 'icon' => 'fa-undo', 'color' => '#d92d20',
                        'title' => __('inventory_count.act_back_t', ['location' => $s->loc]),
                        'sub' => \Illuminate\Support\Str::limit($s->rejection_notes, 120),
                        'action' => 'link', 'label' => __('inventory_count.act_recount'), 'url' => $url,
                        'peek' => __('inventory_count.act_back_peek'),
                    ];
                } elseif ($stale) {
                    $items[] = [
                        'key' => 'ics'.$s->id, 'kind' => 'resume', 'group' => $s->pause_sales ? 'now' : 'unfinished', 'icon' => 'fa-hourglass-end',
                        'color' => $s->pause_sales ? '#d92d20' : '#b54708',
                        'title' => __('inventory_count.act_stale_t', ['location' => $s->loc, 'date' => $last->format('d/m')]),
                        'sub' => __('inventory_count.act_progress_s', ['what' => $scope($s), 'done' => (int) $s->lines_counted, 'total' => (int) $s->lines_total])
                            .' · '.($s->pause_sales ? __('inventory_count.act_stale_paused') : __('inventory_count.act_stale_s')),
                        'action' => 'link', 'label' => __('inventory_count.act_open'), 'url' => $url,
                    ];
                } else {
                    $items[] = [
                        'key' => 'icp'.$s->id, 'kind' => 'resume', 'group' => 'unfinished', 'icon' => 'fa-clipboard-list', 'color' => '#b54708',
                        'title' => __('inventory_count.act_progress_t', ['location' => $s->loc, 'done' => (int) $s->lines_counted, 'total' => (int) $s->lines_total]),
                        'sub' => $scope($s).' · '.__('inventory_count.act_since', ['when' => $when($s->started_at)])
                            .($s->pause_sales ? ' · '.__('inventory_count.act_paused') : ''),
                        'action' => 'link', 'label' => __('inventory_count.act_continue'), 'url' => $url,
                    ];
                }
            }
        }

        // the two reminders obey the business's "Do not show these reminders" (Activity::remindOn); the work above does not
        if ($src['view'] && Activity::remindOn($business_id)) {
            $n = self::where(DB::table('inventory_count_session_lines as l')->join('inventory_count_sessions as s', 's.id', '=', 'l.session_id')
                ->where('s.business_id', $business_id)->where('s.status', 'posted')->whereNotNull('l.flagged_at')->whereNull('l.resolved_at'), $user, 's.location_id')
                ->distinct()->count('l.variation_id');
            if ($n > 0) {
                $items[] = [
                    'key' => 'icq', 'kind' => 'remind', 'group' => 'remind', 'icon' => 'fa-redo', 'color' => '#b54708',
                    'title' => trans_choice('inventory_count.act_queue_t', $n, ['n' => $n]), 'sub' => __('inventory_count.act_queue_s'),
                    'action' => 'link', 'label' => __('inventory_count.act_open'), 'url' => url('inventory-count/recount-queue'), 'snooze' => true,
                ];
            }
            try {
                $due = (new BusinessReview(new TransactionUtil()))->countReminder($business_id, $user->permitted_locations());
            } catch (\Throwable $e) {
                $due = null;
            }
            if ($due && $due['days_left'] <= self::DUE_DAYS) {
                $items[] = [
                    'key' => 'icd'.$due['year'].$due['q'], 'kind' => 'remind', 'group' => 'remind', 'icon' => 'fa-calendar-check',
                    'color' => $due['days_left'] <= 14 ? '#d92d20' : '#b54708',
                    'title' => trans_choice('inventory_count.act_due_t', $due['days_left'], ['n' => $due['days_left']]),
                    'sub' => __('inventory_count.act_due_s', ['locations' => implode(', ', $due['missing'])]),
                    'action' => 'link', 'label' => __('inventory_count.act_start'), 'url' => url('inventory-count'), 'snooze' => true,
                ];
            }
        }

        return $items;
    }
}
