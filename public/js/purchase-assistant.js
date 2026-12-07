/* PosInnova: "Record a purchase" in the activity bubble (layouts/partials/purchase_assistant, App\Utils\PurchaseAssistant).
   Steps: 0 start (say what was bought / continue an unfinished one), 1 supplier, 2 what was bought, 3 selling prices,
   4 payment, 5 check (summary from the server, tick, save), 6 done. The draft is kept on this device until saved.
   window.piRecordPurchase(text) opens it (from the assistant's chat too). A product not in the list is added with
   "Add a product" (window.piAddProduct, opened for this purchase) and comes back as a line. */
(function () {
    var C = window.PI_PB;
    var view = document.getElementById('pi_pb_view');
    if (! C || ! view) { return; }
    var L = C.L;
    var panel = document.getElementById('pi_act_panel'), body = document.getElementById('pi_pb_body');
    var navBox = document.getElementById('pi_pb_nav'), prevBtn = document.getElementById('pi_pb_prev'), nextBtn = document.getElementById('pi_pb_next');
    var askForm = document.getElementById('pi_pb_ask'), askQ = document.getElementById('pi_pb_q');
    var title = document.getElementById('pi_act_title'), title0 = title ? title.textContent : '';
    var S = null;                 // what the server says the flow needs (branches, ways of paying, recent suppliers…)
    function fresh() { return { step: 0, d: { lines: [] }, items: {}, missing: [], answers: {}, said: '', check: null, busy: false, done: null, flash: null }; }
    var st = fresh();
    var supTimer = null, itemTimer = null, supSeq = 0, itemSeq = 0, lastItems = [];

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
    function fq(n) { n = Number(n); return isNaN(n) ? '' : (Math.round(n) === n ? n.toLocaleString('en') : fmt(n)); }
    function money(n) { return fmt(n) + ' ' + ((S && S.currency) || ''); }
    function save() {
        try {
            var d = st.d;
            if (st.step >= 6 || (! (d.lines || []).length && ! d.supplier_id && ! d.market && ! (d.supplier_new && d.supplier_new.name))) { localStorage.removeItem(C.key); return; }
            localStorage.setItem(C.key, JSON.stringify({ d: d, step: st.step, missing: st.missing }));
        } catch (e) { /* private mode */ }
    }
    function saved() { try { return JSON.parse(localStorage.getItem(C.key) || 'null'); } catch (e) { return null; } }
    function req(method, url, data, cb) {
        var x = new XMLHttpRequest();
        var qs = '';
        if (method === 'GET' && data) {
            var p = new URLSearchParams();
            Object.keys(data).forEach(function (k) { [].concat(data[k]).forEach(function (v) { p.append(Array.isArray(data[k]) ? k + '[]' : k, v); }); });
            qs = '?' + p.toString();
        }
        x.open(method, url + qs);
        x.setRequestHeader('Accept', 'application/json');
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        var tok = document.querySelector('meta[name="csrf-token"]');
        if (tok) { x.setRequestHeader('X-CSRF-TOKEN', tok.getAttribute('content')); }
        x.timeout = 70000;
        x.onload = function () { var r = null; try { r = JSON.parse(x.responseText); } catch (e) {} cb(x.status < 500 ? r : null, x.status); };
        x.onerror = x.ontimeout = function () { cb(null, 0); };
        if (method === 'GET') { x.send(); return; }
        x.setRequestHeader('Content-Type', 'application/json');
        x.send(JSON.stringify(data || {}));
    }
    function dots(text) { return '<div class="pi-pa-bot"><span class="pi-pa-dots"><i></i><i></i><i></i></span> ' + esc(text) + '</div>'; }
    function field(id, label, input) { return '<div class="pi-pa-f"><label for="' + id + '">' + esc(label) + '</label>' + input + '</div>'; }
    function why(html) { return '<div class="pi-pa-why"><i class="fas fa-info-circle" aria-hidden="true"></i><div>' + esc(html) + '</div></div>'; }
    function mark(id) { var e = document.getElementById(id); if (e) { e.classList.add('bad'); e.focus(); } }

    /* ------------------------------------------------ the draft */
    var d = function () { return st.d; };
    function lines() { return d().lines || (d().lines = []); }
    function item(l) { return st.items[l.vid] || null; }
    function unitOf(l) {
        var it = item(l); if (! it) { return null; }
        for (var i = 0; i < it.units.length; i++) { if (String(it.units[i].id) === String(l.unit_id)) { return it.units[i]; } }
        for (var j = 0; j < it.units.length; j++) { if (String(it.units[j].id) === String(it.unit_id)) { return it.units[j]; } }
        return it.units[0] || { id: it.unit_id, name: '', size: 1, decimal: false };
    }
    function byTotal(l) { return l.by === 'total'; }
    function costOf(l) {
        if (byTotal(l)) { var q = num(l.qty), tt = num(l.total); return q > 0 && tt !== null ? tt / q : null; }
        return num(l.cost);
    }
    function lineTotal(l) {
        if (byTotal(l)) { return num(l.total) || 0; }
        var q = num(l.qty), c = num(l.cost); return q && c !== null ? q * c : 0;
    }
    function plain(n) { return n === null || n === undefined || isNaN(n) ? '' : String(Math.round(n * 100) / 100); }
    function total() { return lines().reduce(function (s, l) { return s + lineTotal(l); }, 0); }
    function loc() {
        if (! d().location_id && S && S.locations.length) { d().location_id = S.locations[0].id; }
        return d().location_id;
    }
    function methods() { return (S && S.methods && S.methods[loc()]) || []; }
    function hasSupplier() { return !! (d().supplier_id || d().market || (d().supplier_new && (d().supplier_new.name || '').trim().length >= 2)); }
    function payload() {
        var o = JSON.parse(JSON.stringify(st.d));
        delete o.supplier_name; delete o.supplier_owed;
        if (o.supplier_id) { delete o.supplier_new; delete o.market; }
        else if (o.market) { delete o.supplier_new; }
        o.lines = (o.lines || []).map(function (l) {
            var x = { vid: l.vid, qty: l.qty, unit_id: l.unit_id };
            if (byTotal(l)) { x.total = l.total; } else { x.cost = l.cost; }
            if (l.lot) { x.lot = l.lot; }
            if (l.expiry) { x.expiry = l.expiry; }
            if (l.price !== undefined && l.price !== null && String(l.price).trim() !== '') { x.price = l.price; }
            return x;
        });
        o.location_id = loc();
        o.pay = o.pay || 'all';
        if (o.pay !== 'none' && ! o.method && methods().length) { o.method = methods()[0].id; }
        return o;
    }

    /* ------------------------------------------------ opening and closing */
    function show(then) {
        // one flow at a time in the panel: the others (and the chat) are closed
        panel.className.split(/\s+/).forEach(function (c) { if (/^pi-[a-z]+-on$/.test(c)) { panel.classList.remove(c); } });
        [].forEach.call(panel.querySelectorAll('.pi-pa-view, .pi-ai-view'), function (v) { if (v !== view) { v.hidden = true; } });
        panel.classList.add('pi-pb-on', 'pi-flow-on'); view.hidden = false;
        if (title) { title.textContent = L.title; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
        if (! S) { load(then); } else if (then) { then(); } else { draw(); }
    }
    function hide() {
        panel.classList.remove('pi-pb-on', 'pi-flow-on'); view.hidden = true;
        if (title) { title.textContent = title0; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
    }
    function load(then) {
        body.innerHTML = dots(L.loading);
        navBox.hidden = true; askForm.hidden = true;
        req('GET', C.url.setup, null, function (r) {
            if (! r || ! r.locations) { body.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; return; }
            S = r;
            if (then) { then(); } else { draw(); }
        });
    }
    /** Item details for lines kept on the device (a draft reopened), then draw. */
    function loadItems(then) {
        var need = lines().map(function (l) { return l.vid; }).filter(function (v) { return ! st.items[v]; });
        if (! need.length) { then(); return; }
        body.innerHTML = dots(L.loading);
        req('GET', C.url.products, { vids: need, location_id: loc() }, function (r) {
            ((r && r.rows) || []).forEach(function (it) { st.items[it.vid] = it; });
            d().lines = lines().filter(function (l) { return st.items[l.vid]; });
            then();
        });
    }
    window.piRecordPurchase = function (text) {
        if (window.piActivityOpen) { window.piActivityOpen(); }
        if (! text) { show(); return; }
        show(function () {
            st = fresh(); draw();
            var ta = document.getElementById('pi_pb_desc');
            if (ta) { ta.value = text; if (S.ai && text.length > 20) { readIt(text); } }
        });
    };

    /* ------------------------------------------------ steps */
    function goto(n) {
        st.step = n; st.check = null;
        save(); draw();
        body.scrollTop = 0;
    }
    function nextStep() {
        if (st.step === 1 && ! hasSupplier()) {
            if (d().supplier_new) { mark('pi_pb_snew'); } else { mark('pi_pb_sq'); }
            return;
        }
        if (st.step === 2) {
            if (! lines().length) { mark('pi_pb_iq'); return; }
            for (var i = 0; i < lines().length; i++) {
                var l = lines()[i];
                if (! (num(l.qty) > 0)) { mark('pi_pb_q' + i); return; }
                if (byTotal(l)) {
                    if (num(l.total) === null || num(l.total) < 0) { mark('pi_pb_t' + i); return; }
                } else if (num(l.cost) === null || num(l.cost) < 0) { mark('pi_pb_c' + i); return; }
            }
        }
        if (st.step === 4 && d().pay === 'part' && ! (num(d().amount) > 0)) { mark('pi_pb_amount'); return; }
        goto(Math.min(st.step + 1, 5));
    }
    function prevStep() { goto(Math.max(st.step - 1, 0)); }

    function draw() {
        var n = st.step;
        var names = { 1: L.st1, 2: L.st2, 3: L.st3, 4: L.st4, 5: L.st5 };
        document.getElementById('pi_pb_stepname').textContent = n >= 1 && n <= 5 ? t('step_of', { n: n, name: names[n] }) : '';
        [].forEach.call(document.querySelectorAll('#pi_pb_prog i'), function (b, i) { b.className = (i < n && n <= 5) || n >= 6 ? 'on' : ''; });
        document.getElementById('pi_pb_prog').style.visibility = n === 0 ? 'hidden' : 'visible';
        navBox.hidden = ! (n >= 1 && n <= 4);
        nextBtn.textContent = n === 4 ? L.to_check : L.next;
        askForm.hidden = ! (S && S.ai && n >= 1 && n <= 5);
        var h = '';
        if (st.answers[n]) { h += '<div class="pi-pa-bot ans">' + st.answers[n] + '</div>'; }
        h += [step0, step1, step2, step3, step4, step5, step6][n]();
        body.innerHTML = h;
        if (n === 1 && ! hasSupplier() && ! d().supplier_new) { var q = document.getElementById('pi_pb_sq'); if (q && q.value) { findSuppliers(); } }
        if (n === 2) { drawItemResults(); flashLine(); }
        if (n === 3) { earn(); }
        if (n === 4) { owedLine(); }
        if (n === 5 && ! st.check) { runCheck(); }
    }

    function step0() {
        var h = '<div class="pi-pa-bot">' + esc(L.hello) + '</div>';
        var old = saved();
        if (old && old.d && ! lines().length && ! hasSupplier() && ((old.d.lines || []).length || old.d.supplier_id || old.d.market || old.d.supplier_new)) {
            var who = old.d.supplier_name || (old.d.supplier_new && old.d.supplier_new.name) || (old.d.market ? L.market_chosen : '');
            h += '<div class="pi-pa-card"><div><b>' + esc(L.resume_t) + '</b> ' + esc([who, t('resume_items', { n: (old.d.lines || []).length })].filter(Boolean).join(' · ')) + '</div>'
                + '<div class="pi-pa-row"><button type="button" class="pi-pa-btn go" data-act="resume">' + esc(L.resume) + '</button>'
                + '<button type="button" class="pi-pa-btn" data-act="discard">' + esc(L.discard) + '</button></div></div>';
        }
        if (S.ai) {
            h += '<div class="pi-pa-card">' + field('pi_pb_desc', L.describe, '<textarea class="pi-pa-ta" id="pi_pb_desc" maxlength="1200" placeholder="' + esc(L.describe_ph) + '"></textarea>')
                + '<button type="button" class="pi-pa-btn go wide" data-act="read">' + esc(L.fill_for_me) + '</button>'
                + '<button type="button" class="pi-pa-link" data-act="manual">' + esc(L.myself) + '</button></div>';
        } else {
            h += '<button type="button" class="pi-pa-btn go wide" data-act="manual">' + esc(L.start) + '</button>';
        }
        return h;
    }

    /* 1. supplier */
    function step1() {
        var h = st.said ? '<div class="pi-pa-bot">' + esc(st.said) + '</div>' : '';
        var c = '';
        if (d().supplier_id || d().market) {
            var sub = d().market ? '' : (d().supplier_owed ? t('sup_owed', { amount: money(num(d().supplier_owed)) }) : '');
            c += '<div class="pi-pb-chosen"><div><b>' + esc(d().market ? L.market_chosen : d().supplier_name) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>'
                + '<button type="button" class="pi-pa-link" data-act="supclear">' + esc(L.sup_change) + '</button></div>';
        } else if (d().supplier_new) {
            c += '<div class="pi-pb-chosen"><div><small>' + esc(L.sup_chosen_new) + '</small></div><button type="button" class="pi-pa-link" data-act="supclear">' + esc(L.sup_change) + '</button></div>';
            c += field('pi_pb_snew', L.sup_search, '<input class="pi-pa-in" id="pi_pb_snew" data-sn="name" value="' + esc(d().supplier_new.name || '') + '" autocomplete="off">');
            c += field('pi_pb_sphone', L.sup_phone, '<input class="pi-pa-in" id="pi_pb_sphone" data-sn="mobile" inputmode="tel" value="' + esc(d().supplier_new.mobile || '') + '" autocomplete="off">');
        } else {
            c += field('pi_pb_sq', L.sup_search, '<input class="pi-pa-in" id="pi_pb_sq" placeholder="' + esc(L.sup_search_ph) + '" autocomplete="off" value="' + esc(st.supQ || '') + '">');
            c += '<div class="pi-pb-res" id="pi_pb_sres">' + supRows(st.supQ ? null : S.recent, ! st.supQ) + '</div>';
            c += '<button type="button" class="pi-pb-row add" data-act="market"><span><i class="fas fa-store" aria-hidden="true"></i> ' + esc(L.market) + '</span></button>';
        }
        return h + '<div class="pi-pa-card">' + c + '</div>' + why(L.why1);
    }
    function supRows(rows, recent) {
        if (! rows) { return ''; }
        var h = recent && rows.length ? '<b style="font-size:12px;color:#475467">' + esc(L.sup_recent) + '</b>' : '';
        rows.forEach(function (r) {
            h += '<button type="button" class="pi-pb-row" data-act="sup" data-id="' + r.id + '"><span>' + esc(r.name) + (r.mobile ? '<small>' + esc(r.mobile) + '</small>' : '') + '</span>'
                + (r.owed ? '<span class="pi-pb-owed">' + esc(t('sup_owed', { amount: r.owed })) + '</span>' : '') + '</button>';
        });
        return h;
    }
    function findSuppliers() {
        clearTimeout(supTimer);
        var q = (st.supQ || '').trim(), box = document.getElementById('pi_pb_sres');
        if (! box) { return; }
        if (! q) { box.innerHTML = supRows(S.recent, true); return; }
        var seq = ++supSeq;
        supTimer = setTimeout(function () {
            req('GET', C.url.suppliers, { q: q }, function (r) {
                var b = document.getElementById('pi_pb_sres');
                if (! b || seq !== supSeq) { return; }
                var rows = (r && r.rows) || [];
                st.supRows = rows;
                var h = supRows(rows, false);
                if (! rows.length) { h += '<div style="font-size:13px;color:#475467">' + esc(L.sup_none_found) + '</div>'; }
                if (q.length >= 2) {
                    h += S.can.supplier ? '<button type="button" class="pi-pb-row add" data-act="supnew"><span><i class="fas fa-plus" aria-hidden="true"></i> ' + esc(t('sup_new', { name: q })) + '</span></button>'
                        : '<div class="pi-pa-warn">' + esc(L.sup_no_perm) + '</div>';
                }
                b.innerHTML = h;
            });
        }, 280);
    }

    /* 2. what was bought */
    function step2() {
        var h = st.said && st.step === 2 ? '' : '';
        h += '<div class="pi-pb-total"><span>' + esc(L.st2) + '</span><b id="pi_pb_total">' + esc(money(total())) + '</b></div>';
        if (st.missing.length) {
            h += '<div class="pi-pa-card"><b style="font-size:12.5px">' + esc(L.missing_t) + '</b>' + st.missing.map(function (m, i) {
                return '<div class="pi-pb-miss"><span>' + esc(m.name) + (m.qty ? ' · ' + esc(fq(m.qty)) + (m.unit ? ' ' + esc(m.unit) : '') : '') + '</span><span>'
                    + '<button type="button" class="pi-pa-link" data-act="misssearch" data-i="' + i + '">' + esc(L.missing_search) + '</button>'
                    + (S.can.product ? '<button type="button" class="pi-pa-link" data-act="missadd" data-i="' + i + '">' + esc(L.missing_add) + '</button>' : '') + '</span></div>';
            }).join('') + '</div>';
        }
        lines().forEach(function (l, i) { h += lineCard(l, i); });
        if (! lines().length) { h += '<div class="pi-pa-bot">' + esc(L.no_lines) + '</div>'; }
        var c = field('pi_pb_iq', L.items_search, '<input class="pi-pa-in" id="pi_pb_iq" placeholder="' + esc(L.items_search_ph) + '" autocomplete="off" value="' + esc(st.itemQ || '') + '">');
        c += '<div class="pi-pb-res" id="pi_pb_ires"></div>';
        if (S.can.product) { c += '<button type="button" class="pi-pa-link" data-act="newproduct">' + esc(L.add_new_product) + '</button>'; }
        h += '<div class="pi-pa-card">' + c + '</div>';
        return h + why(L.why2);
    }
    function lineCard(l, i) {
        var it = item(l), u = unitOf(l);
        var sub = [it.stock !== null ? t('item_stock', { n: fq(it.stock) + ' ' + (it.units[0] ? it.units.filter(function (x) { return x.id === it.unit_id; }).map(function (x) { return x.name; })[0] || '' : '') }) : null,
            it.cost ? t('item_last', { cost: fmt(it.cost * u.size) }) + ' / ' + u.name : null].filter(Boolean).join(' · ');
        var h = '<div class="pi-pb-line" id="pi_pb_line' + i + '" data-vid="' + l.vid + '"><div class="pi-pb-lhead"><div><b>' + esc(it.name) + '</b><small>' + esc(sub) + '</small></div>'
            + '<button type="button" class="pi-pa-x" data-act="rmline" data-i="' + i + '">' + esc(L.remove) + '</button></div>';
        h += '<div class="pi-pa-row">' + field('pi_pb_q' + i, L.qty, '<input class="pi-pa-in" id="pi_pb_q' + i + '" data-li="' + i + '" data-lk="qty" inputmode="decimal" value="' + esc(l.qty == null ? '' : l.qty) + '">');
        if (it.units.length > 1) {
            h += field('pi_pb_u' + i, L.unit, '<select class="pi-pa-sel" id="pi_pb_u' + i + '" data-li="' + i + '" data-lk="unit_id">' + it.units.map(function (x) {
                return '<option value="' + x.id + '"' + (String(x.id) === String(u.id) ? ' selected' : '') + '>' + esc(x.name + (x.size !== 1 ? ' (' + fq(x.size) + ')' : '')) + '</option>';
            }).join('') + '</select>');
        } else {
            h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.unit) + '</span><div style="min-height:44px;display:flex;align-items:center;font-size:14px">' + esc(u.name) + '</div></div>';
        }
        h += '</div>';
        // the cost of one OR the total paid for the line: the one typed is kept, the other is worked out (and shown grey)
        var bt = byTotal(l);
        var cv = bt ? plain(costOf(l)) : (l.cost == null ? '' : l.cost);
        var tv = bt ? (l.total == null ? '' : l.total) : (lineTotal(l) ? plain(lineTotal(l)) : '');
        h += '<div class="pi-pa-row">' + field('pi_pb_c' + i, t('cost_per', { unit: u.name }), '<input class="pi-pa-in' + (bt ? ' pi-pb-auto' : '') + '" id="pi_pb_c' + i + '" data-li="' + i + '" data-lk="cost" inputmode="decimal" value="' + esc(cv) + '"'
            + (it.cost ? ' placeholder="' + esc(fmt(it.cost * u.size)) + '"' : '') + '>');
        h += field('pi_pb_t' + i, L.total_for, '<input class="pi-pa-in' + (bt ? '' : ' pi-pb-auto') + '" id="pi_pb_t' + i + '" data-li="' + i + '" data-lk="total" inputmode="decimal" value="' + esc(tv) + '">') + '</div>';
        if (S.lots || S.expiry) {
            h += '<div class="pi-pa-row">';
            if (S.lots) { h += field('pi_pb_l' + i, L.lot, '<input class="pi-pa-in" id="pi_pb_l' + i + '" data-li="' + i + '" data-lk="lot" value="' + esc(l.lot || '') + '" autocomplete="off">'); }
            if (S.expiry) { h += field('pi_pb_e' + i, L.expiry, '<input type="date" class="pi-pa-in" id="pi_pb_e' + i + '" data-li="' + i + '" data-lk="expiry" value="' + esc(l.expiry || '') + '">'); }
            h += '</div>';
        }
        h += '<div class="pi-pb-lsum" id="pi_pb_ls' + i + '">' + esc(calcLine(l)) + '</div>';
        return h + '</div>';
    }
    // how the line's figures were worked out, so the person sees the sum
    function calcLine(l) {
        var q = num(l.qty), c = costOf(l), tt = lineTotal(l);
        if (byTotal(l)) { return q > 0 && num(l.total) !== null ? t('calc_each', { total: money(tt), qty: fq(q), cost: money(c) }) : ''; }
        if (q > 0 && c !== null) { return t('calc_total', { qty: fq(q), cost: money(c), total: money(tt) }); }
        return L.calc_hint;
    }
    function refreshTotals() {
        var tb = document.getElementById('pi_pb_total'); if (tb) { tb.textContent = money(total()); }
        lines().forEach(function (l, i) {
            var e = document.getElementById('pi_pb_ls' + i); if (e) { e.textContent = calcLine(l); }
            // the field not typed in follows (never the one being typed in)
            var ce = document.getElementById('pi_pb_c' + i), te = document.getElementById('pi_pb_t' + i), bt = byTotal(l);
            if (ce) { ce.classList.toggle('pi-pb-auto', bt); if (bt && document.activeElement !== ce) { ce.value = plain(costOf(l)); } }
            if (te) { te.classList.toggle('pi-pb-auto', ! bt); if (! bt && document.activeElement !== te) { te.value = lineTotal(l) ? plain(lineTotal(l)) : ''; } }
        });
    }
    function flashLine() {
        if (st.flash === null) { return; }
        var i = st.flash; st.flash = null;
        var el = document.getElementById('pi_pb_line' + i);
        if (el) {
            el.classList.add('flash');
            try { el.scrollIntoView({ block: 'center' }); } catch (e) {}
            var q = document.getElementById('pi_pb_q' + i); if (q && ! q.value) { q.focus(); }
        }
    }
    function findItems() {
        clearTimeout(itemTimer);
        var q = (st.itemQ || '').trim();
        if (q.length < 2) { lastItems = []; drawItemResults(); return; }
        var seq = ++itemSeq;
        itemTimer = setTimeout(function () {
            req('GET', C.url.products, { q: q, location_id: loc() }, function (r) {
                if (seq !== itemSeq) { return; }
                lastItems = (r && r.rows) || [];
                lastItems.forEach(function (it) { if (! st.items[it.vid]) { st.items[it.vid] = it; } });
                drawItemResults(true);
            });
        }, 260);
    }
    function drawItemResults(searched) {
        var box = document.getElementById('pi_pb_ires');
        if (! box) { return; }
        var q = (st.itemQ || '').trim();
        if (q.length < 2) { box.innerHTML = ''; return; }
        var h = lastItems.map(function (it) {
            var base = it.units.filter(function (x) { return x.id === it.unit_id; })[0] || it.units[0];
            var sub = [it.stock !== null ? t('item_stock', { n: fq(it.stock) + ' ' + (base ? base.name : '') }) : null, it.cost ? t('item_last', { cost: fmt(it.cost) }) + ' / ' + (base ? base.name : '') : null].filter(Boolean).join(' · ');
            return '<button type="button" class="pi-pb-row" data-act="additem" data-vid="' + it.vid + '"><span>' + esc(it.name) + '<small>' + esc(sub) + '</small></span><i class="fas fa-plus" aria-hidden="true"></i></button>';
        }).join('');
        if (searched && ! lastItems.length) { h += '<div style="font-size:13px;color:#475467">' + esc(L.items_none_found) + '</div>'; }
        box.innerHTML = h;
    }
    function addItem(vid, extra) {
        var it = st.items[vid]; if (! it) { return; }
        for (var i = 0; i < lines().length; i++) {
            if (lines()[i].vid === it.vid && ! extra) { st.flash = i; st.itemQ = ''; lastItems = []; save(); draw(); return; }
        }
        // the unit it was bought in last time is not known here: the pack when the product is sold in one, else its unit
        var big = it.units.slice().sort(function (a, b) { return b.size - a.size; })[0];
        var u = (extra && extra.unit_id) ? extra.unit_id : (big && big.size > 1 ? big.id : it.unit_id);
        var size = (it.units.filter(function (x) { return x.id === u; })[0] || { size: 1 }).size;
        var l = { vid: it.vid, unit_id: u, qty: extra && extra.qty ? extra.qty : '', cost: extra && extra.cost != null ? extra.cost : (it.cost ? Math.round(it.cost * size * 100) / 100 : '') };
        lines().push(l);
        st.flash = lines().length - 1; st.itemQ = ''; lastItems = [];
        save(); draw();
    }

    /* 3. selling prices */
    function step3() {
        var h = '<div class="pi-pa-bot">' + esc(L.pr_intro) + '</div>';
        lines().forEach(function (l, i) {
            var it = item(l), u = unitOf(l), now = (it.prices && it.prices[u.id]) || 0;
            var c = '<div class="pi-pb-lhead"><div><b>' + esc(it.name) + '</b><small>' + esc(now > 0 ? t('pr_now', { unit: u.name, price: money(now) }) : L.pr_noprice) + ' · '
                + esc(t('pr_cost', { cost: money(costOf(l) || 0) })) + '</small></div></div>';
            c += '<div class="pi-pb-earn" id="pi_pb_earn' + i + '"></div>';
            c += field('pi_pb_p' + i, t('pr_new', { unit: u.name }), '<input class="pi-pa-in" id="pi_pb_p' + i + '" data-li="' + i + '" data-lk="price" inputmode="decimal" value="' + esc(l.price == null ? '' : l.price) + '"'
                + (now > 0 ? ' placeholder="' + esc(t('pr_keep', { price: fmt(now) })) + '"' : '') + '>');
            h += '<div class="pi-pb-line">' + c + '</div>';
        });
        return h + why(L.why3);
    }
    function earn() {
        lines().forEach(function (l, i) {
            var el = document.getElementById('pi_pb_earn' + i); if (! el) { return; }
            var it = item(l), u = unitOf(l), price = num(l.price) || ((it.prices && it.prices[u.id]) || 0), cost = costOf(l);
            if (! price || cost === null) { el.textContent = ''; return; }
            var e = price - cost;
            el.textContent = e < 0 ? t('pr_loss', { amount: money(-e) }) : t('pr_earn', { amount: money(e) });
            el.className = 'pi-pb-earn' + (e < 0 ? ' loss' : '');
        });
    }

    /* 4. payment */
    function step4() {
        var tot = total(), pay = d().pay || 'all';
        var h = '<div class="pi-pa-card"><div class="pi-pb-big"><span>' + esc(L.pay_total) + '</span><b>' + esc(money(tot)) + '</b></div>';
        h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.pay_q) + '</span><div class="pi-pa-chips">' + ['all', 'part', 'none'].map(function (k) {
            return '<button type="button" class="pi-pa-chip" data-act="pay" data-v="' + k + '" aria-pressed="' + (pay === k) + '">' + esc(L['pay_' + k]) + '</button>';
        }).join('') + '</div></div>';
        if (pay === 'part') {
            h += field('pi_pb_amount', L.pay_amount, '<input class="pi-pa-in" id="pi_pb_amount" data-k="amount" inputmode="decimal" value="' + esc(d().amount == null ? '' : d().amount) + '">');
        }
        if (pay !== 'none' && methods().length) {
            var m = d().method || methods()[0].id;
            h += field('pi_pb_method', L.pay_method, '<select class="pi-pa-sel" id="pi_pb_method" data-k="method">' + methods().map(function (x) {
                return '<option value="' + esc(x.id) + '"' + (String(x.id) === String(m) ? ' selected' : '') + '>' + esc(x.name) + '</option>';
            }).join('') + '</select>');
        }
        h += '<div class="pi-pa-ok" id="pi_pb_left"></div></div>';
        var c = '';
        if (S.locations.length > 1) {
            c += field('pi_pb_loc', L.where, '<select class="pi-pa-sel" id="pi_pb_loc" data-k="location_id">' + S.locations.map(function (x) {
                return '<option value="' + x.id + '"' + (String(x.id) === String(loc()) ? ' selected' : '') + '>' + esc(x.name) + '</option>';
            }).join('') + '</select>');
        }
        c += field('pi_pb_date', L.date, '<input type="date" class="pi-pa-in" id="pi_pb_date" data-k="date" max="' + esc(S.today) + '" value="' + esc(d().date || S.today) + '">');
        var more = field('pi_pb_ref', L.ref, '<input class="pi-pa-in" id="pi_pb_ref" data-k="ref" placeholder="' + esc(L.ref_ph) + '" value="' + esc(d().ref || '') + '" autocomplete="off">')
            + field('pi_pb_note', L.note, '<input class="pi-pa-in" id="pi_pb_note" data-k="note" value="' + esc(d().note || '') + '" autocomplete="off">');
        c += '<details class="pi-pa-more"' + (d().ref || d().note ? ' open' : '') + '><summary>' + esc(L.more) + '</summary><div class="pi-pa-card" style="border:0;padding:6px 0 0">' + more + '</div></details>';
        return h + '<div class="pi-pa-card">' + c + '</div>' + why(L.why4);
    }
    function owedLine() {
        var el = document.getElementById('pi_pb_left'); if (! el) { return; }
        var pay = d().pay || 'all', tot = total(), left = pay === 'none' ? tot : (pay === 'part' ? Math.max(0, tot - (num(d().amount) || 0)) : 0);
        el.textContent = left > 0.004 ? t('pay_left', { amount: money(left) }) : '';
        el.style.color = left > 0.004 ? '#b54708' : '';
    }

    /* 5. check */
    function step5() {
        var r = st.check;
        if (! r) { return dots(L.checking); }
        var h = '';
        if (r.errors && r.errors.length) {
            h += '<div class="pi-pa-err"><b>' + esc(L.fix) + '</b><ul>' + r.errors.map(function (e) {
                return '<li>' + esc(e.msg) + (e.step && e.step < 5 ? ' <button type="button" data-act="goto" data-v="' + e.step + '">' + esc(L.goto) + '</button>' : '') + '</li>';
            }).join('') + '</ul></div>';
            h += '<button type="button" class="pi-pa-btn" data-act="goto" data-v="4">' + esc(L.back) + '</button>';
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
        var u = r.unusual || {};
        if (u.warnings && u.warnings.length) {
            h += '<div class="pi-pa-err"><b>' + esc(L.unusual_t) + '</b><ul>' + u.warnings.map(function (w) { return '<li>' + esc(w.text) + '</li>'; }).join('') + '</ul>'
                + (u.serious ? field('pi_pb_reason', L.unusual_reason, '<input class="pi-pa-in" id="pi_pb_reason" maxlength="300" placeholder="' + esc(L.unusual_reason_ph) + '" value="' + esc(st.reason || '') + '">') : '') + '</div>';
        }
        h += '<div class="pi-pb-line-sum">' + esc(r.summary.line) + '<br>' + esc(r.summary.stock) + '</div>';
        h += '<label class="pi-pa-check"><input type="checkbox" id="pi_pb_tick"> <span>' + esc(L.tick) + '</span></label>';
        h += '<button type="button" class="pi-pa-btn go wide" id="pi_pb_save" data-act="save" disabled>' + esc(L.tick_first) + '</button>';
        h += '<button type="button" class="pi-pa-btn wide" data-act="goto" data-v="4">' + esc(L.back) + '</button>';
        return h;
    }
    function runCheck() {
        req('POST', C.url.check, { draft: payload() }, function (r) {
            if (st.step !== 5) { return; }
            st.check = r && (r.summary || r.errors) ? r : { errors: [{ msg: L.network }] };
            draw();
        });
    }
    function saveIt(btn) {
        if (st.busy) { return; }
        var u = (st.check && st.check.unusual) || {};
        if (u.serious && ! (st.reason || '').trim()) { mark('pi_pb_reason'); return; }
        st.busy = true; btn.disabled = true; btn.textContent = L.saving;
        req('POST', C.url.create, { draft: payload(), checked: document.getElementById('pi_pb_tick').checked ? 1 : 0, unusual_ack: u.token || '', unusual_reason: st.reason || '' }, function (r) {
            st.busy = false;
            if (r && r.ok) {
                st.done = r; st.step = 6; st.d = { lines: [] }; st.items = {}; st.missing = []; st.answers = {}; st.reason = '';
                save(); draw(); body.scrollTop = 0;
                if (S) { S.recent = null; req('GET', C.url.setup, null, function (x) { if (x && x.locations) { S = x; } }); }
                try { window.dispatchEvent(new CustomEvent('pi:purchase-created', { detail: r })); } catch (x) {}
            } else {
                st.check = r && r.errors ? { errors: r.errors, warnings: r.warnings || [] } : { errors: [{ msg: L.network }] };
                if (r && r.unusual && r.errors && r.errors.length === 1 && r.errors[0].step === 5) {
                    // the warnings changed since the check (someone bought meanwhile): show them again
                    st.check = null; draw(); return;
                }
                draw();
            }
        });
    }

    /* 6. done */
    function step6() {
        var r = st.done;
        var h = '<div class="pi-pa-done"><i class="fas fa-check" aria-hidden="true"></i><h4>' + esc(L.done) + '</h4><p>' + esc(t('done_ref', { ref: r.ref, total: r.total })) + '</p>'
            + (r.left ? '<p style="color:#b54708;font-weight:600">' + esc(t('done_left', { supplier: r.supplier, amount: r.left })) + '</p>' : '') + '</div>';
        h += '<div class="pi-pa-bot">' + esc(L.done_note) + ' ' + esc(L.next_q) + '</div>';
        var label = { list: L.go_list, edit: L.go_edit, pay: L.go_pay };
        (r.links || []).forEach(function (l) { h += '<a class="pi-pa-go" href="' + esc(l[1]) + '">' + esc(label[l[0]] || l[0]) + '</a>'; });
        h += '<button type="button" class="pi-pa-go" data-act="another">' + esc(L.go_another) + '</button>';
        return h;
    }

    /* ------------------------------------------------ the AI: fill from a description, answer a question */
    function readIt(text) {
        text = (text || '').trim();
        if (! text || st.busy) { return; }
        st.busy = true;
        var w = document.createElement('div'); w.innerHTML = dots(L.reading); body.appendChild(w.firstChild);
        [].forEach.call(body.querySelectorAll('button'), function (b) { b.disabled = true; });
        req('POST', C.url.read, { text: text }, function (r) {
            st.busy = false;
            if (r && r.ok && r.draft) {
                st.d = r.draft; st.d.lines = st.d.lines || [];
                st.items = {}; (r.items || []).forEach(function (it) { st.items[it.vid] = it; });
                st.missing = r.missing || []; st.said = r.said || L.understood;
                goto(1);
            } else {
                draw();
                var e = document.createElement('div'); e.className = 'pi-pa-err'; e.textContent = (r && r.message) || L.network;
                body.appendChild(e);
                var ta = document.getElementById('pi_pb_desc'); if (ta) { ta.value = text; }
            }
        });
    }
    askForm.addEventListener('submit', function (e) {
        e.preventDefault();
        var q = askQ.value.trim();
        if (! q || st.busy) { return; }
        st.busy = true; askQ.value = '';
        var n = st.step;
        st.answers[n] = '<span class="pi-pa-dots"><i></i><i></i><i></i></span> ' + esc(L.thinking);
        draw();
        req('POST', C.url.ask, { question: q, step: n, draft: payload() }, function (r) {
            st.busy = false;
            st.answers[n] = '<b>' + esc(q) + '</b><br>' + ((r && r.ok) ? r.html : esc((r && r.message) || L.network));
            if (st.step === n) { draw(); }
        });
    });

    /* ------------------------------------------------ a product not in the list: "Add a product", then back here */
    function addNewProduct(name, missingIndex) {
        if (! window.piAddProduct) { return; }
        save();
        hide();
        window.piAddProduct('', {
            name: name || '',
            done: function (r) {
                show();
                if (missingIndex !== undefined && missingIndex !== null) { var m = st.missing.splice(missingIndex, 1)[0]; }
                req('GET', C.url.products, { vids: [r.variation_id], location_id: loc() }, function (x) {
                    var it = x && x.rows && x.rows[0];
                    if (! it) { draw(); return; }
                    st.items[it.vid] = it;
                    st.step = 2;
                    addItem(it.vid, m ? { qty: m.qty || '', cost: m.cost != null ? m.cost : undefined } : null);
                    st.answers[2] = esc(t('product_added', { name: it.name }));
                    draw();
                });
            },
            cancel: function () { show(); }
        });
    }

    /* ------------------------------------------------ typing and tapping */
    body.addEventListener('input', function (e) {
        var el = e.target;
        el.classList.remove('bad');
        if (el.id === 'pi_pb_sq') { st.supQ = el.value; findSuppliers(); return; }
        if (el.id === 'pi_pb_iq') { st.itemQ = el.value; findItems(); return; }
        if (el.id === 'pi_pb_reason') { st.reason = el.value; return; }
        if (el.dataset.sn) { d().supplier_new[el.dataset.sn] = el.value; save(); return; }
        if (el.dataset.li !== undefined && el.tagName === 'INPUT') {
            var l = lines()[+el.dataset.li]; if (! l) { return; }
            l[el.dataset.lk] = el.value;
            if (el.dataset.lk === 'cost') { l.by = 'cost'; delete l.total; }
            if (el.dataset.lk === 'total') { l.by = 'total'; l.cost = ''; }
            save();
            if (st.step === 2) { refreshTotals(); }
            if (st.step === 3) { earn(); }
            return;
        }
        if (el.dataset.k && el.tagName === 'INPUT') { d()[el.dataset.k] = el.value; save(); if (st.step === 4) { owedLine(); } }
    });
    body.addEventListener('change', function (e) {
        var el = e.target;
        if (el.id === 'pi_pb_tick') {
            var b = document.getElementById('pi_pb_save');
            b.disabled = ! el.checked; b.textContent = el.checked ? L.save : L.tick_first;
            return;
        }
        if (el.tagName === 'SELECT' && el.dataset.li !== undefined) {
            var l = lines()[+el.dataset.li]; if (! l) { return; }
            // a cost typed for the old unit follows to the new one (the same cost per single piece)
            var was = unitOf(l), c = byTotal(l) ? null : num(l.cost);
            l.unit_id = +el.value;
            var now = unitOf(l);
            if (c !== null && was && now && was.size && now.size !== was.size) { l.cost = Math.round(c / was.size * now.size * 100) / 100; }
            l.price = '';
            save(); draw();
            return;
        }
        if (el.tagName === 'SELECT' && el.dataset.k) {
            d()[el.dataset.k] = el.dataset.k === 'location_id' ? +el.value : el.value;
            if (el.dataset.k === 'location_id') { d().method = ''; }
            save(); draw();
            return;
        }
        if (el.type === 'date' && el.dataset.k) { d()[el.dataset.k] = el.value; save(); }
        if (el.type === 'date' && el.dataset.li !== undefined) { var ll = lines()[+el.dataset.li]; if (ll) { ll[el.dataset.lk] = el.value; save(); } }
    });
    body.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') { return; }
        e.preventDefault();
        if (e.target.id === 'pi_pb_iq') { if (lastItems.length) { addItem(lastItems[0].vid); } return; }
        if (e.target.id === 'pi_pb_sq') {
            var rows = st.supRows || [];
            if ((st.supQ || '').trim() && rows.length === 1) { pickSupplier(rows[0]); }
            return;
        }
        if (st.step >= 1 && st.step <= 4) { nextStep(); }
    });
    function pickSupplier(r) {
        d().supplier_id = r.id; d().supplier_name = r.name; d().supplier_owed = r.owed ? num(r.owed) : 0;
        delete d().supplier_new; delete d().market;
        st.supQ = ''; save(); goto(2);
    }
    body.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-act]');
        if (! b || b.disabled) { return; }
        var a = b.dataset.act;
        if (a === 'manual') { st.said = ''; goto(1); }
        if (a === 'read') { var ta = document.getElementById('pi_pb_desc'); readIt(ta ? ta.value : ''); }
        if (a === 'resume') {
            var o = saved();
            st.d = (o && o.d) || { lines: [] }; st.d.lines = st.d.lines || []; st.missing = (o && o.missing) || []; st.said = '';
            loadItems(function () { goto(Math.max(1, Math.min(5, (o && o.step) || 1))); });
        }
        if (a === 'discard') { try { localStorage.removeItem(C.key); } catch (x) {} st = fresh(); draw(); }
        if (a === 'sup') {
            var id = +b.dataset.id, rows = (st.supRows || []).concat(S.recent || []);
            for (var i = 0; i < rows.length; i++) { if (rows[i].id === id) { pickSupplier(rows[i]); return; } }
        }
        if (a === 'supnew') { d().supplier_new = { name: (st.supQ || '').trim(), mobile: '' }; delete d().supplier_id; delete d().market; st.supQ = ''; save(); draw(); var ph = document.getElementById('pi_pb_sphone'); if (ph) { ph.focus(); } }
        if (a === 'market') { d().market = 1; delete d().supplier_id; delete d().supplier_new; d().pay = d().pay || 'all'; st.supQ = ''; save(); goto(2); }
        if (a === 'supclear') { delete d().supplier_id; delete d().supplier_name; delete d().supplier_owed; delete d().supplier_new; delete d().market; save(); draw(); var sq = document.getElementById('pi_pb_sq'); if (sq) { sq.focus(); } }
        if (a === 'additem') { addItem(+b.dataset.vid); }
        if (a === 'rmline') { lines().splice(+b.dataset.i, 1); save(); draw(); }
        if (a === 'misssearch') { var m = st.missing[+b.dataset.i]; st.itemQ = m ? m.name : ''; draw(); var iq = document.getElementById('pi_pb_iq'); if (iq) { iq.focus(); } findItems(); }
        if (a === 'missadd') { var mm = st.missing[+b.dataset.i]; addNewProduct(mm ? mm.name : '', +b.dataset.i); }
        if (a === 'newproduct') { addNewProduct((st.itemQ || '').trim(), null); }
        if (a === 'pay') { d().pay = b.dataset.v; save(); draw(); }
        if (a === 'goto') { goto(+b.dataset.v); }
        if (a === 'save') { saveIt(b); }
        if (a === 'another') { st = fresh(); save(); if (S && ! S.recent) { load(); } else { draw(); } }
    });
    nextBtn.addEventListener('click', nextStep);
    prevBtn.addEventListener('click', prevStep);
    document.getElementById('pi_pb_back0').addEventListener('click', hide);
    document.getElementById('pi_pb_open').addEventListener('click', function () { show(); });
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-pi-record-purchase]');
        if (b) { e.preventDefault(); window.piRecordPurchase(b.getAttribute('data-pi-record-purchase') || ''); }
    });
})();
