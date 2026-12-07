{{--
    PosInnova: "Receive a payment" (side customer: App\Utils\CustomerPaymentAssistant) and "Pay a supplier" (side
    supplier: App\Utils\SupplierPaymentAssistant) inside the activity bubble, one include per side; both run on
    public/js/receive-payment.js. Who (the contacts owed / owing the most), how much and how, check and save, made
    for a phone as much as a computer. The save is the contact's own "Pay" (per invoice / purchase), so the
    invoices, the books and (customers) the cash register are as there. Its look: layouts/partials/assistant_styles.
    Included by layouts/partials/activity_widget inside its panel; window.piReceivePayment / window.piPaySupplier
    ({contact_id}) opens it.
--}}
@php
    $rp_supplier = ($side ?? 'customer') === 'supplier';
    $rp = $rp_supplier
        ? ['k' => 'pi_pp', 'lang' => 'ppay', 'icon' => 'fa-money-check-alt', 'url' => 'payments/pay-supplier', 'on' => 'pi-pp-on', 'fn' => 'piPaySupplier', 'attr' => 'data-pi-pay-supplier', 'evt' => 'pi:supplier-paid', 'var' => 'PI_PP']
        : ['k' => 'pi_rp', 'lang' => 'prcv', 'icon' => 'fa-hand-holding-usd', 'url' => 'payments/receive', 'on' => 'pi-rp-on', 'fn' => 'piReceivePayment', 'attr' => 'data-pi-receive-payment', 'evt' => 'pi:payment-received', 'var' => 'PI_RP'];
@endphp
<button type="button" class="pi-pa-open" id="{{ $rp['k'] }}_open"><i class="fas {{ $rp['icon'] }}" aria-hidden="true"></i> {{ __($rp['lang'] . '.open') }} <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
<div class="pi-pa-view" id="{{ $rp['k'] }}_view" hidden>
    <div class="pi-pa-top">
        <div class="pi-pa-bar">
            <button type="button" class="pi-pa-back0" id="{{ $rp['k'] }}_back0"><i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __($rp['lang'] . '.back_activity') }}</button>
            <span class="pi-pa-stepname" id="{{ $rp['k'] }}_stepname"></span>
        </div>
        <div class="pi-pa-prog" id="{{ $rp['k'] }}_prog" aria-hidden="true"><i></i><i></i><i></i></div>
    </div>
    <div class="pi-pa-body" id="{{ $rp['k'] }}_body" aria-live="polite"></div>
    <div class="pi-pa-nav" id="{{ $rp['k'] }}_nav" hidden>
        <button type="button" class="pi-pa-btn" id="{{ $rp['k'] }}_prev">{{ __($rp['lang'] . '.back') }}</button>
        <button type="button" class="pi-pa-btn go" id="{{ $rp['k'] }}_next">{{ __($rp['lang'] . '.next') }}</button>
    </div>
</div>
<script>
    window.{{ $rp['var'] }} = {!! json_encode([
        'p' => $rp['k'], 'on' => $rp['on'], 'fn' => $rp['fn'], 'attr' => $rp['attr'], 'evt' => $rp['evt'],
        'url' => [
            'setup' => url($rp['url']), 'customers' => url($rp['url'] . '/customers'),
            'check' => url($rp['url'] . '/check'), 'create' => url($rp['url'] . '/create'),
        ],
        'L' => trans($rp['lang']),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
</script>
@once
    <script src="{{ asset('js/receive-payment.js?v=' . config('constants.asset_version')) }}" defer></script>
@endonce
