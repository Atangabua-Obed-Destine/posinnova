/* PosInnova: goods between two shops of one owner (shop-moves). Every action is kept here first; the other shop is told by sync(). */
$(function () {
    'use strict';
    var cfg = JSON.parse(document.getElementById('sm_cfg').textContent), T = cfg.t;
    var $lists = $('#sm_lists'), $sheet = $('#sm_sheet'), $msg = $('#sm_msg');
    var held = null, syncing = false, again = false, timer = null;
    var esc = function (s) { return $('<i>').text(s === null || s === undefined ? '' : s).html().replace(/"/g, '&quot;'); };
    var say = function (key, map) { var s = T[key] || ''; $.each(map || {}, function (k, v) { s = s.replace(':' + k, function () { return v; }); }); return s; };
    var num = function (v) { var n = parseFloat(String(v).replace(/\s/g, '').replace(',', '.')); return isNaN(n) ? null : Math.round(n * 1000) / 1000; };

    function tell(ok, text) {
        $msg.prop('hidden', !text).toggleClass('bad', !ok).text(text || '');
        if (text) { $msg[0].scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    }

    // ---------------------------------------------------------------- the lists

    // News never closes a panel somebody is filling in: it is shown once the panel is closed
    function busy() { return $lists.find('.sm-panel:not([hidden])').length > 0; }
    function draw(html, force) {
        if (html === undefined || html === null) { return; }
        if (!force && busy()) { held = html; return; }
        held = null;
        if ($lists.data('was') !== html) { $lists.html(html).data('was', html); }
    }
    function shut($p) {
        $p.prop('hidden', true).closest('.sm-card').children('.sm-do').show();
        if (held !== null && !busy()) { draw(held); }
    }

    $lists.on('click', '[data-open]', function () {
        var $c = $(this).closest('.sm-card');
        $lists.find('.sm-panel').prop('hidden', true);
        $lists.find('.sm-card').children('.sm-do').show();
        $c.children('.sm-do').hide();
        $c.find('[data-panel="' + $(this).data('open') + '"]').prop('hidden', false);
        $c.find('.sm-n').each(function () { mark($(this)); });
    });
    $lists.on('click', '[data-shut]', function () { shut($(this).closest('.sm-panel')); });

    function mark($n) {
        var m = num($n.closest('.sm-qty').data('max')), v = num($n.val());
        $n.toggleClass('less', $n.closest('[data-panel=receive]').length > 0 && (v === null || v < m));
    }
    $lists.on('click', '.sm-st', function () {
        var $q = $(this).closest('.sm-qty'), $n = $q.find('.sm-n'), v = (num($n.val()) || 0) + parseInt($(this).data('d'), 10);
        if ($n.prop('disabled')) { return; }
        $n.val(Math.max(0, Math.min(num($q.data('max')), Math.round(v * 1000) / 1000)));
        mark($n);
    });
    $lists.on('input', '.sm-n', function () { mark($(this)); });

    $lists.on('click', '[data-do]', function () {
        var $b = $(this), what = $b.data('do'), $p = $b.closest('.sm-panel'), id = $b.closest('[data-id]').data('id'), $e = $p.find('.sm-err'), lines = [];
        $p.find('.sm-line').each(function () {
            var $l = $(this), n = num($l.find('.sm-n').val()), row = { sku: String($l.attr('data-sku')), qty: n === null ? '' : n };
            if ($l.find('.sm-same').is(':checked')) { row.same = 1; }
            if ($l.find('.sm-mv').length) { row.match = $l.find('.sm-mv').val(); }
            if ($l.find('.sm-price').length) { row.price = num($l.find('.sm-price').val()) || ''; }
            lines.push(row);
        });
        $e.prop('hidden', true);
        $b.prop('disabled', true);
        $.ajax({ url: cfg.url + '/' + id + '/' + what, method: 'POST', dataType: 'json', data: { lines: lines, note: $p.find('.sm-pnote').val() || '', location_id: $p.find('.sm-place').val() || '' } })
            .done(function (r) {
                if (r.ok) {
                    draw(r.html, true);
                    if (r.msg) { tell(true, r.msg); }
                    if (what !== 'seen') { sync(); advice(); }
                } else {
                    $b.prop('disabled', false);
                    $e.text(r.msg).prop('hidden', false)[0].scrollIntoView({ block: 'nearest' });
                    if (r.html) { held = r.html; } // it may have moved on: the page shows it when the panel is closed
                }
            })
            .fail(function (x) {
                var t = (x.responseJSON && x.responseJSON.message) || T.wrong;
                $b.prop('disabled', false);
                if ($e.length) { $e.text(t).prop('hidden', false); } else { tell(false, t); }
            });
    });

    // a line whose code is not matched: which of our products is it, or is it new here
    var mwait = null;
    function mfind($m) {
        var $f = $m.find('.sm-found'), q = $.trim($m.find('.sm-mq').val());
        if (!q) { $f.empty(); return; }
        $.getJSON(cfg.url + '/products', { kind: 'early', q: q }).done(function (rows) {
            if (q !== $.trim($m.find('.sm-mq').val())) { return; }
            $f.empty();
            if (!rows.length) { $f.html('<div class="sm-none">' + esc(T.no_product) + '</div>'); }
            $.each(rows, function (k, r) { $('<button type="button" class="sm-hit" data-mhit><span>' + esc(r.name) + '<small>' + esc(r.sku + ' · ' + say('here_n', { n: r.here })) + '</small></span><i class="fas fa-plus"></i></button>').data('r', r).appendTo($f); });
        });
    }
    function mset($m, v, text) {
        $m.closest('.sm-panel').find('.sm-err').prop('hidden', true).text(''); // answered: the old refusal no longer applies
        $m.find('.sm-mv').val(v);
        $m.find('.sm-mt').prop('hidden', !v).find('span').text(text || '');
        $m.find('.sm-ms').prop('hidden', !!v);
        $m.find('.sm-mp').prop('hidden', v !== 'new');
    }
    $lists.on('input', '.sm-mq', function () { var $m = $(this).closest('.sm-match'); clearTimeout(mwait); mwait = setTimeout(function () { mfind($m); }, 250); });
    $lists.on('click', '[data-mhit]', function () { var r = $(this).data('r'); mset($(this).closest('.sm-match'), String(r.id), r.name + ' (' + r.sku + ')'); });
    $lists.on('click', '[data-mnew]', function () { mset($(this).closest('.sm-match'), 'new', T.match_new); });
    $lists.on('click', '[data-mundo]', function () { mset($(this).closest('.sm-match'), '', ''); });

    // ---------------------------------------------------------------- news from the other shops

    function net(ok) {
        $('#sm_net').toggleClass('ok', ok).toggleClass('off', !ok).html('<i class="fas ' + (ok ? 'fa-check-circle' : 'fa-exclamation-triangle') + '"></i> <span>' + esc(ok ? T.updated : T.no_net) + '</span>');
    }
    function sync() {
        if (!cfg.on) { return; }
        if (syncing) { again = true; return; }
        syncing = true;
        clearTimeout(timer);
        $.ajax({ url: cfg.url + '/sync', method: 'POST', dataType: 'json', timeout: 45000 })
            .done(function (r) {
                draw(r.html);
                net(!!r.online);
                if (r.sisters && r.sisters.length) {
                    $('#sm_asof').html($.map(r.sisters, function (s) { return '<span>' + esc(s.text) + '</span>'; }).join(''));
                    if (!cfg.sisters.length) { window.location.reload(); } // the shops have just appeared
                    var key = function (list) { return $.map(list, function (s) { return s.ref + '|' + s.name + '|' + !!s.ware; }).sort().join('~'); };
                    if (key(cfg.sisters) !== key(r.sisters)) { cfg.sisters = r.sisters; advice(); } // a shop or a warehouse joined, left or changed its name while the page was open
                }
            })
            .fail(function () { net(false); })
            .always(function () { syncing = false; if (again) { again = false; sync(); } else { timer = setTimeout(tick, 60000); } });
    }
    function tick() { if (document.hidden) { timer = setTimeout(tick, 60000); } else { sync(); } }

    function advice() {
        var $a = $('#sm_advice');
        if (!cfg.sisters.length || !$('#sm_send').length) { return; }
        $.getJSON(cfg.url + '/advice').done(function (list) {
            $a.prop('hidden', !list.length).find('.sm-advs').html($.map(list, function (x, i) {
                return '<div class="sm-adv"><i class="fas ' + esc(x.icon) + '"></i><span>' + esc(x.text) + '</span><button type="button" class="sm-btn sm" data-i="' + i + '">' + esc(x.button) + '</button></div>';
            }).join('')).data('list', list);
        });
    }
    $('#sm_advice').on('click', '[data-i]', function () {
        var x = $(this).closest('.sm-advs').data('list')[$(this).data('i')];
        compose(x.kind, x.ref, [{ id: x.id, name: x.name, max: x.max, qty: x.n }]);
    });

    // ---------------------------------------------------------------- choosing goods

    var S = { kind: 'send', ref: null, cart: [], req: null }, back = null;
    function shopName() { var s = $.grep(cfg.sisters, function (x) { return x.ref === S.ref; })[0]; return s ? s.name : ''; }
    function compose(kind, ref, chosen) {
        // goods come from the warehouse first, when there is only one
        var ware = $.grep(cfg.sisters, function (s) { return s.ware; });
        S = { kind: kind, ref: ref || (cfg.sisters.length === 1 ? cfg.sisters[0].ref : (kind !== 'send' && ware.length === 1 ? ware[0].ref : null)), cart: chosen || [], req: null };
        back = document.activeElement;
        $('#sm_shops_w').prop('hidden', cfg.sisters.length === 1);
        $('#sm_shops').html($.map(cfg.sisters, function (s) { return '<button type="button" class="sm-chip" data-ref="' + esc(s.ref) + '">' + (s.ware ? '<i class="fas fa-warehouse"></i> ' : '') + esc(s.name) + '</button>'; }).join(''));
        $('#sm_place_w').prop('hidden', Object.keys(cfg.places).length <= 1);
        $('#sm_place_l').text(kind === 'send' ? T.from_place : T.to_place);
        $('#sm_code_w').prop('hidden', kind !== 'early');
        $('#sm_q, #sm_note, #sm_code').val('');
        $('#sm_place').data('was', $('#sm_place').val());
        $('#sm_sheet_e').prop('hidden', true);
        $sheet.prop('hidden', false);
        $('body').css('overflow', 'hidden');
        shown();
        if (window.innerWidth > 640) { $(kind === 'early' ? '#sm_code' : '#sm_q').trigger('focus'); }
    }
    function leave() {
        $sheet.prop('hidden', true);
        $('body').css('overflow', '');
        if (back && back.focus) { back.focus(); }
    }
    function shown() {
        var n = shopName();
        $('#sm_sheet_t').text(n ? say('compose_' + S.kind, { shop: n }) : T['compose_' + S.kind + '_any']);
        $('#sm_shops .sm-chip').each(function () { var on = $(this).attr('data-ref') === S.ref; $(this).toggleClass('on', on).attr('aria-pressed', on); });
        $('#sm_go').text(T['do_' + S.kind]);
        cart();
        find();
    }
    function cart() {
        $('#sm_cart').html(S.cart.length ? $.map(S.cart, function (c, i) {
            return '<div class="sm-line" data-i="' + i + '"><div class="sm-nm">' + esc(c.name) + '</div><div class="sm-qty">' +
                '<button type="button" class="sm-st" data-d="-1" aria-label="' + esc(T.less) + '">−</button><input type="text" inputmode="decimal" class="sm-n" value="' + esc(c.qty) + '" aria-label="' + esc(c.name) + '">' +
                '<button type="button" class="sm-st" data-d="1" aria-label="' + esc(T.more) + '">+</button><button type="button" class="sm-x" data-rm aria-label="' + esc(T.remove) + '"><i class="fas fa-trash"></i></button></div></div>';
        }).join('') : '<div class="sm-none">' + esc(T.nothing_chosen) + '</div>');
        ready();
    }
    function ready() { $('#sm_go').prop('disabled', !S.ref || !$('#sm_place').val() || (S.kind === 'early' && $('#sm_code').val().replace(/[^0-9a-z]/gi, '').length !== 6) || !$.grep(S.cart, function (c) { return c.qty > 0; }).length); }
    function find() {
        var mine = S;
        if (S.req) { S.req.abort(); }
        if (!S.ref || (S.kind === 'send' && !$('#sm_place').val())) { $('#sm_found').empty(); return; }
        S.req = $.getJSON(cfg.url + '/products', { kind: S.kind, ref: S.ref, q: $('#sm_q').val(), location_id: $('#sm_place').val() }).done(function (rows) {
            if (mine !== S) { return; }
            var there = shopName(), $f = $('#sm_found').empty();
            if (!rows.length) { $f.html('<div class="sm-none">' + esc(T.no_product) + '</div>'); }
            $.each(rows, function (k, r) {
                var on = $.grep(S.cart, function (c) { return c.id === r.id; }).length > 0;
                var info = [say('here_n', { n: r.here === null ? '–' : r.here }), say('there_n', { shop: there, n: r.there === null ? '–' : r.there })];
                if (S.kind === 'ask') { info.reverse(); }
                if (S.kind === 'early') { info.pop(); }
                $('<button type="button" class="sm-hit' + (on ? ' on' : '') + '"><span>' + esc(r.name) + '<small>' + esc(info.join(' · ')) + '</small></span><i class="fas ' + (on ? 'fa-check' : 'fa-plus') + '"></i></button>').data('r', r).appendTo($f);
            });
        });
    }
    var wait = null;
    $('#sm_q').on('input', function () { clearTimeout(wait); wait = setTimeout(find, 250); });
    $('#sm_place').on('change', function () {
        if (S.kind === 'send' && $(this).data('was')) { S.cart = []; } // another shelf: another stock
        $(this).data('was', $(this).val());
        cart();
        find();
    });
    $('#sm_shops').on('click', '.sm-chip', function () {
        var ref = $(this).attr('data-ref');
        if (ref !== S.ref) { S.ref = ref; if (S.kind === 'ask') { S.cart = []; } shown(); }
    });
    $('#sm_found').on('click', '.sm-hit', function () {
        var r = $(this).data('r'), had = $.grep(S.cart, function (c) { return c.id === r.id; })[0];
        if (had) { had.qty = Math.min(had.max, had.qty + 1); } else { S.cart.push({ id: r.id, name: r.name, max: r.max, qty: Math.min(1, r.max) }); }
        $(this).addClass('on').find('i').attr('class', 'fas fa-check');
        cart();
    });
    $('#sm_cart').on('click', '.sm-st', function () {
        var $l = $(this).closest('.sm-line'), c = S.cart[$l.data('i')];
        c.qty = Math.max(0, Math.min(c.max, Math.round((c.qty + parseInt($(this).data('d'), 10)) * 1000) / 1000));
        $l.find('.sm-n').val(c.qty);
        ready();
    }).on('input', '.sm-n', function () {
        S.cart[$(this).closest('.sm-line').data('i')].qty = num($(this).val()) || 0;
        ready();
    }).on('click', '[data-rm]', function () {
        S.cart.splice($(this).closest('.sm-line').data('i'), 1);
        cart();
        find();
    });
    $('#sm_code').on('input', ready);
    $('#sm_early').on('click', function () { compose('early'); });
    $('#sm_send').on('click', function () { compose('send'); });
    $('#sm_ask').on('click', function () { compose('ask'); });
    $('#sm_sheet_x').on('click', leave);
    $sheet.on('mousedown', function (e) { if (e.target === this && !S.cart.length) { leave(); } });
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && !$sheet.prop('hidden')) { leave(); } });
    $('#sm_go').on('click', function () {
        var $b = $(this).prop('disabled', true), $e = $('#sm_sheet_e').prop('hidden', true), items = [];
        $.each(S.cart, function (i, c) { if (c.qty > 0) { items.push({ id: c.id, qty: c.qty }); } });
        $.ajax({ url: cfg.url + (S.kind === 'early' ? '/early' : ''), method: 'POST', dataType: 'json', data: { kind: S.kind, ref: S.ref, code: $('#sm_code').val(), location_id: $('#sm_place').val(), note: $('#sm_note').val(), items: items } })
            .done(function (r) {
                if (!r.ok) { $e.text(r.msg).prop('hidden', false); $b.prop('disabled', false); return; }
                leave();
                draw(r.html, true);
                tell(true, r.msg);
                sync();
                advice();
            })
            .fail(function (x) { $e.text((x.responseJSON && x.responseJSON.message) || T.wrong).prop('hidden', false); $b.prop('disabled', false); });
    });

    // ----------------------------------------------------------------
    if (cfg.record) {
        var $m = $('#sm_m' + cfg.record).addClass('flash');
        if ($m.length) { $m[0].scrollIntoView({ block: 'center' }); setTimeout(function () { $m.removeClass('flash'); }, 4000); }
    }
    sync();
    advice();
    if (cfg.fill && $('#sm_send').length) { compose('send', cfg.fill.ref, cfg.fill.items); } else if (cfg.open) { compose(cfg.open); }
    if (cfg.fill || cfg.open) { window.history.replaceState(null, '', cfg.url); } // a reload does not open it again
});
