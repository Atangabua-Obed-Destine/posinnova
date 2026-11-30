{{-- PosInnova: Business insights (App\Utils\BusinessInsights::build). Same markup on screen, on paper
     and in the PDF (dompdf: tables only). --}}
@php
    $m = fn ($n) => $tu->num_f($n, true);
    $q = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
    $dt = fn ($c) => $tu->format_date($c->format('Y-m-d'));
    $pc = fn ($n) => $n === null ? '—' : number_format($n, 1) . '%';
    $screen = empty($pdf);
    $t = $d['totals'];
    $prev = $d['previous'];
    $delta = function ($ch, $good_up = true) {
        if ($ch === null) {
            return '<span class="br-flat">—</span>';
        }
        if (abs($ch) < 0.5) {
            return '<span class="br-flat">= 0%</span>';
        }
        $good = ($ch > 0) === $good_up;

        return '<span class="' . ($good ? 'br-up' : 'br-down') . '">' . ($ch > 0 ? '▲' : '▼') . ' ' . number_format(abs($ch), abs($ch) < 10 ? 1 : 0) . '%</span>';
    };
    $bar = function ($pct, $tone = '') {
        $pct = max(0, min(100, (float) $pct));
        if ($pct < 0.5) {
            return '<table class="br-bar"><tr><td class="rest"></td></tr></table>';
        }

        return '<table class="br-bar"><tr><td class="fill ' . $tone . '" style="width:' . round($pct, 1) . '%"></td>' . ($pct < 99.5 ? '<td class="rest"></td>' : '') . '</tr></table>';
    };
    $verdict_pill = ['invest' => 'ok', 'grow' => 'ok', 'keep' => 'info', 'watch' => 'bad', 'reduce' => 'warn', 'idle' => 'warn'];
    $asleep_total = $d['asleep']['dead_value'] + $d['asleep']['over_value'];
    $cat_name = fn ($n) => ($n === null || $n === '') ? __('insights.no_category') : $n;
    $edit_url = fn ($pid) => action([\App\Http\Controllers\ProductController::class, 'edit'], [$pid]);
@endphp
<div class="br in">
    {{-- header --}}
    <table class="br-head">
        <tr>
            <td style="width:62%;">
                @if (! empty($logo))
                    <img src="{{ $logo }}" class="br-logo" alt=""><br>
                @endif
                <div class="br-biz">{{ $biz->name }}</div>
                @if ($location_name) <div class="br-sub">{{ $location_name }}</div> @endif
                <div class="br-title">{{ __('insights.title') }}</div>
                <div class="br-sub">{{ $dt($d['start']) }} – {{ $dt($d['end']) }} · {{ trans_choice('review.days_n', $d['days'], ['n' => $d['days']]) }}</div>
            </td>
            <td class="br-meta">
                {{ __('review.prepared_with') }} <strong>I-NNOVA POS</strong><br>
                {{ __('review.generated', ['date' => $tu->format_date(now()->format('Y-m-d H:i'), true)]) }}<br>
                @if (! empty($prepared_by)) {{ __('review.by', ['name' => $prepared_by]) }}<br> @endif
                <span class="br-muted">{{ __('review.compared_with', ['from' => $dt($prev['start']), 'to' => $dt($prev['end'])]) }}</span>
            </td>
        </tr>
    </table>
    <div class="br-rule"></div>

    {{-- key figures --}}
    <table class="br-kpis br-keep">
        <tr>
            <td><div class="br-kpi" id="in_kpi_profit">
                <div class="br-kpi-label">{{ __('review.kpi_gross') }}</div>
                <div class="br-kpi-val">{{ $m($t['profit']) }}</div>
                <div class="br-kpi-sub">{{ __('review.margin_of', ['pct' => $pc($t['margin'])]) }} · {!! $delta($t['profit_change']) !!}</div>
            </div></td>
            <td><div class="br-kpi" id="in_kpi_sales">
                <div class="br-kpi-label">{{ __('review.kpi_sales') }}</div>
                <div class="br-kpi-val">{{ $m($t['revenue']) }}</div>
                <div class="br-kpi-sub">{{ trans_choice('insights.products_sold', $t['products_sold'], ['n' => number_format($t['products_sold'])]) }} · {!! $delta($t['revenue_change']) !!}</div>
            </div></td>
            <td><div class="br-kpi" id="in_kpi_stock">
                <div class="br-kpi-label">{{ __('insights.kpi_stock') }}</div>
                <div class="br-kpi-val">{{ $m($t['stock_value']) }}</div>
                <div class="br-kpi-sub">{{ __('insights.kpi_stock_return', ['pct' => $t['return'] === null ? '—' : number_format($t['return'], 0) . '%']) }}</div>
            </div></td>
            <td><div class="br-kpi" id="in_kpi_asleep">
                <div class="br-kpi-label">{{ __('insights.kpi_asleep') }}</div>
                <div class="br-kpi-val">{{ $m($asleep_total) }}</div>
                <div class="br-kpi-sub">{{ __('insights.kpi_asleep_sub', ['pct' => $t['stock_value'] > 0 ? number_format($asleep_total / $t['stock_value'] * 100, 0) . '%' : '—']) }}</div>
            </div></td>
        </tr>
    </table>

    @if ($d['checks']['zero_cost_value'] > 0)
        <div class="in-warn br-keep" id="in_warn_costs">
            <strong>{{ __('insights.warn_title') }}</strong>
            {{ trans_choice('insights.warn_text', $d['checks']['zero_cost_products'], ['n' => $d['checks']['zero_cost_products'], 'amount' => $m($d['checks']['zero_cost_value'])]) }}
            @if ($screen) <a href="#in_checks">{{ __('insights.warn_link') }}</a> @endif
        </div>
    @endif
    @if (($d['checks']['uncosted_value'] ?? 0) > 0)
        <div class="in-warn br-keep" id="in_warn_uncosted">
            <strong>{{ __('insights.warn_unc_title') }}</strong>
            {{ trans_choice('insights.warn_unc_text', $d['checks']['uncosted_products'], ['n' => $d['checks']['uncosted_products'], 'amount' => $m($d['checks']['uncosted_value'])]) }}
            @if ($screen) <a href="#in_checks">{{ __('insights.warn_unc_link') }}</a> @endif
        </div>
    @endif
    @if ($d['checks']['suspect_products'] > 0)
        <div class="in-warn br-keep" id="in_warn_suspect">
            <strong>{{ __('insights.warn_suspect_title') }}</strong>
            {{ trans_choice('insights.warn_suspect_text', $d['checks']['suspect_products'], ['n' => $d['checks']['suspect_products'], 'amount' => $m($d['checks']['suspect_loss'])]) }}
            @if ($screen) <a href="#in_checks">{{ __('insights.warn_link') }}</a> @endif
        </div>
    @endif

    {{-- what to do --}}
    <div class="br-h" id="in_recs">{{ __('insights.h_recs') }}</div>
    <div class="br-intro">{{ __('insights.i_recs') }}</div>
    <table class="br-obs br-keep" id="in_rec_list">
        @foreach ($d['recommendations'] as $i => $r)
            <tr>
                <td style="width:22px;"><span class="br-dot {{ $r[0] }}"></span></td>
                <td>{{ $r[1] }} @if ($screen && $r[2]) <a href="#{{ $r[2] }}" class="in-more">{{ __('insights.see') }}</a> @endif</td>
            </tr>
        @endforeach
    </table>

    {{-- categories --}}
    <div class="br-h" id="in_categories">{{ __('insights.h_categories') }}</div>
    <div class="br-intro">{{ __('insights.i_categories') }}</div>
    <div class="br-scroll">
        <table class="br-t" id="in_cat_table">
            <thead><tr>
                <th>{{ __('insights.c_category') }}</th>
                <th class="num">{{ __('insights.c_sales') }}</th>
                <th class="num">{{ __('insights.c_profit') }}</th>
                <th class="num">{{ __('insights.c_margin') }}</th>
                <th style="width:13%;">{{ __('insights.c_profit_share') }}</th>
                <th class="num">{{ __('insights.c_stock') }}</th>
                <th class="num">{{ __('insights.c_return') }}</th>
                <th class="num">{{ __('insights.c_vs_before') }}</th>
                <th>{{ __('insights.c_verdict') }}</th>
            </tr></thead>
            <tbody>
            @forelse ($d['categories'] as $c)
                <tr data-verdict="{{ $c['verdict'] }}">
                    <td>{{ $cat_name($c['name']) }}</td>
                    <td class="num">{{ $m($c['revenue']) }}</td>
                    <td class="num {{ $c['profit'] < 0 ? 'br-neg' : '' }}">{{ $m($c['profit']) }}</td>
                    <td class="num">{{ $pc($c['margin']) }}</td>
                    <td>{!! $bar($c['profit_share'] ?? 0, $c['profit'] < 0 ? 'red' : '') !!}<span class="br-small br-muted">{{ $pc($c['profit_share']) }}</span></td>
                    <td class="num">{{ $c['stock_value'] > 0.005 ? $m($c['stock_value']) : '—' }}</td>
                    <td class="num">{{ $c['return'] === null ? '—' : number_format($c['return'], 0) . '%' }}</td>
                    <td class="num">{!! $delta($c['change']) !!}</td>
                    <td><span class="br-pill {{ $verdict_pill[$c['verdict']] }}">{{ __('insights.v_' . $c['verdict']) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="9" class="br-muted">{{ __('insights.none') }}</td></tr>
            @endforelse
            @if ($d['categories'])
                <tr class="total">
                    <td>{{ __('insights.total') }}</td>
                    <td class="num">{{ $m($t['revenue']) }}</td>
                    <td class="num">{{ $m($t['profit']) }}</td>
                    <td class="num">{{ $pc($t['margin']) }}</td>
                    <td></td>
                    <td class="num">{{ $m($t['stock_value']) }}</td>
                    <td class="num">{{ $t['return'] === null ? '—' : number_format($t['return'], 0) . '%' }}</td>
                    <td class="num">{!! $delta($t['profit_change']) !!}</td>
                    <td></td>
                </tr>
            @endif
            </tbody>
        </table>
    </div>
    <table class="br-gloss br-small br-muted" style="margin-top:8px;">
        @foreach (['invest', 'grow', 'keep', 'watch', 'reduce', 'idle'] as $v)
            <tr><td class="term" style="width:16%;padding:2px 0;"><span class="br-pill {{ $verdict_pill[$v] }}">{{ __('insights.v_' . $v) }}</span></td><td style="padding:2px 0;">{{ __('insights.vh_' . $v) }}</td></tr>
        @endforeach
    </table>

    {{-- running out --}}
    <div class="br-h" id="in_running_out">{{ __('insights.h_running_out') }}
        @if ($d['running_out']['count']) <small>{{ trans_choice('insights.n_products', $d['running_out']['count'], ['n' => $d['running_out']['count']]) }}</small> @endif</div>
    <div class="br-intro">{{ __('insights.i_running_out', ['days' => \App\Utils\BusinessInsights::LOW_COVER_DAYS]) }}</div>
    @if ($d['running_out']['rows'])
        <div class="br-scroll">
            <table class="br-t" id="in_running_table">
                <thead><tr>
                    <th>{{ __('insights.c_product') }}</th>
                    <th class="num">{{ __('insights.c_sold') }}</th>
                    <th class="num">{{ __('insights.c_profit') }}</th>
                    <th class="num">{{ __('insights.c_left') }}</th>
                    <th class="num">{{ __('insights.c_days_left') }}</th>
                    <th class="num">{{ __('insights.c_profit_month') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($d['running_out']['rows'] as $p)
                    <tr>
                        <td>{{ $p['name'] }} @if ($p['sku']) <span class="br-small br-muted">{{ $p['sku'] }}</span> @endif</td>
                        <td class="num">{{ $q($p['qty']) }} {{ $p['unit'] }}</td>
                        <td class="num">{{ $m($p['profit']) }}</td>
                        <td class="num {{ $p['stock_qty'] <= 0 ? 'br-neg' : '' }}">{{ $q(max(0, $p['stock_qty'])) }}</td>
                        <td class="num"><span class="br-pill {{ $p['cover_days'] < 3 ? 'bad' : 'warn' }}">{{ $p['stock_qty'] <= 0 ? __('insights.out') : number_format($p['cover_days'], 0) }}</span></td>
                        <td class="num">{{ $m($p['daily_profit'] * 30) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="br-muted">{{ __('insights.none_running_out') }}</div>
    @endif

    {{-- best earners --}}
    <div class="br-h" id="in_stars">{{ __('insights.h_stars') }}</div>
    <div class="br-intro">{{ __('insights.i_stars') }}</div>
    @if ($d['stars'])
        <div class="br-scroll">
            <table class="br-t" id="in_stars_table">
                <thead><tr>
                    <th>{{ __('insights.c_product') }}</th>
                    <th>{{ __('insights.c_category') }}</th>
                    <th class="num">{{ __('insights.c_sold') }}</th>
                    <th class="num">{{ __('insights.c_sales') }}</th>
                    <th class="num">{{ __('insights.c_profit') }}</th>
                    <th class="num">{{ __('insights.c_margin') }}</th>
                    <th class="num">{{ __('insights.c_vs_before') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($d['stars'] as $p)
                    <tr>
                        <td>{{ $p['name'] }}</td>
                        <td class="br-muted">{{ $cat_name($p['category']) }}</td>
                        <td class="num">{{ $q($p['qty']) }} {{ $p['unit'] }}</td>
                        <td class="num">{{ $m($p['revenue']) }}</td>
                        <td class="num">{{ $m($p['profit']) }}</td>
                        <td class="num">{{ $pc($p['margin']) }}</td>
                        <td class="num">{!! $delta($p['change']) !!}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="br-muted">{{ __('insights.none') }}</div>
    @endif

    {{-- growing / falling --}}
    <div class="br-h" id="in_movers">{{ __('insights.h_movers') }}</div>
    <div class="br-intro">{{ __('insights.i_movers', ['from' => $dt($prev['start']), 'to' => $dt($prev['end'])]) }}</div>
    <table class="br-two br-keep">
        <tr>
            @foreach (['up' => 'br-pos', 'down' => 'br-neg'] as $side => $cls)
                <td class="col {{ $side === 'up' ? 'l' : 'r' }}">
                    <div style="font-weight:700;margin-bottom:4px;">{{ __('insights.movers_' . $side) }}</div>
                    <table class="br-t" id="in_movers_{{ $side }}">
                        <thead><tr><th>{{ __('insights.c_product') }}</th><th class="num">{{ __('insights.c_profit') }}</th><th class="num">{{ __('insights.c_diff') }}</th></tr></thead>
                        <tbody>
                        @forelse ($d['movers'][$side] as $r)
                            <tr><td>{{ $r['name'] }}</td><td class="num">{{ $m($r['profit']) }}</td><td class="num {{ $cls }}">{{ $r['diff'] > 0 ? '+' : '−' }}{{ $m(abs($r['diff'])) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="br-muted">{{ __('insights.none') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </td>
            @endforeach
        </tr>
    </table>

    {{-- low margin --}}
    <div class="br-h" id="in_low_margin">{{ __('insights.h_low_margin') }}</div>
    <div class="br-intro">{{ __('insights.i_low_margin') }}</div>
    @if ($d['low_margin'])
        <div class="br-scroll">
            <table class="br-t" id="in_low_table">
                <thead><tr>
                    <th>{{ __('insights.c_product') }}</th>
                    <th class="num">{{ __('insights.c_sold') }}</th>
                    <th class="num">{{ __('insights.c_sales') }}</th>
                    <th class="num">{{ __('insights.c_profit') }}</th>
                    <th class="num">{{ __('insights.c_margin') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($d['low_margin'] as $p)
                    <tr>
                        <td>{{ $p['name'] }}</td>
                        <td class="num">{{ $q($p['qty']) }} {{ $p['unit'] }}</td>
                        <td class="num">{{ $m($p['revenue']) }}</td>
                        <td class="num {{ $p['profit'] < 0 ? 'br-neg' : '' }}">{{ $m($p['profit']) }}</td>
                        <td class="num"><span class="br-pill {{ $p['margin'] < 0 ? 'bad' : 'warn' }}">{{ $pc($p['margin']) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="br-muted">{{ __('insights.none_low_margin') }}</div>
    @endif

    {{-- money asleep --}}
    <div class="br-h" id="in_asleep">{{ __('insights.h_asleep') }} <small>{{ $m($asleep_total) }}</small></div>
    <div class="br-intro">{{ __('insights.i_asleep', ['days' => \App\Utils\BusinessInsights::DEAD_DAYS, 'over' => \App\Utils\BusinessInsights::OVER_COVER_DAYS]) }}</div>
    <table class="br-two">
        <tr>
            <td class="col l">
                <div style="font-weight:700;margin-bottom:4px;">{{ __('insights.dead_title', ['days' => \App\Utils\BusinessInsights::DEAD_DAYS]) }}
                    <span class="br-muted br-small">{{ trans_choice('insights.n_products', $d['asleep']['dead_count'], ['n' => $d['asleep']['dead_count']]) }} · {{ $m($d['asleep']['dead_value']) }}</span></div>
                <table class="br-t" id="in_dead_table">
                    <thead><tr><th>{{ __('insights.c_product') }}</th><th class="num">{{ __('insights.c_value') }}</th><th class="num">{{ __('insights.c_last_sale') }}</th></tr></thead>
                    <tbody>
                    @forelse ($d['asleep']['dead'] as $r)
                        <tr><td>{{ $r['name'] }} <span class="br-small br-muted">{{ $q($r['qty']) }} {{ $r['unit'] }}</span></td><td class="num">{{ $m($r['value']) }}</td>
                            <td class="num br-small">{{ $r['last'] ? $dt($r['last']) : __('insights.never') }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="br-muted">{{ __('insights.none') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </td>
            <td class="col r">
                <div style="font-weight:700;margin-bottom:4px;">{{ __('insights.over_title') }}
                    <span class="br-muted br-small">{{ trans_choice('insights.n_products', $d['asleep']['over_count'], ['n' => $d['asleep']['over_count']]) }} · {{ $m($d['asleep']['over_value']) }}</span></div>
                <table class="br-t" id="in_over_table">
                    <thead><tr><th>{{ __('insights.c_product') }}</th><th class="num">{{ __('insights.c_days_stock') }}</th><th class="num">{{ __('insights.c_excess') }}</th></tr></thead>
                    <tbody>
                    @forelse ($d['asleep']['over'] as $r)
                        <tr><td>{{ $r['name'] }}</td><td class="num">{{ number_format($r['cover_days'], 0) }}</td><td class="num">{{ $m($r['excess_value']) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="br-muted">{{ __('insights.none') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    {{-- clinics --}}
    @if (! empty($d['clinic']))
        @php $cl = $d['clinic']; @endphp
        <div class="br-h" id="in_clinic">{{ __('insights.h_clinic') }} <small>{{ $m($cl['total']) }}</small></div>
        <div class="br-intro">{{ __('insights.i_clinic') }}</div>
        <table class="br-two">
            <tr>
                <td class="col l">
                    <table class="br-t" id="in_clinic_kind">
                        <thead><tr><th>{{ __('insights.c_service') }}</th><th class="num">{{ __('insights.c_income') }}</th><th style="width:28%;">{{ __('insights.c_share') }}</th><th class="num">{{ __('insights.c_vs_before') }}</th></tr></thead>
                        <tbody>
                        @foreach ($cl['by_kind'] as $k)
                            <tr><td>{{ __('insights.kind_' . $k['kind']) }} <span class="br-small br-muted">× {{ $k['n'] }}</span></td><td class="num">{{ $m($k['amount']) }}</td>
                                <td>{!! $bar($k['share'], 'blue') !!}<span class="br-small br-muted">{{ $pc($k['share']) }}</span></td><td class="num">{!! $delta($k['change']) !!}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </td>
                <td class="col r">
                    <table class="br-t" id="in_clinic_doctor">
                        <thead><tr><th>{{ __('insights.c_doctor') }}</th><th class="num">{{ __('insights.c_visits') }}</th><th class="num">{{ __('insights.c_income') }}</th><th class="num">{{ __('insights.c_per_visit') }}</th><th class="num">{{ __('insights.c_vs_before') }}</th></tr></thead>
                        <tbody>
                        @forelse ($cl['by_doctor'] as $r)
                            <tr><td>{{ $r['name'] }}</td><td class="num">{{ $r['visits'] }}</td><td class="num">{{ $m($r['amount']) }}</td><td class="num">{{ $m($r['per_visit']) }}</td><td class="num">{!! $delta($r['change']) !!}</td></tr>
                        @empty
                            <tr><td colspan="5" class="br-muted">{{ __('insights.none') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </td>
            </tr>
        </table>
    @endif

    {{-- when --}}
    @php $tm = $d['timing']; @endphp
    <div class="br-h" id="in_timing">{{ __('insights.h_timing') }}</div>
    <div class="br-intro">{{ __('insights.i_timing') }}</div>
    <table class="br-two br-keep">
        <tr>
            <td class="col l">
                <table class="br-t" id="in_days">
                    <thead><tr><th>{{ __('insights.c_day') }}</th><th class="num">{{ __('insights.c_avg_day') }}</th><th style="width:45%;"></th></tr></thead>
                    <tbody>
                    @foreach ($tm['days'] as $r)
                        <tr><td>{{ (new \App\Utils\BusinessInsights($tu))->dayName($r['d']) }}</td><td class="num">{{ $m($r['avg']) }}</td>
                            <td>{!! $bar($tm['max_day'] > 0 ? $r['avg'] / $tm['max_day'] * 100 : 0, 'blue') !!}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </td>
            <td class="col r">
                <table class="br-t" id="in_hours">
                    <thead><tr><th>{{ __('insights.c_hour') }}</th><th class="num">{{ __('insights.c_sales') }}</th><th style="width:45%;"></th></tr></thead>
                    <tbody>
                    @forelse ($tm['hours'] as $r)
                        <tr><td>{{ sprintf('%02d:00', $r['h']) }}</td><td class="num">{{ $m($r['total']) }}</td>
                            <td>{!! $bar($tm['max_hour'] > 0 ? $r['total'] / $tm['max_hour'] * 100 : 0, 'blue') !!}</td></tr>
                    @empty
                        <tr><td colspan="3" class="br-muted">{{ __('insights.none') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    {{-- costs --}}
    <div class="br-h" id="in_costs">{{ __('insights.h_costs') }} <small>{{ $m($d['costs']['total']) }} · {!! $delta(\App\Utils\BusinessReview::change($d['costs']['total'], $d['costs']['prev_total']), false) !!}</small></div>
    <div class="br-intro">{{ __('insights.i_costs') }}</div>
    @if ($d['costs']['rows'])
        <table class="br-t br-keep" id="in_costs_table">
            <thead><tr><th>{{ __('insights.c_expense') }}</th><th class="num">{{ __('insights.c_now') }}</th><th class="num">{{ __('insights.c_before') }}</th><th class="num">{{ __('insights.c_diff') }}</th></tr></thead>
            <tbody>
            @foreach ($d['costs']['rows'] as $r)
                <tr><td>{{ $r['name'] !== '' ? $r['name'] : __('insights.no_category') }}</td><td class="num">{{ $m($r['amount']) }}</td><td class="num">{{ $m($r['prev']) }}</td>
                    <td class="num {{ $r['diff'] > 0 ? 'br-neg' : 'br-pos' }}">{{ $r['diff'] > 0 ? '+' : '−' }}{{ $m(abs($r['diff'])) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @else
        <div class="br-muted">{{ __('insights.none_costs') }}</div>
    @endif

    {{-- data checks --}}
    <div class="br-h" id="in_checks">{{ __('insights.h_checks') }}</div>
    @if ($d['checks']['zero_cost_products'])
        <div class="br-intro">{{ __('insights.i_checks') }}</div>
        <table class="br-t" id="in_checks_table">
            <thead><tr><th>{{ __('insights.c_product') }}</th><th class="num">{{ __('insights.c_sales_no_cost') }}</th><th>{{ __('insights.c_price_now') }}</th>@if ($screen && ! empty($can_edit_product)) <th></th> @endif</tr></thead>
            <tbody>
            @foreach ($d['checks']['products'] as $r)
                <tr><td>{{ $r['name'] }} @if ($r['sku']) <span class="br-small br-muted">{{ $r['sku'] }}</span> @endif</td><td class="num">{{ $m($r['value']) }}</td>
                    <td>@if ($r['has_price_now']) <span class="br-pill ok">{{ __('insights.price_set') }}</span> @else <span class="br-pill bad">{{ __('insights.price_missing') }}</span> @endif</td>
                    @if ($screen && ! empty($can_edit_product)) <td><a href="{{ $edit_url($r['pid']) }}" target="_blank" rel="noopener">{{ __('insights.edit_product') }}</a></td> @endif</tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if ($d['checks']['suspect_products'])
        <div class="br-intro" style="margin-top:12px;">{{ __('insights.i_suspect') }}</div>
        <table class="br-t" id="in_suspect_table">
            <thead><tr><th>{{ __('insights.c_product') }}</th><th class="num">{{ __('insights.c_cost') }}</th><th class="num">{{ __('insights.c_price') }}</th>
                <th class="num">{{ __('insights.c_loss') }}</th><th>{{ __('insights.c_from_doc') }}</th>@if ($screen && ! empty($can_edit_product)) <th></th> @endif</tr></thead>
            <tbody>
            @foreach ($d['checks']['suspect'] as $r)
                <tr><td>{{ $r['name'] }} @if ($r['sku']) <span class="br-small br-muted">{{ $r['sku'] }}</span> @endif</td>
                    <td class="num br-neg">{{ $m($r['cost']) }}</td><td class="num">{{ $m($r['price']) }}</td><td class="num br-neg">{{ $m($r['loss']) }}</td>
                    <td class="br-small">{{ __('insights.doc_' . (in_array($r['doc_type'], ['purchase', 'opening_stock', 'purchase_transfer']) ? $r['doc_type'] : 'other')) }} {{ $r['doc_ref'] }}</td>
                    @if ($screen && ! empty($can_edit_product)) <td><a href="{{ $edit_url($r['pid']) }}" target="_blank" rel="noopener">{{ __('insights.edit_product') }}</a></td> @endif</tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if (($d['checks']['uncosted_value'] ?? 0) > 0)
        <div class="br-intro" style="margin-top:12px;" id="in_checks_uncosted">
            <span class="br-pill bad">!</span> {{ trans_choice('insights.i_uncosted', $d['checks']['uncosted_lines'], ['n' => number_format($d['checks']['uncosted_lines']), 'products' => $d['checks']['uncosted_products'], 'amount' => $m($d['checks']['uncosted_value'])]) }}
        </div>
    @endif
    @if (! $d['checks']['zero_cost_products'] && ! $d['checks']['suspect_products'] && ! ($d['checks']['uncosted_value'] ?? 0))
        <div class="br-muted" id="in_checks_ok"><span class="br-pill ok">✓</span> {{ __('insights.checks_ok') }}</div>
    @endif

    {{-- how to read --}}
    <div class="br-h">{{ __('insights.h_gloss') }}</div>
    <table class="br-gloss br-t br-small">
        @foreach (['profit', 'margin', 'return', 'asleep', 'compare'] as $g)
            <tr><td class="term">{{ __('insights.g_' . $g) }}</td><td>{{ __('insights.gd_' . $g) }}</td></tr>
        @endforeach
    </table>

    <div class="br-foot">{{ __('insights.foot') }}</div>
</div>
