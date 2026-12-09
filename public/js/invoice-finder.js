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
        return '<button type="button" class="pi-fi-row btn-modal" data-href="' + esc(r.open) + '" data-container=".view_modal" data-fi-id="' + r.id + '">'
            + '<div class="pi-fi-main"><div class="pi-fi-top"><span class="pi-fi-no">' + esc(r.number || ('#' + r.id)) + '</span>'
            + '<span class="pi-fi-who">' + esc(who || '') + '</span></div><div class="pi-fi-sub">' + esc(sub) + '</div></div>'
            + '<div class="pi-fi-side"><div class="pi-fi-amt">' + esc(money(r.total)) + '</div>' + tag + '</div></button>';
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
            head.textContent = text === '' ? L.latest : t('found', { n: d.rows.length });
            res.innerHTML = d.rows.length ? d.rows.map(row).join('')
                : '<div class="pi-fi-none">' + esc(text === '' ? L.none_latest : t('none', { q: text })) + '</div>';
        };
        x.onerror = x.ontimeout = function () { if (my === seq) { head.textContent = ''; res.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; } };
        x.send();
    }
    function later() { clearTimeout(timer); timer = setTimeout(search, 280); }

    function setKind(k) {
        kind = k;
        [].forEach.call(view.querySelectorAll('[data-fi-kind]'), function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-fi-kind') === k ? 'true' : 'false'); });
        var p = k === 'purchase';
        lbl.textContent = p ? L.search_p : L.search;
        q.placeholder = p ? L.search_p_ph : L.search_ph;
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
            // Enter on a single result opens it
            var rows = res.querySelectorAll('.pi-fi-row');
            if (rows.length === 1) { rows[0].click(); } else { search(); }
        }
    });
    view.addEventListener('click', function (e) {
        var k = e.target.closest && e.target.closest('[data-fi-kind]');
        if (k) { setKind(k.getAttribute('data-fi-kind')); }
    });
    document.getElementById('pi_fi_back0').addEventListener('click', hide);
    document.getElementById('pi_fi_open').addEventListener('click', function () { show(''); });
    // the chat's shortcut chip
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-pi-find-invoice]');
        if (b) { e.preventDefault(); window.piFindInvoice(''); }
    });
})();
