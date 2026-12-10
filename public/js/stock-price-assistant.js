/* PosInnova: "Check stock" (window.PI_SC, App\Utils\StockCheckAssistant) and "Change a price" (window.PI_CP,
   App\Utils\PriceAssistant) in the activity bubble (layouts/partials/stock_price_assistant).
   Both: 1 find the product, 2 its stock (and the correction) / its prices (and the new ones), 3 check (summary
   from the server, tick, save), 4 done. The common part (opening, finding, checking, saving) is flow(); each
   one gives its step 2 and what it sends. window.piCheckStock(), window.piChangePrice() open them. */
(function () {
    function esc(s) { var x = document.createElement('div'); x.textContent = s == null ? '' : String(s); return x.innerHTML; }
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
    function fq(n) { n = Number(n); return isNaN(n) ? '' : (Math.round(n) === n ? n.toLocaleString('en') : n.toLocaleString('en', { maximumFractionDigits: 3 })); }
    function req(method, url, data, cb) {
        var x = new XMLHttpRequest();
        x.open(method, url + (method === 'GET' && data ? '?' + new URLSearchParams(data).toString() : ''));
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
    function chip(act, v, label, on) { return '<button type="button" class="pi-pa-chip" data-act="' + act + '" data-v="' + esc(v) + '" aria-pressed="' + (!! on) + '">' + esc(label) + '</button>'; }

    /* the common part of both flows */
    function flow(C, F) {
        var P = C.p, L = C.L;
        var view = document.getElementById(P + '_view');
        if (! view) { return; }
        var panel = document.getElementById('pi_act_panel'), body = document.getElementById(P + '_body');
        var navBox = document.getElementById(P + '_nav'), prevBtn = document.getElementById(P + '_prev'), nextBtn = document.getElementById(P + '_next');
        var title = document.getElementById('pi_act_title'), title0 = title ? title.textContent : '';
        var on = P.replace('_', '-') + '-on';
        var X = { C: C, L: L, P: P, S: null, st: null, esc: esc, num: num, fmt: fmt, fq: fq, field: field, why: why, chip: chip,
            t: function (k, o) { var s = L[k] || k; if (o) { s = s.replace(/:(\w+)/g, function (m, n) { return o[n] !== undefined ? o[n] : m; }); } return s; },
            money: function (n) { return fmt(n) + ' ' + ((X.S && X.S.currency) || ''); },
            mark: function (id) { var e = document.getElementById(id); if (e) { e.classList.add('bad'); e.focus(); } },
            draw: draw, goto: goto };
        var qTimer = null, qSeq = 0;
        function fresh() { return { step: 1, q: '', rows: null, item: null, d: {}, check: null, busy: false, done: null }; }
        X.st = fresh();

        function show() {
            // one flow at a time in the panel: the others (and the chat) are closed
            panel.className.split(/\s+/).forEach(function (c) { if (/^pi-[a-z]+-on$/.test(c)) { panel.classList.remove(c); } });
            [].forEach.call(panel.querySelectorAll('.pi-pa-view, .pi-ai-view'), function (v) { if (v !== view) { v.hidden = true; } });
            panel.classList.add(on, 'pi-flow-on'); view.hidden = false;
            if (title) { title.textContent = L.title; }
            if (window.piActivityPlace) { window.piActivityPlace(); }
            body.innerHTML = dots(L.loading); navBox.hidden = true;
            req('GET', C.url.setup, null, function (r) {
                if (! r || ! r.currency) { body.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; return; }
                X.S = r; draw();
                var q = document.getElementById(P + '_q'); if (q) { q.focus(); }
            });
        }
        function hide() {
            panel.classList.remove(on, 'pi-flow-on'); view.hidden = true;
            if (title) { title.textContent = title0; }
            if (window.piActivityPlace) { window.piActivityPlace(); }
        }
        // q (optional): open already searching for it ("Find a product" opens them on its product)
        window[F.fn] = function (q) { if (window.piActivityOpen) { window.piActivityOpen(); } X.st = fresh(); if (typeof q === 'string' && q) { X.st.q = q; } show(); };

        function goto(n) { X.st.step = n; X.st.check = null; draw(); body.scrollTop = 0; }
        function draw() {
            var st = X.st, n = st.step;
            var names = { 1: L.st1, 2: L.st2, 3: L.st3 };
            document.getElementById(P + '_stepname').textContent = n <= 3 ? X.t('step_of', { n: n, name: names[n] }) : '';
            [].forEach.call(document.querySelectorAll('#' + P + '_prog i'), function (b, i) { b.className = i < n ? 'on' : ''; });
            navBox.hidden = ! (n === 2 && F.canNext(X));
            body.innerHTML = n === 1 ? step1() : n === 2 ? F.step2(X) : n === 3 ? step3() : step4();
            if (n === 1 && st.q) { find(); }
            if (n === 2 && F.live) { F.live(X); }
            if (n === 3 && ! st.check) { runCheck(); }
        }

        /* 1. find the product */
        function step1() {
            var c = field(P + '_q', L.search, '<input class="pi-pa-in" id="' + P + '_q" placeholder="' + esc(L.search_ph) + '" autocomplete="off" value="' + esc(X.st.q || '') + '">');
            return '<div class="pi-pa-card">' + c + '<div class="pi-pb-res" id="' + P + '_res"></div></div>' + why(L.why1);
        }
        function find() {
            clearTimeout(qTimer);
            var q = (X.st.q || '').trim(), box = document.getElementById(P + '_res');
            if (! box) { return; }
            if (q.length < 2) { box.innerHTML = ''; return; }
            var seq = ++qSeq;
            qTimer = setTimeout(function () {
                req('GET', C.url.products, F.query(X, q), function (r) {
                    var b = document.getElementById(P + '_res');
                    if (! b || seq !== qSeq) { return; }
                    X.st.rows = (r && r.rows) || [];
                    b.innerHTML = X.st.rows.length ? X.st.rows.map(function (it) {
                        return '<button type="button" class="pi-pb-row" data-act="pick" data-vid="' + it.vid + '"><span>' + esc(it.name) + (it.sku ? '<small>' + esc(it.sku) + '</small>' : '') + '</span>'
                            + '<span class="pi-pb-owed" style="color:#101828">' + esc(F.rowSide(X, it)) + '</span></button>';
                    }).join('') : '<div style="font-size:13px;color:#475467">' + esc(L.none_found) + '</div>';
                });
            }, 280);
        }
        function pick(vid) {
            body.innerHTML = dots(L.loading);
            req('GET', C.url.products, { vid: vid }, function (r) {
                if (! r || ! r.ok) { goto(1); return; }
                X.st.item = r.item; X.st.d = F.start(X, r.item); goto(2);
            });
        }

        /* 3. check */
        function step3() {
            var r = X.st.check;
            if (! r) { return dots(L.checking); }
            var h = '';
            if (r.errors && r.errors.length) {
                h += '<div class="pi-pa-err"><b>' + esc(L.fix_t) + '</b><ul>' + r.errors.map(function (e) {
                    return '<li>' + esc(e.msg) + (e.step && e.step < 3 ? ' <button type="button" data-act="goto" data-v="' + e.step + '">' + esc(L.goto) + '</button>' : '') + '</li>';
                }).join('') + '</ul></div>';
                return h + '<button type="button" class="pi-pa-btn" data-act="goto" data-v="2">' + esc(L.back) + '</button>';
            }
            h += '<div class="pi-pa-bot">' + esc(L.summary_intro) + '</div>';
            r.summary.sections.forEach(function (s) {
                h += '<div class="pi-pa-sec"><h4>' + esc(s.title) + ' <button type="button" data-act="goto" data-v="2">' + esc(L.change) + '</button></h4>'
                    + s.rows.map(function (kv) { return '<div class="pi-pa-kv"><span>' + esc(kv[0]) + '</span><b>' + esc(kv[1]) + '</b></div>'; }).join('') + '</div>';
            });
            if (r.warnings && r.warnings.length) {
                h += '<div class="pi-pa-warn"><b>' + esc(L.warn_t) + '</b><ul>' + r.warnings.map(function (w) { return '<li>' + esc(w.msg) + '</li>'; }).join('') + '</ul></div>';
            }
            if (r.summary.line) { h += '<div class="pi-pb-line-sum">' + esc(r.summary.line) + '</div>'; }
            h += '<label class="pi-pa-check"><input type="checkbox" id="' + P + '_tick"> <span>' + esc(L.tick) + '</span></label>';
            h += '<button type="button" class="pi-pa-btn go wide" id="' + P + '_save" data-act="save" disabled>' + esc(L.tick_first) + '</button>';
            h += '<button type="button" class="pi-pa-btn wide" data-act="goto" data-v="2">' + esc(L.back) + '</button>';
            return h;
        }
        function runCheck() {
            req('POST', C.url.check, { draft: F.payload(X) }, function (r) {
                if (X.st.step !== 3) { return; }
                X.st.check = r && (r.summary || r.errors) ? r : { errors: [{ msg: L.network }] };
                draw();
            });
        }
        function saveIt(btn) {
            if (X.st.busy) { return; }
            X.st.busy = true; btn.disabled = true; btn.textContent = L.saving;
            req('POST', C.url.create, { draft: F.payload(X), checked: document.getElementById(P + '_tick').checked ? 1 : 0 }, function (r) {
                X.st.busy = false;
                if (r && r.ok) {
                    X.st.done = r; X.st.step = 4; draw(); body.scrollTop = 0;
                    try { window.dispatchEvent(new CustomEvent(F.evt, { detail: r })); } catch (x) {}
                } else {
                    X.st.check = r && r.errors ? { errors: r.errors, warnings: r.warnings || [] } : { errors: [{ msg: L.network }] };
                    draw();
                }
            });
        }

        /* 4. done */
        function step4() {
            var r = X.st.done;
            var h = '<div class="pi-pa-done"><i class="fas fa-check" aria-hidden="true"></i><h4>' + esc(L.done) + '</h4><p>' + esc(F.doneLine(X, r)) + '</p></div>';
            if (r.edit) { h += '<a class="pi-pa-go" href="' + esc(r.edit) + '">' + esc(L.go_edit) + '</a>'; }
            h += '<button type="button" class="pi-pa-go" data-act="another">' + esc(L.another) + '</button>';
            return h;
        }

        /* typing and tapping */
        body.addEventListener('input', function (e) {
            var el = e.target;
            el.classList.remove('bad');
            if (el.id === P + '_q') { X.st.q = el.value; find(); return; }
            if (F.input) { F.input(X, el); }
        });
        body.addEventListener('change', function (e) {
            var el = e.target;
            if (el.id === P + '_tick') {
                var b = document.getElementById(P + '_save');
                b.disabled = ! el.checked; b.textContent = el.checked ? L.save : L.tick_first;
                return;
            }
            if (F.change) { F.change(X, el); }
        });
        body.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' || e.target.tagName !== 'INPUT') { return; }
            e.preventDefault();
            if (e.target.id === P + '_q') { var r = X.st.rows || []; if (r.length) { pick(r[0].vid); } return; }
            if (X.st.step === 2 && F.canNext(X)) { next(); }
        });
        body.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('[data-act]');
            if (! b || b.disabled) { return; }
            var a = b.dataset.act;
            if (a === 'pick') { pick(+b.dataset.vid); return; }
            if (a === 'goto') { goto(+b.dataset.v); return; }
            if (a === 'save') { saveIt(b); return; }
            if (a === 'another') { X.st = fresh(); draw(); var q = document.getElementById(P + '_q'); if (q) { q.focus(); } return; }
            if (a === 'other') { X.st.q = ''; goto(1); var q2 = document.getElementById(P + '_q'); if (q2) { q2.focus(); } return; }
            if (F.click) { F.click(X, a, b); }
        });
        function next() { if (F.valid(X)) { goto(3); } }
        nextBtn.addEventListener('click', next);
        prevBtn.addEventListener('click', function () { X.st.q = ''; goto(1); });
        document.getElementById(P + '_back0').addEventListener('click', hide);
        document.getElementById(P + '_open').addEventListener('click', function () { X.st = fresh(); show(); });
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('[' + F.attr + ']');
            if (b) { e.preventDefault(); window[F.fn](); }
        });
    }

    /* ---------------------------------------------------------------- Check stock */
    function unitBase(it) { for (var i = 0; i < it.units.length; i++) { if (it.units[i].id === it.unit_id) { return it.units[i]; } } return it.units[0]; }
    // "78 tablets = 7 card-10 + 8"
    function packs(it, qty) {
        var big = it.units.slice().sort(function (a, b) { return b.size - a.size; })[0], base = unitBase(it);
        if (! big || big.size <= 1 || qty < big.size) { return ''; }
        var n = Math.floor(qty / big.size), rest = Math.round((qty - n * big.size) * 1000) / 1000;
        return '= ' + fq(n) + ' ' + big.name + (rest ? ' + ' + fq(rest) : '');
    }
    var STOCK = {
        fn: 'piCheckStock', attr: 'data-pi-check-stock', evt: 'pi:stock-corrected',
        query: function (X, q) { return { q: q, location_id: X.S.locations.length ? X.S.locations[0].id : 0 }; },
        rowSide: function (X, it) { return it.stock === null ? '' : X.t('in_stock', { n: fq(it.stock) }); },
        start: function (X, it) { return { location_id: it.at.length ? it.at[0].id : null, unit_id: it.unit_id, fix: false }; },
        canNext: function (X) { return X.st.d.fix; },
        at: function (X) { var it = X.st.item; for (var i = 0; i < it.at.length; i++) { if (it.at[i].id === X.st.d.location_id) { return it.at[i]; } } return it.at[0]; },
        step2: function (X) {
            var it = X.st.item, d = X.st.d, base = unitBase(it), esc = X.esc, at = STOCK.at(X);
            var h = '<div class="pi-pa-card"><div class="pi-pb-chosen"><div><b>' + esc(it.name) + '</b>' + (it.sku ? '<small>' + esc(it.sku) + '</small>' : '') + '</div>'
                + '<button type="button" class="pi-pa-link" data-act="other">' + esc(X.L.change) + '</button></div>';
            h += '<span class="pi-pa-lbl">' + esc(X.L.at) + '</span>';
            it.at.forEach(function (a) {
                h += '<div class="pi-pa-kv"><span>' + esc(a.name) + '</span><b>' + esc(fq(a.qty) + ' ' + base.name) + (packs(it, a.qty) ? ' <small style="font-weight:400;color:#475467">' + esc(packs(it, a.qty)) + '</small>' : '') + '</b></div>';
            });
            if (X.S.lots) {
                h += '<span class="pi-pa-lbl">' + esc(X.t('batches', { branch: at.name })) + '</span>';
                h += at.batches.length ? at.batches.map(function (b) {
                    return '<div class="pi-pa-kv"><span>' + esc((b.lot || '—') + (b.exp_f ? ' · ' + X.L.exp + ' ' + b.exp_f : '')) + (b.expired ? ' <b style="color:#b42318">' + esc(X.L.expired) + '</b>' : '') + '</span><b>' + esc(fq(b.qty)) + '</b></div>';
                }).join('') : '<small style="color:#475467">' + esc(X.L.no_batch) + '</small>';
            }
            if (! d.fix) {
                h += '<div class="pi-pa-row"><button type="button" class="pi-pa-btn" data-act="right">' + esc(X.L.right) + '</button>'
                    + (X.S.can_correct ? '<button type="button" class="pi-pa-btn go" data-act="fix">' + esc(X.L.fix) + '</button>' : '') + '</div>';
                if (d.right) { h += '<div class="pi-pa-ok">' + esc(X.L.right_done) + '</div>'; }
                if (! X.S.can_correct) { h += '<small style="color:#475467">' + esc(X.L.no_right) + '</small>'; }
                return h + '</div>';
            }
            h += '</div><div class="pi-pa-card">';
            if (it.at.length > 1) {
                h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(X.L.where) + '</span><div class="pi-pa-chips">' + it.at.map(function (a) { return X.chip('loc', a.id, a.name, a.id === at.id); }).join('') + '</div></div>';
            }
            if (X.S.lots && at.batches.length) {
                h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(X.L.which_batch) + '</span><div class="pi-pa-chips">' + X.chip('batch', '', X.L.any_batch, ! d.batch)
                    + at.batches.map(function (b) { return X.chip('batch', b.id, (b.lot || '—') + (b.exp_f ? ' · ' + b.exp_f : '') + ' (' + fq(b.qty) + ')', d.batch === b.id); }).join('') + '</div></div>';
            }
            var inp = '<input class="pi-pa-in" id="' + X.P + '_counted" data-k="counted" inputmode="decimal" autocomplete="off" style="font-size:20px;font-weight:700" value="' + esc(d.counted == null ? '' : d.counted) + '">';
            if (it.units.length > 1) {
                h += '<div class="pi-pa-row">' + X.field(X.P + '_counted', X.L.counted, inp) + X.field(X.P + '_unit', X.L.counted_in, '<select class="pi-pa-sel" id="' + X.P + '_unit" data-k="unit_id">'
                    + it.units.map(function (u) { return '<option value="' + u.id + '"' + (u.id === d.unit_id ? ' selected' : '') + '>' + esc(u.name + (u.size !== 1 ? ' (' + fq(u.size) + ')' : '')) + '</option>'; }).join('') + '</select>') + '</div>';
            } else {
                h += X.field(X.P + '_counted', X.L.counted, inp);
            }
            h += '<div class="pi-pa-ok" id="' + X.P + '_goes"></div>';
            h += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(X.L.reason) + '</span><div class="pi-pa-chips" id="' + X.P + '_reasons">' + X.S.reasons.map(function (r) { return X.chip('reason', r.id, r.name, d.reason === r.id); }).join('') + '</div></div>';
            h += X.field(X.P + '_note', X.L.note, '<input class="pi-pa-in" id="' + X.P + '_note" data-k="note" maxlength="300" placeholder="' + esc(X.L.note_ph) + '" value="' + esc(d.note || '') + '" autocomplete="off">');
            return h + '</div>' + X.why(X.L.why2);
        },
        live: function (X) {
            var el = document.getElementById(X.P + '_goes'); if (! el) { return; }
            var it = X.st.item, d = X.st.d, at = STOCK.at(X), base = unitBase(it), c = X.num(d.counted);
            var u = it.units.filter(function (x) { return x.id === d.unit_id; })[0] || base;
            var now = at.qty;
            if (d.batch) { at.batches.forEach(function (b) { if (b.id === d.batch) { now = b.qty; } }); }
            if (c === null) { el.textContent = ''; return; }
            var real = Math.round(c * u.size * 10000) / 10000, diff = Math.round((real - now) * 10000) / 10000;
            el.textContent = X.t('goes', { from: fq(now) + ' ' + base.name, to: fq(real) + ' ' + base.name, diff: (diff > 0 ? '+' : diff < 0 ? '−' : '') + fq(Math.abs(diff)) });
            el.style.color = diff < 0 ? '#b54708' : (diff > 0 ? '#067647' : '#475467');
            // only the reasons that fit: fewer (damaged, expired, lost, counted wrong) / more (counted wrong, found)
            X.S.reasons.forEach(function (r) {
                var b = document.querySelector('#' + X.P + '_reasons [data-v="' + r.id + '"]'); if (! b) { return; }
                b.hidden = (diff > 0 && r.more < 0) || (diff < 0 && r.more > 0);
                if (b.hidden && d.reason === r.id) { d.reason = null; b.setAttribute('aria-pressed', 'false'); }
            });
        },
        valid: function (X) {
            var d = X.st.d;
            if (X.num(d.counted) === null || X.num(d.counted) < 0) { X.mark(X.P + '_counted'); return false; }
            if (! d.reason) { var r = document.getElementById(X.P + '_reasons'); if (r) { r.scrollIntoView({ block: 'center' }); } return false; }
            return true;
        },
        input: function (X, el) { if (el.dataset.k) { X.st.d[el.dataset.k] = el.value; if (el.dataset.k === 'counted') { STOCK.live(X); } } },
        change: function (X, el) { if (el.dataset.k === 'unit_id') { X.st.d.unit_id = +el.value; STOCK.live(X); } },
        click: function (X, a, b) {
            var d = X.st.d;
            if (a === 'right') { d.right = true; X.draw(); }
            if (a === 'fix') { d.fix = true; X.draw(); var c = document.getElementById(X.P + '_counted'); if (c) { c.focus(); } }
            if (a === 'loc') { d.location_id = +b.dataset.v; d.batch = null; X.draw(); }
            if (a === 'batch') { d.batch = b.dataset.v ? +b.dataset.v : null; X.draw(); }
            if (a === 'reason') { d.reason = b.dataset.v; [].forEach.call(document.querySelectorAll('#' + X.P + '_reasons [data-act]'), function (x) { x.setAttribute('aria-pressed', String(x === b)); }); }
        },
        payload: function (X) {
            var d = X.st.d;
            return { vid: X.st.item.vid, location_id: d.location_id, batch: d.batch || null, counted: d.counted, unit_id: d.unit_id, reason: d.reason, note: d.note || '' };
        },
        doneLine: function (X, r) { return X.t('done_line', { name: r.name, branch: r.branch, after: r.after }); }
    };

    /* ---------------------------------------------------------------- Change a price */
    var PRICE = {
        fn: 'piChangePrice', attr: 'data-pi-change-price', evt: 'pi:price-changed',
        query: function (X, q) { return { q: q }; },
        rowSide: function (X, it) { var u = unitBase(it); return u ? X.fmt(u.price) : ''; },
        start: function () { return { prices: {} }; },
        canNext: function () { return true; },
        step2: function (X) {
            var it = X.st.item, esc = X.esc;
            var h = '<div class="pi-pa-card"><div class="pi-pb-chosen"><div><b>' + esc(it.name) + '</b>' + (it.sku ? '<small>' + esc(it.sku) + '</small>' : '') + '</div>'
                + '<button type="button" class="pi-pa-link" data-act="other">' + esc(X.L.change) + '</button></div></div>';
            it.units.forEach(function (u) {
                var sub = [X.t('now', { price: X.money(u.price) }), u.cost ? X.t('cost', { cost: X.money(u.cost) }) : null, ! u.own ? X.L.follows : null].filter(Boolean).join(' · ');
                h += '<div class="pi-pb-line"><div class="pi-pb-lhead"><div><b>1 ' + esc(u.name) + (u.size !== 1 ? ' (' + fq(u.size) + ')' : '') + '</b><small>' + esc(sub) + '</small></div></div>'
                    + X.field(X.P + '_p' + u.id, X.t('new', { unit: u.name }), '<input class="pi-pa-in" id="' + X.P + '_p' + u.id + '" data-u="' + u.id + '" inputmode="decimal" autocomplete="off" placeholder="' + esc(X.t('keep', { price: X.fmt(u.price) })) + '" value="' + esc(X.st.d.prices[u.id] == null ? '' : X.st.d.prices[u.id]) + '">')
                    + '<div class="pi-pb-earn" id="' + X.P + '_e' + u.id + '"></div></div>';
            });
            return h + X.why(X.L.why2);
        },
        live: function (X) {
            var it = X.st.item, single = X.num(X.st.d.prices[unitBase(it).id]);
            it.units.forEach(function (u) {
                var el = document.getElementById(X.P + '_e' + u.id); if (! el) { return; }
                var p = X.num(X.st.d.prices[u.id]);
                // a pack with no own price follows a new single price
                if (p === null && u.size !== 1 && ! u.own && single !== null) { p = single * u.size; }
                if (p === null) { p = u.price; }
                if (! u.cost || ! p) { el.textContent = ''; return; }
                var e = p - u.cost;
                el.textContent = e < 0 ? X.t('lose', { amount: X.money(-e) }) : X.t('earn', { amount: X.money(e), pct: Math.round(e / u.cost * 100) });
                el.className = 'pi-pb-earn' + (e < 0 ? ' loss' : '');
            });
        },
        valid: function (X) {
            var any = false;
            X.st.item.units.forEach(function (u) { if (X.num(X.st.d.prices[u.id]) !== null) { any = true; } });
            if (! any) { X.mark(X.P + '_p' + unitBase(X.st.item).id); }
            return any;
        },
        input: function (X, el) { if (el.dataset.u) { X.st.d.prices[el.dataset.u] = el.value; PRICE.live(X); } },
        payload: function (X) { return { vid: X.st.item.vid, prices: X.st.d.prices }; },
        doneLine: function (X, r) { return X.t('done_line', { name: r.name }); }
    };

    function start() {
        if (window.PI_SC && ! window.PI_SC.started) { window.PI_SC.started = true; flow(window.PI_SC, STOCK); }
        if (window.PI_CP && ! window.PI_CP.started) { window.PI_CP.started = true; flow(window.PI_CP, PRICE); }
    }
    start();
})();
