@extends('layouts.app')
@section('title', __('dash.t_' . $key))

@php
    $pa = $p->toArray();
    $q = fn ($over) => url('dashboards/' . $key) . '?' . http_build_query(array_filter(array_merge(
        ['period' => $pa['preset'], 'compare' => $pa['compare'], 'location_id' => $location_id,
         'start' => $pa['preset'] === 'custom' ? $pa['start'] : null, 'end' => $pa['preset'] === 'custom' ? $pa['end'] : null], $over), fn ($v) => $v !== null && $v !== ''));
    $js_l = \Illuminate\Support\Arr::only(trans('dash'), ['vs', 'no_data', 'see_figures', 'hide_figures', 'save_png', 'open', 'updated', 'error', 'loading', 'slide_of', 'click_hint', 'days_unit']);
@endphp

@section('content')
<section class="content pd-page">
    <style>
        .pd-page { --pd-ink: #101828; --pd-sub: #475467; --pd-line: #e4e7ec; --pd-teal: #0f766e; }
        .pd-head { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px 18px; margin: 2px 0 12px; }
        .pd-head h1 { margin: 0; font-size: 24px; font-weight: 800; color: var(--pd-ink); }
        .pd-head .pd-lead { color: var(--pd-sub); font-size: 13px; margin-top: 2px; }
        .pd-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
        .pd-tabs a { padding: 6px 12px; border-radius: 999px; border: 1px solid var(--pd-line); color: var(--pd-sub); font-weight: 600; font-size: 13px; background: #fff; }
        .pd-tabs a.on { background: var(--pd-teal); color: #fff; border-color: var(--pd-teal); }
        .pd-bar { position: sticky; top: 50px; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 12px; margin-bottom: 14px;
            background: rgba(255,255,255,.96); border: 1px solid var(--pd-line); border-radius: 12px; box-shadow: 0 1px 2px rgba(16,24,40,.05); }
        .pd-chips { display: flex; flex-wrap: wrap; gap: 4px; }
        .pd-chip { border: 1px solid var(--pd-line); background: #fff; color: #344054; border-radius: 8px; padding: 5px 10px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
        .pd-chip:hover { border-color: #98a2b3; text-decoration: none; color: #101828; }
        .pd-chip.on { background: #ecfdf3; border-color: var(--pd-teal); color: var(--pd-teal); }
        .pd-bar select, .pd-bar input[type=date] { height: 32px; border: 1px solid var(--pd-line); border-radius: 8px; padding: 0 8px; font-size: 12.5px; background: #fff; }
        .pd-bar label { margin: 0; font-size: 12px; color: var(--pd-sub); font-weight: 600; }
        .pd-custom { display: none; align-items: center; gap: 6px; }
        .pd-custom.on { display: inline-flex; }
        .pd-acts { margin-left: auto; display: flex; gap: 6px; flex-wrap: wrap; }
        .pd-btn { border: 1px solid var(--pd-line); background: #fff; color: #344054; border-radius: 8px; padding: 6px 11px; font-size: 12.5px; font-weight: 700; cursor: pointer; display: inline-flex; gap: 6px; align-items: center; }
        .pd-btn:hover { border-color: #98a2b3; }
        .pd-btn.pd-main { background: var(--pd-teal); border-color: var(--pd-teal); color: #fff; }
        .pd-meta { font-size: 12px; color: var(--pd-sub); margin: -6px 0 12px; display: flex; flex-wrap: wrap; gap: 4px 14px; }
        .pd-meta b { color: var(--pd-ink); }
        .pd-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; grid-auto-flow: row dense; }
        .pd-w { background: #fff; border: 1px solid var(--pd-line); border-radius: 14px; padding: 14px 16px 10px; min-width: 0; box-shadow: 0 1px 2px rgba(16,24,40,.04); display: flex; flex-direction: column; }
        .pd-s1 { grid-column: span 1; } .pd-s2 { grid-column: span 2; } .pd-s3 { grid-column: span 3; } .pd-s4 { grid-column: span 4; }
        .pd-w.pd-bare { background: transparent; border: 0; padding: 0; box-shadow: none; }
        .pd-wh { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 6px; }
        .pd-wt { font-weight: 800; color: var(--pd-ink); font-size: 14.5px; line-height: 1.3; }
        .pd-ws { font-size: 12px; color: var(--pd-sub); font-weight: 500; }
        .pd-wm { margin-left: auto; position: relative; }
        .pd-wm > button { border: 0; background: transparent; color: #667085; width: 28px; height: 28px; border-radius: 8px; cursor: pointer; }
        .pd-wm > button:hover { background: #f2f4f7; }
        .pd-menu { display: none; position: absolute; right: 0; top: 30px; background: #fff; border: 1px solid var(--pd-line); border-radius: 10px; box-shadow: 0 8px 24px rgba(16,24,40,.14); min-width: 190px; z-index: 30; padding: 4px; }
        .pd-menu.on { display: block; }
        .pd-menu a { display: block; padding: 7px 10px; border-radius: 7px; color: #344054; font-size: 13px; cursor: pointer; }
        .pd-menu a:hover { background: #f2f4f7; text-decoration: none; }
        .pd-c { height: 300px; width: 100%; }
        .pd-s1 .pd-c { height: 280px; }
        .pd-empty { color: #98a2b3; font-size: 13px; padding: 30px 0; text-align: center; }
        .pd-tbl { display: none; max-height: 260px; overflow: auto; margin-top: 6px; border-top: 1px solid var(--pd-line); }
        .pd-tbl.on { display: block; }
        .pd-tbl table { width: 100%; font-size: 12.5px; }
        .pd-tbl th, .pd-tbl td { padding: 4px 6px; border-bottom: 1px solid #f2f4f7; }
        .pd-tbl td.n, .pd-tbl th.n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        /* figure cards */
        .pd-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
        .pd-k { background: #fff; border: 1px solid var(--pd-line); border-radius: 14px; padding: 13px 15px 10px; position: relative; overflow: hidden; color: inherit; display: block; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
        a.pd-k:hover { border-color: #98a2b3; text-decoration: none; color: inherit; }
        .pd-kl { font-size: 12.5px; color: var(--pd-sub); font-weight: 700; }
        .pd-kv { font-size: 24px; font-weight: 800; color: var(--pd-ink); letter-spacing: -.3px; margin-top: 2px; font-variant-numeric: tabular-nums; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pd-kd { display: inline-flex; align-items: center; gap: 3px; font-size: 12px; font-weight: 800; padding: 1px 7px; border-radius: 999px; margin-right: 4px; }
        .pd-kd.good { background: #ecfdf3; color: #067647; } .pd-kd.bad { background: #fef3f2; color: #b42318; } .pd-kd.flat { background: #f2f4f7; color: #475467; }
        .pd-kn { font-size: 12px; color: var(--pd-sub); margin-top: 3px; min-height: 17px; }
        .pd-kt { font-size: 11.5px; color: #98a2b3; }
        .pd-ks { height: 34px; margin-top: 4px; }
        /* attention */
        .pd-al { list-style: none; margin: 0; padding: 0; }
        .pd-al li { display: flex; gap: 10px; padding: 8px 2px; border-bottom: 1px solid #f2f4f7; align-items: flex-start; }
        .pd-al li:last-child { border-bottom: 0; }
        .pd-dot { width: 9px; height: 9px; border-radius: 50%; margin-top: 6px; flex: 0 0 9px; }
        .pd-dot.high { background: #d92d20; } .pd-dot.mid { background: #f79009; } .pd-dot.low { background: #2e90fa; }
        .pd-al a { color: var(--pd-ink); font-weight: 700; font-size: 13px; }
        .pd-al small { display: block; color: var(--pd-sub); font-size: 12px; }
        .pd-loading { padding: 60px 0; text-align: center; color: var(--pd-sub); }
        .pd-err { padding: 14px; border: 1px solid #fecdca; background: #fef3f2; color: #912018; border-radius: 10px; }
        @media (max-width: 1199px) { .pd-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .pd-s3, .pd-s4 { grid-column: span 2; } .pd-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (max-width: 767px) { .pd-grid { grid-template-columns: 1fr; } .pd-s1, .pd-s2, .pd-s3, .pd-s4 { grid-column: span 1; } .pd-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; } .pd-kv { font-size: 19px; } .pd-bar { position: static; } .pd-acts { margin-left: 0; } }
        /* presentation */
        #pd_show { display: none; position: fixed; inset: 0; z-index: 99999; background: #0b1220; color: #e5e7eb; flex-direction: column; }
        #pd_show.on { display: flex; }
        .pd-sh { display: flex; align-items: center; gap: 14px; padding: 16px 28px 6px; }
        .pd-sh .pd-st { font-size: 28px; font-weight: 800; color: #fff; }
        .pd-sh .pd-sd { font-size: 15px; color: #94a3b8; }
        .pd-sh .pd-sx { margin-left: auto; display: flex; gap: 8px; align-items: center; }
        .pd-sh button, .pd-sh label { background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.14); color: #e5e7eb; border-radius: 8px; padding: 6px 12px; font-size: 13px; font-weight: 700; cursor: pointer; margin: 0; }
        .pd-sb { flex: 1; min-height: 0; padding: 10px 28px 8px; display: flex; flex-direction: column; }
        .pd-sb .pd-c { flex: 1; height: auto; min-height: 0; }
        .pd-sf { display: flex; align-items: center; gap: 10px; padding: 6px 28px 16px; color: #94a3b8; font-size: 13px; }
        .pd-sf .pd-dots { display: flex; gap: 6px; margin: 0 auto; }
        .pd-sf .pd-dots i { width: 8px; height: 8px; border-radius: 50%; background: rgba(255,255,255,.22); cursor: pointer; }
        .pd-sf .pd-dots i.on { background: #2dd4bf; }
        #pd_show .pd-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px; margin: auto 0; }
        #pd_show .pd-k { background: rgba(255,255,255,.05); border-color: rgba(255,255,255,.12); padding: 20px 22px 14px; }
        #pd_show .pd-kl { color: #94a3b8; font-size: 15px; } #pd_show .pd-kv { color: #fff; font-size: clamp(24px, 2.3vw, 38px); } #pd_show .pd-kn { color: #94a3b8; font-size: 14px; }
        #pd_show .pd-ks { height: 54px; }
        #pd_show .pd-al a { color: #fff; font-size: 20px; } #pd_show .pd-al small { color: #94a3b8; font-size: 15px; } #pd_show .pd-al li { border-color: rgba(255,255,255,.08); padding: 14px 4px; }
        #pd_show .pd-dot { width: 12px; height: 12px; flex-basis: 12px; margin-top: 9px; }
        @media print {
            .main-sidebar, .main-header, .main-footer, .pd-bar, .pd-wm, .pd-tabs, .posinnova-ticker, #pi_aw, .no-print { display: none !important; }
            .content-wrapper { margin: 0 !important; padding: 0 !important; }
            .pd-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .pd-s3, .pd-s4 { grid-column: span 2; }
            .pd-w, .pd-k { break-inside: avoid; box-shadow: none; }
        }
    </style>

    <div class="pd-head">
        <div>
            <h1>{{ __('dash.t_' . $key) }}</h1>
            <div class="pd-lead">{{ __('dash.d_' . $key) }}</div>
        </div>
        @if (count($have) > 1)
            <div class="pd-tabs no-print">
                @foreach ($have as $k => $cls)
                    <a href="{{ url('dashboards/' . $k) . '?' . http_build_query(request()->except('tv')) }}" class="{{ $k === $key ? 'on' : '' }}"><i class="fa {{ $cls::ICON }}"></i> {{ __('dash.t_' . $k) }}</a>
                @endforeach
            </div>
        @endif
    </div>

    <form class="pd-bar" id="pd_bar" method="GET" action="{{ url('dashboards/' . $key) }}">
        <div class="pd-chips">
            @foreach (\App\Analytics\Period::PRESETS as $pr)
                @if ($pr === 'custom')
                    <button type="button" class="pd-chip {{ $pa['preset'] === 'custom' ? 'on' : '' }}" id="pd_custom_btn">{{ __('dash.p_custom') }}</button>
                @else
                    <a class="pd-chip {{ $pa['preset'] === $pr ? 'on' : '' }}" href="{{ $q(['period' => $pr, 'start' => null, 'end' => null]) }}">{{ __('dash.p_' . $pr) }}</a>
                @endif
            @endforeach
        </div>
        <span class="pd-custom {{ $pa['preset'] === 'custom' ? 'on' : '' }}" id="pd_custom">
            <input type="hidden" name="period" value="custom">
            <label for="pd_start">{{ __('dash.from') }}</label><input type="date" id="pd_start" name="start" value="{{ $pa['start'] }}">
            <label for="pd_end">{{ __('dash.to') }}</label><input type="date" id="pd_end" name="end" value="{{ $pa['end'] }}">
            <button type="submit" class="pd-btn pd-main">{{ __('dash.apply') }}</button>
        </span>
        <label for="pd_compare">{{ __('dash.compare') }}</label>
        <select id="pd_compare" name="compare" data-pd-go="compare">
            @foreach (\App\Analytics\Period::COMPARES as $c)
                <option value="{{ $c }}" {{ $pa['compare'] === $c ? 'selected' : '' }}>{{ __('dash.c_' . $c) }}</option>
            @endforeach
        </select>
        @if (count($locations) > 1)
            <label for="pd_location">{{ __('dash.branch') }}</label>
            <select id="pd_location" name="location_id" data-pd-go="location_id">
                <option value="">{{ __('dash.branch_all') }}</option>
                @foreach ($locations as $id => $name)
                    <option value="{{ $id }}" {{ (string) $location_id === (string) $id ? 'selected' : '' }}>{{ $name }}</option>
                @endforeach
            </select>
        @endif
        <span class="pd-acts">
            <button type="button" class="pd-btn" id="pd_refresh" title="{{ __('dash.refresh') }}"><i class="fa fa-sync"></i> <span class="hidden-xs">{{ __('dash.refresh') }}</span></button>
            <button type="button" class="pd-btn" id="pd_print"><i class="fa fa-print"></i> <span class="hidden-xs">{{ __('dash.print') }}</span></button>
            <button type="button" class="pd-btn pd-main" id="pd_present"><i class="fa fa-desktop"></i> {{ __('dash.present') }}</button>
        </span>
    </form>

    <div class="pd-meta" id="pd_meta">
        <span><b>{{ $pa['label'] }}</b></span>
        @if ($pa['compare_label'])<span>{{ __('dash.compared_with', ['dates' => $pa['compare_label']]) }}</span>@endif
        @if ($location_id && isset($locations[$location_id]))<span>{{ $locations[$location_id] }}</span>@endif
        <span id="pd_at"></span>
    </div>

    <div id="pd_grid" class="pd-grid"><div class="pd-loading pd-s4"><i class="fa fa-spinner fa-spin"></i> {{ __('dash.loading') }}</div></div>
</section>

<div id="pd_show" aria-hidden="true">
    <div class="pd-sh">
        <div><div class="pd-st" id="pd_st"></div><div class="pd-sd">{{ session('business.name') }} · {{ $pa['label'] }}@if ($location_id && isset($locations[$location_id])) · {{ $locations[$location_id] }}@endif</div></div>
        <div class="pd-sx">
            <label><input type="checkbox" id="pd_auto" {{ $tv ? 'checked' : '' }}> {{ __('dash.auto') }}</label>
            <button type="button" id="pd_prev" title="{{ __('dash.prev') }}">‹</button>
            <button type="button" id="pd_next" title="{{ __('dash.next') }}">›</button>
            <button type="button" id="pd_exit">{{ __('dash.exit') }} ✕</button>
        </div>
    </div>
    <div class="pd-sb" id="pd_sb"></div>
    <div class="pd-sf"><span id="pd_sn"></span><div class="pd-dots" id="pd_dots"></div><span id="pd_sat"></span></div>
</div>
@endsection

@section('javascript')
<script>
    window.PI_DASH = {
        data: @json(url('dashboards/' . $key . '/data')),
        query: {!! json_encode((object) request()->except(['fresh', 'tv']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        tv: {{ $tv ? 'true' : 'false' }},
        L: {!! json_encode($js_l, JSON_HEX_TAG | JSON_HEX_AMP) !!},
        locale: @json(app()->getLocale()),
    };
</script>
<script src="{{ asset('js/vendor/echarts.min.js?v=' . $asset_v) }}"></script>
<script src="{{ asset('js/pi-dash.js?v=' . $asset_v . '.' . @filemtime(public_path('js/pi-dash.js'))) }}"></script>
@endsection
