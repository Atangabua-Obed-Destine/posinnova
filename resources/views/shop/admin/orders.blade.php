@extends('layouts.app')
@section('title', __('shop.orders_title'))

@section('content')
@include('shop.admin.partials.styles')
<section class="content sp" id="sp_orders">
    <div class="sp-head">
        <div><h1><i class="fas fa-shopping-basket" style="color:#0e7490;"></i> {{ __('shop.orders_title') }}</h1><p>{{ __('shop.orders_lead') }}</p></div>
        <div class="sp-acts">
            @foreach ($shops->where('is_active', true) as $sh)
                <a href="{{ $sh->link() }}" target="_blank" rel="noopener" class="sp-btn sm" id="sp_open_shop_{{ $sh->location_id }}"><i class="fas fa-external-link-alt"></i> {{ __('shop.open_shop') }}@if ($shops->count() > 1) · {{ optional($sh->location)->name }}@endif</a>
            @endforeach
            @if (\App\Utils\Shop::canSetUp())
                <a href="{{ url('online-shop/settings') }}" class="sp-btn sm" id="sp_settings_link"><i class="fas fa-cog"></i> {{ __('shop.settings_title') }}</a>
            @endif
        </div>
    </div>
    @if ($shops->where('is_active', true)->isEmpty())
        <div class="sp-note amber" id="sp_off_note">{{ __('shop.orders_off') }}
            @if (\App\Utils\Shop::canSetUp()) <a href="{{ url('online-shop/settings') }}">{{ __('shop.settings_title') }}</a>@endif
        </div>
    @endif
    <form class="sp-tabs" method="GET" action="{{ url('online-shop/orders') }}" role="search">
        @foreach (['new', 'preparing', 'ready', 'done', 'closed'] as $k)
            <a href="{{ url('online-shop/orders?tab='.$k) }}" class="sp-btn sm {{ $tab === $k ? 'pri' : '' }}" id="sp_tab_{{ $k }}">{{ __('shop.tab_'.$k) }}<span class="n {{ $k === 'new' && $counts[$k] ? 'hot' : '' }}">{{ $counts[$k] }}</span></a>
        @endforeach
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" class="form-control" style="max-width:240px;height:34px;margin-left:auto;" placeholder="{{ __('shop.search_orders') }}" aria-label="{{ __('shop.search_orders') }}" id="sp_search">
    </form>
    <div id="sp_list_wrap">
        @include('shop.admin.partials.order_list')
    </div>
</section>
@endsection

@section('javascript')
<script>
// the open lists refresh themselves (a new order also chimes in the activity bubble)
(function () {
    var tab = @json($tab);
    if (['new', 'preparing', 'ready'].indexOf(tab) === -1) { return; }
    setInterval(function () {
        if (document.hidden || document.activeElement && document.activeElement.id === 'sp_search') { return; }
        $.ajax({ url: location.href, headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: false }).done(function (h) { $('#sp_list_wrap').html(h); });
    }, 15000);
})();
</script>
@endsection
