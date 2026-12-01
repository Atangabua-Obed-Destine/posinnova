@extends('layouts.app')
@section('title', __('buying.menu'))

@section('content')
@php
    $m = fn ($n) => $n === null ? '—' : $tu->num_f($n, true);
    $q = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
    $dt = fn ($c) => $c ? $tu->format_date($c->format('Y-m-d')) : '—';
    $contact_url = fn ($id) => action([\App\Http\Controllers\ContactController::class, 'show'], [$id]) . '?view=buying';
    $keep = fn ($extra = []) => http_build_query(array_filter(array_merge(['period' => $period, 'start' => $period === 'custom' ? $start->format('Y-m-d') : null,
        'end' => $period === 'custom' ? $end->format('Y-m-d') : null, 'location_id' => $location_id], $extra), fn ($v) => $v !== null && $v !== ''));
@endphp
<section class="content-header no-print">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('buying.menu') }} <small class="tw-text-gray-600">{{ __('buying.lead') }}</small></h1>
</section>
<section class="content">
    <style>
        .cp-card { background: #fff; border: 1px solid #eaecf0; border-radius: 14px; padding: 16px 18px; }
        .cp-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 12px; }
        .cp-filters label { font-size: 12px; color: #475467; font-weight: 600; display: block; margin-bottom: 3px; }
        .cp-filters .form-control { height: 36px; border-radius: 8px; }
        .cp-tabs { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
        .cp-tabs a { border: 1px solid #d0d5dd; border-radius: 999px; padding: 6px 14px; font-weight: 700; font-size: 13px; color: #344054; background: #fff; }
        .cp-tabs a.on { background: #101828; border-color: #101828; color: #fff; }
        .cp-tabs a .n { background: #f2f4f7; color: #344054; border-radius: 999px; padding: 0 7px; margin-left: 4px; font-size: 11.5px; }
        .cp-tabs a.on .n { background: #344054; color: #fff; }
        .cp table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        .cp th { text-align: left; font-size: 11.5px; text-transform: uppercase; color: #667085; padding: 7px 8px; border-bottom: 1px solid #d0d5dd; background: #f9fafb; }
        .cp td { padding: 7px 8px; border-bottom: 1px solid #f2f4f7; vertical-align: top; }
        .cp .num { text-align: right; white-space: nowrap; }
        .cp-up { color: #067647; font-weight: 700; } .cp-down { color: #b42318; font-weight: 700; }
        .cp-intro { color: #475467; font-size: 13px; margin-bottom: 10px; }
        .cp-scroll { overflow-x: auto; }
        @media print { .no-print, .cp-filters, .cp-tabs, .main-footer { display: none !important; } }
    </style>
    <div class="cp-card cp">
        <form method="GET" class="cp-filters no-print" id="cp_filters">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if ($product)<input type="hidden" name="product_id" value="{{ $product->id }}">@endif
            <div><label for="cp_period">{{ __('review.period') }}</label>
                <select name="period" id="cp_period" class="form-control">
                    @foreach ($presets as $k => $r)<option value="{{ $k }}" {{ $period === $k ? 'selected' : '' }}>{{ __('buying.p_' . $k) }}</option>@endforeach
                    <option value="custom" {{ $period === 'custom' ? 'selected' : '' }}>{{ __('review.p_custom') }}</option>
                </select></div>
            <div id="cp_dates" style="display:{{ $period === 'custom' ? 'flex' : 'none' }};gap:8px;">
                <div><label for="cp_start">{{ __('review.from') }}</label><input type="date" name="start" id="cp_start" class="form-control" value="{{ $start->format('Y-m-d') }}"></div>
                <div><label for="cp_end">{{ __('review.to') }}</label><input type="date" name="end" id="cp_end" class="form-control" value="{{ $end->format('Y-m-d') }}"></div>
            </div>
            @if (count($locations) > 1)
                <div><label for="cp_location">{{ __('business.location') }}</label>
                    <select name="location_id" id="cp_location" class="form-control"><option value="">{{ __('review.all_locations') }}</option>
                        @foreach ($locations as $id => $name)<option value="{{ $id }}" {{ (string) $location_id === (string) $id ? 'selected' : '' }}>{{ $name }}</option>@endforeach
                    </select></div>
            @endif
            <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white" style="height:36px;">{{ __('review.show') }}</button>
            <span class="text-muted" style="margin-left:auto;font-size:12.5px;">{{ $dt($start) }} – {{ $dt($end) }}</span>
        </form>

        <nav class="cp-tabs no-print">
            <a href="?{{ $keep(['tab' => 'top']) }}" class="{{ $tab === 'top' ? 'on' : '' }}" id="cp_tab_top">{{ __('buying.tab_top') }}<span class="n">{{ count($top) }}</span></a>
            <a href="?{{ $keep(['tab' => 'product', 'product_id' => $product->id ?? null]) }}" class="{{ $tab === 'product' ? 'on' : '' }}" id="cp_tab_product">{{ __('buying.tab_product') }}</a>
            <a href="?{{ $keep(['tab' => 'lapsed']) }}" class="{{ $tab === 'lapsed' ? 'on' : '' }}" id="cp_tab_lapsed">{{ __('buying.tab_lapsed') }}<span class="n">{{ count($lapsed) }}</span></a>
        </nav>

        @if ($tab === 'top')
            <p class="cp-intro">{{ __('buying.i_top') }}</p>
            @if ($top)
                <div class="cp-scroll">
                <table id="cp_top">
                    <thead><tr><th>{{ __('buying.c_customer') }}</th><th class="num">{{ __('buying.visits') }}</th><th class="num">{{ __('buying.spent') }}</th><th class="num">{{ __('buying.c_basket') }}</th>
                        <th class="num">{{ __('buying.c_change') }}</th><th>{{ __('buying.c_favourites') }}</th><th>{{ __('buying.last_visit') }}</th></tr></thead>
                    <tbody>
                    @foreach ($top as $r)
                        <tr data-cid="{{ $r['cid'] }}"><td><a href="{{ $contact_url($r['cid']) }}"><strong>{{ $r['name'] }}</strong></a>@if ($r['mobile'])<div class="text-muted small">{{ $r['mobile'] }}</div>@endif</td>
                            <td class="num">{{ $r['visits'] }}</td><td class="num">{{ $m($r['spent']) }}</td><td class="num">{{ $m($r['basket']) }}</td>
                            <td class="num">@if ($r['change'] === null)—@else<span class="{{ $r['change'] >= 0 ? 'cp-up' : 'cp-down' }}">{{ $r['change'] >= 0 ? '▲' : '▼' }} {{ number_format(abs($r['change']), 0) }}%</span>@endif</td>
                            <td>{{ implode(', ', $r['favourites']) }}</td><td>{{ $dt($r['last']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            @else
                <p class="text-muted">{{ __('buying.none_period') }}</p>
            @endif
        @elseif ($tab === 'product')
            <p class="cp-intro">{{ __('buying.i_product') }}</p>
            <form method="GET" class="no-print" id="cp_product_form" style="max-width:520px;margin-bottom:12px;">
                <input type="hidden" name="tab" value="product"><input type="hidden" name="period" value="{{ $period }}">
                @if ($period === 'custom')<input type="hidden" name="start" value="{{ $start->format('Y-m-d') }}"><input type="hidden" name="end" value="{{ $end->format('Y-m-d') }}">@endif
                @if ($location_id)<input type="hidden" name="location_id" value="{{ $location_id }}">@endif
                <select name="product_id" id="cp_product" class="form-control" style="width:100%;">
                    @if ($product)<option value="{{ $product->id }}" selected>{{ $product->name }}{{ $product->sku ? ' (' . $product->sku . ')' : '' }}</option>@endif
                </select>
            </form>
            @if ($product && $buyers)
                @if ($buyers['rows'])
                    <div class="cp-scroll">
                    <table id="cp_buyers">
                        <thead><tr><th>{{ __('buying.c_customer') }}</th><th class="num">{{ __('buying.c_times') }}</th><th class="num">{{ __('buying.c_qty') }}</th><th class="num">{{ __('buying.c_amount') }}</th>
                            <th class="num">{{ __('buying.c_share_qty') }}</th><th>{{ __('buying.c_last') }}</th></tr></thead>
                        <tbody>
                        @foreach ($buyers['rows'] as $r)
                            <tr data-cid="{{ $r['cid'] }}"><td><a href="{{ $contact_url($r['cid']) }}"><strong>{{ $r['name'] }}</strong></a>@if ($r['mobile'])<div class="text-muted small">{{ $r['mobile'] }}</div>@endif</td>
                                <td class="num">{{ $r['times'] }}</td><td class="num">{{ $q($r['qty']) }}</td><td class="num">{{ $m($r['amount']) }}</td>
                                <td class="num">{{ $r['share'] === null ? '—' : number_format($r['share'], 0) . '%' }}</td><td>{{ $dt($r['last']) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                @else
                    <p class="text-muted">{{ __('buying.none_buyers') }}</p>
                @endif
                @if ($buyers['walkin_qty'] > 0)<p class="text-muted small" id="cp_walkin">{{ __('buying.walkin', ['qty' => $q($buyers['walkin_qty'])]) }}</p>@endif
            @endif
        @else
            <p class="cp-intro">{{ __('buying.i_lapsed') }}</p>
            @if ($lapsed)
                <div class="cp-scroll">
                <table id="cp_lapsed">
                    <thead><tr><th>{{ __('buying.c_customer') }}</th><th>{{ __('buying.comes') }}</th><th>{{ __('buying.last_visit') }}</th><th class="num">{{ __('buying.c_year') }}</th></tr></thead>
                    <tbody>
                    @foreach ($lapsed as $r)
                        <tr data-cid="{{ $r['cid'] }}"><td><a href="{{ $contact_url($r['cid']) }}"><strong>{{ $r['name'] }}</strong></a>@if ($r['mobile'])<div class="text-muted small"><a href="tel:{{ $r['mobile'] }}">{{ $r['mobile'] }}</a></div>@endif</td>
                            <td>{{ trans_choice('buying.every_days', $r['every'], ['n' => $r['every']]) }}</td>
                            <td>{{ $dt($r['last']) }} <span class="cp-down small">({{ trans_choice('buying.days_ago', $r['since'], ['n' => $r['since']]) }})</span></td>
                            <td class="num">{{ $m($r['spent']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            @else
                <p class="text-muted">{{ __('buying.none_lapsed') }}</p>
            @endif
        @endif
    </div>
</section>
@endsection

@section('javascript')
<script>
    $(function () {
        $('#cp_period').on('change', function () { $('#cp_dates').css('display', this.value === 'custom' ? 'flex' : 'none'); if (this.value !== 'custom') { $('#cp_filters').submit(); } });
        $('#cp_location').on('change', function () { $('#cp_filters').submit(); });
        if ($('#cp_product').length) {
            $('#cp_product').select2({
                placeholder: {!! json_encode(__('buying.choose_product')) !!}, minimumInputLength: 0,
                ajax: { url: {!! json_encode(action([\App\Http\Controllers\CustomerBuyingController::class, 'products'])) !!}, dataType: 'json', delay: 250, data: function (p) { return {q: p.term || ''}; } }
            }).on('select2:select', function () { $('#cp_product_form').submit(); });
        }
    });
</script>
@endsection
