<?php

namespace App\Analytics\Dashboards;

use App\Analytics\Figures;
use App\Analytics\Period;
use App\Utils\BusinessReview;
use App\Utils\HotelFigures;
use App\Utils\HotelIncome;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "How the hotel is doing": the owner's dashboard of a hotel or a guest house. How full it was, what a night brings in,
 * what each part of the house earned (rooms, restaurant, bar, gym, pressing), from sales to net profit, where the
 * bookings come from, the nights already booked, the money by way of paying, what it cost, what needs attention.
 * Occupancy follows the hotel reports (App\Utils\HotelFigures), money the Profit / Loss.
 */
class Hotel extends Owner
{
    const KEY = 'hotel';

    const ICON = 'fa-concierge-bell';

    public static function available($user, $business_id)
    {
        if (! $user) {
            return false;
        }
        $mods = (array) json_decode((string) DB::table('business')->where('id', $business_id)->value('enabled_modules'), true);

        return in_array('hotel', $mods, true) && ($user->can('profit_loss_report.view') || $user->can('hotel.reports'));
    }

    public function build(Period $p)
    {
        $tu = new TransactionUtil();
        $rv = new BusinessReview($tu);
        $f = new Figures($this->bid, $this->location_id, $this->permitted);
        $hourly = $p->by === 'hour';
        $profit = $this->user->can('profit_loss_report.view');
        $mods = (array) json_decode((string) DB::table('business')->where('id', $this->bid)->value('enabled_modules'), true);
        $out = [];

        $occ = $this->nights($p->start, $p->end);
        $occ_then = $p->cstart ? $this->nights($p->cstart, $p->cend) : null;
        $rows = $this->income($p->start, $p->end, $hourly);
        $parts = HotelIncome::totals($rows);
        $all = array_sum($parts);
        $all_then = $p->cstart ? array_sum(HotelIncome::totals($this->income($p->cstart, $p->cend))) : null;
        $book = HotelFigures::bookings($this->bid, $p->start, $p->end);
        $book_then = $p->cstart ? HotelFigures::bookings($this->bid, $p->cstart, $p->cend) : null;
        [$owed, $stays] = HotelFigures::owed($this->bid);
        $now = $profit ? $this->period($tu, $rv, $p->start, $p->end) : null;
        $then = $profit && $p->cstart ? $this->period($tu, $rv, $p->cstart, $p->cend) : null;
        $rec = $f->received($p->start, $p->end, $hourly);
        $q = ['from' => $p->start->format('Y-m-d'), 'to' => $p->end->format('Y-m-d')];
        $rep = fn ($tab) => $this->user->can('hotel.reports') ? url('hotel/reports') . '?' . http_build_query(['tab' => $tab] + $q) : null;
        $k = $occ['kpi'] ?? null;
        $k2 = $occ_then['kpi'] ?? null;
        $spark = $occ && ! $hourly ? $this->nightly($p, $occ['days'], 'sold') : null;

        $items = [
            $this->kpi('ho_occupancy', $k['occupancy'] ?? 0, $k2['occupancy'] ?? null, 'pct', 'up', $spark, $rep('occupancy'),
                $k ? trans_choice('dash.ho_nights', $k['sold'], ['n' => $k['sold']]) . ($occ['until'] ? ' · ' . __('dash.ho_until', ['d' => $occ['until']]) : '') : __('dash.ho_no_night')),
            $this->kpi('ho_adr', $k['adr'] ?? 0, $k2['adr'] ?? null, 'money', 'up', null, $rep('occupancy'), __('dash.ho_adr_note')),
            $this->kpi('ho_revpar', $k['revpar'] ?? 0, $k2['revpar'] ?? null, 'money', 'up', null, $rep('occupancy'), __('dash.ho_revpar_note')),
            $this->kpi('ho_guests', $book['guests'], $book_then['guests'] ?? null, 'int', 'up', null, url('hotel/reservations'),
                __('dash.ho_guests_note', ['n' => $book['arrived'], 'c' => $book['cancelled'] + $book['no_show']])),
            $this->kpi('ho_income', $all, $all_then, 'money', 'up', $p->fold($this->perDay($rows)), $profit ? url('reports/financial-summary') . '?' . http_build_query($this->q($p)) : $rep('revenue'),
                $all > 0 ? __('dash.ho_rooms_share', ['pct' => number_format(($parts['rooms'] ?? 0) * 100 / $all, 0)]) : null),
        ];
        if ($profit) {
            $items[] = $this->kpi('expenses', $now['expenses'], $then['expenses'] ?? null, 'money', 'down', $p->fold($f->expenses($p->start, $p->end, $hourly)), url('expenses'));
            $items[] = $this->kpi('net', $now['net'], $then['net'] ?? null, 'money', 'up', null, url('reports/profit-loss'),
                $now['net_margin'] !== null ? __('dash.margin', ['pct' => number_format($now['net_margin'], 1)]) : null);
        } else {
            $items[] = $this->kpi('received', array_sum($rec), $p->cstart ? array_sum($f->received($p->cstart, $p->cend)) : null, 'money', 'up', $p->fold($rec));
        }
        $items[] = $this->kpi('ho_owed', $owed, null, 'money', 'down', null, $rep('revenue'), trans_choice('dash.ho_stays', $stays, ['n' => $stays]));
        $out[] = ['id' => 'kpis', 'type' => 'kpis', 'size' => 4, 'items' => $items];

        // the money of each part of the house, over time
        $buckets = $p->buckets();
        $series = [];
        foreach (array_keys($parts) as $part) {
            $series[] = ['name' => HotelIncome::label($part), 'type' => 'bar', 'stack' => 'h', 'data' => $this->r($p->fold($this->perDay($rows, $part))), 'color' => HotelIncome::COLORS[$part]];
        }
        if ($p->cstart && $series) {
            $series[] = ['name' => __('dash.s_sales_then', ['dates' => $p->compareLabel()]), 'type' => 'line', 'dashed' => true, 'color' => '#c2410c',
                'data' => $this->r(array_slice($p->fold($this->perDay($this->income($p->cstart, $p->cend, $hourly)), true), 0, count($buckets)))];
        }
        $out[] = ['id' => 'ho_trend', 'type' => 'combo', 'size' => 3, 'title' => __('dash.w_ho_trend'), 'sub' => __('dash.by_' . $p->by), 'format' => 'money', 'x' => array_column($buckets, 'label'),
            'series' => $series ?: [['name' => __('dash.s_sales'), 'type' => 'bar', 'data' => array_fill(0, count($buckets), 0), 'color' => '#1e3a8a']]];
        $out[] = ['id' => 'ho_parts', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_ho_parts'), 'format' => 'money',
            'items' => array_map(fn ($part, $v) => ['name' => HotelIncome::label($part), 'value' => round($v, 2), 'color' => HotelIncome::COLORS[$part]], array_keys($parts), $parts)];

        // how full, night after night
        if (! $hourly) {
            $pct = fn ($days, $compare = false) => $this->rate($p, $days, $compare);
            $s = [['name' => __('dash.k_ho_occupancy'), 'type' => 'bar', 'data' => $occ ? $pct($occ['days']) : array_fill(0, count($buckets), 0), 'color' => '#1e3a8a']];
            if ($occ_then) {
                $s[] = ['name' => __('dash.ho_occ_then', ['dates' => $p->compareLabel()]), 'type' => 'line', 'dashed' => true, 'data' => array_slice($pct($occ_then['days'], true), 0, count($buckets)), 'color' => '#c2410c'];
            }
            $out[] = ['id' => 'ho_occ', 'type' => 'combo', 'size' => 2, 'title' => __('dash.w_ho_occ'), 'sub' => __('dash.by_' . $p->by), 'format' => 'pct', 'x' => array_column($buckets, 'label'), 'series' => $s, 'link' => $rep('occupancy')];
        }
        // the nights to come: what is already booked
        $ahead = HotelFigures::ahead($this->bid);
        $out[] = ['id' => 'ho_ahead', 'type' => 'combo', 'size' => 2, 'title' => __('dash.w_ho_ahead'), 'sub' => __('dash.ho_ahead_sub'), 'format' => 'int',
            'x' => array_map(fn ($d) => $d['date']->translatedFormat('D j'), $ahead), 'link' => url('hotel/calendar'),
            'series' => [
                ['name' => __('dash.s_ho_booked'), 'type' => 'bar', 'stack' => 'a', 'data' => array_map(fn ($d) => $d['taken'] - $d['waiting'], $ahead), 'color' => '#0f766e'],
                ['name' => __('dash.s_ho_waiting'), 'type' => 'bar', 'stack' => 'a', 'data' => array_column($ahead, 'waiting'), 'color' => '#f59e0b'],
                ['name' => __('dash.s_ho_free'), 'type' => 'bar', 'stack' => 'a', 'data' => array_map(fn ($d) => max(0, $d['sellable'] - $d['taken']), $ahead), 'color' => '#d0d5dd'],
            ]];

        if ($profit) {
            $out[] = $this->waterfall($now);
        }
        // the types of room, and where the bookings come from
        if ($occ) {
            $out[] = ['id' => 'ho_types', 'type' => 'table', 'size' => 2, 'title' => __('dash.w_ho_types'),
                'columns' => [['key' => 'name', 'label' => __('dash.ho_type')], ['key' => 'rooms', 'label' => __('dash.ho_rooms'), 'num' => true], ['key' => 'nights', 'label' => __('dash.ho_nights_sold'), 'num' => true],
                    ['key' => 'pct', 'label' => __('dash.k_ho_occupancy'), 'num' => true, 'format' => 'pct'], ['key' => 'adr', 'label' => __('dash.k_ho_adr'), 'num' => true, 'format' => 'money'], ['key' => 'revenue', 'label' => __('dash.ho_brought'), 'num' => true, 'format' => 'money']],
                'rows' => $occ['by_type']->map(fn ($t) => $t + ['adr' => $t['nights'] ? round($t['revenue'] / $t['nights'], 2) : 0])->values()->all()];
            if ($occ['sources']->isNotEmpty()) {
                $out[] = ['id' => 'ho_sources', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_ho_sources'), 'format' => 'int',
                    'items' => $occ['sources']->map(fn ($s) => ['name' => \Illuminate\Support\Facades\Lang::has('hotel.source_' . $s['source']) ? __('hotel.source_' . $s['source']) : (string) $s['source'], 'value' => $s['nights']])->all()];
            }
        }
        // the day of the week that fills, the day that does not: where to lower or raise a price
        if ($occ && count($occ['days']) >= 14) {
            $wd = array_fill(0, 7, [0, 0]);
            foreach ($occ['days'] as $d) {
                $i = $d['date']->dayOfWeekIso - 1;
                $wd[$i] = [$wd[$i][0] + $d['sold'], $wd[$i][1] + $d['sellable']];
            }
            $out[] = ['id' => 'ho_weekdays', 'type' => 'bars', 'size' => 1, 'title' => __('dash.w_ho_weekdays'), 'format' => 'pct', 'x' => array_map(fn ($i) => __('dash.wd_' . $i), range(0, 6)),
                'series' => [['name' => __('dash.k_ho_occupancy'), 'data' => array_map(fn ($w) => $w[1] ? round($w[0] * 100 / $w[1], 1) : 0, $wd), 'color' => '#1e3a8a']]];
        }

        // the kitchen and the bar: what goes out most
        $top = $this->served($p);
        if ($top) {
            $out[] = ['id' => 'ho_served', 'type' => 'hbars', 'size' => 2, 'title' => __('dash.w_ho_served'), 'format' => 'money', 'items' => $top];
        }
        // the halls, the gym and the pressing: people and orders, not only the money
        $sv = HotelFigures::services($this->bid, $p->start, $p->end, $mods);
        $lines = [];
        foreach ($sv as $what => $x) {
            foreach ($x as $key => $n) {
                $lines[] = ['part' => HotelIncome::label($what), 'what' => __('dash.ho_' . $what . '_' . $key), 'n' => $n, 'url' => url(['gym' => 'gym/members', 'hall' => 'halls/bookings'][$what] ?? 'pressing')];
            }
        }
        if ($lines) {
            $out[] = ['id' => 'ho_services', 'type' => 'table', 'size' => 1, 'title' => implode(', ', array_unique(array_column($lines, 'part'))),
                'columns' => [['key' => 'what', 'label' => __('dash.ho_what'), 'link' => 'url'], ['key' => 'n', 'label' => __('dash.ho_number'), 'num' => true, 'format' => 'int']], 'rows' => $lines];
        }

        // how the guests paid, what the house cost
        $pay = $this->methods($p);
        if ($pay) {
            $out[] = ['id' => 'ho_methods', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_ho_methods'), 'format' => 'money', 'items' => $pay];
        }
        if ($profit) {
            $ex = $rv->expensesByCategory($this->bid, $this->location_id, $p->start, $p->end, $this->permitted);
            if ($ex['rows']) {
                $out[] = ['id' => 'expenses', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_expenses'), 'format' => 'money', 'link' => url('expenses'),
                    'items' => array_map(fn ($r) => ['name' => $r['name'] !== '' ? $r['name'] : __('dash.no_category'), 'value' => round($r['amount'], 2)], array_slice($ex['rows'], 0, 8))];
            }
            $out[] = $this->attention();
        }

        $order = ['kpis', 'ho_trend', 'ho_parts', 'ho_occ', 'ho_ahead', 'waterfall', 'ho_types', 'ho_sources', 'ho_served', 'ho_services', 'ho_methods', 'attention', 'ho_weekdays', 'expenses'];
        usort($out, fn ($a, $b) => array_search($a['id'], $order) <=> array_search($b['id'], $order));

        return $out;
    }

    /** Occupancy of the nights that are over; 'until' = the last one, when these dates run past it. */
    protected function nights(Carbon $s, Carbon $e): ?array
    {
        $d = HotelFigures::nightsOver($this->bid, $s, $e);

        return $d ? HotelFigures::occupancy($this->bid, $d[0], $d[1]) + ['until' => $d[1]->lt($e) ? $d[1]->translatedFormat('j M') : null] : null;
    }

    protected function income(Carbon $s, Carbon $e, $hourly = false): array
    {
        return HotelIncome::rows($this->bid, $s->format('Y-m-d'), $e->format('Y-m-d'), $this->location_id, $this->permitted, $hourly);
    }

    protected function perDay(array $rows, $part = null): array
    {
        $x = [];
        foreach ($rows as $r) {
            if ($part === null || $r['part'] === $part) {
                $x[$r['day']] = ($x[$r['day']] ?? 0) + $r['total'];
            }
        }

        return $x;
    }

    protected function nightly(Period $p, array $days, $key, $compare = false): array
    {
        $x = [];
        foreach ($days as $d) {
            $x[$d['date']->format('Y-m-d')] = $d[$key];
        }

        return $p->fold($x, $compare);
    }

    /** Occupancy of each day, week or month of the axis: nights sold / nights to sell. */
    protected function rate(Period $p, array $days, $compare = false): array
    {
        $sold = $this->nightly($p, $days, 'sold', $compare);
        $can = $this->nightly($p, $days, 'sellable', $compare);

        return array_map(fn ($a, $b) => $b ? round($a * 100 / $b, 1) : 0, $sold, $can);
    }

    /** The dishes and drinks that bring in most: ordinary products, not the services of the stay. */
    protected function served(Period $p): array
    {
        $q = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')->whereNull('l.parent_sell_line_id')
            ->whereDate('t.transaction_date', '>=', $p->start->format('Y-m-d'))->whereDate('t.transaction_date', '<=', $p->end->format('Y-m-d'));
        foreach (array_keys(HotelIncome::SKUS) as $sku) {
            $q->where('p.sku', 'not like', $sku . '%');
        }
        (new Figures($this->bid, $this->location_id, $this->permitted))->scoped($q, 't.location_id');

        return $q->groupBy('p.id', 'p.name')->selectRaw('p.name, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) total, SUM(l.quantity - l.quantity_returned) n')->orderByDesc('total')->limit(10)->get()
            ->filter(fn ($r) => $r->total > 0)->map(fn ($r) => ['name' => $r->name, 'value' => round((float) $r->total, 2), 'note' => __('dash.ho_times', ['n' => (float) $r->n])])->values()->all();
    }

    /** Money received from guests and customers, by way of paying (an advance used is not new money). */
    protected function methods(Period $p): array
    {
        $types = (new TransactionUtil())->payment_types(null, false, $this->bid);
        $q = DB::table('transaction_payments as tp')->leftJoin('transactions as t', 't.id', '=', 'tp.transaction_id')->where('tp.business_id', $this->bid)->whereNull('tp.parent_id')->where('tp.method', '!=', 'advance')
            ->where(fn ($w) => $w->where('t.type', 'sell')->orWhere(fn ($a) => $a->whereNull('tp.transaction_id')->where('tp.is_advance', 1)->where('tp.payment_type', 'credit')))
            ->whereDate('tp.paid_on', '>=', $p->start->format('Y-m-d'))->whereDate('tp.paid_on', '<=', $p->end->format('Y-m-d'));

        return $q->groupBy('tp.method')->selectRaw('tp.method m, SUM(IF(tp.is_return = 1, -1, 1) * tp.amount) total')->orderByDesc('total')->get()->filter(fn ($r) => $r->total > 0)
            ->map(fn ($r) => ['name' => $types[$r->m] ?? $r->m, 'value' => round((float) $r->total, 2)])->values()->all();
    }
}
