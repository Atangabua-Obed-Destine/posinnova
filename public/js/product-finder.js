/* PosInnova: "Find a product" in the activity bubble (window.PI_FP, layouts/partials/product_finder,
   App\Utils\ProductFinder). Type a name, a barcode, a brand, a category or a price: results as you type (the latest
   added when empty), each with its price, stock per branch and nearest expiry; a tap opens the product's window
   (.view_modal); "Actions" has the Products list's menu plus Check stock / Change the price on that product.
   window.piFindProduct(q) opens it. The list look (.pi-fi-*) is shared with "Find an invoice" (assistant_styles). */
(function () {
    var C = window.PI_FP;
    var view = document.getElementById('pi_fp_view');
    if (! C || ! view) { return; }
    var L = C.L, panel = document.getElementById('pi_act_panel');
    var q = document.getElementById('pi_fp_q'), res = document.getElementById('pi_fp_res'), head = document.getElementById('pi_fp_head');
    var title = document.getElementById('pi_act_title'), title0 = title ? title.textContent : '';
    var timer = null, seq = 0, rows = {};

    function esc(s) { var x = document.createElement('div'); x.textContent = s == null ? '' : String(s); return x.innerHTML; }
    function t(k, o) { var s = L[k] || k; if (o) { s = s.replace(/:(\w+)/g, function (m, n) { return o[n] !== undefined ? o[n] : m; }); } return s; }
    function fmt(n) {
        if (typeof window.__number_f === 'function') { try { return window.__number_f(n, false); } catch (e) { /* below */ } }
        return Number(n).toLocaleString('en', { maximumFractionDigits: 2 });
    }
    function qty(n) { return Number(n).toLocaleString('en', { maximumFractionDigits: 2 }); }
    function money(n) { return fmt(n) + (C.currency ? ' ' + C.currency : ''); }
    function day(d) {
        if (typeof window.moment === 'function' && window.moment_date_format) {
            try { return window.moment(d, 'YYYY-MM-DD').format(window.moment_date_format); } catch (e) { /* below */ }
        }
        return d;
    }

    function row(r) {
        rows[r.id] = r;
        var unit = r.unit ? ' ' + r.unit : '';
        var price = r.price === null ? '<span class="pi-fi-sub">' + esc(L.no_price) + '</span>'
            : r.price_max > r.price + 0.004 ? esc(t('from', { amount: money(r.price) })) : esc(money(r.price));
        var stock = r.state === 'no_stock' ? '<span class="pi-fi-tag st">' + esc(L.no_stock) + '</span>'
            : r.state === 'out' ? '<span class="pi-fi-tag due">' + esc(L.out) + '</span>'
            : r.state === 'low' ? '<span class="pi-fi-tag part">' + esc(t('low', { qty: qty(r.stock) + unit })) + '</span>'
            : '<span class="pi-fi-tag paid">' + esc(t('in_stock', { qty: qty(r.stock) + unit })) + '</span>';
        var sub = [r.sku, r.category, r.brand, r.variations ? t('variations', { n: r.variations }) : ''].filter(Boolean).join(' · ');
        var tags = [];
        if (r.expiry === 'expired') { tags.push('<span class="pi-fi-tag exp"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ' + esc(t('expired', { date: day(r.expires) })) + '</span>'); }
        else if (r.expiry === 'soon') { tags.push('<span class="pi-fi-tag soon">' + esc(t('soon', { date: day(r.expires) })) + '</span>'); }
        else if (r.expires) { tags.push('<span class="pi-fi-tag st">' + esc(t('expires', { date: day(r.expires) })) + '</span>'); }
        if (r.cost !== null) { tags.push('<span class="pi-fi-tag st">' + esc(t('cost', { amount: money(r.cost) })) + '</span>'); }
        if (r.inactive) { tags.push('<span class="pi-fi-tag off">' + esc(L.inactive) + '</span>'); }
        if (r.not_for_selling) { tags.push('<span class="pi-fi-tag off">' + esc(L.not_for_selling) + '</span>'); }
        // stock at each branch, when there is more than one
        var locs = r.by_location ? '<div class="pi-fp-locs">' + r.by_location.map(function (l) {
            return '<span class="pi-fp-loc' + (l.qty <= 0 ? ' zero' : '') + '">' + esc(l.name) + ': ' + esc(qty(l.qty)) + '</span>';
        }).join('') + '</div>' : '';
        // the owner's other shops, each with its own stock
        if (r.other_shops) {
            locs += '<div class="pi-fp-locs">' + r.other_shops.map(function (l) {
                return '<span class="pi-fp-loc shop"><i class="fas fa-store-alt" aria-hidden="true"></i> ' + esc(l.name) + ': ' + esc(qty(l.qty)) + '</span>';
            }).join('') + '</div>';
        }
        var img = '<span class="pi-fp-img"' + (r.image ? ' style="background-image:url(\'' + esc(r.image).replace(/'/g, '%27') + '\')"' : '') + '>'
            + (r.image ? '' : '<i class="fas fa-box" aria-hidden="true"></i>') + '</span>';
        // finder-only actions: open "Check stock" / "Change a price" already on this product
        var mine = (r.check_stock && typeof window.piCheckStock === 'function' ? '<li class="pi-fp-mine"><a href="#" data-fp-do="stock"><i class="fas fa-clipboard-check" aria-hidden="true"></i> ' + esc(L.check_stock) + '</a></li>' : '')
            + (r.change_price && typeof window.piChangePrice === 'function' ? '<li class="pi-fp-mine"><a href="#" data-fp-do="price"><i class="fas fa-tag" aria-hidden="true"></i> ' + esc(L.change_price) + '</a></li>' : '')
            + (r.rename ? '<li class="pi-fp-mine"><a href="#" data-fp-do="name"><i class="fas fa-pen" aria-hidden="true"></i> ' + esc(L.rename) + '</a></li>' : '');
        var acts = mine + (mine && r.actions ? '<li class="divider"></li>' : '') + (r.actions || '');
        var exact = r.sku && r.sku.toLowerCase() === q.value.trim().toLowerCase();
        return '<div class="pi-fi-item" data-fp-id="' + r.id + '"><div class="pi-fi-line">'
            + '<button type="button" class="pi-fi-row btn-modal" data-href="' + esc(r.open) + '" data-container=".view_modal"' + (exact ? ' data-exact="1"' : '') + '>'
            + img + '<div class="pi-fi-main"><div class="pi-fi-top"><span class="pi-fi-no">' + esc(r.name) + '</span></div>'
            + '<div class="pi-fi-sub">' + esc(sub) + '</div>' + locs + (tags.length ? '<div>' + tags.join(' ') + '</div>' : '') + '</div>'
            + '<div class="pi-fi-side"><div class="pi-fi-amt' + (r.price_hit ? ' hit' : '') + '">' + price + '</div>' + stock + '</div></button>'
            + (acts ? '<button type="button" class="pi-fi-actbtn" aria-expanded="false" title="' + esc(L.actions) + '"><i class="fas fa-ellipsis-v" aria-hidden="true"></i><span>' + esc(L.actions) + '</span></button>' : '')
            + '</div>' + (acts ? '<ul class="pi-fi-acts" hidden>' + acts + '</ul>' : '') + '</div>';
    }

    function search() {
        var my = ++seq, text = q.value.trim();
        head.textContent = L.loading;
        var x = new XMLHttpRequest();
        x.open('GET', C.url + '?' + new URLSearchParams({ q: text }).toString());
        x.setRequestHeader('Accept', 'application/json');
        x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        x.timeout = 30000;
        x.onload = function () {
            if (my !== seq) { return; }
            var d = null; try { d = JSON.parse(x.responseText); } catch (e) { d = null; }
            if (! d || ! d.rows) { head.textContent = ''; res.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; return; }
            head.textContent = text === '' ? L.latest : d.more ? t('found_more', { n: d.rows.length }) : t('found', { n: d.rows.length });
            rows = {};
            res.innerHTML = d.rows.length ? d.rows.map(row).join('')
                : '<div class="pi-fi-none">' + esc(text === '' ? L.none_latest : t('none', { q: text })) + '</div>';
        };
        x.onerror = x.ontimeout = function () { if (my === seq) { head.textContent = ''; res.innerHTML = '<div class="pi-pa-err">' + esc(L.network) + '</div>'; } };
        x.send();
    }
    function later() { clearTimeout(timer); timer = setTimeout(search, 280); }

    function show(text) {
        // one helper at a time in the panel: the others (and the chat) are closed
        panel.className.split(/\s+/).forEach(function (c) { if (/^pi-[a-z]+-on$/.test(c)) { panel.classList.remove(c); } });
        [].forEach.call(panel.querySelectorAll('.pi-pa-view, .pi-ai-view'), function (v) { if (v !== view) { v.hidden = true; } });
        panel.classList.add('pi-fp-on', 'pi-flow-on'); view.hidden = false;
        if (title) { title.textContent = L.title; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
        q.value = text || '';
        search();
        setTimeout(function () { q.focus(); }, 50);
    }
    function hide() {
        panel.classList.remove('pi-fp-on', 'pi-flow-on'); view.hidden = true;
        if (title) { title.textContent = title0; }
        if (window.piActivityPlace) { window.piActivityPlace(); }
    }
    window.piFindProduct = function (text) { if (window.piActivityOpen) { window.piActivityOpen(); } show(text); };

    q.addEventListener('input', later);
    q.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault(); clearTimeout(timer);
            // Enter opens the product when there is one, or when the first has that very barcode
            var r = res.querySelectorAll('.pi-fi-row');
            if (r.length === 1 || (r.length && r[0].getAttribute('data-exact') === '1')) { r[0].click(); } else { search(); }
        }
    });
    view.addEventListener('click', function (e) {
        // "Actions": one menu open at a time
        var ab = e.target.closest && e.target.closest('.pi-fi-actbtn');
        if (ab) {
            var item = ab.closest('.pi-fi-item'), ul = item.querySelector('.pi-fi-acts'), open = ul.hidden;
            [].forEach.call(res.querySelectorAll('.pi-fi-acts'), function (u) { u.hidden = true; });
            [].forEach.call(res.querySelectorAll('.pi-fi-actbtn'), function (b) { b.setAttribute('aria-expanded', 'false'); });
            ul.hidden = ! open; ab.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) { ul.scrollIntoView({ block: 'nearest' }); }
            return;
        }
        // Check stock / Change the price, opened on this product
        var mine = e.target.closest && e.target.closest('[data-fp-do]');
        if (mine) {
            e.preventDefault();
            var p = rows[mine.closest('.pi-fi-item').getAttribute('data-fp-id')];
            if (! p) { return; }
            var what = mine.getAttribute('data-fp-do');
            if (what === 'name') { renameOpen(mine.closest('.pi-fi-item'), p); return; }
            if (what === 'stock') { window.piCheckStock(p.name); } else { window.piChangePrice(p.name); }
            return;
        }
        // the name box: Save / Save anyway / Cancel
        var rb = e.target.closest && e.target.closest('[data-fp-ren]');
        if (rb) {
            var box = rb.closest('.pi-fp-ren');
            if (rb.getAttribute('data-fp-ren') === 'cancel') { box.remove(); } else { renameSave(box); }
            return;
        }
        // an action was chosen: fold its menu (the action itself is done by the page's usual handlers)
        var act = e.target.closest && e.target.closest('.pi-fi-acts a');
        if (act) { setTimeout(function () { var u = act.closest('.pi-fi-acts'); if (u) { u.hidden = true; } }, 0); }
    });

    /* "Change the name": a small box under the product; saved in place, the row shows the new name at once */
    function renameOpen(item, p) {
        [].forEach.call(item.querySelectorAll('.pi-fi-acts'), function (u) { u.hidden = true; });
        var ab = item.querySelector('.pi-fi-actbtn'); if (ab) { ab.setAttribute('aria-expanded', 'false'); }
        var box = item.querySelector('.pi-fp-ren');
        if (! box) {
            box = document.createElement('div'); box.className = 'pi-fp-ren';
            box.innerHTML = '<label for="pi_fp_ren_' + p.id + '">' + esc(L.rename_label) + '</label>'
                + '<input class="pi-pa-in" id="pi_fp_ren_' + p.id + '" maxlength="191" autocomplete="off" enterkeyhint="done">'
                + '<div class="pi-fp-ren-msg" aria-live="polite"></div>'
                + '<div class="pi-fp-ren-btns"><button type="button" class="pi-pa-btn" data-fp-ren="cancel">' + esc(L.cancel) + '</button>'
                + '<button type="button" class="pi-pa-btn go" data-fp-ren="save">' + esc(L.save) + '</button></div>';
            item.appendChild(box);
            var inp = box.querySelector('input');
            inp.addEventListener('input', function () { box.removeAttribute('data-anyway'); box.querySelector('[data-fp-ren="save"]').textContent = L.save; box.querySelector('.pi-fp-ren-msg').innerHTML = ''; });
            inp.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); renameSave(box); } else if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); box.remove(); }
            });
        }
        var input = box.querySelector('input');
        input.value = p.name;
        box.scrollIntoView({ block: 'nearest' });
        setTimeout(function () { input.focus(); input.select(); }, 30);
    }
    function renameSave(box) {
        var item = box.closest('.pi-fi-item'), id = item.getAttribute('data-fp-id'), p = rows[id];
        var input = box.querySelector('input'), msg = box.querySelector('.pi-fp-ren-msg'), btn = box.querySelector('[data-fp-ren="save"]');
        var name = input.value.replace(/\s+/g, ' ').trim();
        if (! name) { msg.innerHTML = '<div class="pi-pa-err">' + esc(L.name_empty) + '</div>'; input.focus(); return; }
        if (btn.disabled) { return; }
        btn.disabled = true; btn.textContent = L.saving;
        window.jQuery.ajax({ method: 'POST', url: C.url + '/' + encodeURIComponent(id) + '/name', dataType: 'json',
            data: { name: name, anyway: box.getAttribute('data-anyway') === '1' ? 1 : 0 },
            success: function (r) {
                btn.disabled = false; btn.textContent = L.save;
                if (r && r.ok) {
                    if (p) { p.name = r.name; }
                    var n = item.querySelector('.pi-fi-no'); if (n) { n.textContent = r.name; }
                    box.remove();
                    if (! r.unchanged && window.toastr) { toastr.success(L.renamed); }
                } else if (r && r.same) {
                    box.setAttribute('data-anyway', '1'); btn.textContent = L.save_anyway;
                    msg.innerHTML = '<div class="pi-pa-warn">' + esc(t('same_name', { names: r.same.join(', ') })) + '</div>';
                } else {
                    msg.innerHTML = '<div class="pi-pa-err">' + esc((r && r.error) || L.network) + '</div>';
                }
            },
            error: function (x) {
                btn.disabled = false; btn.textContent = L.save;
                msg.innerHTML = '<div class="pi-pa-err">' + esc(x && x.status === 403 ? L.no_right : L.network) + '</div>';
            } });
    }

    /* "Add or edit opening stock" is the list's own window and script (opening_stock.js); on other pages they are
       brought in when first needed, and a tap made before the script arrives is done once it has */
    var osWait = [];
    function needsOpeningStock() {
        if (! document.getElementById('opening_stock_modal')) {
            var d = document.createElement('div'); d.className = 'modal fade'; d.id = 'opening_stock_modal';
            d.setAttribute('tabindex', '-1'); d.setAttribute('role', 'dialog'); d.setAttribute('aria-labelledby', 'gridSystemModalLabel');
            document.body.appendChild(d);
        }
        if (document.querySelector('script[src*="js/opening_stock.js"]')) { return true; }
        var sc = document.createElement('script'); sc.src = C.opening_stock_js;
        sc.onload = function () { var w = osWait; osWait = []; w.forEach(function (fn) { fn(); }); };
        document.body.appendChild(sc);
        return false;
    }
    view.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('.pi-fi-acts a.add-opening-stock');
        if (! a || needsOpeningStock()) { return; }
        e.preventDefault(); e.stopPropagation();
        osWait.push(function () { setTimeout(function () { window.jQuery(a).trigger('click'); }, 0); });
    }, true);

    if (window.jQuery) {
        var $ = window.jQuery;
        $(document).on('click', '#pi_fp_view a.pi-fp-delete', function (e) {
            e.preventDefault();
            var href = $(this).attr('href');
            var go = function () {
                $.ajax({ method: 'DELETE', url: href, dataType: 'json',
                    success: function (r) { if (r && r.success) { if (window.toastr) { toastr.success(r.msg); } search(); } else if (window.toastr) { toastr.error((r && r.msg) || L.network); } },
                    error: function () { if (window.toastr) { toastr.error(L.network); } } });
            };
            if (typeof window.swal === 'function') {
                swal({ title: (window.LANG && LANG.sure) || '?', icon: 'warning', buttons: true, dangerMode: true }).then(function (ok) { if (ok) { go(); } });
            } else if (window.confirm(L.sure_delete)) { go(); }
        });
        $(document).on('click', '#pi_fp_view a.pi-fp-activate', function (e) {
            e.preventDefault();
            $.ajax({ method: 'GET', url: $(this).attr('href'), dataType: 'json',
                success: function (r) { if (r && r.success) { if (window.toastr) { toastr.success(r.msg); } search(); } else if (window.toastr) { toastr.error((r && r.msg) || L.network); } },
                error: function () { if (window.toastr) { toastr.error(L.network); } } });
        });
        // the product's window opened from here: its prices formatted as the Products list does (once, when it arrives)
        var viewing = false;
        view.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('.btn-modal')) { viewing = true; } }, true);
        $(document).ajaxSuccess(function (ev, xhr, o) {
            if (viewing && o && String(o.url || '').indexOf('/products/view/') >= 0) {
                viewing = false;
                if (typeof window.__currency_convert_recursively === 'function') { window.__currency_convert_recursively($('.view_modal')); }
            }
        });
        // after something changed (opening stock saved, a delete), the list is read again
        $(document).ajaxSuccess(function (ev, xhr, o) {
            if (! view.hidden && o && o.type && o.type.toUpperCase() !== 'GET' && String(o.url || '').indexOf('quick-find') < 0) { later(); }
        });
    }
    document.getElementById('pi_fp_back0').addEventListener('click', hide);
    document.getElementById('pi_fp_open').addEventListener('click', function () { show(''); });
    // the chat's shortcut chip
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-pi-find-product]');
        if (b) { e.preventDefault(); window.piFindProduct(''); }
    });
})();
