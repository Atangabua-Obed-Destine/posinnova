{{-- PosInnova: after a sale or a payment, the customer's WhatsApp message (App\Utils\CustomerWhatsApp):
     "it went" for the ones sent by the business's number, else a "Send on WhatsApp" card (WhatsApp opens with
     the message ready). Fed by the `pi_wa` of any JSON answer, the bubble's payment, or the next page. --}}
@php
    $cw_flash = session('pi_wa');
    $cw_bid = (int) session('user.business_id');
    $cw_on = $cw_flash || ($cw_bid && \App\Utils\CustomerWhatsApp::on($cw_bid));
@endphp
@if ($cw_on)
<style>
    #cw_wrap { position: fixed; left: 16px; bottom: 16px; z-index: 2000; display: flex; flex-direction: column; gap: 8px; max-width: min(360px, calc(100vw - 32px)); }
    #cw_wrap[hidden] { display: none !important; }
    .cw-card { background: #fff; border: 1px solid #bbf7d0; border-left: 5px solid #16a34a; border-radius: 10px; box-shadow: 0 8px 24px rgba(0,0,0,.18); padding: 10px 12px; display: flex; gap: 10px; align-items: flex-start; font-size: 14px; color: #14532d; }
    .cw-card .cw-ic { font-size: 26px; color: #16a34a; line-height: 1; margin-top: 2px; }
    .cw-card .cw-body { flex: 1; min-width: 0; }
    .cw-card .cw-t { font-weight: 600; color: #111827; overflow-wrap: anywhere; }
    .cw-card .cw-to { font-size: 12px; color: #6b7280; margin-top: 1px; }
    .cw-card .cw-go { display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; background: #16a34a; color: #fff !important; border-radius: 8px; padding: 9px 14px; font-weight: 700; text-decoration: none !important; min-height: 40px; }
    .cw-card .cw-go:hover { background: #15803d; }
    .cw-card .cw-x { background: none; border: 0; color: #6b7280; font-size: 20px; line-height: 1; padding: 2px 6px; min-width: 32px; min-height: 32px; cursor: pointer; }
    .cw-card.cw-auto { border-left-color: #22c55e; }
    @media (max-width: 767px) { #cw_wrap { bottom: 84px; left: 10px; max-width: calc(100vw - 96px); } }  /* leaves the activity bubble free */
</style>
<div id="cw_wrap" hidden aria-live="polite"></div>
<script>
    (function () {
        var CLOSE = @json(__('custwa.close'));
        var wrap = document.getElementById('cw_wrap');
        if (!wrap) { return; }

        function el(tag, cls, text) {
            var e = document.createElement(tag);
            if (cls) { e.className = cls; }
            if (text) { e.textContent = text; }
            return e;
        }
        function drop(card) {
            if (card && card.parentNode) { card.parentNode.removeChild(card); }
            if (!wrap.children.length) { wrap.hidden = true; }
        }
        function show(items) {
            if (!items || !items.length) { return; }
            wrap.innerHTML = '';   // a new sale replaces the cards of the last one
            items.forEach(function (it) {
                var card = el('div', 'cw-card' + (it.mode === 'auto' ? ' cw-auto' : ''));
                card.setAttribute('data-kind', it.kind || '');
                card.setAttribute('data-mode', it.mode || '');
                var ic = el('i', 'fab fa-whatsapp cw-ic');
                ic.setAttribute('aria-hidden', 'true');
                card.appendChild(ic);
                var body = el('div', 'cw-body');
                body.appendChild(el('div', 'cw-t', it.text || ''));
                if (it.to) { body.appendChild(el('div', 'cw-to', it.to)); }
                if (it.mode === 'link' && it.link) {
                    var a = el('a', 'cw-go');
                    a.href = it.link;
                    a.target = '_blank';
                    a.rel = 'noopener';
                    var ai = el('i', 'fab fa-whatsapp');
                    a.appendChild(ai);
                    a.appendChild(document.createTextNode(' ' + (it.button || 'WhatsApp')));
                    a.addEventListener('click', function () { setTimeout(function () { drop(card); }, 400); });
                    body.appendChild(a);
                }
                card.appendChild(body);
                var x = el('button', 'cw-x', '×');
                x.type = 'button';
                x.title = CLOSE;
                x.setAttribute('aria-label', CLOSE);
                x.addEventListener('click', function () { drop(card); });
                card.appendChild(x);
                wrap.appendChild(card);
                if (it.mode === 'auto') { setTimeout(function () { drop(card); }, 8000); }
            });
            wrap.hidden = false;
        }
        window.piCustomerWa = show;

        if (window.jQuery) {
            jQuery(document).ajaxSuccess(function (e, xhr) {
                var j = xhr && xhr.responseJSON;
                if (j && j.pi_wa) { show(j.pi_wa); }
            });
        }
        // the bubble's "Receive a payment" (its own request)
        window.addEventListener('pi:payment-received', function (e) {
            if (e.detail && e.detail.pi_wa) { show(e.detail.pi_wa); }
        });
        @if ($cw_flash)
            show(@json($cw_flash));
        @endif
    })();
</script>
@endif
