@extends('layouts.app')
@section('title', __('growth.menu'))

@section('content')
@php
    $m = fn ($n) => $n === null ? '—' : $tu->num_f($n, true);
    $pc = fn ($n) => $n === null ? '—' : number_format($n, abs($n) < 10 ? 1 : 0) . '%';
    $delta = function ($ch) {
        if ($ch === null) {
            return '<span class="br-flat">—</span>';
        }
        if (abs($ch) < 0.5) {
            return '<span class="br-flat">= 0%</span>';
        }

        return '<span class="' . ($ch > 0 ? 'br-up' : 'br-down') . '">' . ($ch > 0 ? '▲' : '▼') . ' ' . number_format(abs($ch), abs($ch) < 10 ? 1 : 0) . '%</span>';
    };
    $mon = fn ($c) => ucfirst($c->locale(app()->getLocale())->isoFormat('MMM YYYY'));
    $monthName = fn ($n) => ucfirst(\Carbon\Carbon::create(2026, $n, 1)->locale(app()->getLocale())->isoFormat('MMMM'));
    $dayName = fn ($w) => ucfirst(\Carbon\Carbon::create(2026, 11, 29)->addDays($w)->locale(app()->getLocale())->isoFormat('dddd')); // 30 Nov 2026 is a Monday
    $cat = fn ($n) => ($n === null || $n === '') ? __('growth.no_name') : $n;
@endphp
<section class="content-header no-print">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('growth.menu') }}
        <small class="tw-text-gray-600">{{ __('growth.lead') }}</small>
    </h1>
</section>

<section class="content">
    @include('business_review.partials.styles')
    <style>
        .gr .br-h { scroll-margin-top: 70px; }
        .gr-verdict { display: flex; gap: 14px; align-items: flex-start; border-radius: 14px; padding: 14px 16px; margin-bottom: 14px; border: 1px solid; }
        .gr-verdict.growing { background: #ecfdf3; border-color: #abefc6; color: #054f31; }
        .gr-verdict.steady { background: #f2f4f7; border-color: #d0d5dd; color: #344054; }
        .gr-verdict.falling { background: #fef3f2; border-color: #fecdca; color: #7a271a; }
        .gr-verdict.new { background: #eff8ff; border-color: #b2ddff; color: #194185; }
        .gr-verdict .ic { font-size: 26px; line-height: 1; margin-top: 2px; }
        .gr-verdict b { display: block; font-size: 17px; margin-bottom: 2px; }
        .gr-chart { height: 300px; margin: 6px 0 4px; }
        .gr-chart.small { height: 230px; }
        .gr-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin: 4px 0 10px; }
        .gr-tabs button { border: 1px solid #d0d5dd; background: #fff; border-radius: 999px; padding: 4px 12px; font-weight: 600; font-size: 13px; color: #344054; }
        .gr-tabs button.on { background: #101828; border-color: #101828; color: #fff; }
        .gr-pane { display: none; } .gr-pane.on { display: block; }
        .gr-list li { margin-bottom: 3px; }
        .gr-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 14px; }
        .gr-filters .form-control { height: 38px; border-radius: 8px; }
        .gr-filters label { font-size: 12px; color: #475467; font-weight: 600; margin-bottom: 3px; display: block; }
        .gr-plan-head { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; }
        @media print { .no-print, .gr-filters, .main-footer { display: none !important; } .br-sheet { border: 0; box-shadow: none; padding: 0; } .gr-pane { display: block !important; } }
    </style>

    @if (count($locations) > 1)
        <form method="GET" class="gr-filters no-print" id="gr_filters">
            <div>
                <label for="gr_location">{{ __('business.location') }}</label>
                <select name="location_id" id="gr_location" class="form-control" onchange="this.form.submit()">
                    <option value="">{{ __('review.all_locations') }}</option>
                    @foreach ($locations as $id => $name)
                        <option value="{{ $id }}" {{ (string) $location_id === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <input type="hidden" name="plan" value="{{ $d['plan']['n'] ?? '' }}">
        </form>
    @endif

    <div class="br-sheet gr" id="gr_report">
    <div class="br">
        <table class="br-head"><tr>
            <td style="width:62%;">
                <div class="br-biz">{{ $biz->name }}</div>
                @if ($location_name) <div class="br-sub">{{ $location_name }}</div> @endif
                <div class="br-title">{{ __('growth.title') }}</div>
                @if ($d['has_data'])
                    <div class="br-sub">{{ __('growth.since', ['month' => $mon($d['first'])]) }}</div>
                @endif
            </td>
            <td class="br-meta">{{ __('review.prepared_with') }} <strong>I-NNOVA POS</strong><br>
                {{ __('review.generated', ['date' => $tu->format_date(now()->format('Y-m-d H:i'), true)]) }}<br>
                <a href="#" class="no-print" onclick="window.print(); return false;"><i class="fas fa-print"></i> {{ __('review.print') }}</a>
                @if (\App\Utils\Ai\BusinessAssistant::available(auth()->user(), session('user.business_id')))
                    <br><button type="button" class="tw-dw-btn tw-dw-btn-sm tw-text-white tw-border-none no-print" style="margin-top:6px;background:linear-gradient(90deg,#4f46e5,#7c3aed);" id="br_ai_explain"
                        data-pi-ask="{{ __('ai.explain_growth') }}" data-pi-page="growth"><span aria-hidden="true">✨</span> {{ __('ai.explain') }}</button>
                @endif
            </td>
        </tr></table>
        <div class="br-rule"></div>

        @if (! $d['has_data'])
            <p class="br-muted" id="gr_no_data">{{ __('growth.no_data') }}</p>
        @else
        @php $dir = $d['direction']; $so = $d['month_so_far']; @endphp

        {{-- is it going well? --}}
        <div class="gr-verdict {{ $dir['state'] }}" id="gr_verdict" data-state="{{ $dir['state'] }}">
            <span class="ic">{{ ['growing' => '📈', 'steady' => '➖', 'falling' => '📉', 'new' => '🌱'][$dir['state']] }}</span>
            <div>
                <b>{{ __('growth.state_' . $dir['state']) }}</b>
                @if ($dir['state'] !== 'new')
                    {{ __('growth.verdict_' . (($dir['metric'] ?? 'profit') === 'sales' ? 'sales_' : '') . $dir['basis'], ['from' => $mon($dir['last3'][0]), 'to' => $mon($dir['last3'][1]),
                        'profit' => $m($dir['profit']), 'sales' => $m($dir['sales']), 'pct' => $pc(abs($dir['change'])),
                        'way' => __($dir['change'] >= 0 ? 'growth.more' : 'growth.less')]) }}
                    @if (($dir['metric'] ?? 'profit') === 'sales')<br><em>{{ __('growth.by_sales_note') }}</em>@endif
                @else
                    {{ __('growth.verdict_new') }}
                @endif
                @if ($dir['rate_profit'] !== null || $dir['rate_sales'] !== null)
                    <br>{{ __('growth.rate', ['n' => $dir['rate_months'], 'sales' => $pc($dir['rate_sales']), 'profit' => $pc($dir['rate_profit'])]) }}
                @endif
                @if ($dir['margin'] !== null && $dir['margin_before'] !== null && abs($dir['margin'] - $dir['margin_before']) >= 1)
                    <br>{{ __($dir['margin'] > $dir['margin_before'] ? 'growth.margin_up' : 'growth.margin_down', ['now' => $pc($dir['margin']), 'before' => $pc($dir['margin_before'])]) }}
                @endif
            </div>
        </div>

        <table class="br-kpis br-keep"><tr>
            <td><div class="br-kpi" id="gr_kpi_month">
                <div class="br-kpi-label">{{ __('growth.kpi_month', ['n' => $so['days']]) }}</div>
                <div class="br-kpi-val">{{ $m($so['now']['profit'] ?? 0) }}</div>
                <div class="br-kpi-sub">{{ __('growth.kpi_month_sub', ['sales' => $m($so['now']['sales'] ?? 0)]) }} · {!! $delta($so['profit_change']) !!}</div>
            </div></td>
            <td><div class="br-kpi" id="gr_kpi_pace">
                <div class="br-kpi-label">{{ __('growth.kpi_pace') }}</div>
                <div class="br-kpi-val">{{ $m($so['pace_profit']) }}</div>
                <div class="br-kpi-sub">{{ __('growth.kpi_pace_sub', ['sales' => $m($so['pace_sales'])]) }}</div>
            </div></td>
            <td><div class="br-kpi" id="gr_kpi_rate">
                <div class="br-kpi-label">{{ __('growth.kpi_rate') }}</div>
                <div class="br-kpi-val">{{ $dir['rate_profit'] === null ? '—' : (($dir['rate_profit'] > 0 ? '+' : '') . $pc($dir['rate_profit'])) }}</div>
                <div class="br-kpi-sub">{{ $dir['rate_profit'] === null ? __('growth.kpi_rate_wait') : __('growth.kpi_rate_sub', ['n' => $dir['rate_months']]) }}</div>
            </div></td>
            <td><div class="br-kpi" id="gr_kpi_best">
                <div class="br-kpi-label">{{ __('growth.kpi_best_month') }}</div>
                <div class="br-kpi-val">{{ $d['seasons']['best'] ? $monthName($d['seasons']['best'][0]) : '—' }}</div>
                <div class="br-kpi-sub">{{ $d['seasons']['full_year'] ? __('growth.kpi_best_month_sub') : __('growth.kpi_best_month_partial', ['n' => $d['seasons']['months_seen']]) }}</div>
            </div></td>
        </tr></table>

        {{-- month by month --}}
        <div class="br-h" id="gr_trend">{{ __('growth.h_trend') }}</div>
        <p class="br-intro">{{ __('growth.i_trend') }}</p>
        <div class="gr-chart no-print" id="gr_chart_trend"></div>
        <details class="no-print-open">
            <summary class="no-print" style="cursor:pointer;font-weight:700;color:#1d4ed8;">{{ __('growth.show_table') }}</summary>
            <div class="br-scroll">
            <table class="br-t" id="gr_trend_table">
                <thead><tr><th>{{ __('growth.c_month') }}</th><th class="num">{{ __('growth.c_sales') }}</th><th class="num">{{ __('growth.c_vs_prev') }}</th><th class="num">{{ __('growth.c_vs_ly') }}</th>
                    <th class="num">{{ __('growth.c_profit') }}</th><th class="num">{{ __('growth.c_margin') }}</th><th class="num">{{ __('growth.c_expenses') }}</th><th class="num">{{ __('growth.c_net') }}</th><th class="num">{{ __('growth.c_invoices') }}</th></tr></thead>
                <tbody>
                @foreach (array_reverse($d['trend'], true) as $k => $r)
                    <tr data-month="{{ $k }}"><td>{{ $mon($r['month']) }}@if ($k === $d['today']->format('Y-m')) <span class="br-pill info">{{ __('growth.so_far') }}</span>@endif</td>
                        <td class="num">{{ $m($r['sales']) }}</td><td class="num">{!! $delta($r['sales_vs_prev']) !!}</td><td class="num">{!! $delta($r['sales_vs_ly']) !!}</td>
                        <td class="num">{{ $m($r['profit']) }}</td><td class="num">{{ $pc($r['margin']) }}</td><td class="num">{{ $m($r['expenses']) }}</td>
                        <td class="num {{ $r['net'] < 0 ? 'br-neg' : '' }}">{{ $m($r['net']) }}</td><td class="num">{{ number_format($r['invoices']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </details>

        {{-- best months of the year --}}
        <div class="br-h" id="gr_seasons">{{ __('growth.h_seasons') }}</div>
        <p class="br-intro">{{ $d['seasons']['full_year'] ? __('growth.i_seasons') : __('growth.i_seasons_partial', ['n' => $d['seasons']['months_seen']]) }}</p>
        <div class="gr-chart small no-print" id="gr_chart_seasons"></div>
        @if ($d['seasons']['best'])
            <ul class="gr-list">
                <li>{{ __('growth.best_months', ['list' => implode(', ', array_map($monthName, $d['seasons']['best']))]) }}</li>
                @if ($d['seasons']['full_year'])<li>{{ __('growth.weak_months', ['list' => implode(', ', array_map($monthName, $d['seasons']['weakest']))]) }}</li>@endif
                <li>{{ __('growth.season_tip') }}</li>
            </ul>
        @endif

        {{-- best days --}}
        <div class="br-h" id="gr_days">{{ __('growth.h_days') }}</div>
        <p class="br-intro">{{ __('growth.i_days') }}</p>
        <table class="br-two"><tr>
            <td class="col l"><div class="gr-chart small no-print" id="gr_chart_days"></div></td>
            <td class="col r">
                <ul class="gr-list">
                    <li>{!! __('growth.best_day', ['day' => '<strong>' . e($dayName($d['days']['best'])) . '</strong>', 'pct' => $pc(($d['days']['weekdays'][$d['days']['best']]['index'] ?? 100) - 100)]) !!}</li>
                    <li>{!! __('growth.weak_day', ['day' => '<strong>' . e($dayName($d['days']['weakest'])) . '</strong>', 'pct' => $pc(100 - ($d['days']['weekdays'][$d['days']['weakest']]['index'] ?? 100))]) !!}</li>
                    @foreach (['start', 'middle', 'end'] as $part)
                        <li>{{ __('growth.part_' . $part, ['pct' => $pc($d['days']['parts'][$part]['share'])]) }}</li>
                    @endforeach
                    <li>{{ __('growth.days_tip') }}</li>
                </ul>
            </td>
        </tr></table>

        {{-- rising and falling --}}
        @php $mv = $d['movers']; @endphp
        <div class="br-h" id="gr_movers">{{ __('growth.h_movers') }}</div>
        <p class="br-intro">{{ __('growth.i_movers', ['from' => $mon($mv['from']), 'to' => $mon($mv['to']), 'pfrom' => $mon($mv['prev_from']), 'pto' => $mon($mv['prev_to'])]) }}</p>
        <div class="gr-tabs no-print" role="tablist">
            @foreach (['category', 'brand', 'product'] as $i => $kind)
                @if ($kind !== 'brand' || $mv['brand']['count'] > 1)
                    <button type="button" class="{{ $i === 0 ? 'on' : '' }}" data-pane="gr_pane_{{ $kind }}">{{ __('growth.tab_' . $kind) }}</button>
                @endif
            @endforeach
        </div>
        @foreach (['category', 'brand', 'product'] as $i => $kind)
            @if ($kind !== 'brand' || $mv['brand']['count'] > 1)
            <div class="gr-pane {{ $i === 0 ? 'on' : '' }}" id="gr_pane_{{ $kind }}">
                <div class="br-scroll">
                <table class="br-t" id="gr_movers_{{ $kind }}">
                    <thead><tr><th>{{ __('growth.tab_' . $kind) }}</th><th class="num">{{ __('growth.c_sales_3m') }}</th><th class="num">{{ __('growth.c_share') }}</th>
                        <th class="num">{{ __('growth.c_profit') }}</th><th class="num">{{ __('growth.c_vs_prev3') }}</th><th class="num">{{ __('growth.c_vs_ly') }}</th></tr></thead>
                    <tbody>
                    @foreach ($mv[$kind]['top'] as $r)
                        <tr><td>{{ $cat($r['name']) }}</td><td class="num">{{ $m($r['revenue']) }}</td><td class="num">{{ $pc($r['share']) }}</td>
                            <td class="num">{{ $m($r['profit']) }}</td><td class="num">{!! $delta($r['change']) !!}</td><td class="num">{!! $delta($r['vs_ly']) !!}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                <table class="br-two" style="margin-top:8px;"><tr>
                    <td class="col l"><div class="br-kpi-label br-pos">▲ {{ __('growth.rising') }}</div>
                        <ul class="gr-list">@forelse ($mv[$kind]['up'] as $r)<li>{{ $cat($r['name']) }}: +{{ $m($r['delta']) }}</li>@empty<li class="br-muted">—</li>@endforelse</ul></td>
                    <td class="col r"><div class="br-kpi-label br-neg">▼ {{ __('growth.falling') }}</div>
                        <ul class="gr-list">@forelse ($mv[$kind]['down'] as $r)<li>{{ $cat($r['name']) }}: {{ $m($r['delta']) }}</li>@empty<li class="br-muted">—</li>@endforelse</ul></td>
                </tr></table>
            </div>
            @endif
        @endforeach

        {{-- plan a month --}}
        @php $pl = $d['plan']; @endphp
        <div class="br-h" id="gr_plan">
            <div class="gr-plan-head">
                <span>{{ __('growth.h_plan', ['month' => $monthName($pl['n'])]) }}</span>
                <form method="GET" class="no-print" id="gr_plan_form" style="margin:0;">
                    @if ($location_id) <input type="hidden" name="location_id" value="{{ $location_id }}"> @endif
                    <select name="plan" id="gr_plan_month" class="form-control input-sm" onchange="this.form.submit()" aria-label="{{ __('growth.choose_month') }}" style="height:32px;">
                        @foreach (range(1, 12) as $n)
                            <option value="{{ $n }}" {{ $n === $pl['n'] ? 'selected' : '' }}>{{ $monthName($n) }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>
        @if (empty($pl['past']))
            <p class="br-muted" id="gr_plan_none">{{ __('growth.plan_none', ['month' => $monthName($pl['n'])]) }}</p>
        @else
            <p class="br-intro">{{ __('growth.i_plan', ['month' => $monthName($pl['n']), 'n' => $pl['years']]) }}</p>
            <ul class="gr-list" id="gr_plan_points">
                <li>{{ __('growth.plan_avg', ['month' => $monthName($pl['n']), 'sales' => $m($pl['avg_sales']), 'profit' => $m($pl['avg_profit'])]) }}
                    @if ($pl['index'] !== null) {{ __($pl['index'] >= 100 ? 'growth.plan_above' : 'growth.plan_below', ['pct' => $pc(abs($pl['index'] - 100))]) }} @endif</li>
                @if ($pl['weekdays'])<li>{{ __('growth.plan_days', ['days' => implode(', ', array_map($dayName, array_keys($pl['weekdays'])))]) }}</li>@endif
                @if ($pl['categories'])<li>{{ __('growth.plan_cats', ['list' => implode(', ', array_map(fn ($c) => $cat($c['name']) . ' (' . $pc($c['share']) . ')', array_slice($pl['categories'], 0, 4)))]) }}</li>@endif
            </ul>
            <table class="br-t" id="gr_plan_past" style="max-width:720px;margin-bottom:10px;">
                <thead><tr><th>{{ __('growth.c_month') }}</th><th class="num">{{ __('growth.c_sales') }}</th><th class="num">{{ __('growth.c_profit') }}</th><th class="num">{{ __('growth.c_margin') }}</th><th class="num">{{ __('growth.c_vs_month_before') }}</th></tr></thead>
                <tbody>@foreach ($pl['past'] as $r)<tr><td>{{ $mon($r['month']) }}</td><td class="num">{{ $m($r['sales']) }}</td><td class="num">{{ $m($r['profit']) }}</td><td class="num">{{ $pc($r['margin']) }}</td><td class="num">{!! $delta($r['vs_before']) !!}</td></tr>@endforeach</tbody>
            </table>
            @if ($pl['products'])
                <div class="br-kpi-label" style="margin:6px 0 4px;">{{ __('growth.plan_products', ['month' => $monthName($pl['n'])]) }}</div>
                <div class="br-scroll">
                <table class="br-t" id="gr_plan_products">
                    <thead><tr><th>{{ __('growth.c_product') }}</th><th class="num">{{ __('growth.c_sold_then') }}</th><th class="num">{{ __('growth.c_sales') }}</th><th class="num">{{ __('growth.c_stock_now') }}</th><th class="num">{{ __('growth.c_to_get') }}</th></tr></thead>
                    <tbody>
                    @foreach ($pl['products'] as $r)
                        <tr data-vid="{{ $r['vid'] }}"><td>{{ $r['name'] }}@if ($r['category'])<div class="br-muted br-small">{{ $r['category'] }}</div>@endif</td>
                            <td class="num">{{ rtrim(rtrim(number_format($r['qty'], 1), '0'), '.') }}</td><td class="num">{{ $m($r['revenue']) }}</td>
                            <td class="num">{{ $r['stock'] === null ? '—' : rtrim(rtrim(number_format($r['stock'], 1), '0'), '.') }}</td>
                            <td class="num {{ ($r['to_get'] ?? 0) > 0 ? 'br-neg' : '' }}">{{ $r['to_get'] === null ? '—' : (($r['to_get'] > 0) ? rtrim(rtrim(number_format($r['to_get'], 1), '0'), '.') : '✓') }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                <p class="br-muted br-small">{{ __('growth.plan_note') }}@if (! empty($can_purchase)) <a href="{{ url('purchases/create') }}" class="no-print">{{ __('growth.plan_order') }} &rarr;</a>@endif</p>
            @endif
        @endif
        @endif
        <div class="br-foot">{{ __('growth.foot') }}</div>
    </div>
    </div>
</section>
@endsection

@section('javascript')
@if ($d['has_data'])
@php
    $chart = [
        'months' => array_values(array_map(fn ($r) => $mon($r['month']), $d['trend'])),
        'sales' => array_values(array_map(fn ($r) => round($r['sales'], 2), $d['trend'])),
        'profit' => array_values(array_map(fn ($r) => round($r['profit'], 2), $d['trend'])),
        'net' => array_values(array_map(fn ($r) => round($r['net'], 2), $d['trend'])),
        'season_names' => array_map($monthName, range(1, 12)),
        'season_sales' => array_values(array_map(fn ($r) => $r['sales'] === null ? null : round($r['sales'], 2), $d['seasons']['rows'])),
        'season_profit' => array_values(array_map(fn ($r) => $r['profit'] === null ? null : round($r['profit'], 2), $d['seasons']['rows'])),
        'day_names' => array_map($dayName, range(1, 7)),
        'days' => array_values(array_map(fn ($r) => round($r['avg'], 2), $d['days']['weekdays'])),
        'l' => ['sales' => __('growth.c_sales'), 'profit' => __('growth.c_profit'), 'net' => __('growth.c_net'), 'avg_sales' => __('growth.avg_sales_day'),
            'avg_month_sales' => __('growth.avg_month_sales'), 'avg_month_profit' => __('growth.avg_month_profit')],
    ];
@endphp
<script>
    $(function () {
        var C = @json($chart);
        $('.gr-tabs button').on('click', function () {
            $(this).addClass('on').siblings().removeClass('on');
            $('.gr-pane').removeClass('on');
            $('#' + $(this).data('pane')).addClass('on');
        });
        if (typeof Highcharts === 'undefined') { return; }
        var money = function () { return __currency_trans_from_en(this.value, false); };
        var base = { credits: { enabled: false }, title: { text: null }, legend: { itemStyle: { fontWeight: '600' } },
            tooltip: { shared: true, valueDecimals: 0 }, chart: { style: { fontFamily: 'inherit' } } };
        Highcharts.chart('gr_chart_trend', Highcharts.merge(base, {
            xAxis: { categories: C.months }, yAxis: { title: { text: null }, labels: { formatter: money } },
            series: [{ type: 'column', name: C.l.sales, data: C.sales, color: '#b2ccff' },
                     { type: 'line', name: C.l.profit, data: C.profit, color: '#16a34a', lineWidth: 3 },
                     { type: 'line', name: C.l.net, data: C.net, color: '#7a5af8', dashStyle: 'ShortDash' }]
        }));
        Highcharts.chart('gr_chart_seasons', Highcharts.merge(base, {
            xAxis: { categories: C.season_names }, yAxis: { title: { text: null }, labels: { formatter: money } },
            series: [{ type: 'column', name: C.l.avg_month_sales, data: C.season_sales, color: '#84adff' },
                     { type: 'column', name: C.l.avg_month_profit, data: C.season_profit, color: '#32d583' }]
        }));
        Highcharts.chart('gr_chart_days', Highcharts.merge(base, {
            legend: { enabled: false }, xAxis: { categories: C.day_names }, yAxis: { title: { text: null }, labels: { formatter: money } },
            series: [{ type: 'column', name: C.l.avg_sales, data: C.days, color: '#fdb022' }]
        }));
    });
</script>
@endif
@endsection
