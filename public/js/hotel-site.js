/* PosInnova: the hotels' websites: day or night, the day at the hotel, what is free, booking a room. No library. */
(function () {
    'use strict';
    var doc = document, calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    var one = function (s, el) { return (el || doc).querySelector(s); }, all = function (s, el) { return [].slice.call((el || doc).querySelectorAll(s)); };
    var fill = function (s, o) { return s.replace(/%(\w)/g, function (x, k) { return o[k] !== undefined ? o[k] : x; }); };

    // entrances
    var show = function (el) { el.classList.add('in'); };
    if ('IntersectionObserver' in window && !calm) {
        var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { show(e.target); io.unobserve(e.target); } }); }, { rootMargin: '0px 0px -8% 0px' });
        all('[data-in]').forEach(function (el) { io.observe(el); });
    } else { all('[data-in]').forEach(show); }

    // the menu on a phone
    var mb = one('#menu-btn'), dr = one('#drawer');
    if (mb) {
        var menu = function (on) { dr.classList.toggle('on', on); mb.setAttribute('aria-expanded', on); };
        mb.addEventListener('click', function () { menu(!dr.classList.contains('on')); });
        dr.addEventListener('click', function (e) { if (e.target.closest('a')) { menu(false); } });
        doc.addEventListener('keydown', function (e) { if (e.key === 'Escape' && dr.classList.contains('on')) { menu(false); mb.focus(); } });
    }

    // by day, by night
    var hero = one('.hero');
    all('[data-sky]').forEach(function (b) {
        b.addEventListener('click', function () {
            hero.classList.toggle('is-night', b.dataset.sky === 'night');
            all('[data-sky]').forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
        });
    });

    // a day at the hotel, playing by itself
    all('[data-day]').forEach(function (box) {
        var panes = all('.day__pane', box), pills = all('.day__line button', box), stop = one('.day__stop', box), at = 0, t = 0, last = 0, playing = !calm, seen = false, MS = 5200;
        var bar = function (i, x) { one('i', pills[i]).style.transform = 'scaleX(' + x + ')'; };
        function go(i) {
            pills[at].removeAttribute('aria-current'); panes[at].classList.remove('on');
            at = i; t = 0; panes[at].classList.add('on'); pills[at].setAttribute('aria-current', 'step');
            pills.forEach(function (p, k) { bar(k, k < at || calm && k === at ? 1 : 0); });
            var strip = pills[at].parentNode;
            if (strip.scrollWidth > strip.clientWidth) { strip.scrollTo({ left: pills[at].offsetLeft - strip.offsetLeft - 20, behavior: calm ? 'auto' : 'smooth' }); }
        }
        function play(on) { playing = on; stop.setAttribute('aria-pressed', !on); stop.setAttribute('aria-label', on ? stop.dataset.pause : stop.dataset.play); }
        pills.forEach(function (p, i) { p.addEventListener('click', function () { go(i); }); });
        stop.addEventListener('click', function () { play(!playing); });
        go(0);
        if (calm) { stop.hidden = true; return; }
        if ('IntersectionObserver' in window) { new IntersectionObserver(function (es) { seen = es[0].isIntersecting; }, { threshold: .25 }).observe(one('.day__stage', box)); } else { seen = true; }
        (function frame(now) {
            var dt = Math.min(100, now - last); last = now;
            if (playing && seen && !doc.hidden) { t += dt; if (t >= MS) { go((at + 1) % panes.length); } else { bar(at, t / MS); } }
            requestAnimationFrame(frame);
        })(0);
    });

    // photos of a room
    all('[data-shots]').forEach(function (box) {
        var run = one('.shots__run', box), n = one('.shots__n b', box), many = run ? run.children.length : 0;
        if (many < 2) { return; }
        var i = function () { return Math.round(run.scrollLeft / run.clientWidth); };
        var to = function (k) { run.scrollTo({ left: (k + many) % many * run.clientWidth, behavior: calm ? 'auto' : 'smooth' }); };
        one('.shots__b--l', box).addEventListener('click', function () { to(i() - 1); });
        one('.shots__b--r', box).addEventListener('click', function () { to(i() + 1); });
        run.addEventListener('scroll', function () { n.textContent = i() + 1; }, { passive: true });
    });

    // restaurant, bar, gym, pressing
    var tabs = all('[role=tab]');
    function tab(b, focus) {
        tabs.forEach(function (x) { var on = x === b; x.setAttribute('aria-selected', on); x.tabIndex = on ? 0 : -1; one('#' + x.getAttribute('aria-controls')).hidden = !on; });
        b.scrollIntoView({ block: 'nearest', inline: 'center' });
        if (focus) { b.focus(); }
    }
    tabs.forEach(function (b, i) {
        b.addEventListener('click', function () { tab(b); });
        b.addEventListener('keydown', function (e) { var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0; if (d) { e.preventDefault(); tab(tabs[(i + d + tabs.length) % tabs.length], true); } });
    });
    function part() { // #gym and #pressing are tabs of the same part of the page
        var k = location.hash.slice(1), more = one('#menu');
        if ((k === 'gym' || k === 'pressing') && more) { var b = one('#tab-' + k); if (b) { tab(b); } more.scrollIntoView(); }
        if (k === 'menu' && tabs.length) { tab(tabs[0]); more.scrollIntoView(); }
    }
    window.addEventListener('hashchange', part); if (location.hash) { part(); }
    all('a[href="#gym"], a[href="#pressing"], a[href="#menu"]').forEach(function (a) { a.addEventListener('click', function () { if (location.hash === a.getAttribute('href')) { part(); } }); });
    all('.list .link').forEach(function (b) { b.addEventListener('click', function () { b.textContent = b.parentNode.classList.toggle('open') ? b.dataset.less : b.dataset.all; }); });

    // a photo larger
    var big = one('#big');
    all('[data-big]').forEach(function (b) { b.addEventListener('click', function () { if (!big.showModal) { return; } one('img', big).src = b.dataset.big; one('img', big).alt = one('p', big).textContent = b.dataset.says || ''; big.showModal(); }); });
    all('dialog').forEach(function (d) { d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('[data-shut]')) { d.close(); } }); });

    // dates: the departure always follows the arrival
    var iso = function (s, add) { var p = s.split('-'), d = new Date(Date.UTC(+p[0], p[1] - 1, +p[2] + add)); return d.toISOString().slice(0, 10); };
    function pair(a, d) {
        a.addEventListener('change', function () { if (!a.value) { return; } d.min = iso(a.value, 1); if (!d.value || d.value <= a.value) { d.value = d.min; } });
    }

    // what is free
    var ask = one('#ask'), rooms = one('#rooms'); if (!ask) { booking(); return; }
    var bk = one('#book'), f = one('form', bk), send = one('button[type=submit]', f), base = rooms.dataset.free, asked = false, turn = 0;
    pair(ask.from, ask.to); pair(f.arrival, f.departure);
    var nights = function (n) { return n > 1 ? fill(rooms.dataset.many, { d: n }) : rooms.dataset.one; };
    function look(from, to, people) {
        return fetch(base + '?' + new URLSearchParams({ from: from, to: to, people: people }), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }
    function draw(j, people) {
        var some = false, when = one('#rooms-when');
        all('[data-room]', rooms).forEach(function (el) {
            var r = j.rooms[el.dataset.room], s = one('[data-state]', el), go = one('[data-book]', el), ok = r && r.free && r.fits; some = some || ok;
            el.classList.toggle('is-no', !ok); s.hidden = false; go.disabled = !ok;
            s.textContent = ok ? (r.left ? fill(s.dataset.left, { d: r.left }) : s.dataset.ok) : (r && !r.fits ? fill(s.dataset.small, { d: people }) : s.dataset.full);
            if (ok) { var sm = doc.createElement('small'); sm.textContent = fill(s.dataset.total, { t: r.total, n: nights(j.nights) }); s.appendChild(sm); }
        });
        when.textContent = fill(when.dataset.say, { w: j.when, n: nights(j.nights) });
        one('#rooms-change').hidden = false; one('#rooms-none').hidden = some;
    }
    ask.addEventListener('submit', function (e) {
        e.preventDefault();
        var b = one('button', ask), m = one('.ask__msg', ask); b.disabled = true; m.hidden = true;
        look(ask.from.value, ask.to.value, ask.people.value).then(function (j) {
            if (!j.ok) { m.textContent = j.msg; m.hidden = false; return; }
            asked = true; draw(j, ask.people.value); rooms.scrollIntoView({ behavior: calm ? 'auto' : 'smooth' });
        }).catch(function () { m.textContent = send.dataset.net; m.hidden = false; }).then(function () { b.disabled = false; });
    });
    one('#rooms-change').addEventListener('click', function () { ask.scrollIntoView({ block: 'center', behavior: calm ? 'auto' : 'smooth' }); ask.from.focus({ preventScroll: true }); });

    // booking one
    var msg = one('.dlg__msg', f), room = null, price = null;
    function say(t) { msg.textContent = t || ''; msg.hidden = !t; }
    function sums() {
        var bb = f.plan.value === 'bb', put = function (s, v) { var el = one(s, f); if (el) { el.textContent = v; } };
        put('[data-total]', price ? (bb ? price.total_bb : price.total) : '…'); put('[data-dep]', price ? (bb ? price.deposit_bb : price.deposit) : '…');
        put('[data-ro]', price ? price.total : ''); put('[data-bbp]', price ? price.total_bb || '' : '');
    }
    function reprice() {
        var mine = ++turn; price = null; sums(); send.disabled = true;
        look(f.arrival.value, f.departure.value, f.people.value).then(function (j) {
            if (mine !== turn) { return; }
            if (!j.ok) { say(j.msg); return; }
            var r = j.rooms[room.dataset.room], s = one('[data-state]', room);
            price = r; sums();
            var ok = r && r.free && r.fits; say(ok ? '' : r && !r.fits ? fill(s.dataset.small, { d: f.people.value }) : send.dataset.full); send.disabled = !ok;
        }).catch(function () { if (mine === turn) { say(send.dataset.net); send.disabled = false; } });
    }
    ['arrival', 'departure', 'people'].forEach(function (k) { f[k].addEventListener('change', reprice); });
    // a refusal goes away once it is being put right
    f.addEventListener('input', function (e) { if (!send.disabled && ['arrival', 'departure', 'people'].indexOf(e.target.name) < 0) { say(''); } });
    all('[name=plan]', f).forEach(function (r) { r.addEventListener('change', sums); });
    all('[data-book]').forEach(function (b) {
        b.addEventListener('click', function () {
            room = b.closest('[data-room]'); f.room_type_id.value = room.dataset.room;
            var t = one('#book-t'); t.textContent = fill(t.dataset.say, { r: room.dataset.name });
            f.arrival.value = ask.from.value; f.departure.min = iso(ask.from.value, 1); f.departure.value = ask.to.value; f.people.value = ask.people.value;
            all('option', f.people).forEach(function (o) { o.hidden = o.disabled = +o.value > +room.dataset.cap; });
            if (+f.people.value > +room.dataset.cap || !f.people.value) { f.people.value = room.dataset.cap; }
            one('[data-plan]', f).hidden = room.dataset.bb !== '1'; f.plan.value = 'room_only';
            say(''); if (bk.showModal) { bk.showModal(); } else { bk.setAttribute('open', ''); } reprice();
        });
    });
    // kept while the visitor stays: closing the window by mistake loses nothing
    function post(again) {
        return fetch(f.action, { method: 'POST', body: new FormData(f), headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) {
            if (r.status !== 419 || again) { return r.json(); }
            // the page stayed open too long: take a new key and send once more
            return fetch(location.pathname, { credentials: 'same-origin' }).then(function (x) { return x.text(); }).then(function (h) { var k = /name="csrf-token" content="([^"]+)"/.exec(h); if (k) { f._token.value = k[1]; } return post(true); });
        });
    }
    f.addEventListener('submit', function (e) {
        e.preventDefault(); if (send.disabled) { return; }
        var was = send.textContent; send.disabled = true; send.textContent = send.dataset.sending; say('');
        post().then(function (j) {
            if (j.ok) { location.href = j.to; return; }
            say(j.msg || j.message); send.disabled = false; send.textContent = was;
        }).catch(function () { say(send.dataset.net); send.disabled = false; send.textContent = was; });
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } });
    booking();

    // the page of one booking
    function booking() {
        all('form[data-sure]').forEach(function (x) { x.addEventListener('submit', function (e) { if (!confirm(x.dataset.sure)) { e.preventDefault(); } }); });
        all('form[data-once]').forEach(function (x) { x.addEventListener('submit', function () { setTimeout(function () { all('button', x).forEach(function (b) { b.disabled = true; }); }, 0); }); });
        var slip = one('[data-slip]'); if (!slip || ['tentative', 'confirmed'].indexOf(slip.dataset.slip) < 0) { return; }
        setInterval(function () {
            if (doc.hidden) { return; }
            fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (h) {
                var k = /data-slip="(\w+)"/.exec(h), i = one('[name=ref]'); if (k && k[1] !== slip.dataset.slip && !(i && i.value)) { location.reload(); }
            }).catch(function () {});
        }, 25000);
    }
})();
