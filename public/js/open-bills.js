/* PosInnova: open bills at the till (App\Utils\OpenBills). Bars and restaurants: a customer orders, orders again, pays when leaving.
 *
 * The cart is put on a bill through the till's own form (the same checks, the same "never hang" sending as a sale: see
 * pos_send_sale in pos.js); everything done to a bill afterwards goes to /open-bills. One window, on a computer and on a phone.
 */
(function ($) {
    'use strict';
    var O = window.PI_OB;
    if (!O) { return; }

    var L = O.l;
    var $box = null;
    var data = { bills: [], tables: [], methods: {}, removed: false };
    var bill = null;      // the bill on the screen
    var target = null;    // "Add items": the bill the next order goes to
    var view = '';
    var pay = null;
    var busy = false;
    var lastFocus = null;
    var undoTimer = null;
    var again = null;     // what "Try again" does

    function t(k, rep) {
        var s = L[k] || k;
        Object.keys(rep || {}).forEach(function (r) { s = s.split(':' + r).join(rep[r]); });
        return s;
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(n) { return __currency_trans_from_en(n, true); }
    function plain(n) { return __currency_trans_from_en(n, false); }
    function read(v) { var n = __number_uf(String(v || '')); return isNaN(n) ? 0 : n; }
    function qty(q) { return String(Math.round(q * 1000) / 1000); }
    function key() { return window.crypto && crypto.randomUUID ? crypto.randomUUID() : 'ob' + Date.now() + Math.random().toString(16).slice(2); }
    function form() { return $('form#add_pos_sell_form, form#edit_pos_sell_form').first(); }
    function cartRows() { return $('#pos_table tbody tr.product_row').length; }
    function cartTotal() { return __read_number($('input#final_total_input').first()) || 0; }
    function place() { return $('input#location_id').val() || $('#select_location_id').val() || ''; }
    function walkin() { return typeof getWalkInCustomerId !== 'function' || String($('#customer_id').val()) === String(getWalkInCustomerId()); }
    function wide() { return window.innerWidth >= 768; }
    function icon(n) { return '<i class="fas ' + n + '" aria-hidden="true"></i>'; }

    /* ------------------------------------------------------------------ asking the server */
    function ask(url, send, done, fail) {
        if (busy) { return; }
        busy = true;
        $box && $box.addClass('ob-busy');
        $.ajax({ url: url, method: send ? 'POST' : 'GET', data: send || {}, dataType: 'json', timeout: 30000, cache: false })
            .always(function () { busy = false; $box && $box.removeClass('ob-busy'); })
            .done(function (r) {
                if (r && r.success === 0) { fail ? fail(r.msg) : toastr.error(r.msg); return; }
                done(r);
            })
            .fail(function (xhr, st) {
                var m = typeof pi_net_unknown === 'function' && pi_net_unknown(xhr, st) && send && send.key ? t('no_answer') : (typeof pi_net_reason === 'function' ? pi_net_reason(xhr, st) : '');
                fail ? fail(m) : toastr.error(m);
            });
    }
    function post(what, send, done, fail) {
        send._token = $('meta[name="csrf-token"]').attr('content');
        ask(O.url + '/' + bill.id + '/' + what, send, done, fail);
    }
    // the bills of the place chosen on the till
    function load(then) { ask(O.url + '?location=' + encodeURIComponent(place()), null, function (r) { data = r; badge(r.bills.length); then(); }); }
    // the same, behind a window that is open already: on a slow connection the person can begin at once
    function fill(v, then) {
        $.ajax({ url: O.url, data: { location: place() }, dataType: 'json', timeout: 30000, cache: false })
            .done(function (r) { data = r; badge(r.bills.length); if (view === v) { then(); } })
            .fail(function (xhr, st) { if (view === v) { $box.find('.ob-wait').addClass('col').html('<p class="ob-err">' + esc(pi_net_reason(xhr, st)) + '</p><button type="button" class="ob-chip" data-ob="again">' + esc(t('again')) + '</button>'); again = function () { $box.find('.ob-wait').replaceWith(wait()); fill(v, then); }; } });
    }
    function wait() { return '<div class="ob-wait" role="status"><span class="ob-spin" aria-hidden="true"></span>' + esc(t('loading')) + '</div>'; }

    var known = null; // the number of open bills, as last told by the server
    var fresh = false; // the cart just sent opens a new bill
    function badge(n) {
        known = n;
        $('.ob-n').text(n).toggleClass('ob-zero', !n);
        $(document).trigger('pi:open-bills', [n]);
    }
    function count() {
        if (document.hidden) { return; }
        $.ajax({ url: O.url, data: { n: 1, location: place() }, dataType: 'json', timeout: 15000, global: false }).done(function (r) { if (r && typeof r.count !== 'undefined') { badge(r.count); } });
    }

    /* ------------------------------------------------------------------ the window */
    function open(html, v) {
        view = v;
        if (!$box) {
            lastFocus = document.activeElement;
            $box = $('<div class="ob" role="dialog" aria-modal="true" aria-labelledby="ob_title"><div class="ob-win"></div></div>').appendTo('body');
            $('body').addClass('ob-open');
        }
        $box.find('.ob-win').html(html).attr('data-view', v);
        $box.find('.ob-body').scrollTop(0);
        var $f = $box.find('[data-focus]').first();
        if ($f.length && wide()) { $f.trigger('focus'); } else { $box.find('.ob-x').trigger('focus'); }
    }
    function close() {
        if ($box) { $box.remove(); $box = null; }
        $('body').removeClass('ob-open');
        view = '';
        if (lastFocus && lastFocus.focus) { try { lastFocus.focus({ preventScroll: true }); } catch (e) {} }
        lastFocus = null;
    }
    function head(title, sub, back) {
        return '<header class="ob-head">' + (back ? '<button type="button" class="ob-ic" data-ob="' + back + '" aria-label="' + esc(t('back')) + '">' + icon('fa-arrow-left') + '</button>' : '')
            + '<div class="ob-ht"><h2 id="ob_title">' + esc(title) + '</h2>' + (sub ? '<p>' + sub + '</p>' : '') + '</div>'
            + '<button type="button" class="ob-ic ob-x" data-ob="close" aria-label="' + esc(t('close')) + '">' + icon('fa-times') + '</button></header>';
    }
    function err(m) {
        var $e = $box && $box.find('.ob-err');
        if (!$e || !$e.length) { toastr.error(m); return; }
        $e.text(m).prop('hidden', !m);
        if (m) { $e[0].scrollIntoView({ block: 'nearest' }); }
    }

    /* ------------------------------------------------------------------ lists of bills */
    function row(b, act) {
        var sub = [b.table && b.table !== b.title ? b.table : '', t('since', { time: b.since }), b.mine ? '' : t('by', { who: b.by })].filter(Boolean).map(esc).join(' · ');
        return '<button type="button" class="ob-row" data-ob="' + act + '" data-id="' + b.id + '" data-s="' + esc((b.title + ' ' + b.table + ' ' + b.no).toLowerCase()) + '">'
            + '<span class="ob-rl"><b>' + esc(b.title) + (b.old ? ' <em class="ob-tag red">' + esc(t('old')) + '</em>' : '') + (b.printed ? ' <em class="ob-tag">' + esc(t('printed')) + '</em>' : '') + '</b>'
            + '<small>' + sub + '</small><small class="ob-it">' + esc(b.items) + '</small></span>'
            + '<span class="ob-rr"><b>' + money(b.left) + '</b>' + (b.paid ? '<small>' + esc(t('paid_already')) + ' ' + money(b.paid) + '</small>' : '') + '</span></button>';
    }
    function rows(list, act) {
        return (list.length > 5 ? '<input type="search" class="ob-in" id="ob_q" autocomplete="off" placeholder="' + esc(t('search')) + '" aria-label="' + esc(t('search')) + '">' : '')
            + '<div class="ob-rows">' + list.map(function (b) { return row(b, act); }).join('') + '</div><p class="ob-mute ob-nf" hidden>' + esc(t('none_found')) + '</p>';
    }
    function tableSelect(id, chosen, options) {
        if (!options.length) { return ''; }
        return '<label class="ob-f"><span>' + esc(t('table')) + '</span><select class="ob-in" id="' + id + '"><option value="">' + esc(t('no_table')) + '</option>'
            + options.map(function (o) { return '<option value="' + o.id + '"' + (String(o.id) === String(chosen || '') ? ' selected' : '') + '>' + esc(o.name) + '</option>'; }).join('') + '</select></label>';
    }

    function showList() {
        open(head(t('title')) + '<div class="ob-body">' + wait() + '</div>', 'list');
        fill('list', function () {
            var sum = data.bills.reduce(function (s, b) { return s + b.left; }, 0);
            open(head(t('title'), data.bills.length ? esc(t('total_open', { n: data.bills.length, total: money(sum) })) : '')
                + '<div class="ob-body">' + (data.bills.length ? rows(data.bills, 'bill') : '<div class="ob-empty">' + icon('fa-receipt') + '<b>' + esc(t('none')) + '</b><p>' + esc(t('none_h')) + '</p></div>')
                + (data.removed ? '<p class="ob-foot"><a href="' + O.url + '/removed" target="_blank" rel="noopener">' + esc(t('removed_t')) + '</a></p>' : '') + '</div>', 'list');
        });
    }

    /* the cart goes on a bill */
    function put() {
        if (!cartRows()) {
            if (target) { toastr.warning(LANG.no_products_added); } else { showList(); }
            return;
        }
        if (target) { send(target.id); return; }
        // a new bill needs nothing from the server: the name can be typed while the open bills arrive
        var $sel = form().find('select[name="res_table_id"]');
        var tables = $sel.length ? $sel.find('option').filter(function () { return this.value; }).map(function () { return { id: this.value, name: $(this).text() }; }).get() : [];
        var own = !walkin();
        open(head(t('put'), esc(t('order')) + ' <b>' + money(cartTotal()) + '</b>')
            + '<div class="ob-body">' + (kitchenBox().length ? '<label class="ob-k"><input type="checkbox" id="ob_kitchen"' + (kitchen() ? ' checked' : '') + '><span>' + esc(t('kitchen')) + '</span></label>' : '')
            + '<section class="ob-new"><h3>' + esc(t('new_bill')) + '</h3><div class="ob-two">'
            + (own ? '<p class="ob-own">' + icon('fa-user') + ' ' + esc(t('in_name_of', { name: $.trim($('#customer_id option:selected').text()) })) + '</p>'
                : '<label class="ob-f"><span>' + esc(t('name')) + '</span><input type="text" class="ob-in" id="ob_name" maxlength="80" autocomplete="off" data-focus placeholder="' + esc(t('name_ph')) + '" value="' + esc($('#walk_in_customer_name').val() || '') + '"></label>')
            + tableSelect('ob_table', $sel.val(), tables) + '</div><p class="ob-err" role="alert" hidden></p>'
            + '<button type="button" class="ob-b go wide" data-ob="new">' + esc(t('open_it')) + '</button></section>'
            + '<div id="ob_others">' + wait() + '</div></div>', 'put');
        fill('put', function () { $('#ob_others').html(data.bills.length ? '<h3 class="ob-or">' + esc(t('or_add')) + '</h3>' + rows(data.bills, 'add') : ''); });
    }

    // the kitchen (when the business uses that screen): the phone has no tick for it on the till, so it is asked here;
    // the last choice of this device is kept
    function kitchenBox() { return O.edit ? $() : $('#is_kitchen_order'); }
    function kitchen() {
        if (kitchenBox().prop('checked')) { return true; }
        try { return localStorage.getItem('pi_ob_kitchen') !== '0'; } catch (e) { return true; }
    }
    $(document).on('change', '#ob_kitchen', function () {
        if (!this.checked) { tickKitchen(false); }
        try { localStorage.setItem('pi_ob_kitchen', this.checked ? '1' : '0'); } catch (e) { /* not kept */ }
    });
    function tickKitchen(on) {
        kitchenBox().prop('checked', on);
        if ($.fn.iCheck) { kitchenBox().iCheck('update'); }
    }

    // through the till's own form: is_suspend and open_bill_id go with the cart, then come back to what they were
    function send(id, name, table) {
        var $f = form();
        var $s = $('#is_suspend');
        var $id = $('#open_bill_id');
        if (!$id.length) { $id = $('<input type="hidden" name="open_bill_id" id="open_bill_id">').appendTo($f); }
        var $n = $('#walk_in_customer_name');
        var was = $n.val();
        var sent = false;
        if (id) { if (!was) { $n.val('-'); } } else if (typeof name === 'string') {
            // the till asks for a name on every sale: the table is the name when nothing else is given
            $n.val(name || ($('#is_custom_customer_name_required').val() == 1 && walkin() ? $f.find('select[name="res_table_id"] option[value="' + table + '"]').text() : ''));
        }
        if (typeof table !== 'undefined') { $f.find('select[name="res_table_id"]').val(table); }
        $id.val(id || '');
        $s.val(1);
        var cooked = kitchenBox().prop('checked');
        tickKitchen(kitchen());
        fresh = !id && !O.edit;
        close();
        $(document).one('pi:sale-sending.ob', function () { sent = true; });
        $f.submit();
        $(document).off('pi:sale-sending.ob');
        $s.val(0);
        $id.val('');
        tickKitchen(!!cooked);
        if (id && !was) { $n.val(''); }
        return sent;
    }

    /* ------------------------------------------------------------------ one bill */
    function showBill(id) {
        if (!$box) { open(head(t('title')) + '<div class="ob-body">' + wait() + '</div>', 'wait'); }
        ask(O.url + '/' + id, null, function (r) { bill = r.bill; drawBill(); }, function (m) { toastr.error(m); showList(); });
    }
    function subline(b) {
        return [b.table && b.table !== b.title ? b.table : '', b.no, t('since', { time: b.since }), b.by ? t('by', { who: b.by }) : ''].filter(Boolean).map(esc).join(' · ');
    }
    function drawBill() {
        var b = bill;
        var h = head(b.title, subline(b), 'list') + '<div class="ob-body">';
        if (b.note) { h += '<p class="ob-mute">' + esc(b.note) + '</p>'; }
        b.rounds.forEach(function (r) {
            h += '<div class="ob-round"><h4>' + esc(r.time) + (r.who ? ' · ' + esc(r.who) : '') + (r.moved ? ' · ' + esc(t('moved_here')) : '') + '</h4>' + r.lines.map(function (l) {
                return '<div class="ob-l"><span class="ob-lq">' + qty(l.q) + '</span><span class="ob-ln">' + esc(l.n) + (l.with ? '<small>' + esc(l.with) + '</small>' : '') + (l.note ? '<small>' + esc(l.note) + '</small>' : '') + '</span><span class="ob-lt">' + money(l.t) + '</span>'
                    + (l.off ? '<button type="button" class="ob-ic sm" data-ob="off" data-id="' + l.id + '" aria-label="' + esc(t('take_off') + ': ' + l.n) + '" title="' + esc(t('take_off')) + '">' + icon('fa-minus-circle') + '</button>' : '<span class="ob-ic sm"></span>') + '</div>';
            }).join('') + '</div>';
        });
        if (Math.abs(b.extra) > 0.009) { h += '<div class="ob-sum"><span>' + esc(t('extras')) + '</span><b>' + money(b.extra) + '</b></div>'; }
        if (b.payments.length) {
            h += '<div class="ob-sum"><span>' + esc(t('total')) + '</span><b>' + money(b.total) + '</b></div>';
            b.payments.forEach(function (p) { h += '<div class="ob-sum ok"><span>' + esc(p.time + ' · ' + p.how) + '</span><b>- ' + money(p.amount) + '</b></div>'; });
        }
        if (b.story.length) { h += '<details class="ob-story"><summary>' + esc(t('story')) + '</summary><ul>' + b.story.map(function (s) { return '<li><b>' + esc(s.time) + '</b> ' + esc(s.text) + '</li>'; }).join('') + '</ul></details>'; }
        h += '<div class="ob-links">' + (b.rounds.length ? link('move', 'fa-exchange-alt', 'move') : '') + link('rename', 'fa-pen', 'rename') + (b.can.later ? link('later', 'fa-user-clock', 'later') : '')
            + (b.can.till ? '<a class="ob-a" href="' + esc(O.till.replace('__ID__', b.id)) + '">' + icon('fa-cash-register') + ' ' + esc(t('in_till')) + '</a>' : '') + (b.can.cancel ? link('cancel', 'fa-ban', 'cancel', ' red') : '') + '</div>';
        h += '</div><footer class="ob-ft"><div class="ob-due"><small>' + esc(t(b.paid ? 'left' : 'to_pay')) + '</small><b>' + money(b.left) + '</b></div><div class="ob-btns">'
            + (O.edit ? '' : '<button type="button" class="ob-b" data-ob="more">' + icon('fa-plus') + ' ' + esc(t('add_items')) + '</button>') + (b.can.print ? '<button type="button" class="ob-b" data-ob="print">' + icon('fa-print') + ' ' + esc(t('print')) + '</button>' : '')
            + (b.can.pay ? '<button type="button" class="ob-b go" data-ob="pay">' + icon('fa-money-bill-alt') + ' ' + esc(t('take_money')) + '</button>' : '') + '</div></footer>';
        open(h, 'bill');
    }
    function link(act, ic, k, cls) { return '<button type="button" class="ob-a' + (cls || '') + '" data-ob="' + act + '">' + icon(ic) + ' ' + esc(t(k)) + '</button>'; }
    function find(id) { var x = null; bill.rounds.forEach(function (r) { r.lines.forEach(function (l) { if (String(l.id) === String(id)) { x = l; } }); }); return x; }

    function print(id) {
        $.ajax({ url: O.print.replace('__ID__', id), data: { check_location: true }, dataType: 'json', timeout: 30000 })
            .done(function (r) { if (r && r.success == 1 && r.receipt) { pos_print(r.receipt); } else { toastr.error((r && r.msg) || ''); } })
            .fail(function (xhr, st) { toastr.error(pi_net_reason(xhr, st)); });
    }

    /* ------------------------------------------------------------------ the money */
    function showPay() {
        pay = { key: key(), method: data.methods && data.methods.cash ? 'cash' : null };
        var go = function () {
            var m = Object.keys(data.methods);
            if (!pay.method || !data.methods[pay.method]) { pay.method = data.methods.cash ? 'cash' : m[0]; }
            open(head(t('take_money'), esc(bill.title), 'back') + '<div class="ob-body"><div class="ob-big"><small>' + esc(t(bill.paid ? 'left' : 'to_pay')) + '</small><b>' + money(bill.left) + '</b></div>'
                + '<h3>' + esc(t('how')) + '</h3><div class="ob-chips" role="group">' + m.map(function (k) { return '<button type="button" class="ob-chip" data-ob="method" data-k="' + esc(k) + '">' + esc(data.methods[k]) + '</button>'; }).join('') + '</div>'
                + '<label class="ob-f"><span>' + esc(t('received')) + '</span><input type="text" inputmode="decimal" class="ob-in ob-amt" id="ob_amount" autocomplete="off" data-focus value="' + esc(plain(bill.left)) + '"></label><div class="ob-chips" id="ob_quick"></div>'
                + '<div class="ob-res" id="ob_res" aria-live="polite" hidden></div>'
                + '<label class="ob-f" id="ob_refw" hidden><span>' + esc(t('ref')) + '</span><input type="text" class="ob-in" id="ob_ref" maxlength="100" autocomplete="off"></label>'
                + '<p class="ob-mute">' + esc(t('part_h')) + '</p><p class="ob-err" role="alert" hidden></p></div><footer class="ob-ft"><button type="button" class="ob-b go wide" data-ob="paygo" id="ob_paygo"></button></footer>', 'pay');
            payView();
            if (wide()) { $('#ob_amount').trigger('select'); }
        };
        Object.keys(data.methods).length ? go() : load(go);
    }
    function payView() {
        $box.find('[data-ob="method"]').each(function () { var on = $(this).attr('data-k') === pay.method; $(this).toggleClass('on', on).attr('aria-pressed', on); });
        var cash = pay.method === 'cash';
        var n = read($('#ob_amount').val());
        var sums = [];
        if (cash) { [500, 1000, 2000, 5000, 10000].forEach(function (s) { var v = Math.ceil(bill.left / s) * s; if (v > bill.left && sums.indexOf(v) < 0) { sums.push(v); } }); }
        $('#ob_quick').html([bill.left].concat(sums.slice(0, 4)).map(function (v, i) { return '<button type="button" class="ob-chip sm" data-ob="quick" data-v="' + v + '">' + (i ? money(v) : esc(t('exact'))) + '</button>'; }).join(''));
        $('#ob_refw').prop('hidden', cash);
        var d = Math.round((n - bill.left) * 100) / 100;
        $('#ob_res').prop('hidden', !n || !d || (d > 0 && !cash)).toggleClass('red', d < 0).html(d < 0 ? esc(t('stays_open', { left: money(-d) })) : '<span>' + esc(t('change')) + '</span><b>' + money(d) + '</b>');
        $('#ob_paygo').text(t('confirm', { amount: money(Math.min(n, bill.left)) }));
        err('');
    }
    function doPay() {
        post('pay', { method: pay.method, amount: $('#ob_amount').val(), ref: $('#ob_ref').val(), key: pay.key }, function (r) {
            count();
            if (!r.paid) { toastr.success(r.msg); showBill(bill.id); return; }
            open(head(bill.title, esc(bill.no)) + '<div class="ob-body ob-fin">' + icon('fa-check-circle') + '<b>' + esc(t('is_paid')) + ' · ' + money(r.took) + '</b>' + (r.change > 0 ? '<div class="ob-big ch"><small>' + esc(t('change')) + '</small><b>' + money(r.change) + '</b></div>' : '')
                + '</div><footer class="ob-ft"><div class="ob-btns">' + (O.mayPrint ? '<button type="button" class="ob-b" data-ob="print">' + icon('fa-print') + ' ' + esc(t('print_receipt')) + '</button>' : '') + '<button type="button" class="ob-b go" data-ob="close">' + esc(t('done')) + '</button></div></footer>', 'paid');
            if (O.autoPrint && O.mayPrint) { print(r.id); }
        }, err);
    }

    /* ------------------------------------------------------------------ off, move, name, account, cancel */
    function reasons(list) {
        return '<h3>' + esc(t('why')) + '</h3><div class="ob-chips col" role="group">' + list.map(function (r) { return '<button type="button" class="ob-chip" data-ob="why" data-k="' + r + '" aria-pressed="false">' + esc(t('r_' + r)) + '</button>'; }).join('') + '</div>'
            + '<label class="ob-f" id="ob_notew" hidden><span>' + esc(t('why_words')) + '</span><input type="text" class="ob-in" id="ob_note" maxlength="150" autocomplete="off"></label><p class="ob-err" role="alert" hidden></p>';
    }
    function step(id, max, v) {
        return '<span class="ob-step"><button type="button" data-ob="less" aria-label="-">' + icon('fa-minus') + '</button><input type="text" inputmode="decimal" class="ob-q" data-id="' + id + '" data-max="' + max + '" value="' + qty(v) + '" aria-label="' + esc(t('how_many')) + '"><button type="button" data-ob="plus" aria-label="+">' + icon('fa-plus') + '</button></span>';
    }
    function showOff(id) {
        var l = find(id);
        if (!l) { return; }
        open(head(t('take_off') + ': ' + l.n, esc(bill.title), 'back') + '<div class="ob-body">' + (l.q > 1 ? '<div class="ob-l"><span class="ob-ln"><b>' + esc(t('how_many')) + '</b></span>' + step(l.id, l.q, l.q) + '</div>' : '')
            + reasons(['mistake', 'returned', 'none_left', 'other']) + '<p class="ob-mute">' + esc(t('off_h')) + '</p></div><footer class="ob-ft"><button type="button" class="ob-b red wide" data-ob="offgo" data-id="' + l.id + '">' + esc(t('take_off')) + '</button></footer>', 'off');
    }
    function showCancel() {
        open(head(t('cancel'), esc(bill.title) + ' · ' + money(bill.total), 'back') + '<div class="ob-body"><p>' + esc(t('cancel_h')) + '</p>' + reasons(['mistake', 'returned', 'other'])
            + '</div><footer class="ob-ft"><button type="button" class="ob-b red wide" data-ob="cancelgo">' + esc(t('cancel_do')) + '</button></footer>', 'cancel');
    }
    function why() { return { reason: $box.find('[data-ob="why"].on').attr('data-k') || '', note: $('#ob_note').val() || '' }; }
    function showMove() {
        load(function () {
            var h = head(t('move_t'), esc(bill.title), 'back') + '<div class="ob-body"><p class="ob-mute">' + esc(t('move_h')) + '</p>';
            bill.rounds.forEach(function (r) { r.lines.forEach(function (l) { h += '<div class="ob-l"><span class="ob-lq">' + qty(l.q) + '</span><span class="ob-ln">' + esc(l.n) + '<small>' + money(l.t) + '</small></span>' + step(l.id, l.q, 0) + '</div>'; }); });
            h += '<button type="button" class="ob-a" data-ob="all">' + icon('fa-check-double') + ' ' + esc(t('all')) + '</button><h3>' + esc(t('move_to')) + '</h3>'
                + '<label class="ob-f"><span>' + esc(t('move_new')) + '</span><input type="text" class="ob-in" id="ob_mname" maxlength="80" autocomplete="off" placeholder="' + esc(t('name_ph')) + '"></label>'
                + rows(data.bills.filter(function (b) { return b.id !== bill.id; }), 'mto') + '<p class="ob-err" role="alert" hidden></p></div><footer class="ob-ft"><button type="button" class="ob-b go wide" data-ob="movego">' + esc(t('move_do')) + '</button></footer>';
            open(h, 'move');
        });
    }
    function showName() {
        load(function () {
            open(head(t('rename'), subline(bill), 'back') + '<div class="ob-body">' + (bill.customer ? '<p class="ob-own">' + icon('fa-user') + ' ' + esc(bill.customer) + '</p>'
                : '<label class="ob-f"><span>' + esc(t('name')) + '</span><input type="text" class="ob-in" id="ob_name" maxlength="80" autocomplete="off" data-focus value="' + esc(bill.name) + '" placeholder="' + esc(t('name_ph')) + '"></label>')
                + tableSelect('ob_table', bill.table_id, data.tables) + '<p class="ob-err" role="alert" hidden></p></div><footer class="ob-ft"><button type="button" class="ob-b go wide" data-ob="namego">' + esc(t('save')) + '</button></footer>', 'name');
        });
    }
    function showLater() {
        open(head(t('later_t'), esc(bill.title), 'back') + '<div class="ob-body"><p>' + esc(t('later_h', { left: money(bill.left) })) + '</p>' + (bill.customer ? '<p class="ob-own">' + icon('fa-user') + ' ' + esc(bill.customer + (bill.phone ? ' · ' + bill.phone : '')) + '</p>'
            : '<label class="ob-f"><span>' + esc(t('name')) + '</span><input type="text" class="ob-in" id="ob_name" maxlength="150" autocomplete="off" data-focus value="' + esc(bill.name) + '"></label><label class="ob-f"><span>' + esc(t('phone')) + '</span><input type="tel" class="ob-in" id="ob_phone" maxlength="25" autocomplete="off"></label>')
            + '<p class="ob-err" role="alert" hidden></p></div><footer class="ob-ft"><button type="button" class="ob-b go wide" data-ob="latergo">' + esc(t('later_do')) + '</button></footer>', 'later');
    }
    function doLater(sure) {
        post('later', { name: $('#ob_name').val() || '', phone: $('#ob_phone').val() || '', sure: sure ? 1 : 0 }, function (r) {
            if (r.ask) {
                err(r.ask);
                $box.find('[data-ob="latergo"]').attr('data-sure', 1).text(t('yes_that'));
                return;
            }
            toastr.success(r.msg);
            count();
            close();
        }, err);
    }
    function after(r) {
        toastr.success(r.msg);
        count();
        if (r.closed) { showList(); } else { showBill(bill.id); }
    }

    /* ------------------------------------------------------------------ "Add items": the next order goes to this bill */
    function aim(b) {
        target = b;
        $('body').toggleClass('ob-aiming', !!b); // paying or saving apart is hidden: this cart belongs to a bill
        $('#ob_target').remove();
        $('.ob-put-t').text(b ? t('add_to', { bill: b.title }) : t('put_btn'));
        $('.ob-put-s').text(b ? t('add_to', { bill: b.title }) : t('put_short'));
        if (b) {
            var $t = $('<div id="ob_target" class="no-print"><span>' + icon('fa-receipt') + ' ' + esc(t('adding')) + ' <b>' + esc(b.title) + '</b></span><button type="button" data-ob-stop>' + esc(t('stop_adding')) + '</button></div>');
            var $ph = $('#pi_ph .pi-ph-head');
            if (document.documentElement.classList.contains('pi-ph-on') && $ph.length) { $t.appendTo($ph); } else { $t.prependTo('.pi-pos-cart-pane'); }
        }
        $(document).trigger('pi:open-bills-target', [b]);
    }

    /* ------------------------------------------------------------------ taps */
    $(document).on('click', '.ob [data-ob]', function (e) {
        e.preventDefault();
        var $b = $(this);
        var a = $b.attr('data-ob');
        var id = $b.attr('data-id');
        if (busy && a !== 'close') { return; }
        switch (a) {
            case 'close': close(); break;
            case 'list': showList(); break;
            case 'again': again(); break;
            case 'back': showBill(bill.id); break;
            case 'bill': showBill(id); break;
            case 'add': send(id); break;
            case 'new': newBill(); break;
            case 'more': aim({ id: bill.id, title: bill.title }); close(); if (wide()) { $('#search_product').trigger('focus'); } break;
            case 'print': print(bill.id); break;
            case 'pay': showPay(); break;
            case 'method': pay.method = $b.attr('data-k'); if (pay.method !== 'cash' && read($('#ob_amount').val()) > bill.left) { $('#ob_amount').val(plain(bill.left)); } payView(); break;
            case 'quick': $('#ob_amount').val(plain(parseFloat($b.attr('data-v')))); payView(); break;
            case 'paygo': doPay(); break;
            case 'off': showOff(id); break;
            case 'why': $box.find('[data-ob="why"]').removeClass('on').attr('aria-pressed', false); $b.addClass('on').attr('aria-pressed', true); $('#ob_notew').prop('hidden', $b.attr('data-k') !== 'other'); err(''); break;
            case 'offgo': post('off', $.extend({ line: id, q: $box.find('.ob-q').val() || '' }, why()), after, err); break;
            case 'cancel': showCancel(); break;
            case 'cancelgo': post('cancel', why(), after, err); break;
            case 'less': case 'plus':
                var $q = $b.siblings('.ob-q');
                var min = view === 'move' ? 0 : 1;
                $q.val(qty(Math.min(parseFloat($q.attr('data-max')), Math.max(min, (parseFloat(String($q.val()).replace(',', '.')) || 0) + (a === 'plus' ? 1 : -1)))));
                break;
            case 'move': showMove(); break;
            case 'all': $box.find('.ob-q').each(function () { this.value = qty($(this).attr('data-max')); }); break;
            case 'mto': $box.find('[data-ob="mto"]').removeClass('on'); $b.addClass('on'); $('#ob_mname').val(''); err(''); break;
            case 'movego':
                var lines = {};
                $box.find('.ob-q').each(function () { if (parseFloat(String(this.value).replace(',', '.')) > 0) { lines[$(this).attr('data-id')] = this.value; } });
                post('move', { lines: lines, to: $box.find('[data-ob="mto"].on').attr('data-id') || '', name: $('#ob_mname').val() }, after, err);
                break;
            case 'rename': showName(); break;
            case 'namego': var s = { table: $('#ob_table').val() || '' }; if ($('#ob_name').length) { s.name = $('#ob_name').val(); } if (!$('#ob_table').length) { delete s.table; } post('name', s, after, err); break;
            case 'later': showLater(); break;
            case 'latergo': doLater($b.attr('data-sure')); break;
        }
    });
    function newBill() {
        var $n = $('#ob_name');
        var name = $n.length ? $.trim($n.val()) : undefined;
        var table = $('#ob_table').length ? $('#ob_table').val() : undefined;
        if ($n.length && !name && !table) { err(t('e_name')); $n.trigger('focus'); return; }
        // two bills for the same customer is how a round gets forgotten
        var same = name && data.bills.filter(function (b) { return b.title.toLowerCase() === name.toLowerCase(); })[0];
        if (same) { err(t('e_same', { bill: same.title })); $box.find('.ob-row').removeClass('on').filter('[data-id="' + same.id + '"]').addClass('on').each(function () { this.scrollIntoView({ block: 'nearest' }); }); return; }
        send(null, name, table);
    }
    $(document).on('input', '.ob #ob_amount', payView);
    $(document).on('input', '.ob #ob_mname', function () { if (this.value) { $box.find('[data-ob="mto"]').removeClass('on'); } });
    $(document).on('input', '.ob #ob_q', function () {
        var q = $.trim(this.value).toLowerCase();
        var n = 0;
        $box.find('.ob-row').each(function () { var ok = $(this).attr('data-s').indexOf(q) >= 0; $(this).toggle(ok); n += ok ? 1 : 0; });
        $box.find('.ob-nf').prop('hidden', n > 0);
    });
    $(document).on('keydown', '.ob', function (e) {
        e.stopPropagation(); // the till's shortcuts sleep while the window is open
        if (e.key === 'Escape') { close(); return; }
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.id !== 'ob_q') {
            e.preventDefault();
            $box.find(view === 'put' ? '[data-ob="new"]' : '.ob-ft .ob-b.wide').first().trigger('click');
        }
        if (e.key === 'Tab') {
            var $f = $box.find('button:visible, input:visible, select:visible, a:visible, summary:visible');
            var i = $f.index(document.activeElement);
            if ((e.shiftKey && i <= 0) || (!e.shiftKey && i === $f.length - 1)) { e.preventDefault(); $f.eq(e.shiftKey ? $f.length - 1 : 0).trigger('focus'); }
        }
    });
    $(document).on('mousedown', '.ob', function (e) { if (e.target === this) { close(); } });
    $(document).on('click', '.ob-put', function () { put(); });
    $(document).on('click', '.ob-list', function () { showList(); });
    $(document).on('click', '[data-ob-stop]', function () { aim(null); });
    // a draft or an open bill on the full till page: saved, and still to be paid
    $(document).on('click', '.ob-keep', function () { send(null); });

    // a cancelled cart is not going to anybody's bill any more; a round that is on one neither
    $(document).on('pi:sale-recorded', function (e, r) {
        aim(null);
        if (r && r.open_bill && fresh && known !== null && !r.duplicate_submission) { badge(known + 1); }
        fresh = false;
        count();
        if (!r || !r.open_bill) { return; }
        var o = r.open_bill;
        clearTimeout(undoTimer);
        $('#ob_bar').remove();
        var $b = $('<div id="ob_bar" class="no-print" role="status"><span></span><button type="button">' + esc(t('undo')) + '</button><button type="button" class="x" aria-label="' + esc(t('close')) + '">' + icon('fa-times') + '</button></div>');
        $b.find('span').text(t('on_bill', { bill: o.title, total: money(o.total) }));
        $b.find('button').first().on('click', function () { bill = { id: o.id }; $b.remove(); post('undo', { event: o.event }, function (x) { toastr.success(x.msg); count(); }); });
        $b.find('.x').on('click', function () { $b.remove(); });
        $b.appendTo('body');
        undoTimer = setTimeout(function () { $b.fadeOut(200, function () { $b.remove(); }); }, 12000);
    });

    window.piOpenBills = { put: put, list: showList, count: count, target: function () { return target; } };
    $(function () {
        $('.ob-put-t').text(t('put_btn'));
        setTimeout(count, 400);
        setInterval(count, 60000);
        $(document).on('change', '#select_location_id', function () { aim(null); setTimeout(count, 50); });
        if (/[?&]open_bill=(\d+)/.test(location.search)) { showBill(RegExp.$1); }
    });
})(jQuery);
