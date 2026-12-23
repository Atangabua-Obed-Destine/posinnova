{{-- PosInnova: the order paper and deposit receipt (App\Http\Controllers\OrderDepositController@paper) --}}
@php
    $m = fn ($v) => $tu->num_f($v, true);
    $link = fn (array $over) => url()->current().'?'.http_build_query(array_merge(['paper' => $small ? 'small' : 'a4', 'lang' => $lang], $over));
    $loc = $order->location;
    $b = $order->business;
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@lang('shopkit.p_title') {{ $order->invoice_no }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #111; background: #fff; margin: 0; }
        .bar { position: sticky; top: 0; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 8px 10px; display: flex; flex-wrap: wrap; gap: 6px; justify-content: center; }
        .bar a, .bar button { padding: 8px 12px; border-radius: 8px; border: 1px solid #94a3b8; background: #fff; color: #0f172a; text-decoration: none; font-size: 14px; cursor: pointer; line-height: 1.2; }
        .bar .on { background: #0f766e; border-color: #0f766e; color: #fff; font-weight: 700; } .bar .go { background: #16a34a; border-color: #16a34a; color: #fff; font-weight: 700; }
        .paper { margin: 14px auto; box-sizing: border-box; } .a4 .paper { max-width: 190mm; padding: 6mm; font-size: 13.5px; } .small .paper { width: 72mm; padding: 2mm; font-size: 11.5px; }
        .head { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; } .head img { max-height: 70px; max-width: 60%; } .head h1 { margin: 4px 0 2px; font-size: 1.45em; } .head p { margin: 1px 0; color: #333; font-size: .92em; }
        h2 { text-align: center; font-size: 1.25em; text-transform: uppercase; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; } td, th { padding: 3px 2px; vertical-align: top; text-align: left; } .n { text-align: right; white-space: nowrap; }
        .meta td:first-child { color: #444; padding-right: 8px; width: 32%; }
        .items { margin-top: 8px; } .items th { border-bottom: 1px solid #111; font-size: .9em; } .items td { border-bottom: 1px dotted #bbb; } .x { color: #555; font-size: .88em; display: block; }
        .tot { margin-top: 8px; } .tot .big td { font-size: 1.2em; font-weight: 800; border-top: 2px solid #111; } .tot .due td { font-size: 1.3em; font-weight: 800; border-top: 2px solid #111; border-bottom: 2px solid #111; }
        .sign { display: flex; justify-content: space-between; gap: 20px; margin-top: 34px; } .sign div { flex: 1; border-top: 1px solid #111; padding-top: 3px; font-size: .9em; }
        .foot { text-align: center; margin-top: 14px; font-size: .92em; }
        @media print { .bar { display: none; } .paper { margin: 0 auto; padding: 0 !important; } }
        {{ $small ? '@page { margin: 2mm; }' : '@page { size: A4; margin: 12mm; }' }}
    </style>
</head>
<body class="{{ $small ? 'small' : 'a4' }}">
<div class="bar">
    <a href="{{ action([\App\Http\Controllers\SalesOrderController::class, 'index']) }}">&lsaquo; @lang('lang_v1.sales_order')</a>
    <button type="button" class="go" id="op_print" onclick="window.print()">&#128424; @lang('shopkit.p_print')</button>
    <a href="{{ $link(['paper' => 'small']) }}" class="{{ $small ? 'on' : '' }}" id="op_small">@lang('preceipt.paper_small')</a>
    <a href="{{ $link(['paper' => 'a4']) }}" class="{{ $small ? '' : 'on' }}" id="op_a4">@lang('preceipt.paper_a4')</a>
    <a href="{{ $link(['lang' => 'en']) }}" class="{{ $lang === 'en' ? 'on' : '' }}" lang="en">English</a>
    <a href="{{ $link(['lang' => 'fr']) }}" class="{{ $lang === 'fr' ? 'on' : '' }}" lang="fr">Français</a>
</div>
<div class="paper">
    <div class="head">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <h1>{{ $b->name }}</h1>
        @if ($loc && mb_strtolower($loc->name) !== mb_strtolower($b->name))<p>{{ $loc->name }}</p>@endif
        @if ($loc)<p>{{ implode(', ', array_filter([$loc->landmark, $loc->city])) }}</p>@endif
        @if ($loc && ($loc->mobile || $loc->alternate_number))<p>Tél. {{ implode(' / ', array_filter([$loc->mobile, $loc->alternate_number])) }}</p>@endif
        @if ($b->tax_number_1)<p>{{ $b->tax_label_1 ?: 'NIU' }}: {{ $b->tax_number_1 }}</p>@endif
    </div>
    <h2>@lang('shopkit.p_title')</h2>
    <table class="meta">
        <tr><td>@lang('shopkit.p_no')</td><td><b>{{ $order->invoice_no }}</b></td></tr>
        <tr><td>@lang('shopkit.p_date')</td><td>{{ @format_date($order->transaction_date) }}</td></tr>
        <tr><td>@lang('shopkit.p_customer')</td><td><b>{{ optional($order->contact)->is_default ? ($order->walk_in_customer_name ?: optional($order->contact)->name) : optional($order->contact)->name }}</b> {{ optional($order->contact)->mobile }}</td></tr>
        @if ($order->delivery_date)<tr><td>@lang('shopkit.p_delivery')</td><td><b>{{ @format_date($order->delivery_date) }}</b></td></tr>@endif
        @if ($order->shipping_address)<tr><td>@lang('shopkit.p_address')</td><td>{{ $order->shipping_address }}</td></tr>@endif
        <tr><td>@lang('shopkit.p_served')</td><td>{{ optional($order->sales_person)->user_full_name }}</td></tr>
    </table>
    <table class="items">
        <tr><th>@lang('shopkit.p_item')</th>@unless ($small)<th class="n">@lang('shopkit.p_qty')</th><th class="n">@lang('shopkit.p_price')</th>@endunless<th class="n">@lang('shopkit.p_total')</th></tr>
        @foreach ($rows as $r)
            <tr>
                <td>{{ $r['name'] }}@if ($r['note'])<span class="x">{{ $r['note'] }}</span>@endif @if ($small)<span class="x">{{ $r['qty'] }} × {{ $r['price'] }}</span>@endif</td>
                @unless ($small)<td class="n">{{ $r['qty'] }}</td><td class="n">{{ $r['price'] }}</td>@endunless
                <td class="n">{{ $r['total'] }}</td>
            </tr>
        @endforeach
    </table>
    <table class="tot">
        @if ((float) $order->shipping_charges > 0)<tr><td>@lang('shopkit.p_shipping')</td><td class="n">{{ $m($order->shipping_charges) }}</td></tr>@endif
        @if (abs($other) > 0.004)<tr><td>{{ $other < 0 ? __('shopkit.p_discount') : __('shopkit.p_tax') }}</td><td class="n">{{ $m($other) }}</td></tr>@endif
        <tr class="big"><td>@lang('shopkit.p_total')</td><td class="n">{{ $m($order->final_total) }}</td></tr>
        @foreach ($lines as $l)
            <tr><td>{{ $l['kind'] === 'refund' ? __('shopkit.dep_kind_refund') : __('shopkit.p_deposits') }} {{ @format_date($l['date']) }}<span class="x">{{ $l['method'] }}@if ($l['ref']) · {{ $l['ref'] }}@endif</span></td><td class="n">{{ $l['kind'] === 'refund' ? '−' : '' }}{{ $m($l['amount']) }}</td></tr>
        @endforeach
        <tr class="due"><td>@lang('shopkit.p_left')</td><td class="n" id="op_left">{{ $m($left) }}</td></tr>
    </table>
    <div class="sign"><div>@lang('shopkit.p_sign')</div><div>{{ $b->name }}</div></div>
    @if ($sum['given'] > 0)<div class="foot">@lang('shopkit.p_foot')</div>@endif
</div>
<script>if (/[?&]print=1(&|$)/.test(location.search)) { window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 200); }); }</script>
</body>
</html>
