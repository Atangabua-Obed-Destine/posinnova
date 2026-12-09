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
<style>
    .pi-fi-kinds { gap: 6px; }
    .pi-fi-kinds .pi-pa-chip { min-height: 36px; padding: 4px 12px; font-size: 13px; }
    .pi-fi-head { font-size: 12px; font-weight: 700; color: #475467; text-transform: uppercase; letter-spacing: .03em; margin: 2px 2px -4px; }
    .pi-fi-res { display: flex; flex-direction: column; gap: 6px; }
    .pi-fi-row { display: flex; align-items: center; gap: 10px; width: 100%; text-align: left; background: #fff; border: 1px solid #e4e7ec; border-radius: 12px;
        padding: 10px 12px; cursor: pointer; color: #101828; min-height: 56px; }
    .pi-fi-row:hover, .pi-fi-row:focus { border-color: #0f766e; background: #f0fdfa; outline: none; }
    .pi-fi-main { flex: 1; min-width: 0; }
    .pi-fi-top { display: flex; align-items: baseline; gap: 6px; flex-wrap: wrap; }
    .pi-fi-no { font-weight: 800; font-size: 14.5px; }
    .pi-fi-who { font-size: 13px; color: #344054; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pi-fi-sub { font-size: 12px; color: #667085; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pi-fi-side { text-align: right; flex: none; }
    .pi-fi-amt { font-weight: 800; font-size: 13.5px; white-space: nowrap; }
    .pi-fi-tag { display: inline-block; font-size: 11px; font-weight: 700; border-radius: 999px; padding: 1px 8px; margin-top: 3px; white-space: nowrap; }
    .pi-fi-tag.paid { background: #ecfdf3; color: #067647; }
    .pi-fi-tag.due { background: #fef3f2; color: #b42318; }
    .pi-fi-tag.part { background: #fffaeb; color: #b54708; }
    .pi-fi-tag.st { background: #f2f4f7; color: #344054; }
    .pi-fi-none { font-size: 13px; color: #475467; padding: 6px 2px; }
    .pi-fi-why { font-size: 12px; color: #344054; background: #fffbeb; border-radius: 6px; padding: 2px 6px; margin-top: 3px; white-space: normal; line-height: 1.35; }
    .pi-fi-why i { color: #b54708; }
    .pi-fi-amt.hit { background: #fef08a; border-radius: 4px; padding: 0 4px; }
    .pi-fi-item { background: #fff; border: 1px solid #e4e7ec; border-radius: 12px; }
    .pi-fi-item:focus-within, .pi-fi-item:hover { border-color: #0f766e; }
    .pi-fi-line { display: flex; align-items: stretch; }
    .pi-fi-item .pi-fi-row { border: 0; border-radius: 12px 0 0 12px; flex: 1; min-width: 0; background: transparent; }
    .pi-fi-item .pi-fi-row:hover, .pi-fi-item .pi-fi-row:focus { background: #f0fdfa; }
    .pi-fi-actbtn { flex: none; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; width: 62px; border: 0;
        border-left: 1px solid #e4e7ec; background: #f9fafb; color: #0f766e; font-size: 11px; font-weight: 700; border-radius: 0 12px 12px 0; cursor: pointer; }
    .pi-fi-actbtn[aria-expanded="true"] { background: #0f766e; color: #fff; }
    .pi-fi-acts { list-style: none; margin: 0; padding: 4px 0; border-top: 1px solid #e4e7ec; }
    .pi-fi-acts li a { display: flex; align-items: center; gap: 10px; padding: 10px 14px; min-height: 42px; color: #101828 !important; font-size: 13.5px; text-decoration: none !important; }
    .pi-fi-acts li a:hover, .pi-fi-acts li a:focus { background: #f0fdfa; }
    .pi-fi-acts li a i { width: 18px; text-align: center; color: #475467; }
    .pi-fi-acts li.divider { height: 1px; margin: 4px 0; background: #e4e7ec; }
</style>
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
