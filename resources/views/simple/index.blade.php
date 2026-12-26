{{-- PosInnova: the shop on a telephone (App\Utils\PhoneShop). One light page: nothing of the full version is loaded.
     The words and the first figures travel with it ($boot); public/js/simple.js draws the screens. --}}
<!DOCTYPE html>
<html lang="{{ $boot['lang'] }}">
<head>
    <meta charset="utf-8">
    <title>{{ $boot['shop'] ?: __('simple.title') }}</title>
    <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
    <meta name="robots" content="noindex">
    @include('layouts.partials.pwa_head', ['pwa_color' => '#0b1a2e'])
    <link rel="preload" href="{{ asset('css/mona/mona-sans.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/simple.css') }}?v={{ $asset_v }}">
</head>
<body>
    @include('layouts.partials.page_wait')
    <div class="app">
        <header>
            <div><h1>{{ $boot['shop'] }}</h1><p id="day"></p></div>
            <button type="button" id="lang" lang="{{ $boot['lang'] === 'fr' ? 'en' : 'fr' }}" aria-label="{{ __('simple.language') }}">{{ $boot['lang'] === 'fr' ? 'EN' : 'FR' }}</button>
        </header>
        <main id="main"><noscript><p class="empty"><a href="{{ url('/simple/full') }}">{{ __('simple.all') }}</a></p></noscript></main>
        <nav id="nav"></nav>
        <div id="over"></div>
        <div id="toast" class="toast" role="status"></div>
    </div>
    <span id="can_install" data-pi-install hidden style="display:none"></span>
    <script>window.PI = @json($boot);</script>
    <script src="{{ asset('js/simple.js') }}?v={{ $asset_v }}"></script>
    @include('layouts.partials.pwa_install')
</body>
</html>
