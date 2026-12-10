{{--
    PosInnova: "Check stock" (App\Utils\StockCheckAssistant) and "Change a price" (App\Utils\PriceAssistant) inside the
    activity bubble, both on public/js/stock-price-assistant.js. Find a product; see its stock at each branch and in
    each batch and correct it with a reason / see each unit's price, cost and what is earned and type new prices;
    check, tick, save. Its look: layouts/partials/assistant_styles. Included by layouts/partials/activity_widget with
    $sp_stock / $sp_price saying which of the two this person may use; window.piCheckStock(), window.piChangePrice().
--}}
@php
    $sp_flows = array_filter([
        $sp_stock ? ['k' => 'pi_sc', 'lang' => 'pstk', 'icon' => 'fa-boxes', 'url' => 'products/quick-stock', 'var' => 'PI_SC'] : null,
        $sp_price ? ['k' => 'pi_cp', 'lang' => 'pprc', 'icon' => 'fa-tags', 'url' => 'products/quick-price', 'var' => 'PI_CP'] : null,
    ]);
@endphp
@foreach ($sp_flows as $sp)
    <button type="button" class="pi-pa-open" id="{{ $sp['k'] }}_open"><i class="fas {{ $sp['icon'] }}" aria-hidden="true"></i> {{ __($sp['lang'] . '.open') }} <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
    <div class="pi-pa-view" id="{{ $sp['k'] }}_view" hidden>
        <div class="pi-pa-top">
            <div class="pi-pa-bar">
                <button type="button" class="pi-pa-back0" id="{{ $sp['k'] }}_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __($sp['lang'] . '.back_activity') }}</button>
                <span class="pi-pa-stepname" id="{{ $sp['k'] }}_stepname"></span>
            </div>
            <div class="pi-pa-prog" id="{{ $sp['k'] }}_prog" aria-hidden="true"><i></i><i></i><i></i></div>
        </div>
        <div class="pi-pa-body" id="{{ $sp['k'] }}_body" aria-live="polite"></div>
        <div class="pi-pa-nav" id="{{ $sp['k'] }}_nav" hidden>
            <button type="button" class="pi-pa-btn" id="{{ $sp['k'] }}_prev">{{ __($sp['lang'] . '.back') }}</button>
            <button type="button" class="pi-pa-btn go" id="{{ $sp['k'] }}_next">{{ __($sp['lang'] . '.to_check') }}</button>
        </div>
    </div>
    <script>
        window.{{ $sp['var'] }} = {!! json_encode([
            'p' => $sp['k'],
            'url' => ['setup' => url($sp['url']), 'products' => url($sp['url'] . '/products'), 'check' => url($sp['url'] . '/check'), 'create' => url($sp['url'] . '/create')],
            'L' => trans($sp['lang']),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    </script>
@endforeach
@if ($sp_flows)
    <script src="{{ asset('js/stock-price-assistant.js?v=' . config('constants.asset_version') . '.' . @filemtime(public_path('js/stock-price-assistant.js'))) }}" defer></script>
@endif
