{{--
    PosInnova: "Record an expense" inside the activity bubble (App\Utils\ExpenseAssistant, public/js/expense-assistant.js).
    What for, how much and how paid, check and save: for anyone allowed to add expenses, made for a phone as much as
    a computer. The save is the Expenses screen's own; paid in the person's open cash register, it comes out of it.
    Its look: layouts/partials/assistant_styles. Included by layouts/partials/activity_widget inside its panel;
    window.piRecordExpense() opens it.
--}}
<button type="button" class="pi-pa-open" id="pi_xp_open"><i class="fas fa-receipt" aria-hidden="true"></i> @lang('pexp.open') <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
<div class="pi-pa-view" id="pi_xp_view" hidden>
    <div class="pi-pa-top">
        <div class="pi-pa-bar">
            <button type="button" class="pi-pa-back0" id="pi_xp_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('pexp.back_activity')</button>
            <span class="pi-pa-stepname" id="pi_xp_stepname"></span>
        </div>
        <div class="pi-pa-prog" id="pi_xp_prog" aria-hidden="true"><i></i><i></i><i></i></div>
    </div>
    <div class="pi-pa-body" id="pi_xp_body" aria-live="polite"></div>
    <div class="pi-pa-nav" id="pi_xp_nav" hidden>
        <button type="button" class="pi-pa-btn" id="pi_xp_prev">@lang('pexp.back')</button>
        <button type="button" class="pi-pa-btn go" id="pi_xp_next">@lang('pexp.next')</button>
    </div>
</div>
<script>
    window.PI_XP = {!! json_encode([
        'url' => ['setup' => url('expenses/assistant'), 'check' => url('expenses/assistant/check'), 'create' => url('expenses/assistant/create')],
        'L' => trans('pexp'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>
<script src="{{ asset('js/expense-assistant.js?v=' . config('constants.asset_version')) }}" defer></script>
