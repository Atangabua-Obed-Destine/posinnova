@extends('layouts.app')
@section('title', __('warehouse.title'))

{{-- PosInnova: the home page of a warehouse (App\Utils\Warehouse::home), made for the storekeeper's phone --}}
@section('content')
@include('shop_moves.styles')
<style>
.wh { max-width: 1100px; color: #101828; }
.wh h1 { font-size: 22px; font-weight: 700; margin: 0 0 12px; }
.wh h1 i { color: #0e7490; }
.wh-do { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
.wh-do > * { display: flex; align-items: center; gap: 11px; text-align: left; min-height: 64px; padding: 10px 13px; border-radius: 14px; border: 1px solid #d0d5dd; background: #fff; color: #101828 !important; font-weight: 700; font-size: 15px; line-height: 1.25; text-decoration: none !important; cursor: pointer; }
.wh-do > *:hover { background: #f9fafb; }
.wh-do > *:focus-visible { outline: 3px solid #a5f3fc; outline-offset: 1px; }
.wh-do i { font-size: 20px; color: #0e7490; width: 26px; text-align: center; flex: none; }
.wh-do small { display: block; font-weight: 400; font-size: 13px; color: #667085; }
.wh-do .pri { background: #0e7490; border-color: #0e7490; color: #fff !important; }
.wh-do .pri:hover { background: #155e75; }
.wh-do .pri i, .wh-do .pri small { color: #cffafe; }
.wh-k { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-top: 12px; }
.wh-k div { background: #fff; border: 1px solid #eaecf0; border-radius: 12px; padding: 10px 13px; font-size: 13px; color: #667085; }
.wh-k b { display: block; font-size: clamp(17px, 4.9vw, 21px); color: #101828; font-variant-numeric: tabular-nums; }
.wh-g { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(min(100%, 330px), 1fr)); align-items: start; }
.wh-c { background: #fff; border: 1px solid #eaecf0; border-radius: 14px; padding: 13px 15px; }
.wh-c h3 { font-size: 16px; font-weight: 700; margin: 0 0 4px; }
.wh-lead { font-size: 13.5px; color: #667085; margin: -4px 0 9px; }
.wh-l { list-style: none; margin: 0; padding: 0; }
.wh-l li { display: flex; gap: 10px; align-items: flex-start; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #f2f4f7; font-size: 15px; }
.wh-l li:last-child { border-bottom: 0; }
.wh-l small { display: block; font-size: 13px; color: #667085; }
.wh-l small.none { color: #b42318; font-weight: 600; }
.wh-l em { font-style: normal; font-weight: 700; white-space: nowrap; color: #155e75; background: #ecfeff; border-radius: 999px; padding: 2px 11px; font-size: 13.5px; }
.wh-c > .sm-btn { margin-top: 10px; width: 100%; text-decoration: none; }
.wh-late { color: #b42318; font-weight: 600; font-size: 13.5px; margin-top: 4px; }
.wh-ok { color: #475467; background: #fff; border: 1px dashed #d0d5dd; border-radius: 12px; padding: 13px 15px; }
.wh-ok i { color: #17b26a; }
.wh details > summary { cursor: pointer; font-weight: 600; color: #0e7490; padding: 9px 0; }
</style>
@php
    $u = auth()->user();
    $q = fn ($n) => \App\EdutrustPay\Trade\Doc::qty($n);
    $f = fn ($n) => preg_replace('/[.,]00(?=\D*$)/', '', (new \App\Utils\TransactionUtil())->num_f(round($n), true));
    $dir = $w['asked']->count();
    $told = collect($w['send'])->flatMap(fn ($s) => $s['rows'])->every(fn ($r) => $r['sold'] !== null);
@endphp
<section class="content wh sm" id="wh_home">
    @if (session('status.msg') && ! session('status.success'))
        <div class="sm-note amber" role="alert">{{ session('status.msg') }}</div>
    @endif
    <h1><i class="fas fa-warehouse"></i> @lang('warehouse.title')</h1>

    <div class="wh-do">
        @can('purchase.create')
            <button type="button" class="pri" data-pi-record-purchase=""><i class="fas fa-truck-loading"></i><span>@lang('warehouse.goods_in')<small>@lang('warehouse.goods_in_s')</small></span></button>
        @endcan
        @if ($w['shops'] && $u->can('stock_transfer.create'))
            <a href="{{ url('shop-moves?do=send') }}" class="pri" id="wh_send"><i class="fas fa-arrow-up"></i><span>@lang('warehouse.send')<small>@lang('warehouse.send_s')</small></span></a>
        @endif
        @can('product.view')
            <button type="button" data-pi-check-stock=""><i class="fas fa-search"></i><span>@lang('warehouse.stock')<small>@lang('warehouse.stock_s')</small></span></button>
        @endcan
        @can('inventory_count.view')
            <a href="{{ action([\App\Http\Controllers\InventoryCountController::class, 'index']) }}"><i class="fas fa-clipboard-check"></i><span>@lang('warehouse.count')<small>@lang('warehouse.count_s')</small></span></a>
        @endcan
    </div>

    <div class="wh-k">
        <div><b>{{ $dir }}</b>@lang('warehouse.k_asked')</div>
        <div><b>{{ $w['way']->count() }}</b>@lang('warehouse.k_road')</div>
        <div><b>{{ $w['articles'] }}</b>@lang('warehouse.k_articles')@if ($w['none']) · {{ __('warehouse.k_none', ['n' => $w['none']]) }}@endif</div>
        @if ($w['value'] !== null)
            <div><b>{{ $f($w['value']) }}</b>@lang('warehouse.k_value')@if ($w['road'] > 0) · {{ __('warehouse.k_road_value', ['amount' => $f($w['road'])]) }}@endif</div>
        @endif
    </div>

    @if (! $w['shops'])
        <div class="sm-note amber" style="margin-top:14px;" id="wh_none"><i class="fas fa-plug"></i> @lang('warehouse.no_shops')
            @if ($u->can('business_settings.access'))<a href="{{ url('diocesan-console') }}" style="font-weight:600;text-decoration:underline;">@lang('warehouse.connect')</a>@endif</div>
    @endif

    @foreach (['asked' => 'asked_t', 'in' => 'in_t'] as $k => $t)
        @if ($w[$k]->count())
            <h2 class="sm-h">@lang('warehouse.'.$t) <span class="sm-count">{{ $w[$k]->count() }}</span></h2>
            <div class="wh-g" data-part="{{ $k }}">
                @foreach ($w[$k] as $m)
                    <div class="wh-c" style="border-left:4px solid {{ $k === 'asked' ? '#dc6803' : '#0e7490' }};">
                        <h3>{{ __('warehouse.'.($k === 'in' ? 'in_from' : ($m->origin === 'owner' ? 'asked_owner' : 'asked_by')), ['shop' => $m->sister_name]) }}</h3>
                        <div>{{ $m->summary(6) }}</div>
                        @if ($m->note)<div class="sm-said">“{{ $m->note }}”</div>@endif
                        <a class="sm-btn {{ $k === 'asked' ? 'pri' : '' }}" href="{{ url('shop-moves?record='.$m->id) }}">{{ $k === 'asked' ? __('warehouse.open') : __('shopmoves.arrived') }}</a>
                    </div>
                @endforeach
            </div>
        @endif
    @endforeach

    @if ($w['shops'])
        <h2 class="sm-h">@lang('warehouse.need_t')</h2>
        <p class="wh-lead">@lang('warehouse.need_lead') @if ($w['send'] && ! $told) @lang('warehouse.no_sold') @endif</p>
        @if (! $w['send'])
            <div class="wh-ok"><i class="fas fa-check-circle"></i> @lang('warehouse.need_ok')</div>
        @endif
        <div class="wh-g" data-part="need">
            @foreach ($w['send'] as $ref => $s)
                <div class="wh-c" data-ref="{{ $ref }}">
                    <h3>{{ $s['shop'] }}</h3>
                    <ul class="wh-l">
                        @foreach (array_slice($s['rows'], 0, 6) as $r)
                            <li><span>{{ $r['item'] }}
                                <small class="{{ (float) $r['left'] <= 0 ? 'none' : '' }}">{{ $r['sold'] === null || (float) $r['left'] <= 0 ? __('warehouse.need_none') : __('warehouse.need_left', ['left' => $r['left'], 'sold' => $r['sold']]) }}@if ($r['way'] > 0) · {{ __('warehouse.need_way', ['n' => $q($r['way'])]) }}@endif @if ($r['n'] < $r['need']) · {{ __('warehouse.need_part', ['n' => $r['need']]) }}@endif</small></span>
                                <em>{{ __('warehouse.need_give', ['n' => $r['n']]) }}</em></li>
                        @endforeach
                    </ul>
                    @if (count($s['rows']) > 6)<small>{{ __('warehouse.more', ['n' => count($s['rows']) - 6]) }}</small>@endif
                    @can('stock_transfer.create')
                        <a class="sm-btn pri" href="{{ url('shop-moves?fill='.rawurlencode($ref)) }}">{{ __('warehouse.need_go', ['shop' => $s['shop']]) }}</a>
                    @endcan
                </div>
            @endforeach
        </div>
    @endif

    @if ($w['way']->count())
        <h2 class="sm-h">@lang('warehouse.way_t') <span class="sm-count">{{ $w['way']->count() }}</span></h2>
        <div class="wh-g" data-part="way">
            @foreach ($w['way'] as $m)
                <div class="wh-c">
                    <h3>{{ __('shopmoves.to_shop', ['shop' => $m->sister_name]) }}</h3>
                    <div>{{ $m->summary(5) }}</div>
                    <small style="color:#667085;">{{ __('warehouse.way_since', ['when' => optional($m->sent_at)->format('d/m H:i')]) }} · {{ __('shopmoves.note_word') }} <b>{{ $m->number() }}</b></small>
                    @if (\App\Utils\Warehouse::late($m))<div class="wh-late"><i class="fas fa-phone"></i> {{ __('warehouse.way_late', ['n' => $m->sent_at->diffInDays(now()), 'shop' => $m->sister_name]) }}</div>@endif
                    <a class="sm-btn" href="{{ url('shop-moves?record='.$m->id) }}">@lang('shopmoves.bub_open')</a>
                </div>
            @endforeach
        </div>
    @endif

    @if ($u->can('purchase.create') || $u->can('purchase.view'))
        <h2 class="sm-h">@lang('warehouse.buy_t') @if ($w['buy'])<span class="sm-count">{{ count($w['buy']) }}</span>@endif</h2>
        @if (! $w['buy'])
            <div class="wh-ok"><i class="fas fa-check-circle"></i> @lang('warehouse.buy_ok')</div>
        @else
            <p class="wh-lead">@lang('warehouse.buy_lead')</p>
            @php $li = function ($b) { return e($b['item']).'<small>'.e(implode(' · ', array_filter([__('warehouse.buy_have', ['have' => $b['have']]), $b['on_order'] ? __('warehouse.buy_order', ['n' => $b['on_order']]) : null, $b['sold'] ? __('warehouse.buy_sold', ['n' => $b['sold']]) : null]))).'</small>'; }; @endphp
            <div class="wh-c" data-part="buy">
                <ul class="wh-l">@foreach (array_slice($w['buy'], 0, 8) as $b)<li><span>{!! $li($b) !!}</span><em>{{ __('warehouse.buy_n', ['n' => $b['n']]) }}</em></li>@endforeach</ul>
                @if (count($w['buy']) > 8)
                    <details><summary>@lang('warehouse.buy_all') ({{ count($w['buy']) }})</summary>
                        <ul class="wh-l">@foreach (array_slice($w['buy'], 8) as $b)<li><span>{!! $li($b) !!}</span><em>{{ __('warehouse.buy_n', ['n' => $b['n']]) }}</em></li>@endforeach</ul></details>
                @endif
            </div>
        @endif
    @endif

    @if ($w['shops'])
        <h2 class="sm-h">@lang('warehouse.shops_t')</h2>
        <div class="sm-asof">@foreach ($w['shops'] as $s)<span>{{ \App\Http\Controllers\ShopMoveController::stockWords($s) }}</span>@endforeach</div>
    @endif
</section>
@endsection
