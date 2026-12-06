{{--
    PosInnova: "Add a product" inside the activity bubble (App\Utils\ProductAssistant, public/js/product-assistant.js).
    A short guided flow — what it is, how it is sold, prices, stock, check — for anyone allowed to create products,
    made for a phone as much as a computer. With the AI on, the person can describe the product in their own words
    and the steps are filled in for them; every field stays visible and can be changed. Nothing is saved until the
    summary is ticked and "Create" is pressed; the save is the Products screen's own (same checks).
    Included by layouts/partials/activity_widget inside its panel.
--}}
<button type="button" class="pi-pa-open" id="pi_pa_open"><i class="fas fa-plus-circle" aria-hidden="true"></i> @lang('padd.open') <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
<div class="pi-pa-view" id="pi_pa_view" hidden>
    <div class="pi-pa-top">
        <div class="pi-pa-bar">
            <button type="button" class="pi-pa-back0" id="pi_pa_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('padd.back_activity')</button>
            <span class="pi-pa-stepname" id="pi_pa_stepname"></span>
        </div>
        <div class="pi-pa-prog" id="pi_pa_prog" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
    </div>
    <div class="pi-pa-body" id="pi_pa_body" aria-live="polite"></div>
    <form class="pi-pa-ask" id="pi_pa_ask" hidden>
        <label for="pi_pa_q" class="pi-pa-sr">@lang('padd.ask_ph')</label>
        <input id="pi_pa_q" type="text" maxlength="400" placeholder="{{ __('padd.ask_ph') }}" autocomplete="off">
        <button type="submit">@lang('padd.ask_send')</button>
    </form>
    <div class="pi-pa-nav" id="pi_pa_nav" hidden>
        <button type="button" class="pi-pa-btn" id="pi_pa_prev">@lang('padd.back')</button>
        <button type="button" class="pi-pa-btn go" id="pi_pa_next">@lang('padd.next')</button>
    </div>
</div>
<script>
    window.PI_PA = {!! json_encode([
        'key' => 'pi_pa_' . session('user.business_id') . '_' . auth()->id(),
        'url' => [
            'setup' => url('products/assistant'), 'find' => url('products/assistant/find'), 'read' => url('products/assistant/read'),
            'ask' => url('products/assistant/ask'), 'check' => url('products/assistant/check'), 'create' => url('products/assistant/create'),
        ],
        'L' => trans('padd'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>
<script src="{{ asset('js/product-assistant.js?v=' . config('constants.asset_version')) }}" defer></script>
