{{-- the slips alone, ten on a page, to go with the list --}}
@php $K = \App\Utils\Campaigns::class; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $c->number }} · {{ $from }}–{{ $to }}</title>
<style>
    @@page { size: A4 portrait; margin: 8mm; } * { box-sizing: border-box; } body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 0 auto; width: 194mm; } .bar { text-align: center; margin: 14px 0; } .bar a, .bar button { display: inline-block; padding: 9px 18px; font-size: 14px; margin: 0 4px; cursor: pointer; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111; text-decoration: none; }
    .g { display: grid; grid-template-columns: 97mm 97mm; grid-auto-rows: 55mm; break-after: page; } .g:last-child { break-after: auto; } .g > div { border: 1px dashed #555; padding: 4mm; text-align: center; overflow: hidden; } .no { font-size: 24px; font-weight: 700; margin: 3mm 0; letter-spacing: 1px; } p { margin: 2mm 0; }
    @@media print { .no-print { display: none !important; } }
</style></head><body>
<div class="bar no-print"><button type="button" onclick="window.print()">@lang('medchart.paper_print')</button><a href="{{ url('campaigns/' . $c->id) }}">@lang('medchart.paper_back')</a></div>
@foreach (array_chunk(range($from, $to), 10) as $l)<div class="g">@foreach ($l as $n)<div><b>{{ $business->name }}</b><div class="no">{{ $K::slip($c, $n) }}</div><p>{{ $c->slip_words ?: __('campaign.slip_default') }}</p>@if ($phone)<p><b>{{ $phone }}</b></p>@endif</div>@endforeach</div>@endforeach
</body></html>
