{{--
    PosInnova online shop on the POS: /pos/create?shop_order=ID (from the order page or the activity bubble)
    fills the normal cart with the accepted order: products, quantities given, online prices, the customer.
    The cashier checks it and finishes the sale; the saved sale closes the order (Shop::afterSale). A paid
    order finishes with the shop's Mobile Money method; an unpaid one is paid at the counter as usual.
--}}
@php
    $sp_T = collect(['loading', 'banner', 'paid', 'unpaid', 'finish_paid', 'finish_counter', 'drop', 'not_added', 'total_diff', 'cart_busy', 'other_loc', 'no_method', 'failed'])
        ->mapWithKeys(fn ($k) => [$k => __('shop.pos_'.$k)])->all();
@endphp
<style>
#sp_pos_banner { border: 2px solid #0e7490; background: #ecfeff; border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; }
#sp_pos_banner .t { font-weight: 700; font-size: 15px; }
#sp_pos_banner .miss { color: #b42318; margin-top: 6px; }
#sp_pos_banner .diff { color: #93370d; margin-top: 6px; font-weight: 600; }
#sp_pos_banner .acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
</style>
<script>
(function () {
    var URL_CART = @json(url('online-shop/orders'));
    var T = @json($sp_T);
    var state = { cart: null, busy: false };

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function money(n) { return typeof __currency_trans_from_en === 'function' ? __currency_trans_from_en(n, true) : String(n); }
    function loc() { return parseInt($('input#location_id').val(), 10) || 0; }
    function cartEmpty() { return $('table#pos_table tbody tr.product_row').length === 0; }
    function setField(name, value) {
        var $f = $('form#add_pos_sell_form');
        var $i = $f.find('input[name="' + name + '"]');
        if (!$i.length) { $i = $('<input type="hidden">').attr('name', name).appendTo($f); }
        $i.val(value);
    }
    function clear() { state.cart = null; setField('shop_order_id', ''); $('#sp_pos_banner').remove(); }

    function onLocation(want, then) {
        want = parseInt(want, 10) || 0;
        if (!want || want === loc()) { return then(); }
        var $s = $('select#select_location_id');
        if (!$s.length || !$s.find('option[value="' + want + '"]').length) { toastr.warning(T.other_loc); return; }
        $s.val(String(want)).trigger('change');
        var tries = 0, wait = setInterval(function () {
            if (loc() === want || ++tries > 40) { clearInterval(wait); if (loc() === want) { setTimeout(then, 400); } }
        }, 100);
    }

    function ring(id) {
        if (state.busy) { return true; }
        if (!cartEmpty() && !(state.cart && String(state.cart.order_id) === String(id))) { toastr.warning(T.cart_busy); return true; }
        state.busy = true;
        $.ajax({ url: URL_CART + '/' + encodeURIComponent(id) + '/cart', dataType: 'json', headers: { 'X-Requested-With': 'XMLHttpRequest' } }).done(function (r) {
            if (!r || !r.ok) { state.busy = false; toastr.error((r && r.message) || T.failed); return; }
            onLocation(r.cart.location_id, function () { fill(r.cart); });
        }).fail(function () { state.busy = false; toastr.error(T.failed); });
        return true;
    }

    function fill(cart) {
        clear();
        state.cart = cart;
        setField('shop_order_id', cart.order_id);
        toastr.info(T.loading.replace(':n', cart.number));
        if (cart.contact_id) {
            var $c = $('select#customer_id');
            if (!$c.find('option[value="' + cart.contact_id + '"]').length) { $c.append(new Option(cart.contact_text || ('#' + cart.contact_id), cart.contact_id, true, true)); }
            $c.val(String(cart.contact_id)).trigger('change');
        }
        var header = loc(), price_group = $('#price_group').length ? $('#price_group').val() : '';
        var skipped = [], i = 0;
        var next = function () {
            if (i >= cart.lines.length) { return done(); }
            var line = cart.lines[i++];
            $.ajax({
                method: 'GET', url: '/sells/pos/get_product_row/' + line.variation_id + '/' + header, dataType: 'json',
                data: { product_row: $('input#product_row_count').val(), customer_id: $('select#customer_id').val(), is_direct_sell: false,
                    price_group: price_group, quantity: line.quantity, line_location_id: header }
            }).done(function (res) {
                if (!res || !res.success || !res.html_content) { skipped.push(line); return; }
                pos_insert_product_row(res);
                var $row = $('table#pos_table tbody tr.product_row').last();
                if (line.sub_unit_id) {
                    var $s = $row.find('select.sub_unit');
                    if ($s.length && $s.find('option[value="' + line.sub_unit_id + '"]').length) { $s.val(String(line.sub_unit_id)).trigger('change'); }
                }
                var $q = $row.find('input.pos_quantity');
                if ($q.length && __read_number($q) !== line.quantity) { __write_number($q, line.quantity); $q.change(); }
                var $p = $row.find('input.pos_unit_price_inc_tax');
                if ($p.length) { __write_number($p, line.unit_price_inc_tax); $p.change(); }
            }).fail(function () { skipped.push(line); }).always(next);
        };
        var done = function () {
            state.busy = false;
            $('textarea#sale_note').val(cart.sale_note);
            if (typeof pos_total_row === 'function') { pos_total_row(); }
            banner(cart, skipped);
        };
        next();
    }

    function banner(cart, skipped) {
        $('#sp_pos_banner').remove();
        var label = cart.pay_method ? ($('#method_0 option[value="' + cart.pay_method + '"]').text() || cart.pay_method) : '';
        var h = '<div id="sp_pos_banner" role="status"><div class="t">' + esc(T.banner.replace(':n', cart.number).replace(':name', cart.customer)) + '</div>' +
            '<div class="small">' + esc(cart.paid ? T.paid.replace(':amount', money(cart.paid_amount)) : T.unpaid) + '</div>';
        if (skipped.length) {
            h += '<div class="miss"><b>' + esc(T.not_added) + '</b> ' + skipped.map(function (l) { return esc(l.quantity + ' × ' + l.name); }).join('; ') + '</div>';
        }
        h += '<div class="diff" id="sp_pos_diff" hidden></div><div class="acts">';
        h += cart.paid
            ? '<button type="button" class="btn btn-success" id="sp_finish">' + esc(T.finish_paid.replace(':method', label || '—')) + '</button>'
            : '<button type="button" class="btn btn-primary" id="sp_finish">' + esc(T.finish_counter) + '</button>';
        h += '<button type="button" class="btn btn-default" id="sp_drop">' + esc(T.drop) + '</button></div></div>';
        $('form#add_pos_sell_form').prepend(h);
        check();
    }

    function check() {
        if (!state.cart) { return; }
        var pos = Math.round(__read_number($('input#final_total_input')) || 0), want = state.cart.expected_total;
        var $d = $('#sp_pos_diff');
        if (Math.abs(pos - want) >= 1) { $d.text(T.total_diff.replace(':pos', money(pos)).replace(':order', money(want))).prop('hidden', false); } else { $d.prop('hidden', true); }
    }

    $(document).on('click', '#sp_finish', function () {
        var cart = state.cart; if (!cart) { return; }
        if (cart.paid) {
            var $m = $('#method_0');
            if (cart.pay_method && $m.find('option[value="' + cart.pay_method + '"]').length) { $m.val(cart.pay_method).change(); } else { toastr.warning(T.no_method); }
            __write_number($('#amount_0'), __read_number($('input#final_total_input')));
            $('#amount_0').change();
        }
        $('button#pos-finalize').first().trigger('click');
    });
    $(document).on('click', '#sp_drop', function () { clear(); $('#pos-cancel').trigger('click'); });
    $(document).on('change', 'table#pos_table, input#final_total_input', function () { setTimeout(check, 0); });
    $(document).ajaxSuccess(function (e, xhr, settings) {
        var r = xhr && xhr.responseJSON;
        if (!state.cart || !r || (settings.type || '').toUpperCase() !== 'POST' || !r.success || !(r.receipt || r.msg)) { return; }
        if (String(settings.url || '').indexOf('/pos') === -1 && String(settings.url || '').indexOf('/sells') === -1) { return; }
        clear();
        setTimeout(function () { try { window.dispatchEvent(new CustomEvent('pi:activity')); } catch (x) { /* old browser */ } }, 500);
    });
    if (typeof window.reset_pos_form === 'function') {
        var orig = window.reset_pos_form;
        window.reset_pos_form = function () { clear(); return orig.apply(this, arguments); };
    }
    $(document).on('change', 'select#select_location_id', function () { if (state.cart && !state.busy && parseInt(state.cart.location_id, 10) !== loc()) { clear(); } });

    window.shopPos = { ring: ring };

    $(function () {
        var u = new URL(location.href), id = u.searchParams.get('shop_order');
        if (!id) { return; }
        u.searchParams.delete('shop_order');
        try { history.replaceState(null, '', u.pathname + u.search + u.hash); } catch (e) { /* old browser */ }
        setTimeout(function () { ring(id); }, 900);
    });
})();
</script>
