@extends('layouts.app')
@section('title', __('halls.menu_bookings'))

@section('content')
@include('halls.partials.styles')
@php
    $H = \App\Http\Controllers\HallController::class;
    $fmt = fn ($n) => \App\Utils\HotelSite::money(session('user.business_id'), $n);
@endphp
<section class="content ht" id="hl_list">
    <div class="ht-head"><div><h1>{{ __('halls.menu_bookings') }}</h1></div>
        <div class="ht-actions"><a class="ht-btn" href="{{ action([$H, 'index']) }}">{{ __('halls.menu_calendar') }}</a>@if ($book)<a class="ht-btn pri" href="{{ action([$H, 'create']) }}">{{ __('halls.menu_new') }}</a>@endif</div></div>
    <div class="ht-card">
        <form method="get" action="{{ action([$H, 'bookings']) }}" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px" role="search">
            <input name="q" class="ht-in" style="flex:1 1 220px;width:auto" value="{{ $q }}" placeholder="{{ __('halls.find_ph') }}" aria-label="{{ __('halls.find') }}"><button class="ht-btn" type="submit">{{ __('halls.find') }}</button></form>
        @if ($q !== '')<p class="ht-muted">{{ __('halls.found', ['q' => $q]) }}</p>
        @else<nav class="ht-tabs">@foreach (\App\Http\Controllers\HallController::LISTS as $t)<a class="{{ $tab === $t ? 'on' : '' }}" href="{{ action([$H, 'bookings'], ['tab' => $t]) }}">{{ __('halls.tab_' . $t) }}</a>@endforeach</nav>@endif
        @if ($page->isEmpty())<p class="ht-empty">{{ __('halls.none') }}</p>
        @else
        <div class="ht-scroll"><table class="ht-t hl-stack">
            <thead><tr><th>{{ __('halls.c_who') }}</th><th>{{ __('halls.c_hall') }}</th><th>{{ __('halls.c_when') }}</th><th>{{ __('halls.c_state') }}</th><th class="num">{{ __('halls.c_total') }}</th><th class="num">{{ __('halls.c_left') }}</th></tr></thead>
            <tbody>
                @foreach ($page as $b)
                @php $f = $money[$b->id]; @endphp
                <tr><td><a class="ht-link" href="{{ action([$H, 'show'], [$b->id]) }}">{{ $b->name() }}</a><br><span class="ht-muted ht-small">{{ $b->ref_no }} · {{ __('halls.ev_' . $b->event) }}{{ $b->title ? ' · ' . optional($b->contact)->name : '' }}</span></td>
                    <td data-l="{{ __('halls.c_hall') }}">{{ $b->hall->name }}</td><td data-l="{{ __('halls.c_when') }}">{{ \App\Utils\Halls::when($b) }}</td>
                    <td><span class="hl-st hl-st-{{ $b->status }}">{{ __('halls.st_' . $b->status) }}</span></td>
                    <td class="num" data-l="{{ __('halls.c_total') }}">{{ $fmt($f['total']) }}</td>
                    <td class="num" data-l="{{ __('halls.c_left') }}">@if ($b->status === 'cancelled'){{ $f['back'] > 0 ? __('halls.back_due', ['n' => $fmt($f['back'])]) : '-' }}@else{{ $f['left'] > 0 ? $fmt($f['left']) : __('halls.all_paid') }}@endif</td></tr>
                @endforeach
            </tbody></table></div>
        {{ $page->links() }}
        @endif
    </div>
</section>
@endsection
