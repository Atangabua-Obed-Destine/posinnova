@extends('layouts.app')
@section('title', __('shopmoves.title'))

@section('content')
@include('shop_moves.styles')
@php
    $wh = \App\Utils\Warehouse::here();
    $cfg = [
        'url' => url('shop-moves'), 'sisters' => array_map(fn ($s) => ['ref' => $s['ref'], 'name' => $s['name'], 'ware' => ($s['role'] ?? '') === 'warehouse'], $sisters), 'places' => (object) $places, 'record' => $record, 'on' => $on, 'fill' => $fill, 'open' => $can['create'] ? $open : null,
        't' => collect(['updating', 'updated', 'no_net', 'compose_send', 'compose_ask', 'compose_send_any', 'compose_ask_any', 'here_n', 'there_n', 'no_product', 'nothing_chosen', 'do_send', 'do_ask', 'less', 'more', 'remove', 'from_place', 'to_place', 'compose_early', 'compose_early_any', 'do_early', 'here_only', 'match_new'])
            ->mapWithKeys(fn ($k) => [$k => __('shopmoves.'.$k)])->all() + ['wrong' => __('messages.something_went_wrong')],
    ];
@endphp
<section class="content sm" id="sm_page">
    <div class="sm-head">
        <div class="sm-ttl"><h1><i class="fas fa-truck"></i> {{ __($wh ? 'warehouse.menu' : 'shopmoves.title') }}</h1><p>{{ __($wh ? 'warehouse.moves_intro' : 'shopmoves.intro') }}</p></div>
        @if ($can['create'] && $sisters)
            <div class="sm-acts">
                <button type="button" class="sm-btn pri" id="sm_send"><i class="fas fa-arrow-up"></i> {{ __('shopmoves.send') }}</button>
                <button type="button" class="sm-btn" id="sm_ask"><i class="fas fa-hand-paper"></i> {{ __('shopmoves.ask') }}</button>
            </div>
        @endif
    </div>

    <div class="sm-msg" id="sm_msg" role="status" aria-live="polite" hidden></div>

    @if (! $sisters)
        <div class="sm-note amber" id="sm_none"><i class="fas fa-plug"></i> {{ __('shopmoves.none') }}</div>
    @endif
    @if ($on)
        <div class="sm-net" id="sm_net"><i class="fas fa-sync-alt fa-spin"></i> <span>{{ __('shopmoves.updating') }}</span></div>
        <div class="sm-asof" id="sm_asof">@foreach ($sisters as $s)<span>{{ \App\Http\Controllers\ShopMoveController::stockWords($s) }}</span>@endforeach</div>
    @endif

    <div id="sm_advice" hidden>
        <h2 class="sm-h"><i class="fas fa-lightbulb" style="color:#dc6803;"></i> {{ __('shopmoves.advice') }}</h2>
        <div class="sm-advs"></div>
    </div>

    <div id="sm_lists">@include('shop_moves.lists')</div>
    @if ($can['update'] && $sisters)
        <div class="sm-early"><span>{{ __('shopmoves.early_ask') }}</span><button type="button" class="sm-btn sm" id="sm_early"><i class="fas fa-receipt"></i> {{ __('shopmoves.early_do') }}</button></div>
    @endif
</section>

{{-- choosing goods to send or to ask for --}}
<div class="sm-veil" id="sm_sheet" hidden>
    <div class="sm-sheet" role="dialog" aria-modal="true" aria-labelledby="sm_sheet_t">
        <div class="sm-sheet-top"><h2 id="sm_sheet_t"></h2><button type="button" class="sm-x" id="sm_sheet_x" aria-label="{{ __('shopmoves.close') }}"><i class="fas fa-times"></i></button></div>
        <div class="sm-sheet-body">
            <div id="sm_shops_w"><div class="sm-lab">{{ __('shopmoves.which_shop') }}</div><div class="sm-chips" id="sm_shops"></div></div>
            <div id="sm_code_w" hidden><label class="sm-lab" for="sm_code">{{ __('shopmoves.code_label') }}</label>
                <input type="text" class="sm-in" id="sm_code" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="ABC-DEF"><p class="sm-tip">{{ __('shopmoves.code_help') }}</p></div>
            <div id="sm_place_w"><label class="sm-lab" for="sm_place" id="sm_place_l"></label>
                <select class="sm-in" id="sm_place">@if (count($places) > 1)<option value="">{{ __('shopmoves.choose_place') }}</option>@endif @foreach ($places as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
            <div class="sm-search"><i class="fas fa-search"></i><input type="search" class="sm-in" id="sm_q" autocomplete="off" aria-label="{{ __('shopmoves.search') }}" placeholder="{{ __('shopmoves.search') }}"></div>
            <div class="sm-found" id="sm_found"></div>
            <div class="sm-lab">{{ __('shopmoves.chosen') }}</div>
            <div id="sm_cart"></div>
            <label class="sm-lab" for="sm_note">{{ __('shopmoves.note') }}</label>
            <input type="text" class="sm-in" id="sm_note" maxlength="300" autocomplete="off" placeholder="{{ __('shopmoves.note_ph') }}">
        </div>
        <div class="sm-sheet-foot"><div class="sm-err" id="sm_sheet_e" role="alert" hidden></div><button type="button" class="sm-btn pri big" id="sm_go" disabled></button></div>
    </div>
</div>
<script type="application/json" id="sm_cfg">{!! json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('javascript')
<script src="{{ asset('js/pi-shopmoves.js') }}?v={{ @filemtime(public_path('js/pi-shopmoves.js')) }}"></script>
@endsection
