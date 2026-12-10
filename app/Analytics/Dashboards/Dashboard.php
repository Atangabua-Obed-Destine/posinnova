<?php

namespace App\Analytics\Dashboards;

use App\Analytics\Period;

/**
 * PosInnova dashboards: one dashboard = a list of widgets (plain arrays, drawn by public/js/pi-dash.js with ECharts).
 *
 * Widget types: kpis (figure cards with the change and a small trend), combo (bars + lines on a time axis), bars,
 * hbars (ranked bars), donut, waterfall (from one total to another), heatmap (two axes), funnel, sankey (flows),
 * gauge, alerts (things to look at), table. Every widget has id, type, size (1-4 of 4 columns), title; values are raw
 * numbers with a 'format' (money, int, pct, days, minutes); 'link' opens the report behind it, 'drill' a point's list.
 */
abstract class Dashboard
{
    const KEY = '';

    const ICON = 'fa-chart-bar';

    protected $user;

    protected $bid;

    protected $location_id;

    protected $permitted;

    public function __construct($user, $business_id, $location_id, $permitted)
    {
        $this->user = $user;
        $this->bid = $business_id;
        $this->location_id = $location_id;
        $this->permitted = $permitted;
    }

    abstract public static function available($user, $business_id);

    /** @return array the widgets */
    abstract public function build(Period $p);

    /** A figure card: the value, the value compared with, the change in %, which way is good, a small trend, where it opens. */
    protected function kpi($key, $value, $then, $format, $good, $spark = null, $link = null, $note = null)
    {
        $delta = null;
        if ($then !== null && abs((float) $then) > 0.005) {
            $delta = round(((float) $value - (float) $then) / abs((float) $then) * 100, 1);
        }

        return ['key' => $key, 'label' => __('dash.k_' . $key), 'value' => round((float) $value, 2), 'then' => $then === null ? null : round((float) $then, 2),
            'delta' => $delta, 'good' => $good, 'format' => $format, 'spark' => $spark ? $this->r($spark) : null, 'link' => $link, 'note' => $note];
    }

    protected function r(array $xs)
    {
        return array_map(fn ($x) => round((float) $x, 2), $xs);
    }

    /** The query string a report link carries for these dates and branch. */
    protected function q(Period $p)
    {
        return array_filter(['period' => 'custom', 'start' => $p->start->format('Y-m-d'), 'end' => $p->end->format('Y-m-d'), 'location_id' => $this->location_id],
            fn ($v) => $v !== null && $v !== '');
    }
}
