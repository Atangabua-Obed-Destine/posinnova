{{-- PosInnova: the loading screen. The moment a link, a button or a form leads to another page, a bar runs at the top and a small
     box covers the page until the next one is there; it says more when it takes long. Written here in full and included first
     thing in <body>, so it works before every other file has arrived. Rules:
     - only when the page really leaves: not when a script took the press, not when the person chose to stay ("Leave this page?");
     - a file (export, PDF) leaves the page where it is: App\Http\Middleware\SaysAFileCame tells, and the screen goes;
     - never a trap: Escape at any time, a press beside the box after a few seconds; what was sent is never sent twice;
     - what a page fetches after a press only gets the bar (not on the till), what it fetches by itself nothing;
     - in the desktop workspace (public/js/desktop.js) it covers the tab that is loading, and the window draws it for its tabs. --}}
@php
    $pw_color = ['primary' => '#004eeb', 'purple' => '#6d28d9', 'green' => '#15803d', 'red' => '#b91c1c', 'yellow' => '#a16207', 'orange' => '#c2410c', 'sky' => '#0369a1'][session('business.theme_color') ?: 'primary'] ?? '#004eeb';
@endphp
<div id="pi-wait" popover="manual" class="here"><i></i>
    <div class="pw-over"><div class="pw-box" role="status"><span class="pw-ring"></span><p><b></b><span></span></p><button type="button" hidden>@lang('wait.again')</button></div></div>
</div>
<style>
    #pi-wait { --pw: var(--brand, {{ $pw_color }}); position: fixed; inset: 0 0 auto 0; width: 100%; height: 0; max-width: none; margin: 0; padding: 0; border: 0; overflow: visible; background: none; color: #101828; z-index: 100000; pointer-events: none; display: block; }
    #pi-wait > i { position: absolute; z-index: 1; left: 0; top: env(safe-area-inset-top, 0px); width: 100%; height: 3px; transform: scaleX(0); transform-origin: 0 50%; opacity: 0; background: var(--pw); box-shadow: 0 0 6px var(--pw); }
    [dir=rtl] #pi-wait > i { transform-origin: 100% 50%; }
    #pi-wait.here > i { animation: pw-here 12s .2s cubic-bezier(.1, .7, .3, 1) both; }
    #pi-wait.go > i { animation: pw-go 20s cubic-bezier(.08, .7, .25, 1) both; }
    #pi-wait.end > i { animation: none; opacity: 0; transform: scaleX(1); transition: transform .18s ease-out, opacity .25s .16s; }
    @keyframes pw-go { 0% { transform: scaleX(.02); opacity: 1; } 100% { transform: scaleX(.93); opacity: 1; } }
    @keyframes pw-here { 0% { transform: scaleX(.6); opacity: 1; } 100% { transform: scaleX(.96); opacity: 1; } }
    /* It stops a second press at once, and is seen a blink later: a page that is there within that blink never shows it. */
    #pi-wait .pw-over { position: fixed; top: var(--pw-t, 0); left: var(--pw-l, 0); width: var(--pw-w, 100vw); height: var(--pw-h, 100vh); display: none; align-items: center; justify-content: center; padding: 24px; box-sizing: border-box; background: rgba(243, 244, 246, .8); pointer-events: auto; cursor: progress; }
    #pi-wait.over .pw-over { display: flex; animation: pw-in .16s .12s ease-out both; }
    #pi-wait .pw-box { display: flex; flex-direction: column; align-items: center; gap: 14px; box-sizing: border-box; width: 260px; max-width: 100%; padding: 24px 22px 22px; border-radius: 16px; background: #fff; border: 1px solid #e4e7ec; box-shadow: 0 18px 50px rgba(16, 24, 40, .18); font: 400 14.5px/1.45 "Segoe UI", system-ui, -apple-system, Roboto, sans-serif; text-align: center; }
    #pi-wait p { margin: 0; } #pi-wait b { display: block; font-size: 16px; font-weight: 650; color: #101828; } #pi-wait p > span:not(:empty) { display: block; margin-top: 4px; color: #475467; }
    #pi-wait .pw-ring { width: 40px; height: 40px; box-sizing: border-box; border: 4px solid #e4e7ec; border-top-color: var(--pw); border-radius: 50%; animation: pw-turn .8s linear infinite; }
    #pi-wait.still .pw-ring { animation: none; border-top-color: #e4e7ec; }
    #pi-wait button { min-height: 42px; padding: 0 20px; border: 0; border-radius: 10px; background: var(--pw); color: #fff; font: inherit; font-weight: 600; cursor: pointer; } #pi-wait button[hidden] { display: none; }
    @keyframes pw-in { from { opacity: 0; } to { opacity: 1; } } @keyframes pw-turn { to { transform: rotate(1turn); } }
    /* In the workspace it lies on the tab only, under the menus; the tab has its own running line. */
    #pi-wait.tab { z-index: 1010; } #pi-wait.tab > i, html.pi-framed #pi-wait.here > i { display: none; }
    html.pi-waiting #pi-frames.pi-opening::after { display: none; }
    [data-wait] { cursor: progress; opacity: .7; }
    .btn[data-wait]::after, .tw-dw-btn[data-wait]::after { content: ''; display: inline-block; width: 1em; height: 1em; margin-inline-start: 6px; vertical-align: -.15em; box-sizing: border-box; flex: none; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: pw-turn .7s linear infinite; }
    @media (prefers-reduced-motion: reduce) { #pi-wait > i { animation-duration: .01s !important; } #pi-wait .pw-ring, [data-wait]::after { animation-duration: 2.4s !important; } }
    @media print { #pi-wait { display: none !important; } }
    .pace { display: none !important; } /* the program's first loading bar, white on light pages: one bar is enough */
</style>
<script>
    (function (w, d) {
        if (w.PI_WAIT) { return; }
        var T = {!! json_encode(\Illuminate\Support\Arr::only(__('wait'), ['one', 'near', 'near_s', 'long', 'long_s', 'still', 'still_s', 'files', 'files_s', 'file', 'file_s', 'off', 'off_s', 'fail', 'fail_s', 'fail_sent']), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
        var W = w.PI_WAIT = {}, box = d.getElementById('pi-wait'), over = box.querySelector('.pw-over'), head = over.querySelector('b'), sub = over.querySelector('p span'), again = over.querySelector('button');
        var job = null, clock = null, pressed = null, pressedAt = 0;
        var desk = null; // this page is shown in a tab of the workspace: the window shows the waiting, over that tab
        try { if (w.parent !== w && w.parent.PI_DESK) { desk = w.parent.PI_DESK; } } catch (e) { /* not ours */ }
        // An installation on the shop's own network works without internet.
        var near = /^(localhost$|127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|\[)|\.local$/.test(location.hostname);

        function came() { return /(^|;\s*)pi_file=/.test(d.cookie); }
        function mark(el, on) { if (el) { on ? el.setAttribute('data-wait', '') : el.removeAttribute('data-wait'); } }
        function layer(on) { try { if (box.matches(':popover-open')) { box.hidePopover(); } if (on) { box.showPopover(); } } catch (e) { /* an older browser shows it all the same */ } }
        function say(a, b, retry, still) {
            if (head.textContent !== a) { head.textContent = a; }
            if (sub.textContent !== (b || '')) { sub.textContent = b || ''; }
            again.hidden = !retry; box.classList.toggle('still', !!still);
        }
        function fit() {
            var r = job && job.place ? job.place() : null;
            [['t', 'top'], ['l', 'left'], ['w', 'width'], ['h', 'height']].forEach(function (x) { r ? box.style.setProperty('--pw-' + x[0], r[x[1]] + 'px') : box.style.removeProperty('--pw-' + x[0]); });
        }
        function tick() {
            if (!job) { return; }
            if (came()) { W.forget(); W.off('file'); return; }
            var j = job, ms = Date.now() - j.since;
            if (ms > j.max) { W.off(); return; }
            if (!j.over || (desk && !j.tab)) { return; }
            fit();
            if (j.fail) { say(T.fail, j.sends ? T.fail_sent : T.fail_s, j.retry, true); }
            else if (ms >= 6000 && navigator.onLine === false && !near) /* the browser can say "offline" wrongly: only when the page is late too */ { say(T.off, T.off_s, j.retry, true); }
            else if (j.sends === 'files') { say(T.files, T.files_s); }
            else if (ms < 3500) { say(j.file ? T.file : T.one); }
            else if (j.sends) { say(T.still, T.still_s); }
            else if (j.file) { say(T.file, T.file_s); }
            else if (ms < 12000) { say(T.near, T.near_s); }
            else { say(T.long, T.long_s, j.retry); }
        }
        function start(j) {
            if (job) { mark(job.el, false); }
            clearInterval(clock);
            job = j; j.since = j.since || Date.now(); mark(j.el, true); clock = setInterval(tick, 200);
            if (desk && j.over && !j.tab) { desk.busy(w, true, { sends: j.sends, file: j.file, link: j.link }); return; }
            box.className = ''; box.getBoundingClientRect(); layer(!j.tab); fit();
            box.className = 'go' + (j.over ? ' over' : '') + (j.tab ? ' tab' : '');
            d.documentElement.classList.toggle('pi-waiting', !!j.over); tick();
        }
        /** The mark of a file that came earlier says nothing about this one. */
        W.forget = function () { d.cookie = 'pi_file=; Path=/; Max-Age=0; SameSite=Lax'; };
        W.off = function (why) {
            if (!job) { return; }
            var j = job; job = null; clearInterval(clock); mark(j.el, false);
            if (desk && j.over && !j.tab) { desk.busy(w, false); return; }
            box.className = 'end'; d.documentElement.classList.remove('pi-waiting');
            setTimeout(function () { if (box.className === 'end') { box.className = ''; } }, 450);
            if (j.done) { j.done(why); }
        };
        /** The workspace: the tab on screen is loading (public/js/desktop.js). @param place gives the tab's place @param o since, sends, file, fail, retry, done */
        W.tab = function (id, place, o) {
            if (job && !job.tab) { return; } // the whole window is leaving
            if (job && job.tab === id && job.since === o.since && !!job.fail === !!o.fail) { return; }
            start({ tab: id, over: true, place: place, since: o.since, sends: o.sends, file: o.file, fail: o.fail, retry: o.retry, done: o.done, max: 1e9 });
            // The tab shows the browser's own error page, which hears no key: the window takes them back.
            if (o.fail) { w.focus(); if (!again.hidden) { again.focus(); } }
        };
        W.tabOff = function () { if (job && job.tab) { job.done = null; W.off(); } };

        function go(href, sends) {
            var u; try { u = new URL(href, location.href); } catch (e) { return; }
            if (!/^https?:$/.test(u.protocol)) { return; }
            // Another site, or a file by its name: the page may well stay (WhatsApp opens its app). Only the bar then.
            var page = u.origin === location.origin && !/\.(pdf|zip|csv|ics|txt|xlsx?|docx?|pptx?|png|jpe?g|gif|webp|svg|mp[34]|apk)$/i.test(u.pathname);
            W.forget();
            start({
                el: Date.now() - pressedAt < 1500 ? pressed : null, link: u.href, sends: sends || null, over: page,
                file: !sends && /(^|[\/_-])(export|download|excel|pdf)|[?&](export|format|type)=(pdf|excel|xlsx?|csv)\b/i.test(u.pathname + u.search),
                retry: sends ? null : function () { location.href = u.href; },
                place: W.area ? W.area(u) : null, max: !page ? 8000 : (sends ? 120000 : 45000)
            });
        }

        again.addEventListener('click', function () { if (job && job.retry) { var f = job.retry; job.since = Date.now(); f(); } });
        over.addEventListener('click', function (e) { e.stopPropagation(); if (e.target === over && job && (job.fail || Date.now() - job.since > 3500)) { W.off('stop'); } });
        d.addEventListener('keydown', function (e) {
            if (!job) { return; }
            if (e.key === 'Escape') { W.off('stop'); return; }
            // Enter on the button that is still in focus would send the form a second time.
            if (job.over && (e.key === 'Enter' || e.key === ' ') && !box.contains(e.target) && (!job.tab || (e.target.closest && e.target.closest('#scrollable-container')))) { e.preventDefault(); e.stopPropagation(); }
        }, true);
        ['click', 'submit', 'change'].forEach(function (n) {
            d.addEventListener(n, function (e) {
                if (!e.isTrusted) { return; }
                pressedAt = Date.now();
                if (n === 'click') { pressed = e.target.closest ? e.target.closest('a[href], button, input[type=submit], .btn, .tw-dw-btn') : null; }
            }, true);
        });

        if (w.navigation && navigation.addEventListener) {
            // The browser tells every time this page leaves, whatever made it leave.
            navigation.addEventListener('navigate', function (e) {
                if (e.hashChange || (e.downloadRequest !== null && e.downloadRequest !== undefined) || !e.destination || e.destination.sameDocument) { return; }
                var sends = null, href = e.destination.url;
                if (e.formData) { sends = 'words'; try { e.formData.forEach(function (v) { if (w.File && v instanceof File && v.size) { sends = 'files'; } }); } catch (x) { /* words */ } }
                setTimeout(function () {
                    if (e.defaultPrevented || (e.signal && e.signal.aborted)) { return; } // taken by the workspace, or "stay on this page"
                    go(href, sends);
                    var mine = job;
                    if (e.signal) { e.signal.addEventListener('abort', function () { if (job && job === mine) { W.off(); } }); }
                }, 0);
            });
        } else {
            // Older browsers: links and forms.
            var asked = 0;
            w.addEventListener('beforeunload', function (e) { setTimeout(function () { if (e.defaultPrevented || e.returnValue) { asked = Date.now(); W.off(); } }, 0); });
            var soon = function (e, f) { var at = Date.now(); setTimeout(function () { if (!(e && e.defaultPrevented) && asked < at) { f(); } }, 1); };
            d.addEventListener('click', function (e) {
                var a = e.target.closest ? e.target.closest('a[href]') : null, raw = a ? a.getAttribute('href') : '';
                if (!a || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.hasAttribute('download') || (a.target && a.target !== '_self') || !raw) { return; }
                if (raw.indexOf('#') >= 0 && a.href.split('#')[0] === location.href.split('#')[0]) { return; }
                soon(e, function () { go(a.href); });
            });
            var form = function (f) {
                if (f.target && f.target !== '_self') { return; }
                var post = (f.getAttribute('method') || '').toLowerCase() === 'post';
                go(f.getAttribute('action') || location.href, post ? ([].some.call(f.querySelectorAll('input[type=file]'), function (x) { return x.files && x.files.length; }) ? 'files' : 'words') : null);
            };
            d.addEventListener('submit', function (e) { soon(e, function () { form(e.target); }); });
            var send = HTMLFormElement.prototype.submit; // a script sending the form: no "submit" is announced
            HTMLFormElement.prototype.submit = function () { var f = this, r = send.apply(f, arguments); soon(null, function () { form(f); }); return r; };
        }

        // Fetched after a press without leaving the page (a window that opens, a list that changes): the bar, when it is not there at once.
        function follow() {
            if (!w.jQuery || d.querySelector('#add_pos_sell_form, #edit_pos_sell_form')) { return; }
            var open = 0, el = null;
            w.jQuery(d).ajaxSend(function (ev, xhr, s) {
                if (Date.now() - pressedAt > 400 || /\/activity(\?|$)/.test(s.url || '') || !xhr || !xhr.always) { return; }
                var p = pressed; open++;
                var t = setTimeout(function () { if (!job && box.className === '') { layer(true); box.className = 'go'; el = p; mark(el, true); } }, 250);
                xhr.always(function () {
                    clearTimeout(t);
                    if (--open > 0 || !el && box.className !== 'go') { return; }
                    if (!job || job.el !== el) { mark(el, false); }
                    el = null;
                    if (!job && box.className === 'go') { box.className = 'end'; setTimeout(function () { if (box.className === 'end') { box.className = ''; } }, 450); }
                });
            });
        }
        function here() {
            if (box.className === 'here') { box.className = 'end'; setTimeout(function () { if (box.className === 'end') { box.className = ''; } }, 450); }
            if (desk && desk.arrived) { desk.arrived(w); }
            follow();
        }
        w.addEventListener('pageshow', function (e) { if (e.persisted) { W.off(); box.className = ''; } }); // the back button brought this page back as it was left
        d.addEventListener('visibilitychange', function () { if (!d.hidden && job && !job.over) { W.off(); } }); // back from another app
        if (!desk) { layer(true); }
        d.readyState === 'loading' ? d.addEventListener('DOMContentLoaded', function () { setTimeout(here, 0); }) : here();
    })(window, document);
</script>
