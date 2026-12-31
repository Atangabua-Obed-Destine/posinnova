{{-- one numbered form for each person: the main part, the part kept apart (HIV) and the slip, both cut off --}}
@php
    $K = \App\Utils\Campaigns::class; $hiv = $c->test('hiv'); $others = collect($c->tests)->where('k', '!=', 'hiv'); $logo = ! empty($business->logo) ? asset('uploads/business_logos/' . $business->logo) : null; $bx = '<i class="bx"></i> '; $yn = $bx . e(__('reg.yn_yes')) . ' &nbsp; ' . $bx . e(__('reg.yn_no'));
    $dots = fn ($w) => '<span class="dt" style="min-width:' . $w . 'mm"></span>';
    $cell = function ($t) use ($bx, $dots, $K) {
        switch ($t['kind']) {
            case 'sign': return $bx . e(__('campaign.r_neg')) . ' &nbsp; ' . $bx . e(__('campaign.r_pos'));
            case 'look': return $bx . e(__('campaign.r_ok')) . ' &nbsp; ' . $bx . e(__('campaign.r_see'));
            case 'bp': return $dots(12) . ' / ' . $dots(12);
            case 'sugar': return $dots(14) . ' ' . e($K::UNITS[$t['unit']][0]) . ' &nbsp; ' . $bx . e(__('campaign.ate_no')) . ' ' . $bx . e(__('campaign.ate_yes'));
            case 'bmi': return $dots(12) . ' kg &nbsp; ' . $dots(12) . ' cm';
            case 'muac': return $dots(14) . ' cm';
        }
        return $dots(16) . ' ' . e($t['unit'] ?? '');
    };
    $head = fn ($n) => '<b class="no">' . e($K::slip($c, $n)) . '</b>';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $c->number }} · {{ $from }}–{{ $to }}</title>
<style>
    @@page { size: A4 portrait; margin: 8mm; } * { box-sizing: border-box; } body { font-family: Arial, sans-serif; font-size: 11.5px; color: #111; margin: 0 auto; width: 194mm; line-height: 1.3; }
    .bar { text-align: center; margin: 14px 0; } .bar a, .bar button { display: inline-block; padding: 9px 18px; font-size: 14px; margin: 0 4px; cursor: pointer; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111; text-decoration: none; }
    .f { display: flex; height: {{ $per === 2 ? '139' : '279' }}mm; border: 1px solid #111; overflow: hidden; break-inside: avoid; } .f.cut { margin-top: 2mm; } .f.last { break-after: page; }
    .a { flex: 1 1 auto; padding: 3mm; min-width: 0; } .r { flex: 0 0 63mm; border-left: 1.5px dashed #111; display: flex; flex-direction: column; } .r > div { padding: 3mm; } .b { flex: 1 1 auto; border-bottom: 1.5px dashed #111; } .s { flex: {{ $hiv ? '0 0 auto' : '1 1 auto' }}; text-align: center; }
    .top { display: flex; justify-content: space-between; gap: 3mm; border-bottom: 1.5px solid #111; padding-bottom: 1.5mm; margin-bottom: 1.5mm; } .top img { max-height: 10mm; max-width: 24mm; } .no { font-size: 17px; white-space: nowrap; letter-spacing: .5px; } .s .no { font-size: 20px; display: block; margin: 1.5mm 0; }
    .l { display: flex; flex-wrap: wrap; gap: 1mm 4mm; align-items: baseline; padding: {{ $per === 2 ? '1.15' : '2.6' }}mm 0; border-bottom: 1px solid #bbb; } .l > b { flex: 0 0 40mm; } .l > span { flex: 1 1 auto; } .bx { display: inline-block; width: 3.6mm; height: 3.6mm; border: 1.2px solid #111; vertical-align: -0.6mm; } .dt { display: inline-block; border-bottom: 1px dotted #111; height: 3.5mm; } .m { color: #333; font-size: 10.5px; } p { margin: 1.2mm 0; }
    @@media print { .no-print { display: none !important; } } @@media screen and (max-width: 760px) { body { zoom: .5; } .bar { zoom: 2; } }
</style></head><body>
<div class="bar no-print"><button type="button" onclick="window.print()">@lang('medchart.paper_print')</button><a href="{{ url('campaigns/' . $c->id) }}">@lang('medchart.paper_back')</a></div>
@for ($n = $from; $n <= $to; $n++)
    @php $i = $n - $from; $end = $per === 1 || $i % 2 === 1; @endphp
    <div class="f {{ $per === 2 && $i % 2 ? 'cut' : '' }} {{ $end && $n < $to ? 'last' : '' }}"><div class="a">
            <div class="top"><div>@if ($logo)<img src="{{ $logo }}" alt=""> @endif<b>{{ $business->name }}</b><br>{{ $c->name }}{{ $c->place ? ' · ' . $c->place : '' }}</div>{!! $head($n) !!}</div>
            <div class="l"><span>@lang('campaign.day') {!! $c->ends_on->eq($c->starts_on) ? '<b>' . $c->starts_on->format('d/m/Y') . '</b>' : $dots(24) !!}</span><span>@lang('reg.pp_sex') &nbsp; {!! $bx !!}@lang('campaign.col_f') &nbsp; {!! $bx !!}@lang('campaign.col_m')</span><span>@lang('campaign.age') {!! $dots(10) !!} @lang('campaign.years') {!! $dots(8) !!} @lang('campaign.months')</span></div>
            @if ($c->names !== 'none')<div class="l"><b>@lang('campaign.person_name'){{ $c->names === 'optional' ? ' (' . __('campaign.if_wanted') . ')' : '' }}</b><span class="dt"></span></div><div class="l"><b>@lang('campaign.phone')</b><span>{!! $dots(32) !!}</span><span>@lang('campaign.may_call') {!! $yn !!}</span></div>@endif
            @foreach ((array) $c->questions as $q)<div class="l"><b>{{ $K::questionName($q) }}</b>{!! $q['kind'] === 'yes_no' ? '<span>' . $yn . '</span>' : ($q['kind'] === 'choice' ? '<span>' . collect($q['opts'])->map(fn ($o) => $bx . e($o))->implode(' &nbsp; ') . '</span>' : '<span class="dt"></span>') !!}</div>@endforeach
            @foreach ($others as $t)<div class="l"><b>{{ $K::testName($t) }}</b><span>{!! $cell($t) !!}</span></div>@endforeach
            <div class="l"><b>@lang('campaign.refer')</b><span>{!! $yn !!}</span>@if ($hiv)<span class="m">@lang('campaign.refer_apart')</span>@endif</div><div class="l" style="border:0"><b>@lang('reg.f_note')</b><span class="dt"></span></div>
            @if ($c->words)<p class="m">{{ $c->words }}</p>@endif</div>
        <div class="r">@if ($hiv)<div class="b"><b>@lang('campaign.apart')</b><div>{!! $head($n) !!}</div><p>@lang('reg.pp_sex') {!! $bx !!}@lang('campaign.col_f') &nbsp;{!! $bx !!}@lang('campaign.col_m') &nbsp; @lang('campaign.age') {!! $dots(9) !!}</p>
                @if ($c->ends_on->ne($c->starts_on))<p>@lang('campaign.day') {!! $dots(26) !!}</p>@endif
                <p>@lang('campaign.q_counselled')<br>{!! $yn !!}</p>@foreach (($hiv['steps'] ?? 1) === 3 ? [1, 2, 3] : [0] as $k)<p><b>{{ $k ? __('reg.q_t' . $k) : __('campaign.hiv_q') }}</b><br>{!! $bx !!}@lang('campaign.r1_neg') &nbsp;{!! $bx !!}@lang('campaign.r1_pos')</p>@endforeach<p>@lang('campaign.q_told')<br>{!! $yn !!}</p><p class="m">@lang('campaign.apart_paper')</p></div>@endif
            <div class="s"><b>{{ $business->name }}</b>{!! $head($n) !!}<p>{{ $c->slip_words ?: __('campaign.slip_default') }}</p>@if ($phone)<p><b>{{ $phone }}</b></p>@endif</div></div></div>
@endfor
</body></html>
