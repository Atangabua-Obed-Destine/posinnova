{{-- PosInnova: every public page (landing, quotation request, quotation, sign-up). Own light stylesheet and script.
     @section('bare', '1'): a form to finish, so no menu and a one-line foot. --}}
@php
    $L = app()->getLocale() === 'fr' ? 'fr' : 'en';
    $v = config('constants.asset_version');
    $brand = config('app.name', 'I-NNOVA POS');
    $home = url('/').($L === 'fr' ? '?lang=fr' : '?lang=en');
    $signed = auth()->check();
    $lite = $lite ?? \App\Http\Controllers\PlanController::liteOffer();
    $sell = $lite && config('constants.allow_registration');
    $register = route('business.getRegister').'?lang='.$L;
    $ask = action([\App\Http\Controllers\PlanController::class, 'ask'], ['lang' => $L]);
    $at = ! empty($landing) ? '' : url('/').'?lang='.$L;
    $links = ['what' => __('site.nav_what'), 'kinds' => __('site.nav_kinds'), 'plans' => __('site.nav_plans'), 'faq' => __('site.nav_faq')];
    $seller = \App\Http\Controllers\PlanController::seller();
    $other = fn ($l) => request()->fullUrlWithQuery(['lang' => $l]);
@endphp
<!DOCTYPE html>
<html lang="{{ $L }}" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>document.documentElement.className = 'js';</script>
    <title>@yield('title') | {{ $brand }}</title>
    <meta name="description" content="@yield('desc', __('site.desc'))">
    @hasSection('private')<meta name="robots" content="noindex">@else
    <meta property="og:title" content="@yield('title')"><meta property="og:description" content="@yield('desc', __('site.desc'))"><meta property="og:type" content="website"><meta property="og:image" content="{{ asset('img/pwa-icon-512.png') }}">
    @endif
    <meta name="theme-color" content="#0b1a2e">
    <link rel="icon" href="{{ asset('img/pwa-icon-192.png') }}">
    <link rel="preload" href="{{ asset('css/mona/mona-sans.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/site.css') }}?v={{ $v }}">
    @yield('head')
</head>
<body>
    @include('layouts.partials.page_wait')
<a class="skip" href="#main">@lang('site.skip')</a>
@include('site.icons')
<header class="nav">
    <div class="nav__bar">
        <a class="brand" href="{{ $home }}"><img src="{{ asset('img/pwa-icon-192.png') }}" alt="" width="34" height="34"><span>{{ $brand }}</span></a>
        @if (! $__env->hasSection('bare'))
        <nav class="nav__links" aria-label="{{ $brand }}">@foreach ($links as $k => $t)<a href="{{ $at }}#{{ $k }}">{{ $t }}</a>@endforeach</nav>
        @endif
        <div class="nav__side">
            <div class="lang" role="group" aria-label="@lang('site.language')"><a href="{{ $other('en') }}" hreflang="en" @if ($L === 'en') aria-current="true" @endif>EN</a><a href="{{ $other('fr') }}" hreflang="fr" @if ($L === 'fr') aria-current="true" @endif>FR</a></div>
            <a class="in-wide" href="{{ $signed ? url('/home') : route('login').'?lang='.$L }}">@lang($signed ? 'site.open_app' : 'site.sign_in')</a>
            @if (! $__env->hasSection('bare'))
            @if (! $signed)<a class="btn btn--ink btn--s in-wide" href="{{ $sell ? $register : $ask }}">@lang($sell ? 'site.start' : 'site.cta_quote')</a>@endif
            <button type="button" class="menu-btn" id="menu-btn" aria-controls="drawer" aria-expanded="false" aria-label="@lang('site.menu')"><svg class="ic ham"><use href="#i-menu"/></svg><svg class="ic x"><use href="#i-x"/></svg></button>
            @endif
        </div>
    </div>
    @if (! $__env->hasSection('bare'))
    <div class="drawer" id="drawer">
        @foreach ($links as $k => $t)<a href="{{ $at }}#{{ $k }}">{{ $t }}</a>@endforeach
        <a href="{{ $signed ? url('/home') : route('login').'?lang='.$L }}">@lang($signed ? 'site.open_app' : 'site.sign_in')</a>
        @if (! $signed && $sell)<a class="btn btn--ink btn--wide" href="{{ $register }}">@lang('site.start')</a>@endif
        <a class="btn btn--soft btn--wide" href="{{ $ask }}">@lang('site.cta_quote')</a>
    </div>
    @endif
</header>
<main id="main">@yield('content')</main>
@if (! $__env->hasSection('bare'))
<footer class="plain foot">
    <div><h2>{{ $brand }}</h2><p>@lang('site.f_about')</p><p>{{ config('constants.innova_address') }}</p></div>
    <div><h2>@lang('site.f_pages')</h2><ul>@foreach ($links as $k => $t)<li><a href="{{ $at }}#{{ $k }}">{{ $t }}</a></li>@endforeach</ul></div>
    <div><h2>@lang('site.f_kinds')</h2><ul>@foreach (['shop', 'pharmacy', 'restaurant', 'clinic', 'hotel'] as $k)<li><a href="{{ $at }}#kinds">@lang('site.k_'.$k)</a></li>@endforeach</ul></div>
    <div><h2>@lang('site.f_contact')</h2><ul>
        <li><a href="https://wa.me/{{ $seller['whatsapp'] }}" rel="noopener">@lang('site.f_whatsapp')</a></li><li><a href="tel:{{ str_replace(' ', '', $seller['phone']) }}">{{ $seller['phone'] }}</a></li><li><a href="mailto:{{ $seller['email'] }}">{{ $seller['email'] }}</a></li></ul></div>
</footer>
@endif
<script src="{{ asset('js/site.js') }}?v={{ $v }}" defer></script>
@yield('scripts')
</body>
</html>
