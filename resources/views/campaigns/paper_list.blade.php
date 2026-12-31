{{-- for quick testing: a line for each person. No name where the HIV test is on the same sheet --}}
@php $K = \App\Utils\Campaigns::class; $hiv = $c->has('hiv'); $names = $c->names !== 'none' && ! $hiv; $per = $K::ON_LIST; $sm = ['sign' => '– / +', 'look' => __('campaign.ls_look'), 'bp' => __('campaign.sys') . ' / ' . __('campaign.dia'), 'bmi' => 'kg / cm', 'muac' => 'cm']; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $c->number }} · {{ $from }}–{{ $to }}</title>
<style>
    @@page { size: A4 landscape; margin: 8mm; } body { font-family: Arial, sans-serif; font-size: 11.5px; color: #111; margin: 0 auto; width: 281mm; } .bar { text-align: center; margin: 14px 0; } .bar a, .bar button { display: inline-block; padding: 9px 18px; font-size: 14px; margin: 0 4px; cursor: pointer; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111; text-decoration: none; }
    .p { break-after: page; height: 190mm; overflow: hidden; } .p:last-child { break-after: auto; } h1 { font-size: 16px; margin: 0; } .hd { display: flex; justify-content: space-between; margin-bottom: 2mm; } table { width: 100%; border-collapse: collapse; table-layout: fixed; } th, td { border: 1px solid #555; padding: 1mm 1.5mm; text-align: left; vertical-align: top; overflow-wrap: break-word; } th { font-size: 10.5px; } th small { font-weight: 400; display: block; } td { height: 8.4mm; } td:first-child { font-weight: 700; white-space: nowrap; font-size: 12.5px; } p { margin: 1.5mm 0 0; }
    @@media print { .no-print { display: none !important; } }
</style></head><body>
<div class="bar no-print"><button type="button" onclick="window.print()">@lang('medchart.paper_print')</button><a href="{{ url('campaigns/' . $c->id) }}">@lang('medchart.paper_back')</a></div>
@for ($a = $from; $a <= $to; $a += $per)
<div class="p"><div class="hd"><div><h1>{{ $c->name }}</h1>{{ $business->name }}{{ $c->place ? ' · ' . $c->place : '' }}</div><div>@lang('campaign.day') ……………………… &nbsp; @lang('campaign.ls_by') ………………………………………</div></div>
    <table><thead><tr><th style="width:25mm">@lang('campaign.form_no')</th><th style="width:12mm">@lang('reg.pp_sex')<small>@lang('campaign.col_f') / @lang('campaign.col_m')</small></th><th style="width:13mm">@lang('campaign.age')</th>@if ($names)<th style="width:48mm">@lang('campaign.person_name')</th><th style="width:27mm">@lang('campaign.phone')</th>@endif
        @foreach ($c->tests as $t)<th>{{ $K::testName($t) }}<small>{{ $t['k'] === 'hiv' ? (($t['steps'] ?? 1) === 3 ? '1 / 2 / 3: – +' : '– / +') : ($t['kind'] === 'sugar' ? $K::UNITS[$t['unit']][0] . '; ' . __('campaign.ate_no') . '?' : ($t['kind'] === 'num' ? ($t['unit'] ?? '') : ($sm[$t['kind']] ?? ''))) }}</small></th>@endforeach @if ($hiv)<th>@lang('campaign.ls_told')</th>@endif<th>@lang('campaign.ls_refer')</th></tr></thead>
        <tbody>@for ($n = $a; $n < $a + $per && $n <= $to; $n++)<tr><td>{{ $K::slip($c, $n) }}</td>@for ($j = 0; $j < 2 + ($names ? 2 : 0) + count($c->tests) + ($hiv ? 1 : 0) + 1; $j++)<td></td>@endfor</tr>@endfor</tbody></table>
    <p>@lang($hiv ? 'campaign.ls_hiv' : 'campaign.ls_note')</p></div>
@endfor
</body></html>
