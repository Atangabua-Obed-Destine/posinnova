@php
    [$r, $gr, $b] = sscanf($g->colour, '#%02x%02x%02x'); $lum = (0.299 * $r + 0.587 * $gr + 0.114 * $b) / 255; $on = $lum > 0.6 ? '#111827' : '#ffffff';
    $logo = $g->logo ? asset('uploads/business_logos/' . $g->logo) : null; $url = route('guide.show', $g->slug); $other = app()->getLocale() === 'fr' ? 'en' : 'fr';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $g->name }}</title>
    <style>
        @@page { size: A4 landscape; margin: 8mm; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; } body { font-family: Arial, sans-serif; color: #111827; margin: 14px auto; max-width: 1080px; padding: 0 10px; font-size: 12px; line-height: 1.32; }
        .hd { background: {{ $g->colour }}; color: {{ $on }}; border-radius: 10px; padding: 9px 14px; display: flex; align-items: center; gap: 14px; margin-bottom: 9px; } .hd img.l { height: 56px; max-width: 120px; object-fit: contain; background: #fff; border-radius: 8px; padding: 3px; } .hd h1 { margin: 0; font-size: 21px; } .hd p { margin: 1px 0 0; font-size: 13px; } .hd .qr { margin-left: auto; display: flex; align-items: center; gap: 9px; text-align: right; font-size: 11px; } .hd .qr img { width: 62px; height: 62px; background: #fff; padding: 4px; border-radius: 6px; }
        .cols { columns: 4 230px; column-gap: 9px; } .s { border: 1px solid #94a3b8; border-radius: 8px; margin: 0 0 8px; overflow: hidden; break-inside: avoid; } .s h2 { margin: 0; background: {{ $g->colour }}; color: {{ $on }}; font-size: 12.5px; text-transform: uppercase; padding: 4px 8px; } .s div { padding: 4px 8px; border-top: 1px solid #e2e8f0; break-inside: avoid; } .s h2 + div { border-top: 0; } .s b { display: block; } .s i { font-style: normal; white-space: nowrap; }
        .ft { text-align: center; color: #374151; margin-top: 6px; } .bar { text-align: center; margin-bottom: 12px; } .bar a, .bar button { display: inline-block; padding: 9px 18px; font-size: 14px; margin: 0 4px 6px; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111827; text-decoration: none; cursor: pointer; }
        @@media print { .no-print { display: none !important; } body { margin: 0; padding: 0; max-width: none; } .cols { columns: 4; } }
        @@media (max-width: 640px) { .hd { flex-wrap: wrap; } .hd .qr { margin-left: 0; text-align: left; } }
    </style>
</head>
<body>
<div class="bar no-print"><button type="button" onclick="window.print()">@lang('messages.print')</button><a href="?lang={{ $other }}">{{ $other === 'fr' ? 'Français' : 'English' }}</a><a href="{{ $url }}">@lang('sguide.back_page')</a></div>
<div class="hd">@if ($logo)<img class="l" src="{{ $logo }}" alt="">@endif<div><h1>{{ $g->name }}</h1>@if ($g->subtitle)<p>{{ $g->subtitle }}</p>@endif @if ($g->phone)<p>{{ __('sguide.questions') }} {{ $g->phone }}</p>@endif</div>
    <div class="qr"><span>@lang('sguide.scan')<br><b>{{ preg_replace('#^https?://#', '', $url) }}</b></span><img alt="" src="data:image/png;base64,{{ DNS2D::getBarcodePNG($url, 'QRCODE', 5, 5) }}"></div></div>
<div class="cols">@foreach ($services as $s)<div class="s" style="padding:0"><h2>{{ $s['name'] }}</h2>@foreach ($s['rows'] as $r)<div><b>{{ $r['place'] }}{{ $r['town'] && ! str_contains($r['place'], $r['town']) ? ', ' . $r['town'] : '' }}</b>@if ($r['doctor']){{ $r['doctor'] }}<br>@endif{{ collect($r['says'])->map(fn ($w) => trim($w['days'] . ' ' . $w['times']))->implode('; ') }}@if ($r['note'])<br>{{ $r['note'] }}@endif @if ($r['phone'])<br><i>&#9742; {{ $r['phone'] }}</i>@endif</div>@endforeach</div>@endforeach</div>
<p class="ft">@lang('sguide.confirm') {{ __('sguide.printed', ['date' => now()->format('d/m/Y')]) }}</p>
</body>
</html>
