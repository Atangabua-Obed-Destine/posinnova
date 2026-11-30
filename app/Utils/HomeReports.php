<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the reports an admin reaches in one tap — the "Reports" card on every home (shop, hospital, hotel) and
 * the "Reports" section of the activity bubble. The month so far (sales and gross profit against the same days of
 * last month) and the shortcuts, each only for the people allowed to open it (App\Utils\ReportGuide).
 */
class HomeReports
{
    const CACHE_MINUTES = 10;

    /** key => icon (Font Awesome solid) */
    const TILES = [
        'month_end' => 'fa-user-shield',
        'insights' => 'fa-lightbulb',
        'growth' => 'fa-seedling',
        'financial' => 'fa-file-invoice-dollar',
        'profit_loss' => 'fa-chart-line',
        'stock_actions' => 'fa-boxes',
        'financial_health' => 'fa-heartbeat',
        'clinic_reports' => 'fa-stethoscope',
    ];

    /** The shortcuts this person may open: [key, url, name, sub, icon, badge|null]. Empty when none. */
    public static function tiles($user, Carbon $today = null)
    {
        $today = ($today ?: Carbon::today())->copy();
        $have = ReportGuide::available($user);
        if (! $have) {
            return [];
        }
        // first 10 days of a month: the month to close is the one before
        $closing = $today->day <= 10;
        $month = $closing ? $today->copy()->subMonthNoOverflow() : $today->copy();
        $out = [];
        foreach (self::TILES as $key => $icon) {
            if (! isset($have[$key])) {
                continue;
            }
            $url = $have[$key]['url'];
            $badge = null;
            if ($key === 'month_end') {
                $url .= '?period=' . ($closing ? 'last_month' : 'this_month');
                if ($closing || $today->day > $today->daysInMonth - 3) {
                    $badge = __('home_reports.badge_close', ['month' => $month->translatedFormat('F')]);
                }
            } elseif ($key === 'financial') {
                $url .= '?period=' . ($closing ? 'last_month' : 'this_month');
            }
            $out[] = ['key' => $key, 'url' => $url, 'name' => trans('rguide.r.' . $key . '.name'),
                'sub' => $key === 'financial' ? __('home_reports.d_financial', ['month' => $month->translatedFormat('F')]) : __('home_reports.d_' . $key),
                'icon' => $icon, 'badge' => $badge];
        }
        $out[] = ['key' => 'guide', 'url' => url('reports/guide'), 'name' => __('rguide.menu'), 'sub' => __('home_reports.d_guide'), 'icon' => 'fa-book-open', 'badge' => null];

        return $out;
    }

    /**
     * The month so far against the same days of last month (only for people who may see Profit / Loss):
     * sales (completed, with tax) and gross profit — the same gross profit as the Profit / Loss report. Cached.
     */
    public static function figures($user, $business_id, Carbon $today = null)
    {
        if (! $user || ! $user->can('profit_loss_report.view')) {
            return null;
        }
        $today = ($today ?: Carbon::today())->copy();
        $permitted = $user->permitted_locations();
        $key = 'pi_home_reports:' . $business_id . ':' . md5(json_encode($permitted)) . ':' . $today->format('Y-m-d');

        return Cache::remember($key, now()->addMinutes(self::CACHE_MINUTES), function () use ($business_id, $permitted, $today) {
            $tu = new TransactionUtil();
            $s = $today->copy()->startOfMonth();
            $ps = $s->copy()->subMonthNoOverflow();
            $pe = $ps->copy()->addDays(min($today->day, $ps->daysInMonth) - 1);
            $sales = function (Carbon $a, Carbon $b) use ($business_id, $permitted) {
                $q = DB::table('transactions')->where('business_id', $business_id)->where('type', 'sell')->where('status', 'final')
                    ->whereDate('transaction_date', '>=', $a->format('Y-m-d'))->whereDate('transaction_date', '<=', $b->format('Y-m-d'));
                if ($permitted !== 'all') {
                    $q->whereIn('location_id', (array) $permitted);
                }

                return (float) $q->sum('final_total');
            };
            $profit = fn (Carbon $a, Carbon $b) => (float) $tu->getGrossProfit($business_id, $a->format('Y-m-d'), $b->format('Y-m-d'), null, null, $permitted);
            $change = fn ($now, $before) => abs($before) < 0.005 ? null : ($now - $before) / abs($before) * 100;

            $d = ['from' => $s, 'to' => $today, 'prev_from' => $ps, 'prev_to' => $pe,
                'sales' => $sales($s, $today), 'profit' => $profit($s, $today),
                'prev_sales' => $sales($ps, $pe), 'prev_profit' => $profit($ps, $pe)];
            $d['sales_change'] = $change($d['sales'], $d['prev_sales']);
            $d['profit_change'] = $change($d['profit'], $d['prev_profit']);
            $d['margin'] = $d['sales'] > 0.005 ? $d['profit'] / $d['sales'] * 100 : null;

            // can this profit be trusted? sales with no purchase cost (never entered: left out of profit; entered
            // at 0: counted as 100 % profit) — said on the card when they are 2 % of the sales or more
            $d['unreliable'] = 0.0;
            try {
                $chk = (new BusinessInsights($tu))->costCheck($business_id, null, $s->format('Y-m-d'), $today->format('Y-m-d'), $permitted);
                $bad = ($chk['uncosted_value'] ?? 0) + $chk['zero_cost_value'];
                if ($d['sales'] > 0.005 && $bad >= $d['sales'] * 0.02) {
                    $d['unreliable'] = $bad;
                }
            } catch (\Throwable $e) {
                // the card still shows the figures
            }
            $d['check_url'] = url('reports/business-insights?period=custom&start=' . $s->format('Y-m-d') . '&end=' . $today->format('Y-m-d')) . '#in_checks';

            return $d;
        });
    }
}
