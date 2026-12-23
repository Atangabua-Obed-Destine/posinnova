/* PosInnova: the shop on a telephone (/simple). Draws the screens from window.PI (words, rights, figures) and sends what is
   done to App\Http\Controllers\SimpleController; every answer brings the figures again. No library, and no syntax newer than
   2018: the telephones here are several years old. Nothing is kept on the phone except a sale being typed. */
(function () {
'use strict';
var B = window.PI, W = B.W, S = B.state, MAY = B.may;

// ---------------------------------------------------------------- words, numbers, icons
var $ = function (s) { return document.querySelector(s); };
var esc = function (s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); };
function T(k, o) {
  var s = W[k];
  if (typeof s !== 'string') { return k; }
  if (o && o.n !== undefined && s.indexOf('|') > 0) { s = s.split('|')[o.n === 1 ? 0 : 1]; }
  return o ? s.replace(/:([a-z]+)/g, function (m, x) { return o[x] === undefined ? m : (typeof o[x] === 'number' ? qty(o[x]) : o[x]); }) : s;
}
function num(n) {
  n = Math.round(n * 100) / 100;
  var p = Math.abs(n).toFixed(n % 1 ? 2 : 0).split('.');
  return (n < 0 ? '\u2212' : '') + p[0].replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') + (p[1] ? ',' + p[1] : '');
}
var fc = function (n) { return num(n) + '\u00a0' + B.cur; };
var qty = function (q) { return String(Math.round(q * 100) / 100).replace('.', ','); };
var plain = function (s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim(); };
// what is typed in a field: "12 500", "12.500" -> 12500; "1,5" -> 1.5; empty -> null
function read(s) {
  s = String(s).replace(/[^\d.,]/g, '');
  if (/^\d{1,3}([.,]\d{3})+$/.test(s)) { s = s.replace(/[.,]/g, ''); }
  s = s.replace(',', '.');
  return s === '' || isNaN(+s) ? null : +s;
}
var COLON = B.lang === 'fr' ? '\u00a0: ' : ': ';
var I = {
  home: '<path d="M4 11l8-7 8 7v9h-5v-6H9v6H4z"/>', box: '<path d="M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8"/>', plus: '<path d="M12 5v14M5 12h14"/>',
  people: '<circle cx="9" cy="8" r="3.400"/><path d="M3 20c0-4 2.600-6 6-6s6 2 6 6M16 5.200a3.200 3.200 0 010 5.800M18 14.500c2 .8 3 2.600 3 5.500"/>', more: '<path d="M4 7h16M4 12h16M4 17h16"/>',
  out: '<path d="M12 16V4M6.500 9.500L12 4l5.500 5.500M5 20h14"/>', truck: '<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="1.800"/><circle cx="17" cy="18" r="1.800"/>', check: '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
  x: '<path d="M6 6l12 12M18 6L6 18"/>', cash: '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.600"/>', phone: '<rect x="7" y="3" width="10" height="18" rx="2.500"/><path d="M11 18h2"/>',
  clock: '<circle cx="12" cy="12" r="8.500"/><path d="M12 7.500V12l3 2"/>', chat: '<path d="M4 5h16v11H10l-5 4v-4H4z"/>', chart: '<path d="M5 20v-7M12 20V5M19 20v-10"/>', send: '<path d="M4 12l16-8-5 16-3.500-6.500z"/>',
  eye: '<path d="M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z"/><circle cx="12" cy="12" r="2.800"/>', del: '<path d="M9 6h11v12H9l-6-6zM12 10l4 4M16 10l-4 4"/>', ok: '<circle cx="12" cy="12" r="10"/><path d="M7.500 12.500l3 3 6-6.500"/>',
  help: '<circle cx="12" cy="12" r="9"/><path d="M9.500 9.500a2.600 2.600 0 115 .8c0 1.700-2.500 2-2.500 3.700M12 17v.1"/>', card: '<rect x="3" y="5" width="18" height="14" rx="2.500"/><path d="M3 10h18M7 15h4"/>', shop: '<path d="M4 10v10h16V10M3 10l2-6h14l2 6zM9 20v-6h6v6"/>',
  leave: '<path d="M14 4H5v16h9M10 12h11M17 8l4 4-4 4"/>', down: '<path d="M12 4v11M7 10.500l5 5 5-5M5 20h14"/>', list: '<path d="M8 6h12M8 12h12M8 18h12M4 6h.1M4 12h.1M4 18h.1"/>'
};
var ic = function (n) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + I[n] + '</svg>'; };

// ---------------------------------------------------------------- what is on the screen
var boss = !!S.boss, seen = false, HOME = boss ? 'today' : 'sell';     // seen: the owner looks at what a helper sees
var tab = (history.state && history.state.tab) || HOME, how = 'type', am = '', lines = [], cart = {}, sale = null, find = {}, product = {}, loaded = Date.now();
var opened = false, back = null, after = null, chosen = null, first = null, pend = null, talk = [], said = null;
var DRAFT = 'pi_simple_sale';
try {
  var d0 = JSON.parse(sessionStorage.getItem(DRAFT) || 'null');
  if (d0 && d0.me === B.me && Date.now() - d0.at < 36e5) { am = d0.am; lines = d0.lines; cart = d0.cart; how = d0.how; }
} catch (e) {}
function keepDraft() { try { sessionStorage.setItem(DRAFT, JSON.stringify({ me: B.me, at: Date.now(), am: am, lines: lines, cart: cart, how: how })); } catch (e) {} }
function index() { S.products.forEach(function (p) { product[p.id] = p; }); Object.keys(cart).forEach(function (i) { if (!product[i]) { delete cart[i]; } }); }
index();
var owner = function () { return boss && !seen; };
var typed = function () { return lines.reduce(function (a, b) { return a + b; }, 0) + (+am || 0); };
var inCart = function () { return Object.keys(cart).map(function (i) { return { id: +i, qty: cart[i] }; }); };
var total = function () { return Math.round((typed() + inCart().reduce(function (a, x) { return a + product[x.id].p * x.qty; }, 0)) * 100) / 100; };
var count = function () { return lines.length + (+am ? 1 : 0) + inCart().reduce(function (a, x) { return a + (x.qty % 1 ? 1 : x.qty); }, 0); };
var day = function () { return W.days[S.day.dow]; };
var big = function (n, small, cls) { var s = num(n); return '<p class="big ' + (s.length > 9 ? 'long ' : '') + (cls || '') + '">' + s + ' <small>' + esc(B.cur + (small ? ' ' + small : '')) + '</small></p>'; };

function item(a, i, av, b, small, em, cls) {
  return '<button type="button" class="row" data-a="' + a + '" data-i="' + i + '"><span class="av ' + (cls || '') + '">' + av + '</span><span class="t"><b>' + b + '</b><small>' + small + '</small></span>' + (em || '') + '</button>';
}
function entry(e) {
  var out = e.k === 'spend' || e.k === 'buy', title = e.k === 'paid' ? e.c : (e.w || T('item'));
  var sub = { paid: T('a_paid'), buy: T('a_buy'), spend: T('a_spend') }[e.k] || (T(e.h) + (e.c ? ' · ' + e.c : ''));
  var icon = { buy: 'truck', spend: 'out', paid: 'check' }[e.k] || { cash: 'cash', momo: 'phone', credit: 'clock', other: 'card' }[e.h];
  return item('entry', e.k + ':' + e.id, ic(icon), esc(title), esc(sub), '<em>' + (out ? '\u2212' : '') + num(e.a) + '<small>' + esc(e.t) + '</small></em>', out ? 'out' : '');
}
var empty = function (t) { return '<p class="empty">' + esc(t) + '</p>'; };
var searchable = function (t) { return (t === 'customers' ? S.customers.length : S.products.length) > 10 || (t !== 'customers' && S.more_products); };
var finder = function (t) { return searchable(t) ? '<input type="search" class="find" data-find="' + t + '" value="' + esc(find[t] || '') + '" placeholder="' + esc(T('search')) + '" aria-label="' + esc(T('search')) + '" autocomplete="off">' : ''; };
function matches(t, all) {
  var q = plain(find[t] || '').split(/\s+/).filter(Boolean);
  return q.length && searchable(t) ? all.filter(function (x) { var n = plain(x.n) + ' ' + plain(x.m || ''); return q.every(function (w) { return n.indexOf(w) >= 0; }); }) : all;
}
function planLine() {
  var p = B.plan;
  return p && !seen ? '<div class="ask"><b>' + esc(p.msg) + '</b>' + (p.go ? '<a class="btn" href="' + B.url + '/full?to=subscription">' + esc(T('plan_pay')) + '</a>' : '') + '</div>' : '';
}

// ---------------------------------------------------------------- the lists that a search narrows
var LIST = {
  sell: function () {
    var all = matches('sell', S.products), h = all.slice(0, 200).map(function (p) {
      var n = cart[p.id];
      return '<div class="pw ' + (n ? 'on' : '') + '"><button type="button" class="pr" data-a="add" data-i="' + p.id + '">' + esc(p.n) + '<small>' + fc(p.p) + '</small></button>' +
        (n ? '<button type="button" class="n" data-a="many" data-i="' + p.id + '" aria-label="' + esc(T('howmany') + ' ' + p.n) + '"><i>' + qty(n) + '</i></button><button type="button" class="less" data-a="less" data-i="' + p.id + '" aria-label="\u22121 ' + esc(p.n) + '">\u2212</button>' : '') + '</div>';
    }).join('');
    return h || empty(T(S.products.length ? 'nothing_found' : 'no_products')) + (S.products.length || !MAY.add || !owner() ? '' : '<div class="empty" style="padding:0"><button type="button" class="btn" data-a="newp">' + ic('plus') + esc(T('add')) + '</button></div>');
  },
  products: function () {
    return matches('products', S.products).slice(0, 300).map(function (p) {
      var st = p.q === null ? esc(T('nostock')) : p.l === 2 ? '<span class="red">' + esc(T(p.q < 0 ? 'minus' : 'out')) + '</span>' : p.l === 1 ? '<span class="red">' + esc(T('low', { n: p.q })) + '</span>' : esc(T('left', { n: p.q }));
      return item('prod', p.id, esc(p.n.charAt(0).toUpperCase()), esc(p.n), st, '<em>' + num(p.p) + '</em>');
    }).join('') || empty(T(S.products.length ? 'nothing_found' : 'no_products'));
  },
  customers: function () {
    return matches('customers', S.customers).slice(0, 300).map(function (c) {
      return item('cust', c.id, esc(c.n.charAt(0).toUpperCase()), esc(c.n), esc(c.o ? (c.d ? T('since', { n: c.d }) : T('since0')) : T('clear')), c.o ? '<em class="red">' + num(c.o) + '<small>' + esc(T('owes')) + '</small></em>' : '');
    }).join('') || empty(T(S.customers.length ? 'nothing_found' : 'no_customers'));
  }
};
var V = {
  today: function () {
    var x = S.today, d = x.sold - x.last, amount = { amount: fc(Math.abs(d)), day: day() };
    var acts = [['spend', 'out', 'a_spend'], ['buy', 'truck', 'a_buy'], ['paid', 'check', 'a_paid']].filter(function (a) { return MAY[a[0]]; });
    var asked = said === S.day.ymd; try { asked = asked || localStorage.getItem('pi_simple_asked') === B.me + ':' + S.day.ymd; } catch (e) {}
    var quiet = asked || !MAY.spend || x.out > 0 || !x.n || S.day.hour < 15;      // the question of the evening, once
    var cell = function (n, k) { var s = num(n); return '<div><b class="' + (s.length > 8 ? 'tight' : '') + '">' + s + '</b><span class="mut">' + esc(T(k)) + '</span></div>'; };
    return planLine() + big(x['in'], T('came')) + '<p class="say">' + esc(!x.n ? T('none') : !x.last ? T('count', { n: x.n }) : Math.abs(d) < 1 ? T('same', amount) : T(d > 0 ? 'better' : 'less', amount)) + '</p>' +
      '<div class="three">' + cell(x.sold, 'sold') + cell(x.credit, 'owed') + cell(x.out, 'spent') + '</div>' +
      (acts.length ? '<div class="acts">' + acts.map(function (a) { return '<button type="button" data-a="' + a[0] + '">' + ic(a[1]) + esc(T(a[2])) + '</button>'; }).join('') + '</div>' : '') +
      (quiet ? '' : '<div class="ask"><b>' + esc(T('q')) + '</b><p class="mut">' + esc(T('qs')) + '</p><div class="two"><button type="button" class="btn alt" data-a="asked">' + esc(T('no_nothing')) + '</button><button type="button" class="btn" data-a="spend">' + esc(T('yes')) + '</button></div></div>') +
      '<h2>' + esc(T('feed')) + '</h2>' + (S.events.map(entry).reverse().join('') || '<p class="mut" style="margin-top:8px">' + esc(T('feed_none')) + '</p>');
  },
  mine: function () {
    var mine = S.events.filter(function (e) { return e.k === 'sale'; });
    return '<h2>' + esc(T('mine')) + '</h2>' + (mine.map(entry).reverse().join('') || empty(T('mine_none'))) + (seen ? '' : '<p class="gap"></p>' + installRow() + leaveRow());
  },
  sell: function () {
    var tot = total(), before = Math.round((tot - (+am || 0)) * 100) / 100, a = num(+am || 0);
    var tabs = ['type', 'choose'].map(function (v) { return '<button type="button" data-a="how" data-v="' + v + '" class="' + (how === v ? 'on' : '') + '" aria-pressed="' + (how === v) + '">' + esc(T(v)) + '</button>'; }).join('');
    var keys = '<div class="amt"><p class="big ' + (a.length > 9 ? 'long' : '') + '" aria-live="polite">' + a + ' <small>' + esc(B.cur) + '</small></p><p class="mut">' + (before ? '+ ' + fc(before) : '&nbsp;') + '</p></div><div class="keys">' +
      [1, 2, 3, 4, 5, 6, 7, 8, 9, '00', 0, 'x'].map(function (k) { return '<button type="button" data-a="key" data-v="' + k + '" ' + (k === 'x' ? 'aria-label="' + esc(T('erase')) + '"' : '') + '>' + (k === 'x' ? ic('del') : k) + '</button>'; }).join('') + '</div>';
    return '<div class="sellv">' + (B.plan && B.plan.ended ? planLine() : '') + '<div class="seg">' + tabs + '</div>' + (how === 'type' ? keys : finder('sell') + '<div class="grid" id="list">' + LIST.sell() + '</div>') +
      '<div class="foot">' + (how === 'type' && +am ? '<button type="button" class="btn alt" data-a="another">' + esc(T('another')) + '</button>' : '') + '<button type="button" class="btn" id="go" data-a="pay"></button></div></div>';
  },
  customers: function () {
    return (owner() && S.owed ? big(S.owed.total) + '<p class="say gap">' + esc(S.owed.n ? T('owing', { n: S.owed.n }) : T('nobody')) + '</p>' : '') + finder('customers') + '<div id="list">' + LIST.customers() + '</div>';
  },
  products: function () {
    return (MAY.add ? '<button type="button" class="btn gap" data-a="newp">' + ic('plus') + esc(T('add')) + '</button>' : '') + (S.more_products ? '<p class="mut gap">' + esc(T('more_products')) + '</p>' : '') + finder('products') + '<div id="list">' + LIST.products() + '</div>';
  },
  more: function () {
    var place = B.locs.filter(function (l) { return l.id === S.loc; })[0];
    return planLine() + [['biz', 'chart', 1], ['ask', 'help', MAY.ai], ['write', 'chat', MAY.sell], ['helper', 'eye', 1], ['plan', 'card', MAY.plan], ['all', 'more', 1]].filter(function (a) { return a[2]; })
      .map(function (a) { return item(a[0], '', ic(a[1]), esc(T(a[0])), esc(T(a[0] + '_s'))); }).join('') +
      (place ? item('place', '', ic('shop'), esc(T('branch')), esc(place.n)) : '') + installRow() + leaveRow();
  }
};
function installRow() {
  return $('#can_install').style.display === 'none' ? '' : '<button type="button" class="row" data-pi-install-btn><span class="av">' + ic('down') + '</span><span class="t"><b>' + esc(T('install')) + '</b><small>' + esc(T('install_s')) + '</small></span></button>';
}
function leaveRow() { return '<a class="row" href="' + B.home + '/logout"><span class="av out">' + ic('leave') + '</span><span class="t"><b>' + esc(T('signout')) + '</b><small>' + esc(B.name) + '</small></span></a>'; }

function drawGo() {
  var g = $('#go'), tot = total();
  if (g) { g.disabled = !tot; g.textContent = T('next') + (tot ? ' · ' + (count() > 1 ? T('items', { n: count() }) + ' · ' : '') + fc(tot) : ''); }
}
function draw() {
  var n = owner() ? [['today', 'home'], ['products', 'box'], ['sell'], ['customers', 'people'], ['more', 'more']] : [['mine', 'list'], ['sell'], ['customers', 'people']].concat(seen ? [['owner', 'eye']] : []);
  if (!MAY.sell) { n = n.filter(function (a) { return a[0] !== 'sell' && a[0] !== 'mine'; }); }
  if (!n.some(function (a) { return a[0] === tab; })) { tab = owner() ? 'today' : n[MAY.sell ? 1 : 0][0]; }
  $('#day').textContent = seen ? T('helper_view') : day().charAt(0).toUpperCase() + day().slice(1) + ' ' + S.day.date;
  $('#nav').innerHTML = n.map(function (a) { return '<button type="button" data-a="tab" data-v="' + a[0] + '" class="' + (a[1] ? '' : 'sell') + ' ' + (tab === a[0] ? 'on' : '') + '" ' + (tab === a[0] ? 'aria-current="page"' : '') + '>' + (a[1] ? ic(a[1]) : '<span>' + ic('plus') + '</span>') + esc(T(a[0])) + '</button>'; }).join('');
  $('#main').innerHTML = V[tab]();
  drawGo();
  keepDraft();
}
var toastT;
function toast(m, bad) { var t = $('#toast'); t.textContent = m; t.className = 'toast' + (bad ? ' bad' : ''); clearTimeout(toastT); toastT = setTimeout(function () { t.textContent = ''; }, bad ? 7000 : 4000); }

// ---------------------------------------------------------------- the panel from the bottom; the phone's Back closes it
function sheet(title, html, focus) {
  var again = opened;
  $('#toast').textContent = '';
  if (!opened) { back = document.activeElement && document.activeElement.dataset ? document.activeElement.dataset.a : null; opened = true; history.pushState({ s: 1 }, ''); }
  $('#over').innerHTML = '<div class="veil" data-a="veil"><div class="sheet ' + (again ? '' : 'rise') + '" role="dialog" aria-modal="true" aria-label="' + esc(title) + '"><div class="top"><h2>' + esc(title) + '</h2><button type="button" data-a="close" aria-label="' + esc(T('close')) + '">' + ic('x') + '</button></div><div id="err"></div>' + html + '</div></div>';
  var f = $('.sheet ' + (focus || 'input:not([type=hidden])')) || $('.sheet .top button');
  if (f) { f.focus(); }
}
function gone() {
  opened = false; $('#over').innerHTML = ''; sale = null; pend = null; chosen = null;
  draw();
  var b = back && $('[data-a="' + back + '"]'); if (b) { b.focus({ preventScroll: true }); }
  var f = after; after = null; if (f) { f(); }
}
function shut(f) { after = typeof f === 'function' ? f : null; if (!opened) { if (after) { f = after; after = null; f(); } return; } if (history.state && history.state.s) { history.back(); } else { gone(); } }
window.addEventListener('popstate', function (e) { if (opened) { gone(); return; } tab = (e.state && e.state.tab) || HOME; draw(); });
if (history.state && history.state.s) { history.replaceState(null, ''); tab = HOME; }
function go(v) {
  if (v === tab) { $('#main').scrollTop = 0; return; }
  if (v === HOME && history.state && history.state.tab) { history.back(); return; }
  if (v !== HOME) { history[history.state && history.state.tab ? 'replaceState' : 'pushState']({ tab: v }, ''); }
  tab = v; draw(); $('#main').scrollTop = 0;
}
var inp = function (id, l, kind, v, more) { return '<label for="' + id + '">' + esc(l) + '<input id="' + id + '" ' + (kind === 1 ? 'inputmode="numeric"' : kind === 2 ? 'inputmode="decimal"' : kind === 3 ? 'type="tel"' : '') + ' autocomplete="off" value="' + esc(v === undefined || v === null ? '' : v) + '" ' + (more || '') + '></label>'; };
var val = function (i) { var e = $('#' + i); return e ? e.value.trim() : ''; }, nval = function (i) { return read(val(i)); };
var main = function (a, l, i) { return '<button type="button" class="btn main" data-a="' + a + '" data-i="' + (i === undefined ? '' : i) + '">' + esc(l) + '</button>'; };
var alt = function (a, l, i) { return '<button type="button" class="btn alt" data-a="' + a + '" data-i="' + (i === undefined ? '' : i) + '">' + esc(l) + '</button>'; };
var chips = function (id, all, on) { return '<div class="chips" data-for="' + id + '">' + all.map(function (x) { var v = x.v === undefined ? x : x.v, l = x.l || x; return '<button type="button" data-a="chip" data-v="' + esc(v) + '" class="' + (v === on ? 'on' : '') + '" aria-pressed="' + (v === on) + '">' + esc(l) + '</button>'; }).join('') + '</div>'; };
var hidden = function (id, v) { return '<input type="hidden" id="' + id + '" value="' + esc(v || '') + '">'; };
// how it was paid: only asked when there is a choice
var ways = function (id) { return B.momo ? '<b>' + esc(T('paidby')) + '</b>' + chips(id, [{ v: 'cash', l: T('cash') }, { v: 'momo', l: T('momo') }], 'cash') + hidden(id, 'cash') : hidden(id, 'cash'); };
var wa = function (text, label, to) { return '<div class="msg">' + esc(text).replace(/\*(.+?)\*/g, '<b>$1</b>') + '</div><a class="btn wa" target="_blank" rel="noopener" href="https://wa.me/' + (to || '') + '?text=' + encodeURIComponent(text) + '">' + ic('chat') + esc(label) + '</a>'; };
function err(m, at) { var e = $('#err'); if (e) { e.innerHTML = m ? '<p class="err" role="alert">' + esc(m) + '</p>' : ''; if (m) { $('.sheet').scrollTop = 0; } } else if (m) { toast(m, true); } if (at && $('#' + at)) { $('#' + at).focus(); } }

// names to touch, narrowed by what is typed: customers, products
function names(all, typedIn) {
  var q = plain(val(typedIn)), one = all.filter(function (x) { return x.id === chosen; });
  var hit = chosen ? one.concat(all.filter(function (x) { return x.id !== chosen; })) : all.filter(function (x) { return !q || plain(x.n).indexOf(q) >= 0; });
  return hit.slice(0, 8).map(function (x) { return '<button type="button" data-a="name" data-i="' + x.id + '" data-v="' + esc(x.n) + '" class="' + (chosen === x.id ? 'on' : '') + '" aria-pressed="' + (chosen === x.id) + '">' + esc(x.n) + '</button>'; }).join('');
}
var pool = [], poolFor = '';
function pick(all, id) { pool = all; poolFor = id; chosen = null; return '<div class="chips" id="pool">' + names(all, id) + '</div>'; }

// ---------------------------------------------------------------- talking to the server
function Lost() {}
function ask(path, body, second) {
  var c = window.AbortController ? new AbortController() : null, t = setTimeout(function () { if (c) { c.abort(); } }, 25000);
  var o = { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' };
  if (c) { o.signal = c.signal; }
  if (body) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.headers['X-CSRF-TOKEN'] = B.token; o.body = JSON.stringify(body); }
  return fetch(path.charAt(0) === '/' && path.indexOf('/ai/') === 0 ? B.home + path : B.url + path, o).then(function (r) {
    clearTimeout(t);
    if (r.status === 401) { location.reload(); return new Promise(function () {}); }        // signed out: the sign-in page, then back here with the sale still typed
    if (r.status === 419 && !second) { return ask('/data').then(function (x) { B.token = x.token; return ask(path, body, true); }); }
    if (r.status === 502 || r.status === 503 || r.status === 504) { throw new Lost(); }
    return r.json().catch(function () { return { ok: false, msg: T('e_wrong') }; }).then(function (x) { return r.ok ? x : { ok: false, msg: r.status === 403 ? T('e_right') : T('e_wrong') }; });
  }, function () { clearTimeout(t); throw new Lost(); });
}
var last = { j: null, key: null };
function keyFor(what, d) { var j = what + JSON.stringify(d); if (last.j !== j) { last = { j: j, key: 'p' + B.me + '-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12) }; } return last.key; }
var pause = function (ms) { return new Promise(function (r) { setTimeout(r, ms); }); };
// The same content is always sent with the same key, so a second try is never counted twice.
function send(what, d) {
  var key = keyFor(what, d), body = Object.assign({ key: key }, d), tries = 0;
  function once() {
    tries++;
    return ask('/' + what, body).then(function (r) {
      if (r.busy && tries < 7) { return pause(2500).then(once); }
      if (!r.busy) { last = { j: null, key: null }; }
      return r;
    }, function (e) {
      if (!(e instanceof Lost)) { throw e; }
      if (tries < 2) { return pause(1500).then(once); }
      return { ok: false, lost: true, msg: T('e_net') };
    });
  }
  return once();
}
var busy = false;
function working(on) {
  busy = on;
  var bs = document.querySelectorAll('.sheet button, .sheet .btn');
  for (var i = 0; i < bs.length; i++) { if (bs[i].dataset.a !== 'close') { bs[i].disabled = on; } }
  var m = $('.sheet .main'); if (m) { if (on) { m.dataset.l = m.textContent; m.textContent = T('keeping'); } else if (m.dataset.l) { m.textContent = m.dataset.l; } }
}
function fresh(r) { if (r.state) { S = r.state; product = {}; index(); loaded = Date.now(); } }
/* Saves, then: done(answer), or the question to answer first, or what is wrong, in the panel that is open. */
function save(what, d, done, again) {
  if (busy) { return; }
  err(''); working(true);
  send(what, d).then(function (r) {
    working(false); fresh(r);
    if (r.ok) { done(r); return; }
    if (r.ask && again) { question(r, again); return; }
    if (r.ended) { sheet(T('plan'), '<p class="mid">' + esc(r.msg) + '</p>' + (MAY.plan ? '<a class="btn" href="' + B.url + '/full?to=subscription">' + esc(T('plan_pay')) + '</a>' : '')); return; }
    err(r.msg || T('e_wrong'));
  }).catch(function (e) { working(false); err(T('e_wrong')); if (window.console) { console.error(e); } });
}
var answer = null;
function question(r, again) {
  answer = { r: r, again: again };
  sheet(T('sure'), '<p class="mid">' + esc(r.msg) + '</p>' + (r.serious ? inp('why', T('reason')) : '') + main('sure', r.yes) + alt('unsure', T('back')), r.serious ? '#why' : '.main');
}
var saved = function (r) { shut(function () { toast(r.say || T('saved')); }); };
function load() {
  return ask('/data').then(function (r) { if (r.ok) { B.token = r.token; fresh(r); if (!opened && !(document.activeElement && document.activeElement.tagName === 'INPUT')) { draw(); } } }, function () { toast(T('e_load'), true); });
}
document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - loaded > 45000) { load(); } });

// ---------------------------------------------------------------- selling
function askPay() {
  var by = [['cash', 'cash'], ['momo', 'phone'], ['credit', 'clock']].filter(function (a) { return a[0] !== 'momo' || B.momo; });
  sheet(T('how'), big(sale.t) + '<div class="pays">' + by.map(function (a) { return '<button type="button" data-a="by" data-v="' + a[0] + '">' + ic(a[1]) + '<span>' + esc(T(a[0])) + '<small>' + esc(T(a[0] + '_s')) + '</small></span></button>'; }).join('') + '</div>' +
    (sale.typed ? inp('w', T('what'), 0, sale.w) : '') + (MAY.less ? alt('deal', T('change')) : ''), '.pays button');
}
function sellNow(x) {
  var d = { items: sale.items, amount: sale.typed || null, what: sale.w, total: sale.t === sale.sum ? null : sale.t };
  Object.keys(x).forEach(function (k) { d[k] = x[k]; });
  var keep = sale;
  save('sale', d, function (r) { am = ''; lines = []; cart = {}; find.sell = ''; draw(); receipt(r, alt('again', T('again'))); }, function (more) { sale = keep; Object.keys(more).forEach(function (k) { x[k] = more[k]; }); sellNow(x); });
}
function receipt(r, last) {
  var s = r.sale, auto = (r.pi_wa || []).filter(function (m) { return m.kind === 'receipt' && m.mode === 'auto'; })[0];
  sheet(last.indexOf('again') > 0 ? T('done') : T('receipt'), '<div class="done">' + (last.indexOf('again') > 0 ? ic('ok') : '') + big(s.a) + '</div>' +
    (auto ? '<p class="mid" style="text-align:center;margin-top:12px">' + esc(T('auto', { name: auto.name })) + '</p>' : wa(s.text, T('send'), s.wa)) + last + (auto ? '' : '<p class="note">' + esc(s.wa ? T('pick_to', { name: s.c }) : T('pick')) + '</p>'), auto ? '.btn' : '.wa');
}

// "sold 2 rice 1000 momo" -> what to save and how to say it; a word when something is missing; null when not understood
var FILL = /^(sold|sell|vendu|vends|vendre|spent|spend|depense|depenses|momo|mobile|money|orange|mtn|cash|especes|espece|credit|for|on|pour|en|a|au|de|du|des|the|to|of|fcfa|frs|francs?|cfa|paid|paye|pays|jai|ai|i|have|has|x)$/;
function understand(s) {
  var l = plain(s).replace(/(\d)[ .](?=\d{3}(\D|$))/g, '$1'), ns = (l.match(/\d+([.,]\d+)?/g) || []).map(function (x) { return +x.replace(',', '.'); }), a = Math.max.apply(null, [0].concat(ns));
  if (!a) { return null; }
  var h = /momo|orange|mobile|mtn/.test(l) && B.momo ? 'momo' : /credit/.test(l) ? 'credit' : 'cash', words = plain(s).replace(/[’']/g, ' ').split(/\s+/).filter(function (x) { return x && !/\d/.test(x) && !FILL.test(x.replace(/\W/g, '')); });
  var c = S.customers.filter(function (x) { var n = plain(x.n).split(/\s+/); return n.length && n.every(function (w) { return words.indexOf(w) >= 0; }); })[0] ||
    S.customers.filter(function (x) { return plain(x.n).split(/\s+/).some(function (w) { return w.length > 2 && words.indexOf(w) >= 0; }); })[0];
  var rest = s.split(/\s+/).filter(function (x) { var p = plain(x).replace(/[’']/g, ''); return x && !/\d/.test(x) && !FILL.test(p.replace(/\W/g, '')) && !(c && plain(c.n).split(/\s+/).indexOf(p) >= 0); }).join(' ');
  if (/spent|spend|depens/.test(l)) { return { what: 'spend', d: { amount: a, what: rest || W.spends[W.spends.length - 1], how: h === 'momo' ? 'momo' : 'cash' }, say: T('spent') + COLON + (rest || W.spends[W.spends.length - 1]) + '\n' + fc(a) + '\n' + T(h === 'momo' ? 'momo' : 'cash') }; }
  if (/sold|sell|vend/.test(l)) {
    if (h === 'credit' && !c) { return { msg: T('huh_who') }; }
    var q = ns.length > 1 ? Math.min.apply(null, ns) : 1, key = plain(rest).replace(/s$/, ''), ws = key.split(/\s+/);
    var p = !key ? null : S.products.filter(function (x) { return plain(x.n).replace(/s$/, '') === key; })[0] || S.products.filter(function (x) { var n = plain(x.n); return ws.every(function (w) { return n.indexOf(w.replace(/s$/, '')) >= 0; }); })[0];
    if (p && Math.abs(p.p * q - a) > 0.01 && !MAY.less) { p = null; }
    var d = p ? { items: [{ id: p.id, qty: q }], total: Math.abs(p.p * q - a) > 0.01 ? a : null, how: h } : { amount: a, what: rest + (q > 1 && rest ? ' x' + qty(q) : ''), how: h };
    if (h === 'credit') { d.contact_id = c.id; d.paid = 0; }
    return { what: 'sale', d: d, say: T('sold') + COLON + (p ? p.n + ' x' + qty(q) : d.what || T('item')) + '\n' + fc(a) + '\n' + T(h) + (h === 'credit' ? ' · ' + c.n : '') };
  }
  if (/paid|paye|donne|gave/.test(l)) {
    if (!c || !c.o) { return { msg: T('huh_who') }; }
    return { what: 'paid', d: { id: c.id, amount: Math.min(a, c.o), how: h === 'momo' ? 'momo' : 'cash' }, say: T('a_paid') + COLON + c.n + '\n' + fc(Math.min(a, c.o)) + '\n' + T(h === 'momo' ? 'momo' : 'cash') };
  }
  return null;
}
function says(html, cls) { var k = $('#talk'); if (!k) { return; } k.insertAdjacentHTML('beforeend', '<div class="msg ' + (cls || '') + '">' + html + '</div>'); $('.sheet').scrollTop = 1e6; }
function yesNo(yes) { $('#talk').insertAdjacentHTML('beforeend', '<div data-t class="two"><button type="button" class="btn alt" data-a="nosay">' + esc(T('no')) + '</button><button type="button" class="btn" data-a="yessay">' + esc(yes) + '</button></div>'); $('.sheet').scrollTop = 1e6; }
function clearYesNo() { var t = $('[data-t]'); if (t) { t.parentNode.removeChild(t); } }

// ---------------------------------------------------------------- what each button does
var scroll = function (f) { var g = $('.grid'), y = g ? g.scrollTop : 0; f(); $('#list').innerHTML = LIST.sell(); drawGo(); keepDraft(); g.scrollTop = y; };
var A = {                                                                            // data-a
  tab: function (b) { if (b.dataset.v === 'owner') { seen = false; HOME = 'today'; tab = 'more'; draw(); return; } go(b.dataset.v); },
  how: function (b) { how = b.dataset.v; draw(); },
  key: function (b) { type(b.dataset.v); },
  another: function () { lines.push(+am); am = ''; draw(); },
  add: function (b) { var i = b.dataset.i; scroll(function () { cart[i] = Math.round(((cart[i] || 0) + 1) * 100) / 100; }); },
  less: function (b) { var i = b.dataset.i; scroll(function () { cart[i] = Math.round((cart[i] - 1) * 100) / 100; if (cart[i] <= 0) { delete cart[i]; } }); },
  many: function (b) { var p = product[b.dataset.i]; sheet(p.n, inp('mq', T('howmany'), p.d ? 2 : 1, qty(cart[p.id])) + main('manyok', T('ok'), p.id)); $('#mq').select(); },
  manyok: function (b) { var q = nval('mq'), i = b.dataset.i; if (q === null) { $('#mq').focus(); return; } if (q > 0) { cart[i] = product[i].d ? q : Math.round(q); } else { delete cart[i]; } shut(); },
  pay: function () { sale = { items: inCart(), typed: typed(), sum: total(), t: total(), w: '' }; askPay(); },
  deal: function () { sale.w = val('w') || sale.w; sheet(T('agreed'), inp('np', T('agreed'), 1, num(sale.t)) + main('dealok', T('ok'))); $('#np').select(); },
  dealok: function () { sale.t = nval('np') || sale.sum; askPay(); },
  by: function (b) {
    sale.w = val('w') || sale.w;
    if (b.dataset.v !== 'credit') { sellNow({ how: b.dataset.v }); return; }
    sheet(T('who'), big(sale.t) + '<p class="gap"></p>' + pick(S.customers, 'cn') + inp('cn', T('name')) + '<div id="newc">' + inp('ct', T('phone'), 3) + '</div>' + inp('cp', T('now'), 1, '0') + '<div id="part" hidden>' + ways('ph') + '</div>' + main('cred', T('keep')), S.customers.length ? '#pool button' : '#cn');
  },
  cred: function () { if (!chosen && val('cn').length < 2) { err(T('e_name'), 'cn'); return; } sellNow({ how: 'credit', contact_id: chosen, name: val('cn'), phone: val('ct'), paid: Math.min(nval('cp') || 0, sale.t), paid_how: val('ph') || 'cash' }); },
  name: function (b) { chosen = +b.dataset.i; $('#' + poolFor).value = b.dataset.v; $('#pool').innerHTML = names(pool, poolFor); changed(poolFor); },
  chip: function (b) { var w = b.parentNode, all = w.querySelectorAll('button'); for (var i = 0; i < all.length; i++) { all[i].classList.toggle('on', all[i] === b); all[i].setAttribute('aria-pressed', all[i] === b); } $('#' + w.dataset.for).value = b.dataset.v; },
  sure: function () { var a = answer, more = a.r.ask === 'over' ? { over: 1 } : { ack: a.r.token, reason: val('why') }; if (a.r.serious && val('why').length < 3) { $('#why').focus(); return; } a.again(more); },
  unsure: function () { if (sale) { askPay(); } else { shut(); } },
  again: function () { back = null; shut(function () { if (tab !== 'sell') { go('sell'); } }); },
  close: function () { shut(); },
  asked: function () { said = S.day.ymd; try { localStorage.setItem('pi_simple_asked', B.me + ':' + said); } catch (e) {} draw(); },
  // money spent, goods bought, a debt paid
  spend: function () { sheet(T('a_spend'), inp('a', T('howmuch'), 1) + '<b>' + esc(T('forwhat')) + '</b>' + chips('w', W.spends) + hidden('w') + inp('nt', T('note')) + ways('hw') + main('spendok', T('keep'))); },
  spendok: function () { var a = nval('a'); if (!a) { err(T('e_amount'), 'a'); return; } save('spend', { amount: a, what: val('w') || W.spends[W.spends.length - 1], note: val('nt'), how: val('hw') }, saved); },
  buy: function () { sheet(T('a_buy'), pick(S.products, 'bw') + inp('bw', T('bwhat')) + inp('bq', T('bqty'), 2) + inp('a', T('btotal'), 1) + (MAY.add ? '<div id="newb" hidden>' + inp('bp', T('bprice'), 1) + '</div>' : '') + ways('hw') + main('buyok', T('keep')), S.products.length ? '#pool button' : '#bw'); },
  buyok: function () {
    var d = { id: chosen, what: val('bw'), qty: nval('bq'), total: nval('a'), price: $('#newb') && !$('#newb').hidden ? nval('bp') : null, how: val('hw') };
    if (!d.id && d.what.length < 2) { err(T('e_what'), 'bw'); return; }
    if (d.id && product[d.id] && product[d.id].q !== null && !d.qty) { err(T('e_qty', { name: product[d.id].n }), 'bq'); return; }
    if (!d.total) { err(T('e_amount'), 'a'); return; }
    (function put(more) { save('buy', Object.assign({}, d, more), saved, put); })({});
  },
  paid: function () {
    var o = S.customers.filter(function (c) { return c.o > 0; });
    if (!o.length) { sheet(T('a_paid'), '<p class="mid">' + esc(T('nobody')) + '</p>'); return; }
    sheet(T('whopaid'), (o.length > 8 ? inp('pn', T('search')) : hidden('pn')) + pick(o, 'pn') + inp('a', T('got'), 1) + ways('hw') + main('paidok', T('keep')), '#pool button');
  },
  paidok: function () {
    var a = nval('a'), c = S.customers.filter(function (x) { return x.id === chosen; })[0];
    if (!c) { err(T('e_who')); return; } if (!a) { err(T('e_amount'), 'a'); return; }
    save('paid', { id: c.id, amount: Math.min(a, c.o), how: val('hw') }, function (r) {
      var p = r.paid; sheet(T('p_done'), '<div class="done">' + ic('ok') + big(p.a) + '</div>' + wa(p.text, T('p_send'), p.wa) + alt('close', T('close')) + '<p class="note">' + esc(p.wa ? T('pick_to', { name: p.c }) : T('pick')) + '</p>', '.wa');
    });
  },
  cust: function (b) {
    var c = S.customers.filter(function (x) { return x.id === +b.dataset.i; })[0]; if (!c) { return; }
    sheet(c.n, c.o ? big(c.o, '· ' + T('owes'), 'red') + wa(T('remind_msg', { name: c.n, shop: B.shop, amount: fc(c.o) }), T('remind'), c.wa) + '<p class="gap"></p>' + (MAY.paid ? inp('a', T('got'), 1) + ways('hw') + main('paidok', T('they')) : '') : '<p class="mid">' + esc(T('clear')) + '</p>', '.top button');
    chosen = c.id;
  },
  // products
  newp: function () { sheet(T('add'), inp('pn', T('pname')) + inp('pp', T('price'), 1) + inp('pq', T('count_q'), 2) + (MAY.cost ? inp('pc', T('cost'), 1) : '') + main('prodok', T('keep'), 0)); },
  prod: function (b) {
    var p = product[b.dataset.i]; if (!p) { return; }
    if (!MAY.edit) { sheet(p.n, big(p.p)); return; }
    var g = p.c ? p.p - p.c : null;
    first = { q: p.q === null ? '' : qty(p.q), c: p.c ? num(p.c) : '' };
    sheet(p.n, (p.one ? inp('pn', T('pname'), 0, p.n) : '') + inp('pp', T('price'), 1, num(p.p)) + (MAY.count ? inp('pq', T('count_q'), 2, first.q) : '') + (MAY.cost ? inp('pc', T('cost'), 1, first.c) + (g === null ? '' : '<p class="mut gap ' + (g < 0 ? 'red' : '') + '">' + esc(T(g < 0 ? 'loss' : 'earn', { amount: fc(Math.abs(g)) })) + '</p>') : '') + main('prodok', T('keep'), p.id) + alt('hide', T('hide'), p.id), '.top button');
  },
  prodok: function (b) {
    var id = +b.dataset.i, d = { id: id || null, name: val('pn'), price: nval('pp') };
    if ($('#pn') && d.name.length < 2) { err(T('e_name'), 'pn'); return; }
    if (!d.price) { err(T('e_price'), 'pp'); return; }
    if ($('#pq') && (!id || val('pq') !== first.q)) { d.count = nval('pq'); }
    if ($('#pc') && (!id || val('pc') !== first.c)) { d.cost = nval('pc'); }
    save('product', d, saved);
  },
  hide: function (b) { var p = product[b.dataset.i]; sheet(T('hide'), '<p class="mid">' + esc(T('hide_q', { name: p.n })) + '</p>' + main('hideok', T('hide'), p.id) + alt('close', T('back')), '.alt'); },
  hideok: function (b) { delete cart[b.dataset.i]; save('product', { id: +b.dataset.i, hide: 1 }, saved); },
  // an entry of today
  entry: function (b) {
    var k = b.dataset.i.split(':'), e = S.events.filter(function (x) { return x.k === k[0] && x.id === +k[1]; })[0]; if (!e) { return; }
    var drop = e.u ? alt('drop', T('undo'), b.dataset.i) : '';
    if (e.k !== 'sale') { sheet(e.c || e.w || T('item'), big(e.a) + '<p class="gap"></p>' + drop); return; }
    sheet(T('receipt'), big(e.a) + '<p class="say gap">' + esc(e.w || '') + '</p>');
    ask('/receipt/' + e.id).then(function (r) { if (!opened) { return; } if (r.ok) { receipt(r, drop || '<span></span>'); } else { err(r.msg); } }, function () { err(T('e_load')); });
  },
  drop: function (b) { sheet(T('undo'), '<p class="mid">' + esc(T('undo_q')) + '</p>' + main('dropok', T('undo'), b.dataset.i) + alt('close', T('back')), '.alt'); },
  dropok: function (b) { var k = b.dataset.i.split(':'); save('undo', { kind: k[0], id: +k[1] }, saved); },
  // more
  biz: function () {
    sheet(T('biz'), '<p class="mid">' + esc(T('ask_wait')) + '</p>');
    ask('/week').then(function (r) {
      if (!opened) { return; } if (!r.ok) { err(r.msg); return; }
      var w = r.week, mx = Math.max.apply(null, w.bars.map(function (x) { return x.v; }).concat([1]));
      sheet(w.title, '<p class="say">' + esc(w.say) + '</p>' + (w.facts.length ? '<div class="bars" role="img" aria-label="' + esc(w.bars.map(function (x) { return W.days[x.dow] + ' ' + num(x.v); }).join(', ')) + '">' + w.bars.map(function (x, j) { return '<div class="' + (j === 6 ? 'now' : '') + '"><i style="height:' + Math.max(0, x.v / mx * 100) + '%"></i>' + esc(W.days1[x.dow]) + '</div>'; }).join('') + '</div>' : '') +
        '<ul class="facts">' + w.facts.map(function (f) { return '<li>' + esc(f) + '</li>'; }).join('') + '</ul>' + (w.ask ? '<button type="button" class="btn main" data-a="tell" data-i="' + w.ask.id + '" data-v="' + esc(w.ask.n) + '">' + esc(T('tell', { name: w.ask.n })) + '</button><p class="note">' + esc(T('tell_s')) + '</p>' : '') + (MAY.ai ? '<p class="gap"></p>' + alt('ask', T('ask')) : ''), '.top button');
    }, function () { err(T('e_load')); });
  },
  tell: function (b) { sheet(T('tell', { name: b.dataset.v }), inp('tc', T('cost').split(' (')[0], 1) + main('tellok', T('keep'), b.dataset.i)); },
  tellok: function (b) { var c = nval('tc'); if (!c) { $('#tc').focus(); return; } save('product', { id: +b.dataset.i, cost: c }, function () { A.biz(); }); },
  ask: function () {
    sheet(T('ask'), '<div id="talk"><div class="msg in">' + esc(T('ask_hi')) + '</div></div><div class="chips">' + W.ask_ideas.map(function (q) { return '<button type="button" data-a="idea" data-v="' + esc(q) + '">' + esc(q) + '</button>'; }).join('') + '</div><div class="line"><input id="qs" aria-label="' + esc(T('ask')) + '" placeholder="' + esc(T('ask_ph')) + '" autocomplete="off"><button type="button" data-a="askit" aria-label="' + esc(T('send_msg')) + '">' + ic('send') + '</button></div>', '.top button');
  },
  idea: function (b) { $('#qs').value = b.dataset.v; A.askit(); },
  askit: function () {
    var q = val('qs'); if (!q || busy) { return; }
    busy = true; $('#qs').value = ''; says(esc(q)); says(esc(T('ask_wait')), 'in wait');
    var end = function (h, cls) { busy = false; var w = $('.wait'); if (w) { w.parentNode.removeChild(w); } says(h, cls); };
    ask('/ai/ask', { question: q, page: 'simple', history: talk.slice(-3) }).then(function (r) { if (r.ok) { talk.push({ q: q, a: r.text }); end(r.html || esc(r.text), 'in html'); } else { end(esc(r.message || r.msg || T('e_wrong')), 'in'); } }, function () { end(esc(T('e_load')), 'in'); });
  },
  write: function () { sheet(T('write'), '<div id="talk"><div class="msg in">' + esc(T('write_hi')) + '</div></div><div class="line"><input id="say" aria-label="' + esc(T('write')) + '" placeholder="' + esc(T('write_s')) + '" autocomplete="off"><button type="button" data-a="say" aria-label="' + esc(T('send_msg')) + '">' + ic('send') + '</button></div>'); },
  say: function () {
    var s = val('say'); if (!s || busy) { return; }
    clearYesNo(); says(esc(s)); $('#say').value = ''; pend = understand(s);
    if (pend && pend.what) { says('<b>' + esc(T('mean')) + '</b>\n' + esc(pend.say), 'in'); yesNo(T('yes_save')); } else { says(esc(pend ? pend.msg : T('huh')), 'in'); pend = null; }
  },
  yessay: function () {
    if (!pend || busy) { return; }
    var p = pend; busy = true; clearYesNo();
    send(p.what, p.d).then(function (r) {
      busy = false; fresh(r);
      if (r.ok) { pend = null; says(esc(r.say || T('saved')), 'in'); return; }
      says(esc(r.msg), 'in');
      if (r.ask && !r.serious) { p.d = Object.assign({}, p.d, r.ask === 'over' ? { over: 1 } : { ack: r.token }); yesNo(r.yes); } else if (r.lost) { yesNo(T('try')); } else { pend = null; }
    }).catch(function () { busy = false; says(esc(T('e_wrong')), 'in'); });
  },
  nosay: function () { pend = null; clearYesNo(); $('#say').focus(); },
  helper: function () {
    sheet(T('helper_t'), '<p class="say gap">' + esc(T('helper_what')) + '</p>' + (MAY.helper ? inp('hn', T('name')) + inp('hl', T('helper_login'), 0, '', 'autocapitalize="none" spellcheck="false"') + inp('hp', T('helper_pass'), 0, '', 'autocapitalize="none" spellcheck="false"') + main('helperok', T('helper_add')) : '') + alt('see', T('helper_see')), '.top button');
  },
  helperok: function () { save('helper', { name: val('hn'), username: val('hl'), password: val('hp') }, function (r) { sheet(T('helper_t'), '<div class="done">' + ic('ok') + '</div><p class="mid" style="text-align:center;margin-top:12px">' + esc(r.say) + '</p>' + alt('close', T('close'))); }); },
  see: function () { back = null; shut(function () { seen = true; tab = 'sell'; draw(); }); },
  plan: function () { location.href = B.url + '/full?to=subscription'; },
  all: function () { location.href = B.url + '/full'; },
  place: function () { sheet(T('branch'), '<div class="pays">' + B.locs.map(function (l) { return '<button type="button" data-a="placeok" data-i="' + l.id + '">' + ic('shop') + '<span>' + esc(l.n) + '</span></button>'; }).join('') + '</div>', '.pays button'); },
  placeok: function (b) { working(true); ask('/place', { id: +b.dataset.i }).then(function () { location.reload(); }, function () { working(false); err(T('e_load')); }); }
};
function type(k) { am = k === 'x' ? am.slice(0, -1) : (am + k).replace(/^0+/, '').slice(0, 9); draw(); }
// what a field changes around it
function changed(id) {
  if (id === 'cn' && $('#newc')) { var c = S.customers.filter(function (x) { return x.id === chosen; })[0]; $('#newc').hidden = !!(c && c.m); }
  if (id === 'cp' && $('#part')) { $('#part').hidden = !(nval('cp') > 0); }
  if (id === 'bw' && $('#newb')) { var q = plain(val('bw')); $('#newb').hidden = !!chosen || q.length < 2 || S.products.some(function (p) { return plain(p.n) === q; }); }
}
var later;
document.addEventListener('input', function (e) {
  var t = e.target, k = t.dataset.find;
  if (k) {
    find[k] = t.value; $('#list').innerHTML = LIST[k]();
    if (k !== 'customers' && S.more_products && t.value.trim().length > 1) {       // more products than the page holds: the server looks too
      clearTimeout(later);
      later = setTimeout(function () { ask('/find?q=' + encodeURIComponent(t.value.trim())).then(function (r) { (r.products || []).forEach(function (p) { if (!product[p.id]) { product[p.id] = p; S.products.push(p); } }); if (tab === k || (k === 'sell' && how === 'choose')) { $('#list').innerHTML = LIST[k](); } }, function () {}); }, 350);
    }
    return;
  }
  if (t.id === poolFor && $('#pool')) { chosen = null; $('#pool').innerHTML = names(pool, poolFor); }
  changed(t.id);
});
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-a]'); if (!b || b.disabled) { return; }
  if (b.dataset.a === 'veil') { if (e.target === b && !busy) { shut(); } return; }
  A[b.dataset.a](b);
});
document.addEventListener('keydown', function (e) {
  var s = $('.sheet');
  if (!s) {                                                                          // on a computer: the amount from the keyboard
    if (tab === 'sell' && how === 'type' && !e.ctrlKey && !e.metaKey && !e.altKey && e.target.tagName !== 'INPUT') {
      if (/^\d$/.test(e.key)) { type(e.key); } else if (e.key === 'Backspace') { type('x'); } else if (e.key === 'Enter' && e.target.tagName !== 'BUTTON' && total()) { A.pay(); }
    }
    return;
  }
  if (e.key === 'Escape' && !busy) { shut(); }
  if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); if (e.target.id === 'say') { A.say(); } else if (e.target.id === 'qs') { A.askit(); } else { var m = s.querySelector('.main'); if (m && !m.disabled) { m.click(); } } }
  if (e.key === 'Tab') {
    var f = [].slice.call(s.querySelectorAll('button:not(:disabled),a,input:not([type=hidden])')).filter(function (x) { return x.offsetParent; }), a = document.activeElement;
    if (e.shiftKey && a === f[0]) { e.preventDefault(); f[f.length - 1].focus(); } else if (!e.shiftKey && a === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
  }
});
$('#lang').addEventListener('click', function () { ask('/lang', { lang: B.lang === 'fr' ? 'en' : 'fr' }).then(function () { location.reload(); }, function () { toast(T('e_load'), true); }); });
if (window.navigator.standalone !== true && window.matchMedia) { window.addEventListener('beforeinstallprompt', function () { setTimeout(function () { if (!opened && (tab === 'more' || tab === 'mine')) { draw(); } }, 50); }); }
draw();
if (B.note) { toast(B.note.msg, !B.note.ok); }
})();
