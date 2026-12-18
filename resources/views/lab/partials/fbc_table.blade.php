{{--
    PosInnova laboratory: a blood test's values (App\Utils\BloodCount: blood count, kidneys, liver): value, normal range
    used that day, flag, and the same test before it. $rows ([key => row] from BloodCount::valuesFor), $before
    (BloodCount::before, or []), $trend (points from BloodCount::trendFor / hbTrend, or []), $trend_key (default hb),
    $trend_lim (the critical line, default 7), $print (plain, for paper).
--}}
@php
    $B = \App\Utils\BloodCount::class;
    $print = $print ?? false;
    $before = $before ?? [];
    $trend = $trend ?? [];
    $trendKey = $trend_key ?? 'hb';
    $trendLim = array_key_exists('trend_lim', get_defined_vars()) ? $trend_lim : 7;
    $limLow = ($B::CRITICAL[$trendKey][0] ?? null) !== null;
    $diffStarted = false;
@endphp
<table class="fbc-t {{ $print ? 'fbc-t-print' : '' }}">
    <thead><tr>
        <th>@lang('bloodcount.col_value')</th><th>@lang('bloodcount.col_result')</th><th>@lang('bloodcount.col_range')</th><th>@lang('bloodcount.col_flag')</th>
        @if ($before)<th>@lang('bloodcount.col_before') <small>({{ \Carbon\Carbon::parse(reset($before)->at ?? now())->format('d/m/y') }}@if (! empty(reset($before)->where)) · {{ reset($before)->where }}@endif)</small></th>@endif
    </tr></thead>
    <tbody>
        @foreach ($rows as $k => $r)
            @php $dec = $B::decFor($k, $r->unit); $part = $B::PARAMS[$k][4] ?? ''; @endphp
            @if (in_array($part, ['d5', 'd3'], true) && ! $diffStarted)
                @php $diffStarted = true; @endphp
                <tr class="fbc-t-sub"><td colspan="{{ $before ? 5 : 4 }}">@lang('bloodcount.diff_title')</td></tr>
            @endif
            <tr class="fbc-t-{{ $r->flag }}">
                <td>@lang('bloodcount.p_' . $k)</td>
                <td><strong>{{ $B::fmt($r->value, $dec) }}</strong> <span class="fbc-t-u">{{ $r->unit }}</span></td>
                <td>{{ $r->low !== null && $r->high !== null ? $B::fmt($r->low, $dec + 1) . ' – ' . $B::fmt($r->high, $dec + 1) : '-' }}</td>
                <td>@if ($r->flag !== 'normal')<span class="fbc-t-f fbc-t-f-{{ $r->flag }}">{{ trim($B::arrow($r->flag)) }} {{ __('bloodcount.fs_' . $r->flag) }}</span>@endif</td>
                @if ($before)<td class="fbc-t-b">{{ isset($before[$k]) ? $B::fmt($before[$k]->value, $B::decFor($k, $before[$k]->unit)) . ($before[$k]->unit !== $r->unit ? ' ' . $before[$k]->unit : '') . $B::arrow($before[$k]->flag) : '' }}</td>@endif
            </tr>
        @endforeach
    </tbody>
</table>
@if (! $print && count($trend) >= 2)
    @php
        $ys = array_column($trend, 'y');
        if ($trendKey === 'hb') {
            $lo = min(min($ys), 6) - 1; $hi = max(max($ys), 14) + 1;
        } else {
            $lo = min(min($ys), $trendLim ?? min($ys)); $hi = max(max($ys), $trendLim ?? max($ys));
            $pad = max(0.1, ($hi - $lo) * 0.12); $lo = max(0, $lo - $pad); $hi += $pad;
        }
        $tdec = $B::decFor($trendKey, $trend[0]['unit'] ?? null);
        $bad = fn ($y) => $trendLim !== null && ($limLow ? $y < $trendLim : $y > $trendLim);
        $ttl = __('bloodcount.trend_' . $trendKey) . (($trend[0]['unit'] ?? null) && $trendKey !== 'hb' ? ' (' . $trend[0]['unit'] . ')' : '');
        $W = 260; $H = 70; $n = count($trend);
        $px = fn ($i) => 10 + ($W - 20) * ($n > 1 ? $i / ($n - 1) : 0);
        $py = fn ($y) => 8 + ($H - 24) * (1 - ($y - $lo) / max(0.1, $hi - $lo));
        $pts = collect($trend)->map(fn ($t, $i) => round($px($i), 1) . ',' . round($py($t['y']), 1))->implode(' ');
    @endphp
    <div class="fbc-trend">
        <div class="fbc-trend-t">{{ $ttl }}</div>
        <svg viewBox="0 0 {{ $W }} {{ $H }}" width="{{ $W }}" height="{{ $H }}" role="img" aria-label="{{ $ttl }}">
            @if ($trendLim !== null)
            <line x1="10" x2="{{ $W - 10 }}" y1="{{ round($py($trendLim), 1) }}" y2="{{ round($py($trendLim), 1) }}" stroke="#fca5a5" stroke-dasharray="4 3"/>
            <text x="{{ $W / 2 }}" y="{{ round($py($trendLim), 1) - 2 }}" font-size="9" text-anchor="middle" fill="#dc2626">{{ $B::fmt($trendLim, $tdec) }}</text>
            @endif
            <polyline points="{{ $pts }}" fill="none" stroke="#0f766e" stroke-width="2"/>
            @foreach ($trend as $i => $t)
                <circle cx="{{ round($px($i), 1) }}" cy="{{ round($py($t['y']), 1) }}" r="3" fill="{{ $bad($t['y']) ? '#dc2626' : '#0f766e' }}"/>
                {{-- the first and last dates kept inside the drawing --}}
                <text x="{{ $n > 1 && $i === 0 ? 1 : ($n > 1 && $i === $n - 1 ? $W - 1 : round($px($i), 1)) }}" y="{{ $H - 2 }}" font-size="9" text-anchor="{{ $n > 1 && $i === 0 ? 'start' : ($n > 1 && $i === $n - 1 ? 'end' : 'middle') }}" fill="#64748b">{{ $t['t'] }}</text>
                <text x="{{ round($px($i), 1) }}" y="{{ round($py($t['y']), 1) - 5 }}" font-size="9" text-anchor="middle" fill="#334155">{{ $B::fmt($t['y'], $tdec) }}</text>
            @endforeach
        </svg>
    </div>
@endif
@once
<style>
    .fbc-t { width: 100%; border-collapse: collapse; font-size: 13px; margin: 2px 0; }
    .fbc-t th { font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 600; padding: 3px 6px; border-bottom: 1px solid #e5e7eb; text-align: left; }
    .fbc-t td { padding: 3px 6px; border-bottom: 1px solid #f1f5f9; }
    .fbc-t-u { color: #64748b; font-size: 11px; }
    .fbc-t-sub td { font-weight: 700; color: #0f766e; font-size: 12px; padding-top: 8px; }
    .fbc-t tr.fbc-t-low, .fbc-t tr.fbc-t-high { background: #fffbeb; }
    .fbc-t tr.fbc-t-critical_low, .fbc-t tr.fbc-t-critical_high { background: #fef2f2; }
    .fbc-t-f { font-weight: 700; font-size: 12px; color: #92400e; }
    .fbc-t-f-critical_low, .fbc-t-f-critical_high { color: #dc2626; }
    .fbc-t-b { color: #64748b; }
    .fbc-t-print th, .fbc-t-print td { border-bottom: 1px solid #ccc; }
    .fbc-t-print tr { background: none !important; }
    .fbc-trend { margin-top: 8px; }
    .fbc-res { border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px; margin-top: 12px; }
    .fbc-res-h { font-size: 16px; font-weight: 700; margin: 0 0 8px; }
    .fbc-trend svg { max-width: 100%; height: auto; }
    @media (max-width: 767px) {
        .fbc-t th, .fbc-t td { padding: 3px 3px; font-size: 12px; }
        .fbc-t th { font-size: 10px; }
        .fbc-t-u { display: block; }
    }
    .fbc-trend-t { font-size: 12px; font-weight: 600; color: #334155; }
</style>
@endonce
