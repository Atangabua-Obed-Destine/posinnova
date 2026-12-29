{{-- PosInnova: the delivery note that goes with the truck, from one shop or warehouse to another (ShopMoveController::note). Never a price. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@lang('shopmoves.note_title') {{ $m->number() }}</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 14px; color: #1f2937; margin: 20px auto; max-width: 760px; padding: 0 14px; }
        .hd { display: flex; flex-wrap: wrap; gap: 10px 24px; align-items: center; justify-content: space-between; border-bottom: 2px solid #111827; padding-bottom: 10px; }
        .hd h1 { font-size: 21px; margin: 0; }
        .no { font-size: 27px; font-weight: 700; letter-spacing: 2px; border: 2px solid #111827; border-radius: 8px; padding: 4px 14px; white-space: nowrap; }
        .who { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 8px 24px; margin: 14px 0; }
        .who span { display: block; font-size: 12.5px; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #9ca3af; padding: 8px 9px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; font-size: 12.5px; }
        .n { text-align: right; font-weight: 700; width: 74px; }
        .got { width: 82px; }
        .sku { font-size: 12.5px; color: #4b5563; overflow-wrap: anywhere; }
        .sig { display: grid; grid-template-columns: 1fr 1fr; gap: 26px; margin-top: 26px; }
        .sig div { border-top: 1px solid #111827; padding-top: 5px; margin-top: 52px; font-size: 12.5px; }
        .foot { margin-top: 20px; font-size: 12.5px; color: #4b5563; }
        .btn { background: #0e7490; color: #fff; border: 0; border-radius: 10px; min-height: 44px; padding: 8px 20px; font-size: 15px; font-weight: 600; cursor: pointer; margin-bottom: 14px; }
        tr { page-break-inside: avoid; }
        @media print { .btn { display: none; } body { margin: 0; max-width: none; } }
    </style>
</head>
<body>
    <button type="button" class="btn" onclick="window.print()">@lang('shopmoves.note_open')</button>
    <div class="hd"><h1>@lang('shopmoves.note_title')</h1><div class="no">{{ $m->number() }}</div></div>
    <div class="who">
        <div><span>@lang('shopmoves.note_from')</span><b>{{ $from }}</b>@if ($place)<br>{{ implode(', ', array_filter([$place->name !== $from ? $place->name : null, $place->city, $place->mobile])) }}@endif</div>
        <div><span>@lang('shopmoves.note_to')</span><b>{{ $m->sister_name }}</b>@if (! empty($m->to_place['name']))<br>{{ $m->to_place['name'] }}@endif</div>
        <div><span>@lang('shopmoves.note_date')</span><b>{{ optional($m->sent_at)->format('d/m/Y H:i') }}</b></div>
        @if ($who)<div><span>@lang('shopmoves.note_by')</span><b>{{ $who }}</b></div>@endif
    </div>
    <table>
        <thead><tr><th class="n">@lang('shopmoves.note_qty')</th><th>@lang('shopmoves.note_item')</th><th class="got">@lang('shopmoves.note_got')</th></tr></thead>
        <tbody>
            @foreach ($m->lines as $l)
                <tr><td class="n">{{ \App\EdutrustPay\Trade\Doc::qty($l['qty']) }}</td><td>{{ $l['name'] }}<div class="sku">{{ $l['sku'] }}</div></td><td></td></tr>
            @endforeach
        </tbody>
    </table>
    @if ($m->note && $m->state === 'sent')<p>“{{ $m->note }}”</p>@endif
    <div class="sig"><div>@lang('shopmoves.note_driver')</div><div>@lang('shopmoves.note_receiver')</div></div>
    <p class="foot">@lang('shopmoves.note_foot')</p>
</body>
</html>
