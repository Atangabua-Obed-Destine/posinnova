/* PosInnova: creating a business (public sign-up in three steps, and the administrator's form on one page).
   Works without a framework. What it takes care of: one short step at a time, the telephone's own Back button, the region
   found from the town, a user name proposed, each refusal beside its field, a light logo, and a network that falls:
   what was typed is kept (never the password) and sending again never makes the business twice. */
(function () {
    'use strict';
    var doc = document, f = doc.getElementById('business_register_form');
    if (!f || !window.fetch || !window.FormData) { return; }
    var say = f.dataset, stepped = f.classList.contains('su--steps'), at = 1, sending = false;
    function id(x) { return doc.getElementById(x); }
    function all(s, in_) { return Array.prototype.slice.call((in_ || f).querySelectorAll(s)); }
    function norm(s) { s = String(s || '').toLowerCase(); if (s.normalize) { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } return s.replace(/[^a-z0-9]+/g, ' ').trim(); }
    function number(s) { return String(s || '').replace(/\D+/g, '').slice(-9); }
    var go = id('su_go'), back = id('su_back'), alertBox = id('su_alert'), parts = all('.su-step');

    // ------------------------------------------------------------------ what is wrong, said beside the field
    function boxOf(name) { return f.querySelector('[data-f="' + name + '"]'); }
    function mark(name, text) {
        var b = boxOf(name); if (!b) { return false; }
        var p = id(name + '_e'); b.classList.toggle('bad', !!text); if (p) { p.textContent = text || ''; }
        all('input, select', b).forEach(function (el) { if (text) { el.setAttribute('aria-invalid', 'true'); } else { el.removeAttribute('aria-invalid'); } });
        if (!text && alertBox.textContent === say.top && !f.querySelector('.su-field.bad')) { top(''); }   // all corrected
        return true;
    }
    function top(text) { alertBox.textContent = text || ''; alertBox.hidden = !text; }
    function wrong(el) {
        var v = el.value, m = el.dataset.msg || '';
        if (el.type === 'radio') { return all('[name="' + el.name + '"]:checked').length || !el.required ? '' : m; }
        if (el.type === 'checkbox') { return el.required && !el.checked ? m : ''; }
        if (el.type === 'date' && el.validity && !el.validity.valid) { return m; }
        if (el.required && !v.trim()) { return m; }
        if (el.dataset.with && !v && f[el.dataset.with].value) { return m; }   // a plan without how it was paid
        if (!v) { return ''; }
        if (el.type === 'tel' && el.required && number(v).length < 8) { return m; }
        if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim())) { return m; }
        if (el.minLength > 0 && v.length < el.minLength) { return m; }
        if (el.id === 'password' && el.dataset.same && (v === f.username.value || (number(v).length >= 8 && /^\+?[\d\s().-]+$/.test(v) && number(v) === number(f.mobile.value)))) { return el.dataset.same; }
        if (el.dataset.gone && el.dataset.gone === v) { return el.dataset.taken; }
        return '';
    }
    function check(part) {
        var first = null, seen = {};
        if (part.contains(city)) { place(true); }
        all('input, select', part).forEach(function (el) {
            if (!el.name || el.type === 'hidden' || el.type === 'file' || el.name === 'state' || seen[el.name]) { return; }
            seen[el.name] = 1;
            var m = wrong(el); mark(el.name, m); if (m && !first) { first = el; }
        });
        if (part.contains(state) && !state.value.trim() && city.value.trim()) { id('su_state').hidden = false; mark('state', state.dataset.msg); first = first || (region.hidden ? state : region); }
        if (first) { show(first); }
        return !first;
    }
    function show(el) {
        var more = el.closest('details'); if (more) { more.open = true; }
        try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
        var b = el.closest('.su-field') || el, r = b.getBoundingClientRect();
        if (r.top < 70 || r.bottom > innerHeight - 90) { b.scrollIntoView({ block: 'center' }); }
    }
    /** What the server refused: each sentence at its place, the form open at the first one. */
    function refused(errors) {
        var rest = [], first = null;
        Object.keys(errors).forEach(function (k) { var m = [].concat(errors[k])[0]; if (k === 'state') { id('su_state').hidden = false; } if (mark(k, m)) { first = first || boxOf(k); } else { rest.push(m); } });
        if (first && stepped) { turn(+first.closest('.su-step').dataset.step, 'back', true); }
        top(rest.join(' ') || say.top);
        if (first) { var el = first.querySelector('input:not([hidden]), select:not([hidden])'); if (el) { show(el); } } else { alertBox.focus(); }
    }

    // ------------------------------------------------------------------ one step at a time
    function draw(dir) {
        parts.forEach(function (p) { p.classList.toggle('on', +p.dataset.step === at); });
        f.dataset.at = at; if (dir) { f.dataset.dir = dir; }
        all('.su-prog li').forEach(function (li) { var n = +li.dataset.p; li.classList.toggle('was', n < at); if (n === at) { li.setAttribute('aria-current', 'step'); } else { li.removeAttribute('aria-current'); } });
        if (!sending) { go.textContent = at < parts.length ? go.dataset.next : go.dataset.last; }
        if (at === 3) { suggest(); robot(); }
    }
    function turn(n, dir, quiet) {
        if (n === at) { return; }
        var depth = (history.state && history.state.d) || 0;
        at = n; top(''); draw(dir); keep();
        if (dir === 'on') { history.pushState({ su: n, d: depth + 1 }, ''); } else { history.replaceState({ su: n, d: 0 }, ''); }
        if (!quiet) { arrive(); }
    }
    function arrive() {
        window.scrollTo(0, 0);
        var p = parts[at - 1], el = window.matchMedia && matchMedia('(pointer: fine)').matches ? all('input, select', p).filter(function (x) { return x.type !== 'radio' && x.type !== 'hidden' && x.offsetParent && !x.value; })[0] : null;
        el = el || p.querySelector('h2'); try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
    }
    function next() { if (check(parts[at - 1])) { turn(at + 1, 'on'); } }
    if (stepped) {
        back.addEventListener('click', function () { if (history.state && history.state.d > 0) { history.back(); } else { turn(at - 1, 'back'); } });
        window.addEventListener('popstate', function (e) { var n = (e.state && e.state.su) || 1; if (sending || n === at) { return; } var dir = n < at ? 'back' : 'on'; at = n; top(''); draw(dir); keep(); arrive(); });
    }

    // ------------------------------------------------------------------ the kind of business: a touch is enough
    var grid = id('reg_type_grid'), hand = 0;
    function kind() { var r = f.querySelector('[name=business_type]:checked'); return r ? r.value : ''; }
    function chosen() { all('.reg-type').forEach(function (t) { var r = t.querySelector('input'); t.classList.toggle('sel', !!(r && r.checked)); }); f.classList.toggle('chosen', !!kind()); receipt(true); }
    grid.addEventListener('pointerdown', function () { hand = Date.now(); });
    grid.addEventListener('change', function () { mark('business_type', ''); chosen(); });
    grid.addEventListener('click', function (e) {   // arrows on a keyboard choose without leaving; a finger or a mouse goes on
        if (e.target.name === 'business_type' && stepped && at === 1 && Date.now() - hand < 1500) { hand = 0; setTimeout(function () { if (at === 1) { next(); } }, 190); }
    });

    // ------------------------------------------------------------------ the town gives the region
    var city = id('city'), state = id('state'), region = id('su_region'), country = id('country'), hint = id('su_place'), towns = {}, given = '';
    all('#su_towns option').forEach(function (o) { towns[norm(o.value)] = { name: o.value, code: o.dataset.r }; });
    function regionName(code) { var o = region.querySelector('[data-c="' + code + '"]'); return o ? o.value : ''; }
    function place(left) {
        var here = /^camero/.test(norm(country.value)), t = here && towns[norm(city.value)], box = id('su_state'), label = box.querySelector('label');
        region.hidden = !here; state.hidden = here; label.htmlFor = here ? 'su_region' : 'state'; hint.hidden = !t;
        if (t) {
            if (left) { city.value = t.name; }
            given = regionName(t.code); state.value = region.value = given; box.hidden = true; mark('state', '');
            hint.textContent = t.name + ', ' + given;
        } else {
            if (given && state.value === given) { state.value = region.value = ''; }
            given = ''; region.value = state.value; if (here) { state.value = region.value; }
            box.hidden = here && !state.value && !(left && city.value.trim());
        }
        receipt();
    }
    city.addEventListener('input', function () { place(false); }); city.addEventListener('change', function () { place(true); });
    country.addEventListener('change', function () { place(true); });
    region.addEventListener('change', function () { state.value = region.value; mark('state', ''); keep(); });

    // ------------------------------------------------------------------ the user name: the shop's number, or its name when that is taken
    var user = f.username, own = !!user.value, asked = {}, tries = 0;
    function free(name, then) {
        if (name in asked) { then(asked[name]); return; }
        var b = new FormData(); b.append('username', name); b.append('_token', f._token.value);
        fetch(user.dataset.check, { method: 'POST', body: b, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { return r.ok ? r.text() : ''; })
            .then(function (t) { t = t.trim(); if (t === 'true' || t === 'false') { asked[name] = t === 'true'; } then(t === 'true' ? true : t === 'false' ? false : null); }, function () { then(null); });
    }
    function suggest() {
        if (own) { return; }
        var n = number(f.mobile.value), s = norm(f.name.value).replace(/ /g, '').slice(0, 16), list = [], turn_ = ++tries;
        // f.name is the field "name" of the form, not the form's own name
        if (n.length >= 8) { list.push(n); } if (s.length >= 4) { list.push(s); } if (s) { list.push(s + (10 + Math.floor(Math.random() * 90))); }
        (function next_(i) {
            if (i >= list.length) { return; }
            free(list[i], function (ok) {
                if (own || turn_ !== tries) { return; }
                if (ok === false) { next_(i + 1); return; }
                user.value = list[i]; mark('username', '');
                if (user.dataset.phoneHint && list[i] === n) { id('username_h').textContent = user.dataset.phoneHint; }
            });
        })(0);
    }
    user.addEventListener('input', function () { own = user.value !== ''; });
    user.addEventListener('change', function () {
        var v = user.value.trim(); if (/^\+?[\d\s().-]{8,}$/.test(v) && number(v).length >= 8) { v = number(v); } user.value = v;
        if (v.length < 4) { return; }
        free(v, function (ok) { if (ok === false && user.value === v) { user.dataset.gone = v; mark('username', user.dataset.taken); } });
    });
    if (!stepped) { f.mobile.addEventListener('change', suggest); f.name.addEventListener('change', function () { if (!user.value) { suggest(); } }); }

    // ------------------------------------------------------------------ the password can be read before it is sent
    var eye = id('su_eye'), pw = id('password');
    eye.addEventListener('click', function () { var on = pw.type === 'password'; pw.type = on ? 'text' : 'password'; eye.setAttribute('aria-pressed', String(on)); eye.textContent = on ? eye.dataset.hide : eye.dataset.show; });

    // ------------------------------------------------------------------ the logo: seen at once, made light before it travels
    var file = id('business_logo'), pic = id('su_logo_pic'), logo = null;
    function noLogo() { logo = null; file.value = ''; pic.classList.remove('has'); pic.style.backgroundImage = ''; id('su_logo_x').hidden = true; id('su_logo_t').textContent = id('su_logo_t').dataset.add; receiptLogo(''); keepLogo(''); }
    function keepLogo(data) { if (!say.kept) { return; } try { if (data && data.length < 9e5) { sessionStorage.setItem(say.kept + '_logo', data); } else { sessionStorage.removeItem(say.kept + '_logo'); } } catch (e) { /* no room: the logo is chosen again */ } }
    function seenLogo(url) { pic.style.backgroundImage = 'url("' + url + '")'; pic.classList.add('has'); id('su_logo_x').hidden = false; id('su_logo_t').textContent = id('su_logo_t').dataset.change; receiptLogo(url); }
    function lastLogo() {
        var d = null; try { d = say.kept && sessionStorage.getItem(say.kept + '_logo'); } catch (e) { d = null; } if (!d) { return; }
        try { var raw = atob(d.split(',')[1]), n = raw.length, a = new Uint8Array(n), t = /^data:([^;]+)/.exec(d)[1]; while (n--) { a[n] = raw.charCodeAt(n); } logo = { blob: new Blob([a], { type: t }), name: t === 'image/png' ? 'logo.png' : 'logo.jpg' }; seenLogo(d); } catch (e) { logo = null; }
    }
    file.addEventListener('change', function () {
        var x = file.files && file.files[0]; mark('business_logo', ''); if (!x) { noLogo(); return; }
        var url = URL.createObjectURL(x), img = new Image();
        img.onerror = function () { noLogo(); mark('business_logo', file.dataset.msg); };
        img.onload = function () {
            var k = Math.min(1, 700 / Math.max(img.width, img.height)), c = doc.createElement('canvas'), clear = /png|webp|gif/.test(x.type);
            c.width = Math.max(1, Math.round(img.width * k)); c.height = Math.max(1, Math.round(img.height * k)); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            seenLogo(url); keepLogo(c.toDataURL(clear ? 'image/png' : 'image/jpeg', 0.86));
            logo = null; if (c.toBlob && (k < 1 || x.size > 300000)) { c.toBlob(function (b) { if (b && b.size < x.size) { logo = { blob: b, name: clear ? 'logo.png' : 'logo.jpg' }; } }, clear ? 'image/png' : 'image/jpeg', 0.86); }
        };
        img.src = url;
    });
    id('su_logo_x').addEventListener('click', noLogo);

    // ------------------------------------------------------------------ the receipt beside the form
    var slip = id('su_slip'), goods = slip ? JSON.parse(slip.dataset.items) : null, printed = '';
    function money(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, doc.documentElement.lang === 'en' ? ',' : ' '); }
    function word(to, v) { var el = id(to); v = (v || '').trim(); el.textContent = v || el.dataset.none; el.classList.toggle('none', !v); }
    function receiptLogo(url) { var el = id('r_logo'); if (el) { el.hidden = !url; el.style.backgroundImage = url ? 'url("' + url + '")' : ''; } }
    function receipt(kind_) {
        if (!slip) { return; }
        word('r_name', f.name.value); word('r_city', city.value); word('r_phone', f.mobile.value);
        var k = kind() || 'shop'; if (!kind_ || k === printed) { return; }
        printed = k; var sum = 0, box = id('r_items'); box.textContent = '';
        (goods[k] || goods.other).forEach(function (g) { sum += g[1]; var p = doc.createElement('p'); p.className = 'su-slip-row'; [g[0], money(g[1])].forEach(function (t) { var s = doc.createElement('span'); s.textContent = t; p.appendChild(s); }); box.appendChild(p); });
        id('r_total').textContent = money(sum) + ' FCFA'; slip.classList.remove('go'); void slip.offsetWidth; slip.classList.add('go');
    }

    // ------------------------------------------------------------------ what was typed stays, if the page is left or its language changed
    var never = { password: 1, _token: 1, business_logo: 1, lang: 1, language: 1, package_id: 1, currency_id: 1, 'g-recaptcha-response': 1 };
    function keep() {
        if (!say.kept) { return; }
        var v = {}; all('input, select').forEach(function (el) { if (!el.name || never[el.name] || el.type === 'checkbox' || (el.type === 'radio' && !el.checked)) { return; } if (el.name === 'username' && !own) { return; } if (el.value && el.value !== el.dataset.home) { v[el.name] = el.value; } });
        var o = region.selectedOptions && region.selectedOptions[0];
        try { sessionStorage.setItem(say.kept, JSON.stringify({ v: v, r: o ? o.dataset.c || '' : '', at: at, t: Date.now() })); } catch (e) { /* no room or not allowed: nothing is kept */ }
    }
    function restore() {
        var k = null; try { k = say.kept && JSON.parse(sessionStorage.getItem(say.kept) || 'null'); } catch (e) { k = null; }
        if (!k || Date.now() - k.t > 864e5) { return 0; }
        Object.keys(k.v).forEach(function (n) { if (n === 'state' && k.r) { state.value = regionName(k.r); return; } all('[name="' + n + '"]').forEach(function (el) { if (el.type === 'radio') { el.checked = el.value === k.v[n]; } else { el.value = k.v[n]; } }); });
        own = !!k.v.username; return kind() ? k.at : 1;
    }

    // ------------------------------------------------------------------ are you a person (only where the administrator asks)
    var robotId = null;
    function robot() {
        var box = id('recaptcha-container'); if (!box || robotId !== null) { return; }
        if (window.grecaptcha && grecaptcha.render) { robotId = grecaptcha.render(box, { sitekey: box.dataset.key }); } else { setTimeout(robot, 400); }
    }

    // ------------------------------------------------------------------ sending
    function busy(on) { sending = on; f.classList.toggle('sending', on); go.setAttribute('aria-busy', String(on)); go.textContent = on ? go.dataset.wait : (stepped && at < parts.length ? go.dataset.next : go.dataset.last); }
    function send(again) {
        var b = new FormData(f), stop = window.AbortController ? new AbortController() : null;
        if (logo && b.set) { b.set('business_logo', logo.blob, logo.name); }
        busy(true); top('');
        var slow = setTimeout(function () { go.textContent = say.slow; }, 9000), end = setTimeout(function () { if (stop) { stop.abort(); } }, 90000);
        function over() { clearTimeout(slow); clearTimeout(end); }
        fetch(f.action, { method: 'POST', body: b, credentials: 'same-origin', signal: stop ? stop.signal : undefined, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) {
            if (r.status === 419 && !again) {   // the page stayed open too long, or the answer to a first try was lost: a new pass, then once more
                return fetch(say.fresh, { credentials: 'same-origin' }).then(function (x) { return x.text(); }).then(function (t) { var m = /name="_token"[^>]*value="([^"]+)"/.exec(t); over(); if (!m) { throw 0; } f._token.value = m[1]; send(true); });
            }
            return r.json().then(function (j) {
                over();
                if (r.ok && j.url) { try { sessionStorage.removeItem(say.kept); sessionStorage.removeItem(say.kept + '_logo'); } catch (e) { /* nothing kept */ } say.kept = ''; location.replace(j.url); return; }
                busy(false); if (window.grecaptcha && robotId !== null) { grecaptcha.reset(robotId); }
                if (r.status === 422 && j.errors) { refused(j.errors); } else { top(j.message || say.net); alertBox.focus(); }
            });
        }).catch(function () { over(); busy(false); top(say.net); alertBox.focus(); alertBox.scrollIntoView({ block: 'center' }); });
    }
    f.addEventListener('submit', function (e) {
        e.preventDefault(); e.stopPropagation(); if (sending) { return; }   // the program's own pages grey the button of every form sent: this one looks after its own
        if (stepped && at < parts.length) { next(); return; }
        for (var i = 0; i < parts.length; i++) { if (stepped) { if (!check(parts[i])) { if (at !== i + 1) { turn(i + 1, 'back', true); check(parts[i]); } return; } } }
        if (!stepped && !parts.map(check).every(Boolean)) { top(say.top); var bad = f.querySelector('.su-field.bad input:not([hidden]), .su-field.bad select:not([hidden])'); if (bad) { show(bad); } return; }
        send(false);
    });
    // Enter goes to the next thing to fill in, then on
    f.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || /radio|checkbox|file/.test(e.target.type) || e.isComposing) { return; }
        e.preventDefault();
        var list = all('input:not([type=hidden]):not([type=file]), select', stepped ? parts[at - 1] : f).filter(function (x) { return x.offsetParent && x.type !== 'radio'; }), i = list.indexOf(e.target);
        var to = list.slice(i + 1).filter(function (x) { return x.required && !x.value; })[0]; if (to) { to.focus(); } else { e.target.blur(); go.click(); }
    });
    f.addEventListener('input', function (e) { var b = e.target.closest('.su-field'); if (b && b.classList.contains('bad')) { mark(b.dataset.f, ''); } if (e.target.id === 'username') { delete user.dataset.gone; } receipt(); keep(); });
    f.addEventListener('change', keep);
    window.addEventListener('pageshow', function (e) { if (e.persisted && sending) { location.reload(); } });

    // ------------------------------------------------------------------ ready
    var told = f.querySelector('.su-field.bad') || !alertBox.hidden;
    if (stepped) {
        var from = parts.filter(function (p) { return p.classList.contains('on'); })[0]; at = from ? +from.dataset.step : 1;
        if (!told) { at = restore() || at; } lastLogo();
        if (!(history.state && history.state.su === at)) { history.replaceState({ su: at, d: 0 }, ''); }
        draw('');
    }
    place(!!city.value); chosen();
    doc.documentElement.classList.add('su-ready');
})();
