<?php

namespace App\Analytics\Dashboards;

use App\Analytics\Figures;
use App\Analytics\Period;
use App\Utils\BusinessReminders;
use App\Utils\BusinessReview;
use App\Utils\TransactionUtil;

/**
 * "How the business is doing": the owner's / director's dashboard, for every kind of business. Sales, gross and net
 * profit (the Profit / Loss figures), money in, who owes, against the dates compared with; the trend; from sales to net
 * profit; what sells; when; where; expenses; what needs attention (the activity bubble's reminders).
 */
class Owner extends Dashboard
{
    const KEY = 'owner';

    const ICON = 'fa-chart-pie';

    public static function available($user, $business_id)
    {
        return $user && $user->can('profit_loss_report.view');
    }

    public function build(Period $p)
    {
        $tu = new TransactionUtil();
        $rv = new BusinessReview($tu);
        $f = new Figures($this->bid, $this->location_id, $this->permitted);
        $hourly = $p->by === 'hour';
        $out = [];

        // the figures, now and then
        $now = $this->period($tu, $rv, $p->start, $p->end);
        $then = $p->cstart ? $this->period($tu, $rv, $p->cstart, $p->cend) : null;
        [$sales, $count] = $f->sales($p->start, $p->end, $hourly);
        $gross = $f->gross($p->start, $p->end, $hourly);
        $exp = $f->expenses($p->start, $p->end, $hourly);
        $rec = $f->received($p->start, $p->end, $hourly);
        $cust = $rv->balances($this->bid, $this->location_id, $p->end, $this->permitted, 'customer');
        $supp = $rv->balances($this->bid, $this->location_id, $p->end, $this->permitted, 'supplier');
        $fin = url('reports/financial-summary') . '?' . http_build_query($this->q($p));

        $out[] = ['id' => 'kpis', 'type' => 'kpis', 'size' => 4, 'items' => [
            $this->kpi('sales', $now['sales'], $then['sales'] ?? null, 'money', 'up', $p->fold($sales), $fin,
                trans_choice('dash.n_sales', $now['count'], ['n' => $now['count'], 'avg' => $tu->num_f($now['count'] ? $now['sales'] / $now['count'] : 0)])),
            $this->kpi('gross', $now['gross'], $then['gross'] ?? null, 'money', 'up', $p->fold($gross), url('reports/profit-loss'),
                $now['margin'] !== null ? __('dash.margin', ['pct' => number_format($now['margin'], 1)]) : null),
            $this->kpi('net', $now['net'], $then['net'] ?? null, 'money', 'up', null, url('reports/profit-loss'),
                $now['net_margin'] !== null ? __('dash.margin', ['pct' => number_format($now['net_margin'], 1)]) : null),
            $this->kpi('expenses', $now['expenses'], $then['expenses'] ?? null, 'money', 'down', $p->fold($exp), url('expenses')),
            $this->kpi('received', $now['received'], $then['received'] ?? null, 'money', 'up', $p->fold($rec), $fin),
            $this->kpi('owed_to_you', $cust['total'], null, 'money', 'down', null, url('contacts?type=customer'),
                trans_choice('dash.n_customers', $cust['contacts'], ['n' => $cust['contacts']])),
            $this->kpi('you_owe', $supp['total'], null, 'money', 'down', null, url('contacts?type=supplier'),
                trans_choice('dash.n_suppliers', $supp['contacts'], ['n' => $supp['contacts']])),
            $this->kpi('customers', $now['customers'], $then['customers'] ?? null, 'int', 'up', $p->fold($count), $fin,
                __('dash.returns', ['amount' => $tu->num_f($now['returns'])])),
        ]];

        // the trend: sales and gross profit, the sales compared with
        $series = [
            ['name' => __('dash.s_sales'), 'type' => 'bar', 'data' => $this->r($p->fold($sales)), 'color' => '#0f766e'],
            ['name' => __('dash.s_gross'), 'type' => 'bar', 'data' => $this->r($p->fold($gross)), 'color' => '#134e4a'],
            ['name' => __('dash.s_expenses'), 'type' => 'line', 'data' => $this->r($p->fold($exp)), 'color' => '#7c3aed'],
        ];
        $buckets = $p->buckets();
        if ($p->cstart) {
            [$csales] = $f->sales($p->cstart, $p->cend, $hourly);
            $series[] = ['name' => __('dash.s_sales_then', ['dates' => $p->compareLabel()]), 'type' => 'line', 'dashed' => true,
                'data' => $this->r(array_slice($p->fold($csales, true), 0, count($buckets))), 'color' => '#c2410c'];
        }
        $out[] = ['id' => 'trend', 'type' => 'combo', 'size' => 3, 'title' => __('dash.w_trend'), 'sub' => __('dash.by_' . $p->by), 'format' => 'money',
            'x' => array_column($buckets, 'label'), 'series' => $series,
            'drill' => $p->by === 'hour' ? null : array_map(fn ($b) => url('reports/financial-summary') . '?' . http_build_query(['period' => 'custom',
                'start' => $b['from']->format('Y-m-d'), 'end' => $b['to']->format('Y-m-d'), 'location_id' => $this->location_id]), $buckets)];

        $out[] = $this->waterfall($now);

        // what sells: categories and products
        $cats = $f->categories($p->start, $p->end);
        $out[] = ['id' => 'categories', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_categories'), 'format' => 'money',
            'items' => array_map(fn ($c) => ['name' => ! empty($c['other']) ? __('dash.other') : ($c['name'] ?? __('dash.no_category')), 'value' => $c['value']], $cats)];
        $top = $rv->topProducts($this->bid, $this->location_id, $p->start, $p->end, $this->permitted, 10);
        $out[] = ['id' => 'products', 'type' => 'hbars', 'size' => 2, 'title' => __('dash.w_products'), 'format' => 'money',
            'items' => array_map(fn ($t) => ['name' => $t['name'], 'value' => round($t['revenue'], 2),
                'note' => __('dash.prod_note', ['qty' => $tu->num_f($t['qty']) . ($t['unit'] ? ' ' . $t['unit'] : ''), 'pct' => $t['margin'] !== null ? number_format($t['margin'], 0) : '—'])], $top),
            'link' => url('reports/business-insights') . '?' . http_build_query($this->q($p))];

        // when: weekday x hour
        $out[] = ['id' => 'hours', 'type' => 'heatmap', 'size' => 2, 'title' => __('dash.w_hours'), 'format' => 'int',
            'x' => array_map(fn ($h) => sprintf('%02d', $h), range(0, 23)), 'y' => array_map(fn ($d) => __('dash.wd_' . $d), range(0, 6)),
            'data' => $f->weekHours($p->start, $p->end)];

        // where: branches
        if (empty($this->location_id)) {
            $br = $rv->byLocation($this->bid, $p->start, $p->end, $this->permitted);
            if (count($br) > 1) {
                $out[] = ['id' => 'branches', 'type' => 'hbars', 'size' => 1, 'title' => __('dash.w_branches'), 'format' => 'money',
                    'items' => array_map(fn ($b) => ['name' => $b['name'], 'value' => round($b['invoiced'], 2),
                        'note' => __('dash.branch_note', ['n' => $b['count'], 'gross' => $tu->num_f($b['gross'])])], $br)];
            }
        }

        // expenses by category
        $ex = $rv->expensesByCategory($this->bid, $this->location_id, $p->start, $p->end, $this->permitted);
        if ($ex['rows']) {
            $out[] = ['id' => 'expenses', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_expenses'), 'format' => 'money',
                'items' => array_map(fn ($r) => ['name' => $r['name'] !== '' ? $r['name'] : __('dash.no_category'), 'value' => round($r['amount'], 2)], array_slice($ex['rows'], 0, 8)),
                'link' => url('expenses')];
        }

        // who brings the money: top customers, and how old the debts are
        $tc = $rv->topCustomers($this->bid, $this->location_id, $p->start, $p->end, $this->permitted, 8);
        if ($tc) {
            $out[] = ['id' => 'customers', 'type' => 'hbars', 'size' => 1, 'title' => __('dash.w_customers'), 'format' => 'money',
                'items' => array_map(fn ($c) => ['name' => $c['name'], 'value' => round($c['total'], 2), 'note' => trans_choice('dash.n_sales_short', $c['n'], ['n' => $c['n']])], $tc)];
        }
        if ($cust['total'] > 0.005) {
            $out[] = ['id' => 'ages', 'type' => 'bars', 'size' => 1, 'title' => __('dash.w_ages'), 'format' => 'money',
                'x' => [__('dash.age_0_30'), __('dash.age_31_60'), __('dash.age_61_90'), __('dash.age_90')],
                'series' => [['name' => __('dash.owed_to_you'), 'data' => array_map(fn ($k) => round($cust['ages'][$k] ?? 0, 2), ['0_30', '31_60', '61_90', '90_plus']),
                    'colors' => ['#0f766e', '#f59e0b', '#ea580c', '#b42318']]], 'link' => url('contacts?type=customer')];
        }

        // where the sales come from: the till, patient bills, the hotel... (App\Utils\SaleOrigin), or, when
        // everything comes from the till, goods against services (the ledger's 701 / 706)
        $so = \App\Utils\SaleOrigin::breakdown($this->bid, $p->start->format('Y-m-d'), $p->end->format('Y-m-d'), $this->location_id, $this->permitted);
        $soServices = array_sum(array_column($so, 'services'));
        if (count($so) > 1) {
            $out[] = ['id' => 'origins', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_origins'), 'format' => 'money',
                'items' => array_map(fn ($r) => ['name' => $r['label'], 'value' => round($r['total'], 2)], $so), 'link' => url('reports/profit-loss')];
        } elseif (abs($soServices) > 0.005) {
            $out[] = ['id' => 'origins', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_goods_services'), 'format' => 'money',
                'items' => [['name' => __('lang_v1.so_goods_sold'), 'value' => round(array_sum(array_column($so, 'goods')), 2)],
                    ['name' => __('lang_v1.so_services_sold'), 'value' => round($soServices, 2)]], 'link' => url('reports/profit-loss')];
        }

        // what needs attention: the activity bubble's reminders
        $out[] = $this->attention();

        // laid out in rows of four: who buys beside what sells, attention beside the busy hours
        $order = ['kpis', 'trend', 'waterfall', 'categories', 'products', 'customers', 'hours', 'attention', 'origins', 'ages', 'expenses', 'branches'];
        usort($out, fn ($a, $b) => array_search($a['id'], $order) <=> array_search($b['id'], $order));

        return $out;
    }

    /** From sales to net profit: adds up to the Profit / Loss report. */
    protected function waterfall(array $now)
    {
        $steps = [['label' => __('dash.wf_revenue'), 'value' => $now['revenue'], 'kind' => 'total']];
        $steps[] = ['label' => __('dash.wf_cogs'), 'value' => -$now['cogs'], 'kind' => 'step'];
        $steps[] = ['label' => __('dash.wf_gross'), 'value' => $now['gross'], 'kind' => 'total'];
        foreach (['discounts', 'expenses', 'losses'] as $k) {
            if (abs($now[$k]) > 0.005) {
                $steps[] = ['label' => __('dash.wf_' . $k), 'value' => -$now[$k], 'kind' => 'step'];
            }
        }
        if (abs($now['other']) > 0.005) {
            $steps[] = ['label' => __('dash.wf_other'), 'value' => $now['other'], 'kind' => 'step'];
        }
        $steps[] = ['label' => __('dash.wf_net'), 'value' => $now['net'], 'kind' => 'total'];

        return ['id' => 'waterfall', 'type' => 'waterfall', 'size' => 1, 'title' => __('dash.w_waterfall'), 'format' => 'money',
            'steps' => array_map(fn ($s) => $s + ['value' => round($s['value'], 2)], $steps), 'link' => url('reports/profit-loss')];
    }

    /** Sales, profit and money for one span of dates (the Profit / Loss figures). */
    protected function period(TransactionUtil $tu, BusinessReview $rv, $s, $e)
    {
        $pl = $tu->getProfitLossDetails($this->bid, $this->location_id, $s->format('Y-m-d'), $e->format('Y-m-d'), null, $this->permitted);
        $is = $rv->incomeStatement($pl, $rv->costOfSales($this->bid, $this->location_id, $s, $e, $this->permitted));
        $act = $rv->salesActivity($this->bid, $this->location_id, $s, $e, $this->permitted);
        $money = $rv->moneyInOut($this->bid, $this->location_id, $s, $e, $this->permitted);

        return $is + ['sales' => $act['invoiced'], 'count' => $act['count'], 'customers' => $act['customers'], 'returns' => $act['returns'],
            'received' => $money['received']];
    }

    protected function attention()
    {
        $items = [];
        try {
            $src = BusinessReminders::sources($this->user, $this->bid);
            if ($src) {
                foreach ((new BusinessReminders())->items($this->user, $this->bid, $src) as $it) {
                    $items[] = ['text' => strip_tags((string) $it['title']), 'sub' => strip_tags((string) ($it['sub'] ?? '')), 'url' => $it['url'] ?? null,
                        'level' => in_array($it['color'] ?? '', ['#b42318', '#d92d20'], true) ? 'high' : (($it['color'] ?? '') === '#b54708' ? 'mid' : 'low')];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Dashboard: reminders failed', ['error' => $e->getMessage()]);
        }

        return ['id' => 'attention', 'type' => 'alerts', 'size' => 2, 'title' => __('dash.w_attention'), 'items' => array_slice($items, 0, 8), 'empty' => __('dash.attention_none')];
    }
}
