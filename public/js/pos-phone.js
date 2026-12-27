/* PosInnova: the till laid out for phones (design "Phone till: design flow", 2026-12-01).
 *
 * A layer over the ordinary till (sale_pos/partials/phone_till.blade.php), shown on narrow
 * screens unless the seller chose "Computer view". It sells NOTHING by itself: the cart it shows
 * is the till's own cart (#pos_table rows), its buttons press the till's own buttons, and paying
 * fills the till's first payment row and submits the till's form, so prices, units, lots, stock
 * checks, the "never hang" sending (pos_send_sale / pi_sale_check) and the receipt are the
 * ordinary till's. It follows the sale through the events pos.js triggers:
 * pi:sale-sending, pi:sale-checking, pi:sale-recorded, pi:sale-failed.
 */
(function ($) {
    'use strict';
    if (!document.getElementById('pi_ph')) { return; }

    var L = window.PI_PH_L || {};
    var C = window.PI_PH_C || {};
    var $ph = $('#pi_ph');
    var on = false;
    var moved = [];
    var screen = 'sell';
    var method = null;
    var prevQty = null;
    var lastAdd = null;
    var saleInfo = null;
    var sendKind = 'final';
    var lastReceipt = null;
    var lastWa = null;
    var moreItems = [];
    var scan = null;
    var toastTimer = null;
    var renderTimer = null;
    var custTimer = null;
    var origPlaceholder = null;
    // the sell screen shows the cart, or (opened on purpose) the products
    var view = 'cart';
    var flashV = null;

    function t(k, rep) {
        var s = L[k] || k;
        if (rep) { Object.keys(rep).forEach(function (r) { s = s.split(':' + r).join(rep[r]); }); }
        return s;
    }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(n) { return typeof __currency_trans_from_en === 'function' ? __currency_trans_from_en(n, true) : String(n); }
    function num(v) { var n = parseFloat(String(v == null ? '' : v).replace(/[^0-9.\-]/g, '')); return isNaN(n) ? 0 : n; }
    function readNum($el) { return typeof __read_number === 'function' && $el.length ? (__read_number($el) || 0) : num($el.val()); }
    function totalNow() { return readNum($('input#final_total_input').first()); }
    function rows() { return $('#pos_table tbody tr.product_row'); }
    function form() { return $('form#add_pos_sell_form, form#edit_pos_sell_form').first(); }
    function rowByIdx(i) { return rows().filter('[data-row_index="' + i + '"]').first(); }
    function rowName(tr) {
        var n = $(tr).attr('data-pi-name');
        return n ? n : $.trim($(tr).find('td').first().text()).split('\n')[0];
    }
    function isWalkin() { return typeof getWalkInCustomerId === 'function' && String($('#customer_id').val()) === String(getWalkInCustomerId()); }
    function vibrate(ms) {
        // only after the seller has really touched the page (browsers refuse otherwise)
        try { if (navigator.vibrate && (!navigator.userActivation || navigator.userActivation.hasBeenActive)) { navigator.vibrate(ms); } } catch (e) {}
    }

    /* ----------------------------------------------------------------- on / off */
    function wanted() {
        var narrow = window.innerWidth < 768;
        try { return narrow && localStorage.getItem('pi_ph_off') !== '1'; } catch (e) { return narrow; }
    }
    function syncMode() {
        document.documentElement.classList.toggle('pi-ph-narrow', window.innerWidth < 768);
        if (wanted()) { enable(); } else { disable(); }
    }
    function moveIn(el, target) {
        if (!el || !target || target.contains(el)) { return; }
        var mark = document.createComment('pi-ph');
        el.parentNode.insertBefore(mark, el);
        moved.push({ el: el, mark: mark });
        target.appendChild(el);
    }
    function enable() {
        document.documentElement.classList.add('pi-ph-on');
        if (on) { return; }
        on = true;
        var s = document.getElementById('search_product');
        moveIn(s, document.getElementById('pi_ph_search_slot'));
        moveIn(document.getElementById('product_list_body'), document.getElementById('pi_ph_grid'));
        if (s) { origPlaceholder = s.getAttribute('placeholder'); s.setAttribute('placeholder', t('search_ph')); s.setAttribute('enterkeyhint', 'search'); }
        // any phone with a camera: the browser's own barcode reader, or ZXing where there is none (iPhone)
        $('#pi_ph_scan_btn').prop('hidden', !(navigator.mediaDevices && navigator.mediaDevices.getUserMedia));
        buildHeader();
        buildCats();
        prevQty = null;
        $ph.toggleClass('pi-ph-readonly', !!C.onlyPayment).toggleClass('pi-ph-editing', !!C.editing);
        show('sell');
        render();
        if (C.onlyPayment && rows().length) { show('pay'); }
    }
    function disable() {
        document.documentElement.classList.remove('pi-ph-on', 'pi-ph-focus');
        if (!on) { return; }
        on = false;
        closeSheet();
        moved.forEach(function (m) { if (m.mark.parentNode) { m.mark.parentNode.insertBefore(m.el, m.mark); m.mark.parentNode.removeChild(m.mark); } });
        moved = [];
        var s = document.getElementById('search_product');
        if (s && origPlaceholder !== null) { s.setAttribute('placeholder', origPlaceholder); }
    }

    /* ----------------------------------------------------------------- header */
    function buildHeader() {
        var $sel = $('#select_location_id');
        var $mine = $('#pi_ph_loc');
        if ($sel.length && $sel.find('option').length > 1) {
            $mine.empty();
            $sel.find('option').each(function () { $mine.append($('<option>', { value: this.value, text: $(this).text() })); });
            $mine.val($sel.val()).prop('hidden', false);
            $ph.find('.pi-ph-loc-chev').prop('hidden', false);
            $('#pi_ph_loc_name').text($sel.find('option:selected').text());
        } else {
            $mine.prop('hidden', true);
            $('#pi_ph_loc_name').text($.trim($('.pi-location-label').next().text()) || $.trim($sel.find('option:selected').text()));
        }
        net();
        info();
    }
    function net() {
        var online = navigator.onLine !== false;
        $('#pi_ph_net').toggleClass('off', !online);
        $('#pi_ph_net_t').text(online ? t('online') : t('offline'));
    }
    function info() {
        var $box = $('#pi_ph_info').empty();
        if (C.editing) { $box.append($('<span class="pi-ph-info warn"></span>').text(C.editing)); }
        var $shift = $('#pos_shift_badge');
        if ($shift.length) {
            $box.append($('<button type="button" class="pi-ph-info" data-ph="shift"></button>').text($.trim($shift.text()).replace(/\s+/g, ' ')));
        }
        var $drafts = $('#pos_draft_indicator');
        if ($drafts.length && !$drafts.hasClass('hide')) {
            $box.append($('<button type="button" class="pi-ph-info warn" data-ph="drafts"></button>').text($.trim($drafts.text()).replace(/\s+/g, ' ')));
        }
        // open bills (public/js/open-bills.js): the bar has the button while the cart is empty
        if (window.PI_OB && billsOpen) {
            $box.append($('<button type="button" class="pi-ph-info pi-ph-obchip ob-list"></button>').text(window.PI_OB.l.title + ' ' + billsOpen));
        }
    }
    var billsOpen = 0;
    $(document).on('pi:open-bills', function (e, n) { billsOpen = n; if (on) { info(); } });
    function buildCats() {
        var $box = $('#pi_ph_cats').empty();
        var $src = $('.main-category-div[data-value]');
        if ($src.length < 2) { return; }
        $src.each(function () {
            var v = String($(this).attr('data-value'));
            var label = v === 'all' ? t('all') : ($(this).attr('data-name') || $.trim($(this).text()));
            $box.append($('<button type="button"></button>').attr('data-ph-cat', v).toggleClass('on', v === 'all').text(label));
        });
    }

    /* ----------------------------------------------------------------- the cart, drawn from the till's rows */
    function schedule() {
        clearTimeout(renderTimer);
        renderTimer = setTimeout(render, 30);
    }
    function render() {
        if (!on) { return; }
        var $rows = rows();
        var n = $rows.length;
        $ph.toggleClass('pi-ph-is-empty', n === 0);
        $ph.find('.pi-ph-count').text(n === 1 ? t('item') : t('items', { n: n }));
        $ph.find('.pi-ph-total').text(money(totalNow()));

        var qty = {};
        var names = {};
        $rows.each(function () {
            var v = String($(this).find('input.row_variation_id').val());
            qty[v] = (qty[v] || 0) + readNum($(this).find('input.pos_quantity'));
            names[v] = rowName(this);
        });
        settleWant(qty);
        badges(qty);
        if (screen === 'sell') { drawCustomer(); }
        if (prevQty && screen === 'sell') {
            var grown = Object.keys(qty).filter(function (v) { return qty[v] > (prevQty[v] || 0); });
            if (grown.length === 1) {
                lastAdd = { v: grown[0], before: prevQty[grown[0]] || 0 };
                flashV = grown[0];
                toast(t('added', { name: names[grown[0]] }));
                vibrate(30);
            }
        }
        prevQty = qty;

        if (screen === 'sell' && view === 'cart') { renderLines(); }
        if (screen === 'pay') { buildReceipt(); $('#pi_ph_confirm').text(t('confirm', { total: money(totalNow()) })); updateCash(); }
        if (n === 0 && screen === 'pay') { show('sell'); }
    }
    /* A tap on a tile shows at once: the tile's count goes up before the till has done its work
       (for a new product, before the server has answered). `want` holds what the seller asked for;
       the real count takes over as soon as the till has it, and a refused or failed add drops it. */
    var want = {};
    var inflight = {};
    var wantTimer = {};
    function cartQty(v) {
        var q = 0;
        rows().each(function () { if (String($(this).find('input.row_variation_id').val()) === v) { q += readNum($(this).find('input.pos_quantity')); } });
        return q;
    }
    function dropWant(v) {
        delete want[v];
        clearTimeout(wantTimer[v]);
        badges(prevQty || {});
    }
    function tileTap(e) {
        if (!on || screen !== 'sell') { return; }
        var box = e.target && e.target.closest ? e.target.closest('.product_box') : null;
        if (!box || !document.getElementById('product_list_body').contains(box)) { return; }
        // the till's own handler (on the document) is not reached: the tap is passed on just below
        e.stopPropagation();
        e.preventDefault();
        if ($('input#location_id').val() == '') { toastr.warning(LANG.select_location); return; }
        var raw = $(box).data('variation_id');
        var v = String(raw);
        var have = cartQty(v);
        if (!have) { inflight[v] = (inflight[v] || 0) + 1; }
        want[v] = Math.max(want[v] || 0, have) + 1;
        clearTimeout(wantTimer[v]);
        wantTimer[v] = setTimeout(function () { inflight[v] = 0; dropWant(v); }, 20000);
        badges(prevQty || {});
        box.classList.remove('pi-ph-tap');
        void box.offsetWidth;
        box.classList.add('pi-ph-tap');
        vibrate(15);
        // let the screen show the tap first, then do the till's work
        requestAnimationFrame(function () { setTimeout(function () { pos_product_row(raw); }, 0); });
    }
    function settleWant(qty) {
        Object.keys(want).forEach(function (v) {
            if ((qty[v] || 0) >= want[v]) { delete want[v]; clearTimeout(wantTimer[v]); }
        });
    }
    // selected products first: put in order when a list is drawn (a search, a category, back from
    // the cart), never under the seller's finger while he is tapping
    function sortTiles() {
        $('#product_list_body').children('.product_list').each(function () {
            this.classList.toggle('pi-ph-first', !!this.querySelector('.product_box.pi-ph-in'));
        });
    }
    function badges(qty) {
        $('#product_list_body .product_box').each(function () {
            var v = String($(this).data('variation_id'));
            var q = Math.max(qty[v] || 0, want[v] || 0);
            var $b = $(this).children('.pi-ph-badge');
            $(this).toggleClass('pi-ph-in', q > 0);
            if (q > 0) {
                if (!$b.length) { $b = $('<span class="pi-ph-badge" aria-hidden="true"></span>').appendTo(this); }
                $b.text(q % 1 ? q.toFixed(2) : q);
            } else { $b.remove(); }
        });
    }
    function toast(text, warn) {
        $('#pi_ph_toast_t').text(text);
        // a warning (not enough stock): red, no tick, nothing to undo
        $('#pi_ph_toast').toggleClass('pi-ph-toast-warn', !!warn).prop('hidden', false);
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { $('#pi_ph_toast').prop('hidden', true); }, 5000);
    }
    function undo() {
        $('#pi_ph_toast').prop('hidden', true);
        if (!lastAdd) { return; }
        var $tr = rows().filter(function () { return String($(this).find('input.row_variation_id').val()) === lastAdd.v; }).last();
        if (!$tr.length) { return; }
        if (lastAdd.before <= 0 || readNum($tr.find('input.pos_quantity')) <= 1) { $tr.find('.pos_remove_row').trigger('click'); } else { $tr.find('.quantity-down').trigger('click'); }
        prevQty = null;
        lastAdd = null;
    }

    function renderLines() {
        drawCustomer();
        var out = [];
        rows().each(function () {
            var h = '';
            var $tr = $(this);
            var idx = $tr.attr('data-row_index');
            var name = rowName(this);
            var q = readNum($tr.find('input.pos_quantity'));
            var price = readNum($tr.find('input.pos_unit_price_inc_tax'));
            var lineTotal = readNum($tr.find('input.pos_line_total')) || price * q;
            var stock = $.trim($tr.find('.row_in_stock_wrap').text()).replace(/\s+/g, ' ');
            var vid = String($tr.find('input.row_variation_id').val());
            h += '<div class="pi-ph-line' + (flashV === vid ? ' pi-ph-flash' : '') + '" data-row="' + esc(idx) + '"><div class="pi-ph-line-h"><div><b>' + esc(name) + '</b>' + (stock && stock !== '--' ? '<small>' + esc(stock) + '</small>' : '') + '</div>'
                + '<button type="button" class="pi-ph-del" data-ph-line="del" aria-label="' + esc(t('remove', { name: name })) + '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg></button></div>';

            // the unit the line is sold in, and one button to change it (the list opens in a sheet:
            // a product offered in many units used to fill the whole screen with buttons)
            var units = unitsOf($tr, price);
            if (units.length > 1) {
                var cur = units.filter(function (u) { return u.on; })[0] || units[0];
                h += '<button type="button" class="pi-ph-unitbtn" data-ph-line="units" aria-label="' + esc(t('unit_change') + ': ' + cur.name) + '">'
                    + '<span><small>' + esc(t('unit_title')) + '</small><b>' + esc(cur.name) + '</b></span><em>' + esc(t('change')) + '</em></button>';
            }

            var $lot = $tr.find('select.lot_number');
            if ($lot.length && $lot.find('option').length > 1 && !$lot.prop('disabled')) {
                h += '<label class="pi-ph-lot">' + esc(t('lot')) + '<select data-ph-line="lot">';
                $lot.find('option').each(function () { h += '<option value="' + esc(this.value) + '"' + ($(this).is(':selected') ? ' selected' : '') + '>' + esc($(this).text()) + '</option>'; });
                h += '</select></label>';
            }

            h += '<div class="pi-ph-qtyrow"><div class="pi-ph-stepper">'
                + '<button type="button" class="dec" data-ph-line="dec" aria-label="' + esc(t('one_less')) + '">−</button>'
                + '<span>' + esc(q % 1 ? q.toFixed(2) : q) + '</span>'
                + '<button type="button" class="inc" data-ph-line="inc" aria-label="' + esc(t('one_more')) + '">+</button></div>'
                + '<div class="pi-ph-linetot"><small>' + esc(t('each', { price: money(price) })) + '</small><b>' + esc(money(lineTotal)) + '</b></div></div>';
            var warn = lineProblems($tr);
            if (warn.length) {
                h += '<div class="pi-ph-lineerr" role="alert">' + warn.map(esc).join('<br>') + '</div>';
            }
            if ($('#row_edit_product_price_modal_' + idx).length) {
                h += '<button type="button" class="pi-ph-linemore" data-ph-line="more">' + esc(t('line_more')) + '</button>';
            }
            h += '</div>';
            out.push(h);
        });
        // the newest line on top: the seller sees what he just added without scrolling
        $('#pi_ph_lines').html(out.reverse().join(''));
        if (flashV) { flashV = null; var m = document.getElementById('pi_ph_main'); if (m) { m.scrollTop = 0; } }
    }
    function setView(v) {
        view = v === 'browse' ? 'browse' : 'cart';
        $ph.toggleClass('pi-ph-browse-on', view === 'browse');
        $('#pi_ph_clearq').prop('hidden', true);
        if (view === 'cart') { renderLines(); } else { sortTiles(); }
    }

    /* what is being charged, on the payment screen, to check before confirming: the customer,
       each line (quantity, unit, price, amount), what changes the total, the total */
    function buildReceipt() {
        var line = function (label, amount, cls) {
            return '<div class="pi-ph-rc-row' + (cls ? ' ' + cls : '') + '"><span>' + esc(label) + '</span><b>' + esc(amount) + '</b></div>';
        };
        var h = '<div class="pi-ph-rc-h">' + esc(t('check_sale')) + '</div>'
            + '<div class="pi-ph-rc-cust">' + esc(t('customer')) + ': <b>' + esc(isWalkin() ? t('walk_in') : customerName()) + '</b></div>';
        var sub = 0;
        rows().each(function () {
            var $tr = $(this);
            var q = readNum($tr.find('input.pos_quantity'));
            var price = readNum($tr.find('input.pos_unit_price_inc_tax'));
            var lt = readNum($tr.find('input.pos_line_total')) || price * q;
            sub += lt;
            var $u = $tr.find('select.sub_unit option:selected');
            var unit = $u.length ? $.trim($u.attr('data-unit_name') || $u.text()) : '';
            h += '<div class="pi-ph-rc-line"><span class="pi-ph-rc-name">' + esc(rowName(this)) + '</span>'
                + '<div class="pi-ph-rc-row"><span>' + esc((q % 1 ? q.toFixed(2) : q) + (unit ? ' ' + unit : '') + ' × ' + money(price)) + '</span><b>' + esc(money(lt)) + '</b></div></div>';
        });
        var extra = '';
        var dType = $('#discount_type').val();
        var dAmt = readNum($('#discount_amount'));
        var disc = dAmt && typeof __calculate_amount === 'function' ? __calculate_amount(dType, dAmt, sub) : 0;
        if (disc > 0) { extra += line(t('discount'), '− ' + money(disc)); }
        var tax = num($('span#order_tax').first().text());
        if ($('#tax_rate_id').val() && tax > 0) { extra += line(t('tax'), money(tax)); }
        var ship = readNum($('input#shipping_charges'));
        if (ship > 0) { extra += line(t('shipping'), money(ship)); }
        var ro = num($('input#round_off_amount').val());
        if (ro) { extra += line(t('round_off'), money(ro)); }
        if (extra) { h += line(t('subtotal'), money(sub), 'pi-ph-rc-sub') + extra; }
        h += line(t('total'), money(totalNow()), 'pi-ph-rc-total');
        $('#pi_ph_receipt').html(h);
    }
    // the units a line can be sold in, each with its price, as the till's own select offers them
    function unitsOf($tr, price) {
        var $sel = $tr.find('select.sub_unit');
        if (!$sel.length) { return []; }
        var curMult = num($tr.find('input.base_unit_multiplier').val()) || 1;
        var list = [];
        $sel.find('option').each(function () {
            var $o = $(this);
            var custom = num($o.attr('data-custom_price_inc_tax'));
            list.push({
                v: String($o.val()),
                name: $.trim($o.attr('data-unit_name') || $o.text()),
                price: custom > 0 ? custom : price / curMult * (num($o.attr('data-multiplier')) || 1),
                on: $o.is(':selected')
            });
        });
        return list;
    }
    function openUnits(idx) {
        var $tr = rowByIdx(idx);
        if (!$tr.length) { return; }
        var units = unitsOf($tr, readNum($tr.find('input.pos_unit_price_inc_tax')));
        $('#pi_ph_units_for').text(rowName($tr[0]));
        $('#pi_ph_ulist').attr('data-row', idx).html(units.map(function (u) {
            return '<button type="button" data-ph-unit="' + esc(u.v) + '" aria-pressed="' + u.on + '"' + (u.on ? ' class="on"' : '') + '>'
                + '<span><b>' + esc(u.name) + '</b></span><b class="pi-ph-uprice">' + esc(money(u.price)) + '</b></button>';
        }).join(''));
        openSheet('pi_ph_units');
    }
    // the customer's balance on the cart: what he owes (the till's own "Customer due", asked from the
    // server when he is chosen) and what he paid in advance
    function customerBalance() {
        if (isWalkin()) { return []; }
        var out = [];
        var $due = $('.contact_due_text').first();
        var due = $.trim($due.find('span').text());
        if (due && !$due.hasClass('hide')) {
            // short, so the amount is never cut off on a narrow phone: "Owes FCFA 5,000"
            out.push({ text: num(due) > 0 ? t('owes', { amount: due }) : $.trim($due.find('strong').text()).replace(/:$/, '') + ': ' + due, warn: num(due) > 0 });
        }
        var adv = num($('#advance_balance').val());
        if (adv > 0) { out.push({ text: t('advance', { amount: money(adv) }), warn: false }); }
        return out;
    }

    // the customer, on the products screen and on the cart
    function drawCustomer() {
        var name = isWalkin() ? t('walk_in') : customerName();
        var bal = customerBalance();
        var warn = bal.some(function (b) { return b.warn; });
        var txt = bal.map(function (b) { return b.text; }).join(' · ');
        $('#pi_ph_cust_name, #pi_ph_cbar_name').text(name);
        $('#pi_ph_cust_bal, #pi_ph_cbar_bal').prop('hidden', !bal.length).toggleClass('warn', warn).text(txt);
        $('#pi_ph_custbar').attr('aria-label', t('customer') + ': ' + name + (txt ? ' (' + txt + ')' : '') + ' · ' + t('change'));
    }

    // the till's own messages on a cart line ("Only 3 available", minimum price...), which the
    // computer cart shows next to the field and a phone would otherwise never see
    function lineProblems($tr) {
        var out = [];
        $tr.find('label.error, span.error').each(function () {
            var txt = $.trim($(this).text());
            if (txt && this.style.display !== 'none' && out.indexOf(txt) < 0) { out.push(txt); }
        });
        return out;
    }
    function customerName() {
        var $c = $('#customer_id');
        try { var d = $c.select2('data'); if (d && d[0] && d[0].text) { return d[0].text; } } catch (e) {}
        return $.trim($c.find('option:selected').text());
    }

    /* ----------------------------------------------------------------- screens */
    function show(name) {
        closeSheet();
        screen = name;
        // the activity bubble only on the products: cart, payment and "Sale recorded" are the seller's alone
        document.documentElement.classList.toggle('pi-ph-focus', name !== 'sell');
        $ph.find('.pi-ph-screen').prop('hidden', true);
        $('#pi_ph_toast').prop('hidden', true);
        // the cart is no longer a screen of its own: it is the sell screen's own view
        if (name === 'cart') { name = screen = 'sell'; view = 'cart'; document.documentElement.classList.remove('pi-ph-focus'); }
        if (name === 'pay') { buildReceipt(); preparePay(); $('#pi_ph_pay').prop('hidden', false); var b = $('#pi_ph_pay .pi-ph-body')[0]; if (b) { b.scrollTop = 0; } }
        if (name === 'sending') { $('#pi_ph_sending_p').prop('hidden', true); $('#pi_ph_sending').prop('hidden', false); }
        if (name === 'notsent') { $('#pi_ph_retry').text(t('try_again', { total: money(totalNow()) })); $('#pi_ph_notsent').prop('hidden', false); }
        if (name === 'done') { $('#pi_ph_done').prop('hidden', false); }
        if (name === 'sell') { prevQty = null; setView(view); render(); }
    }

    /* ----------------------------------------------------------------- pay */
    function methodsAvailable() {
        var list = [];
        $('#payment_rows_div select.payment_types_dropdown').first().find('option').each(function () {
            if (this.value && this.value !== 'advance') { list.push({ v: this.value, label: $.trim($(this).text()) }); }
        });
        if ($('.pos-express-finalize[data-pay_method="credit_sale"]').length) { list.push({ v: 'credit_sale', label: t('credit_sale') }); }
        return list;
    }
    function preparePay() {
        var list = methodsAvailable();
        if (!method || !list.some(function (m) { return m.v === method; })) {
            method = list.some(function (m) { return m.v === 'cash'; }) ? 'cash' : (list[0] ? list[0].v : 'cash');
        }
        // the main ways to pay as big buttons; the rest (cheque, bank transfer, unnamed custom
        // methods...) in one "Other way to pay" list, so the screen stays short
        var main = list.filter(isMainMethod);
        var rest = list.filter(function (m) { return !isMainMethod(m); });
        var h = main.map(function (m) {
            return '<button type="button" data-ph-method="' + esc(m.v) + '" aria-pressed="' + (m.v === method) + '"' + (m.v === method ? ' class="on"' : '') + '>' + esc(m.label) + '</button>';
        }).join('');
        $('#pi_ph_methods').html(h);
        $('#pi_ph_methods').next('.pi-ph-otherpay').remove();
        if (rest.length) {
            var inRest = rest.some(function (m) { return m.v === method; });
            var sel = '<label class="pi-ph-otherpay">' + esc(t('other_way')) + '<select data-ph-othermethod' + (inRest ? ' class="on"' : '') + '><option value="">—</option>'
                + rest.map(function (m) { return '<option value="' + esc(m.v) + '"' + (m.v === method ? ' selected' : '') + '>' + esc(m.label) + '</option>'; }).join('')
                + '</select></label>';
            $('#pi_ph_methods').after(sel);
        }
        var needName = !!C.nameRequired && isWalkin();
        $('#pi_ph_name_wrap').prop('hidden', !needName);
        if (needName) { $('#pi_ph_name').val($('#walk_in_customer_name').val() || ''); }
        $('#pi_ph_tick_wrap').prop('hidden', !tickNeeded()).removeClass('bad');
        $('#pi_ph_tick').prop('checked', false);
        $('#pi_ph_err').prop('hidden', true);
        $('#pi_ph_name').removeClass('bad');
        $('#pi_ph_confirm').text(t('confirm', { total: money(totalNow()) }));
        methodView();
    }
    function isMainMethod(m) {
        if (m.v === 'cash' || m.v === 'card' || m.v === 'credit_sale') { return true; }
        // a custom method the business has named ("MTN MoMo", "Orange Money"...), not one still called "Custom Payment 3"
        return /^custom_pay_/.test(m.v) && !/custom|personnalis/i.test(m.label);
    }
    function tickNeeded() { return !!(window.PosConfirm && typeof PosConfirm.enabled === 'function' && PosConfirm.enabled('sale')); }
    function methodLabel(v) {
        var m = methodsAvailable().filter(function (x) { return x.v === v; })[0];
        return m ? m.label : v;
    }
    function methodView() {
        var total = money(totalNow());
        $('#pi_ph_cash').prop('hidden', method !== 'cash');
        $('#pi_ph_other').prop('hidden', method === 'cash' || method === 'credit_sale');
        $('#pi_ph_other_t').text(t('other_note', { total: total, method: methodLabel(method) }));
        $('#pi_ph_credit').prop('hidden', method !== 'credit_sale').text(t('credit_note', { total: total }));
        if (method === 'cash') {
            var tot = totalNow();
            var steps = [500, 1000, 2000, 5000, 10000, 20000, 50000];
            var q = [{ label: t('exact'), v: tot }];
            steps.forEach(function (s) { if (s > tot && q.length < 4) { q.push({ label: money(s), v: s }); } });
            $('#pi_ph_quick').html(q.map(function (k) { return '<button type="button" data-ph-quick="' + k.v + '">' + esc(k.label) + '</button>'; }).join(''));
            updateCash();
        }
    }
    function updateCash() {
        var tot = totalNow();
        var raw = $('#pi_ph_received').val();
        var r = num(raw);
        $('#pi_ph_change').prop('hidden', !(raw !== '' && r >= tot)).find('b').text(money(Math.max(0, r - tot)));
        $('#pi_ph_short').prop('hidden', !(raw !== '' && r < tot)).find('b').text(money(Math.max(0, tot - r)));
    }
    function err(msg, focusSel) {
        $('#pi_ph_err').text(msg).prop('hidden', false);
        if (focusSel) {
            var $f = $(focusSel);
            $f.addClass('bad');
            try { $f[0].scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) {}
            if ($f.is('input')) { setTimeout(function () { $f.focus(); }, 250); }
        }
        return false;
    }
    function confirmSale() {
        $('#pi_ph_err').prop('hidden', true);
        var tot = totalNow();
        var walkin = isWalkin();
        if (!$('#pi_ph_name_wrap').prop('hidden')) {
            var nm = $.trim($('#pi_ph_name').val());
            $('#walk_in_customer_name').val(nm);
            if (!nm) { return err(t('err_name'), '#pi_ph_name'); }
        }
        var raw = $('#pi_ph_received').val();
        var received = raw === '' ? tot : num(raw);
        if (method === 'cash' && received < tot - 0.001) { return err(t('err_short', { total: money(tot) }), '#pi_ph_received'); }
        if (method === 'credit_sale' && walkin) { return err(t('err_credit_walkin')); }
        if (tickNeeded() && !$('#pi_ph_tick').prop('checked')) { return err(t('err_tick'), '#pi_ph_tick_wrap'); }
        saleInfo = { method: method, received: received, total: tot, label: methodLabel(method) };
        submitSale();
    }
    function submitSale() {
        if (window.is_pos_submitting === true || !saleInfo) { return; }
        var m = saleInfo.method;
        if ($('#reward_point_enabled').length && typeof isValidatRewardPoint === 'function') {
            var rp = isValidatRewardPoint();
            if (!rp.is_valid) { err(rp.msg); return; }
        }
        if (m === 'credit_sale') {
            $('#is_credit_sale').val(1);
        } else {
            if ($('#is_credit_sale').length) { $('#is_credit_sale').val(0); }
            var $amt = $('#payment_rows_div .payment-amount').first();
            var amount = totalNow();
            if (C.editing) {
                var due = totalNow() - readNum($('input#total_paying_input'));
                amount = readNum($amt) + Math.max(0, due);
            }
            if (typeof __write_number === 'function') { __write_number($amt, amount); } else { $amt.val(amount); }
            $amt.trigger('change');
            $('#payment_rows_div .payment_types_dropdown').first().val(m).change();
            var ref = $.trim($('#pi_ph_ref').val());
            if (m !== 'cash' && ref) { $('#note_0').val(ref); }
        }
        var started = false;
        var mark = function () { started = true; };
        $(document).on('pi:sale-sending', mark);
        window.pos_preview_confirmed = true; // the phone's own "I checked" replaces the computer's preview window
        form().submit();
        $(document).off('pi:sale-sending', mark);
        if (!started) {
            window.pos_preview_confirmed = false; // the till refused before sending
            var list = [];
            try {
                (form().validate().errorList || []).forEach(function (e) {
                    var $tr = $(e.element).closest('tr.product_row');
                    list.push(($tr.length ? rowName($tr[0]) + ': ' : '') + e.message);
                });
            } catch (x) {}
            if (list.length) { err(list.join(' · ')); }
        }
    }

    // the till refused one more than the stock (overselling off): said here, in the phone's own words place
    $(document).on('pi:qty-refused', function (e, msg, $tr) {
        if (!on) { return; }
        lastAdd = null;
        if ($tr && $tr.length) { dropWant(String($tr.find('input.row_variation_id').val())); }
        toast(msg || t('no_more_stock'), true);
        vibrate([60, 60, 60]);
    });

    /* ----------------------------------------------------------------- following the sale */
    $(document).on('pi:sale-sending', function () {
        sendKind = $('input#is_suspend').val() == 1 ? 'suspend' : 'final';
        if (on && sendKind === 'final') { show('sending'); }
    });
    $(document).on('pi:sale-checking', function () {
        if (on && screen === 'sending') { $('#pi_ph_sending_p').prop('hidden', false); }
    });
    $(document).on('pi:sale-failed', function (e, why) {
        if (!on || screen !== 'sending') { return; }
        if (why === 'not_sent') {
            if (typeof pi_banner_close === 'function') { pi_banner_close(); }
            show('notsent');
        } else {
            show('pay');
        }
    });
    $(document).on('pi:sale-recorded', function (e, result) {
        lastReceipt = result && result.receipt && result.receipt.is_enabled ? result.receipt : null;
        lastWa = result && result.whatsapp_link ? result.whatsapp_link : null;
        if (!on) { return; }
        if (sendKind === 'suspend' || screen !== 'sending') { setTimeout(function () { show('sell'); }, 0); return; }
        var info = saleInfo || { method: 'cash', received: totalNow(), total: totalNow(), label: '' };
        $('#pi_ph_done_inv').text(t('invoice', { no: (result && result.invoice_no) || '' }) + ' · ' + money(info.total));
        var how = info.method === 'cash' ? t('paid_cash', { amount: money(info.received) })
            : (info.method === 'credit_sale' ? t('credit_done') : t('paid_by', { method: info.label }));
        $('#pi_ph_done_how').text(how);
        var change = info.method === 'cash' ? info.received - info.total : 0;
        $('#pi_ph_done_change').prop('hidden', !(change > 0)).find('b').text(money(Math.max(0, change)));
        $('#pi_ph_reprint').prop('hidden', !lastReceipt);
        $('#pi_ph_wa').prop('hidden', !lastWa);
        show('done');
        vibrate(80);
    });

    /* ----------------------------------------------------------------- sheets */
    function openSheet(id) {
        closeSheet();
        $('#pi_ph_scrim').prop('hidden', false);
        $('#' + id).prop('hidden', false);
    }
    function closeSheet() {
        stopScan();
        $ph.find('.pi-ph-sheet, .pi-ph-camera').prop('hidden', true);
        $('#pi_ph_scrim').prop('hidden', true);
    }
    function usable(sel) {
        var el = $(sel).first()[0];
        return !!el && !$(el).hasClass('hide') && el.style.display !== 'none' && !el.disabled;
    }
    function openMore() {
        var sale = [
            { k: 'draft', sel: '#pos-draft', icon: 'fa-edit' },
            { k: 'suspend', sel: '.pos-express-finalize[data-pay_method="suspend"]', icon: 'fa-pause' },
            { k: 'quotation', sel: '#pos-quotation', icon: 'fa-file-alt' },
            { k: 'discount', sel: '#pos-edit-discount', icon: 'fa-percent' }
        ];
        var till = [
            { k: 'recent', sel: '#recent-transactions, [data-target="#recent_transactions_modal"]', icon: 'fa-clock' },
            { k: 'drafts', sel: '#pos_draft_indicator', icon: 'fa-file' },
            { k: window.PI_OB ? '' : 'suspended', sel: '#view_suspended_sales', icon: window.PI_OB ? 'fa-receipt' : 'fa-pause-circle' },
            { k: 'sell_return', sel: '#return_sale', icon: 'fa-undo', fn: function () { openSheet('pi_ph_return'); setTimeout(function () { $('#pi_ph_rinv').focus(); }, 200); } },
            { k: 'expense', sel: '#add_expense', icon: 'fa-minus-circle' },
            { k: 'register', sel: '#register_details', icon: 'fa-briefcase' },
            { k: 'close_register', sel: '#close_register', icon: 'fa-window-close' },
            { k: 'stock_check', sel: '#stock_doctor_btn', icon: 'fa-stethoscope' },
            { k: '', sel: '#bk_pos_btn', icon: 'fa-shopping-bag' },
            { k: '', sel: '#ht_rc_btn', icon: 'fa-bed' },
            { k: '', sel: '#pi_simple_back', icon: 'fa-mobile-alt', fn: function () { location.href = $('#pi_simple_back').attr('href'); } },
            { k: 'computer_view', icon: 'fa-desktop', fn: function () { try { localStorage.setItem('pi_ph_off', '1'); } catch (e) {} syncMode(); } }
        ];
        // a customer paying what he owes: the bubble's "Receive a payment", with the till's customer chosen
        if (window.piReceivePayment) {
            till.splice(1, 0, { k: 'receive_payment', icon: 'fa-hand-holding-usd', fn: function () {
                window.piReceivePayment({ contact_id: isWalkin() ? 0 : $('#customer_id').val() });
            } });
        }
        moreItems = [];
        var draw = function (list) {
            return list.filter(function (a) { return a.fn && !a.sel ? true : usable(a.sel); }).map(function (a) {
                var label = a.k ? t(a.k) : ($(a.sel).attr('title') || $(a.sel).attr('aria-label') || $.trim($(a.sel).text()));
                moreItems.push(a);
                return '<button type="button" data-ph-more="' + (moreItems.length - 1) + '"><i class="fas ' + a.icon + '" aria-hidden="true"></i>' + esc(label) + '</button>';
            }).join('');
        };
        $('#pi_ph_more_sale').html(draw(sale));
        $('#pi_ph_more_till').html(draw(till));
        openSheet('pi_ph_more');
    }
    function doMore(i) {
        var a = moreItems[i];
        if (!a) { return; }
        closeSheet();
        if (a.fn) { a.fn(); return; }
        $(a.sel).first().trigger('click');
    }

    function openCustomer() {
        $('#pi_ph_cq').val('');
        $('#pi_ph_newcust').prop('hidden', !usable('.add_new_customer'));
        drawCustomers([]);
        openSheet('pi_ph_customer');
    }
    function drawCustomers(list) {
        var cur = String($('#customer_id').val());
        var walkId = typeof getWalkInCustomerId === 'function' ? String(getWalkInCustomerId()) : '';
        var h = '<button type="button" data-ph-cust="walkin"' + (cur === walkId ? ' class="on"' : '') + '><span><b>' + esc(t('walk_in')) + '</b><small>' + esc(t('walk_in_sub')) + '</small></span></button>';
        if (!isWalkin() && !list.length) {
            h += '<button type="button" class="on" data-ph-cust="keep"><span><b>' + esc(customerName()) + '</b></span></button>';
        }
        list.forEach(function (c, i) {
            if (String(c.id) === walkId) { return; }
            h += '<button type="button" data-ph-cust="' + i + '"' + (String(c.id) === cur ? ' class="on"' : '') + '><span><b>' + esc(c.text) + '</b>' + (c.mobile ? '<small>' + esc(c.mobile) + '</small>' : '') + '</span></button>';
        });
        $('#pi_ph_clist').html(h).data('list', list);
    }
    function searchCustomers() {
        var q = $.trim($('#pi_ph_cq').val());
        clearTimeout(custTimer);
        if (!q) { drawCustomers([]); return; }
        custTimer = setTimeout(function () {
            $.ajax({ url: '/contacts/customers', data: { q: q }, dataType: 'json', timeout: 15000 })
                .done(function (list) {
                    list = $.isArray(list) ? list : [];
                    drawCustomers(list);
                    if (!list.length) { $('#pi_ph_clist').append('<p>' + esc(t('no_customer')) + '</p>'); }
                })
                .fail(function (xhr, st) { if (typeof pi_net_reason === 'function') { toastr.error(pi_net_reason(xhr, st)); } });
        }, 300);
    }
    function pickCustomer(k) {
        var $c = $('#customer_id');
        if (k === 'walkin') {
            if (typeof set_default_customer === 'function') { set_default_customer(); }
        } else if (k !== 'keep') {
            var c = ($('#pi_ph_clist').data('list') || [])[parseInt(k, 10)];
            if (c) {
                if (!$c.find('option[value="' + c.id + '"]').length) { $c.append(new Option(c.text, c.id, true, true)); }
                $c.val(String(c.id)).trigger('change');
                $c.trigger({ type: 'select2:select', params: { data: c } });
            }
        }
        closeSheet();
        setTimeout(renderLines, 50);
    }

    function gotCode(code) {
        closeSheet();
        vibrate(120);
        if (typeof pos_commit_search_term === 'function') { pos_commit_search_term(code); }
    }
    function scanFailed() { $('#pi_ph_scan_msg').text(t('scan_fail')); }
    function openScan() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { return; }
        openSheet('pi_ph_camera');
        $('#pi_ph_scan_msg').text(t('scan_hint'));
        if ('BarcodeDetector' in window) { nativeScan(); } else { zxingScan(); }
    }
    // Android Chrome: the browser reads the barcode itself
    function nativeScan() {
        var video = document.getElementById('pi_ph_video');
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
            if ($('#pi_ph_camera').prop('hidden')) { stream.getTracks().forEach(function (tr) { tr.stop(); }); return; }
            scan = { stream: stream, det: new window.BarcodeDetector(), timer: null };
            video.srcObject = stream;
            video.play();
            var tick = function () {
                if (!scan) { return; }
                scan.det.detect(video).then(function (codes) {
                    if (codes && codes.length && codes[0].rawValue) { gotCode(codes[0].rawValue); } else if (scan) { scan.timer = setTimeout(tick, 250); }
                }).catch(function () { if (scan) { scan.timer = setTimeout(tick, 400); } });
            };
            tick();
        }).catch(scanFailed);
    }
    // iPhone (Safari has no BarcodeDetector): ZXing, loaded only when needed
    function zxingScan() {
        var go = function () {
            if ($('#pi_ph_camera').prop('hidden') || !window.ZXing) { return; }
            var reader = new window.ZXing.BrowserMultiFormatReader();
            scan = { zx: reader };
            reader.decodeFromConstraints({ video: { facingMode: 'environment' } }, 'pi_ph_video', function (result) {
                if (result && scan && scan.zx === reader) { gotCode(result.getText()); }
            }).catch(scanFailed);
        };
        if (window.ZXing) { go(); return; }
        var el = document.createElement('script');
        el.src = C.zxingUrl;
        el.onload = go;
        el.onerror = scanFailed;
        document.head.appendChild(el);
    }
    function stopScan() {
        if (scan) {
            if (scan.zx) { try { scan.zx.reset(); } catch (e) {} }
            if (scan.timer) { clearTimeout(scan.timer); }
            if (scan.stream) { scan.stream.getTracks().forEach(function (tr) { tr.stop(); }); }
            scan = null;
        }
        var v = document.getElementById('pi_ph_video');
        if (v && v.srcObject) {
            try { v.srcObject.getTracks().forEach(function (tr) { tr.stop(); }); } catch (e) {}
            v.srcObject = null;
        }
    }

    function sellReturn() {
        var no = $.trim($('#pi_ph_rinv').val());
        if (!no) { $('#pi_ph_rinv').focus(); return; }
        $.ajax({ url: '/validate-invoice-to-return/' + encodeURIComponent(no), dataType: 'json', timeout: 20000 })
            .done(function (r) { if (r && r.success) { window.location = r.redirect_url; } else { toastr.error((r && r.msg) || ''); } })
            .fail(function (xhr, st) { if (typeof pi_net_reason === 'function') { toastr.error(pi_net_reason(xhr, st)); } });
    }

    /* ----------------------------------------------------------------- taps */
    $ph.on('click', '[data-ph]', function (e) {
        var a = $(this).attr('data-ph');
        e.preventDefault();
        switch (a) {
            case 'more': openMore(); break;
            case 'scan': openScan(); break;
            case 'cart': show('cart'); break;
            case 'browse': setView('browse'); var g = document.getElementById('product_list_body'); if (g) { g.scrollTop = 0; } break;
            case 'pay': if (rows().length) { show('pay'); } break;
            case 'sell': show('sell'); break;
            case 'undo': undo(); break;
            case 'askclear': $('#pi_ph_clearq').prop('hidden', false); break;
            case 'keep': $('#pi_ph_clearq').prop('hidden', true); break;
            case 'clear': if (typeof reset_pos_form === 'function') { reset_pos_form(); } show('sell'); break;
            case 'customer': openCustomer(); break;
            case 'confirm': confirmSale(); break;
            case 'retry': confirmSale(); break;
            case 'reprint': if (lastReceipt && typeof pos_print === 'function') { pos_print(lastReceipt); } break;
            case 'wa': if (lastWa) { window.open(lastWa); } break;
            case 'newsale':
                if (C.editing && C.newSaleUrl) { window.location = C.newSaleUrl; break; }
                $('#pi_ph_received, #pi_ph_ref, #pi_ph_name').val('');
                saleInfo = null;
                show('sell');
                break;
            case 'closesheet': closeSheet(); break;
            case 'newcustomer': closeSheet(); $('.add_new_customer').first().trigger('click'); break;
            case 'returngo': sellReturn(); break;
            case 'shift': $('#pos_shift_badge').trigger('click'); break;
            case 'drafts': $('#pos_draft_indicator').trigger('click'); break;
        }
    });
    $ph.on('click', '[data-ph-line]', function (e) {
        var a = $(this).attr('data-ph-line');
        if (a === 'lot') { return; }
        e.preventDefault();
        var idx = $(this).closest('.pi-ph-line').attr('data-row');
        var $tr = rowByIdx(idx);
        if (!$tr.length) { return; }
        if (a === 'units') { openUnits(idx); return; }
        if (a === 'inc') { $tr.find('.quantity-up').trigger('click'); }
        if (a === 'dec' && readNum($tr.find('input.pos_quantity')) > 1) { $tr.find('.quantity-down').trigger('click'); }
        if (a === 'del') { $tr.find('.pos_remove_row').trigger('click'); }
        if (a === 'unit') { $tr.find('select.sub_unit').val($(this).attr('data-val')).trigger('change'); }
        if (a === 'inc' || a === 'dec' || a === 'unit') {
            try { form().validate().element($tr.find('input.pos_quantity')[0]); } catch (x) {}
        }
        if (a === 'more') { $('#row_edit_product_price_modal_' + idx).modal('show'); }
        schedule();
    });
    $ph.on('click', '[data-ph-unit]', function (e) {
        e.preventDefault();
        var $tr = rowByIdx($('#pi_ph_ulist').attr('data-row'));
        closeSheet();
        if (!$tr.length) { return; }
        var v = $(this).attr('data-ph-unit');
        if (String($tr.find('select.sub_unit').val()) !== v) {
            $tr.find('select.sub_unit').val(v).trigger('change');
            try { form().validate().element($tr.find('input.pos_quantity')[0]); } catch (x) {}
        }
        schedule();
    });
    $ph.on('change', 'select[data-ph-line="lot"]', function () {
        var $tr = rowByIdx($(this).closest('.pi-ph-line').attr('data-row'));
        $tr.find('select.lot_number').val(this.value).trigger('change');
        schedule();
    });
    function pickMethod(v) {
        method = v;
        $ph.find('[data-ph-method]').each(function () { var o = $(this).attr('data-ph-method') === method; $(this).toggleClass('on', o).attr('aria-pressed', o); });
        var $o = $ph.find('[data-ph-othermethod]');
        if ($o.val() !== method) { $o.val(''); }
        $o.toggleClass('on', !!$o.val());
        $('#pi_ph_err').prop('hidden', true);
        methodView();
    }
    $ph.on('click', '[data-ph-method]', function () { pickMethod($(this).attr('data-ph-method')); });
    $ph.on('change', '[data-ph-othermethod]', function () { if (this.value) { pickMethod(this.value); } });
    $ph.on('click', '[data-ph-quick]', function () { $('#pi_ph_received').val($(this).attr('data-ph-quick')).removeClass('bad'); $('#pi_ph_err').prop('hidden', true); updateCash(); });
    $ph.on('click', '[data-ph-more]', function () { doMore(parseInt($(this).attr('data-ph-more'), 10)); });
    $ph.on('click', '[data-ph-cat]', function () {
        var v = $(this).attr('data-ph-cat');
        $ph.find('[data-ph-cat]').removeClass('on');
        $(this).addClass('on');
        $('.main-category-div[data-value="' + v + '"]').first().trigger('click');
    });
    $ph.on('click', '[data-ph-cust]', function () { pickCustomer($(this).attr('data-ph-cust')); });
    $ph.on('input', '#pi_ph_received', function () { $(this).removeClass('bad'); $('#pi_ph_err').prop('hidden', true); updateCash(); });
    $ph.on('input', '#pi_ph_name', function () { $(this).removeClass('bad'); $('#walk_in_customer_name').val(this.value); });
    $ph.on('change', '#pi_ph_tick', function () { $('#pi_ph_tick_wrap').removeClass('bad'); $('#pi_ph_err').prop('hidden', true); });
    $ph.on('input', '#pi_ph_cq', searchCustomers);
    $ph.on('keydown', '#pi_ph_rinv', function (e) { if (e.key === 'Enter') { e.preventDefault(); sellReturn(); } });
    $ph.on('change', '#pi_ph_loc', function () {
        $('#select_location_id').val(this.value).trigger('change');
        $('#pi_ph_loc_name').text($(this).find('option:selected').text());
    });
    $('#pi_ph_back_on').on('click', function () { try { localStorage.removeItem('pi_ph_off'); } catch (e) {} syncMode(); });

    /* ----------------------------------------------------------------- start */
    $(function () {
        // after pos.js has set the till up (its ready handlers ran first)
        setTimeout(function () {
            if (typeof window.pos_total_row === 'function' && !window.pos_total_row.piPhone) {
                var orig = window.pos_total_row;
                window.pos_total_row = function () { var r = orig.apply(this, arguments); schedule(); return r; };
                window.pos_total_row.piPhone = true;
            }
            var tb = document.querySelector('#pos_table tbody');
            if (tb && window.MutationObserver) { new MutationObserver(schedule).observe(tb, { childList: true }); }
            var pl = document.getElementById('product_list_body');
            if (pl && window.MutationObserver) {
                // tiles arrive page by page: mark the ones already in the cart; a new list (search,
                // category) also puts the ones in the cart first - a next page only adds below
                var firstTile = null;
                new MutationObserver(function () {
                    if (!on) { return; }
                    badges(prevQty || {});
                    var f = pl.querySelector('.product_list');
                    if (f !== firstTile) { firstTile = f; sortTiles(); }
                }).observe(pl, { childList: true });
                pl.addEventListener('click', tileTap, true);
            }
            $('#customer_id').on('change', function () { if (on) { drawCustomer(); } });
            // a payment received from the till's customer (the bubble's "Receive a payment"): ask his balance again
            window.addEventListener('pi:payment-received', function (e) {
                var id = e.detail && e.detail.contact_id;
                if (id && String(id) === String($('#customer_id').val()) && typeof get_contact_due === 'function') { get_contact_due(id); }
            });
            $(document).ajaxComplete(function (e, xhr, o) {
                if (!on || !o || !o.url) { return; }
                // the customer's balance came back: show it on the cart
                if (o.url.indexOf('/get-contact-due/') >= 0) { drawCustomer(); }
                // a new product's answer came back: if it was not added (refused, no connection),
                // the tile goes back to what the cart really holds
                var m = o.url.match(/get_product_row\/(\d+)\//);
                if (m && inflight[m[1]]) {
                    inflight[m[1]]--;
                    var v = m[1];
                    setTimeout(function () { if (!inflight[v] && want[v] && cartQty(v) < want[v]) { dropWant(v); } }, 60);
                }
            });
            window.addEventListener('online', net);
            window.addEventListener('offline', net);
            setInterval(function () { if (on) { info(); } }, 30000);
            var rt = null;
            window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(syncMode, 200); });
            syncMode();
        }, 0);
    });
})(jQuery);
