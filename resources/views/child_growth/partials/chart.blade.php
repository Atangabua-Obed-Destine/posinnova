{{--
    PosInnova: a WHO growth chart (App\Utils\ChildGrowth): the lines at -3, -2, 0, +2, +3 z-scores, coloured bands as on
    the child health card (red under -3, orange to -2, green to +2), and the child's points joined in order.
    Params: $gInd (wfa | hfa | wfh | hcfa), $gSex, $gPoints, $gTitle, $gId, $gPrint (smaller labels on paper).
--}}
@php
    $G = \App\Utils\ChildGrowth::class;
    $pts = collect($gPoints);
    $byAge = $gInd !== 'wfh';
    if ($byAge) {
        $maxX = max(6, (float) $pts->max('x'));
        $x0 = 0;
        $x1 = $maxX <= 12 ? 12 : ($maxX <= 24 ? 24 : 60);
    } else {
        $minX = (float) ($pts->min('x') ?? 65);
        $maxX = (float) ($pts->max('x') ?? 85);
        $x0 = max(45, floor(($minX - 6) / 5) * 5);
        $x1 = min(120, max($x0 + 20, ceil(($maxX + 6) / 5) * 5));
    }
    $curves = $G::curves($gInd, $gSex, $x0, $x1);
    $ys = collect($curves)->flatten(1)->pluck(1)->merge($pts->pluck('y'));
    $y0 = floor(max(0, $ys->min() - ($gInd === 'wfh' || $gInd === 'wfa' ? 0.5 : 2)));
    $y1 = ceil($ys->max() + ($gInd === 'wfh' || $gInd === 'wfa' ? 0.5 : 2));
    $W = 760; $H = 330; $L = 46; $R = 14; $T = 14; $B = 38;
    $px = fn ($x) => round($L + ($x - $x0) / max(0.0001, $x1 - $x0) * ($W - $L - $R), 1);
    $py = fn ($y) => round($T + ($y1 - $y) / max(0.0001, $y1 - $y0) * ($H - $T - $B), 1);
    $path = fn ($line) => collect($line)->map(fn ($p, $i) => ($i ? 'L' : 'M') . $px($p[0]) . ' ' . $py($p[1]))->implode(' ');
    $band = function ($lo, $hi) use ($curves, $px, $py, $y0, $y1) {
        $a = $lo === null ? collect($curves[-3])->map(fn ($p) => [$p[0], $y0]) : collect($curves[$lo]);
        $b = $hi === null ? collect($curves[3])->map(fn ($p) => [$p[0], $y1]) : collect($curves[$hi]);
        $pts = $a->map(fn ($p) => $px($p[0]) . ',' . $py(max($y0, min($y1, $p[1]))))->merge($b->reverse()->map(fn ($p) => $px($p[0]) . ',' . $py(max($y0, min($y1, $p[1])))));

        return $pts->implode(' ');
    };
    $xStep = $byAge ? ($x1 <= 12 ? 1 : ($x1 <= 24 ? 2 : 6)) : 5;
    $ySpan = $y1 - $y0;
    $yStep = $ySpan <= 8 ? 1 : ($ySpan <= 20 ? 2 : ($ySpan <= 40 ? 5 : 10));
    $unitY = $gInd === 'hfa' || $gInd === 'hcfa' ? 'cm' : 'kg';
@endphp
<div class="gr-chart" id="{{ $gId }}">
    <div class="gr-chart-t">{{ $gTitle }}</div>
    <div class="lb-graph"><svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ $gTitle }}" xmlns="http://www.w3.org/2000/svg">
        <rect x="{{ $L }}" y="{{ $T }}" width="{{ $W - $L - $R }}" height="{{ $H - $T - $B }}" fill="#fff"/>
        <clipPath id="{{ $gId }}_clip"><rect x="{{ $L }}" y="{{ $T }}" width="{{ $W - $L - $R }}" height="{{ $H - $T - $B }}"/></clipPath>
        <g clip-path="url(#{{ $gId }}_clip)">
            <polygon points="{{ $band(null, -3) }}" fill="#fde2e1"/>
            <polygon points="{{ $band(-3, -2) }}" fill="#fff1d6"/>
            <polygon points="{{ $band(-2, 2) }}" fill="#e3f6ea"/>
            <polygon points="{{ $band(2, 3) }}" fill="#fff8e6"/>
        </g>
        @for ($x = $x0; $x <= $x1 + 0.001; $x += $xStep)
            <line x1="{{ $px($x) }}" y1="{{ $T }}" x2="{{ $px($x) }}" y2="{{ $H - $B }}" stroke="#e4e7ec" stroke-width="1"/>
            <text x="{{ $px($x) }}" y="{{ $H - $B + 15 }}" font-size="11" text-anchor="middle" fill="#475467">{{ $byAge && $x1 > 24 && $x % 12 === 0 ? ($x / 12) . ($x ? __('cgrowth.ax_y') : '') : $x }}</text>
        @endfor
        @for ($y = ceil($y0 / $yStep) * $yStep; $y <= $y1 + 0.001; $y += $yStep)
            <line x1="{{ $L }}" y1="{{ $py($y) }}" x2="{{ $W - $R }}" y2="{{ $py($y) }}" stroke="#eef1f4" stroke-width="1"/>
            <text x="{{ $L - 6 }}" y="{{ $py($y) + 4 }}" font-size="11" text-anchor="end" fill="#475467">{{ $y }}</text>
        @endfor
        <g clip-path="url(#{{ $gId }}_clip)" fill="none">
            @foreach ([-3 => '#b42318', -2 => '#dc6803', 0 => '#067647', 2 => '#dc6803', 3 => '#b42318'] as $z => $col)
                <path d="{{ $path($curves[$z]) }}" stroke="{{ $col }}" stroke-width="{{ $z === 0 ? 2 : 1.4 }}" @if ($z !== 0) stroke-dasharray="{{ abs($z) === 3 ? '6 3' : '' }}" @endif/>
            @endforeach
        </g>
        @foreach ([-3, -2, 0, 2, 3] as $z)
            @php $lp = collect($curves[$z])->last(); @endphp
            @if ($lp && $lp[1] >= $y0 && $lp[1] <= $y1)<text x="{{ $W - $R - 3 }}" y="{{ $py($lp[1]) - 3 }}" font-size="10" text-anchor="end" fill="#344054">{{ $z > 0 ? '+' . $z : $z }}</text>@endif
        @endforeach
        @if ($pts->count() > 1)
            <path d="{{ $path($pts->map(fn ($p) => [$p['x'], $p['y']])->all()) }}" fill="none" stroke="#1d4ed8" stroke-width="2.2"/>
        @endif
        @foreach ($pts as $p)
            <circle cx="{{ $px($p['x']) }}" cy="{{ $py($p['y']) }}" r="{{ $p['what'] === 'here' ? 4.5 : 3.5 }}" fill="{{ $p['what'] === 'here' ? '#1d4ed8' : '#fff' }}" stroke="#1d4ed8" stroke-width="2"><title>{{ $p['at']->format('d/m/Y') }} · {{ $gInd === 'wfh' ? round($p['x'], 1) . ' cm · ' : '' }}{{ rtrim(rtrim(number_format($p['y'], 2, '.', ''), '0'), '.') }} {{ $unitY }}{{ $p['what'] !== 'here' ? ' · ' . __('cgrowth.pt_' . $p['what']) : '' }}</title></circle>
        @endforeach
        <text x="{{ ($W + $L) / 2 }}" y="{{ $H - 4 }}" font-size="12" text-anchor="middle" fill="#344054">{{ $byAge ? __('cgrowth.ax_age') : __('cgrowth.ax_length') }}</text>
        <text x="12" y="{{ ($H - $B + $T) / 2 }}" font-size="12" text-anchor="middle" fill="#344054" transform="rotate(-90 12 {{ ($H - $B + $T) / 2 }})">{{ $unitY }}</text>
    </svg></div>
    @if ($pts->isEmpty())<p class="text-muted" style="margin:4px 0 0">@lang('cgrowth.no_points')</p>@endif
</div>
