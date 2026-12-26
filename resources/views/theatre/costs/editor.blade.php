{{-- PosInnova: the lines of a kit, to write. Goes inside a form.th-form (sent as JSON in "lines").
     $rows: [['v', 'name', 'qty', 'price' (typed, not sold here), 'words' (price, sold here)], ...] --}}
<div class="kx" id="kx" data-url="{{ url('theatre/items') }}">
    <input type="hidden" name="lines" value="">
    <div class="kx-find">
        <label for="kx_q">@lang('opcost.add_item')</label>
        <input type="text" id="kx_q" class="form-control" maxlength="150" placeholder="@lang('opcost.find_ph')" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="kx_list">
        <div id="kx_list" class="kx-list" role="listbox" style="display:none"></div>
    </div>
    <div class="kx-rows" id="kx_rows"></div>
    <p class="mc-mute" id="kx_none" style="display:none">@lang('opcost.kit_none')</p>
</div>
<style>
    .kx-find { position: relative; margin-bottom: 10px; } .kx-list { position: absolute; left: 0; right: 0; top: 100%; z-index: 30; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; box-shadow: 0 8px 24px rgba(15,23,42,.16); max-height: 300px; overflow: auto; }
    .kx-list button { display: flex; gap: 10px; width: 100%; text-align: left; background: none; border: 0; border-bottom: 1px solid #eef2f6; padding: 11px 13px; min-height: 44px; font-size: 15px; } .kx-list button span:first-child { flex: 1 1 auto; } .kx-list button:hover, .kx-list button:focus, .kx-list button.on { background: #ecfeff; outline: none; }
    .kx-row { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; border-top: 1px solid #eef2f6; padding: 9px 0; } .kx-row .nm { flex: 1 1 220px; min-width: 0; overflow-wrap: anywhere; font-weight: 600; } .kx-row .nm small { display: block; font-weight: 400; color: #4b5563; font-size: 13px; }
    .kx-row input { min-height: 40px; } .kx-row .q { width: 86px; } .kx-row .p { width: 120px; } .kx-row .btn { min-height: 40px; min-width: 42px; }
    @media (max-width: 600px) { .kx-row .nm { flex-basis: 140px; } .kx-row .q { width: 70px; } .kx-row .p { width: 110px; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var box = document.getElementById('kx'), rows = document.getElementById('kx_rows'), q = document.getElementById('kx_q'), list = document.getElementById('kx_list'), hidden = box.querySelector('[name=lines]'), timer, seq = 0;
    var T = {!! json_encode(['many' => __('opcost.how_many'), 'remove' => __('opcost.remove'), 'not_sold' => __('opcost.not_sold'), 'price' => __('opcost.price_one'), 'as' => __('opcost.as_written', ['name' => '%n'])], JSON_HEX_TAG) !!};
    function el(t, c, x) { var e = document.createElement(t); if (c) { e.className = c; } if (x !== undefined) { e.textContent = x; } return e; }
    function keep() {
        var out = [].map.call(rows.children, function (r) { return { v: r.dataset.v || '', name: r.dataset.name, qty: r.querySelector('.q').value, price: r.querySelector('.p') ? r.querySelector('.p').value : '' }; });
        hidden.value = JSON.stringify(out); document.getElementById('kx_none').style.display = out.length ? 'none' : '';
    }
    function add(d, focus) {
        var same = [].filter.call(rows.children, function (r) { return d.v ? r.dataset.v === String(d.v) : (!r.dataset.v && r.dataset.name.toLowerCase() === d.name.toLowerCase()); })[0];
        if (same) { same.querySelector('.q').focus(); same.querySelector('.q').select(); return; }
        var r = el('div', 'kx-row'); r.dataset.v = d.v || ''; r.dataset.name = d.name;
        var n = el('div', 'nm', d.name); n.appendChild(el('small', '', d.v ? (d.words || '') : T.not_sold)); r.appendChild(n);
        if (!d.v) { var p = el('input', 'form-control p'); p.type = 'text'; p.inputMode = 'decimal'; p.placeholder = T.price; p.setAttribute('aria-label', T.price + ': ' + d.name); p.maxLength = 14; p.value = d.price || ''; r.appendChild(p); }
        var i = el('input', 'form-control q'); i.type = 'text'; i.inputMode = 'decimal'; i.maxLength = 8; i.value = d.qty || 1; i.setAttribute('aria-label', T.many + ': ' + d.name); r.appendChild(i);
        var x = el('button', 'btn btn-default'); x.type = 'button'; x.title = T.remove; x.setAttribute('aria-label', T.remove + ': ' + d.name); x.innerHTML = '<i class="fas fa-times" aria-hidden="true"></i>'; x.onclick = function () { r.remove(); keep(); }; r.appendChild(x);
        rows.appendChild(r); keep(); if (focus) { i.focus(); i.select(); }
    }
    function close() { list.style.display = 'none'; q.setAttribute('aria-expanded', 'false'); }
    function show(items, typed) {
        list.innerHTML = '';
        items.map(function (d) { return { v: d.id, name: d.name, words: d.words }; }).concat([{ name: typed, own: 1 }]).forEach(function (d) {
            var b = el('button', ''); b.type = 'button'; b.setAttribute('role', 'option'); b.appendChild(el('span', '', d.own ? T.as.replace('%n', typed) : d.name)); if (d.words) { b.appendChild(el('span', 'mc-mute', d.words)); }
            b.onclick = function () { close(); q.value = ''; add(d, true); }; list.appendChild(b);
        });
        list.style.display = ''; q.setAttribute('aria-expanded', 'true');
    }
    q.addEventListener('input', function () {
        clearTimeout(timer); var t = q.value.trim(), n = ++seq; if (t.length < 2) { close(); return; }
        timer = setTimeout(function () { fetch(box.dataset.url + '?q=' + encodeURIComponent(t), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) { if (n === seq) { show(d, t); } }).catch(function () { if (n === seq) { show([], t); } }); }, 250);
    });
    q.addEventListener('keydown', function (e) {
        var b = list.querySelectorAll('button'), on = [].indexOf.call(b, list.querySelector('.on'));
        if (e.key === 'Enter') { e.preventDefault(); if (list.style.display !== 'none' && b.length) { b[on < 0 ? 0 : on].click(); } }
        else if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && b.length) { e.preventDefault(); if (on >= 0) { b[on].classList.remove('on'); } on = (on + (e.key === 'ArrowDown' ? 1 : -1) + b.length) % b.length; b[on].classList.add('on'); b[on].scrollIntoView({ block: 'nearest' }); }
        else if (e.key === 'Escape') { close(); }
    });
    document.addEventListener('click', function (e) { if (!e.target.closest('.kx-find')) { close(); } });
    rows.addEventListener('input', keep);
    rows.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); q.focus(); } });
    {!! json_encode(array_values($rows), JSON_HEX_TAG | JSON_HEX_AMP) !!}.forEach(function (d) { add(d); }); keep();
});
</script>
