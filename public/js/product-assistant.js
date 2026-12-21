/* PosInnova: "Add a product" in the activity bubble (layouts/partials/product_assistant, App\Utils\ProductAssistant).
   Steps: 0 start (describe it / continue an unfinished one), 1 what it is, 2 how it is sold, 3 prices, 4 stock,
   5 check (summary from the server, tick, create), 6 done. The draft is kept on this device until it is created.
   window.piAddProduct(text) opens it (from the assistant's chat too). */
(function () {
    var C = window.PI_PA;
    var view = document.getElementById('pi_pa_view');
    if (! C || ! view) { return; }
    var L = C.L;
    var panel = document.getElementById('pi_act_panel'), body = document.getElementById('pi_pa_body');
    var navBox = document.getElementById('pi_pa_nav'), prevBtn = document.getElementById('pi_pa_prev'), nextBtn = document.getElementById('pi_pa_next');
    var askForm = document.getElementById('pi_pa_ask'), askQ = document.getElementById('pi_pa_q');
    var title = document.getElementById('pi_act_title'), title0 = title ? title.textContent : '';
    var S = null;                 // what the server says the flow needs (units, categories, …)
    var st = { step: 0, d: {}, image: null, imageUrl: null, answers: {}, said: '', check: null, busy: false, done: null };
    var findTimer = null, scan = null;
    var hook = null;              // opened from "Record a purchase": {name, done(result), cancel()}; no stock step (the purchase brings it)

    /* ------------------------------------------------ small helpers */
    function esc(s) { var x = document.createElement('div'); x.textContent = s == null ? '' : String(s); return x.innerHTML; }
    function t(k, o) { var s = L[k] || k; if (o) { s = s.replace(/:(\w+)/g, function (m, n) { return o[n] !== undefined ? o[n] : m; }); } return s; }
    function num(v) {
        if (v === null || v === undefined || v === '') { return null; }
        if (typeof v === 'number') { return v; }
        var s = String(v).replace(/[^\d.,\-]/g, '');
        if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) { s = s.replace(/,/g, ''); }
        else if (/^-?\d+,\d{1,2}$/.test(s)) { s = s.replace(',', '.'); }
        else { s = s.replace(/,/g, ''); }
        var n = parseFloat(s);
        return isNaN(n) ? null : n;
    }
    function fq(n) { n = Number(n); return isNaN(n) ? '' : (Math.round(n) === n ? n.toLocaleString('en') : fmt(n)); }
    function fmt(n) {
        if (n === null || n === undefined || isNaN(n)) { return ''; }
        if (typeof window.__number_f === 'function') { try { return window.__number_f(n, false); } catch (e) { /* fall through */ } }
        return Number(n).toLocaleString('en', { maximumFractionDigits: 2 });
    }
    function save() {
        try {
            if (st.step >= 6 || ! Object.keys(st.d).length) { localStorage.removeItem(C.key); return; }
            localStorage.setItem(C.key, JSON.stringify({ d: st.d, step: st.step }));
        } catch (e) { /* private mode */ }
    }
    function saved() { try { return JSON.parse(localStorage.getItem(C.key) || 'null'); } catch (e) { return null; } }
    function req(method, url, data, cb) {
        var x = new XMLHttpRequest();
        x.open(method, url + (method === 'GET' && data ? '?' + new URLSearchParams(data).toString() : ''));
        x.setRequestHeader('Accept', 'application/json');
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        var tok = document.querySelector('meta[name="csrf-token"]');
        if (tok) { x.setRequestHeader('X-CSRF-TOKEN', tok.getAttribute('content')); }
        x.timeout = 70000;
        x.onload = function () { var r = null; try { r = JSON.parse(x.responseText); } catch (e) {} cb(x.status < 500 ? r : null, x.status); };
        x.onerror = x.ontimeout = function () { cb(null, 0); };
        if (method === 'GET') { x.send(); return; }
        if (data instanceof FormData) { x.send(data); return; }
        x.setRequestHeader('Content-Type', 'application/json');
        x.send(JSON.stringify(data || {}));
    }
    function dots(text) { return '<div class="pi-pa-bot"><span class="pi-pa-dots"><i></i><i></i><i></i></span> ' + esc(text) + '</div>'; }

    /* ------------------------------------------------ the draft */
    var d = function () { return st.d; };
    function unit() {
        if (! S) { return null; }
        var id = String(d().unit_id || '');
        for (var i = 0; i < S.units.length; i++) { if (String(S.units[i].id) === id) { return S.units[i]; } }
        return null;
    }
    function unitName() { var u = unit(); return u ? u.name : (d().unit_new || '?'); }
    function isService() { return d().kind === 'service'; }
    function packs() { return isService() ? [] : (d().packs || []); }
    function packName(p) {
        var u = unit();
        if (p.unit_id && p.unit_id !== '__new' && u) {
            for (var i = 0; i < u.packs.length; i++) { if (String(u.packs[i].id) === String(p.unit_id)) { return u.packs[i].name; } }
        }
        return p.name || '?';
    }
    function packSize(p) {
        var u = unit();
        if (p.unit_id && p.unit_id !== '__new' && u) {
            for (var i = 0; i < u.packs.length; i++) { if (String(u.packs[i].id) === String(p.unit_id)) { return u.packs[i].size; } }
        }
        return num(p.size) || 0;
    }
    function single() { return isService() || ! packs().length || d().single === undefined || !! Number(d().single); }
    function sizeOf(key) { var m = /^p(\d+)$/.exec(key || ''); var p = m ? packs()[+m[1]] : null; return p ? (packSize(p) || 1) : 1; }
    function payload() {
        var o = JSON.parse(JSON.stringify(st.d));
        ['category_id', 'brand_id', 'unit_id'].forEach(function (k) { if (o[k] === '__new') { o[k] = ''; } });
        if (o.category_id) { delete o.category_new; }
        if (o.brand_id) { delete o.brand_new; }
        if (o.unit_id) { delete o.unit_new; }
        o.packs = (o.packs || []).map(function (p) {
            var q = { price: p.price };
            if (p.unit_id && p.unit_id !== '__new') { q.unit_id = p.unit_id; } else { q.name = p.name; q.size = p.size; }
            return q;
        });
        if (o.kind === 'service') { o.packs = []; }
        if (o.single === undefined) { o.single = 1; }
        if (hook) { delete o.qty; delete o.qty_per; delete o.lot; delete o.expiry; }
        return o;
    }
    function steps() { return isService() || hook ? [1, 2, 3, 5] : [1, 2, 3, 4, 5]; }

    /* ------------------------------------------------ opening and closing */
    function show(then) {
        // one flow at a time in the panel: the others (and the chat) are closed
        panel.className.split(/\s+/).forEach(function (c) { if (/^pi-[a-z]+-on$/.test(c)) { panel.classList.remove(c); } });
        [].forEach.call(panel.querySelectorAll('.pi-pa-view, .pi-ai-view'), function (v) { if (v !== view) { v.hidden = true; } });
        panel.classList.add('pi-pa-on', 'pi-flow-on'); view.hidden = false;
        if (title) { title.textContent = L.title; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
        if (! S) { load(then); } else if (then) { then(); } else { draw(); }
    }
    function hide() {
        stopScan();
        panel.classList.remove('pi-pa-on', 'pi-flow-on'); view.hidden = true;
        if (title) { title.textContent = title0; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
    }
    function load(then) {
        body.innerHTML = dots(L.loading);
        navBox.hidden = true; askForm.hidden = true;
        req('GET', C.url.setup, null, function (r) {
            if (! r || ! r.units) { body.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; return; }
            S = r;
            if (then) { then(); } else { draw(); }
        });
    }
    window.piAddProduct = function (text, opts) {
        if (window.piActivityOpen) { window.piActivityOpen(); }
        hook = opts && opts.done ? opts : null;
        if (hook) {
            // straight to step 1 with the name (one load of what the flow needs, then the step)
            var start = function () {
                st = { step: 0, d: { kind: 'stock', name: hook.name || '' }, image: null, imageUrl: null, answers: {}, said: '', check: null, busy: false, done: null };
                // a caller may also know the unit (by its name) and what it costs (price requests: the supplier's price)
                if (hook.unit && S && S.units) {
                    for (var i = 0; i < S.units.length; i++) {
                        if (String(S.units[i].name).toLowerCase() === String(hook.unit).toLowerCase()) { st.d.unit_id = S.units[i].id; break; }
                    }
                }
                if (hook.cost) { st.d.cost = String(hook.cost); }
                goto(1);
            };
            show(start);
            return;
        }
        show();
        if (text) {
            var go = function () {
                st.step = 0; draw();
                var ta = document.getElementById('pi_pa_desc');
                if (ta) { ta.value = text; if (S.ai && text.length > 25) { readIt(text); } }
            };
            if (S) { go(); } else { load(go); }
        }
    };

    /* ------------------------------------------------ drawing a step */
    function goto(n) {
        stopScan();
        st.step = n; st.check = null;
        save(); draw();
        body.scrollTop = 0;
    }
    function nextStep() {
        var list = steps(), i = list.indexOf(st.step);
        if (st.step === 1 && ! (d().name || '').trim()) { mark('pi_pa_name'); return; }
        if (st.step === 2 && ! unit() && ! (d().unit_new || '').trim()) { mark('pi_pa_unit'); return; }
        if (st.step === 3 && single() && ! num(d().price)) { mark('pi_pa_price'); return; }
        goto(list[Math.min(i + 1, list.length - 1)]);
    }
    function prevStep() {
        var list = steps(), i = list.indexOf(st.step);
        goto(i <= 0 ? 0 : list[i - 1]);
    }
    function mark(id) { var e = document.getElementById(id); if (e) { e.classList.add('bad'); e.focus(); } }

    function draw() {
        var n = st.step;
        var names = { 1: L.st1, 2: L.st2, 3: L.st3, 4: L.st4, 5: L.st5 };
        document.getElementById('pi_pa_stepname').textContent = n >= 1 && n <= 5 ? t('step_of', { n: n, name: names[n] }) : '';
        [].forEach.call(document.querySelectorAll('#pi_pa_prog i'), function (b, i) { b.className = i < n && n <= 5 ? 'on' : (n >= 6 ? 'on' : ''); });
        document.getElementById('pi_pa_prog').style.visibility = n === 0 ? 'hidden' : 'visible';
        navBox.hidden = ! (n >= 1 && n <= 4);
        nextBtn.textContent = (steps().indexOf(n) === steps().length - 2) ? L.to_check : L.next;
        askForm.hidden = ! (S && S.ai && n >= 1 && n <= 5);
        var h = '';
        if (st.answers[n]) { h += '<div class="pi-pa-bot ans">' + st.answers[n] + '</div>'; }
        if (n === 0) { h += step0(); }
        if (n === 1) { h += step1(); }
        if (n === 2) { h += step2(); }
        if (n === 3) { h += step3(); }
        if (n === 4) { h += step4(); }
        if (n === 5) { h += step5(); }
        if (n === 6) { h += step6(); }
        body.innerHTML = h;
        if (n === 1) { findSame(); }
        if (n === 3) { profit(); }
        if (n === 5 && ! st.check) { runCheck(); }
    }

    function field(id, label, input) { return '<div class="pi-pa-f"><label for="' + id + '">' + esc(label) + '</label>' + input + '</div>'; }
    function inp(id, k, val, ph, mode) {
        return '<input class="pi-pa-in" id="' + id + '" data-k="' + k + '" value="' + esc(val == null ? '' : val) + '"' + (ph ? ' placeholder="' + esc(ph) + '"' : '')
            + (mode ? ' inputmode="' + mode + '"' : '') + ' autocomplete="off">';
    }
    function sel(id, k, opts, val) {
        var h = '<select class="pi-pa-sel" id="' + id + '" data-k="' + k + '">';
        opts.forEach(function (o) { h += '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(val == null ? '' : val) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; });
        return h + '</select>';
    }
    function why(html) { return '<div class="pi-pa-why"><i class="fas fa-info-circle" aria-hidden="true"></i><div>' + html + '</div></div>'; }
    function perOpts() {
        var o = [['u', t('per_unit', { unit: unitName() })]];
        packs().forEach(function (p, i) { o.push(['p' + i, packName(p) + ' (' + fq(packSize(p)) + ')']); });
        return o;
    }

    function step0() {
        var h = '<div class="pi-pa-bot">' + esc(L.hello) + '</div>';
        if (! S.quota) { return h + '<div class="pi-pa-err">' + esc(L.no_quota) + '</div>'; }
        var old = saved();
        if (old && old.d && (old.d.name || '').trim() && ! Object.keys(st.d).length) {
            h += '<div class="pi-pa-card"><div><b>' + esc(L.resume_t) + '</b> ' + esc(old.d.name) + '</div>'
                + '<div class="pi-pa-row"><button type="button" class="pi-pa-btn go" data-act="resume">' + esc(L.resume) + '</button>'
                + '<button type="button" class="pi-pa-btn" data-act="discard">' + esc(L.discard) + '</button></div></div>';
        }
        if (S.ai) {
            h += '<div class="pi-pa-card">' + field('pi_pa_desc', L.describe, '<textarea class="pi-pa-ta" id="pi_pa_desc" maxlength="800" placeholder="' + esc(L.describe_ph) + '"></textarea>')
                + '<button type="button" class="pi-pa-btn go wide" data-act="read">' + esc(L.fill_for_me) + '</button>'
                + '<button type="button" class="pi-pa-link" data-act="manual">' + esc(L.myself) + '</button></div>';
        } else {
            h += '<button type="button" class="pi-pa-btn go wide" data-act="manual">' + esc(L.start) + '</button>';
        }
        return h;
    }

    function step1() {
        var h = st.said ? '<div class="pi-pa-bot">' + esc(st.said) + '</div>' : '';
        var c = '';
        c += field('pi_pa_name', L.name, inp('pi_pa_name', 'name', d().name, L.name_ph));
        c += '<div class="pi-pa-found" id="pi_pa_found"></div>';
        c += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.kind) + '</span><div class="pi-pa-chips">'
            + ['stock', 'service'].map(function (k) { return '<button type="button" class="pi-pa-chip" data-act="kind" data-v="' + k + '" aria-pressed="' + ((d().kind || 'stock') === k) + '">' + esc(L['kind_' + k]) + '</button>'; }).join('')
            + '</div></div>';
        var cats = [['', L.none]].concat(S.categories.map(function (x) { return [x.id, x.name]; }));
        if (S.can.category) { cats.push(['__new', L.new_option]); }
        var cv = d().category_new && ! d().category_id ? '__new' : d().category_id;
        c += field('pi_pa_cat', L.category, sel('pi_pa_cat', 'category_id', cats, cv));
        if (cv === '__new') { c += inp('pi_pa_cat_new', 'category_new', d().category_new, L.new_category_ph); }
        // more: brand, code, photo
        var brands = [['', L.none]].concat(S.brands.map(function (x) { return [x.id, x.name]; }));
        if (S.can.brand) { brands.push(['__new', L.new_option]); }
        var bv = d().brand_new && ! d().brand_id ? '__new' : d().brand_id;
        var m = field('pi_pa_brand', L.brand, sel('pi_pa_brand', 'brand_id', brands, bv));
        if (bv === '__new') { m += inp('pi_pa_brand_new', 'brand_new', d().brand_new, L.new_brand_ph); }
        var canScan = 'BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia;
        m += '<div class="pi-pa-f"><label for="pi_pa_sku">' + esc(L.sku) + '</label><div class="pi-pa-row">' + inp('pi_pa_sku', 'sku', d().sku, L.sku_ph)
            + (canScan ? '<button type="button" class="pi-pa-btn pi-pa-narrow" data-act="scan"><i class="fas fa-barcode" aria-hidden="true"></i> ' + esc(L.scan) + '</button>' : '') + '</div></div>';
        m += '<div id="pi_pa_scanbox"></div>';
        m += '<div class="pi-pa-f"><span class="pi-pa-lbl">' + esc(L.photo) + '</span><div class="pi-pa-photo">'
            + (st.imageUrl ? '<img src="' + esc(st.imageUrl) + '" alt=""><button type="button" class="pi-pa-x" data-act="nophoto">' + esc(L.photo_remove) + '</button>'
                : '<label class="pi-pa-btn" for="pi_pa_photo" style="display:inline-flex;align-items:center;gap:6px;margin:0"><i class="fas fa-camera" aria-hidden="true"></i> ' + esc(L.photo_take) + '</label>')
            + '<input type="file" id="pi_pa_photo" accept="image/*" class="pi-pa-sr" tabindex="-1"></div></div>';
        var open = d().brand_id || d().brand_new || d().sku || st.image ? ' open' : '';
        c += '<details class="pi-pa-more"' + open + '><summary>' + esc(L.more) + '</summary><div class="pi-pa-card" style="border:0;padding:6px 0 0">' + m + '</div></details>';
        return h + '<div class="pi-pa-card">' + c + '</div>' + why(L.why1);
    }

    function step2() {
        var units = [['', '—']].concat(S.units.map(function (u) { return [u.id, u.name]; }));
        if (S.can.unit) { units.push(['__new', L.new_option]); }
        var uv = d().unit_new && ! d().unit_id ? '__new' : d().unit_id;
        var c = field('pi_pa_unit', isService() ? L.unit_service : L.unit, sel('pi_pa_unit', 'unit_id', units, uv));
        if (uv === '__new') { c += inp('pi_pa_unit_new', 'unit_new', d().unit_new, L.new_unit_ph); }
        if (isService()) { return '<div class="pi-pa-card">' + c + '</div>' + why(L.why2_service); }
        if (packs().length) {
            c += '<label class="pi-pa-check"><input type="checkbox" data-k="single" ' + (single() ? 'checked' : '') + '> <span>' + esc(t('single', { unit: unitName() })) + '</span></label>';
        }
        c += '<span class="pi-pa-lbl">' + esc(L.packs) + '</span>';
        var u = unit();
        packs().forEach(function (p, i) {
            var opts = (u ? u.packs.map(function (x) { return [x.id, x.name + ' (' + fq(x.size) + ')']; }) : []);
            var useNew = ! opts.length || ! p.unit_id || p.unit_id === '__new';
            var r = '<div class="pi-pa-pack">';
            if (opts.length) {
                if (S.can.unit) { opts.push(['__new', L.pack_new]); }
                r += field('pi_pa_pk' + i, L.pack_pick, '<select class="pi-pa-sel" id="pi_pa_pk' + i + '" data-pi="' + i + '" data-pk="unit_id">'
                    + opts.map(function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(useNew ? '__new' : p.unit_id) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join('') + '</select>');
            }
            if (useNew) {
                r += '<div class="pi-pa-row">' + field('pi_pa_pn' + i, L.pack_pick, '<input class="pi-pa-in" id="pi_pa_pn' + i + '" data-pi="' + i + '" data-pk="name" value="' + esc(p.name || '') + '" placeholder="' + esc(L.pack_name_ph) + '">')
                    + field('pi_pa_ps' + i, t('pack_size', { unit: unitName() }), '<input class="pi-pa-in" id="pi_pa_ps' + i + '" data-pi="' + i + '" data-pk="size" inputmode="numeric" value="' + esc(p.size == null ? '' : p.size) + '">') + '</div>';
            }
            r += '<button type="button" class="pi-pa-x" data-act="rmpack" data-pi="' + i + '">' + esc(L.pack_remove) + '</button></div>';
            c += r;
        });
        c += '<button type="button" class="pi-pa-link" data-act="addpack">' + esc(L.pack_add) + '</button>';
        return '<div class="pi-pa-card">' + c + '</div>' + why(L.why2);
    }

    function step3() {
        var c = '';
        var costIn = inp('pi_pa_cost', 'cost', d().cost, L.cost_ph, 'decimal');
        if (packs().length) {
            c += '<div class="pi-pa-f"><label for="pi_pa_cost">' + esc(L.cost) + '</label><div class="pi-pa-row">' + costIn
                + '<div class="pi-pa-narrow"><label for="pi_pa_costper" class="pi-pa-sr">' + esc(L.per) + '</label>' + sel('pi_pa_costper', 'cost_per', perOpts(), d().cost_per || 'u') + '</div></div></div>';
        } else {
            c += field('pi_pa_cost', L.cost + ' (' + t('per_unit', { unit: unitName() }) + ')', costIn);
        }
        c += '<span class="pi-pa-lbl">' + esc(L.sell_at) + '</span>';
        if (single()) { c += field('pi_pa_price', t('price_unit', { unit: unitName() }), inp('pi_pa_price', 'price', d().price, '', 'decimal')); }
        packs().forEach(function (p, i) {
            var auto = num(d().price) ? t('auto', { price: fmt(num(d().price) * packSize(p)) }) : '';
            c += field('pi_pa_pp' + i, t('price_pack', { pack: packName(p), n: fq(packSize(p)), unit: unitName() }),
                '<input class="pi-pa-in" id="pi_pa_pp' + i + '" data-pi="' + i + '" data-pk="price" inputmode="decimal" value="' + esc(p.price == null ? '' : p.price) + '" placeholder="' + esc(auto) + '">');
        });
        if (S.taxes.length) {
            c += field('pi_pa_tax', L.tax, sel('pi_pa_tax', 'tax_id', [['', L.no_tax]].concat(S.taxes.map(function (x) { return [x.id, x.name]; })), d().tax_id));
        }
        c += '<div class="pi-pa-ok" id="pi_pa_profit"></div>';
        return '<div class="pi-pa-card">' + c + '</div>' + why(isService() ? L.why3_service : L.why3);
    }
    function profit() {
        var el = document.getElementById('pi_pa_profit');
        if (! el) { return; }
        // an empty pack price shows the price it will have (the single price x its size)
        packs().forEach(function (p, i) {
            var pe = document.getElementById('pi_pa_pp' + i);
            if (pe) { pe.placeholder = num(d().price) ? t('auto', { price: fmt(num(d().price) * packSize(p)) }) : ''; }
        });
        var cost = num(d().cost);
        if (cost === null) { el.textContent = ''; return; }
        var cu = cost / sizeOf(d().cost_per || 'u'), price = num(d().price), list = [];
        if (single() && price) { list.push(fmt(price - cu) + ' / ' + unitName()); }
        packs().forEach(function (p) {
            var pp = num(p.price) || (price ? price * packSize(p) : null);
            if (pp) { list.push(fmt(pp - cu * packSize(p)) + ' / ' + packName(p)); }
        });
        el.textContent = list.length ? t('profit', { list: list.join(' · ') }) : '';
        el.style.color = list.some(function (x) { return x.charAt(0) === '-'; }) ? '#b42318' : '';
    }

    function step4() {
        var c = '';
        var locs = S.locations.map(function (x) { return [x.id, x.name]; });
        if (! d().location_id && locs.length) { d().location_id = locs[0][0]; }
        if (locs.length > 1) { c += field('pi_pa_loc', L.stock_where, sel('pi_pa_loc', 'location_id', locs, d().location_id)); }
        var row = function (id, label, k, per) {
            var h = '<div class="pi-pa-f"><label for="' + id + '">' + esc(label) + '</label><div class="pi-pa-row">' + inp(id, k, d()[k], '', 'decimal');
            h += packs().length ? '<div class="pi-pa-narrow"><label for="' + id + 'per" class="pi-pa-sr">' + esc(L.per) + '</label>' + sel(id + 'per', per, perOpts(), d()[per] || 'u') + '</div>'
                : '<div class="pi-pa-narrow" style="align-self:center;font-size:13px;color:#475467">' + esc(unitName()) + '</div>';
            return h + '</div></div>';
        };
        c += row('pi_pa_qty', L.stock_qty, 'qty', 'qty_per');
        c += row('pi_pa_alert', L.stock_alert, 'alert', 'alert_per');
        if (S.lots || S.expiry) {
            c += '<div class="pi-pa-row">';
            if (S.lots) { c += field('pi_pa_lot', L.lot, inp('pi_pa_lot', 'lot', d().lot, '')); }
            if (S.expiry) { c += field('pi_pa_exp', L.expiry, '<input type="date" class="pi-pa-in" id="pi_pa_exp" data-k="expiry" value="' + esc(d().expiry || '') + '">'); }
            c += '</div>';
        }
        return '<div class="pi-pa-card">' + c + '</div>' + why(L.why4);
    }

    function step5() {
        var r = st.check;
        if (! r) { return dots(L.checking); }
        var h = '';
        if (r.errors && r.errors.length) {
            h += '<div class="pi-pa-err"><b>' + esc(L.fix) + '</b><ul>' + r.errors.map(function (e) {
                return '<li>' + esc(e.msg) + (e.step && e.step < 5 ? ' <button type="button" data-act="goto" data-v="' + e.step + '">' + esc(L.goto) + '</button>' : '') + '</li>';
            }).join('') + '</ul></div>';
            h += '<button type="button" class="pi-pa-btn" data-act="goto" data-v="' + steps()[steps().length - 2] + '">' + esc(L.back) + '</button>';
            return h;
        }
        h += '<div class="pi-pa-bot">' + esc(L.summary_intro) + '</div>';
        r.summary.sections.forEach(function (s) {
            h += '<div class="pi-pa-sec"><h4>' + esc(s.title) + ' <button type="button" data-act="goto" data-v="' + s.step + '">' + esc(L.change) + '</button></h4>'
                + s.rows.map(function (kv) { return '<div class="pi-pa-kv"><span>' + esc(kv[0]) + '</span><b>' + esc(kv[1]) + '</b></div>'; }).join('') + '</div>';
        });
        if (st.imageUrl) { h += '<div class="pi-pa-photo"><img src="' + esc(st.imageUrl) + '" alt=""><span>' + esc(L.photo) + '</span></div>'; }
        if (r.warnings && r.warnings.length) {
            h += '<div class="pi-pa-warn"><b>' + esc(L.warn_t) + '</b><ul>' + r.warnings.map(function (w) { return '<li>' + esc(w.msg) + '</li>'; }).join('') + '</ul></div>';
        }
        h += '<div class="pi-pa-till"><b>' + esc(L.till) + '</b> ' + esc(r.summary.till) + '</div>';
        h += '<label class="pi-pa-check"><input type="checkbox" id="pi_pa_tick"> <span>' + esc(L.tick) + '</span></label>';
        h += '<button type="button" class="pi-pa-btn go wide" id="pi_pa_create" data-act="create" disabled>' + esc(L.tick_first) + '</button>';
        h += '<button type="button" class="pi-pa-btn wide" data-act="goto" data-v="' + steps()[steps().length - 2] + '">' + esc(L.back) + '</button>';
        return h;
    }
    function runCheck() {
        req('POST', C.url.check, { draft: payload() }, function (r) {
            if (st.step !== 5) { return; }
            st.check = r && (r.summary || r.errors) ? r : { errors: [{ msg: L.network }] };
            draw();
        });
    }

    function step6() {
        var r = st.done;
        var h = '<div class="pi-pa-done"><i class="fas fa-check" aria-hidden="true"></i><h4>' + esc(t('done', { name: r.name })) + '</h4><p>' + esc(t('done_sku', { sku: r.sku }))
            + (r.stock ? ' · ' + esc(r.stock) : '') + '</p></div>';
        h += '<div class="pi-pa-bot">' + esc(L.next_q) + '</div>';
        var label = { pos: L.go_pos, labels: L.go_labels, edit: L.go_edit };
        (r.links || []).forEach(function (l) { h += '<a class="pi-pa-go" href="' + esc(l[1]) + '">' + esc(label[l[0]] || l[0]) + '</a>'; });
        h += '<button type="button" class="pi-pa-go" data-act="another">' + esc(L.go_another) + '</button>';
        h += '<div class="pi-pa-bot">' + esc(L.done_note) + '</div>';
        return h;
    }

    /* ------------------------------------------------ products that may already be the one */
    function findSame() {
        clearTimeout(findTimer);
        var box = document.getElementById('pi_pa_found');
        var q = (d().name || '').trim();
        if (! box) { return; }
        if (q.length < 3) { box.innerHTML = ''; return; }
        findTimer = setTimeout(function () {
            req('GET', C.url.find, { q: q }, function (r) {
                var b = document.getElementById('pi_pa_found');
                if (! b || ! r || ! r.rows) { return; }
                b.innerHTML = r.rows.length ? '<b>' + esc(L.found) + '</b>' + r.rows.map(function (x) {
                    var sub = [x.unit, x.stock !== null ? t('found_stock', { n: x.stock }) : null, x.price, x.inactive ? L.found_inactive : null].filter(Boolean).join(' · ');
                    return '<div class="pi-pa-hit"><div>' + esc(x.name) + '<small>' + esc(sub) + '</small></div><a href="' + esc(x.url) + '">' + esc(L.found_open) + '</a></div>';
                }).join('') : '';
            });
        }, 450);
    }

    /* ------------------------------------------------ the AI: fill from a description, answer a question */
    function readIt(text) {
        text = (text || '').trim();
        if (! text || st.busy) { return; }
        st.busy = true;
        var card = body.querySelector('.pi-pa-card:last-child') || body;
        var w = document.createElement('div'); w.innerHTML = dots(L.reading); body.appendChild(w.firstChild);
        [].forEach.call(body.querySelectorAll('button'), function (b) { b.disabled = true; });
        req('POST', C.url.read, { text: text }, function (r) {
            st.busy = false;
            if (r && r.ok && r.draft) {
                st.d = r.draft; st.said = r.said || L.understood;
                if (st.d.kind === undefined && S.kind) { st.d.kind = S.kind; }
                goto(1);
            } else {
                draw();
                var e = document.createElement('div'); e.className = 'pi-pa-err'; e.textContent = (r && r.message) || L.network;
                body.appendChild(e);
                var ta = document.getElementById('pi_pa_desc'); if (ta) { ta.value = text; }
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

    /* ------------------------------------------------ barcode by the camera (phones with a barcode reader) */
    function startScan() {
        var box = document.getElementById('pi_pa_scanbox');
        if (! box || scan) { return; }
        box.innerHTML = '<div class="pi-pa-scan"><video playsinline muted></video><p>' + esc(L.scan_hint) + ' <button type="button" class="pi-pa-x" style="color:#fff" data-act="scanstop">' + esc(L.scan_stop) + '</button></p></div>';
        var video = box.querySelector('video');
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
            scan = { stream: stream, det: new window.BarcodeDetector(), timer: null };
            video.srcObject = stream; video.play();
            var tick = function () {
                if (! scan) { return; }
                scan.det.detect(video).then(function (codes) {
                    if (codes && codes.length && codes[0].rawValue) {
                        d().sku = codes[0].rawValue; save(); stopScan();
                        var i = document.getElementById('pi_pa_sku'); if (i) { i.value = d().sku; }
                        if (navigator.vibrate) { try { navigator.vibrate(120); } catch (e) {} }
                    } else if (scan) { scan.timer = setTimeout(tick, 250); }
                }).catch(function () { if (scan) { scan.timer = setTimeout(tick, 400); } });
            };
            tick();
        }).catch(function () { box.innerHTML = '<div class="pi-pa-err">' + esc(L.scan_fail) + '</div>'; });
    }
    function stopScan() {
        if (scan) { clearTimeout(scan.timer); scan.stream.getTracks().forEach(function (tr) { tr.stop(); }); scan = null; }
        var box = document.getElementById('pi_pa_scanbox'); if (box) { box.innerHTML = ''; }
    }

    /* ------------------------------------------------ typing and tapping */
    body.addEventListener('input', function (e) {
        var el = e.target;
        el.classList.remove('bad');
        if (el.dataset.k && el.type !== 'checkbox' && el.tagName !== 'SELECT') {
            d()[el.dataset.k] = el.value; save();
            if (el.dataset.k === 'name') { findSame(); }
            if (st.step === 3) { profit(); }
        } else if (el.dataset.pk && el.tagName === 'INPUT') {
            var p = packs()[+el.dataset.pi]; if (p) { p[el.dataset.pk] = el.value; save(); }
            if (st.step === 3) { profit(); }
        }
    });
    body.addEventListener('change', function (e) {
        var el = e.target;
        if (el.id === 'pi_pa_photo') {
            var f = el.files && el.files[0];
            if (f) { st.image = f; if (st.imageUrl) { URL.revokeObjectURL(st.imageUrl); } st.imageUrl = URL.createObjectURL(f); draw(); }
            return;
        }
        if (el.id === 'pi_pa_tick') {
            var b = document.getElementById('pi_pa_create');
            b.disabled = ! el.checked; b.textContent = el.checked ? L.create : L.tick_first;
            return;
        }
        if (el.dataset.k === 'single') { d().single = el.checked ? 1 : 0; save(); return; }
        if (el.tagName === 'SELECT' && el.dataset.k) {
            var k = el.dataset.k, v = el.value;
            if (k === 'unit_id') {
                d().unit_id = v; if (v !== '__new') { d().unit_new = ''; }
                (d().packs || []).forEach(function (p) { if (p.unit_id && p.unit_id !== '__new') { p.name = packName(p); p.size = packSize(p); p.unit_id = ''; } });
            } else if (k === 'category_id' || k === 'brand_id') {
                d()[k] = v === '__new' ? '' : v;
                if (v === '__new') { d()[k === 'category_id' ? 'category_new' : 'brand_new'] = d()[k === 'category_id' ? 'category_new' : 'brand_new'] || ' '; }
                else { delete d()[k === 'category_id' ? 'category_new' : 'brand_new']; }
            } else { d()[k] = v; }
            save(); draw();
            if (v === '__new') { var ni = document.getElementById(k === 'unit_id' ? 'pi_pa_unit_new' : (k === 'category_id' ? 'pi_pa_cat_new' : 'pi_pa_brand_new')); if (ni) { ni.value = ni.value.trim(); ni.focus(); } }
            return;
        }
        if (el.tagName === 'SELECT' && el.dataset.pk) {
            var p = packs()[+el.dataset.pi]; if (p) { p.unit_id = el.value; if (el.value !== '__new') { p.name = ''; p.size = ''; } }
            save(); draw();
        }
    });
    body.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-act]');
        if (! b || b.disabled) { return; }
        var a = b.dataset.act;
        if (a === 'manual') { if (S.kind && st.d.kind === undefined) { st.d.kind = S.kind; } st.said = ''; goto(1); }
        if (a === 'read') { var ta = document.getElementById('pi_pa_desc'); readIt(ta ? ta.value : ''); }
        if (a === 'resume') { var o = saved(); st.d = (o && o.d) || {}; st.said = ''; goto(Math.max(1, Math.min(5, (o && o.step) || 1))); }
        if (a === 'discard') { try { localStorage.removeItem(C.key); } catch (x) {} st.d = {}; draw(); }
        if (a === 'kind') { d().kind = b.dataset.v; save(); draw(); }
        if (a === 'addpack') {
            // the next of this unit's own pack sizes not used yet, else a new size
            var u = unit(), used = (d().packs || []).map(function (p) { return String(p.unit_id || ''); }), np = {};
            if (u) { for (var j = 0; j < u.packs.length; j++) { if (used.indexOf(String(u.packs[j].id)) < 0) { np.unit_id = String(u.packs[j].id); break; } } }
            if (! np.unit_id && u && u.packs.length) { np.unit_id = '__new'; }
            d().packs = (d().packs || []).concat([np]); if (d().single === undefined) { d().single = 1; } save(); draw();
        }
        if (a === 'rmpack') { d().packs.splice(+b.dataset.pi, 1); save(); draw(); }
        if (a === 'goto') { goto(+b.dataset.v); }
        if (a === 'scan') { startScan(); }
        if (a === 'scanstop') { stopScan(); }
        if (a === 'nophoto') { st.image = null; if (st.imageUrl) { URL.revokeObjectURL(st.imageUrl); } st.imageUrl = null; draw(); }
        if (a === 'create') { create(b); }
        if (a === 'another') { st = { step: 0, d: {}, image: null, imageUrl: null, answers: {}, said: '', check: null, busy: false, done: null }; save(); draw(); }
    });
    function create(btn) {
        if (st.busy) { return; }
        st.busy = true; btn.disabled = true; btn.textContent = L.creating;
        var fd = new FormData();
        fd.append('draft', JSON.stringify(payload()));
        fd.append('checked', document.getElementById('pi_pa_tick').checked ? '1' : '0');
        if (st.image) { fd.append('image', st.image); }
        req('POST', C.url.create, fd, function (r) {
            st.busy = false;
            if (r && r.ok && hook) {
                var h = hook; hook = null;
                st = { step: 0, d: {}, image: null, imageUrl: null, answers: {}, said: '', check: null, busy: false, done: null };
                save(); hide();
                try { window.dispatchEvent(new CustomEvent('pi:product-created', { detail: r })); } catch (x) {}
                h.done(r);
                return;
            }
            if (r && r.ok) {
                st.done = r; st.step = 6; st.d = {}; st.image = null; st.answers = {};
                save(); draw(); body.scrollTop = 0;
                try { window.dispatchEvent(new CustomEvent('pi:product-created', { detail: r })); } catch (x) {}
            } else {
                st.check = r && r.errors ? { errors: r.errors, warnings: r.warnings || [] } : { errors: [{ msg: L.network }] };
                draw();
            }
        });
    }
    body.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && st.step >= 1 && st.step <= 4) { e.preventDefault(); nextStep(); }
    });
    nextBtn.addEventListener('click', nextStep);
    prevBtn.addEventListener('click', prevStep);
    document.getElementById('pi_pa_back0').addEventListener('click', function () {
        if (hook) { var h = hook; hook = null; hide(); h.cancel(); return; }
        hide();
    });
    document.getElementById('pi_pa_open').addEventListener('click', function () { hook = null; show(); });
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-pi-add-product]');
        if (b) { e.preventDefault(); window.piAddProduct(b.getAttribute('data-pi-add-product') || ''); }
    });
})();
