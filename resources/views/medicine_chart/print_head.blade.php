{{-- Paper: the head of the sheets. $title, $sub, $back, $land --}}
@php $logo = ! empty($business->logo) ? asset('uploads/business_logos/' . $business->logo) : null; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        @@page { size: A4 {{ ! empty($land) ? 'landscape' : 'portrait' }}; margin: 10mm; }
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111827; margin: 18px auto; max-width: {{ ! empty($land) ? '1080px' : '780px' }}; padding: 0 12px; line-height: 1.35; }
        .hd { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 8px; }
        .hd img { max-height: 48px; max-width: 150px; } .hd h1 { margin: 0; font-size: 17px; } .hd p { margin: 2px 0; color: #374151; }
        table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #6b7280; padding: 4px 6px; text-align: left; vertical-align: top; } th { background: #f3f4f6; font-size: 11px; }
        tr { break-inside: avoid; } thead { display: table-header-group; }
        .alg { border: 2px solid #b42318; color: #b42318; font-weight: bold; padding: 5px 8px; margin: 6px 0; } .c { text-align: center; } .mute { color: #4b5563; } .box { height: 26px; }
        .bar { text-align: center; margin-bottom: 12px; }
        .bar a, .bar button { display: inline-block; padding: 9px 18px; font-size: 14px; margin: 0 4px; cursor: pointer; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111827; text-decoration: none; }
        @@media print { .no-print { display: none !important; } body { margin: 0; padding: 0; max-width: none; } th, td { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="bar no-print"><button type="button" onclick="window.print()">@lang('medchart.paper_print')</button><a href="{{ $back }}">@lang('medchart.paper_back')</a></div>
    <div class="hd">@if ($logo)<img src="{{ $logo }}" alt="">@endif<div><h1>{{ $title }}</h1><p>{{ $business->name }} · {{ $sub }}</p></div></div>
