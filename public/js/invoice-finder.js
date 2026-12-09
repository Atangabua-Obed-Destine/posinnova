/* PosInnova: "Find an invoice" in the activity bubble (window.PI_FI, layouts/partials/invoice_finder,
   App\Utils\DocumentFinder). Type a number, a name or a phone: results as you type (the latest when empty);
   a tap opens the document in the window the lists use (.view_modal). window.piFindInvoice(q) opens it. */
(function () {
    var C = window.PI_FI;
    var view = document.getElementById('pi_fi_view');
    if (! C || ! view) { return; }
    var L = C.L, panel = document.getElementById('pi_act_panel');
    var q = document.getElementById('pi_fi_q'), res = document.getElementById('pi_fi_res'), head = document.getElementById('pi_fi_head');
    var lbl = document.getElementById('pi_fi_lbl');
    var title = document.getElementById('pi_act_title'), title0 = title ? title.textContent : '';
    var kind = C.kinds[0] || 'sell', timer = null, seq = 0;

    function esc(s) { var x = document.createElement('div'); x.textContent = s == null ? '' : String(s); return x.innerHTML; }
    function t(k, o) { var s = L[k] || k; if (o) { s = s.replace(/:(\w+)/g, function (m, n) { return o[n] !== undefined ? o[n] : m; }); } return s; }
    function fmt(n) {
        if (typeof window.__number_f === 'function') { try { return window.__number_f(n, false); } catch (e) { /* below */ } }
        return Number(n).toLocaleString('en', { maximumFractionDigits: 2 });
    }
    function money(n) { return fmt(n) + (C.currency ? ' ' + C.currency : ''); }
    function when(d) {
        // "2026-12-09 14:05" -> the business's date format if known, else as it is
        if (typeof window.moment === 'function' && window.moment_date_format) {
            try { return window.moment(d, 'YYYY-MM-DD HH:mm').format(window.moment_date_format + ' HH:mm'); } catch (e) { /* below */ }
        }
        return d;
    }

    function row(r) {
        var tag = '';
        if (r.state !== 'final' && r.state !== 'received') {
            tag = '<span class="pi-fi-tag st">' + esc(L['s_' + r.state] || r.state) + '</span>';
        } else if (r.kind === 'sell' || r.kind === 'purchase') {
            tag = r.due <= 0.004 ? '<span class="pi-fi-tag paid">' + esc(L.paid) + '</span>'
                : r.paid > 0.004 ? '<span class="pi-fi-tag part">' + esc(t('partial', { amount: money(r.due) })) + '</span>'
                : '<span class="pi-fi-tag due">' + esc(t('owes', { amount: money(r.due) })) + '</span>';
        }
        var who = r.walk_in ? L.walk_in : r.contact;
        var sub = [when(r.date), r.location, r.phone].filter(Boolean).join(' · ');
        // why it came up, when it is not plain to see: its note, or a payment of that amount
        var why = '';
        if (r.match === 'note' && r.why) {
            why = '<div class="pi-fi-why"><i class="fas fa-sticky-note" aria-hidden="true"></i> ' + esc(r.why) + '</div>';
        } else if (r.match === 'payment' && r.why) {
            why = '<div class="pi-fi-why"><i class="fas fa-money-bill-alt" aria-hidden="true"></i> ' + esc(t('why_payment', { amount: money(r.why.amount), date: when(r.why.date + ' 00:00').replace(/ 00:00$/, '') })) + '</div>';
        }
        // the row opens the document; "Actions" unfolds the list's own menu (App\Utils\ListActions) under it
        return '<div class="pi-fi-item" data-fi-id="' + r.id + '"><div class="pi-fi-line">'
            + '<button type="button" class="pi-fi-row btn-modal" data-href="' + esc(r.open) + '" data-container=".view_modal"' + (r.exact ? ' data-exact="1"' : '') + '>'
            + '<div class="pi-fi-main"><div class="pi-fi-top"><span class="pi-fi-no">' + esc(r.number || ('#' + r.id)) + '</span>'
            + '<span class="pi-fi-who">' + esc(who || '') + '</span></div><div class="pi-fi-sub">' + esc(sub) + '</div>' + why + '</div>'
            + '<div class="pi-fi-side"><div class="pi-fi-amt' + (r.match === 'amount' ? ' hit' : '') + '">' + esc(money(r.total)) + '</div>' + tag + '</div></button>'
            + (r.actions ? '<button type="button" class="pi-fi-actbtn" aria-expanded="false" title="' + esc(L.actions) + '"><i class="fas fa-ellipsis-v" aria-hidden="true"></i><span>' + esc(L.actions) + '</span></button>' : '')
            + '</div>' + (r.actions ? '<ul class="pi-fi-acts" hidden>' + r.actions + '</ul>' : '') + '</div>';
    }

    function search() {
        var my = ++seq, text = q.value.trim();
        head.textContent = L.loading;
        var x = new XMLHttpRequest();
        x.open('GET', C.url + '?' + new URLSearchParams({ q: text, kind: kind }).toString());
        x.setRequestHeader('Accept', 'application/json');
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.timeout = 30000;
        x.onload = function () {
            if (my !== seq) { return; }
            var d = null; try { d = JSON.parse(x.responseText); } catch (e) { d = null; }
            if (! d || ! d.rows) { head.textContent = ''; res.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; return; }
            head.textContent = text === '' ? L.latest : d.more ? t('found_more', { n: d.rows.length }) : t('found', { n: d.rows.length });
            res.innerHTML = d.rows.length ? d.rows.map(row).join('')
                : '<div class="pi-fi-none">' + esc(text === '' ? L.none_latest : t('none', { q: text })) + '</div>';
        };
        x.onerror = x.ontimeout = function () { if (my === seq) { head.textContent = ''; res.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; } };
        x.send();
    }
    function later() { clearTimeout(timer); timer = setTimeout(search, 280); }

    function setKindButtons() {
        [].forEach.call(view.querySelectorAll('[data-fi-kind]'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-fi-kind') === kind ? 'true' : 'false'); });
        var p = kind === 'purchase';
        lbl.textContent = p ? L.search_p : L.search;
        q.placeholder = p ? L.search_p_ph : L.search_ph;
    }
    function setKind(k) {
        kind = k;
        setKindButtons();
        search();
    }

    function show(text) {
        // one helper at a time in the panel: the others (and the chat) are closed
        panel.className.split(/\s+/).forEach(function (c) { if (/^pi-[a-z]+-on$/.test(c)) { panel.classList.remove(c); } });
        [].forEach.call(panel.querySelectorAll('.pi-pa-view, .pi-ai-view'), function (v) { if (v !== view) { v.hidden = true; } });
        panel.classList.add('pi-fi-on', 'pi-flow-on'); view.hidden = false;
        if (title) { title.textContent = L.title; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
        q.value = text || '';
        needs();
        search();
        setTimeout(function () { q.focus(); }, 50);
    }
    function hide() {
        panel.classList.remove('pi-fi-on', 'pi-flow-on'); view.hidden = true;
        if (title) { title.textContent = title0; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
    }
    window.piFindInvoice = function (text) { if (window.piActivityOpen) { window.piActivityOpen(); } show(text); };

    q.addEventListener('input', later);
    q.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault(); clearTimeout(timer);
            // Enter opens the result when there is one, or when the first is that very number
            var rows = res.querySelectorAll('.pi-fi-row');
            if (rows.length === 1 || (rows.length && rows[0].getAttribute('data-exact') === '1')) { rows[0].click(); } else { search(); }
        }
    });
    view.addEventListener('click', function (e) {
        var k = e.target.closest && e.target.closest('[data-fi-kind]');
        if (k) { setKind(k.getAttribute('data-fi-kind')); return; }
        // "Actions": one menu open at a time
        var ab = e.target.closest && e.target.closest('.pi-fi-actbtn');
        if (ab) {
            var item = ab.closest('.pi-fi-item'), ul = item.querySelector('.pi-fi-acts'), open = ul.hidden;
            [].forEach.call(res.querySelectorAll('.pi-fi-acts'), function (u) { u.hidden = true; });
            [].forEach.call(res.querySelectorAll('.pi-fi-actbtn'), function (b) { b.setAttribute('aria-expanded', 'false'); });
            ul.hidden = ! open; ab.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) { ul.scrollIntoView({ block: 'nearest' }); }
            return;
        }
        // an action was chosen: fold its menu (the action itself is done by the page's usual handlers)
        var act = e.target.closest && e.target.closest('.pi-fi-acts a');
        if (act) { setTimeout(function () { var u = act.closest('.pi-fi-acts'); if (u) { u.hidden = true; } }, 0); }
    });

    /* what the actions need on every page (they are the lists' own; their scripts are not loaded everywhere):
       the payment windows and their script, and a delete for purchases and returns */
    function needs() {
        ['payment_modal', 'edit_payment_modal'].forEach(function (c) {
            if (! document.querySelector('.' + c)) {
                var d = document.createElement('div'); d.className = 'modal fade ' + c; d.setAttribute('tabindex', '-1'); d.setAttribute('role', 'dialog');
                document.body.appendChild(d);
            }
        });
        if (C.payment_js && typeof window.set_default_payment_account !== 'function' && ! document.querySelector('script[src*="js/payment.js"]')) {
            var sc = document.createElement('script'); sc.src = C.payment_js;
            sc.onload = function () { var w = payWait; payWait = []; w.forEach(function (fn) { fn(); }); };
            document.body.appendChild(sc);
        }
    }
    // a payment action tapped before that script has arrived (a slow line): wait for it, then do it
    var payWait = [];
    view.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('.pi-fi-acts a.add_payment_modal, .pi-fi-acts a.view_payment_modal');
        if (! a || typeof window.set_default_payment_account === 'function') { return; }
        e.preventDefault(); e.stopPropagation();
        payWait.push(function () { setTimeout(function () { window.jQuery(a).trigger('click'); }, 0); });
        needs();
    }, true);
    if (window.jQuery) {
        var $ = window.jQuery;
        $(document).on('click', '#pi_fi_view a.pi-fi-delete', function (e) {
            e.preventDefault();
            var href = $(this).attr('href');
            var go = function () {
                $.ajax({ method: 'DELETE', url: href, dataType: 'json',
                    success: function (r) { if (r && r.success) { if (window.toastr) { toastr.success(r.msg); } search(); } else if (window.toastr) { toastr.error((r && r.msg) || L.network); } },
                    error: function () { if (window.toastr) { toastr.error(L.network); } } });
            };
            if (typeof window.swal === 'function') {
                swal({ title: (window.LANG && LANG.sure) || '?', icon: 'warning', buttons: true, dangerMode: true }).then(function (ok) { if (ok) { go(); } });
            } else if (window.confirm(L.sure_delete)) { go(); }
        });
        // after something changed (a payment, a delete, a status), the list is read again
        $(document).ajaxSuccess(function (ev, xhr, o) {
            if (! view.hidden && o && o.type && o.type.toUpperCase() !== 'GET' && String(o.url || '').indexOf('quick-find') < 0) { later(); }
        });
        $(document).on('hidden.bs.modal', '.view_modal, .payment_modal, .edit_payment_modal', function () { if (! view.hidden) { later(); } });
        // a payment form posts and the page reloads: come back to the same search
        $(document).on('submit', '.payment_modal form, .edit_payment_modal form, .view_modal form', function () {
            if (! view.hidden) { try { sessionStorage.setItem('pi_fi_back', JSON.stringify({ q: q.value, kind: kind, t: Date.now() })); } catch (err) { /* private mode */ } }
        });
    }
    document.getElementById('pi_fi_back0').addEventListener('click', hide);
    document.getElementById('pi_fi_open').addEventListener('click', function () { show(''); });
    // back from a payment (the page reloaded): the same search again
    try {
        var back = JSON.parse(sessionStorage.getItem('pi_fi_back') || 'null');
        sessionStorage.removeItem('pi_fi_back');
        if (back && Date.now() - back.t < 120000) {
            setTimeout(function () { if (back.kind && back.kind !== kind && C.kinds.indexOf(back.kind) >= 0) { kind = back.kind; setKindButtons(); } window.piFindInvoice(back.q || ''); }, 400);
        }
    } catch (err) { /* nothing to do */ }
    // the chat's shortcut chip
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-pi-find-invoice]');
        if (b) { e.preventDefault(); window.piFindInvoice(''); }
    });
})();
