{{--
    PosInnova: the till laid out for phones (design: "Phone till: design flow", 2026-12-01).
    A layer over the ordinary till, shown on narrow screens (< 768 px) unless the seller chose
    "Computer view". It does no selling of its own: it shows the till's cart in big cards and
    presses the till's own buttons (public/js/pos-phone.js), so prices, units, lots, stock checks,
    the "never hang" sale sending and the receipt are exactly the ordinary till's.
--}}
@php
    $pi_ph_name_required = !empty($pos_settings['is_custom_customer_name_required']);
@endphp
<script>
    window.PI_PH_L = @json(__('phonetill'));
    window.PI_PH_C = {
        nameRequired: {{ $pi_ph_name_required ? 'true' : 'false' }},
        editing: {!! json_encode(!empty($pi_ph_edit) ? __('phonetill.editing', ['no' => $pi_ph_edit->invoice_no ?: ('#' . $pi_ph_edit->id)]) : null) !!},
        onlyPayment: {{ !empty($pi_ph_only_payment) ? 'true' : 'false' }},
        newSaleUrl: {!! json_encode(action([\App\Http\Controllers\SellPosController::class, 'create'])) !!},
        zxingUrl: {!! json_encode(asset('js/vendor/zxing-0.21.3.min.js')) !!}
    };
</script>

<div id="pi_ph" class="no-print{{ \App\Utils\OpenBills::on() && \App\Utils\OpenBills::mayUse() ? ' pi-ph-ob' : '' }}" aria-label="@lang('sale.pos_sale')">
    {{-- ============ SELL ============ --}}
    <div class="pi-ph-sell">
        <header class="pi-ph-head">
            <div class="pi-ph-row">
                <label class="pi-ph-loc">
                    <span class="pi-ph-loc-name" id="pi_ph_loc_name"></span>
                    <select id="pi_ph_loc" aria-label="@lang('business.business_location')" hidden></select>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="pi-ph-loc-chev" hidden><path d="M6 9l6 6 6-6"/></svg>
                </label>
                <span class="pi-ph-net" id="pi_ph_net"><span class="pi-ph-dot"></span><span id="pi_ph_net_t">{{ __('phonetill.online') }}</span></span>
                <button type="button" class="pi-ph-icon" data-ph="more" aria-label="{{ __('phonetill.more') }}">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
                </button>
            </div>
            <div class="pi-ph-chips-info" id="pi_ph_info"></div>
            <div class="pi-ph-row">
                <div class="pi-ph-search" id="pi_ph_search_slot"></div>
                <button type="button" class="pi-ph-scan" data-ph="scan" id="pi_ph_scan_btn" hidden>
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M8 8v8M11 8v8M14 8v8M17 8v8"/></svg>
                    {{ __('phonetill.scan') }}
                </button>
            </div>
            {{-- the customer, chosen before the products (his prices, his balance); the products are
                 opened on purpose, like a menu: the cart fills the screen otherwise --}}
            <div class="pi-ph-row pi-ph-custrow">
                <button type="button" class="pi-ph-custbar" data-ph="customer" id="pi_ph_custbar">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
                    <span><b id="pi_ph_cbar_name"></b><small class="pi-ph-cust-bal" id="pi_ph_cbar_bal" hidden></small></span>
                    <em>{{ __('phonetill.change') }}</em>
                </button>
                <button type="button" class="pi-ph-browse pi-ph-browse-open" data-ph="browse"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg><span>{{ __('phonetill.products') }}</span></button>
                <button type="button" class="pi-ph-browse pi-ph-browse-close" data-ph="cart"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg><span>{{ __('phonetill.cart') }}</span></button>
            </div>
            <div class="pi-ph-cats" id="pi_ph_cats" role="group"></div>
        </header>
        <div class="pi-ph-grid" id="pi_ph_grid"></div>
        <div class="pi-ph-main" id="pi_ph_main" aria-label="{{ __('phonetill.cart') }}">
            <div class="pi-ph-listhead">
                <b>{{ __('phonetill.cart') }} · <span class="pi-ph-count"></span></b>
                <button type="button" class="pi-ph-link pi-ph-danger" data-ph="askclear">{{ __('phonetill.clear') }}</button>
            </div>
            <div class="pi-ph-clearq" id="pi_ph_clearq" hidden>
                <span>{{ __('phonetill.clear_q') }}</span>
                <button type="button" data-ph="keep">{{ __('phonetill.keep') }}</button>
                <button type="button" class="pi-ph-red" data-ph="clear">{{ __('phonetill.remove_all') }}</button>
            </div>
            <div id="pi_ph_lines"></div>
            <div class="pi-ph-cartempty">
                <p>{{ __('phonetill.cart_empty') }}</p>
                <button type="button" class="pi-ph-ghost" data-ph="browse"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg> {{ __('phonetill.browse') }}</button>
            </div>
        </div>
    </div>

    <div class="pi-ph-bar" id="pi_ph_bar">
        <button type="button" class="pi-ph-cartbtn" data-ph="cart">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6.2"/><circle cx="9" cy="20" r="1.4"/><circle cx="17" cy="20" r="1.4"/></svg>
            <span><b class="pi-ph-count"></b><small>{{ __('phonetill.view_cart') }}</small></span>
        </button>
        @if (\App\Utils\OpenBills::on() && \App\Utils\OpenBills::mayUse())
            @if (empty($pi_ph_edit))
                <button type="button" class="pi-ph-billbtn ob-put"><span class="ob-put-s">{{ __('openbills.put_short') }}</span></button>
                <button type="button" class="pi-ph-listbtn ob-list">{{ __('openbills.title') }}<span class="ob-n"></span></button>
            @elseif ($pi_ph_edit->status === 'draft' || $pi_ph_edit->is_suspend)
                <button type="button" class="pi-ph-billbtn ob-keep">{{ __('openbills.keep') }}</button>
            @endif
        @endif
        {{-- a waiter who takes no money has no payment button --}}
        @if (! \App\Utils\OpenBills::on() || ! \App\Utils\OpenBills::mayUse() || \App\Utils\OpenBills::mayPay())
            <button type="button" class="pi-ph-paybtn" data-ph="pay">{{ __('phonetill.pay') }}<span class="pi-ph-dot"> · </span><span class="pi-ph-total"></span></button>
        @endif
        <div class="pi-ph-empty">{{ __('phonetill.empty_hint') }}</div>
    </div>

    <div class="pi-ph-toast" id="pi_ph_toast" role="status" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#7ee2a8" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        <span id="pi_ph_toast_t"></span>
        <button type="button" data-ph="undo">{{ __('phonetill.undo') }}</button>
    </div>

    {{-- ============ PAY ============ --}}
    <section class="pi-ph-screen" id="pi_ph_pay" hidden aria-label="{{ __('phonetill.payment') }}">
        <header class="pi-ph-top">
            <button type="button" class="pi-ph-icon pi-ph-plain" data-ph="cart" aria-label="{{ __('phonetill.back') }}"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
            <h2>{{ __('phonetill.payment') }}</h2>
            <span class="pi-ph-muted pi-ph-count"></span>
        </header>
        <div class="pi-ph-body">
            {{-- what is being charged, to check before confirming --}}
            <div class="pi-ph-receipt" id="pi_ph_receipt" aria-label="{{ __('phonetill.check_sale') }}"></div>
            <div class="pi-ph-due"><small>{{ __('phonetill.to_pay') }}</small><b class="pi-ph-total"></b></div>
            <label class="pi-ph-field" id="pi_ph_name_wrap" hidden>
                <span>{{ __('phonetill.name_label') }} <em class="pi-ph-req">{{ __('phonetill.required') }}</em></span>
                <input type="text" id="pi_ph_name" autocomplete="off" maxlength="191" placeholder="{{ __('phonetill.name_ph') }}">
            </label>
            <div>
                <div class="pi-ph-lbl">{{ __('phonetill.how_pay') }}</div>
                <div class="pi-ph-methods" id="pi_ph_methods" role="group"></div>
            </div>
            <div id="pi_ph_cash">
                <label class="pi-ph-field">
                    <span>{{ __('phonetill.received') }}</span>
                    <input type="text" inputmode="numeric" id="pi_ph_received" autocomplete="off" placeholder="0" class="pi-ph-big">
                </label>
                <div class="pi-ph-quick" id="pi_ph_quick"></div>
                <div class="pi-ph-change" id="pi_ph_change" hidden><span>{{ __('phonetill.change_give') }}</span><b></b></div>
                <div class="pi-ph-short" id="pi_ph_short" hidden><span>{{ __('phonetill.still_to_pay') }}</span><b></b></div>
            </div>
            <div class="pi-ph-note" id="pi_ph_other" hidden>
                <p id="pi_ph_other_t"></p>
                <label class="pi-ph-field"><span>{{ __('phonetill.reference') }}</span><input type="text" id="pi_ph_ref" autocomplete="off" placeholder="{{ __('phonetill.reference_ph') }}"></label>
            </div>
            <div class="pi-ph-note pi-ph-warnbox" id="pi_ph_credit" hidden></div>
            <label class="pi-ph-tick" id="pi_ph_tick_wrap" hidden><input type="checkbox" id="pi_ph_tick"> <span>{{ __('phonetill.checked') }}</span></label>
            <div class="pi-ph-err" id="pi_ph_err" role="alert" hidden></div>
        </div>
        <footer class="pi-ph-foot">
            <button type="button" class="pi-ph-go pi-ph-wide" data-ph="confirm" id="pi_ph_confirm"></button>
        </footer>
    </section>

    {{-- ============ SENDING / NOT RECORDED / DONE ============ --}}
    <section class="pi-ph-screen pi-ph-center" id="pi_ph_sending" hidden>
        <div class="pi-ph-card">
            <svg width="56" height="56" viewBox="0 0 50 50" aria-hidden="true"><circle cx="25" cy="25" r="20" fill="none" stroke="#dde4e8" stroke-width="5"/><path d="M25 5a20 20 0 0 1 20 20" fill="none" stroke="#4f46e5" stroke-width="5" stroke-linecap="round"><animateTransform attributeName="transform" type="rotate" from="0 25 25" to="360 25 25" dur="0.9s" repeatCount="indefinite"/></path></svg>
            <b id="pi_ph_sending_t">{{ __('phonetill.sending') }}</b>
            <p id="pi_ph_sending_p" hidden>{{ __('posnet.checking') }}</p>
        </div>
    </section>
    <section class="pi-ph-screen pi-ph-center" id="pi_ph_notsent" hidden>
        <div class="pi-ph-card">
            <span class="pi-ph-bad"><svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#b91c1c" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M2 8.5a15 15 0 0 1 20 0M5.5 12a10 10 0 0 1 13 0M9 15.5a5 5 0 0 1 6 0M12 19h.01M3 3l18 18"/></svg></span>
            <b>{{ __('phonetill.not_sent_title') }}</b>
            <p>{{ __('phonetill.not_sent_text') }}</p>
            <button type="button" class="pi-ph-go pi-ph-wide" data-ph="retry" id="pi_ph_retry"></button>
            <button type="button" class="pi-ph-ghost pi-ph-wide" data-ph="cart">{{ __('phonetill.back_to_cart') }}</button>
        </div>
    </section>
    <section class="pi-ph-screen pi-ph-done" id="pi_ph_done" hidden aria-live="polite">
        <div class="pi-ph-done-top">
            <span class="pi-ph-good"><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#15803d" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
            <b>{{ __('phonetill.recorded') }}</b>
            <p id="pi_ph_done_inv"></p>
            <p id="pi_ph_done_how"></p>
        </div>
        <div class="pi-ph-givechange" id="pi_ph_done_change" hidden><span>{{ __('phonetill.give_change') }}</span><b></b></div>
        <div class="pi-ph-two">
            <button type="button" class="pi-ph-ghost" data-ph="reprint" id="pi_ph_reprint" hidden>{{ __('phonetill.print') }}</button>
            <button type="button" class="pi-ph-ghost" data-ph="wa" id="pi_ph_wa" hidden>{{ __('phonetill.whatsapp') }}</button>
        </div>
        <div class="pi-ph-fill"></div>
        <button type="button" class="pi-ph-new pi-ph-wide" data-ph="newsale">{{ __('phonetill.new_sale') }}</button>
    </section>

    {{-- ============ SHEETS ============ --}}
    <div class="pi-ph-scrim" id="pi_ph_scrim" data-ph="closesheet" hidden></div>
    <div class="pi-ph-sheet" id="pi_ph_more" role="dialog" aria-label="{{ __('phonetill.more') }}" hidden>
        <div class="pi-ph-grab"></div>
        <div class="pi-ph-sheet-h"><h2>{{ __('phonetill.more') }}</h2><button type="button" class="pi-ph-x" data-ph="closesheet" aria-label="{{ __('phonetill.close') }}">×</button></div>
        <div class="pi-ph-lbl">{{ __('phonetill.this_sale') }}</div>
        <div class="pi-ph-tiles" id="pi_ph_more_sale"></div>
        <div class="pi-ph-lbl">{{ __('phonetill.the_till') }}</div>
        <div class="pi-ph-tiles" id="pi_ph_more_till"></div>
    </div>
    <div class="pi-ph-sheet pi-ph-tall" id="pi_ph_customer" role="dialog" aria-label="{{ __('phonetill.customer') }}" hidden>
        <div class="pi-ph-grab"></div>
        <div class="pi-ph-sheet-h"><h2>{{ __('phonetill.customer') }}</h2><button type="button" class="pi-ph-x" data-ph="closesheet" aria-label="{{ __('phonetill.close') }}">×</button></div>
        <input type="search" id="pi_ph_cq" class="pi-ph-input" placeholder="{{ __('phonetill.find_customer') }}" aria-label="{{ __('phonetill.find_customer') }}" autocomplete="off">
        <div class="pi-ph-clist" id="pi_ph_clist"></div>
        <button type="button" class="pi-ph-newcust" data-ph="newcustomer" id="pi_ph_newcust" hidden>{{ __('phonetill.new_customer') }}</button>
    </div>
    <div class="pi-ph-sheet" id="pi_ph_units" role="dialog" aria-label="{{ __('phonetill.unit_title') }}" hidden>
        <div class="pi-ph-grab"></div>
        <div class="pi-ph-sheet-h"><h2>{{ __('phonetill.unit_title') }}</h2><button type="button" class="pi-ph-x" data-ph="closesheet" aria-label="{{ __('phonetill.close') }}">×</button></div>
        <p class="pi-ph-ulist-for" id="pi_ph_units_for"></p>
        <div class="pi-ph-clist pi-ph-ulist" id="pi_ph_ulist"></div>
    </div>
    <div class="pi-ph-sheet" id="pi_ph_return" role="dialog" aria-label="{{ __('phonetill.sell_return') }}" hidden>
        <div class="pi-ph-grab"></div>
        <div class="pi-ph-sheet-h"><h2>{{ __('phonetill.sell_return') }}</h2><button type="button" class="pi-ph-x" data-ph="closesheet" aria-label="{{ __('phonetill.close') }}">×</button></div>
        <input type="text" id="pi_ph_rinv" class="pi-ph-input" placeholder="{{ __('phonetill.return_ph') }}" aria-label="{{ __('phonetill.return_ph') }}" autocomplete="off">
        <button type="button" class="pi-ph-go pi-ph-wide" data-ph="returngo">{{ __('phonetill.return_go') }}</button>
    </div>
    <div class="pi-ph-camera" id="pi_ph_camera" role="dialog" aria-label="{{ __('phonetill.scan_title') }}" hidden>
        <div class="pi-ph-sheet-h"><h2>{{ __('phonetill.scan_title') }}</h2><button type="button" class="pi-ph-x" data-ph="closesheet" aria-label="{{ __('phonetill.close') }}">×</button></div>
        <div class="pi-ph-view"><video id="pi_ph_video" playsinline muted></video><span class="pi-ph-laser"></span></div>
        <p id="pi_ph_scan_msg">{{ __('phonetill.scan_hint') }}</p>
        <button type="button" class="pi-ph-ghost pi-ph-wide pi-ph-onDark" data-ph="closesheet">{{ __('phonetill.type_code') }}</button>
    </div>
</div>

{{-- On a narrow screen in "Computer view": the way back --}}
<button type="button" id="pi_ph_back_on" class="no-print">{{ __('phonetill.phone_view') }}</button>

<script src="{{ asset('js/pos-phone.js?v=' . $asset_v) }}"></script>
