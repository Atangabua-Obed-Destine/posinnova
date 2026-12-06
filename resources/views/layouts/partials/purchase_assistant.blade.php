{{--
    PosInnova: "Record a purchase" inside the activity bubble (App\Utils\PurchaseAssistant, public/js/purchase-assistant.js).
    Supplier, what was bought, selling prices, payment, check: for anyone allowed to add purchases, made for a phone
    as much as a computer. With the AI on, the person can say what they bought in their own words and the steps are
    filled in for them. Nothing is saved until the summary is ticked and "Save" is pressed; the save is the Add
    purchase screen's own (same checks, same stock, same books). Its look: layouts/partials/assistant_styles.
    Included by layouts/partials/activity_widget inside its panel.
--}}
<button type="button" class="pi-pa-open" id="pi_pb_open"><i class="fas fa-truck-loading" aria-hidden="true"></i> @lang('pbuy.open') <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
<div class="pi-pa-view" id="pi_pb_view" hidden>
    <div class="pi-pa-top">
        <div class="pi-pa-bar">
            <button type="button" class="pi-pa-back0" id="pi_pb_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('pbuy.back_activity')</button>
            <span class="pi-pa-stepname" id="pi_pb_stepname"></span>
        </div>
        <div class="pi-pa-prog" id="pi_pb_prog" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>
    </div>
    <div class="pi-pa-body" id="pi_pb_body" aria-live="polite"></div>
    <form class="pi-pa-ask" id="pi_pb_ask" hidden>
        <label for="pi_pb_q" class="pi-pa-sr">@lang('pbuy.ask_ph')</label>
        <input id="pi_pb_q" type="text" maxlength="400" placeholder="{{ __('pbuy.ask_ph') }}" autocomplete="off">
        <button type="submit">@lang('pbuy.ask_send')</button>
    </form>
    <div class="pi-pa-nav" id="pi_pb_nav" hidden>
        <button type="button" class="pi-pa-btn" id="pi_pb_prev">@lang('pbuy.back')</button>
        <button type="button" class="pi-pa-btn go" id="pi_pb_next">@lang('pbuy.next')</button>
    </div>
</div>
<script>
    window.PI_PB = {!! json_encode([
        'key' => 'pi_pb_' . session('user.business_id') . '_' . auth()->id(),
        'url' => [
            'setup' => url('purchases/assistant'), 'suppliers' => url('purchases/assistant/suppliers'), 'products' => url('purchases/assistant/products'),
            'read' => url('purchases/assistant/read'), 'ask' => url('purchases/assistant/ask'), 'check' => url('purchases/assistant/check'),
            'create' => url('purchases/assistant/create'),
        ],
        'L' => trans('pbuy'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>
<script src="{{ asset('js/purchase-assistant.js?v=' . config('constants.asset_version')) }}" defer></script>
