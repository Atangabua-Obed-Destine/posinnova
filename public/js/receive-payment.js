/* PosInnova: "Receive a payment" and "Pay a supplier" in the activity bubble (layouts/partials/receive_payment,
   App\Utils\CustomerPaymentAssistant / SupplierPaymentAssistant): the same flow for both sides, one per config
   (window.PI_RP, window.PI_PP; C.p is the prefix of its element ids, C.on its panel class).
   Steps: 1 who (the contacts owed / owing the most, or a search), 2 the payment (everything, part of it applied to
   the oldest first, or the ones ticked; how it was paid), 3 check (summary from the server, tick, save), 4 done
   (receipt, WhatsApp message). window[C.fn]({contact_id}) opens it with that contact already chosen (the phone
   till's "More" for a customer). */
(function () {
[window.PI_RP, window.PI_PP].forEach(function (C) {
    if (! C || C.started) { return; }
    var P = C.p;
    var view = document.getElementById(P + '_view');
    if (! view) { return; }
    C.started = true;
    var L = C.L;
    var panel = document.getElementById('pi_act_panel'), body = document.getElementById(P + '_body');
    var navBox = document.getElementById(P + '_nav'), prevBtn = document.getElementById(P + '_prev'), nextBtn = document.getElementById(P + '_next');
    var title = document.getElementById('pi_act_title'), title0 = title ? title.textContent : '';
    var S = null;
    function fresh() { return { step: 1, d: { mode: 'all', picks: [] }, cust: null, q: '', rows: null, check: null, busy: false, done: null }; }
    var st = fresh();
    var qTimer = null, qSeq = 0;

    /* ------------------------------------------------ small helpers */
    function esc(s) { var x = document.createElement('div'); x.textContent = s == null ? '' : String(s); return x.innerHTML; }
    function t(k, o) { var s = L[k] || k; if (o) { s = s.replace(/:(\w+)/g, function (m, n) { return o[n] !== undefined ? o[n] : m; }); } return s; }
    function num(v) {
        if (v === null || v === undefined || v === '') { return null; }
        if (typeof v === 'number') { return v; }
        var s = String(v).replace(/[^\d.,\-]/g, '');
        if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) { s = s.replace(/,/g, ''); }
        else if (/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) { s = s.replace(/\./g, '').replace(',', '.'); }
        else if (/^-?\d+,\d{1,2}$/.test(s)) { s = s.replace(',', '.'); }
        else { s = s.replace(/,/g, ''); }
        var n = parseFloat(s);
        return isNaN(n) ? null : n;
    }
    function fmt(n) {
        if (n === null || n === undefined || isNaN(n)) { return ''; }
        if (typeof window.__number_f === 'function') { try { return window.__number_f(n, false); } catch (e) { /* fall through */ } }
        return Number(n).toLocaleString('en', { maximumFractionDigits: 2 });
    }
    function money(n) { return fmt(n) + ' ' + ((S && S.currency) || ''); }
    function req(method, url, data, cb) {
        var x = new XMLHttpRequest();
        var qs = '';
        if (method === 'GET' && data) { qs = '?' + new URLSearchParams(data).toString(); }
        x.open(method, url + qs);
        x.setRequestHeader('Accept', 'application/json');
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        var tok = document.querySelector('meta[name="csrf-token"]');
        if (tok) { x.setRequestHeader('X-CSRF-TOKEN', tok.getAttribute('content')); }
        x.timeout = 60000;
        x.onload = function () { var r = null; try { r = JSON.parse(x.responseText); } catch (e) {} cb(x.status < 500 ? r : null, x.status); };
        x.onerror = x.ontimeout = function () { cb(null, 0); };
        if (method === 'GET') { x.send(); return; }
        x.setRequestHeader('Content-Type', 'application/json');
        x.send(JSON.stringify(data || {}));
    }
    function dots(text) { return '<div class="pi-pa-bot"><span class="pi-pa-dots"><i></i><i></i><i></i></span> ' + esc(text) + '</div>'; }
    function field(id, label, input) { return '<div class="pi-pa-f"><label for="' + id + '">' + esc(label) + '</label>' + input + '</div>'; }
    function why(text) { return '<div class="pi-pa-why"><i class="fas fa-info-circle" aria-hidden="true"></i><div>' + esc(text) + '</div></div>'; }
    function mark(id) { var e = document.getElementById(id); if (e) { e.classList.add('bad'); e.focus(); } }
    var d = function () { return st.d; };
    function loc() {
        if (! d().location_id && S && S.locations.length) { d().location_id = S.locations[0].id; }
        return d().location_id;
    }
    function methods() { return (S && S.methods && S.methods[loc()]) || []; }
    function method() {
        var m = methods();
        if (! m.some(function (x) { return x.id === d().method; })) { d().method = m.some(function (x) { return x.id === 'cash'; }) ? 'cash' : (m[0] ? m[0].id : ''); }
        return d().method;
    }

    /* ------------------------------------------------ the split: what each invoice gets */
    function invoices() { return (st.cust && st.cust.invoices) || []; }
    function owed() { return st.cust ? st.cust.due : 0; }
    function amount() {
        var m = d().mode;
        if (m === 'all') { return owed(); }
        if (m === 'pick') { return invoices().filter(function (i) { return d().picks.indexOf(i.id) >= 0; }).reduce(function (s, i) { return s + i.due; }, 0); }
        return num(d().amount) || 0;
    }
    function split() {
        var m = d().mode, out = {};
        if (m === 'pick') { invoices().forEach(function (i) { if (d().picks.indexOf(i.id) >= 0) { out[i.id] = i.due; } }); return out; }
        var left = Math.min(amount(), owed());
        invoices().forEach(function (i) {
            if (left <= 0.004) { return; }
            var p = Math.min(i.due, left); out[i.id] = p; left = Math.round((left - p) * 10000) / 10000;
        });
        return out;
    }
    function payload() {
        var o = { contact_id: st.cust ? st.cust.id : null, mode: d().mode, location_id: loc(), method: method(), date: d().date || (S && S.today), ref: d().ref || '', note: d().note || '' };
        if (o.mode === 'part') { o.amount = d().amount; }
        if (o.mode === 'pick') { o.picks = d().picks.slice(); }
        return o;
    }

    /* ------------------------------------------------ opening and closing */
    function show(then) {
        // one flow at a time in the panel: the others (and the chat) are closed
        panel.className.split(/\s+/).forEach(function (c) { if (/^pi-[a-z]+-on$/.test(c)) { panel.classList.remove(c); } });
        [].forEach.call(panel.querySelectorAll('.pi-pa-view, .pi-ai-view'), function (v) { if (v !== view) { v.hidden = true; } });
        panel.classList.add(C.on, 'pi-flow-on'); view.hidden = false;
        if (title) { title.textContent = L.title; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
        load(then);
    }
    function hide() {
        panel.classList.remove(C.on, 'pi-flow-on'); view.hidden = true;
        if (title) { title.textContent = title0; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
    }
    // what is owed changes all the time: asked again each time the flow opens
    function load(then) {
        body.innerHTML = dots(L.loading); navBox.hidden = true;
        req('GET', C.url.setup, null, function (r) {
            if (! r || ! r.locations) { body.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; return; }
            S = r;
            if (then) { then(); } else { draw(); }
        });
    }
    function pickCustomer(id, then) {
        body.innerHTML = dots(L.loading); navBox.hidden = true;
        req('GET', C.url.customers, { id: id }, function (r) {
            if (! r || ! r.ok) { st.cust = null; st.step = 1; draw(); return; }
            st.cust = r.customer; st.d = { mode: 'all', picks: [], location_id: d().location_id };
            st.step = 2; st.check = null;
            if (then) { then(); }
            draw(); body.scrollTop = 0;
        });
    }
    window[C.fn] = function (o) {
        if (window.piActivityOpen) { window.piActivityOpen(); }
        st = fresh();
        var id = o && o.contact_id ? +o.contact_id : 0;
        show(function () { if (id) { pickCustomer(id); } else { draw(); } });
    };

    /* ------------------------------------------------ steps */
    function goto(n) { st.step = n; st.check = null; draw(); body.scrollTop = 0; }
    function nextStep() {
        if (st.step === 1) { if (! st.cust) { mark(P + '_q'); } return; }
        if (st.step === 2) {
            if (d().mode === 'part') {
                var a = num(d().amount);
                if (! (a > 0) || a > owed() + 0.004) { mark(P + '_amount'); return; }
            }
            if (d().mode === 'pick' && ! d().picks.length) { var e = document.getElementById(P + '_inv'); if (e) { e.scrollIntoView({ block: 'center' }); } return; }
            goto(3);
        }
    }
    function draw() {
        var n = st.step;
        var names = { 1: L.st1, 2: L.st2, 3: L.st3 };
        document.getElementById(P + '_stepname').textContent = n <= 3 ? t('step_of', { n: n, name: names[n] }) : '';
        [].forEach.call(document.querySelectorAll('#' + P + '_prog i'), function (b, i) { b.className = i < n ? 'on' : ''; });
        navBox.hidden = n !== 2;
        nextBtn.textContent = L.to_check;
        body.innerHTML = [null, step1, step2, step3, step4][n]();
        if (n === 1 && st.q) { find(); }
        if (n === 2) { live(); }
        if (n === 3 && ! st.check) { runCheck(); }
    }

    /* 1. who is paying */
    function step1() {
        var h = '<div class="pi-pb-total"><span>' + esc(S.owed_count ? t('owed_all', { amount: '' }) : L.owed_none) + '</span>'
            + (S.owed_count ? '<b>' + esc(money(S.owed_total)) + '</b>' : '') + '</div>';
        var c = field(P + '_q', L.search, '<input class="pi-pa-in" id="' + P + '_q" placeholder="' + esc(L.search_ph) + '" autocomplete="off" value="' + esc(st.q || '') + '">');
        c += '<div class="pi-pb-res" id="' + P + '_res">' + (st.q ? '' : rows(S.debtors, true)) + '</div>';
        return h + '<div class="pi-pa-card">' + c + '</div>' + why(L.why1);
    }
    function rows(list, top) {
        if (! list) { return ''; }
        var h = top && list.length ? '<b style="font-size:12px;color:#475467">' + esc(L.top) + ' · ' + esc(t('owed_count', { n: S.owed_count })) + '</b>' : '';
        list.forEach(function (r) {
            h += '<button type="button" class="pi-pb-row" data-act="cust" data-id="' + r.id + '"><span>' + esc(r.name)
                + '<small>' + esc([r.mobile, r.since ? t('since', { date: r.since }) : ''].filter(Boolean).join(' · ')) + '</small></span>'
                + '<span class="pi-pb-owed"' + (r.due_f ? '' : ' style="color:#475467"') + '>' + esc(r.due_f ? t('owes', { amount: r.due_f }) : L.owes_nothing) + '</span></button>';
        });
        return h;
    }
    function find() {
        clearTimeout(qTimer);
        var q = (st.q || '').trim(), box = document.getElementById(P + '_res');
        if (! box) { return; }
        if (! q) { box.innerHTML = rows(S.debtors, true); return; }
        var seq = ++qSeq;
        qTimer = setTimeout(function () {
            req('GET', C.url.customers, { q: q }, function (r) {
                var b = document.getElementById(P + '_res');
                if (! b || seq !== qSeq) { return; }
                st.rows = (r && r.rows) || [];
                b.innerHTML = st.rows.length ? rows(st.rows, false) : '<div style="font-size:13px;color:#475467">' + esc(L.none_found) + '</div>';
            });
        }, 280);
    }

    /* 2. the payment */
    function step2() {
        var c = st.cust, m = d().mode;
        var h = '<div class="pi-pa-card"><div class="pi-pb-chosen"><div><b>' + esc(c.name) + '</b><small style="color:#b54708;font-weight:600">' + esc(t('owes_now', { amount: money(c.due) })) + '</small></div>'
            + '<button type="button" class="pi-pa-link" data-act="custclear">' + esc(L.change) + '</button></div>';
        h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.how_much) + '</span><div class="pi-pa-chips">'
            + ['all', 'part', 'pick'].map(function (k) {
                return '<button type="button" class="pi-pa-chip" data-act="mode" data-v="' + k + '" aria-pressed="' + (m === k) + '">' + esc(k === 'all' ? t('m_all', { amount: fmt(c.due) }) : L['m_' + k]) + '</button>';
            }).join('') + '</div></div>';
        if (m === 'part') {
            h += field(P + '_amount', L.amount, '<input class="pi-pa-in" id="' + P + '_amount" data-k="amount" inputmode="decimal" autocomplete="off" value="' + esc(d().amount == null ? '' : d().amount) + '">');
        }
        h += '<div class="pi-pb-big" id="' + P + '_big"></div><div class="pi-pa-ok" id="' + P + '_left"></div></div>';

        // the invoices, oldest first: what this payment does to each
        var inv = '<b style="font-size:12px;color:#475467">' + esc(m === 'pick' ? L.pick_hint : L.pays_off) + '</b>';
        invoices().forEach(function (i) {
            var lab = '<span>' + esc(i.no + ' · ' + i.date) + (i.what ? '<small>' + esc(i.what) + '</small>' : '') + '</span>';
            if (m === 'pick') {
                inv += '<label class="pi-pb-row" style="cursor:pointer"><input type="checkbox" data-pick="' + i.id + '"' + (d().picks.indexOf(i.id) >= 0 ? ' checked' : '') + ' style="width:22px;height:22px;margin:0 6px 0 0;flex:none">'
                    + lab + '<span class="pi-pb-owed">' + esc(fmt(i.due)) + '</span></label>';
            } else {
                inv += '<div class="pi-pb-row" style="cursor:default" data-inv="' + i.id + '">' + lab + '<span class="pi-pb-owed" data-invpay="' + i.id + '">' + esc(fmt(i.due)) + '</span></div>';
            }
        });
        if (st.cust.more) { inv += '<small style="color:#475467">' + esc(t('more_inv', { n: st.cust.more })) + '</small>'; }
        h += '<div class="pi-pa-card pi-pb-res" id="' + P + '_inv">' + inv + '</div>';

        // how they paid
        var mm = method();
        var p = '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.how_paid) + '</span><div class="pi-pa-chips">' + methods().map(function (x) {
            return '<button type="button" class="pi-pa-chip" data-act="method" data-v="' + esc(x.id) + '" aria-pressed="' + (x.id === mm) + '">' + esc(x.name) + '</button>';
        }).join('') + '</div></div>';
        var more = '';
        if (S.locations.length > 1) {
            more += field(P + '_loc', L.where, '<select class="pi-pa-sel" id="' + P + '_loc" data-k="location_id">' + S.locations.map(function (x) {
                return '<option value="' + x.id + '"' + (String(x.id) === String(loc()) ? ' selected' : '') + '>' + esc(x.name) + '</option>';
            }).join('') + '</select>');
        }
        more += field(P + '_date', L.date, '<input type="date" class="pi-pa-in" id="' + P + '_date" data-k="date" max="' + esc(S.today) + '" value="' + esc(d().date || S.today) + '">');
        more += field(P + '_ref', L.ref, '<input class="pi-pa-in" id="' + P + '_ref" data-k="ref" placeholder="' + esc(L.ref_ph) + '" value="' + esc(d().ref || '') + '" autocomplete="off">');
        more += field(P + '_note', L.note, '<input class="pi-pa-in" id="' + P + '_note" data-k="note" value="' + esc(d().note || '') + '" autocomplete="off">');
        p += '<details class="pi-pa-more"' + (d().ref || d().note || (d().date && d().date !== S.today) ? ' open' : '') + '><summary>' + esc(L.more) + '</summary><div class="pi-pa-card" style="border:0;padding:6px 0 0">' + more + '</div></details>';
        h += '<div class="pi-pa-card">' + p + '</div>';
        return h + why(L.why2);
    }
    // the figures that follow the typing: the amount, what each invoice gets, what is left
    function live() {
        var a = amount(), s = split(), o = owed(), big = document.getElementById(P + '_big'), left = document.getElementById(P + '_left');
        // the amount in big (in "part of it" the box typed in already shows it)
        if (big) { big.innerHTML = d().mode === 'part' ? '' : '<span>' + esc(L.amount) + '</span><b>' + esc(money(a)) + '</b>'; big.hidden = d().mode === 'part'; }
        if (left) {
            if (a > o + 0.004) { left.textContent = t('too_much', { name: st.cust.name, amount: money(o) }); left.style.color = '#b42318'; }
            else if (o - a > 0.004) { left.textContent = t('left_after', { name: st.cust.name, amount: money(o - a) }); left.style.color = '#b54708'; }
            else { left.textContent = a > 0 ? t('all_cleared', { name: st.cust.name }) : ''; left.style.color = ''; }
        }
        if (d().mode !== 'pick') {
            invoices().forEach(function (i) {
                var e = document.querySelector('[data-invpay="' + i.id + '"]'); if (! e) { return; }
                var p = s[i.id] || 0;
                if (p <= 0) { e.textContent = fmt(i.due); e.style.color = '#475467'; e.style.fontWeight = ''; }
                else if (p >= i.due - 0.004) { e.textContent = fmt(i.due) + ' · ' + L.clears; e.style.color = '#067647'; e.style.fontWeight = '700'; }
                else { e.textContent = t('part_of', { pay: fmt(p), due: fmt(i.due) }); e.style.color = '#b54708'; e.style.fontWeight = '700'; }
            });
        }
    }

    /* 3. check */
    function step3() {
        var r = st.check;
        if (! r) { return dots(L.checking); }
        var h = '';
        if (r.errors && r.errors.length) {
            h += '<div class="pi-pa-err"><b>' + esc(L.fix) + '</b><ul>' + r.errors.map(function (e) {
                return '<li>' + esc(e.msg) + (e.step && e.step < 3 ? ' <button type="button" data-act="goto" data-v="' + e.step + '">' + esc(L.goto) + '</button>' : '') + '</li>';
            }).join('') + '</ul></div>';
            h += '<button type="button" class="pi-pa-btn" data-act="goto" data-v="' + (st.cust ? 2 : 1) + '">' + esc(L.back) + '</button>';
            return h;
        }
        h += '<div class="pi-pa-bot">' + esc(L.summary_intro) + '</div>';
        r.summary.sections.forEach(function (s) {
            h += '<div class="pi-pa-sec"><h4>' + esc(s.title) + ' <button type="button" data-act="goto" data-v="' + s.step + '">' + esc(L.change) + '</button></h4>';
            h += s.rows.map(function (kv) {
                if (s.items && kv[2]) { return '<div class="pi-pb-kv3"><div class="pi-pa-kv"><span>' + esc(kv[0]) + '</span><b>' + esc(kv[1]) + '</b></div><small>' + esc(kv[2]) + '</small></div>'; }
                return '<div class="pi-pa-kv"><span>' + esc(kv[0]) + '</span><b>' + esc(kv[1]) + '</b></div>';
            }).join('') + '</div>';
        });
        if (r.warnings && r.warnings.length) {
            h += '<div class="pi-pa-warn"><b>' + esc(L.warn_t) + '</b><ul>' + r.warnings.map(function (w) { return '<li>' + esc(w.msg) + '</li>'; }).join('') + '</ul></div>';
        }
        h += '<div class="pi-pb-line-sum">' + esc(r.summary.line) + (r.summary.register ? '<br>' + esc(r.summary.register) : '') + '</div>';
        h += '<label class="pi-pa-check"><input type="checkbox" id="' + P + '_tick"> <span>' + esc(L.tick) + '</span></label>';
        h += '<button type="button" class="pi-pa-btn go wide" id="' + P + '_save" data-act="save" disabled>' + esc(L.tick_first) + '</button>';
        h += '<button type="button" class="pi-pa-btn wide" data-act="goto" data-v="2">' + esc(L.back) + '</button>';
        return h;
    }
    function runCheck() {
        req('POST', C.url.check, { draft: payload() }, function (r) {
            if (st.step !== 3) { return; }
            st.check = r && (r.summary || r.errors) ? r : { errors: [{ msg: L.network }] };
            draw();
        });
    }
    function saveIt(btn) {
        if (st.busy) { return; }
        st.busy = true; btn.disabled = true; btn.textContent = L.saving;
        req('POST', C.url.create, { draft: payload(), checked: document.getElementById(P + '_tick').checked ? 1 : 0 }, function (r) {
            st.busy = false;
            if (r && r.ok) {
                st.done = r; st.step = 4; draw(); body.scrollTop = 0;
                try { window.dispatchEvent(new CustomEvent(C.evt, { detail: r })); } catch (x) {}
                if (window.piActivityRefresh) { window.piActivityRefresh(); }
            } else {
                st.check = r && r.errors ? { errors: r.errors, warnings: r.warnings || [] } : { errors: [{ msg: L.network }] };
                draw();
            }
        });
    }

    /* 4. done */
    function step4() {
        var r = st.done;
        var h = '<div class="pi-pa-done"><i class="fas fa-check" aria-hidden="true"></i><h4>' + esc(L.done) + '</h4><p>' + esc(t('done_line', { amount: r.amount, name: r.name })) + ' · ' + esc(r.ref || '') + '</p>'
            + (r.left ? '<p style="color:#b54708;font-weight:600">' + esc(t('done_left', { name: r.name, amount: r.left })) + '</p>' : '<p style="color:#067647;font-weight:600">' + esc(t('done_paid', { name: r.name })) + '</p>')
            + (r.register ? '<p>' + esc(L.done_register) + '</p>' : '') + '</div>';
        h += '<button type="button" class="pi-pa-go" data-act="receipt"><i class="fas fa-print" aria-hidden="true" style="margin-right:8px"></i>' + esc(L.receipt) + '</button>';
        if (r.whatsapp) { h += '<a class="pi-pa-go" href="' + esc(r.whatsapp) + '" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true" style="margin-right:8px;color:#16a34a"></i>' + esc(L.whatsapp) + '</a>'; }
        if (r.contact) { h += '<a class="pi-pa-go" href="' + esc(r.contact) + '">' + esc(L.go_contact) + '</a>'; }
        h += '<button type="button" class="pi-pa-go" data-act="another">' + esc(L.another) + '</button>';
        return h;
    }
    // the system's own payment receipt (Contacts > Payments shows the same), in the page's modal
    function receipt(url) {
        var $ = window.jQuery;
        if (! $ || ! $.fn.modal) { window.open(url, '_blank'); return; }
        var $m = $('.view_modal').first();
        if (! $m.length) { $m = $('<div class="modal fade view_modal" tabindex="-1" role="dialog"></div>').appendTo('body'); }
        $.ajax({ url: url, dataType: 'html', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).done(function (html) { $m.html(html).modal('show'); });
    }

    /* ------------------------------------------------ typing and tapping */
    body.addEventListener('input', function (e) {
        var el = e.target;
        el.classList.remove('bad');
        if (el.id === P + '_q') { st.q = el.value; find(); return; }
        if (el.dataset.k && el.tagName === 'INPUT') { d()[el.dataset.k] = el.value; if (st.step === 2) { live(); } }
    });
    body.addEventListener('change', function (e) {
        var el = e.target;
        if (el.id === P + '_tick') {
            var b = document.getElementById(P + '_save');
            b.disabled = ! el.checked; b.textContent = el.checked ? L.save : L.tick_first;
            return;
        }
        if (el.dataset.pick !== undefined) {
            var id = +el.dataset.pick, i = d().picks.indexOf(id);
            if (el.checked && i < 0) { d().picks.push(id); }
            if (! el.checked && i >= 0) { d().picks.splice(i, 1); }
            live();
            return;
        }
        if (el.tagName === 'SELECT' && el.dataset.k) { d()[el.dataset.k] = el.dataset.k === 'location_id' ? +el.value : el.value; draw(); return; }
        if (el.type === 'date' && el.dataset.k) { d()[el.dataset.k] = el.value; }
    });
    body.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') { return; }
        e.preventDefault();
        if (e.target.id === P + '_q') { var r = st.q ? (st.rows || []) : (S.debtors || []); if (r.length === 1 || (r.length && st.q)) { pickCustomer(r[0].id); } return; }
        if (st.step === 2) { nextStep(); }
    });
    body.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-act]');
        if (! b || b.disabled) { return; }
        var a = b.dataset.act;
        if (a === 'cust') { pickCustomer(+b.dataset.id); }
        if (a === 'custclear') { st.cust = null; st.d = { mode: 'all', picks: [], location_id: d().location_id }; goto(1); var q = document.getElementById(P + '_q'); if (q) { q.focus(); } }
        if (a === 'mode') {
            d().mode = b.dataset.v; draw();
            if (d().mode === 'part') { var am = document.getElementById(P + '_amount'); if (am) { am.focus(); } }
        }
        if (a === 'method') { d().method = b.dataset.v; [].forEach.call(body.querySelectorAll('[data-act=method]'), function (x) { x.setAttribute('aria-pressed', String(x === b)); }); }
        if (a === 'goto') { goto(+b.dataset.v); }
        if (a === 'save') { saveIt(b); }
        if (a === 'receipt') { receipt(st.done.receipt); }
        if (a === 'another') { st = fresh(); load(); }
    });
    nextBtn.addEventListener('click', nextStep);
    prevBtn.addEventListener('click', function () { goto(1); });
    document.getElementById(P + '_back0').addEventListener('click', hide);
    document.getElementById(P + '_open').addEventListener('click', function () { st = fresh(); show(); });
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[' + C.attr + ']');
        if (b) { e.preventDefault(); window[C.fn]({ contact_id: b.getAttribute(C.attr) || 0 }); }
    });
});
})();
