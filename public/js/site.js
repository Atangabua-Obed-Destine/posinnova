/* PosInnova, the public pages: entrances, the demo that plays by itself, tabs, the month / year price.
   What moves stops when it is off screen, when its button is pressed, and for people who ask for less motion. */
(function () {
    'use strict';
    var doc = document, root = doc.documentElement;
    var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    function all(s, in_) { return Array.prototype.slice.call((in_ || doc).querySelectorAll(s)); }
    function one(s, in_) { return (in_ || doc).querySelector(s); }
    function seen(list, fn, margin) {
        if (!('IntersectionObserver' in window)) { list.forEach(fn); return; }
        var o = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { o.unobserve(e.target); fn(e.target); } }); }, { rootMargin: margin || '0px 0px -8% 0px' });
        list.forEach(function (el) { o.observe(el); });
    }
    seen(all('[data-in]'), function (el) { el.classList.add('in'); });

    // menu on a telephone
    var mb = one('#menu-btn'), dr = one('#drawer');
    if (mb && dr) {
        var open = function (on) { dr.classList.toggle('is-open', on); mb.setAttribute('aria-expanded', String(on)); };
        mb.addEventListener('click', function () { open(!dr.classList.contains('is-open')); });
        dr.addEventListener('click', function (e) { if (e.target.closest('a')) { open(false); } });
        doc.addEventListener('keydown', function (e) { if (e.key === 'Escape') { open(false); } });
    }

    function press(b, paused) { b.setAttribute('aria-pressed', String(paused)); b.setAttribute('aria-label', paused ? b.dataset.play : b.dataset.pause); }
    all('.ticker .play').forEach(function (b) {
        b.addEventListener('click', function () { var t = b.closest('.ticker'), p = !t.hasAttribute('data-paused'); t.toggleAttribute('data-paused', p); press(b, p); });
    });

    // kinds of business
    all('[role=tablist]').forEach(function (list) {
        var tabs = all('[role=tab]', list);
        function show(t, focus) {
            tabs.forEach(function (x) { var on = x === t; x.setAttribute('aria-selected', String(on)); x.tabIndex = on ? 0 : -1; doc.getElementById(x.getAttribute('aria-controls')).hidden = !on; });
            if (focus) { t.focus(); }
            if (list.scrollWidth > list.clientWidth) { list.scrollTo({ left: t.offsetLeft - 20, behavior: calm ? 'auto' : 'smooth' }); }
        }
        tabs.forEach(function (t, i) {
            t.addEventListener('click', function () { show(t); });
            t.addEventListener('keydown', function (e) {
                var d = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key];
                if (d) { e.preventDefault(); show(tabs[(i + d + tabs.length) % tabs.length], true); }
            });
        });
    });

    // price per month / per year
    all('.toggle').forEach(function (g) {
        all('button', g).forEach(function (b) {
            b.addEventListener('click', function () {
                all('button', g).forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
                all('[data-per]', g.closest('.plan')).forEach(function (x) { x.hidden = x.dataset.per !== b.dataset.show; });
            });
        });
    });

    // the demo
    all('[data-demo]').forEach(function (demo) {
        var panes = all('.pane', demo), pills = all('.pill', demo), btn = one('.steps .play', demo), at = 0, t = 0, playing = !calm, visible = false, ready = false, last = 0;
        var parts = panes.map(function (p) { return all('[data-at]', p).map(function (el) { return { el: el, at: +el.dataset.at, to: el.dataset.to ? +el.dataset.to : Infinity }; }); });
        function money(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, root.lang === 'en' ? ',' : ' '); }
        var sums = panes.map(function (p) { return all('[data-sum]', p).map(function (el) { return { el: el, steps: el.dataset.sum.split('|').map(function (x) { return x.split(':').map(Number); }) }; }); });
        function draw() {
            parts[at].forEach(function (x) { x.el.classList.toggle('go', t >= x.at && t < x.to); });
            sums[at].forEach(function (s) { var v = 0; s.steps.forEach(function (x) { if (t >= x[0]) { v = x[1]; } }); var txt = money(v) + ' FCFA'; if (s.el.textContent !== txt) { s.el.textContent = txt; } });
            one('i', pills[at]).style.transform = 'scaleX(' + Math.min(1, t / +pills[at].dataset.ms) + ')';
        }
        function go(i) {
            pills[at].removeAttribute('aria-current'); one('i', pills[at]).style.transform = 'scaleX(0)'; panes[at].classList.remove('on');
            at = i; t = calm ? +pills[i].dataset.ms - 1 : 0;
            panes[at].classList.add('on'); pills[at].setAttribute('aria-current', 'step');
            var strip = pills[at].parentNode;
            if (strip.scrollWidth > strip.clientWidth) { strip.scrollTo({ left: pills[at].offsetLeft - (strip.clientWidth - pills[at].offsetWidth) / 2, behavior: calm ? 'auto' : 'smooth' }); }
            draw();
        }
        function play(on) { playing = on; press(btn, !on); }
        pills.forEach(function (p, i) { p.addEventListener('click', function () { go(i); if (!calm) { play(true); } }); });
        btn.addEventListener('click', function () { play(!playing); });
        go(0);
        if (calm) { btn.hidden = true; return; }
        seen([one('.win', demo)], function () { setTimeout(function () { ready = true; }, 400); }, '0px 0px -20% 0px');
        if ('IntersectionObserver' in window) { new IntersectionObserver(function (es) { visible = es[0].isIntersecting; }).observe(demo); } else { visible = true; }
        (function frame(now) {
            var dt = Math.min(100, now - last); last = now;
            if (playing && ready && visible && !doc.hidden) { t += dt; if (t >= +pills[at].dataset.ms) { go((at + 1) % panes.length); } else { draw(); } }
            requestAnimationFrame(frame);
        })(0);
    });

    // a form sent once
    all('form[data-once]').forEach(function (f) { f.addEventListener('submit', function () { var b = one('button[type=submit]:focus', f) || one('button[type=submit]', f); setTimeout(function () { all('button[type=submit]', f).forEach(function (x) { x.disabled = true; }); if (b && b.dataset.wait) { b.textContent = b.dataset.wait; } }, 0); }); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { all('button[disabled]').forEach(function (b) { b.disabled = false; }); } });
    // the first field to correct
    var bad = one('.field.bad input, .field.bad select, .field.bad textarea'); if (bad) { bad.focus(); }
})();
