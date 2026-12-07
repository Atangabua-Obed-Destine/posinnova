/* PosInnova: "Record an expense" in the activity bubble (layouts/partials/expense_assistant, App\Utils\ExpenseAssistant).
   Steps: 1 what for (same as before, the business's kinds of expense, ready-made ones, something else; what exactly),
   2 how much and how paid (or not paid yet; date, branch, receipt number), 3 check (summary from the server, tick,
   save), 4 done. window.piRecordExpense() opens it. */
(function () {
    var C = window.PI_XP;
    var view = document.getElementById('pi_xp_view');
    if (! C || ! view) { return; }
    var L = C.L;
    var panel = document.getElementById('pi_act_panel'), body = document.getElementById('pi_xp_body');
    var navBox = document.getElementById('pi_xp_nav'), prevBtn = document.getElementById('pi_xp_prev'), nextBtn = document.getElementById('pi_xp_next');
    var title = document.getElementById('pi_act_title'), title0 = title ? title.textContent : '';
    var S = null;
    function fresh() { return { step: 1, d: { pay: 'paid' }, check: null, busy: false, done: null }; }
    var st = fresh();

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
    function req(method, url, data, cb) {
        var x = new XMLHttpRequest();
        x.open(method, url);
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
    function chip(act, v, label, on, extra) { return '<button type="button" class="pi-pa-chip"' + (extra || '') + ' data-act="' + act + '" data-v="' + esc(v) + '" aria-pressed="' + (!! on) + '">' + esc(label) + '</button>'; }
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
    function cat() { for (var i = 0; S && i < S.categories.length; i++) { if (S.categories[i].id === d().category_id) { return S.categories[i]; } } return null; }
    function chosen() { return !! (d().category_id || (d().category_new && d().category_new.trim().length >= 2)); }
    function payload() {
        var o = { what: d().what || '', amount: d().amount, pay: d().pay, location_id: loc(), date: d().date || (S && S.today), ref: d().ref || '' };
        if (d().category_id) { o.category_id = d().category_id; if (d().sub_category_id) { o.sub_category_id = d().sub_category_id; } } else { o.category_new = d().category_new || ''; }
        if (o.pay === 'paid') { o.method = method(); }
        return o;
    }

    /* ------------------------------------------------ opening and closing */
    function show() {
        // one flow at a time in the panel: the others (and the chat) are closed
        panel.className.split(/\s+/).forEach(function (c) { if (/^pi-[a-z]+-on$/.test(c)) { panel.classList.remove(c); } });
        [].forEach.call(panel.querySelectorAll('.pi-pa-view, .pi-ai-view'), function (v) { if (v !== view) { v.hidden = true; } });
        panel.classList.add('pi-xp-on', 'pi-flow-on'); view.hidden = false;
        if (title) { title.textContent = L.title; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
        body.innerHTML = dots(L.loading); navBox.hidden = true;
        req('GET', C.url.setup, null, function (r) {
            if (! r || ! r.locations) { body.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; return; }
            S = r; draw();
        });
    }
    function hide() {
        panel.classList.remove('pi-xp-on', 'pi-flow-on'); view.hidden = true;
        if (title) { title.textContent = title0; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
    }
    window.piRecordExpense = function () {
        if (window.piActivityOpen) { window.piActivityOpen(); }
        st = fresh(); show();
    };

    /* ------------------------------------------------ steps */
    function goto(n) { st.step = n; st.check = null; draw(); body.scrollTop = 0; }
    function nextStep() {
        if (st.step === 1) {
            if (! chosen()) { if (d().category_new !== undefined) { mark('pi_xp_new'); } else { var c = document.getElementById('pi_xp_cats'); if (c) { c.scrollIntoView({ block: 'center' }); } } return; }
            goto(2); var a = document.getElementById('pi_xp_amount'); if (a && ! d().amount) { a.focus(); }
            return;
        }
        if (st.step === 2) {
            if (! (num(d().amount) > 0)) { mark('pi_xp_amount'); return; }
            goto(3);
        }
    }
    function draw() {
        var n = st.step;
        var names = { 1: L.st1, 2: L.st2, 3: L.st3 };
        document.getElementById('pi_xp_stepname').textContent = n <= 3 ? t('step_of', { n: n, name: names[n] }) : '';
        [].forEach.call(document.querySelectorAll('#pi_xp_prog i'), function (b, i) { b.className = i < n ? 'on' : ''; });
        navBox.hidden = ! (n === 1 || n === 2);
        prevBtn.hidden = n === 1;
        nextBtn.textContent = n === 2 ? L.to_check : L.next;
        body.innerHTML = [null, step1, step2, step3, step4][n]();
        if (n === 3 && ! st.check) { runCheck(); }
    }

    /* 1. what for */
    function step1() {
        var h = '';
        if (S.recent && S.recent.length) {
            h += '<div class="pi-pa-card"><span class="pi-pa-lbl">' + esc(L.again) + '</span><div class="pi-pb-res">' + S.recent.map(function (r, i) {
                return '<button type="button" class="pi-pb-row" data-act="again" data-i="' + i + '"><span>' + esc(r.name) + (r.what ? '<small>' + esc(r.what) + '</small>' : '') + '</span><span class="pi-pb-owed" style="color:#101828">' + esc(r.amount_f) + '</span></button>';
            }).join('') + '</div></div>';
        }
        var c = '<span class="pi-pa-lbl">' + esc(L.cats) + '</span><div class="pi-pa-chips" id="pi_xp_cats">';
        c += S.categories.map(function (x) { return chip('cat', x.id, x.name, d().category_id === x.id); }).join('');
        // ready-made kinds not in the business yet (made when the expense is saved)
        c += S.suggest.map(function (x) { return chip('catnew', x, x, ! d().category_id && d().category_new === x, ' style="border-style:dashed"'); }).join('');
        c += chip('catother', '', L.cat_new, d().category_new !== undefined && S.suggest.indexOf(d().category_new) < 0 && ! d().category_id);
        c += '</div>';
        if (d().category_new !== undefined && S.suggest.indexOf(d().category_new) < 0 && ! d().category_id) {
            c += field('pi_xp_new', L.cat_new, '<input class="pi-pa-in" id="pi_xp_new" data-k="category_new" maxlength="60" placeholder="' + esc(L.cat_new_ph) + '" value="' + esc(d().category_new || '') + '" autocomplete="off">');
        }
        var k = cat();
        if (k && k.subs.length) {
            c += '<span class="pi-pa-lbl">' + esc(L.sub) + '</span><div class="pi-pa-chips">' + chip('sub', '', L.sub_none, ! d().sub_category_id)
                + k.subs.map(function (x) { return chip('sub', x.id, x.name, d().sub_category_id === x.id); }).join('') + '</div>';
        }
        c += field('pi_xp_what', L.what, '<input class="pi-pa-in" id="pi_xp_what" data-k="what" maxlength="300" placeholder="' + esc(L.what_ph) + '" value="' + esc(d().what || '') + '" autocomplete="off">');
        return h + '<div class="pi-pa-card">' + c + '</div>' + why(L.why1);
    }

    /* 2. how much */
    function step2() {
        var h = '<div class="pi-pa-card">' + field('pi_xp_amount', L.amount, '<input class="pi-pa-in" id="pi_xp_amount" data-k="amount" inputmode="decimal" autocomplete="off" style="font-size:20px;font-weight:700" value="' + esc(d().amount == null ? '' : d().amount) + '">');
        h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.pay_q) + '</span><div class="pi-pa-chips">' + chip('pay', 'paid', L.pay_paid, d().pay === 'paid') + chip('pay', 'unpaid', L.pay_unpaid, d().pay === 'unpaid') + '</div></div>';
        if (d().pay === 'paid') {
            var mm = method();
            h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.how_paid) + '</span><div class="pi-pa-chips">' + methods().map(function (x) { return chip('method', x.id, x.name, x.id === mm); }).join('') + '</div></div>';
            if (S.register && mm === 'cash') { h += '<div class="pi-pa-ok">' + esc(L.from_drawer) + '</div>'; }
        }
        h += '</div>';
        var more = '';
        if (S.locations.length > 1) {
            more += field('pi_xp_loc', L.where, '<select class="pi-pa-sel" id="pi_xp_loc" data-k="location_id">' + S.locations.map(function (x) {
                return '<option value="' + x.id + '"' + (String(x.id) === String(loc()) ? ' selected' : '') + '>' + esc(x.name) + '</option>';
            }).join('') + '</select>');
        }
        more += field('pi_xp_date', L.date, '<input type="date" class="pi-pa-in" id="pi_xp_date" data-k="date" max="' + esc(S.today) + '" value="' + esc(d().date || S.today) + '">');
        more += field('pi_xp_ref', L.ref, '<input class="pi-pa-in" id="pi_xp_ref" data-k="ref" maxlength="60" placeholder="' + esc(L.ref_ph) + '" value="' + esc(d().ref || '') + '" autocomplete="off">');
        h += '<div class="pi-pa-card"><details class="pi-pa-more"' + (d().ref || (d().date && d().date !== S.today) ? ' open' : '') + '><summary>' + esc(L.more) + '</summary><div class="pi-pa-card" style="border:0;padding:6px 0 0">' + more + '</div></details></div>';
        return h + why(L.why2);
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
            return h + '<button type="button" class="pi-pa-btn" data-act="goto" data-v="2">' + esc(L.back) + '</button>';
        }
        h += '<div class="pi-pa-bot">' + esc(L.summary_intro) + '</div>';
        r.summary.sections.forEach(function (s) {
            h += '<div class="pi-pa-sec"><h4>' + esc(s.title) + ' <button type="button" data-act="goto" data-v="1">' + esc(L.change) + '</button></h4>'
                + s.rows.map(function (kv) { return '<div class="pi-pa-kv"><span>' + esc(kv[0]) + '</span><b>' + esc(kv[1]) + '</b></div>'; }).join('') + '</div>';
        });
        if (r.warnings && r.warnings.length) {
            h += '<div class="pi-pa-warn"><b>' + esc(L.warn_t) + '</b><ul>' + r.warnings.map(function (w) { return '<li>' + esc(w.msg) + '</li>'; }).join('') + '</ul></div>';
        }
        if (r.summary.line) { h += '<div class="pi-pb-line-sum">' + esc(r.summary.line) + '</div>'; }
        h += '<label class="pi-pa-check"><input type="checkbox" id="pi_xp_tick"> <span>' + esc(L.tick) + '</span></label>';
        h += '<button type="button" class="pi-pa-btn go wide" id="pi_xp_save" data-act="save" disabled>' + esc(L.tick_first) + '</button>';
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
        req('POST', C.url.create, { draft: payload(), checked: document.getElementById('pi_xp_tick').checked ? 1 : 0 }, function (r) {
            st.busy = false;
            if (r && r.ok) {
                st.done = r; st.step = 4; draw(); body.scrollTop = 0;
                try { window.dispatchEvent(new CustomEvent('pi:expense-recorded', { detail: r })); } catch (x) {}
            } else {
                st.check = r && r.errors ? { errors: r.errors, warnings: r.warnings || [] } : { errors: [{ msg: L.network }] };
                draw();
            }
        });
    }

    /* 4. done */
    function step4() {
        var r = st.done;
        var h = '<div class="pi-pa-done"><i class="fas fa-check" aria-hidden="true"></i><h4>' + esc(L.done) + '</h4><p>' + esc(t('done_line', { amount: r.amount, what: r.what })) + ' · ' + esc(r.ref || '') + '</p>'
            + (! r.paid ? '<p style="color:#b54708;font-weight:600">' + esc(L.done_unpaid) + '</p>' : (r.register ? '<p>' + esc(L.done_register) + '</p>' : '')) + '</div>';
        if (r.list) { h += '<a class="pi-pa-go" href="' + esc(r.list) + '">' + esc(L.go_list) + '</a>'; }
        h += '<button type="button" class="pi-pa-go" data-act="another">' + esc(L.another) + '</button>';
        return h;
    }

    /* ------------------------------------------------ typing and tapping */
    body.addEventListener('input', function (e) {
        var el = e.target;
        el.classList.remove('bad');
        if (el.dataset.k && el.tagName === 'INPUT') { d()[el.dataset.k] = el.value; }
    });
    body.addEventListener('change', function (e) {
        var el = e.target;
        if (el.id === 'pi_xp_tick') {
            var b = document.getElementById('pi_xp_save');
            b.disabled = ! el.checked; b.textContent = el.checked ? L.save : L.tick_first;
            return;
        }
        if (el.tagName === 'SELECT' && el.dataset.k) { d()[el.dataset.k] = el.dataset.k === 'location_id' ? +el.value : el.value; draw(); return; }
        if (el.type === 'date' && el.dataset.k) { d()[el.dataset.k] = el.value; }
    });
    body.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') { return; }
        e.preventDefault();
        if (st.step === 1 || st.step === 2) { nextStep(); }
    });
    body.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-act]');
        if (! b || b.disabled) { return; }
        var a = b.dataset.act;
        if (a === 'again') {
            var r = S.recent[+b.dataset.i];
            st.d = { pay: 'paid', category_id: r.category_id, sub_category_id: r.sub_category_id, amount: String(r.amount), what: r.what, location_id: d().location_id };
            goto(2); var am = document.getElementById('pi_xp_amount'); if (am) { am.focus(); }
        }
        if (a === 'cat') { d().category_id = +b.dataset.v; delete d().category_new; delete d().sub_category_id; draw(); }
        if (a === 'catnew') { delete d().category_id; delete d().sub_category_id; d().category_new = b.dataset.v; draw(); }
        if (a === 'catother') { delete d().category_id; delete d().sub_category_id; d().category_new = ''; draw(); var n = document.getElementById('pi_xp_new'); if (n) { n.focus(); } }
        if (a === 'sub') { d().sub_category_id = b.dataset.v ? +b.dataset.v : null; draw(); }
        if (a === 'pay') { d().pay = b.dataset.v; draw(); }
        if (a === 'method') { d().method = b.dataset.v; draw(); }
        if (a === 'goto') { goto(+b.dataset.v); }
        if (a === 'save') { saveIt(b); }
        if (a === 'another') { st = fresh(); show(); }
    });
    nextBtn.addEventListener('click', nextStep);
    prevBtn.addEventListener('click', function () { goto(1); });
    document.getElementById('pi_xp_back0').addEventListener('click', hide);
    document.getElementById('pi_xp_open').addEventListener('click', function () { st = fresh(); show(); });
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-pi-record-expense]');
        if (b) { e.preventDefault(); window.piRecordExpense(); }
    });
})();
