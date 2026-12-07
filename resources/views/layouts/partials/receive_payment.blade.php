{{--
    PosInnova: "Receive a payment" inside the activity bubble (App\Utils\CustomerPaymentAssistant, public/js/receive-payment.js).
    Who is paying (the customers who owe), how much and how, check and save: for anyone allowed to take payments on
    sales, made for a phone as much as a computer. The save is the customer's own "Pay" (per invoice), so the
    invoices, the books and the cash register are as there. Its look: layouts/partials/assistant_styles.
    Included by layouts/partials/activity_widget inside its panel; window.piReceivePayment({contact_id}) opens it.
--}}
<button type="button" class="pi-pa-open" id="pi_rp_open"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i> @lang('prcv.open') <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
<div class="pi-pa-view" id="pi_rp_view" hidden>
    <div class="pi-pa-top">
        <div class="pi-pa-bar">
            <button type="button" class="pi-pa-back0" id="pi_rp_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('prcv.back_activity')</button>
            <span class="pi-pa-stepname" id="pi_rp_stepname"></span>
        </div>
        <div class="pi-pa-prog" id="pi_rp_prog" aria-hidden="true"><i></i><i></i><i></i></div>
    </div>
    <div class="pi-pa-body" id="pi_rp_body" aria-live="polite"></div>
    <div class="pi-pa-nav" id="pi_rp_nav" hidden>
        <button type="button" class="pi-pa-btn" id="pi_rp_prev">@lang('prcv.back')</button>
        <button type="button" class="pi-pa-btn go" id="pi_rp_next">@lang('prcv.next')</button>
    </div>
</div>
<script>
    window.PI_RP = {!! json_encode([
        'url' => [
            'setup' => url('payments/receive'), 'customers' => url('payments/receive/customers'),
            'check' => url('payments/receive/check'), 'create' => url('payments/receive/create'),
        ],
        'L' => trans('prcv'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>
<script src="{{ asset('js/receive-payment.js?v=' . config('constants.asset_version')) }}" defer></script>
