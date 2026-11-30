{{-- PosInnova as an app (PWA): the manifest of this business (its name, colour, logo icon) and the phone tags.
     $pwa_slug / $pwa_color can be given (a business's sign-in page); else the signed-in user's business. --}}
@php
    if (! isset($pwa_slug)) {
        $pwa_slug = auth()->check() ? (session('business.slug') ?: \App\Business::where('id', session('user.business_id'))->value('slug')) : null;
    }
    if (! isset($pwa_color)) {
        $pwa_color = $pwa_slug ? \App\Utils\BusinessTypes::look(session('business.business_type') ?: 'other')['deep'] : '#0f172a';
    }
    $pwa_title = $pwa_title ?? (session('business.name') ?: config('app.name', 'I-NNOVA POS'));
@endphp
<link rel="manifest" href="{{ route('pwa.manifest') }}{{ $pwa_slug ? '?b=' . urlencode($pwa_slug) : '' }}">
<meta name="theme-color" content="{{ $pwa_color }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $pwa_title }}">
<link rel="apple-touch-icon" href="{{ $pwa_slug ? route('pwa.icon', [$pwa_slug, 180]) : asset('img/pwa-icon-192.png') }}">
