{{-- PosInnova: the receipt of a subscription paid by Mobile Money --}}
@php
    $sp = \App\Utils\SubscriptionPay::class;
    $d = [$sp, 'date'];
    $who = $seller['invoice_business_name'] ?: config('app.name');
    $medium = ['mobile money' => 'MTN MoMo', 'orange money' => 'Orange Money'][mb_strtolower((string) $p->medium)] ?? ($p->medium ?: 'Mobile Money');
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@lang('subpay.r_title') {{ $p->id }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #111; background: #fff; margin: 0; font-size: 15px; line-height: 1.45; }
        .bar { position: sticky; top: 0; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 8px 10px; display: flex; flex-wrap: wrap; gap: 6px; justify-content: center; }
        .bar a, .bar button { padding: 9px 13px; border-radius: 8px; border: 1px solid #94a3b8; background: #fff; color: #0f172a; text-decoration: none; font-size: 14px; cursor: pointer; line-height: 1.2; }
        .bar .on { background: #0f766e; border-color: #0f766e; color: #fff; font-weight: 700; } .bar .go { background: #0f766e; border-color: #0f766e; color: #fff; font-weight: 700; }
        .paper { max-width: 160mm; margin: 18px auto; padding: 0 14px; box-sizing: border-box; }
        .head { text-align: center; border-bottom: 2px solid #111; padding-bottom: 8px; } .head h1 { margin: 0 0 2px; font-size: 22px; } .head p { margin: 1px 0; color: #333; font-size: 13.5px; }
        h2 { text-align: center; font-size: 18px; margin: 14px 0; }
        table { width: 100%; border-collapse: collapse; } td { padding: 7px 0; border-bottom: 1px solid #ddd; vertical-align: top; } td:first-child { color: #444; padding-right: 12px; } td:last-child { text-align: right; font-weight: 600; word-break: break-word; }
        .tot td { font-size: 20px; font-weight: 800; color: #111 !important; border-top: 2px solid #111; border-bottom: 2px solid #111; }
        .foot { text-align: center; margin-top: 16px; } .test { text-align: center; color: #912018; font-weight: 700; border: 2px dashed #912018; padding: 6px; margin: 10px 0; }
        @media print { .bar { display: none; } .paper { margin: 0 auto; } }
        @page { margin: 12mm; }
    </style>
</head>
<body>
<div class="bar">
    <a href="{{ url('subscription') }}">&lsaquo; @lang('subpay.mine_title')</a>
    <button type="button" class="go" onclick="window.print()">&#128424; @lang('subpay.r_print')</button>
    <a href="?lang=en" class="{{ $lang === 'en' ? 'on' : '' }}" lang="en">English</a>
    <a href="?lang=fr" class="{{ $lang === 'fr' ? 'on' : '' }}" lang="fr">Français</a>
</div>
<div class="paper">
    <div class="head">
        <h1>{{ $who }}</h1>
        @php $place = implode(', ', array_filter([$seller['invoice_business_landmark'], $seller['invoice_business_city'], $seller['invoice_business_state'], $seller['invoice_business_country']])); @endphp
        @if ($place)<p>{{ $place }}</p>@endif
        @if ($seller['email'])<p>{{ $seller['email'] }}</p>@endif
    </div>
    <h2>@lang('subpay.r_title')</h2>
    @if ($p->environment === 'sandbox')<div class="test">@lang('subpay.r_test')</div>@endif
    <table>
        <tr><td>@lang('subpay.r_no')</td><td>SUB-{{ str_pad($p->id, 5, '0', STR_PAD_LEFT) }}</td></tr>
        <tr><td>@lang('subpay.r_date')</td><td>{{ optional($p->paid_at)->format($sp::dateFormat().' H:i') }}</td></tr>
        <tr><td>@lang('subpay.r_by')</td><td>{{ optional($p->business)->name }}</td></tr>
        <tr><td>@lang('subpay.r_for')</td><td>{{ optional($p->package)->name }}<br><span style="font-weight:400;">@lang('subpay.r_period', ['from' => $d(optional($p->subscription)->start_date), 'to' => $d(optional($p->subscription)->end_date)])</span></td></tr>
        <tr><td>@lang('subpay.sum_price')</td><td>{{ $sp::money($p->original_price) }}</td></tr>
        @if ($p->coupon_code)<tr><td>@lang('subpay.sum_coupon') {{ $p->coupon_code }}</td><td>&minus; {{ $sp::money($p->original_price - $p->price) }}</td></tr>@endif
        @if ($p->fee)<tr><td>@lang('subpay.sum_fee')</td><td>{{ $sp::money($p->fee) }}</td></tr>@endif
        <tr class="tot"><td>@lang('subpay.r_paid')</td><td>{{ $sp::money($p->received ?: $p->amount) }}</td></tr>
        <tr><td>@lang('subpay.r_way')</td><td>{{ $medium }}</td></tr>
        <tr><td>@lang('subpay.ref')</td><td>{{ $p->trans_id }}</td></tr>
    </table>
    <p class="foot">@lang('subpay.r_thanks')</p>
</div>
</body>
</html>
