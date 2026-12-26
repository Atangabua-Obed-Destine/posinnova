{{--
    PosInnova online shop: what a customer sees at /shop/{slug} (the link, or the QR code in the shop).
    Search first (typing finds as you type, accents and capitals do not matter, a barcode works too), the
    categories as chips, the basket always at the bottom. The list arrives once (Shop::catalogue) and is
    searched on the phone, so a weak network only waits for the first load. The basket stays on the phone.
--}}
@php
    $lang = app()->getLocale();
    $logo = $business->logo ? asset('uploads/business_logos/'.$business->logo) : null;
    $initials = \App\Utils\PortalClinic::initials($business->name);
    $sym = optional($business->currency)->symbol ?: 'FCFA';
    $title = $business->name.($others->isNotEmpty() ? ' · '.$location->name : '');
    $T = collect([
        'search', 'all', 'add', 'basket', 'see_basket', 'items_one', 'items_many', 'total', 'empty', 'low', 'out', 'more', 'none_found',
        'none_found_hint', 'remove', 'send', 'sending', 'your_name', 'your_phone', 'phone_hint', 'note', 'note_ph', 'pickup_only', 'err_net',
        'changed_out', 'changed_few', 'changed_gone', 'paused', 'loading', 'retry', 'close', 'my_orders', 'qty', 'clear', 'clear_confirm', 'per', 'in_basket',
        'pay_after', 'results', 'back_top',
    ])->mapWithKeys(fn ($k) => [$k => __('shop.p_'.$k)])->all();
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#0e7490">
<meta name="description" content="{{ __('shop.p_meta', ['shop' => $business->name]) }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ __('shop.p_meta', ['shop' => $business->name]) }}">
@if ($logo)<meta property="og:image" content="{{ $logo }}">@endif
<title>{{ $title }}</title>
<style>
*{box-sizing:border-box}
[hidden]{display:none!important}
html{-webkit-text-size-adjust:100%}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#101828;background:#f2f4f7;font-size:16px;line-height:1.4}
button,input,textarea{font:inherit;color:inherit}
.wrap{max-width:760px;margin:0 auto}
header.top{background:#0e7490;color:#fff;padding:12px 14px 10px}
.brand{display:flex;align-items:center;gap:10px}
.logo{width:42px;height:42px;border-radius:10px;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden;flex:none;color:#0e7490;font-weight:800}
.logo img{width:100%;height:100%;object-fit:contain}
.brand h1{font-size:18px;margin:0;line-height:1.2}
.brand small{display:block;opacity:.9;font-size:13px}
.lang{margin-left:auto;display:flex;gap:4px}
.lang a{color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,.5);border-radius:8px;padding:6px 9px;font-size:13px;min-width:40px;text-align:center}
.lang a.on{background:#fff;color:#0e7490;font-weight:700}
.welcome{font-size:14px;margin:8px 0 0;opacity:.95}
.pick{font-size:13px;margin:4px 0 0;background:rgba(255,255,255,.14);border-radius:8px;padding:6px 8px}
.sbar{position:sticky;top:0;z-index:20;background:#f2f4f7;padding:10px 12px 6px;box-shadow:0 1px 0 #e4e7ec}
.sbox{position:relative}
.sbox input{width:100%;height:50px;border:2px solid #0e7490;border-radius:12px;padding:0 46px 0 44px;font-size:17px;background:#fff;outline:none}
.sbox input:focus{box-shadow:0 0 0 3px rgba(14,116,144,.2)}
.sbox .ic{position:absolute;left:13px;top:13px;width:22px;height:22px;color:#667085}
.sbox .x{position:absolute;right:6px;top:6px;width:38px;height:38px;border:0;background:none;font-size:22px;color:#667085;border-radius:8px;cursor:pointer}
.chips{display:flex;gap:8px;overflow-x:auto;padding:8px 0 4px;scrollbar-width:none}
.chips::-webkit-scrollbar{display:none}
.chip{flex:none;border:1px solid #d0d5dd;background:#fff;border-radius:999px;padding:0 14px;height:38px;font-size:14px;white-space:nowrap;cursor:pointer}
.chip.on{background:#0e7490;border-color:#0e7490;color:#fff;font-weight:600}
.count{font-size:13px;color:#475467;padding:2px 14px 6px}
.paused{margin:10px 12px 0;background:#fffaeb;border:1px solid #fedf89;color:#93370d;border-radius:10px;padding:10px 12px;font-weight:600}
ul.list{list-style:none;margin:0;padding:0 8px 120px}
li.it{display:flex;align-items:center;gap:10px;background:#fff;border-radius:12px;padding:8px 8px 8px 8px;margin:6px 0;min-height:72px}
li.it.x{opacity:.55}
.th{width:56px;height:56px;border-radius:10px;background:#e0f2fe;flex:none;overflow:hidden;display:flex;align-items:center;justify-content:center;color:#0e7490;font-weight:800;font-size:17px}
.th img{width:100%;height:100%;object-fit:cover}
.mid{flex:1;min-width:0}
.nm{font-weight:600;font-size:15px;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.pr{font-size:15px;color:#067647;font-weight:700;margin-top:2px}
.pr small{color:#475467;font-weight:400}
.bd{display:inline-block;font-size:12px;border-radius:999px;padding:1px 8px;margin-left:4px;font-weight:600;vertical-align:1px}
.bd.l{background:#fef0c7;color:#93370d}
.bd.x{background:#fee4e2;color:#b42318}
.add{flex:none;width:48px;height:48px;border-radius:12px;border:0;background:#0e7490;color:#fff;font-size:26px;font-weight:700;cursor:pointer;line-height:1}
.add:disabled{background:#d0d5dd;cursor:not-allowed}
.stp{flex:none;display:flex;align-items:center;gap:2px;background:#ecfdf3;border-radius:12px;padding:2px}
.stp button{width:42px;height:44px;border:0;background:#fff;border-radius:10px;font-size:22px;font-weight:700;color:#067647;cursor:pointer}
.stp b{min-width:30px;text-align:center;font-size:16px}
.more{display:block;margin:8px auto 20px;border:1px solid #d0d5dd;background:#fff;border-radius:10px;padding:12px 18px;cursor:pointer}
.none{text-align:center;padding:30px 16px;color:#475467}
.none b{display:block;color:#101828;font-size:17px;margin-bottom:6px}
.load{text-align:center;padding:40px 16px;color:#475467}
.bar{position:fixed;left:0;right:0;bottom:0;z-index:30;padding:10px 12px calc(10px + env(safe-area-inset-bottom));background:linear-gradient(rgba(242,244,247,0),#f2f4f7 30%)}
.bar button{width:100%;max-width:736px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:10px;height:58px;border:0;border-radius:14px;background:#067647;color:#fff;font-size:17px;font-weight:700;padding:0 18px;cursor:pointer;box-shadow:0 6px 18px rgba(6,118,71,.35)}
.bar[hidden]{display:none}
.sheet{position:fixed;inset:0;z-index:50;background:#fff;display:flex;flex-direction:column}
.sheet[hidden]{display:none}
.sh-h{display:flex;align-items:center;gap:8px;padding:12px 12px;border-bottom:1px solid #eaecf0}
.sh-h h2{font-size:18px;margin:0;flex:1}
.sh-h button{border:0;background:#f2f4f7;border-radius:10px;height:42px;padding:0 14px;cursor:pointer;font-size:15px}
.sh-b{flex:1;overflow-y:auto;padding:8px 12px 24px}
.bl{display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #f2f4f7}
.bl .mid .pr{color:#344054;font-weight:600}
.bl.bad .nm{color:#b42318}
.bl .why{color:#b42318;font-size:13px;font-weight:600}
.tot{display:flex;justify-content:space-between;font-size:18px;font-weight:800;padding:14px 0 6px}
.hint{font-size:13px;color:#475467;margin:0 0 10px}
label.f{display:block;font-weight:600;font-size:14px;margin:12px 0 4px}
.in{width:100%;height:50px;border:1px solid #d0d5dd;border-radius:10px;padding:0 12px;font-size:16px;background:#fff}
textarea.in{height:76px;padding:10px 12px;resize:vertical}
.in:focus{outline:2px solid #0e7490;border-color:#0e7490}
.err{color:#b42318;font-size:13px;font-weight:600;margin-top:4px}
.send{width:100%;height:56px;border:0;border-radius:14px;background:#067647;color:#fff;font-size:18px;font-weight:800;margin-top:16px;cursor:pointer}
.send:disabled{background:#98a2b3}
.hp{position:absolute;left:-5000px;width:1px;height:1px;overflow:hidden}
.mine{display:block;margin:8px 12px 0;background:#ecfdf3;border:1px solid #abefc6;color:#067647;border-radius:10px;padding:10px 12px;font-weight:600;text-decoration:none}
.top-btn{position:fixed;right:14px;bottom:86px;z-index:25;width:44px;height:44px;border-radius:50%;border:1px solid #d0d5dd;background:#fff;font-size:20px;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.12)}
.top-btn[hidden]{display:none}
.clear{border:0;background:none;color:#b42318;font-size:14px;padding:8px 0;cursor:pointer;text-decoration:underline}
.branches{font-size:13px;margin-top:6px}
.branches a{color:#fff}
</style>
</head>
<body>
    @include('layouts.partials.page_wait')
<header class="top">
    <div class="wrap">
        <div class="brand">
            <div class="logo">@if ($logo)<img src="{{ $logo }}" alt="">@else{{ $initials }}@endif</div>
            <div>
                <h1>{{ $business->name }}</h1>
                <small>{{ $location->name }}@if ($location->city) · {{ $location->city }}@endif</small>
            </div>
            <nav class="lang" aria-label="{{ __('shop.p_language') }}">
                <a href="?lang=fr" class="{{ $lang === 'fr' ? 'on' : '' }}" lang="fr">FR</a>
                <a href="?lang=en" class="{{ $lang === 'en' ? 'on' : '' }}" lang="en">EN</a>
            </nav>
        </div>
        @if ($s->welcome)<p class="welcome">{{ $s->welcome }}</p>@endif
        <p class="pick">🛍️ {{ __('shop.p_pickup_only') }}@if ($s->pickup_note) — {{ $s->pickup_note }}@endif</p>
        @if ($others->isNotEmpty())
            <div class="branches">{{ __('shop.p_other_branches') }}
                @foreach ($others as $ob)<a href="{{ url('shop/'.$ob->slug) }}">{{ optional($ob->location)->name }}</a>@if (! $loop->last), @endif @endforeach
            </div>
        @endif
    </div>
</header>

<div class="wrap">
    <a class="mine" id="mine" href="#" hidden></a>
    @if ($s->paused)<div class="paused" role="status">{{ __('shop.p_paused') }}</div>@endif
</div>

<div class="sbar">
    <div class="wrap">
        <div class="sbox">
            <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="search" id="q" placeholder="{{ __('shop.p_search') }}" aria-label="{{ __('shop.p_search') }}" autocomplete="off" enterkeyhint="search" spellcheck="false">
            <button type="button" class="x" id="qx" aria-label="{{ __('shop.p_clear_search') }}" hidden>×</button>
        </div>
        <div class="chips" id="chips" role="tablist" aria-label="{{ __('shop.p_categories') }}"></div>
    </div>
</div>

<div class="wrap">
    <div class="count" id="count" aria-live="polite"></div>
    <ul class="list" id="list"><li class="load">{{ __('shop.p_loading') }}</li></ul>
</div>

<button type="button" class="top-btn" id="totop" aria-label="{{ __('shop.p_back_top') }}" hidden>↑</button>

<div class="bar" id="bar" hidden>
    <button type="button" id="open_basket"><span id="bar_n"></span><span id="bar_t"></span></button>
</div>

<section class="sheet" id="sheet" hidden role="dialog" aria-modal="true" aria-labelledby="sheet_t">
    <div class="sh-h"><h2 id="sheet_t">{{ __('shop.p_basket') }}</h2><button type="button" id="close_sheet">{{ __('shop.p_close') }}</button></div>
    <div class="sh-b">
        <div class="wrap">
            <div id="blines"></div>
            <div class="tot"><span>{{ __('shop.p_total') }}</span><span id="btot"></span></div>
            <p class="hint">{{ __('shop.p_pay_after') }}</p>
            <button type="button" class="clear" id="bclear">{{ __('shop.p_clear') }}</button>
            <form id="oform" novalidate>
                <label class="f" for="o_name">{{ __('shop.p_your_name') }}</label>
                <input class="in" id="o_name" name="name" autocomplete="name" maxlength="120" required>
                <div class="err" id="e_name" hidden></div>
                <label class="f" for="o_phone">{{ __('shop.p_your_phone') }}</label>
                <input class="in" id="o_phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" required aria-describedby="o_phone_h">
                <div class="hint" id="o_phone_h" style="margin-top:4px">{{ __('shop.p_phone_hint') }}</div>
                <div class="err" id="e_phone" hidden></div>
                <label class="f" for="o_note">{{ __('shop.p_note') }}</label>
                <textarea class="in" id="o_note" name="note" maxlength="500" placeholder="{{ __('shop.p_note_ph') }}"></textarea>
                <div class="hp" aria-hidden="true"><label>Website <input name="website" id="o_web" tabindex="-1" autocomplete="off"></label></div>
                <div class="err" id="e_items" hidden role="alert"></div>
                <button type="submit" class="send" id="o_send" @if ($s->paused) disabled @endif>{{ __('shop.p_send') }}</button>
            </form>
        </div>
    </div>
</section>

<script>
(function () {
    'use strict';
    var SLUG = @json($s->slug);
    var URL_ITEMS = @json(url('shop/'.$s->slug.'/items'));
    var URL_ORDER = @json(url('shop/'.$s->slug.'/order'));
    var URL_IMG = @json(url('shop/'.$s->slug.'/img'));
    var URL_O = @json(url('shop/'.$s->slug.'/o'));
    var TOKEN = @json(csrf_token());
    var SYM = @json($sym);
    var PAUSED = @json((bool) $s->paused);
    var T = @json($T);
    var PAGE = 40;
    var KEY = 'pi_shop_' + SLUG;

    var all = [], byId = {}, cats = [], cat = 0, shown = PAGE, results = [];
    var basket = load(KEY + '_b') || {};   // variation -> qty
    var me = load('pi_shop_me') || {};
    var $ = function (id) { return document.getElementById(id); };

    function load(k) { try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; } }
    function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function money(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' ' + SYM; }
    function fold(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, ' ').trim(); }
    function initials(n) { var w = fold(n).split(' ').filter(function (x) { return /^[a-z]/.test(x); }); if (!w.length) { w = fold(n).split(' ').filter(Boolean); } return ((w[0] || '?')[0] + (w[1] ? w[1][0] : '')).toUpperCase(); }

    // ---------------------------------------------------------------- the list
    function fetchItems(tries) {
        var x = new XMLHttpRequest();
        x.open('GET', URL_ITEMS);
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.timeout = 30000;
        x.onload = function () {
            if (x.status !== 200) { return failed(tries); }
            var d; try { d = JSON.parse(x.responseText); } catch (e) { return failed(tries); }
            all = d.items || []; cats = d.cats || [];
            var catName = {}; cats.forEach(function (c) { catName[c.i] = c.n; });
            all.forEach(function (it) { it.f = fold(it.n); it.h = it.f + ' ' + fold(catName[it.c] || '') + ' ' + fold(it.k); byId[it.i] = it; });
            // drop from the basket what is no longer sold
            Object.keys(basket).forEach(function (k) { if (!byId[k]) { delete basket[k]; } });
            save(KEY + '_b', basket);
            chips(); run(); bar();
        };
        x.onerror = x.ontimeout = function () { failed(tries); };
        x.send();
    }
    function failed(tries) {
        if ((tries || 0) < 2) { return setTimeout(function () { fetchItems((tries || 0) + 1); }, 1500); }
        $('list').innerHTML = '<li class="none"><b>' + esc(T.err_net) + '</b><button type="button" class="more" id="retry">' + esc(T.retry) + '</button></li>';
        $('retry').onclick = function () { $('list').innerHTML = '<li class="load">' + esc(T.loading) + '</li>'; fetchItems(0); };
    }

    function chips() {
        var used = {}; all.forEach(function (it) { used[it.c] = (used[it.c] || 0) + 1; });
        var h = '<button type="button" class="chip on" role="tab" aria-selected="true" data-c="0">' + esc(T.all) + '</button>';
        cats.forEach(function (c) { if (used[c.i]) { h += '<button type="button" class="chip" role="tab" aria-selected="false" data-c="' + c.i + '">' + esc(c.n) + '</button>'; } });
        $('chips').innerHTML = h;
        $('chips').hidden = cats.length === 0;
    }

    function run() {
        var q = fold($('q').value), words = q ? q.split(' ') : [];
        results = all.filter(function (it) {
            if (cat && it.c !== cat) { return false; }
            for (var i = 0; i < words.length; i++) { if (it.h.indexOf(words[i]) === -1) { return false; } }
            return true;
        });
        if (words.length) {
            var rank = function (it) {
                var r = it.f.indexOf(q) === 0 ? 0 : ((' ' + it.f).indexOf(' ' + words[0]) !== -1 ? 1 : 2);
                return (it.s === 'x' ? 10 : 0) + r;
            };
            results.forEach(function (it) { it.r = rank(it); });
            results.sort(function (a, b) { return a.r - b.r || (a.f < b.f ? -1 : 1); });
        } else {
            results.sort(function (a, b) { return (a.s === 'x') - (b.s === 'x') || (a.f < b.f ? -1 : 1); });
        }
        shown = PAGE;
        draw();
    }

    function row(it) {
        var q = basket[it.i] || 0;
        var pic = it.m ? '<img loading="lazy" decoding="async" alt="" src="' + URL_IMG + '/' + it.i + '?v=' + it.m + '" onerror="this.parentNode.textContent=\'' + esc(initials(it.n)) + '\'">' : esc(initials(it.n));
        var badge = it.s === 'l' ? '<span class="bd l">' + esc(T.low) + '</span>' : (it.s === 'x' ? '<span class="bd x">' + esc(T.out) + '</span>' : '');
        var act = q > 0
            ? '<div class="stp"><button type="button" data-d="-1" aria-label="' + esc(T.remove) + '">−</button><b aria-live="polite">' + q + '</b><button type="button" data-d="1" aria-label="' + esc(T.add) + '">+</button></div>'
            : '<button type="button" class="add" data-d="1" aria-label="' + esc(T.add + ' ' + it.n) + '"' + (it.s === 'x' || PAUSED ? ' disabled' : '') + '>+</button>';
        return '<li class="it' + (it.s === 'x' ? ' x' : '') + '" data-i="' + it.i + '"><div class="th">' + pic + '</div><div class="mid"><div class="nm">' + esc(it.n) + '</div>' +
            '<div class="pr">' + esc(money(it.p)) + (it.u ? ' <small>' + esc(T.per) + ' ' + esc(it.u) + '</small>' : '') + badge + '</div></div>' + act + '</li>';
    }

    function draw() {
        var q = $('q').value.trim();
        $('qx').hidden = !q;
        if (!results.length) {
            $('count').textContent = '';
            $('list').innerHTML = '<li class="none"><b>' + esc(T.none_found) + '</b>' + esc(T.none_found_hint) + '</li>';
            return;
        }
        $('count').textContent = T.results.replace(':n', results.length);
        var h = results.slice(0, shown).map(row).join('');
        if (results.length > shown) { h += '<li><button type="button" class="more" id="more">' + esc(T.more) + '</button></li>'; }
        $('list').innerHTML = h;
        var m = $('more');
        if (m && 'IntersectionObserver' in window) {
            new IntersectionObserver(function (e, o) { if (e[0].isIntersecting) { o.disconnect(); shown += PAGE; draw(); } }, { rootMargin: '400px' }).observe(m);
        }
    }

    function redrawRow(id) {
        var li = document.querySelector('li.it[data-i="' + id + '"]');
        if (li && byId[id]) { li.outerHTML = row(byId[id]); }
    }

    function change(id, d) {
        var it = byId[id]; if (!it) { return; }
        var q = Math.max(0, Math.min(999, (basket[id] || 0) + d));
        if (q > 0) { basket[id] = q; } else { delete basket[id]; }
        save(KEY + '_b', basket);
        redrawRow(id); bar();
        if (!$('sheet').hidden) { drawBasket(); }
    }

    // ---------------------------------------------------------------- the basket
    function lines() { return Object.keys(basket).filter(function (k) { return byId[k]; }).map(function (k) { return { it: byId[k], q: basket[k] }; }); }
    function total() { return lines().reduce(function (s, l) { return s + l.it.p * l.q; }, 0); }

    function bar() {
        var ls = lines(), n = ls.reduce(function (s, l) { return s + l.q; }, 0);
        $('bar').hidden = n === 0;
        $('bar_n').textContent = '🧺 ' + (n === 1 ? T.items_one : T.items_many.replace(':n', n));
        $('bar_t').textContent = money(total()) + ' →';
        document.title = (n ? '(' + n + ') ' : '') + @json($title);
    }

    var problems = {};
    function drawBasket() {
        var ls = lines();
        if (!ls.length) { $('blines').innerHTML = '<p class="none">' + esc(T.empty) + '</p>'; }
        else {
            $('blines').innerHTML = ls.map(function (l) {
                var p = problems[l.it.i];
                return '<div class="bl' + (p ? ' bad' : '') + '" data-i="' + l.it.i + '"><div class="mid"><div class="nm">' + esc(l.it.n) + '</div>' +
                    '<div class="pr">' + esc(money(l.it.p)) + (l.it.u ? ' <small>' + esc(T.per) + ' ' + esc(l.it.u) + '</small>' : '') + ' · ' + esc(money(l.it.p * l.q)) + '</div>' +
                    (p ? '<div class="why">' + esc(p) + '</div>' : '') + '</div>' +
                    '<div class="stp"><button type="button" data-d="-1" aria-label="' + esc(T.remove) + '">−</button><b>' + l.q + '</b><button type="button" data-d="1" aria-label="' + esc(T.add) + '">+</button></div></div>';
            }).join('');
        }
        $('btot').textContent = money(total());
        $('o_send').disabled = PAUSED || !ls.length;
    }

    function openSheet() { problems = {}; drawBasket(); $('sheet').hidden = false; document.body.style.overflow = 'hidden'; history.pushState({ sheet: 1 }, ''); }
    function closeSheet(fromHistory) { $('sheet').hidden = true; document.body.style.overflow = ''; if (!fromHistory && history.state && history.state.sheet) { history.back(); } }
    window.addEventListener('popstate', function () { if (!$('sheet').hidden) { closeSheet(true); } });

    function showErr(id, msg) { var e = $(id); e.textContent = msg || ''; e.hidden = !msg; }

    $('oform').addEventListener('submit', function (ev) {
        ev.preventDefault();
        ['e_name', 'e_phone', 'e_items'].forEach(function (i) { showErr(i, ''); });
        var ls = lines();
        if (!ls.length) { return; }
        var body = new FormData();
        body.append('_token', TOKEN);
        body.append('name', $('o_name').value);
        body.append('phone', $('o_phone').value);
        body.append('note', $('o_note').value);
        body.append('website', $('o_web').value);
        ls.forEach(function (l, i) { body.append('items[' + i + '][i]', l.it.i); body.append('items[' + i + '][q]', l.q); });
        var b = $('o_send'); b.disabled = true; b.textContent = T.sending;
        var x = new XMLHttpRequest();
        x.open('POST', URL_ORDER);
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.setRequestHeader('Accept', 'application/json');
        x.timeout = 40000;
        x.onload = function () {
            var r; try { r = JSON.parse(x.responseText); } catch (e) { r = null; }
            if (r && r.ok) {
                me = { name: $('o_name').value, phone: $('o_phone').value }; save('pi_shop_me', me);
                var mine = load(KEY + '_o') || []; mine.unshift({ t: r.token, n: r.number, at: Date.now() }); save(KEY + '_o', mine.slice(0, 10));
                basket = {}; save(KEY + '_b', basket);
                location.href = r.url;
                return;
            }
            b.disabled = false; b.textContent = T.send;
            if (x.status === 429) { return showErr('e_items', T.err_net); }
            if (!r) { return showErr('e_items', T.err_net); }
            var e = r.errors || {};
            showErr('e_name', e.name); showErr('e_phone', e.phone);
            var gen = e.items || e[0] || '';
            problems = {};
            (r.problems || []).forEach(function (p) {
                problems[p.i] = p.why === 'few' ? T.changed_few.replace(':n', p.left) : (p.why === 'out' ? T.changed_out : T.changed_gone);
                if (p.why === 'few' && p.left > 0) { basket[p.i] = p.left; }
                if (byId[p.i]) { byId[p.i].s = p.why === 'few' ? 'l' : 'x'; }
            });
            save(KEY + '_b', basket);
            drawBasket();
            showErr('e_items', gen);
            var first = document.querySelector('.err:not([hidden])'); if (first) { first.scrollIntoView({ block: 'center' }); }
        };
        x.onerror = x.ontimeout = function () { b.disabled = false; b.textContent = T.send; showErr('e_items', T.err_net); };
        x.send(body);
    });

    // ---------------------------------------------------------------- wiring
    var timer;
    $('q').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, all.length > 3000 ? 160 : 60); });
    $('q').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); this.blur(); } });
    $('qx').addEventListener('click', function () { $('q').value = ''; run(); $('q').focus(); });
    $('chips').addEventListener('click', function (e) {
        var c = e.target.closest('.chip'); if (!c) { return; }
        cat = parseInt(c.getAttribute('data-c'), 10) || 0;
        Array.prototype.forEach.call(this.children, function (x) { var on = x === c; x.classList.toggle('on', on); x.setAttribute('aria-selected', on ? 'true' : 'false'); });
        run();
        var top = $('list').getBoundingClientRect().top + window.scrollY - 150;
        if (window.scrollY > top) { window.scrollTo(0, Math.max(0, top)); }
    });
    $('list').addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-d]'); if (!btn) { return; }
        var li = btn.closest('[data-i]');
        change(parseInt(li.getAttribute('data-i'), 10), parseInt(btn.getAttribute('data-d'), 10));
    });
    $('blines').addEventListener('click', function (e) {
        var btn = e.target.closest('button[data-d]'); if (!btn) { return; }
        var id = parseInt(btn.closest('[data-i]').getAttribute('data-i'), 10);
        delete problems[id];
        change(id, parseInt(btn.getAttribute('data-d'), 10));
    });
    $('open_basket').addEventListener('click', openSheet);
    $('close_sheet').addEventListener('click', function () { closeSheet(false); });
    $('bclear').addEventListener('click', function () { if (confirm(T.clear_confirm)) { basket = {}; save(KEY + '_b', basket); drawBasket(); bar(); run(); } });
    $('totop').addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    window.addEventListener('scroll', function () { $('totop').hidden = window.scrollY < 900; }, { passive: true });

    if (me.name) { $('o_name').value = me.name; }
    if (me.phone) { $('o_phone').value = me.phone; }
    var mine = (load(KEY + '_o') || []).filter(function (o) { return Date.now() - o.at < 3 * 86400000; });
    if (mine.length) { var m = $('mine'); m.href = URL_O + '/' + mine[0].t; m.textContent = T.my_orders.replace(':n', mine[0].n); m.hidden = false; }

    fetchItems(0);
})();
</script>
</body>
</html>
