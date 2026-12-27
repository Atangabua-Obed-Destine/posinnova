{{--
    PosInnova: everything that needs the signed-in user, in one floating widget reachable from every screen
    (the POS included). It replaced the separate bars (patient waiting, booking requests, continue
    consultation). Modelled on the E-Ride app's "Your activity" bubble:
      - collapsed: a round button that floats over the page; the badge counts what needs you now (red) or
        what is in progress (grey); a pulse while something needs you. Drag it anywhere: it snaps to the
        nearest side and stays where you put it (this device).
      - expanded: a panel beside it (a bottom sheet on a phone), grouped NEEDS YOU NOW / NOT FINISHED /
        IN PROGRESS, each row with its action: Review (the review window), Call in, Continue.
      - something new that needs you: a chime (one for all), vibration on phones, the tab title flashing and
        a short "peek" card beside the button; a reminder every 3 min while it waits.
    E-Ride is in it the same way: orders from the E-Ride app (Ring up: on the POS it fills the cart, elsewhere
    it opens the POS with it), orders cancelled after they were rung up (See), hotel requests and guests who
    wrote again (Answer). The list comes from App\Utils\Activity (GET activity, every 5 s). Inside a
    wide-screen tab (iframe) it does not run: the top window shows it.
--}}
@php
    $pi_act = null;
    $pi_src = null;
    try {
        $pi_acu = auth()->user();
        $pi_acb = session('user.business_id');
        $pi_src = \App\Utils\Activity::sources($pi_acu, $pi_acb);
        if ($pi_src !== null) {
            $pi_act = \App\Utils\Activity::build($pi_acu, $pi_acb, $pi_src, true);   // E-Ride from the cache only
        }
    } catch (\Throwable $e) {
        $pi_act = null;
    }
    // "Add a product" (App\Utils\ProductAssistant): for everyone allowed to create products, so the bubble is
    // always there for them, even with nothing to remind of
    $pi_pa = false;
    try {
        $pi_pa = \App\Utils\ProductAssistant::available(auth()->user(), session('user.business_id'));
    } catch (\Throwable $e) {
        $pi_pa = false;
    }
    // "Record a purchase" (App\Utils\PurchaseAssistant): for everyone allowed to add purchases, the same way
    $pi_pb = false;
    try {
        $pi_pb = \App\Utils\PurchaseAssistant::available(auth()->user(), session('user.business_id'));
    } catch (\Throwable $e) {
        $pi_pb = false;
    }
    // "Receive a payment" (App\Utils\CustomerPaymentAssistant): for everyone allowed to take payments on sales
    $pi_rp = false;
    try {
        $pi_rp = \App\Utils\CustomerPaymentAssistant::available(auth()->user(), session('user.business_id'));
    } catch (\Throwable $e) {
        $pi_rp = false;
    }
    // "Pay a supplier" (App\Utils\SupplierPaymentAssistant) and "Record an expense" (App\Utils\ExpenseAssistant)
    $pi_pp = false;
    $pi_xp = false;
    try {
        $pi_pp = \App\Utils\SupplierPaymentAssistant::available(auth()->user(), session('user.business_id'));
        $pi_xp = \App\Utils\ExpenseAssistant::available(auth()->user(), session('user.business_id'));
    } catch (\Throwable $e) {
        $pi_pp = $pi_pp ?: false;
    }
    // "Check stock" (App\Utils\StockCheckAssistant) and "Change a price" (App\Utils\PriceAssistant)
    $pi_sc = false;
    $pi_cp = false;
    try {
        $pi_sc = \App\Utils\StockCheckAssistant::available(auth()->user(), session('user.business_id'));
        $pi_cp = \App\Utils\PriceAssistant::available(auth()->user(), session('user.business_id'));
    } catch (\Throwable $e) {
        $pi_sc = $pi_sc ?: false;
    }
    // "Find an invoice" (App\Utils\DocumentFinder): for everyone who may see sales or purchases
    $pi_fi = false;
    try {
        $pi_fi = \App\Utils\DocumentFinder::available(auth()->user(), session('user.business_id'));
    } catch (\Throwable $e) {
        $pi_fi = false;
    }
    // "Find a product" (App\Utils\ProductFinder): for everyone who may see products
    $pi_fp = false;
    try {
        $pi_fp = \App\Utils\ProductFinder::available(auth()->user(), session('user.business_id'));
    } catch (\Throwable $e) {
        $pi_fp = false;
    }
    $pi_flows = $pi_fi || $pi_fp || $pi_pa || $pi_pb || $pi_rp || $pi_pp || $pi_xp || $pi_sc || $pi_cp;
    if ($pi_flows && $pi_act === null) {
        $pi_act = ['items' => [], 'needs' => 0, 'total' => 0];
    }
    $pi_pos = ! empty($pos);
    $pi_actl = [
        'title' => __('clinic.act_title'), 'empty' => __('clinic.act_empty'), 'qa' => __('clinic.act_qa'),
        'g_now' => __('clinic.act_g_now'), 'g_unfinished' => __('clinic.act_g_unfinished'), 'g_progress' => __('clinic.act_g_progress'),
        'btn' => __('clinic.act_btn'), 'btn_needs' => __('clinic.act_btn_needs'), 'btn_total' => __('clinic.act_btn_total'),
        'sound_on' => __('clinic.pr_sound_on'), 'sound_off' => __('clinic.pr_sound_off'),
        'flash' => __('clinic.act_title_flash'), 'diary' => url('clinic/appointments/upcoming'),
        'g_remind' => __('remind.group'), 'later' => __('remind.later'), 'later_title' => __('remind.later_title'),
    ];
    // only reminders (no clinic, no E-Ride): the bubble shows only while there is something to remind of
    $pi_actl['remind_only'] = $pi_src && empty($pi_src['clinic']) && empty($pi_src['channel']) && ! $pi_flows;
    $pi_actl['keep'] = $pi_flows;
    $pi_links = [];
    $pi_cl = $pi_src['clinic'] ?? null;
    $pi_ch = $pi_src['channel'] ?? null;
    if ($pi_cl) {
        if (! empty($pi_cl['waiting'])) {
            $pi_links[] = [url('clinic/my-practice'), 'fa-clipboard-list', __('clinic.mp_title')];
            $pi_links[] = [url('clinic/queue'), 'fa-users', __('clinic.wq_open_queue')];
        }
        if (! empty($pi_cl['requests'])) {
            $pi_links[] = [url('clinic/appointments/upcoming'), 'fa-calendar-alt', __('clinic.act_appointments')];
        }
    }
    // the reports this person may open, one tap away (the same shortcuts as the home Reports card)
    $pi_rep = [];
    if ($pi_src !== null) {
        try {
            $pi_rep = \App\Utils\HomeReports::tiles($pi_acu);
        } catch (\Throwable $e) {
            $pi_rep = [];
        }
    }
    if (! $pi_rep && ! empty($pi_src['remind']['stock'])) {
        $pi_links[] = [url('reports/stock-to-act-on'), 'fa-boxes', __('remind.page_menu')];
    }
    if (! $pi_rep && ! empty($pi_src['remind']['control'])) {
        $pi_links[] = [url('reports/month-end'), 'fa-user-shield', __('control.menu')];
    }
    // someone with reports keeps the bubble even when nothing needs them: it is their way to the reports
    if ($pi_rep) {
        $pi_actl['remind_only'] = false;
    }
    // the AI assistant ("Ask about your business"): for people who may see the profit, when it is on
    $pi_ai = $pi_src !== null && \App\Utils\Ai\BusinessAssistant::available($pi_acu, $pi_acb);
    if ($pi_ch) {
        if (count($pi_ch['shop']) && ! $pi_pos) {
            $pi_links[] = [url('pos/create'), 'fa-cash-register', __('channel.act_open_pos')];
        }
        if ($pi_ch['hotel']) {
            $pi_links[] = [url('hotel').'#ht_er', 'fa-bed', __('hotel.er_inbox_t')];
        }
    }
@endphp
@if ($pi_act !== null)
    <style>
        .pi-actw { position: fixed; z-index: 1039; width: 68px; height: 68px; top: 70%; right: 4px; display: flex; align-items: center; justify-content: center; touch-action: none;
            background: transparent !important; border: 0 !important; box-shadow: none !important; padding: 0 !important; margin: 0 !important; }
        .pi-actw[hidden], .pi-act-panel[hidden], .pi-act-back[hidden], .pi-act-peek[hidden] { display: none !important; }
        .pi-act-btn { position: relative; width: 56px; height: 56px; border-radius: 50%; border: 0; padding: 0; cursor: pointer; background: #0e7490; color: #fff;
            box-shadow: 0 5px 14px rgba(0, 0, 0, .28); display: flex; align-items: center; justify-content: center; font-size: 24px; touch-action: none; transition: opacity .15s, transform .15s; }
        .pi-act-btn:hover { transform: scale(1.04); }
        .pi-act-btn:focus-visible { outline: 3px solid #f59e0b; outline-offset: 3px; }
        .pi-actw.pi-act-drag .pi-act-btn { opacity: .85; cursor: grabbing; transform: none; }
        .pi-actw.pi-act-hot .pi-act-btn { background: #d92d20; }
        .pi-actw.pi-act-hot::before { content: ''; position: absolute; width: 56px; height: 56px; border-radius: 50%; background: #d92d20; opacity: .35; animation: piActPulse 1.4s ease-out infinite; }
        @keyframes piActPulse { from { transform: scale(1); opacity: .45; } to { transform: scale(1.45); opacity: 0; } }
        .pi-act-badge { position: absolute; top: -4px; right: -4px; min-width: 22px; height: 22px; padding: 0 6px; border-radius: 11px; border: 2px solid #fff;
            background: #3f3f46; color: #fff; font-size: 11.5px; font-weight: 800; line-height: 18px; text-align: center; font-family: inherit; }
        .pi-act-badge.hot { background: #b42318; }
        .pi-act-badge[hidden] { display: none; }
        .pi-act-peek { position: absolute; top: 50%; right: 72px; transform: translateY(-50%); width: max-content; max-width: min(300px, calc(100vw - 96px)); background: #1c1c1e; color: #fff;
            border-radius: 14px; padding: 9px 12px; box-shadow: 0 10px 24px rgba(0, 0, 0, .28); cursor: pointer; font-size: 13px; line-height: 1.35; animation: piActIn .25s ease-out; }
        .pi-act-peek b { display: block; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #fda29b; }
        .pi-act-left .pi-act-peek { right: auto; left: 72px; }
        @keyframes piActIn { from { opacity: 0; transform: translateY(-50%) scale(.95); } to { opacity: 1; transform: translateY(-50%) scale(1); } }

        .pi-act-back { position: fixed; inset: 0; z-index: 1044; background: rgba(15, 23, 42, .45); }
        .pi-act-panel { position: fixed; z-index: 1045; width: 360px; max-width: calc(100vw - 24px); max-height: min(72vh, 600px); display: flex; flex-direction: column;
            background: #fff; color: #0f172a; border-radius: 18px; box-shadow: 0 18px 50px rgba(15, 23, 42, .3); font-size: 14px; line-height: 1.4; overflow: hidden; }
        .pi-act-grab { display: none; width: 42px; height: 4px; border-radius: 4px; background: rgba(100, 116, 139, .35); margin: 10px auto 2px; }
        .pi-act-head { display: flex; align-items: center; gap: 8px; padding: 14px 12px 4px 18px; }
        .pi-act-head h3 { flex: 1; margin: 0; font-size: 17px; font-weight: 800; }
        .pi-act-mute { border: 1px solid #cbd5e1; background: #fff; color: #334155; border-radius: 999px; min-height: 32px; padding: 3px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .pi-act-x { width: 36px; height: 36px; border: 0; border-radius: 10px; background: #f1f5f9; color: #334155; font-size: 20px; line-height: 1; cursor: pointer; }
        .pi-act-list { overflow-y: auto; padding: 4px 12px 10px; -webkit-overflow-scrolling: touch; }
        .pi-act-g { margin: 10px 6px 6px; font-size: 10.5px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: #64748b; }
        .pi-act-g.pi-g-now { color: #b42318; }
        .pi-act-row { display: flex; align-items: center; gap: 10px; padding: 10px; margin-bottom: 8px; border-radius: 14px; background: #f8fafc; }
        .pi-act-row.pi-g-now { background: #fef3f2; }
        .pi-act-ic { width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex: none; font-size: 16px; }
        .pi-act-tx { flex: 1; min-width: 0; }
        .pi-act-tx b { display: block; font-size: 14px; font-weight: 700; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .pi-act-tx small { display: block; color: #64748b; font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .pi-act-tag { display: inline-block; padding: 0 7px; border-radius: 999px; background: #e0f2fe; color: #075985; font-size: 11px; font-weight: 700; margin-left: 4px; vertical-align: 1px; }
        .pi-act-go { flex: none; display: inline-flex; align-items: center; justify-content: center; min-height: 36px; padding: 6px 12px; border-radius: 999px; border: 1px solid #cbd5e1;
            background: #fff; color: #0f172a !important; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none !important; white-space: nowrap; }
        .pi-act-row.pi-g-now .pi-act-go:not(.alt) { background: #d92d20; border-color: #d92d20; color: #fff !important; }
        .pi-act-row.pi-g-remind { background: #f8fafc; align-items: flex-start; }
        .pi-act-row.pi-g-remind .pi-act-tx small { white-space: normal; overflow: visible; }
        .pi-act-acts { display: flex; flex-direction: column; gap: 4px; align-items: stretch; flex: none; }
        .pi-act-later { border: 0; background: transparent; color: #64748b; font-size: 11.5px; font-weight: 600; cursor: pointer; padding: 2px 4px; text-decoration: underline; }
        .pi-act-empty { text-align: center; color: #64748b; padding: 22px 10px 26px; }
        .pi-act-empty i { display: block; font-size: 26px; color: #12b76a; margin-bottom: 8px; }
        .pi-ai-open { display: flex; align-items: center; gap: 8px; margin: 6px 12px 2px; padding: 9px 12px; border-radius: 12px; border: 1px solid #c7d7fe;
            background: linear-gradient(90deg, #eef4ff, #f4f3ff); color: #3538cd; font-weight: 800; font-size: 13.5px; cursor: pointer; text-align: left; }
        .pi-ai-open i { margin-left: auto; font-size: 11px; }
        .pi-ai-view { display: flex; flex-direction: column; min-height: 0; flex: 1; }
        .pi-ai-view[hidden] { display: none !important; }
        .pi-act-panel.pi-ai-on .pi-act-list, .pi-act-panel.pi-ai-on .pi-act-rep, .pi-act-panel.pi-ai-on .pi-act-foot, .pi-act-panel.pi-ai-on .pi-ai-open { display: none !important; }
        .pi-act-panel.pi-ai-on { height: min(72vh, 600px); }
        .pi-ai-bar { display: flex; justify-content: space-between; padding: 4px 12px; }
        .pi-ai-back, .pi-ai-new { border: 0; background: transparent; color: #3538cd; font-weight: 700; font-size: 12.5px; cursor: pointer; padding: 4px 2px; }
        .pi-ai-new { color: #64748b; }
        .pi-ai-msgs { flex: 1; overflow-y: auto; padding: 4px 12px 8px; -webkit-overflow-scrolling: touch; }
        .pi-ai-intro { font-size: 12.5px; color: #475467; background: #f8fafc; border-radius: 12px; padding: 9px 11px; margin-bottom: 8px; }
        .pi-ai-sugg { display: flex; flex-wrap: wrap; gap: 6px; }
        .pi-ai-sugg[hidden], .pi-ai-intro[hidden] { display: none !important; }
        .pi-ai-m.ai ul { list-style: disc outside; } .pi-ai-m.ai li { display: list-item; margin-bottom: 2px; }
        .pi-ai-chip { border: 1px solid #c7d7fe; background: #fff; color: #3538cd; border-radius: 999px; padding: 5px 10px; font-size: 12.5px; font-weight: 600; cursor: pointer; text-align: left; }
        .pi-ai-m { margin: 8px 0; max-width: 92%; padding: 9px 11px; border-radius: 14px; font-size: 13.5px; line-height: 1.45; }
        .pi-ai-m.me { margin-left: auto; background: #3538cd; color: #fff; border-bottom-right-radius: 4px; }
        .pi-ai-m.ai { background: #f2f4f7; color: #101828; border-bottom-left-radius: 4px; }
        .pi-ai-m.ai p { margin: 0 0 6px; } .pi-ai-m.ai p:last-child { margin: 0; } .pi-ai-m.ai ul { margin: 4px 0 6px; padding-left: 18px; }
        .pi-ai-m.err { background: #fef3f2; color: #912018; }
        .pi-ai-links { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 6px; }
        .pi-ai-links a { font-size: 12px; font-weight: 700; border: 1px solid #d0d5dd; background: #fff; border-radius: 999px; padding: 2px 9px; color: #1d4ed8 !important; text-decoration: none !important; }
        .pi-ai-links a.pi-ai-doc { background: #1d4ed8; border-color: #1d4ed8; color: #fff !important; padding: 4px 12px; font-size: 12.5px; }
        .pi-ai-dots { display: inline-flex; gap: 4px; } .pi-ai-dots i { width: 6px; height: 6px; border-radius: 50%; background: #98a2b3; animation: piAiDot 1s infinite; }
        .pi-ai-dots i:nth-child(2) { animation-delay: .15s; } .pi-ai-dots i:nth-child(3) { animation-delay: .3s; }
        @keyframes piAiDot { 0%, 80%, 100% { opacity: .3; } 40% { opacity: 1; } }
        .pi-ai-form { display: flex; gap: 6px; padding: 8px 12px; border-top: 1px solid #e2e8f0; }
        .pi-ai-form textarea { flex: 1; resize: none; border: 1px solid #d0d5dd; border-radius: 12px; padding: 8px 10px; font-size: 14px; max-height: 96px; }
        .pi-ai-form button { width: 40px; border: 0; border-radius: 12px; background: #3538cd; color: #fff; }
        .pi-ai-form button:disabled { opacity: .5; }
        .pi-ai-foot { font-size: 11px; color: #667085; padding: 0 12px 10px; }
        .pi-act-rep { border-top: 1px solid #e2e8f0; background: #fff; flex: none; }
        .pi-act-rep summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 8px; padding: 10px 16px; font-size: 13px; font-weight: 800; color: #3538cd; }
        .pi-act-rep summary::-webkit-details-marker { display: none; }
        .pi-act-rep summary .pi-act-rep-caret { margin-left: auto; transition: transform .15s; color: #64748b; }
        .pi-act-rep[open] summary .pi-act-rep-caret { transform: rotate(180deg); }
        .pi-act-rep-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; padding: 4px 12px 12px; max-height: 34vh; overflow-y: auto; }
        .pi-act-rep-grid a { position: relative; display: flex; gap: 8px; align-items: center; padding: 8px 9px; border-radius: 12px; border: 1px solid #e2e8f0; background: #f8fafc;
            color: #0f172a !important; font-size: 12.5px; font-weight: 700; line-height: 1.25; text-decoration: none !important; }
        .pi-act-rep-grid a:hover { border-color: #84adff; background: #f5f8ff; }
        .pi-act-rep-grid a i { width: 28px; height: 28px; border-radius: 8px; background: #eef4ff; color: #3538cd; display: inline-flex; align-items: center; justify-content: center; flex: none; font-size: 13px; }
        .pi-act-rep-grid a em { position: absolute; top: -7px; right: 6px; font-style: normal; background: #d92d20; color: #fff; font-size: 10px; border-radius: 999px; padding: 0 6px; }
        .pi-act-foot { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 12px 12px; border-top: 1px solid #e2e8f0; background: #f8fafc; }
        .pi-act-foot a { display: inline-flex; align-items: center; gap: 6px; min-height: 34px; padding: 4px 10px; border-radius: 10px; border: 1px solid #e2e8f0; background: #fff;
            color: #334155 !important; font-size: 12.5px; font-weight: 600; text-decoration: none !important; }
        @media (max-width: 767px) {
            .pi-act-panel { left: 0 !important; right: 0 !important; top: auto !important; bottom: 0 !important; width: 100%; max-width: 100%; max-height: 80vh;
                border-radius: 22px 22px 0 0; padding-bottom: env(safe-area-inset-bottom); }
            .pi-act-grab { display: block; }
            .pi-act-go { min-height: 40px; padding: 8px 14px; }
            .pi-act-head { padding-top: 6px; }
        }
        body.modal-open .pi-actw, body.swal2-shown .pi-actw, html.pi-rv-open .pi-actw,
        body.modal-open .pi-act-panel, html.pi-rv-open .pi-act-panel, html.pi-rv-open .pi-act-back { display: none !important; }
        @media (prefers-reduced-motion: reduce) { .pi-actw.pi-act-hot::before, .pi-act-peek { animation: none; } }
        @media print { .pi-actw, .pi-act-panel, .pi-act-back { display: none !important; } }
    </style>

    <div class="pi-actw no-print" id="pi_act" hidden>
        <button type="button" class="pi-act-btn" id="pi_act_btn" aria-expanded="false" aria-controls="pi_act_panel" aria-label="{{ __('clinic.act_btn') }}">
            <i class="fas fa-clipboard-list" aria-hidden="true"></i><span class="pi-act-badge" id="pi_act_badge" hidden></span>
        </button>
        <div class="pi-act-peek" id="pi_act_peek" hidden role="status" aria-live="assertive"><b></b><span></span></div>
    </div>
    <div class="pi-act-back no-print" id="pi_act_back" hidden></div>
    <section class="pi-act-panel no-print" id="pi_act_panel" hidden role="dialog" aria-labelledby="pi_act_title">
        <div class="pi-act-grab" aria-hidden="true"></div>
        <div class="pi-act-head">
            <h3 id="pi_act_title">@lang('clinic.act_title')</h3>
            <button type="button" class="pi-act-mute" id="pi_act_mute"></button>
            <button type="button" class="pi-act-x" id="pi_act_close" aria-label="{{ __('clinic.rv_close') }}">&times;</button>
        </div>
        @if ($pi_ai)
            <button type="button" class="pi-ai-open" id="pi_ai_open"><span aria-hidden="true">✨</span> @lang('ai.ask_btn') <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
            {{-- PosInnova: the AI assistant's chat (App\Utils\Ai\BusinessAssistant via POST ai/ask); kept for the tab session --}}
            <div class="pi-ai-view" id="pi_ai_view" hidden>
                <div class="pi-ai-bar">
                    <button type="button" class="pi-ai-back" id="pi_ai_back"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('ai.back')</button>
                    <button type="button" class="pi-ai-new" id="pi_ai_new">@lang('ai.new_chat')</button>
                </div>
                <div class="pi-ai-msgs" id="pi_ai_msgs" aria-live="polite">
                    <div class="pi-ai-intro">@lang('ai.intro')</div>
                    <div class="pi-ai-sugg" id="pi_ai_sugg">
                        @foreach (trans(in_array('hotel', (array) session('business.enabled_modules'), true) ? 'ai.suggest_hotel' : 'ai.suggest') as $sg)
                            <button type="button" class="pi-ai-chip">{{ $sg }}</button>
                        @endforeach
                        @if ($pi_fi)
                            <button type="button" class="pi-ai-chip" data-pi-find-invoice="">{{ __('pfind.open') }}</button>
                        @endif
                        @if ($pi_fp)
                            <button type="button" class="pi-ai-chip" data-pi-find-product="">{{ __('pfprod.open') }}</button>
                        @endif
                        @if ($pi_pa)
                            <button type="button" class="pi-ai-chip" data-pi-add-product="">{{ __('padd.open') }}</button>
                        @endif
                        @if ($pi_pb)
                            <button type="button" class="pi-ai-chip" data-pi-record-purchase="">{{ __('pbuy.open') }}</button>
                        @endif
                        @if ($pi_rp)
                            <button type="button" class="pi-ai-chip" data-pi-receive-payment="">{{ __('prcv.open') }}</button>
                        @endif
                        @if ($pi_xp)
                            <button type="button" class="pi-ai-chip" data-pi-record-expense="">{{ __('pexp.open') }}</button>
                        @endif
                        @if ($pi_pp)
                            <button type="button" class="pi-ai-chip" data-pi-pay-supplier="">{{ __('ppay.open') }}</button>
                        @endif
                        @if ($pi_sc)
                            <button type="button" class="pi-ai-chip" data-pi-check-stock="">{{ __('pstk.open') }}</button>
                        @endif
                        @if ($pi_cp)
                            <button type="button" class="pi-ai-chip" data-pi-change-price="">{{ __('pprc.open') }}</button>
                        @endif
                    </div>
                </div>
                <form class="pi-ai-form" id="pi_ai_form">
                    <textarea id="pi_ai_q" rows="1" maxlength="600" placeholder="{{ __('ai.placeholder') }}" aria-label="{{ __('ai.placeholder') }}"></textarea>
                    <button type="submit" id="pi_ai_send" aria-label="{{ __('ai.send') }}"><i class="fas fa-paper-plane" aria-hidden="true"></i></button>
                </form>
                <div class="pi-ai-foot"><span id="pi_ai_left"></span> · @lang('ai.note')</div>
            </div>
        @endif
        @if ($pi_flows)
            @include('layouts.partials.assistant_styles')
        @endif
        @if ($pi_fi)
            @include('layouts.partials.invoice_finder')
        @endif
        @if ($pi_fp)
            @include('layouts.partials.product_finder')
        @endif
        @if ($pi_pa)
            @include('layouts.partials.product_assistant')
        @endif
        @if ($pi_pb)
            @include('layouts.partials.purchase_assistant')
        @endif
        @if ($pi_rp)
            @include('layouts.partials.receive_payment', ['side' => 'customer'])
        @endif
        @if ($pi_xp)
            @include('layouts.partials.expense_assistant')
        @endif
        @if ($pi_pp)
            @include('layouts.partials.receive_payment', ['side' => 'supplier'])
        @endif
        @if ($pi_sc || $pi_cp)
            @include('layouts.partials.stock_price_assistant', ['sp_stock' => $pi_sc, 'sp_price' => $pi_cp])
        @endif
        <div class="pi-act-list" id="pi_act_list"></div>
        @if ($pi_rep)
            {{-- PosInnova: the reports, one tap away (App\Utils\HomeReports); open or closed is remembered on this device --}}
            <details class="pi-act-rep" id="pi_act_rep">
                <summary><i class="fas fa-chart-pie" aria-hidden="true"></i> @lang('home_reports.title') <i class="fas fa-chevron-down pi-act-rep-caret" aria-hidden="true"></i></summary>
                <div class="pi-act-rep-grid">
                    @foreach ($pi_rep as $t)
                        <a href="{{ $t['url'] }}" data-key="{{ $t['key'] }}" title="{{ $t['sub'] }}"><i class="fas {{ $t['icon'] }}" aria-hidden="true"></i><span>{{ $t['name'] }}</span>@if ($t['badge'])<em>{{ $t['badge'] }}</em>@endif</a>
                    @endforeach
                </div>
            </details>
            <script>
                (function () {
                    var d = document.getElementById('pi_act_rep');
                    try { if (localStorage.getItem('pi_act_rep') === '1') { d.open = true; } } catch (e) {}
                    d.addEventListener('toggle', function () { try { localStorage.setItem('pi_act_rep', d.open ? '1' : '0'); } catch (e) {} });
                })();
            </script>
        @endif
        @if (count($pi_links))
            <div class="pi-act-foot">
                @foreach ($pi_links as [$href, $icon, $text])
                    <a href="{{ $href }}"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $text }}</a>
                @endforeach
            </div>
        @endif
    </section>
    <form method="POST" id="pi_act_call" hidden>@csrf</form>

    <script>
    (function () {
        var root = document.getElementById('pi_act');
        if (! root) { return; }
        // a wide-screen tab (iframe): the top window already shows it, chimes and polls
        try { if (window.self !== window.top) { root.remove(); return; } } catch (e) { root.remove(); return; }
        var D = @json($pi_act);
        var L = @json($pi_actl);
        var URL_LIST = @json(url('activity'));
        var POS = @json($pi_pos);
        var POLL_MS = 5000, REMIND_MS = 180000, BOX = 68, PEEK_MS = 6000;
        var $ = function (id) { return document.getElementById(id); };
        var btn = $('pi_act_btn'), badge = $('pi_act_badge'), panel = $('pi_act_panel'), back = $('pi_act_back'), list = $('pi_act_list'), peek = $('pi_act_peek');
        var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
        var fill = function (t, o) { return String(t).replace(/:(\w+)/g, function (m, k) { return o[k] !== undefined ? o[k] : m; }); };
        var ls = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } } };
        var ss = { get: function (k, d) { try { var v = sessionStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
                   set: function (k, v) { try { sessionStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } } };

        /* ------------------------------------------------ sound (one for everything) */
        if (ls.get('pi_act_mute') === null && (ls.get('pi_appt_mute') === '1' || ls.get('pi_wait_mute') === '1')) { ls.set('pi_act_mute', '1'); }
        var muted = function () { return ls.get('pi_act_mute') === '1'; };
        var audio = null, lastChime = ss.get('pi_act_chime', 0);
        function chime() {
            lastChime = Date.now(); ss.set('pi_act_chime', lastChime);
            root.setAttribute('data-chimed', String(lastChime));
            if (muted()) { return; }
            try {
                audio = audio || new (window.AudioContext || window.webkitAudioContext)();
                if (audio.state === 'suspended') { audio.resume(); }
                [0, 0.35, 0.9, 1.25].forEach(function (at, i) {
                    var o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime + at;
                    o.type = 'sine'; o.frequency.value = i % 2 ? 660 : 880;
                    g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.6, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.3);
                    o.connect(g); g.connect(audio.destination); o.start(t); o.stop(t + 0.32);
                });
            } catch (e) { /* no sound on this browser */ }
            try { if (navigator.vibrate && (! navigator.userActivation || navigator.userActivation.hasBeenActive)) { navigator.vibrate([300, 150, 300]); } } catch (e) { /* ignore */ }
        }
        ['click', 'keydown', 'touchstart'].forEach(function (ev) {
            document.addEventListener(ev, function () {
                try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); if (audio.state === 'suspended') { audio.resume(); } } catch (e) { /* ignore */ }
            }, { once: true, passive: true });
        });
        function muteLabel() { $('pi_act_mute').textContent = muted() ? L.sound_off : L.sound_on; }
        $('pi_act_mute').addEventListener('click', function () { ls.set('pi_act_mute', muted() ? '0' : '1'); muteLabel(); if (! muted()) { chime(); } });

        var baseTitle = document.title, flash = null, flashN = 0;
        function titleFlash(n) {
            if (n === flashN) { return; }
            flashN = n; clearInterval(flash); flash = null; document.title = baseTitle;
            if (! n) { return; }
            var on = false, t = fill(L.flash, { n: n });
            flash = setInterval(function () { on = ! on; document.title = on ? t : baseTitle; }, 1000);
        }

        /* ------------------------------------------------ where it sits (drag, snap, remembered) */
        // the POS screen keeps its own spot: by default the empty top-right corner of its header, clear of the cart and the products
        // the phone till (html.pi-ph-on) keeps a spot of its own, between its top bar and its bottom bar
        var phTill = function () { return POS && document.documentElement.classList.contains('pi-ph-on'); };
        var keys = function () {
            return phTill() ? { r: 'pi_act_ph_right', y: 'pi_act_ph_y' } : (POS ? { r: 'pi_act_pos_right', y: 'pi_act_pos_y' } : { r: 'pi_act_right', y: 'pi_act_y' });
        };
        var pos;
        function loadPos() {
            var k = keys();
            pos = { right: ls.get(k.r) !== '0', y: parseFloat(ls.get(k.y)) };
            if (! (pos.y >= 0 && pos.y <= 0.95)) { pos.y = phTill() ? 0.95 : (POS ? 0 : 0.72); }   // phone till: just above the bottom bar
        }
        loadPos();
        function bounds() {
            var cs = getComputedStyle(document.documentElement);
            var ticker = parseInt(cs.getPropertyValue('--posinnova-ticker-h'), 10) || 0;
            var st = document.getElementById('pi-status'); var sh = st && st.offsetParent !== null ? st.offsetHeight : 0;
            if (phTill()) {   // clear of the till's top bar (60px) and its bottom bar with the total (84px)
                return { top: 64, bottom: Math.max(64, window.innerHeight - BOX - 92) };
            }
            return { top: 8, bottom: Math.max(8, window.innerHeight - BOX - 8 - ticker - sh) };
        }
        var clamp = function (v, a, b) { return Math.min(Math.max(v, a), b); };
        function place() {
            var b = bounds();
            root.style.top = clamp(pos.y * window.innerHeight, b.top, b.bottom) + 'px';
            var edge = window.innerWidth < 768 ? 4 : 18;   // off the page's scrollbar on a computer
            root.style.left = (pos.right ? window.innerWidth - BOX - edge : edge) + 'px';
            root.style.right = 'auto';
            root.classList.toggle('pi-act-left', ! pos.right);
            if (! panel.hidden) { placePanel(); }
        }
        window.addEventListener('resize', place);
        // the till switches between phone and computer view: the bubble goes to that view's spot
        if (POS && window.MutationObserver) {
            var wasPh = phTill();
            new MutationObserver(function () {
                if (phTill() !== wasPh) { wasPh = phTill(); loadPos(); place(); }
            }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        }

        var drag = null, dragged = false;
        btn.addEventListener('pointerdown', function (e) {
            if (e.button) { return; }
            drag = { x: e.clientX, y: e.clientY, l: root.offsetLeft, t: root.offsetTop, moved: false };
            try { btn.setPointerCapture(e.pointerId); } catch (er) { /* ignore */ }
        });
        btn.addEventListener('pointermove', function (e) {
            if (! drag) { return; }
            var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
            if (! drag.moved && Math.sqrt(dx * dx + dy * dy) < 6) { return; }
            drag.moved = true; root.classList.add('pi-act-drag'); hidePeek();
            var b = bounds();
            root.style.left = clamp(drag.l + dx, 0, window.innerWidth - BOX) + 'px';
            root.style.top = clamp(drag.t + dy, b.top, b.bottom) + 'px';
        });
        function endDrag() {
            if (! drag) { return; }
            if (drag.moved) {
                pos.right = root.offsetLeft + BOX / 2 > window.innerWidth / 2;
                pos.y = clamp(root.offsetTop / window.innerHeight, 0, 0.95);
                var k = keys();
                ls.set(k.r, pos.right ? '1' : '0'); ls.set(k.y, pos.y.toFixed(4));
                dragged = true; root.classList.remove('pi-act-drag'); place();
            }
            drag = null;
        }
        btn.addEventListener('pointerup', endDrag);
        btn.addEventListener('pointercancel', endDrag);
        // a link of the page under the bubble: once the bubble has moved, the browser would drag that link instead and stop us
        document.addEventListener('dragstart', function (e) { if (drag) { e.preventDefault(); } }, true);
        btn.addEventListener('click', function () {
            if (dragged) { dragged = false; return; }
            if (panel.hidden) { openPanel(); } else { closePanel(); }
        });

        /* ------------------------------------------------ the panel */
        var phone = function () { return window.innerWidth < 768; };
        function placePanel() {
            if (phone()) { panel.style.left = panel.style.right = panel.style.top = panel.style.bottom = ''; return; }
            var w = Math.min(panel.classList.contains('pi-flow-on') || panel.classList.contains('pi-pa-on') || panel.classList.contains('pi-pb-on') ? 420 : 360, window.innerWidth - 24), h = panel.offsetHeight || 420;
            var r = root.getBoundingClientRect();
            var left = pos.right ? r.left - w - 6 : r.right + 6;
            left = clamp(left, 12, window.innerWidth - w - 12);
            var top = clamp(r.top + r.height / 2 - h / 2, 12, window.innerHeight - h - 12);
            panel.style.left = left + 'px'; panel.style.top = top + 'px'; panel.style.right = 'auto'; panel.style.bottom = 'auto';
        }
        var foldTiles = function () {};   // set below, when there are helpers
        function openPanel() {
            hidePeek(); foldTiles();
            panel.hidden = false; back.hidden = ! phone();
            btn.setAttribute('aria-expanded', 'true');
            muteLabel(); placePanel();
            setTimeout(function () { var f = panel.querySelector('.pi-act-go') || $('pi_act_close'); if (f) { f.focus(); } }, 30);
            poll(true);
        }
        function closePanel(focusBack) {
            if (panel.hidden) { return; }
            panel.hidden = true; back.hidden = true;
            btn.setAttribute('aria-expanded', 'false');
            if (focusBack !== false) { btn.focus(); }
        }
        $('pi_act_close').addEventListener('click', function () { closePanel(); });
        back.addEventListener('click', function () { closePanel(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && ! panel.hidden && ! document.documentElement.classList.contains('pi-rv-open')) { closePanel(); } });
        document.addEventListener('pointerdown', function (e) {
            if (panel.hidden || panel.contains(e.target) || root.contains(e.target)) { return; }
            if (e.target.closest && e.target.closest('#pi_rv')) { return; }
            closePanel(false);
        }, true);

        /* ------------------------------------------------ the list */
        // (as classes they are prefixed pi-g-: a bare "progress" is Bootstrap's 20px progress bar and cut the rows)
        var GROUPS = ['now', 'unfinished', 'progress', 'remind'];
        var here = location.pathname + location.search;
        var samePage = function (u) { try { var x = new URL(u, location.href); return x.pathname + x.search === here; } catch (e) { return false; } };
        var items = [];

        function rowHtml(it, i) {
            var act = '';
            if (it.action === 'review' || it.action === 'ring' || it.action === 'pos_panel' || it.action === 'room') {
                act = '<button type="button" class="pi-act-go" data-i="' + i + '">' + esc(it.label) + '</button>';
            } else if (it.action === 'call') {
                act = '<button type="button" class="pi-act-go" data-i="' + i + '" data-url="' + esc(it.url) + '"><i class="fas fa-door-open" aria-hidden="true"></i>&nbsp;' + esc(it.label) + '</button>';
            } else if (it.url) {
                act = '<a class="pi-act-go' + (it.kind === 'waiting' ? ' alt' : '') + '" href="' + esc(it.url) + '">' + esc(it.label) + '</a>';
            }
            if (it.snooze) {
                act = '<span class="pi-act-acts">' + act + '<button type="button" class="pi-act-later" data-later="' + esc(it.key) + '" title="' + esc(L.later_title) + '">' + esc(L.later) + '</button></span>';
            }
            return '<div class="pi-act-row pi-g-' + esc(it.group) + '" data-key="' + esc(it.key) + '" data-kind="' + esc(it.kind) + '">'
                + '<span class="pi-act-ic" style="background:' + esc(it.color) + '22;color:' + esc(it.color) + '"><i class="fas ' + esc(it.icon) + '" aria-hidden="true"></i></span>'
                + '<span class="pi-act-tx"><b>' + esc(it.title) + (it.tag ? '<span class="pi-act-tag">' + esc(it.tag) + '</span>' : '') + '</b><small>' + esc(it.sub) + '</small></span>'
                + act + '</div>';
        }

        function doAction(it) {
            if (it.action === 'review') {
                closePanel(false);
                if (window.piApptReview && document.getElementById('pi_rv') && window.piApptReview(it.id, false)) { return; }
                location.href = L.diary;
            } else if (it.action === 'call') {
                var f = $('pi_act_call'); f.action = it.url; f.submit();
            } else if (it.action === 'ring') {
                // an E-Ride order: on the POS it is rung up right here; elsewhere the POS opens with it
                closePanel(false);
                var pos = hook('chPos');
                if (pos && pos.chPos.ring(it.id, it.loc)) { return; }
                location.href = it.url;
            } else if (it.action === 'pos_panel') {
                closePanel(false);
                var pp = hook('chPos');
                if (pp && pp.chPos.open(it.loc)) { return; }
                location.href = it.url;
            } else if (it.action === 'room') {
                // an E-Ride hotel request: answered on the hotel home (an open hotel tab is used as it is)
                closePanel(false);
                var h = hook('htEr');
                if (h && h.htEr.show(it.id)) { return; }
                location.href = it.url;
            }
        }
        // A screen's hook (window.chPos on the POS, window.htEr on the hotel home): on this page, or on a
        // screen open in a tab of the desktop workspace (that tab is brought forward).
        function hook(name) {
            if (window[name]) { return window; }
            var frames = document.querySelectorAll('iframe');
            for (var i = 0; i < frames.length; i++) {
                try {
                    var w = frames[i].contentWindow;
                    if (w && w[name]) {
                        if (window.PI_DESK && window.PI_DESK.focus) { window.PI_DESK.focus(w); }
                        return w;
                    }
                } catch (e) { /* not ours */ }
            }
            return null;
        }
        // a reminder put off until tomorrow (this device)
        var today = function () { var d = new Date(); return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate(); };
        var snoozed = function () { try { var m = JSON.parse(ls.get('pi_act_later') || '{}'); return m && typeof m === 'object' ? m : {}; } catch (e) { return {}; } };
        var lastData = null;
        list.addEventListener('click', function (e) {
            var l = e.target.closest('button.pi-act-later');
            if (l) {
                var m = snoozed(), t = today();
                Object.keys(m).forEach(function (k) { if (m[k] !== t) { delete m[k]; } });
                m[l.getAttribute('data-later')] = t;
                ls.set('pi_act_later', JSON.stringify(m));
                render(lastData);
                return;
            }
            var b = e.target.closest('button.pi-act-go');
            if (b) { doAction(items[+b.getAttribute('data-i')]); }
        });

        var seen = ss.get('pi_act_seen', []), peekTimer = null;
        function hidePeek() { clearTimeout(peekTimer); peek.hidden = true; }
        function showPeek(it) {
            if (! panel.hidden) { return; }
            peek.querySelector('b').textContent = it.peek || L.title;
            peek.querySelector('span').textContent = it.title;
            peek.hidden = false;
            clearTimeout(peekTimer); peekTimer = setTimeout(hidePeek, PEEK_MS);
        }
        peek.addEventListener('click', function () { hidePeek(); openPanel(); });

        function render(d) {
            if ((! d || d.on === false) && L.keep) { d = { items: [], needs: 0, total: 0 }; }
            if (! d || d.on === false) { root.hidden = true; closePanel(false); titleFlash(0); return; }
            lastData = d;
            var later = snoozed(), t = today();
            items = (d.items || []).filter(function (it) { return ! (it.kind === 'resume' && it.url && samePage(it.url)) && ! (it.snooze && later[it.key] === t); });
            var now = items.filter(function (it) { return it.group === 'now'; });
            var n = now.length, total = items.length;
            // reminders only, none left: no bubble at all
            if (L.remind_only && ! total) { root.hidden = true; closePanel(false); titleFlash(0); return; }
            root.hidden = false;
            root.classList.toggle('pi-act-hot', n > 0);
            badge.hidden = total === 0;
            badge.textContent = n > 0 ? n : total;
            badge.classList.toggle('hot', n > 0);
            root.setAttribute('data-needs', String(n)); root.setAttribute('data-total', String(total));
            btn.setAttribute('aria-label', L.btn + (n > 0 ? ' · ' + fill(L.btn_needs, { n: n }) : (total ? ' · ' + fill(L.btn_total, { n: total }) : '')));

            if (! total) {
                list.innerHTML = '<div class="pi-act-empty"><i class="fas fa-check-circle" aria-hidden="true"></i>' + esc(L.empty) + '</div>';
            } else {
                var html = '';
                GROUPS.forEach(function (g) {
                    var rows = '';
                    items.forEach(function (it, i) { if (it.group === g) { rows += rowHtml(it, i); } });
                    if (rows) { html += '<div class="pi-act-g pi-g-' + g + '">' + esc(L['g_' + g]) + '</div>' + rows; }
                });
                list.innerHTML = html;
            }
            if (! panel.hidden) { placePanel(); }

            // something new that needs you: chime + peek; a reminder while it waits
            var keys = now.map(function (it) { return it.key; });
            var fresh = now.filter(function (it) { return seen.indexOf(it.key) < 0; });
            if (fresh.length) { chime(); showPeek(fresh[0]); }
            else if (n && Date.now() - lastChime > REMIND_MS) { chime(); }
            seen = keys; ss.set('pi_act_seen', keys);
            titleFlash(n);
        }

        // PosInnova: the server says how often (5 s for live work, 30 s for reminders only); a failed or
        // stalled request waits longer each time (up to a minute) instead of asking every few seconds.
        var inflight = false, lastPoll = 0, every = POLL_MS, fails = 0;
        function gap() { return fails ? Math.min(every * Math.pow(2, fails), 60000) : every; }
        function poll(force) {
            if (document.hidden || inflight) { return; }
            if (! force && Date.now() - lastPoll < gap()) { return; }
            inflight = true; lastPoll = Date.now();
            var x = new XMLHttpRequest();
            x.open('GET', URL_LIST);
            x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            x.setRequestHeader('Accept', 'application/json');
            x.onload = function () {
                inflight = false;
                if (x.status !== 200) { fails++; return; }
                try {
                    var data = JSON.parse(x.responseText);
                    fails = 0;
                    if (data && data.poll) { every = Math.max(3000, data.poll * 1000); }
                    render(data);
                } catch (e) { fails++; /* not JSON: signed out */ }
            };
            x.onerror = function () { inflight = false; fails++; };
            // PosInnova: a stalled request used to keep "inflight" set forever, silently ending the alerts.
            x.timeout = 20000;
            x.ontimeout = function () { inflight = false; fails++; };
            x.send();
        }
        window.piActivityRefresh = function () { poll(true); };
        window.piActivityOpen = function () { if (panel.hidden) { openPanel(); } };
        window.piActivityPlace = function () { if (! panel.hidden) { placePanel(); } };
        // the helpers' buttons ("Add a product", "Receive a payment"…) as a grid of tiles at the top of the panel
        (function () {
            var bs = [].slice.call(panel.querySelectorAll('.pi-pa-open'));
            if (bs.length < 2) { return; }
            var g = document.createElement('div'); g.className = 'pi-qa'; g.id = 'pi_qa';
            bs[0].parentNode.insertBefore(g, bs[0]);
            bs.forEach(function (b) { g.appendChild(b); });
            // always folded when the bubble opens, so the activity list shows first; the bar opens them, nothing is remembered
            var t = document.createElement('button'); t.type = 'button'; t.className = 'pi-qa-tog'; t.id = 'pi_qa_tog';
            t.setAttribute('aria-controls', 'pi_qa');
            t.innerHTML = '<i class="fas fa-bolt" aria-hidden="true"></i><span></span><i class="fas fa-chevron-down pi-qa-chev" aria-hidden="true"></i>';
            t.querySelector('span').textContent = String(L.qa || '').replace(':n', bs.length);
            g.parentNode.insertBefore(t, g);
            var setOpen = function (on) {
                g.hidden = ! on; t.setAttribute('aria-expanded', on ? 'true' : 'false');
                if (typeof placePanel === 'function' && ! panel.hidden) { placePanel(); }
            };
            foldTiles = function () { if (! g.hidden) { setOpen(false); } };
            setOpen(false);
            t.addEventListener('click', function () { setOpen(g.hidden); });
        })();
        window.addEventListener('pi:activity', function () { poll(true); });

        place();
        render(D);
        if (D && D.poll) { every = Math.max(3000, D.poll * 1000); }
        setInterval(poll, 1000); // checks every second; asks only when gap() has passed
        document.addEventListener('visibilitychange', function () { if (! document.hidden) { poll(true); } });
        window.addEventListener('focus', function () { poll(); });
    })();
    </script>
    @if ($pi_ai)
    <script>
    /* PosInnova: the AI assistant's chat in the bubble. window.piAsk(question, page) opens it and asks (the report
       pages' "Explain with AI"). The conversation is kept for this tab (sessionStorage). */
    (function () {
        var L = {!! json_encode(['chat_title' => __('ai.chat_title'), 'thinking' => __('ai.thinking'), 'see' => __('ai.see'), 'left' => __('ai.left'), 'network' => __('ai.err_network')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
        var URL_ASK = {!! json_encode(url('ai/ask')) !!};
        var panel = document.getElementById('pi_act_panel'), view = document.getElementById('pi_ai_view'), msgs = document.getElementById('pi_ai_msgs');
        var form = document.getElementById('pi_ai_form'), q = document.getElementById('pi_ai_q'), send = document.getElementById('pi_ai_send');
        var KEY = 'pi_ai_chat', busy = false, chat = [];
        try { chat = JSON.parse(sessionStorage.getItem(KEY) || '[]') || []; } catch (e) { chat = []; }
        var save = function () { try { sessionStorage.setItem(KEY, JSON.stringify(chat.slice(-20))); } catch (e) {} };
        var esc = function (s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; };
        var scroll = function () { msgs.scrollTop = msgs.scrollHeight; };
        function bubble(m) {
            var el = document.createElement('div');
            el.className = 'pi-ai-m ' + m.role + (m.err ? ' err' : '');
            if (m.role === 'me' || m.err) { el.textContent = m.text; } else { el.innerHTML = m.html; }
            if (m.links && m.links.length) {
                var ln = document.createElement('div'); ln.className = 'pi-ai-links';
                m.links.forEach(function (l) {
                    var a = document.createElement('a'); a.href = l[1]; a.textContent = l[0] + ' →';
                    // a document ("Open invoice 297") opens in the same window the lists use, over the page
                    if (l[2] === 'modal') { a.className = 'btn-modal pi-ai-doc'; a.setAttribute('data-href', l[1]); a.setAttribute('data-container', '.view_modal'); }
                    ln.appendChild(a);
                });
                el.appendChild(ln);
            }
            msgs.appendChild(el);
            if (m.follow && m.follow.length) {
                var f = document.createElement('div'); f.className = 'pi-ai-sugg pi-ai-follow';
                m.follow.forEach(function (t) { var b = document.createElement('button'); b.type = 'button'; b.className = 'pi-ai-chip'; b.textContent = t; f.appendChild(b); });
                msgs.appendChild(f);
            }
        }
        function draw() {
            [].slice.call(msgs.querySelectorAll('.pi-ai-m, .pi-ai-follow')).forEach(function (x) { x.remove(); });
            document.getElementById('pi_ai_sugg').hidden = chat.length > 0;
            msgs.querySelector('.pi-ai-intro').hidden = chat.length > 0;
            chat.forEach(bubble);
            scroll();
        }
        var title = document.getElementById('pi_act_title'), title0 = title.textContent;
        function show() {
            panel.classList.add('pi-ai-on'); view.hidden = false; title.textContent = L.chat_title;
            draw(); setTimeout(function () { q.focus(); }, 30);
        }
        function hide() { panel.classList.remove('pi-ai-on'); view.hidden = true; title.textContent = title0; }
        function setLeft(n) { if (typeof n === 'number') { document.getElementById('pi_ai_left').textContent = L.left.replace(':n', n); } }
        function ask(text, page) {
            text = (text || '').trim();
            if (! text || busy) { return; }
            // "record a purchase / I bought…": the purchase flow, filled from what was said
            // "Pay a supplier", "Record an expense", "Receive a payment" (before the purchase words: "paid" is in all)
            if (window.piPaySupplier && /\b(pay|paid|paying)\b[^.?!]{0,25}\b(a\s+|the\s+|my\s+|our\s+)?suppliers?\b|\bsupplier\s+payment\b|\b(payer|pay[ée])\b[^.?!]{0,25}\b(un\s+|le\s+|mon\s+|notre\s+)?fournisseurs?\b|\bpaiement\b[^.?!]{0,20}\bfournisseur/i.test(text)) {
                hide(); window.piPaySupplier(); return;
            }
            // "Check stock", "Change a price"
            if (window.piChangePrice && /\b(change|update|set|raise|increase|reduce|lower)\b[^.?!]{0,25}\b(the\s+|a\s+)?(selling\s+)?prices?\b|\b(changer|modifier|augmenter|baisser|r[ée]duire)\b[^.?!]{0,25}\b(le\s+|un\s+)?prix\b/i.test(text)) {
                hide(); window.piChangePrice(); return;
            }
            if (window.piCheckStock && /\b(check|correct|fix|adjust)\b[^.?!]{0,20}\bstock\b|\bhow\s+many\b[^.?!]{0,40}\b(do\s+(i|we)\s+have|left|in\s+stock)\b|\b(v[ée]rifier|corriger|ajuster)\b[^.?!]{0,20}\b(le\s+)?stock\b|\bcombien\b[^.?!]{0,40}\b(en\s+stock|reste)\b/i.test(text)) {
                hide(); window.piCheckStock(); return;
            }
            if (window.piRecordExpense && /\b(record|add|enter|new|register)\b[^.?!]{0,25}\bexpenses?\b|\bi\s+(have\s+)?spent\b|\b(enregistr|ajout|nouvel)\w*[^.?!]{0,25}\bd[ée]penses?\b|\bj['’]ai\s+d[ée]pens/i.test(text)) {
                hide(); window.piRecordExpense(); return;
            }
            if (window.piReceivePayment && /\b(receive|record|take|enter)\b[^.?!]{0,25}\b(a\s+)?(payment|money|debt)\b|\bcustomer\b[^.?!]{0,30}\b(paid|pays|is paying)\b|\b(recevoir|encaisser|enregistrer)\b[^.?!]{0,25}\b(un\s+)?(paiement|règlement|dette)\b|\bclient\b[^.?!]{0,30}\ba\s+(payé|réglé)\b/i.test(text)) {
                hide(); window.piReceivePayment(); return;
            }
            if (window.piRecordPurchase && /\b(record|add|enter|new|register)\b[^.?!]{0,30}\bpurchases?\b|\bi\s+(have\s+)?(bought|purchased)\b|\b(enregistr|ajout|nouvel)\w*[^.?!]{0,30}\bachats?\b|\bj['’]ai\s+achet/i.test(text)) {
                hide(); window.piRecordPurchase(text); return;
            }
            // "add / create a (new) product…": the guided flow, filled from what was said
            if (window.piAddProduct && /\b(add|create|register|new)\b[^.?!]{0,40}\b(product|item|medicine|drug)s?\b|\b(ajout|cr[ée]|enregistr|nouveau|nouvel)\w*[^.?!]{0,40}\b(produit|article|m[ée]dicament)s?\b/i.test(text)) {
                hide(); window.piAddProduct(text); return;
            }
            busy = true; send.disabled = true;
            var prev = null;
            for (var i = chat.length - 1; i >= 0; i--) { if (chat[i].role === 'ai' && ! chat[i].err) { prev = chat[i]; break; } }
            chat.push({role: 'me', text: text}); save(); draw();
            var wait = document.createElement('div'); wait.className = 'pi-ai-m ai pi-ai-wait';
            wait.innerHTML = '<span class="pi-ai-dots"><i></i><i></i><i></i></span> ' + esc(L.thinking);
            msgs.appendChild(wait); scroll();
            var x = new XMLHttpRequest();
            x.open('POST', URL_ASK);
            x.setRequestHeader('Content-Type', 'application/json');
            x.setRequestHeader('Accept', 'application/json');
            x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            var tok = document.querySelector('meta[name="csrf-token"]');
            if (tok) { x.setRequestHeader('X-CSRF-TOKEN', tok.getAttribute('content')); }
            x.timeout = 60000;
            var done = function (r) {
                busy = false; send.disabled = false;
                if (wait.parentNode) { wait.remove(); }
                if (r && r.ok) {
                    chat.push({role: 'ai', html: r.html, text: r.text, links: r.links || [], follow: r.follow_up || []});
                } else {
                    chat.push({role: 'ai', err: true, text: (r && r.message) || L.network});
                }
                if (r) { setLeft(r.left); }
                save(); draw();
            };
            x.onload = function () { var r = null; try { r = JSON.parse(x.responseText); } catch (e) {} done(r); };
            x.onerror = x.ontimeout = function () { done(null); };
            // the last three exchanges, and the page (address with its period and location) the question is asked from
            var history = [];
            for (var k = 0; k < chat.length - 1; k++) {
                if (chat[k].role === 'me' && chat[k + 1] && chat[k + 1].role === 'ai' && ! chat[k + 1].err) { history.push({q: chat[k].text, a: chat[k + 1].text}); }
            }
            x.send(JSON.stringify({question: text, page: page || document.title, url: location.pathname + location.search, history: history.slice(-3),
                prev_q: prev ? (chat[chat.indexOf(prev) - 1] || {}).text : '', prev_a: prev ? prev.text : ''}));
        }
        document.getElementById('pi_ai_open').addEventListener('click', show);
        document.getElementById('pi_ai_back').addEventListener('click', hide);
        document.getElementById('pi_ai_new').addEventListener('click', function () { chat = []; save(); draw(); q.focus(); });
        form.addEventListener('submit', function (e) { e.preventDefault(); var t = q.value; q.value = ''; ask(t); });
        q.addEventListener('keydown', function (e) { if (e.key === 'Enter' && ! e.shiftKey) { e.preventDefault(); form.dispatchEvent(new Event('submit', {cancelable: true})); } });
        msgs.addEventListener('click', function (e) { var c = e.target.closest && e.target.closest('.pi-ai-chip'); if (c && ! [].some.call(c.attributes, function (a) { return a.name.indexOf('data-pi-') === 0; })) { ask(c.textContent); } });
        window.piAsk = function (text, page) {
            if (window.piActivityOpen) { window.piActivityOpen(); }
            show();
            if (text) { ask(text, page); }
        };
        // a page can carry buttons that open the assistant: <button data-pi-ask="question" data-pi-page="growth">
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('[data-pi-ask]');
            if (b) { e.preventDefault(); window.piAsk(b.getAttribute('data-pi-ask'), b.getAttribute('data-pi-page')); }
        });
        document.documentElement.classList.add('pi-ai-ready');
    })();
    </script>
    @endif
@endif
