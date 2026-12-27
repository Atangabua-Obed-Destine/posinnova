{{-- PosInnova: a hotel's website (App\Utils\HotelSite). Own light stylesheet and script, no framework.
     @section('bare', '1'): the page of one booking: no menu, a short foot. --}}
@php
    use App\Utils\HotelSite;
    $L = HotelSite::lang();
    $v = config('constants.asset_version');
    $home = rtrim($base, '/');
    $at = ! empty($landing) ? '' : $home;
    $bare = $__env->hasSection('bare');
    $hex = preg_match('/^#[0-9a-f]{6}$/i', (string) $s['accent']) ? $s['accent'] : '#c8901c';
    [$cr, $cg, $cb] = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    // dark letters on a light colour, white ones on a dark colour
    $on = (0.299 * $cr + 0.587 * $cg + 0.114 * $cb) > 150 ? '#17130b' : '#ffffff';
    $by = $on === '#ffffff' ? .85 : .52;
    $deep = sprintf('#%02x%02x%02x', (int) ($cr * $by), (int) ($cg * $by), (int) ($cb * $by));
    $tel = $phone ? preg_replace('/[^\d+]+/', '', $phone) : null;
    $wa_link = $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode(__('hsite.wa_text', ['name' => $b->name])) : null;
    $links = $links ?? [];
    $other = fn ($l) => request()->fullUrlWithQuery(['lang' => $l]);
    $public = HotelSite::url($b);
@endphp
<!DOCTYPE html>
<html lang="{{ $L }}" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>document.documentElement.className = 'js';</script>
    <title>@yield('title')</title>
    @if ($bare || ! $open)
    <meta name="robots" content="noindex">
    @else
    <meta name="description" content="@yield('desc')">
    <link rel="canonical" href="{{ $public }}">
    <meta property="og:title" content="@yield('title')"><meta property="og:description" content="@yield('desc')"><meta property="og:type" content="website"><meta property="og:url" content="{{ $public }}">
    @endif
    <meta name="theme-color" content="#ffffff">
    @if ($logo)
    <link rel="icon" href="{{ $logo }}">
    @endif
    <link rel="preload" href="{{ asset('css/mona/mona-sans.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/hotel-site.css') }}?v={{ $v }}">
    <style>:root { --accent: {{ $hex }}; --on-accent: {{ $on }}; --deep: {{ $deep }}; }</style>
    @yield('head')
</head>
<body>
@include('layouts.partials.page_wait')
<a class="skip" href="#main">@lang('hsite.skip')</a>
@include('site.icons')
@include('hotel_site.icons')
@if (! $open)
<div class="preview" role="status"><span>@lang('hsite.preview')</span> <a href="{{ url('hotel/setup?tab=website') }}">@lang('hsite.preview_go')</a></div>
@endif
<header class="nav">
    <div class="nav__bar">
        <a class="brand" href="{{ $home }}">@if ($logo)<img src="{{ $logo }}" alt="{{ $b->name }}">@else<span>{{ $b->name }}</span>@endif</a>
        @if (! $bare)
        <nav class="nav__links" aria-label="{{ $b->name }}">@foreach ($links as $k => $t)<a href="{{ $at }}#{{ $k }}">{{ $t }}</a>@endforeach</nav>
        @endif
        <div class="nav__side">
            <div class="lang" role="group" aria-label="@lang('hsite.language')"><a href="{{ $other('en') }}" hreflang="en" @if ($L === 'en') aria-current="true" @endif>EN</a><a href="{{ $other('fr') }}" hreflang="fr" @if ($L === 'fr') aria-current="true" @endif>FR</a></div>
            @if (! $bare)
            <a class="btn btn--main btn--s in-wide" href="#rooms">@lang('hsite.book')</a>
            <button type="button" class="menu-btn" id="menu-btn" aria-controls="drawer" aria-expanded="false" aria-label="@lang('hsite.menu')"><svg class="ic ham"><use href="#i-menu"/></svg><svg class="ic x"><use href="#i-x"/></svg></button>
            @endif
        </div>
    </div>
    @if (! $bare)
    <div class="drawer" id="drawer">
        @foreach ($links as $k => $t)<a href="{{ $at }}#{{ $k }}">{{ $t }}</a>@endforeach
        <a class="btn btn--main btn--wide" href="#rooms">@lang('hsite.book')</a>
        @if ($wa_link)<a class="btn btn--soft btn--wide" href="{{ $wa_link }}" rel="noopener">@lang('hsite.write')</a>@endif
    </div>
    @endif
</header>
<main id="main">@yield('content')</main>
<footer class="foot">
    <div class="wrap foot__in">
        <div><strong>{{ $b->name }}</strong>@if ($address)<p>{{ $address }}</p>@endif</div>
        @if (! $bare)<ul>@foreach ($links as $k => $t)<li><a href="{{ $at }}#{{ $k }}">{{ $t }}</a></li>@endforeach</ul>@endif
        <ul>
            @if ($tel)<li><a href="tel:{{ $tel }}">{{ $phone }}</a></li>@endif
            @if ($wa_link)<li><a href="{{ $wa_link }}" rel="noopener">WhatsApp</a></li>@endif
            @if ($email)<li><a href="mailto:{{ $email }}">{{ $email }}</a></li>@endif
            @if ($s['facebook'])<li><a href="{{ $s['facebook'] }}" rel="noopener">Facebook</a></li>@endif
            @if ($s['instagram'])<li><a href="{{ $s['instagram'] }}" rel="noopener">Instagram</a></li>@endif
        </ul>
        <ul class="foot__end"><li><a href="{{ url('b/' . $b->slug) }}">@lang('hsite.staff')</a></li><li><a href="{{ \App\Utils\BusinessHost::base() !== '' ? \App\Utils\BusinessHost::mainUrl('/') : url('/') }}" rel="noopener">{{ __('hsite.f_by', ['name' => config('app.name', 'I-NNOVA POS')]) }}</a></li></ul>
    </div>
</footer>
<script src="{{ asset('js/hotel-site.js') }}?v={{ $v }}" defer></script>
@yield('scripts')
</body>
</html>
