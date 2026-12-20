{{--
    PosInnova: "Other price for this patient" (App\Utils\PatientPrice), for whoever holds clinic.patient_price.
    Any ticked box carrying data-pp-fee (a procedure, a lab test, a scan with its clinic price) gets a small line under it;
    "Other price for this patient" opens the price and the reason. Closed, nothing is sent and the clinic's price is billed.
    Sends pp[kind][id] and ppr[kind][id]; kind = proc | lab | imaging from the box's name. Included once per page.
--}}
@if (\App\Utils\PatientPrice::canSet())
@php
    $pp_old = ['fee' => (array) old('pp', []), 'why' => (array) old('ppr', [])];
    $pp_L = ['clinic' => __('pprice.row_clinic', ['amount' => '{a}']), 'free' => __('pprice.row_free'), 'change' => __('pprice.row_change'),
        'label' => __('pprice.label'), 'why' => __('pprice.why_ph'), 'less' => __('pprice.less', ['amount' => '{a}']), 'more' => __('pprice.more', ['amount' => '{a}']),
        'made_free' => __('pprice.made_free'), 'back' => __('pprice.back'), 'told' => __('pprice.told')];
@endphp
<style>
    .pp-row { font-size:12.5px; color:#475467; margin:-2px 0 8px 20px; }
    .pp-row a { cursor:pointer; }
    .pp-edit { display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin-top:4px; padding:6px 8px; border:1px dashed #c4b5fd; border-radius:8px; background:#faf5ff; }
    .pp-edit .pp-l { font-weight:600; color:#5b21b6; width:100%; margin:0; }
    .pp-edit .pp-fee { width:120px; }
    .pp-edit .pp-why { flex:1 1 200px; min-width:0; }
    .pp-edit .pp-diff { width:100%; font-weight:600; }
    .pp-edit .pp-diff.less { color:#b42318; } .pp-edit .pp-diff.more { color:#067647; }
    .pp-edit .pp-told { width:100%; color:#667085; }
    .pp-row[hidden], .pp-edit[hidden], .pp-show[hidden] { display:none !important; }
</style>
<script>
(function () {
    var L = @json($pp_L), OLD = @json($pp_old);
    var KIND = { 'proc_ids[]': 'proc', 'lab_test_ids[]': 'lab', 'imaging_catalogue_ids[]': 'imaging' };
    function money(v) {
        v = Number(v) || 0;
        return (typeof __currency_trans_from_en === 'function') ? __currency_trans_from_en(v, true) : v.toLocaleString();
    }
    function el(tag, cls, html) { var e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; }
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function outside(cb) { var box = cb.closest('.checkbox'); var o = box && box.querySelector('.out-tick-box'); return !!(o && o.checked); }

    function build(cb, k, id, list) {
        var row = el('div', 'pp-row'); row.id = 'pp_' + k + '_' + id;
        var show = el('span', 'pp-show');
        if (k !== 'proc') show.appendChild(document.createTextNode((list > 0 ? L.clinic.replace('{a}', money(list)) : L.free) + ' · '));
        var open = el('a', 'pp-open', '<i class="fas fa-tag"></i> ' + esc(L.change)); open.href = '#';
        show.appendChild(open); row.appendChild(show);
        var ed = el('div', 'pp-edit'); ed.hidden = true;
        ed.appendChild(el('label', 'pp-l', esc(L.label)));
        var fee = el('input', 'form-control input-sm pp-fee'); fee.type = 'number'; fee.min = '0'; fee.step = 'any'; fee.name = 'pp[' + k + '][' + id + ']'; fee.value = list;
        var why = el('input', 'form-control input-sm pp-why'); why.type = 'text'; why.maxLength = 255; why.name = 'ppr[' + k + '][' + id + ']'; why.placeholder = L.why;
        var back = el('a', 'pp-back', esc(L.back)); back.href = '#';
        ed.appendChild(fee); ed.appendChild(why); ed.appendChild(back);
        ed.appendChild(el('small', 'pp-diff')); ed.appendChild(el('small', 'pp-told', esc(L.told)));
        row.appendChild(ed);
        var lab = cb.closest('label'); (lab || cb).insertAdjacentElement('afterend', row);

        function diff() {
            var d = ed.querySelector('.pp-diff'), v = fee.value.trim(), n = Number(v);
            d.className = 'pp-diff'; d.textContent = ''; why.required = false;
            if (v === '' || isNaN(n)) return;
            if (Math.abs(n - list) < 0.005) return;
            why.required = true;
            if (n <= 0) { d.textContent = L.made_free; d.className += ' less'; }
            else if (n < list) { d.textContent = L.less.replace('{a}', money(list - n)); d.className += ' less'; }
            else { d.textContent = L.more.replace('{a}', money(n - list)); d.className += ' more'; }
        }
        function setOpen(on) {
            ed.hidden = !on; show.hidden = on;
            fee.disabled = why.disabled = !on;
            if (!on) { fee.value = list; why.value = ''; }
            diff();
        }
        open.addEventListener('click', function (e) { e.preventDefault(); setOpen(true); fee.focus(); fee.select(); });
        back.addEventListener('click', function (e) { e.preventDefault(); setOpen(false); });
        fee.addEventListener('input', diff);
        row.ppOpen = setOpen;

        // the form came back refused: what was typed
        var of = (OLD.fee[k] || {})[id], ow = (OLD.why[k] || {})[id];
        if (of !== undefined && of !== null && String(of) !== '') {
            setOpen(true); fee.value = of; why.value = ow || ''; diff();
        } else {
            setOpen(false);
        }
        return row;
    }

    function sync(cb) {
        var k = KIND[cb.name]; if (!k) return;
        var id = cb.value, list = Number(cb.getAttribute('data-pp-fee')) || 0;
        var row = document.getElementById('pp_' + k + '_' + id);
        var on = cb.checked && !cb.disabled && !outside(cb);
        if (!row) { if (!on) return; row = build(cb, k, id, list); }
        row.hidden = !on;
        row.querySelectorAll('input').forEach(function (i) { i.disabled = !on || row.querySelector('.pp-edit').hidden; });
    }
    function all() { document.querySelectorAll('input[data-pp-fee]').forEach(sync); }

    document.addEventListener('change', function (e) {
        var t = e.target;
        if (t.matches && t.matches('input[data-pp-fee]')) sync(t);
        else if (t.classList && t.classList.contains('out-tick-box')) { var b = t.closest('.checkbox'); var cb = b && b.querySelector('input[data-pp-fee]'); if (cb) sync(cb); }
    });
    // boxes ticked by a script (the test search ticks them): look again after each click
    document.addEventListener('click', function () { setTimeout(all, 50); });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', all); else all();
})();
</script>
@endif
