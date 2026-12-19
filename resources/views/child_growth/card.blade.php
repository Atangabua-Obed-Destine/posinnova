@php
    $cl = app()->getLocale() === 'fr' ? ' :' : ':';
    $G = \App\Utils\ChildGrowth::class;
    $R = \App\Utils\Registers::class;
    $born = $R::born($c);
    $sex = $R::sex($c);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('cgrowth.card') }} · {{ $c->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        body { font-family: Arial, sans-serif; color: #101828; font-size: 12px; margin: 0; }
        .page { max-width: 190mm; margin: 0 auto; }
        h1 { font-size: 17px; margin: 0 0 2px; } h2 { font-size: 14px; margin: 10px 0 4px; }
        .muted { color: #475467; } .big { font-size: 15px; font-weight: 700; margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; } td, th { border: 1px solid #d0d5dd; padding: 3px 4px; text-align: left; font-size: 11px; }
        .lb-graph { border: 1px solid #d0d5dd; } .lb-graph svg { width: 100%; height: auto; display: block; }
        .gr-chart-t { font-weight: 700; margin: 6px 0 4px; } .gr-chart { page-break-inside: avoid; }
        .noprint { text-align: center; margin: 10px; } @media print { .noprint { display: none; } }
        .legend span { display: inline-block; margin-right: 12px; } .legend i { display: inline-block; width: 12px; height: 10px; margin-right: 4px; vertical-align: -1px; }
    </style>
</head>
<body>
<div class="noprint"><button onclick="window.print()">{{ __('cgrowth.print') }}</button></div>
<div class="page" id="gr_card">
    <h1>{{ optional($business)->name }}</h1>
    <h2>{{ __('cgrowth.card_title') }}</h2>
    <div class="big">{{ $c->name }}</div>
    <div class="muted">{{ $R::line($c, true) }}@if ($born) · {{ __('cgrowth.born_on', ['date' => $born->format('d/m/Y')]) }}@endif</div>
    @if ($state && $state->next_due)<p class="big">{{ __('cgrowth.card_next', ['date' => $state->next_due->format('d/m/Y')]) }}</p>@endif
    @if ($vitA || $worm)
        <p style="margin:2px 0">@foreach (['vit_a' => $vitA, 'deworm' => $worm] as $k => $s)@if ($s){{ __('cgrowth.sup_' . $k) }}{{ $cl }} {{ $s['last'] ? __('cgrowth.sup_given', ['date' => $s['last']->format('d/m/Y')]) : __('cgrowth.sup_due') }}. @endif @endforeach</p>
    @endif
    @if ($sex && $born)
        @include('child_growth.partials.chart', ['gInd' => 'wfa', 'gSex' => $sex, 'gPoints' => $G::points($c, $live, 'wfa'), 'gTitle' => __('cgrowth.ch_wfa_t', ['sex' => __('cgrowth.sex_' . $sex)]), 'gId' => 'gp_wfa', 'gPrint' => true])
        <p class="legend muted"><span><i style="background:#e3f6ea"></i>@lang('cgrowth.lg_ok')</span><span><i style="background:#fff1d6"></i>@lang('cgrowth.lg_mod')</span><span><i style="background:#fde2e1"></i>@lang('cgrowth.lg_sev')</span></p>
        @if ($live->whereNotNull('height_cm')->isNotEmpty())
            @include('child_growth.partials.chart', ['gInd' => 'hfa', 'gSex' => $sex, 'gPoints' => $G::points($c, $live, 'hfa'), 'gTitle' => __('cgrowth.ch_hfa_t', ['sex' => __('cgrowth.sex_' . $sex)]), 'gId' => 'gp_hfa', 'gPrint' => true])
        @endif
    @endif
    <h2>{{ __('cgrowth.history') }}</h2>
    <table>
        <tr><th>{{ __('cgrowth.col_date') }}</th><th>{{ __('cgrowth.col_age') }}</th><th>{{ __('cgrowth.f_weight_kg') }}</th><th>{{ __('cgrowth.col_len') }}</th><th>{{ __('cgrowth.f_muac_mm') }}</th><th>{{ __('cgrowth.col_status') }}</th><th>{{ __('cgrowth.col_next') }}</th></tr>
        @foreach ($live->reverse()->take(14) as $v)
            <tr><td>{{ $v->measured_at->format('d/m/Y') }}</td><td>{{ $R::ageWords($born, $v->measured_at) }}</td><td>{{ $v->weight_kg ? $G::kg($v->weight_kg) : '' }}</td>
                <td>{{ $v->height_cm ? (float) $v->height_cm . ' cm' : '' }}</td><td>{{ $v->muac_mm ? $v->muac_mm . ' mm' : '' }}</td>
                <td>{{ $v->status ? __('cgrowth.st_' . $v->status) : '' }}{{ $v->vit_a ? ' · ' . __('cgrowth.given_vita') : '' }}{{ $v->deworm ? ' · ' . __('cgrowth.given_worm') : '' }}</td><td>{{ optional($v->next_due)->format('d/m/Y') }}</td></tr>
        @endforeach
    </table>
    <p class="muted" style="margin-top:6px">{{ __('cgrowth.card_foot') }}</p>
</div>
</body>
</html>
