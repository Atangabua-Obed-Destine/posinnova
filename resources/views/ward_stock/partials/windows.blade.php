{{-- The windows of the ward cupboard. Needs $w, $items_js, $pts_js, $other_wards. --}}
@php $S = \App\Utils\WardStock::class; @endphp
<div class="modal fade ws-win" id="ws_use" tabindex="-1" role="dialog" aria-labelledby="ws_use_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_use_t">@lang('wardstock.w_use') · {{ $w->name }}</h4></div>
    <div class="modal-body">
        <div class="form-group"><span class="ws-l">@lang('wardstock.patient')</span>
            <div class="ws-pts" id="ws_pts"></div>
            <label for="ws_psearch" class="ws-mute" style="font-weight:600;margin-top:8px;display:block">@lang('wardstock.other_patient')</label>
            <input type="search" class="form-control" id="ws_psearch" autocomplete="off">
            <div class="ws-pts" id="ws_pfound" style="margin-top:6px"></div>
        </div>
        <div class="form-group"><label for="ws_add">@lang('wardstock.items')</label>
            <select class="form-control" id="ws_add"></select>
            <div class="ws-lines" id="ws_lines"></div>
            <div class="ws-total" id="ws_total" aria-live="polite"></div>
        </div>
        <div class="form-group"><label for="ws_when">@lang('wardstock.when')</label>
            <select class="form-control" id="ws_when" style="max-width:260px">
                <option value="0">@lang('wardstock.now')</option>
                @foreach ([15, 30, 60, 120, 240, 480, 720, 1080] as $m)<option value="{{ $m }}">{{ $m < 60 ? __('wardstock.ago_m', ['n' => $m]) : __('wardstock.ago_h', ['n' => $m / 60]) }}</option>@endforeach
            </select></div>
        <div class="form-group"><label for="ws_unote">@lang('wardstock.note')</label><input type="text" class="form-control" id="ws_unote" maxlength="400"></div>
        <div class="ws-ask" style="display:none"><div class="msgs"></div><label for="ws_why" style="margin-top:8px;display:block">@lang('wardstock.allergy_why')</label><input type="text" class="form-control" id="ws_why" maxlength="200"></div>
        <p class="ws-err" role="alert"></p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary ws-save">@lang('messages.save')</button></div>
</form></div></div></div>

<div class="modal fade ws-win" id="ws_ask" tabindex="-1" role="dialog" aria-labelledby="ws_ask_t"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_ask_t">@lang('wardstock.w_ask') · {{ $w->name }}</h4></div>
    <div class="modal-body">
        <p class="ws-mute">@lang('wardstock.suggested')</p>
        <table class="table table-condensed ws-t stack"><thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_have')</th><th class="num">@lang('wardstock.col_keep')</th><th class="num">@lang('wardstock.qty')</th></tr></thead><tbody id="ws_ask_rows"></tbody></table>
        <div class="form-group"><label for="ws_ask_find">@lang('wardstock.find_product')</label><input type="search" class="form-control" id="ws_ask_find" autocomplete="off"><div class="ws-pts" id="ws_ask_found" style="margin-top:6px"></div></div>
        <div class="checkbox"><label style="font-weight:700"><input type="checkbox" id="ws_urgent"> @lang('wardstock.urgent_q')</label></div>
        <div class="form-group"><label for="ws_anote">@lang('wardstock.note')</label><input type="text" class="form-control" id="ws_anote" maxlength="400"></div>
        <p class="ws-err" role="alert"></p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary ws-save">@lang('wardstock.b_ask')</button></div>
</form></div></div></div>

<div class="modal fade ws-win" id="ws_send" tabindex="-1" role="dialog" aria-labelledby="ws_send_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_send_t">@lang('wardstock.w_send')</h4></div>
    <div class="modal-body">
        <div class="form-group"><label for="ws_to">@lang('wardstock.other_ward')</label><select class="form-control" id="ws_to"><option value="">—</option>@foreach ($other_wards as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select></div>
        <table class="table table-condensed ws-t stack"><thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_have')</th><th class="num">@lang('wardstock.qty')</th></tr></thead><tbody id="ws_send_rows"></tbody></table>
        <div class="form-group"><label for="ws_snote">@lang('wardstock.note')</label><input type="text" class="form-control" id="ws_snote" maxlength="400"></div>
        <p class="ws-err" role="alert"></p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary ws-save">@lang('messages.save')</button></div>
</form></div></div></div>

<div class="modal fade ws-win" id="ws_back" tabindex="-1" role="dialog" aria-labelledby="ws_back_t"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_back_t">@lang('wardstock.w_back')</h4></div>
    <div class="modal-body">
        <div class="form-group"><span class="ws-l">@lang('wardstock.back_why')</span><div class="mc-ch">@foreach ($S::BACK_WHY as $k)<label><input type="radio" name="b_why" value="{{ $k }}"> @lang('wardstock.why_' . $k)</label>@endforeach</div></div>
        <table class="table table-condensed ws-t stack"><thead><tr><th>@lang('wardstock.col_item')</th><th>@lang('wardstock.batch')</th><th class="num">@lang('wardstock.qty')</th></tr></thead><tbody id="ws_back_rows"></tbody></table>
        <div class="form-group"><label for="ws_bnote">@lang('wardstock.note')</label><input type="text" class="form-control" id="ws_bnote" maxlength="400"></div>
        <p class="ws-err" role="alert"></p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary ws-save">@lang('wardstock.b_back')</button></div>
</form></div></div></div>

<div class="modal fade ws-win" id="ws_out" tabindex="-1" role="dialog" aria-labelledby="ws_out_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_out_t">@lang('wardstock.w_take_out')</h4></div>
    <div class="modal-body">
        <p><b class="ws-item"></b></p>
        <div class="form-group"><label for="ws_obatch">@lang('wardstock.batch')</label><select class="form-control" id="ws_obatch"></select></div>
        <div class="form-group"><label for="ws_oqty">@lang('wardstock.qty')</label><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty" id="ws_oqty"></div>
        <div class="form-group"><span class="ws-l">@lang('wardstock.reason')</span><div class="mc-ch">@foreach ($S::TAKE_OUT as $k)<label><input type="radio" name="o_reason" value="{{ $k }}"> @lang('wardstock.r_' . $k)</label>@endforeach</div></div>
        <div class="form-group"><label for="ws_onote">@lang('wardstock.note')</label><input type="text" class="form-control" id="ws_onote" maxlength="400"></div>
        <p class="ws-err" role="alert"></p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-danger ws-save">@lang('wardstock.b_take_out')</button></div>
</form></div></div></div>

<div class="modal fade ws-win" id="ws_loan_back" tabindex="-1" role="dialog" aria-labelledby="ws_lb_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_lb_t">@lang('wardstock.w_loan_back')</h4></div>
    <div class="modal-body">
        <p><b class="ws-item"></b></p>
        <div class="form-group"><label for="ws_lbqty">@lang('wardstock.how_many_back')</label><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty" id="ws_lbqty"></div>
        <div class="form-group"><label for="ws_lbexp">@lang('wardstock.expiry_brought')</label><input type="date" class="form-control" id="ws_lbexp" style="max-width:220px"></div>
        <p class="ws-err" role="alert"></p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary ws-save">@lang('messages.save')</button></div>
</form></div></div></div>

<div class="modal fade ws-win" id="ws_loan_bill" tabindex="-1" role="dialog" aria-labelledby="ws_lbl_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_lbl_t">@lang('wardstock.w_loan_bill')</h4></div>
    <div class="modal-body">
        <p><b class="ws-item"></b><br><small class="ws-mute ws-price"></small></p>
        <div class="form-group"><label for="ws_lbilq">@lang('wardstock.how_many_bill')</label><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty" id="ws_lbilq"></div>
        <p class="ws-err" role="alert"></p>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary ws-save">@lang('wardstock.put_on_bill')</button></div>
</form></div></div></div>

<div class="modal fade ws-win" id="ws_cancel" tabindex="-1" role="dialog" aria-labelledby="ws_cancel_t"><div class="modal-dialog" role="document"><div class="modal-content">
    <form method="POST" action="" class="ws-plain">@csrf
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_cancel_t">@lang('wardstock.call_off') <span class="ws-item"></span></h4></div>
    <div class="modal-body"><div class="form-group"><label for="ws_cwhy">@lang('wardstock.why_call_off')</label><input type="text" class="form-control" id="ws_cwhy" name="why" maxlength="300" required minlength="3"></div></div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-danger">@lang('wardstock.call_off')</button></div>
    </form>
</div></div></div>

<script>
(function () {
    var BASE = @json(url('ward-stock')), WARD = {{ (int) $w->id }}, CSRF = @json(csrf_token()), T = @json(__('wardstock.js')), L = {!! json_encode(['bill' => __('wardstock.how_bill'), 'lend' => __('wardstock.how_lend'), 'free' => __('wardstock.how_free'), 'add' => __('wardstock.add_item'), 'any' => __('wardstock.batch_any'), 'of' => __('wardstock.batch_of'), 'nodate' => __('wardstock.batch_none'), 'total' => __('wardstock.total_bill'), 'price' => __('wardstock.price_now'), 'here' => __('wardstock.no_patients'), 'left' => __('wardstock.in_cupboard'), 'allergy' => __('wardstock.allergic_to')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
    var ITEMS = @json($items_js), PTS = @json($pts_js), SYM = @json(session('currency.symbol')), now = {};
    var byV = {}; ITEMS.forEach(function (i) { byV[i.v] = i; });
    function el(id) { return document.getElementById(id); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function num(v) { v = parseFloat(String(v || '').replace(',', '.')); return isNaN(v) ? 0 : v; }
    function money(n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',') + ' ' + SYM; }
    function token() { return Date.now().toString(36) + Math.random().toString(36).slice(2, 12); }
    function say(w, t) { w.querySelector('.ws-err').textContent = t || ''; var b = w.querySelector('.ws-save'); if (t && b) { setTimeout(function () { b.disabled = false; }, 0); } }
    function val(w, n) { var r = w.querySelector('[name="' + n + '"]:checked'); return r ? r.value : ''; }

    // ---- use for a patient
    function ptRow(p, name) { return '<label><input type="radio" name="' + name + '" value="' + p.id + '"><span>' + esc(p.name) + (p.file ? ' <small>· ' + esc(p.file) + '</small>' : '') + (p.place ? '<br><small>' + esc(p.place) + '</small>' : '') + (p.allergy ? '<br><small style="color:#b42318;font-weight:700"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ' + esc(L.allergy.replace(':what', p.allergy)) + '</small>' : '') + '</span></label>'; }
    function addLine(v) {
        var i = byV[v]; if (!i || el('ws_l_' + v)) { if (el('ws_l_' + v)) { el('ws_l_' + v).querySelector('input').focus(); } return; }
        var d = document.createElement('div'); d.className = 'ws-line'; d.id = 'ws_l_' + v; d.dataset.v = v;
        var hows = i.bill ? ['bill', 'lend'] : ['free', 'lend'];
        d.innerHTML = '<div class="n">' + esc(i.name) + '<small>' + esc(L.left.replace(':n', i.usable + (i.unit ? ' ' + i.unit : ''))) + (i.bill ? ' · ' + money(i.price) + ' ' + esc(T.each) : '') + '</small></div>'
            + '<input type="number" inputmode="decimal" min="0" step="any" class="form-control" value="1" aria-label="' + esc(i.name) + '">'
            + '<select class="form-control how" aria-label="' + esc(i.name) + '">' + hows.map(function (h) { return '<option value="' + h + '">' + esc(L[h]) + '</option>'; }).join('') + '</select>'
            + '<button type="button" class="btn btn-default rm" aria-label="' + esc(T.remove) + '" title="' + esc(T.remove) + '">&times;</button>';
        el('ws_lines').appendChild(d); total(); d.querySelector('input').focus();
    }
    function lines() { return [].map.call(document.querySelectorAll('#ws_lines .ws-line'), function (d) { return { v: d.dataset.v, qty: d.querySelector('input').value, how: d.querySelector('select').value }; }); }
    function total() {
        var t = 0; lines().forEach(function (l) { if (l.how === 'bill') { t += num(l.qty) * byV[l.v].price; } });
        el('ws_total').textContent = t > 0 ? L.total.replace(':total', money(t)) : '';
    }
    var timer;
    el('ws_psearch').addEventListener('input', function () {
        clearTimeout(timer); var q = this.value.trim(), box = el('ws_pfound');
        if (q.length < 2) { box.innerHTML = ''; return; }
        box.innerHTML = '<small class="ws-mute">' + esc(T.searching) + '</small>';
        timer = setTimeout(function () {
            fetch(BASE + '/patients?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (list) {
                box.innerHTML = list.length ? list.map(function (p) { return ptRow(p, 'pt'); }).join('') : '<small class="ws-mute">' + esc(T.none_found) + '</small>';
            });
        }, 300);
    });
    el('ws_add').addEventListener('change', function () { if (this.value) { addLine(this.value); } this.value = ''; });
    el('ws_lines').addEventListener('input', total); el('ws_lines').addEventListener('change', total);
    el('ws_lines').addEventListener('click', function (e) { var b = e.target.closest('.rm'); if (b) { b.closest('.ws-line').remove(); total(); } });

    // ---- ask the pharmacy: what is low is filled in
    function askRow(i, q) {
        return '<tr data-v="' + i.v + '"><td class="nm">' + esc(i.name) + '</td><td class="num" data-l="' + esc(@json(__('wardstock.col_have'))) + '">' + esc(i.have) + ' <small>' + esc(i.unit || '') + '</small></td><td class="num" data-l="' + esc(@json(__('wardstock.col_keep'))) + '">' + (i.keep || '—') + '</td>'
            + '<td class="num" data-l="' + esc(@json(__('wardstock.qty'))) + '"><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty" style="display:inline-block" value="' + (q || '') + '" aria-label="' + esc(i.name) + '"></td></tr>';
    }
    var ptimer;
    el('ws_ask_find').addEventListener('input', function () {
        clearTimeout(ptimer); var q = this.value.trim(), box = el('ws_ask_found');
        if (q.length < 2) { box.innerHTML = ''; return; }
        ptimer = setTimeout(function () {
            fetch(BASE + '/products?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (list) {
                box.innerHTML = list.map(function (p) { return '<label><input type="radio" name="ap" value="' + p.id + '" data-name="' + esc(p.name) + '"><span>' + esc(p.name) + '</span></label>'; }).join('');
            });
        }, 300);
    });
    el('ws_ask_found').addEventListener('change', function (e) {
        var r = e.target; if (r.name !== 'ap') { return; }
        if (!document.querySelector('#ws_ask_rows tr[data-v="' + r.value + '"]')) { el('ws_ask_rows').insertAdjacentHTML('afterbegin', askRow({ v: r.value, name: r.dataset.name, have: 0, keep: 0, unit: '' }, 1)); }
        el('ws_ask_found').innerHTML = ''; el('ws_ask_find').value = ''; document.querySelector('#ws_ask_rows tr[data-v="' + r.value + '"] input').focus();
    });

    function batchOptions(i, any) {
        return (any ? '<option value="">' + esc(L.any) + '</option>' : '') + (i.batches || []).map(function (b) { return '<option value="' + b.id + '"' + (b.past ? ' data-past="1"' : '') + '>' + esc(b.exp ? L.of.replace(':date', b.exp).replace(':n', b.n) : L.nodate.replace(':n', b.n)) + '</option>'; }).join('');
    }

    function open(b) {
        var k = b.dataset.ws, w = el('ws_' + k), f = w.querySelector('form'); now = { k: k, token: token(), x: b.dataset.x ? JSON.parse(b.dataset.x) : null };
        if (f && !f.classList.contains('ws-plain')) { f.reset(); say(w, ''); var s = w.querySelector('.ws-save'); if (s) { s.disabled = false; } }
        if (k === 'use') {
            el('ws_pts').innerHTML = PTS.length ? PTS.map(function (p) { return ptRow(p, 'pt'); }).join('') : '<small class="ws-mute">' + esc(L.here) + '</small>';
            el('ws_pfound').innerHTML = ''; el('ws_lines').innerHTML = ''; w.querySelector('.ws-ask').style.display = 'none';
            el('ws_add').innerHTML = '<option value="">' + esc(L.add) + '</option>' + ITEMS.filter(function (i) { return i.usable > 0; }).map(function (i) { return '<option value="' + i.v + '">' + esc(i.name) + ' (' + i.usable + ')</option>'; }).join('');
            if (b.dataset.v) { addLine(b.dataset.v); } total();
        }
        if (k === 'ask') {
            var rows = ITEMS.slice().sort(function (a, c) { return (c.ask > 0) - (a.ask > 0); });
            el('ws_ask_rows').innerHTML = rows.map(function (i) { return askRow(i, i.ask); }).join(''); el('ws_ask_found').innerHTML = '';
        }
        if (k === 'send') { el('ws_send_rows').innerHTML = ITEMS.filter(function (i) { return i.usable > 0; }).map(function (i) { return '<tr data-v="' + i.v + '"><td class="nm">' + esc(i.name) + '</td><td class="num">' + i.usable + '</td><td class="num"><input type="number" inputmode="decimal" min="0" step="any" max="' + i.usable + '" class="form-control ws-qty" style="display:inline-block" aria-label="' + esc(i.name) + '"></td></tr>'; }).join(''); }
        if (k === 'back') { el('ws_back_rows').innerHTML = ITEMS.filter(function (i) { return i.have > 0; }).map(function (i) { return '<tr data-v="' + i.v + '"><td class="nm">' + esc(i.name) + ' <small class="ws-mute">(' + i.have + ')</small></td><td><select class="form-control" aria-label="' + esc(i.name) + '">' + batchOptions(i, true) + '</select></td><td class="num"><input type="number" inputmode="decimal" min="0" step="any" max="' + i.have + '" class="form-control ws-qty" style="display:inline-block" aria-label="' + esc(i.name) + '"></td></tr>'; }).join(''); }
        if (k === 'out') {
            var i = byV[b.dataset.v]; now.v = i.v; w.querySelector('.ws-item').textContent = i.name + ' (' + i.have + ')';
            var bs = el('ws_obatch'); bs.innerHTML = batchOptions(i, true);
            if (b.dataset.reason) { var past = bs.querySelector('[data-past]'); if (past) { bs.value = past.value; } w.querySelector('[name=o_reason][value=' + b.dataset.reason + ']').checked = true; }
            var opt = bs.selectedOptions[0]; var m = opt && opt.value ? /\((\d+(?:\.\d+)?)\)/.exec(opt.textContent) : null; el('ws_oqty').value = m ? m[1] : '';
        }
        if (k === 'loan_back' || k === 'loan_bill') {
            w.querySelector('.ws-item').textContent = now.x.who + ' · ' + now.x.name;
            if (k === 'loan_back') { el('ws_lbqty').value = now.x.owed; } else { el('ws_lbilq').value = now.x.owed; w.querySelector('.ws-price').textContent = L.price.replace(':price', money(now.x.price)); }
        }
        if (k === 'cancel') { f.action = BASE + '/requests/' + b.dataset.id + '/cancel'; w.querySelector('.ws-item').textContent = b.dataset.ref; el('ws_cwhy').value = ''; }
        $(w).modal('show');
    }
    document.addEventListener('click', function (e) { var b = e.target.closest('[data-ws]'); if (b && !b.closest('.ws-win')) { e.preventDefault(); open(b); } });
    el('ws_obatch').addEventListener('change', function () { var o = this.selectedOptions[0], m = o && o.value ? /\((\d+(?:\.\d+)?)\)/.exec(o.textContent) : null; if (m) { el('ws_oqty').value = m[1]; } });

    function send(w, url, fd) {
        var b = w.querySelector('.ws-save'); if (b.disabled) { return; } b.disabled = true; say(w, ''); fd.append('_token', CSRF);
        fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (j.success) { location.reload(); return; }
                if (j.ask && w.querySelector('.ws-ask')) { var a = w.querySelector('.ws-ask'); a.style.display = ''; a.querySelector('.msgs').innerHTML = j.ask.map(esc).join('<br>'); a.querySelector('input').focus(); say(w, ' '); return; }
                say(w, j.msg);
            })
            .catch(function () { say(w, @json(__('messages.something_went_wrong'))); });
    }
    function rowsQty(tb, name, fd) { var n = 0; [].forEach.call(el(tb).querySelectorAll('tr'), function (tr) { var v = tr.querySelector('input').value; if (num(v) > 0) { fd.append(name + '[' + tr.dataset.v + ']', v); n++; } }); return n; }

    document.addEventListener('submit', function (e) {
        var w = e.target.closest('.ws-win'); if (!w || e.target.classList.contains('ws-plain')) { return; }
        e.preventDefault(); e.stopImmediatePropagation(); var fd = new FormData(), k = now.k;
        if (k === 'use') {
            var p = val(w, 'pt'), ls = lines().filter(function (l) { return num(l.qty) > 0; });
            if (!p) { return say(w, T.need_patient); }
            if (!ls.length) { return say(w, T.need_item); }
            for (var i = 0; i < ls.length; i++) { if (num(ls[i].qty) > byV[ls[i].v].usable) { return say(w, T.more_than.replace(':item', byV[ls[i].v].name).replace(':n', byV[ls[i].v].usable)); } }
            fd.append('contact_id', p); ls.forEach(function (l, j) { fd.append('lines[' + j + '][v]', l.v); fd.append('lines[' + j + '][qty]', l.qty); fd.append('lines[' + j + '][how]', l.how); });
            fd.append('ago', el('ws_when').value); fd.append('note', el('ws_unote').value); fd.append('why', el('ws_why').value); fd.append('token', now.token);
            return send(w, BASE + '/' + WARD + '/use', fd);
        }
        if (k === 'ask') {
            if (!rowsQty('ws_ask_rows', 'qty', fd)) { return say(w, T.need_item); }
            fd.append('urgent', el('ws_urgent').checked ? 1 : 0); fd.append('note', el('ws_anote').value); fd.append('token', now.token);
            return send(w, BASE + '/' + WARD + '/ask', fd);
        }
        if (k === 'send') {
            if (!el('ws_to').value) { return say(w, T.need_ward); }
            if (!rowsQty('ws_send_rows', 'qty', fd)) { return say(w, T.need_item); }
            fd.append('to', el('ws_to').value); fd.append('note', el('ws_snote').value); fd.append('token', now.token);
            return send(w, BASE + '/' + WARD + '/send', fd);
        }
        if (k === 'back') {
            if (!val(w, 'b_why')) { return say(w, T.need_why); }
            var n = 0; [].forEach.call(el('ws_back_rows').querySelectorAll('tr'), function (tr) { var q = tr.querySelector('input').value; if (num(q) > 0) { fd.append('lines[' + n + '][v]', tr.dataset.v); fd.append('lines[' + n + '][qty]', q); fd.append('lines[' + n + '][batch]', tr.querySelector('select').value); n++; } });
            if (!n) { return say(w, T.need_item); }
            fd.append('why', val(w, 'b_why')); fd.append('note', el('ws_bnote').value); fd.append('token', now.token);
            return send(w, BASE + '/' + WARD + '/back', fd);
        }
        if (k === 'out') {
            if (!val(w, 'o_reason')) { return say(w, T.need_why); }
            fd.append('v', now.v); fd.append('qty', el('ws_oqty').value); fd.append('batch', el('ws_obatch').value); fd.append('reason', val(w, 'o_reason')); fd.append('note', el('ws_onote').value);
            return send(w, BASE + '/' + WARD + '/take-out', fd);
        }
        if (k === 'loan_back') { fd.append('qty', el('ws_lbqty').value); fd.append('expiry', el('ws_lbexp').value); return send(w, BASE + '/loans/' + now.x.id + '/back', fd); }
        if (k === 'loan_bill') { fd.append('qty', el('ws_lbilq').value); return send(w, BASE + '/loans/' + now.x.id + '/bill', fd); }
    }, true);

    // from a patient's stay: the window open, the patient chosen
    var want = new URLSearchParams(location.search).get('use');
    if (want) {
        window.addEventListener('load', function () {
            var bb = el('ws_b_use'); if (!bb) { return; } open(bb);
            var r = document.querySelector('#ws_pts input[value="' + want + '"]'); if (r) { r.checked = true; }
            history.replaceState(null, '', location.pathname + '?ward=' + WARD);
        });
    }
})();
</script>
