@extends('site.layout')
@section('title', __('site.title'))

{{-- PosInnova: the landing page. Prices, free days and limits come from the Business Lite plans on sale (PlanController::liteOffer). --}}
@section('content')
@php
    $L = app()->getLocale() === 'fr' ? 'fr' : 'en';
    $money = fn ($n) => \App\Utils\SubscriptionPay::money($n);
    $fr = fn ($n) => number_format($n, 0, '', $L === 'en' ? ',' : ' ').' FCFA';
    $sell = $lite && config('constants.allow_registration');
    $trial = $lite ? $lite['trial'] : 0;
    $reg = fn ($p = null) => route('business.getRegister').'?lang='.$L.($p ? '&package='.$p->id : '');
    $ask = fn ($t = null) => action([\App\Http\Controllers\PlanController::class, 'ask'], array_filter(['lang' => $L, 'type' => $t]));
    $words = explode(' ', __('site.h1'));
    $cta = $trial > 0 ? __('site.cta_start', ['n' => $trial]) : __('site.cta_start_0');
    $goods = [['rice', 'bag', '#fdf5e2', '#9a6b0c', 17500], ['oil', 'drop', '#fff0e6', '#c2410c', 6000], ['soap', 'box', '#eef2ff', '#4338ca', 500], ['milk', 'cart', '#e6f6f4', '#0f766e', 1200], ['sugar', 'bag', '#fdeef4', '#be185d', 900], ['water', 'drop', '#e8f3fe', '#1d4ed8', 2500]];
    $kinds = [['shop', 'store', '#7e22ce', 1], ['supermarket', 'cart', '#1d4ed8', 1], ['pharmacy', 'pill', '#15803d', 1], ['restaurant', 'fork', '#c2410c', 1], ['furniture', 'sofa', '#854d0e', 1], ['clinic', 'heart', '#0f766e', 0], ['hotel', 'bed', '#1e3a8a', 0]];
    $days = explode('|', __('site.d4_days')); $h = [46, 52, 38, 60, 74, 100, 66];
@endphp

<section class="hero row" data-in>
    <div class="frame">
        <h1 class="h1 words" data-in aria-label="{{ __('site.h1') }}">@foreach ($words as $i => $w)<span style="--w:{{ $i }}" aria-hidden="true">{{ $w }}</span> @endforeach</h1>
        <p class="lead">@lang('site.lead')</p>
        <div class="btns">
            @if ($sell)<a class="btn btn--main" href="{{ $reg() }}">{{ $cta }}</a>@endif
            <a class="btn {{ $sell ? 'btn--soft' : 'btn--main' }}" href="{{ $ask() }}">@lang('site.cta_quote')</a>
        </div>
        @if ($sell && $lite['month'])<p class="small">@lang('site.hero_small', ['price' => $money($lite['month']->price)])</p>@endif
        <div class="printer" aria-hidden="true"><div class="slip">
            <div><b>@lang('site.demo_shop')</b></div>
            <div><span>@lang('site.slip_1')</span><span>17 500</span></div><div><span>@lang('site.slip_2')</span><span>6 000</span></div>
            <div class="tot"><span>@lang('site.slip_total')</span><span>23 500</span></div><div class="ok">@lang('site.slip_paid')</div>
        </div></div>
    </div>
    <div class="stripe" data-in aria-hidden="true">@foreach (['#0b1a2e', '#e8b54a', '#0f766e', '#2563eb', '#c2410c', '#7e22ce'] as $i => $c)<i style="--s:{{ $c }};--n:{{ $i }}"></i>@endforeach</div>
</section>

{{-- the day of a shop, playing by itself --}}
<section class="paper row" id="what" data-demo aria-label="@lang('site.demo')">
    <div class="stage">
        <div class="win" aria-hidden="true">
            <div class="win__top"><svg class="ic" style="color:var(--gold-2)"><use href="#i-store"/></svg> @lang('site.demo_shop') <span>@lang('site.demo_win')</span></div>
            <div class="panes">
                <div class="pane"><div class="till">
                    <div class="goods">
                        @foreach ($goods as $i => [$g, $ic, $bg, $fg, $p])
                            <div class="good" @if ($i === 0) data-at="700" data-to="1100" @elseif ($i === 1) data-at="1900" data-to="2300" @elseif ($i === 3) data-at="3000" data-to="3400" @endif><div class="pic" style="--bg:{{ $bg }};--fg:{{ $fg }}"><svg class="ic"><use href="#i-{{ $ic }}"/></svg></div><b>@lang('site.g_'.$g)</b><small>{{ $fr($p) }}</small></div>
                        @endforeach
                    </div>
                    <div class="cart"><h3>@lang('site.d1_cart')</h3>
                        <ul><li class="appear" data-at="900"><span>1 × @lang('site.g_rice')</span><b>{{ $fr(17500) }}</b></li><li class="appear" data-at="2100"><span>1 × @lang('site.g_oil')</span><b>{{ $fr(6000) }}</b></li><li class="appear" data-at="3200"><span>1 × @lang('site.g_milk')</span><b>{{ $fr(1200) }}</b></li></ul>
                        <div class="sum"><span>@lang('site.d1_total')</span><span data-sum="0:0|900:17500|2100:23500|3200:24700">{{ $fr(24700) }}</span></div>
                        <div class="payrow"><span>@lang('site.d1_cash')</span><span data-at="4300">@lang('site.d1_momo')</span><span>@lang('site.d1_credit')</span></div>
                        <div class="done appear" data-at="5200">@lang('site.d1_done')</div>
                    </div>
                </div></div>
                <div class="pane"><h3>@lang('site.d2_t')</h3><div class="list">
                    @foreach ([['rice', 6, 5, 'r', 'low', 600], ['oil', 24, 9, 'g', 'ok', 1100], ['milk', 58, 14, 'g', 'ok', 1600], ['soap', 9, 31, 'o', 'low', 2100]] as [$g, $left, $sold, $t, $w, $ms])
                        <div class="appear" data-at="{{ $ms }}"><span><b>@lang('site.g_'.$g)</b><small>@lang('site.d2_sold', ['n' => $sold])</small></span><span style="text-align:right"><b>@lang('site.d2_left', ['n' => $left])</b><br><span class="tag {{ $t }}">@lang('site.d2_'.$w)</span></span></div>
                    @endforeach</div>
                    <p class="note warn appear" data-at="3200" style="margin-top:14px;font-size:15px">@lang('site.d2_tip')</p>
                </div>
                <div class="pane"><h3>@lang('site.d3_t')</h3><div class="list">
                    @foreach ([['M. Tabe', __('site.d3_part'), 45000, 34, 'r', 600], ['Mme Ngo', '', 12000, 9, 'o', 1100], ['Hôtel Azur', '', 88500, 3, 'g', 1600]] as [$who, $s, $n, $d, $t, $ms])
                        <div class="appear" data-at="{{ $ms }}"><span><b>{{ $who }}</b>@if ($s)<small>{{ $s }}</small>@endif</span><span style="text-align:right"><b>{{ $fr($n) }}</b><br><span class="tag {{ $t }}">@lang('site.d3_days', ['n' => $d])</span></span></div>
                    @endforeach</div>
                    <div class="bubble appear" data-at="3000">@lang('site.d3_msg')</div><p class="small appear" data-at="3900" style="text-align:right;margin-top:5px">✓✓ @lang('site.d3_send')</p>
                </div>
                <div class="pane"><h3>@lang('site.d4_t')</h3>
                    <div class="stats"><div>@lang('site.d4_sales')<b data-sum="0:0|500:96000|900:214000|1300:318500">{{ $fr(318500) }}</b></div><div>@lang('site.d4_profit')<b data-sum="0:0|700:21000|1100:47000|1500:71200" style="color:var(--green)">{{ $fr(71200) }}</b></div><div>@lang('site.d4_owed')<b data-sum="0:0|900:60000|1300:102000|1700:145500">{{ $fr(145500) }}</b></div></div>
                    <div class="bars">@foreach ($days as $i => $d)<div @class(['top' => $h[$i] === 100])><i style="--h:{{ $h[$i] * .82 }}%" data-at="{{ 1500 + $i * 160 }}"></i>{{ $d }}</div>@endforeach</div>
                </div>
            </div>
        </div>
        <div class="steps">
            <div class="steps__scroll">@foreach (['d1' => 7200, 'd2' => 6000, 'd3' => 6500, 'd4' => 5500] as $k => $ms)<button type="button" class="pill" data-ms="{{ $ms }}"><i></i><span>@lang('site.'.$k)</span></button>@endforeach</div>
            <button type="button" class="play" aria-pressed="false" aria-label="@lang('site.pause')" data-pause="@lang('site.pause')" data-play="@lang('site.play')"><svg class="i-pause"><use href="#i-pause"/></svg><svg class="i-play"><use href="#i-play"/></svg></button>
        </div>
    </div>
</section>

<div class="row ticker">
    <div class="ticker__in">@php $ti = ['phone', 'barcode', 'calendar', 'user', 'chat', 'truck', 'wallet', 'chart', 'box', 'back', 'lock', 'globe']; @endphp
        @for ($k = 0; $k < 2; $k++)<ul @if ($k) aria-hidden="true" @endif>@foreach (explode('|', __('site.ticks')) as $i => $t)<li><svg class="ic"><use href="#i-{{ $ti[$i] ?? 'check' }}"/></svg>{{ $t }}</li>@endforeach</ul>@endfor
    </div>
    <button type="button" class="play" aria-pressed="false" aria-label="@lang('site.pause')" data-pause="@lang('site.pause')" data-play="@lang('site.play')"><svg class="i-pause"><use href="#i-pause"/></svg><svg class="i-play"><use href="#i-play"/></svg></button>
</div>

<section id="kinds">
    <div class="row"><div class="frame head"><h2 class="h2 rise" data-in>@lang('site.kinds_h')</h2><p class="lead">@lang('site.kinds_s')</p></div></div>
    <div class="row"><div class="frame kinds">
        <div class="kinds__tabs" role="tablist" aria-label="@lang('site.kinds_h')">
            @foreach ($kinds as $i => [$k, $ic, $c, $alone])<button type="button" role="tab" id="tab-{{ $k }}" aria-controls="kind-{{ $k }}" aria-selected="{{ $i ? 'false' : 'true' }}" tabindex="{{ $i ? -1 : 0 }}" style="--k:{{ $c }}"><svg class="ic"><use href="#i-{{ $ic }}"/></svg>@lang('site.k_'.$k)</button>@endforeach
        </div>
        <div>@foreach ($kinds as $i => [$k, $ic, $c, $alone])
            <div class="kind" role="tabpanel" id="kind-{{ $k }}" aria-labelledby="tab-{{ $k }}" style="--k:{{ $c }}" @if ($i) hidden @endif>
                <span class="tag {{ $alone ? 't' : 'n' }}">{{ $alone ? 'Business Lite' : 'Business Plus' }}</span>
                <h3 class="h3">@lang('site.k_'.$k.'_t')</h3>
                <ul>@foreach ([1, 2, 3] as $n)<li><svg class="ic"><use href="#i-check"/></svg>@lang('site.k_'.$k.'_'.$n)</li>@endforeach</ul>
                @if ($alone && $sell)<a class="btn btn--main" href="{{ $reg() }}">@lang('site.in_lite')</a>@else<a class="btn btn--ink" href="{{ $ask($k) }}">@lang('site.in_plus')</a>@endif
            </div>
        @endforeach</div>
    </div></div>
</section>

<section>
    <div class="row"><div class="frame head"><h2 class="h2 rise" data-in>@lang('site.here_h')</h2></div></div>
    <div class="row"><div class="frame cells">@foreach (['phone', 'wallet', 'chat', 'eye', 'lock', 'globe'] as $i => $ic)
        <div class="cell rise" data-in style="--wait:{{ ($i % 3) * .08 }}s"><svg class="ic"><use href="#i-{{ $ic }}"/></svg><h3 class="h3">@lang('site.c'.($i + 1).'_t')</h3><p>@lang('site.c'.($i + 1).'_s')</p></div>
    @endforeach</div></div>
</section>

<section id="plans" class="row paper"><div class="frame">
    <div class="head"><h2 class="h2 rise" data-in>@lang('site.plans_h')</h2><p class="lead">@lang('site.plans_s')</p></div>
    <div class="plans">
        @if ($lite)
            @php $both = $lite['month'] && $lite['year']; $first = $lite['month'] ? 'month' : 'year'; @endphp
            <div class="plan plan--lite" id="lite">
                <h3>Business Lite</h3><p class="who">@lang('site.lite_who')</p>
                @if ($both)<div class="toggle" role="group" aria-label="Business Lite"><button type="button" data-show="month" aria-pressed="true">@lang('site.by_month')</button><button type="button" data-show="year" aria-pressed="false">@lang('site.by_year')</button></div>@endif
                @foreach (['month', 'year'] as $per)@if ($lite[$per])
                    <div data-per="{{ $per }}" @if ($per !== $first) hidden @endif><div class="price">{{ $money($lite[$per]->price) }} <small>@lang('site.per_'.$per)</small></div>
                        <p class="small">{{ $per === 'year' && $lite['saving'] > 0 ? __('site.save', ['amount' => $money($lite['saving'])]) : ($trial > 0 ? __('site.trial', ['n' => $trial]) : '') }}&nbsp;</p></div>
                @endif @endforeach
                <ul>
                    @foreach (array_filter([trans_choice('site.li_branch', $lite['branches'], ['n' => $lite['branches']]), trans_choice('site.li_users', $lite['users'], ['n' => $lite['users']]), ! $lite['products'] && ! $lite['invoices'] ? __('site.li_unlimited') : null, __('site.li_sell'), __('site.li_debts'), __('site.li_reports'), __('site.li_ai'), __('site.li_phone')]) as $t)<li><svg class="ic"><use href="#i-check"/></svg>{{ $t }}</li>@endforeach
                </ul>
                @foreach (['month', 'year'] as $per)@if ($lite[$per])<a data-per="{{ $per }}" @if ($per !== $first) hidden @endif class="btn btn--main btn--wide" href="{{ $reg($lite[$per]) }}">{{ $trial > 0 ? $cta : __('site.lite_btn') }}</a>@endif @endforeach
                <p class="small" style="margin-top:12px;text-align:center">@lang('site.lite_note')</p>
            </div>
        @endif
        <div class="plan plan--plus" id="plus" @if (! $lite) style="grid-column:1/-1" @endif>
            <h3>Business Plus</h3><p class="who">@lang('site.plus_who')</p>
            <div class="price">@lang('site.plus_price')</div><p class="small">@lang('site.plus_note')</p>
            <ul>@foreach (['pl_all', 'pl_branches', 'pl_big', 'pl_books', 'pl_shop', 'pl_setup'] as $k)<li><svg class="ic"><use href="#i-check"/></svg>@lang('site.'.$k)</li>@endforeach</ul>
            <a class="btn btn--wide" href="{{ $ask() }}">@lang('site.cta_quote')</a>
        </div>
    </div>
</div></section>

<section class="row"><div class="frame">
    <div class="head" style="padding-bottom:26px"><h2 class="h2 rise" data-in>@lang('site.way_h')</h2></div>
    <ol class="way" style="border-top:1px solid var(--line)">@foreach ([1, 2, 3, 4] as $n)<li><h3 class="h3">@lang('site.w'.$n.'_t')</h3><p>@lang('site.w'.$n.'_s')</p></li>@endforeach</ol>
</div></section>

<section id="faq" class="row"><div class="frame">
    <div class="head" style="padding-bottom:26px"><h2 class="h2 rise" data-in>@lang('site.faq_h')</h2></div>
    <div class="faq" style="border-top:1px solid var(--line)">@foreach ([1, 2, 3, 4, 5, 6] as $n)
        @continue(in_array($n, [1, 6], true) && ! $sell)
        <details @if ($n === 1) open @endif><summary>@lang('site.q'.$n)<svg class="ic"><use href="#i-plus"/></svg></summary><p>@lang('site.a'.$n)</p></details>
    @endforeach</div>
</div></section>

<section class="last">
    <h2 class="h2">@lang($sell ? 'site.last_h' : 'site.last_h_off')</h2><p class="lead">@lang($sell ? 'site.last_s' : 'site.last_s_off')</p>
    <div class="btns">@if ($sell)<a class="btn btn--main" href="{{ $reg() }}">{{ $cta }}</a>@endif<a class="btn {{ $sell ? 'btn--soft' : 'btn--main' }}" href="{{ $ask() }}">@lang('site.cta_quote')</a></div>
</section>
@endsection
