{{--
    PosInnova online shop: the customer's own page for one order (/shop/{slug}/o/{token}). It asks every few
    seconds how the order stands and reloads when the shop answers. Pay by Mobile Money once accepted (when
    the shop takes it), or at the counter.
--}}
@php
    $lang = app()->getLocale();
    $logo = $business->logo ? asset('uploads/business_logos/'.$business->logo) : null;
    $initials = \App\Utils\PortalClinic::initials($business->name);
    $m = fn ($v) => \App\Utils\Shop::money($business->id, $v);
    $steps = ['new', 'accepted', 'ready', 'collected'];
    $at = array_search($o->status, $steps, true);
    $closed = in_array($o->status, ['declined', 'cancelled'], true);
    $accepted = $o->accepted_at !== null && ! ($o->status === 'declined');
    $shop_wa = $s->phone ? \App\Utils\ClinicWhatsApp::waNumber($s->business_id, $s->phone) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0e7490">
<meta name="robots" content="noindex, nofollow">
<title>{{ __('shop.t_title', ['n' => $o->number]) }} · {{ $business->name }}</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#101828;background:#f2f4f7;font-size:16px;line-height:1.45}
.wrap{max-width:620px;margin:0 auto;padding:0 12px 40px}
header{background:#0e7490;color:#fff;padding:12px 14px}
.brand{display:flex;align-items:center;gap:10px;max-width:620px;margin:0 auto}
.logo{width:40px;height:40px;border-radius:10px;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;color:#0e7490;font-weight:800;flex:none}
.logo img{width:100%;height:100%;object-fit:contain}
.brand b{font-size:17px}.brand small{display:block;opacity:.9;font-size:13px}
.lang{margin-left:auto;display:flex;gap:4px}
.lang a{color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,.5);border-radius:8px;padding:6px 9px;font-size:13px}
.lang a.on{background:#fff;color:#0e7490;font-weight:700}
.card{background:#fff;border-radius:14px;padding:16px;margin-top:12px}
.num{text-align:center}
.num .n{font-size:44px;font-weight:900;letter-spacing:1px;color:#0e7490;line-height:1.1}
.num .l{font-size:14px;color:#475467}
.msg{font-size:18px;font-weight:700;text-align:center;margin:10px 0 4px}
.sub{text-align:center;color:#475467;font-size:15px;margin:0}
.steps{display:flex;justify-content:space-between;margin:16px 0 4px;position:relative}
.steps:before{content:"";position:absolute;left:12%;right:12%;top:15px;height:3px;background:#e4e7ec}
.st{position:relative;flex:1;text-align:center;font-size:12px;color:#667085}
.st i{display:flex;width:32px;height:32px;margin:0 auto 4px;border-radius:50%;background:#e4e7ec;align-items:center;justify-content:center;font-style:normal;font-weight:800;color:#fff}
.st.done i{background:#067647}.st.now i{background:#0e7490;box-shadow:0 0 0 4px rgba(14,116,144,.2)}
.st.done,.st.now{color:#101828;font-weight:600}
.ready{background:#ecfdf3;border:2px solid #067647}
.closed{background:#fef3f2;border:1px solid #fecdca}
.paid{display:inline-block;background:#dcfae6;color:#067647;border-radius:999px;padding:3px 12px;font-weight:700;font-size:14px}
table{width:100%;border-collapse:collapse;font-size:15px}
td{padding:8px 0;border-bottom:1px solid #f2f4f7;vertical-align:top}
td.r{text-align:right;white-space:nowrap;padding-left:8px}
tr.none td{color:#98a2b3;text-decoration:line-through}
.less{display:block;font-size:13px;color:#93370d;text-decoration:none}
.tot td{font-weight:800;font-size:17px;border:0;padding-top:12px}
.btn{display:flex;align-items:center;justify-content:center;width:100%;min-height:54px;border:0;border-radius:14px;font-size:17px;font-weight:800;cursor:pointer;text-decoration:none;margin-top:10px}
.btn.pay{background:#f79009;color:#fff}
.btn.wa{background:#fff;color:#067647;border:2px solid #067647}
.btn.ghost{background:#fff;color:#b42318;border:1px solid #fda29b;font-weight:600;font-size:15px;min-height:46px}
.btn.back{background:#0e7490;color:#fff}
.note{background:#eff8ff;border-radius:10px;padding:10px 12px;margin-top:10px;font-size:15px}
.flash{background:#fffaeb;border:1px solid #fedf89;border-radius:10px;padding:10px 12px;margin-top:12px;font-weight:600}
.small{font-size:13px;color:#475467;text-align:center;margin-top:8px}
.check{text-align:center;color:#0e7490;font-weight:600;margin-top:10px}
</style>
</head>
<body>
    @include('layouts.partials.page_wait')
<header>
    <div class="brand">
        <div class="logo">@if ($logo)<img src="{{ $logo }}" alt="">@else{{ $initials }}@endif</div>
        <div><b>{{ $business->name }}</b><small>{{ optional($location)->name }}</small></div>
        <nav class="lang" aria-label="{{ __('shop.p_language') }}">
            <a href="?lang=fr" class="{{ $lang === 'fr' ? 'on' : '' }}" lang="fr">FR</a>
            <a href="?lang=en" class="{{ $lang === 'en' ? 'on' : '' }}" lang="en">EN</a>
        </nav>
    </div>
</header>
<main class="wrap">
    @if (session('shop_msg'))<div class="flash" role="status">{{ session('shop_msg') }}</div>@endif

    <section class="card num {{ $o->status === 'ready' ? 'ready' : '' }} {{ $closed ? 'closed' : '' }}" aria-live="polite">
        <div class="l">{{ __('shop.t_your_number') }}</div>
        <div class="n">#{{ $o->number }}</div>
        <p class="msg">{{ __('shop.t_msg_'.$o->status) }}</p>
        <p class="sub">
            @switch($o->status)
                @case('new') {{ __('shop.t_sub_new') }} @break
                @case('accepted') {{ $o->isPaid() ? __('shop.t_sub_accepted_paid') : ($st['can_pay'] || $st['paying'] ? __('shop.t_sub_accepted') : __('shop.t_sub_accepted_counter')) }} @break
                @case('ready') {{ __('shop.t_sub_ready') }}@if ($s->pickup_note) — {{ $s->pickup_note }}@endif @break
                @case('collected') {{ __('shop.t_sub_collected') }} @break
                @case('declined') {{ $o->decline_reason }} @break
                @case('cancelled') {{ $o->cancelled_by_customer ? __('shop.t_sub_cancelled_you') : $o->decline_reason }} @break
            @endswitch
        </p>
        @if (! $closed)
            <div class="steps" aria-hidden="true">
                @foreach ($steps as $i => $step)
                    <div class="st {{ $at !== false && $i < $at ? 'done' : '' }} {{ $at === $i ? ($step === 'collected' ? 'done' : 'now') : '' }}"><i>{{ $at !== false && ($i < $at || $step === 'collected' && $at === $i) ? '✓' : $i + 1 }}</i>{{ __('shop.t_step_'.$step) }}</div>
                @endforeach
            </div>
        @endif
        @if ($o->isPaid())<div style="margin-top:10px"><span class="paid">✓ {{ __('shop.t_paid', ['amount' => $m($o->paid_amount)]) }}</span></div>@endif
        @if ($o->pay_status === 'refund_due')<p class="sub" style="margin-top:8px">{{ __('shop.t_refund_due', ['amount' => $m($o->paid_amount)]) }}</p>@endif
        @if ($o->pay_status === 'refunded')<p class="sub" style="margin-top:8px">{{ __('shop.t_refunded') }}</p>@endif
        @if ($o->staff_note)<div class="note">💬 {{ $o->staff_note }}</div>@endif
    </section>

    @if ($st['can_pay'])
        <section class="card">
            <form method="POST" action="{{ url('shop/'.$s->slug.'/o/'.$o->token.'/pay') }}">
                @csrf
                <button type="submit" class="btn pay">📱 {{ __('shop.t_pay', ['amount' => $m($o->total)]) }}</button>
            </form>
            <p class="small">{{ __('shop.t_pay_hint') }}</p>
        </section>
    @elseif ($st['paying'] && ! $o->isPaid())
        <p class="check" id="checking">{{ __('shop.t_checking') }}</p>
    @endif

    <section class="card">
        <table>
            <caption style="text-align:left;font-weight:800;font-size:17px;padding-bottom:6px">{{ __('shop.t_your_order') }}</caption>
            @foreach ($lines as $l)
                @php $given = $l->qty_given; $none = $given !== null && (float) $given <= 0; $less = $given !== null && ! $none && (float) $given < (float) $l->qty; @endphp
                <tr class="{{ $none ? 'none' : '' }}">
                    <td>{{ rtrim(rtrim(number_format($l->qtyFinal() ?: $l->qty, 2, '.', ''), '0'), '.') }} × {{ $l->name }}@if ($l->unit) <small>({{ $l->unit }})</small>@endif
                        @if ($none)<span class="less">{{ __('shop.t_not_available') }}</span>@elseif ($less)<span class="less">{{ __('shop.t_only_given', ['n' => rtrim(rtrim(number_format($given, 2, '.', ''), '0'), '.'), 'asked' => rtrim(rtrim(number_format($l->qty, 2, '.', ''), '0'), '.')]) }}</span>@endif
                    </td>
                    <td class="r">{{ $m($none ? 0 : $l->total()) }}</td>
                </tr>
            @endforeach
            <tr class="tot"><td>{{ $accepted ? __('shop.p_total') : __('shop.t_total_asked') }}</td><td class="r">{{ $m($accepted ? $o->total : $o->items_total) }}</td></tr>
        </table>
        @if ($o->note)<p class="small" style="text-align:left">“{{ $o->note }}”</p>@endif
    </section>

    @if ($shop_wa)
        <a class="btn wa" href="https://wa.me/{{ $shop_wa }}?text={{ rawurlencode(__('shop.t_wa_shop', ['n' => $o->number])) }}" target="_blank" rel="noopener">💬 {{ __('shop.t_write_shop') }}</a>
    @endif
    <a class="btn back" href="{{ url('shop/'.$s->slug) }}">🛒 {{ $o->isOpen() ? __('shop.t_shop_more') : __('shop.t_order_again') }}</a>
    @if ($st['can_cancel'])
        <form method="POST" action="{{ url('shop/'.$s->slug.'/o/'.$o->token.'/cancel') }}" onsubmit="return confirm(@json(__('shop.t_cancel_confirm')))">
            @csrf
            <button type="submit" class="btn ghost">{{ __('shop.t_cancel') }}</button>
        </form>
    @endif
    <p class="small">{{ __('shop.t_keep_link') }}</p>
</main>
<script>
(function () {
    var V = @json($st['v']), URL_S = @json(url('shop/'.$s->slug.'/o/'.$o->token.'/status'));
    var open = @json($o->isOpen() || $o->pay_status === 'refund_due');
    if (!open) { return; }
    var wait = @json($st['paying'] ? 4000 : 8000);
    function ask() {
        if (document.hidden) { return setTimeout(ask, 3000); }
        var x = new XMLHttpRequest();
        x.open('GET', URL_S);
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.onload = function () {
            try { var r = JSON.parse(x.responseText); if (r.v && r.v !== V) { location.replace(location.pathname); return; } } catch (e) { /* try again */ }
            setTimeout(ask, wait);
        };
        x.onerror = function () { setTimeout(ask, wait * 2); };
        x.send();
    }
    setTimeout(ask, wait);
})();
</script>
</body>
</html>
