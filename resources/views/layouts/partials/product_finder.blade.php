{{--
    PosInnova: "Find a product" in the activity bubble (App\Utils\ProductFinder, public/js/product-finder.js).
    Type a name (any words, any order), a barcode, a brand, a category or a price: the products found show as you
    type with their price, stock at each branch, nearest expiry; a tap opens the product's own window; "Actions" has
    the Products list's menu plus "Check stock" and "Change the price" (opened on that product). Look: assistant_styles.
    Included by layouts/partials/activity_widget for whoever may see products; window.piFindProduct().
--}}
<button type="button" class="pi-pa-open" id="pi_fp_open"><i class="fas fa-pills" aria-hidden="true"></i> {{ __('pfprod.open') }} <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
<div class="pi-pa-view" id="pi_fp_view" hidden>
    <div class="pi-pa-top">
        <div class="pi-pa-bar">
            <button type="button" class="pi-pa-back0" id="pi_fp_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('pfprod.back_activity') }}</button>
        </div>
    </div>
    <div class="pi-pa-body" id="pi_fp_body">
        <div class="pi-pa-card">
            <div class="pi-pa-f">
                <label for="pi_fp_q">{{ __('pfprod.search') }}</label>
                <input class="pi-pa-in" id="pi_fp_q" type="search" placeholder="{{ __('pfprod.search_ph') }}" autocomplete="off" enterkeyhint="search">
            </div>
        </div>
        <div class="pi-fi-head" id="pi_fp_head" aria-live="polite"></div>
        <div class="pi-fi-res" id="pi_fp_res"></div>
        <div class="pi-pa-why"><i class="fas fa-info-circle" aria-hidden="true"></i><div>{{ __('pfprod.tap') }}</div></div>
    </div>
</div>
<script>
    window.PI_FP = {!! json_encode([
        'url' => url('products/quick-find'),
        'L' => trans('pfprod'),
        'currency' => session('currency.symbol'),
        'opening_stock_js' => asset('js/opening_stock.js?v=' . config('constants.asset_version')),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>
<script src="{{ asset('js/product-finder.js?v=' . config('constants.asset_version') . '.' . @filemtime(public_path('js/product-finder.js'))) }}" defer></script>
