{{--
    PosInnova: "Find an invoice" in the activity bubble (App\Utils\DocumentFinder, public/js/invoice-finder.js).
    Type a number, a customer's name or phone: the sales (returns, purchases) found show as you type, newest first,
    the same number first; a tap opens the document's own window (the one the lists open). Its look: assistant_styles.
    Included by layouts/partials/activity_widget for whoever may see sales or purchases; window.piFindInvoice().
--}}
@php
    $fi_kinds = \App\Utils\DocumentFinder::kinds(auth()->user());
@endphp
<button type="button" class="pi-pa-open" id="pi_fi_open"><i class="fas fa-search" aria-hidden="true"></i> {{ __('pfind.open') }} <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
<div class="pi-pa-view" id="pi_fi_view" hidden>
    <div class="pi-pa-top">
        <div class="pi-pa-bar">
            <button type="button" class="pi-pa-back0" id="pi_fi_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('pfind.back_activity') }}</button>
        </div>
    </div>
    <div class="pi-pa-body" id="pi_fi_body">
        <div class="pi-pa-card">
            @if (count($fi_kinds) > 1)
                <div class="pi-pa-chips pi-fi-kinds" role="group">
                    @foreach ($fi_kinds as $k)
                        <button type="button" class="pi-pa-chip" data-fi-kind="{{ $k }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ __('pfind.k_' . $k) }}</button>
                    @endforeach
                </div>
            @endif
            <div class="pi-pa-f">
                <label for="pi_fi_q" id="pi_fi_lbl">{{ __('pfind.search') }}</label>
                <input class="pi-pa-in" id="pi_fi_q" type="search" placeholder="{{ __('pfind.search_ph') }}" autocomplete="off" enterkeyhint="search">
            </div>
        </div>
        <div class="pi-fi-head" id="pi_fi_head" aria-live="polite"></div>
        <div class="pi-fi-res" id="pi_fi_res"></div>
        <div class="pi-pa-why"><i class="fas fa-info-circle" aria-hidden="true"></i><div>{{ __('pfind.tap') }}</div></div>
    </div>
</div>
<script>
    window.PI_FI = {!! json_encode([
        'url' => url('sells/quick-find'),
        'kinds' => $fi_kinds,
        'L' => trans('pfind'),
        'currency' => session('currency.symbol'),
        'payment_js' => asset('js/payment.js?v=' . config('constants.asset_version')),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>
<script src="{{ asset('js/invoice-finder.js?v=' . config('constants.asset_version') . '.' . @filemtime(public_path('js/invoice-finder.js'))) }}" defer></script>
