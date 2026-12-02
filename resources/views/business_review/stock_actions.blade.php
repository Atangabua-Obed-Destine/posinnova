@extends('layouts.app')
@section('title', __('remind.page_menu'))

{{-- PosInnova: Reports > Stock to act on (BusinessReviewController::stockActions, App\Utils\BusinessReminders):
     what to reorder judged from how each product sells (alert quantity or not), what will expire before it
     sells, what has already expired — each with what to do. --}}
@section('content')
@php
    $m = fn ($n) => $tu->num_f($n, true);
    // trailing zeros are dropped only after a decimal point (40 stays 40, 2.50 reads 2.5)
    $q = function ($n) { $n = (float) $n; $s = number_format($n, abs($n) < 10 ? 1 : 0, '.', ','); return (strpos($s, '.') !== false ? rtrim(rtrim($s, '0'), '.') : $s) ?: '0'; };
    $dt = fn ($c) => $tu->format_date(\Carbon\Carbon::parse($c)->format('Y-m-d'));
    $order_value = 0;
    foreach ($reorder as $r) { $order_value += $r['order'] * ($last[$r['vid']]['price'] ?? $r['cost']); }
@endphp
<section class="content-header no-print">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('remind.page_menu') }}
        <small class="tw-text-gray-600">{{ __('remind.page_lead') }}</small>
    </h1>
</section>

<section class="content">
    @include('business_review.partials.styles')
    <style>
        .sa-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 14px; }
        .sa-filters .form-group { margin: 0; }
        .sa-filters label { font-size: 12px; color: #475467; font-weight: 600; margin-bottom: 3px; display: block; }
        .sa-filters .form-control { height: 38px; border-radius: 8px; }
        .sa-actions { margin-left: auto; display: flex; gap: 8px; }
        .sa-sum td { width: 33.3%; }
        .br-h { scroll-margin-top: 70px; }
        .sa-advice { font-size: 12px; color: #475467; }
        @media print { .no-print, .sa-filters, .main-footer, .posinnova-ticker { display: none !important; } .br-sheet { border: 0; box-shadow: none; padding: 0; } }
    </style>

    <form method="GET" action="{{ url('reports/stock-to-act-on') }}" class="sa-filters no-print" id="sa_filters">
        @if (count($locations) > 1)
            <div class="form-group">
                <label for="sa_location">{{ __('business.location') }}</label>
                <select name="location_id" id="sa_location" class="form-control">
                    <option value="">{{ __('review.all_locations') }}</option>
                    @foreach ($locations as $id => $name)
                        <option value="{{ $id }}" {{ (string) $location_id === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div class="form-group">
            <label for="sa_within">{{ __('remind.f_within') }}</label>
            <select name="within" id="sa_within" class="form-control">
                @foreach ([7, 14, 30] as $v) <option value="{{ $v }}" {{ $within === $v ? 'selected' : '' }}>{{ __('remind.n_days', ['n' => $v]) }}</option> @endforeach
            </select>
        </div>
        <div class="form-group">
            <label for="sa_cover">{{ __('remind.f_cover') }}</label>
            <select name="cover" id="sa_cover" class="form-control">
                @foreach ([14, 30, 60] as $v) <option value="{{ $v }}" {{ $cover === $v ? 'selected' : '' }}>{{ __('remind.n_days', ['n' => $v]) }}</option> @endforeach
            </select>
        </div>
        <div class="sa-actions">
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" style="height:38px;" onclick="window.print()" id="sa_print"><i class="fas fa-print"></i> {{ __('review.print') }}</button>
        </div>
    </form>

    <div class="br-sheet">
    <div class="br">
        <table class="br-kpis sa-sum br-keep">
            <tr>
                <td><div class="br-kpi" id="sa_kpi_reorder"><div class="br-kpi-label">{{ __('remind.k_reorder') }}</div>
                    <div class="br-kpi-val">{{ count($reorder) }}</div>
                    <div class="br-kpi-sub">{{ __('remind.k_reorder_sub', ['amount' => $m($order_value), 'days' => $cover]) }}</div></div></td>
                <td><div class="br-kpi" id="sa_kpi_risk"><div class="br-kpi-label">{{ __('remind.k_risk') }}</div>
                    <div class="br-kpi-val">{{ $m($expiry['risk_value']) }}</div>
                    <div class="br-kpi-sub">{{ trans_choice('insights.n_products', count($expiry['risk']), ['n' => count($expiry['risk'])]) }} · {{ __('remind.k_risk_sub', ['days' => \App\Utils\BusinessReminders::EXPIRY_DAYS]) }}</div></div></td>
                <td><div class="br-kpi" id="sa_kpi_expired"><div class="br-kpi-label">{{ __('remind.k_expired') }}</div>
                    <div class="br-kpi-val">{{ $m($expiry['expired_value']) }}</div>
                    <div class="br-kpi-sub">{{ trans_choice('remind.n_lots', count($expiry['expired']), ['n' => count($expiry['expired'])]) }}</div></div></td>
            </tr>
        </table>

        {{-- reorder --}}
        <div class="br-h" id="sa_reorder">{{ __('remind.h_reorder') }} <small>{{ __('remind.h_reorder_small', ['days' => $within]) }}</small></div>
        <div class="br-intro">{{ __('remind.i_reorder', ['n' => \App\Utils\BusinessReminders::REGULAR_DAYS, 'rate' => \App\Utils\BusinessReminders::RATE_DAYS, 'cover' => $cover]) }}</div>
        @if ($reorder)
            <div class="br-scroll">
                <table class="br-t" id="sa_reorder_table">
                    <thead><tr>
                        <th>{{ __('insights.c_product') }}</th>
                        <th class="num">{{ __('insights.c_left') }}</th>
                        <th class="num">{{ __('remind.c_rate') }}</th>
                        <th class="num">{{ __('insights.c_days_left') }}</th>
                        <th>{{ __('remind.c_alert') }}</th>
                        <th class="num">{{ __('remind.c_order', ['days' => $cover]) }}</th>
                        <th>{{ __('remind.c_last') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($reorder as $r)
                        @php $lp = $last[$r['vid']] ?? null; @endphp
                        <tr data-vid="{{ $r['vid'] }}">
                            <td>{{ $r['name'] }} @if ($r['sku']) <span class="br-small br-muted">{{ $r['sku'] }}</span> @endif
                                <div class="br-small br-muted">{{ __('remind.sold_on', ['n' => $r['sold_days'], 'days' => \App\Utils\BusinessReminders::RATE_DAYS]) }}</div></td>
                            <td class="num {{ $r['stock'] <= 0 ? 'br-neg' : '' }}">{{ $q(max(0, $r['stock'])) }} {{ $r['unit'] }}</td>
                            <td class="num">{{ $q($r['rate']) }}</td>
                            <td class="num"><span class="br-pill {{ $r['stock'] <= 0 ? 'bad' : ($r['days_left'] < 7 ? 'bad' : 'warn') }}">{{ $r['stock'] <= 0 ? __('insights.out') : $q($r['days_left']) }}</span></td>
                            <td>@if ($r['alert'] !== null && $r['alert'] > 0) <span class="br-small">{{ $q($r['alert']) }}</span> @else <span class="br-pill info">{{ __('remind.not_set') }}</span> @endif</td>
                            <td class="num"><strong>{{ $q($r['order']) }}</strong></td>
                            <td class="br-small">@if ($lp) {{ $lp['supplier'] ?: '—' }}<br><span class="br-muted">{{ $m($lp['price']) }} · {{ $dt($lp['date']) }}</span> @else <span class="br-muted">—</span> @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (! empty($can_purchase))
                <p class="no-print" style="margin-top:10px;"><a href="{{ action([\App\Http\Controllers\PurchaseController::class, 'create']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white" id="sa_new_purchase"><i class="fas fa-plus"></i> {{ __('remind.new_purchase') }}</a></p>
            @endif
        @else
            <div class="br-muted" id="sa_reorder_none"><span class="br-pill ok">✓</span> {{ __('remind.none_reorder', ['days' => $within]) }}</div>
        @endif

        {{-- below the minimum set (alert quantity), whatever the sales --}}
        @if (! empty($below))
            <div class="br-h" id="sa_below">{{ __('remind.h_below') }} <small>{{ count($below) }}</small></div>
            <div class="br-intro">{{ __('remind.i_below') }}</div>
            <div class="br-scroll">
                <table class="br-t" id="sa_below_table">
                    <thead><tr>
                        <th>{{ __('insights.c_product') }}</th>
                        <th class="num">{{ __('insights.c_left') }}</th>
                        <th class="num">{{ __('remind.c_alert') }}</th>
                        <th class="num">{{ __('remind.c_order_min') }}</th>
                        <th>{{ __('remind.c_last') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($below as $r)
                        @php $lp = $last[$r['vid']] ?? null; @endphp
                        <tr data-vid="{{ $r['vid'] }}">
                            <td>{{ $r['name'] }} @if ($r['sku']) <span class="br-small br-muted">{{ $r['sku'] }}</span> @endif</td>
                            <td class="num"><span class="br-pill {{ $r['stock'] <= 0 ? 'bad' : 'warn' }}">{{ $r['stock'] <= 0 ? __('insights.out') : $q($r['stock']) . ' ' . $r['unit'] }}</span></td>
                            <td class="num">{{ $q($r['alert']) }}</td>
                            <td class="num"><strong>{{ $q($r['order']) }}</strong></td>
                            <td class="br-small">@if ($lp) {{ $lp['supplier'] ?: '—' }}<br><span class="br-muted">{{ $m($lp['price']) }} · {{ $dt($lp['date']) }}</span> @else <span class="br-muted">—</span> @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- will expire before it sells --}}
        <div class="br-h" id="sa_expiry">{{ __('remind.h_expiry') }} <small>{{ $m($expiry['risk_value']) }}</small></div>
        <div class="br-intro">{{ __('remind.i_expiry', ['days' => \App\Utils\BusinessReminders::EXPIRY_DAYS]) }}</div>
        @if ($expiry['risk'])
            <div class="br-scroll">
                <table class="br-t" id="sa_expiry_table">
                    <thead><tr>
                        <th>{{ __('insights.c_product') }}</th>
                        <th class="num">{{ __('remind.c_expiring_stock') }}</th>
                        <th class="num">{{ __('remind.c_wont_sell') }}</th>
                        <th class="num">{{ __('remind.c_value_risk') }}</th>
                        <th>{{ __('remind.c_expires') }}</th>
                        <th>{{ __('remind.c_advice') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($expiry['risk'] as $r)
                        <tr>
                            <td>{{ $r['name'] }} @if ($r['sku']) <span class="br-small br-muted">{{ $r['sku'] }}</span> @endif</td>
                            <td class="num">{{ $q($r['stock']) }} {{ $r['unit'] }}</td>
                            <td class="num br-neg">{{ $q($r['qty']) }}</td>
                            <td class="num br-neg">{{ $m($r['value']) }}</td>
                            <td class="br-small">{{ $tu->format_date($r['exp']->format('Y-m-d')) }}<br><span class="br-muted">{{ trans_choice('remind.in_days', (int) \Carbon\Carbon::today()->diffInDays($r['exp']), ['n' => (int) \Carbon\Carbon::today()->diffInDays($r['exp'])]) }}</span></td>
                            <td class="sa-advice">{{ $r['never_sells'] ? __('remind.adv_never') : ($r['qty'] >= $r['stock'] * 0.5 ? __('remind.adv_most') : __('remind.adv_some')) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="br-muted" id="sa_expiry_none"><span class="br-pill ok">✓</span> {{ __('remind.none_expiry', ['days' => \App\Utils\BusinessReminders::EXPIRY_DAYS]) }}</div>
        @endif

        {{-- already expired --}}
        <div class="br-h" id="sa_expired">{{ __('remind.h_expired') }} <small>{{ $m($expiry['expired_value']) }}</small></div>
        @if ($expiry['expired'])
            <div class="br-intro">{{ __('remind.i_expired') }}</div>
            <div class="br-scroll">
                <table class="br-t" id="sa_expired_table">
                    <thead><tr><th>{{ __('insights.c_product') }}</th><th>{{ __('remind.c_lot') }}</th><th class="num">{{ __('insights.c_left') }}</th><th class="num">{{ __('insights.c_value') }}</th><th>{{ __('remind.c_expired_on') }}</th></tr></thead>
                    <tbody>
                    @foreach ($expiry['expired'] as $r)
                        <tr><td>{{ $r['name'] }}</td><td class="br-small">{{ $r['lot'] ?: '—' }}</td><td class="num">{{ $q($r['qty']) }} {{ $r['unit'] }}</td>
                            <td class="num br-neg">{{ $m($r['value']) }}</td><td class="br-small">{{ $tu->format_date($r['exp']->format('Y-m-d')) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (! empty($can_adjust))
                <p class="no-print" style="margin-top:10px;"><a href="{{ action([\App\Http\Controllers\StockAdjustmentController::class, 'create']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="sa_adjust"><i class="fas fa-trash-alt"></i> {{ __('remind.record_loss') }}</a></p>
            @endif
        @else
            <div class="br-muted" id="sa_expired_none"><span class="br-pill ok">✓</span> {{ __('remind.none_expired') }}</div>
        @endif

        <div class="br-foot">{{ __('remind.page_foot', ['date' => $tu->format_date(now()->format('Y-m-d H:i'), true)]) }}</div>
    </div>
    </div>
</section>
@endsection

@section('javascript')
<script>
    $(function () {
        $('#sa_location, #sa_within, #sa_cover').on('change', function () { $('#sa_filters').trigger('submit'); });
        if (location.hash) { setTimeout(function () { var el = document.getElementById(location.hash.slice(1)); if (el && el.id.indexOf('sa_') === 0) { el.scrollIntoView(); } }, 150); }
    });
</script>
@endsection
