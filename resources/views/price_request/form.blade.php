@extends('layouts.app')
@section('title', $pr ? __('rfq.edit_title', ['ref' => $pr->ref_no]) : __('rfq.new_title'))

@section('content')
@include('price_request.partials.styles')
@php
    $bid = (int) session('user.business_id');
    // the lines to show: what was typed (after a refusal), else the saved ones, else the requisition's
    $old = old('lines');
    $src = [];
    if (is_array($old)) {
        $src = array_values($old);
    } elseif ($pr) {
        foreach ($pr->lines as $l) {
            $src[] = ['variation_id' => $l->variation_id, 'name' => $l->name, 'sub_unit_id' => $l->sub_unit_id, 'unit_name' => $l->unit_name,
                'quantity' => \App\Utils\PriceRequests::qty($l->quantity), 'description' => $l->description, 'requisition_line_id' => $l->requisition_line_id];
        }
    } elseif ($prefill) {
        $src = $prefill['lines'];
    }
    $loc0 = old('location_id', $pr ? $pr->location_id : ($prefill['location_id'] ?? (count($locations) === 1 ? collect($locations)->keys()->first() : null)));
    $known = collect((new \App\Utils\PurchaseAssistant())->items($bid, array_filter(array_column($src, 'variation_id')), (int) $loc0))->keyBy('vid');
    $lines = [];
    foreach ($src as $l) {
        $vid = (int) ($l['variation_id'] ?? 0);
        $it = $vid ? ($known[$vid] ?? null) : null;
        $lines[] = ['variation_id' => $vid ?: null, 'name' => $it['name'] ?? ($l['name'] ?? ''), 'units' => $it['units'] ?? [], 'stock' => $it['stock'] ?? null,
            'sub_unit_id' => $l['sub_unit_id'] ?? ($it['unit_id'] ?? null), 'unit_name' => $l['unit_name'] ?? '', 'quantity' => $l['quantity'] ?? '',
            'description' => $l['description'] ?? '', 'requisition_line_id' => $l['requisition_line_id'] ?? null];
    }
    $sups = old('suppliers');
    if (! is_array($sups)) {
        $sups = $pr ? $pr->suppliers->map(fn ($s) => ['id' => $s->id, 'contact_id' => $s->contact_id, 'name' => $s->name, 'phone' => $s->phone, 'email' => $s->email])->all() : [];
    }
    $sups = array_values($sups);
    $deadline = old('deadline', $pr && $pr->deadline ? $pr->deadline->format('Y-m-d\TH:i') : now()->addDays(3)->setTime(18, 0)->format('Y-m-d\TH:i'));
    $J = fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    $req0 = old('requisition_id', $pr ? $pr->requisition_id : ($prefill['id'] ?? null));
@endphp
<section class="content rq" id="rq_form_page">
    <div class="rq-head">
        <div>
            <h1><i class="fas fa-file-invoice-dollar" style="color:#1570ef;"></i> {{ $pr ? __('rfq.edit_title', ['ref' => $pr->ref_no]) : __('rfq.new_title') }}</h1>
            <p>{{ __('rfq.form_lead') }}</p>
        </div>
        <div class="rq-acts"><a href="{{ $pr ? url('price-requests/'.$pr->id) : url('price-requests') }}" class="rq-btn">{{ __('rfq.back') }}</a></div>
    </div>
    @if ($pr && $pr->status === 'waiting')
        <div class="rq-note amber">{{ __('rfq.edit_waiting') }}</div>
    @endif

    <form method="POST" action="{{ $pr ? url('price-requests/'.$pr->id) : url('price-requests') }}" id="rq_form" autocomplete="off">
        @csrf
        @if ($pr) @method('PUT') @endif
        <input type="hidden" name="requisition_id" id="rq_requisition_id" value="{{ $req0 }}">

        <div class="rq-card">
            <h3><span class="rq-n">1</span> {{ __('rfq.f_about') }}</h3>
            <div class="rq-grid">
                <div class="rq-f"><label for="rq_title">{{ __('rfq.f_title') }}</label>
                    <input class="rq-in" id="rq_title" name="title" maxlength="180" value="{{ old('title', $pr->title ?? '') }}" placeholder="{{ __('rfq.f_title_ph') }}"></div>
                <div class="rq-f"><label for="rq_location">{{ __('rfq.f_location') }}</label>
                    <select class="rq-in" id="rq_location" name="location_id">
                        @if (count($locations) > 1)<option value="">{{ __('rfq.f_location_pick') }}</option>@endif
                        @foreach ($locations as $id => $name)<option value="{{ $id }}" @selected((string) $loc0 === (string) $id)>{{ $name }}</option>@endforeach
                    </select>
                    <div class="hint">{{ __('rfq.f_location_hint') }}</div></div>
                <div class="rq-f"><label for="rq_deadline">{{ __('rfq.f_deadline') }}</label>
                    <input class="rq-in" type="datetime-local" id="rq_deadline" name="deadline" value="{{ $deadline }}" required>
                    <div class="hint">{{ __('rfq.f_deadline_hint') }}</div></div>
                <div class="rq-f"><label for="rq_lang">{{ __('rfq.f_lang') }}</label>
                    <select class="rq-in" id="rq_lang" name="lang">
                        @php $lg = old('lang', $pr->lang ?? (app()->getLocale() === 'en' ? 'en' : 'fr')); @endphp
                        <option value="fr" @selected($lg === 'fr')>Français</option><option value="en" @selected($lg === 'en')>English</option>
                    </select>
                    <div class="hint">{{ __('rfq.f_lang_hint') }}</div></div>
            </div>
            <div class="rq-f" style="margin-top:12px;"><label for="rq_notes">{{ __('rfq.f_notes') }}</label>
                <textarea class="rq-in" id="rq_notes" name="notes" rows="2" maxlength="2000" placeholder="{{ __('rfq.f_notes_ph') }}">{{ old('notes', $pr->notes ?? '') }}</textarea></div>
            <label style="display:flex;gap:8px;align-items:flex-start;margin-top:12px;font-weight:400;cursor:pointer;">
                <input type="hidden" name="allow_offers" value="0">
                <input type="checkbox" name="allow_offers" value="1" id="rq_allow_offers" style="width:20px;height:20px;margin-top:1px;" @checked(old('allow_offers', $pr ? (int) $pr->allow_offers : 1))>
                <span><b>{{ __('rfq.f_offers') }}</b><br><span class="rq-muted rq-small">{{ __('rfq.f_offers_hint') }}</span></span>
            </label>
            <label style="display:flex;gap:8px;align-items:flex-start;margin-top:12px;font-weight:400;cursor:pointer;">
                <input type="hidden" name="open_link" value="0">
                <input type="checkbox" name="open_link" value="1" id="rq_open_link" style="width:20px;height:20px;margin-top:1px;" @checked(old('open_link', $pr ? (int) $pr->open_link : 1))>
                <span><b>{{ __('rfq.f_open_link') }}</b><br><span class="rq-muted rq-small">{{ __('rfq.f_open_link_hint') }}</span></span>
            </label>
        </div>

        <div class="rq-card" id="rq_items_card">
            <h3><span class="rq-n">2</span> {{ __('rfq.f_items') }} <span class="rq-pill" id="rq_count">0</span></h3>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;margin-bottom:6px;">
                <div class="rq-search" style="flex:1;min-width:240px;">
                    <input class="rq-in" id="rq_find" placeholder="{{ __('rfq.f_find_ph') }}">
                    <div class="rq-drop" id="rq_find_drop"></div>
                </div>
                <button type="button" class="rq-btn" id="rq_add_new"><i class="fas fa-plus"></i> {{ __('rfq.f_add_new') }}</button>
                <button type="button" class="rq-btn" id="rq_add_low"><i class="fas fa-arrow-down"></i> {{ __('rfq.f_add_low') }}</button>
                @if ($requisitions->isNotEmpty())
                    <select class="rq-in" id="rq_from_req" style="width:auto;min-width:200px;">
                        <option value="">{{ __('rfq.f_from_req') }}</option>
                        @foreach ($requisitions as $rq)<option value="{{ $rq->id }}">{{ $rq->ref_no }} · {{ \Carbon\Carbon::parse($rq->transaction_date)->format('d/m/Y') }}</option>@endforeach
                    </select>
                @endif
            </div>
            <div class="rq-hint" id="rq_fill_msg" style="min-height:18px;"></div>
            <div id="rq_lines"></div>
            <div class="rq-muted" id="rq_lines_empty" style="padding:18px;text-align:center;border:1px dashed #d0d5dd;border-radius:10px;">{{ __('rfq.f_no_items') }}</div>
        </div>

        <div class="rq-card" id="rq_sup_card">
            <h3><span class="rq-n">3</span> {{ __('rfq.f_suppliers') }} <span class="rq-pill" id="rq_scount">0</span>
                <span class="rq-muted rq-small" id="rq_sup_optional" style="font-weight:400;">{{ __('rfq.f_sup_optional') }}</span></h3>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;">
                <div class="rq-search" style="flex:1;min-width:240px;">
                    <input class="rq-in" id="rq_sfind" placeholder="{{ __('rfq.f_sfind_ph') }}">
                    <div class="rq-drop" id="rq_sfind_drop"></div>
                </div>
                <button type="button" class="rq-btn" id="rq_sadd_new"><i class="fas fa-user-plus"></i> {{ __('rfq.f_sadd_new') }}</button>
            </div>
            <div class="rq-hint">{{ __('rfq.f_sup_hint') }}</div>
            <div class="rq-hint" id="rq_sup_open_hint">{{ __('rfq.f_sup_open_hint') }}</div>
            <div id="rq_sups"></div>
        </div>

        <div class="rq-foot">
            @if ($approval && ! $can_approve)<span class="rq-small rq-muted" style="margin-right:auto;"><i class="fas fa-info-circle"></i> {{ __('rfq.f_approval_hint') }}</span>@endif
            <button type="submit" name="then" value="draft" class="rq-btn" id="rq_save">{{ __('rfq.f_save') }}</button>
            <button type="submit" name="then" value="send" class="rq-btn pri" id="rq_save_send"><i class="fas fa-paper-plane"></i> {{ $approval && ! $can_approve ? __('rfq.f_save_approval') : __('rfq.f_save_send') }}</button>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
(function () {
    var T = {!! $J([
        'stock' => __('rfq.f_stock'), 'new_item' => __('rfq.f_new_item'), 'name_ph' => __('rfq.f_name_ph'), 'unit_ph' => __('rfq.f_unit_ph'),
        'qty' => __('rfq.f_qty'), 'unit' => __('rfq.f_unit'), 'desc_ph' => __('rfq.f_desc_ph'), 'remove' => __('rfq.f_remove'),
        'none_found' => __('rfq.f_none_found'), 'add_typed' => __('rfq.f_add_typed'), 'pick_loc' => __('rfq.f_pick_loc'),
        'low_none' => __('rfq.f_low_none'), 'low_all' => __('rfq.f_low_all'), 'low_added' => __('rfq.f_low_added'), 'req_added' => __('rfq.f_req_added'), 'already' => __('rfq.f_already'),
        's_name_ph' => __('rfq.f_s_name_ph'), 's_phone_ph' => __('rfq.f_s_phone_ph'), 's_email_ph' => __('rfq.f_s_email_ph'),
        's_from_contacts' => __('rfq.f_s_from_contacts'), 's_new' => __('rfq.f_s_new'), 's_none' => __('rfq.f_s_none'), 'from_req' => __('rfq.f_from_req_tag'),
        'need_item' => __('rfq.e_no_lines'),
    ]) !!};
    var lines = {!! $J($lines) !!}, sups = {!! $J($sups) !!};
    var n = 0, sn = 0;
    var box = document.getElementById('rq_lines'), sbox = document.getElementById('rq_sups');
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function count() {
        var k = box.querySelectorAll('.rq-line').length;
        document.getElementById('rq_count').textContent = k;
        document.getElementById('rq_lines_empty').style.display = k ? 'none' : '';
        document.getElementById('rq_scount').textContent = sbox.querySelectorAll('.rq-sup').length;
    }
    function has(vid) { return vid && box.querySelector('.rq-line[data-vid="' + vid + '"]'); }
    function addLine(l, focus) {
        var i = n++, isNew = !l.variation_id, units = l.units || [];
        var d = document.createElement('div');
        d.className = 'rq-row rq-line'; d.dataset.vid = l.variation_id || '';
        var unit;
        if (isNew) {
            unit = '<input class="rq-in" name="lines[' + i + '][unit_name]" value="' + esc(l.unit_name) + '" placeholder="' + esc(T.unit_ph) + '" maxlength="58" style="width:120px;">';
        } else if (units.length > 1) {
            unit = '<select class="rq-in" name="lines[' + i + '][sub_unit_id]" style="width:auto;min-width:110px;">' + units.map(function (u) {
                return '<option value="' + u.id + '"' + (String(u.id) === String(l.sub_unit_id) ? ' selected' : '') + '>' + esc(u.name) + '</option>';
            }).join('') + '</select>';
        } else {
            unit = '<input type="hidden" name="lines[' + i + '][sub_unit_id]" value="' + esc(units[0] ? units[0].id : (l.sub_unit_id || '')) + '"><span class="rq-muted" style="min-width:60px;">' + esc(units[0] ? units[0].name : l.unit_name) + '</span>';
        }
        d.innerHTML =
            '<input type="hidden" name="lines[' + i + '][variation_id]" value="' + esc(l.variation_id || '') + '">' +
            '<input type="hidden" name="lines[' + i + '][requisition_line_id]" value="' + esc(l.requisition_line_id || '') + '">' +
            '<div style="flex:2;min-width:200px;">' + (isNew
                ? '<input class="rq-in rq-lname" name="lines[' + i + '][name]" value="' + esc(l.name) + '" placeholder="' + esc(T.name_ph) + '" maxlength="185"><span class="rq-pill new" style="margin-top:4px;">' + esc(T.new_item) + '</span>'
                : '<input type="hidden" name="lines[' + i + '][name]" value="' + esc(l.name) + '"><b>' + esc(l.name) + '</b>' +
                  (l.stock !== null && l.stock !== undefined ? '<div class="rq-small rq-muted">' + esc(T.stock) + ' ' + esc(+(+l.stock).toFixed(2)) + '</div>' : '') +
                  (l.requisition_line_id ? '<span class="rq-pill">' + esc(T.from_req) + '</span>' : '')) +
            '</div>' +
            '<label class="rq-small rq-muted" style="margin:0;display:flex;align-items:center;gap:6px;">' + esc(T.qty) +
            '<input class="rq-in rq-qty" name="lines[' + i + '][quantity]" value="' + esc(l.quantity) + '" inputmode="decimal" style="width:90px;" required></label>' +
            unit +
            '<input class="rq-in" name="lines[' + i + '][description]" value="' + esc(l.description) + '" placeholder="' + esc(T.desc_ph) + '" maxlength="495" style="flex:2;min-width:180px;">' +
            '<button type="button" class="rq-x" title="' + esc(T.remove) + '" aria-label="' + esc(T.remove) + '">&times;</button>';
        d.querySelector('.rq-x').onclick = function () { d.remove(); count(); };
        box.appendChild(d);
        count();
        if (focus) { var f = d.querySelector(isNew ? '.rq-lname' : '.rq-qty'); f && f.focus(); }
    }
    function addSup(s, focus) {
        var i = sn++, d = document.createElement('div');
        d.className = 'rq-row rq-sup'; d.dataset.cid = s.contact_id || '';
        d.innerHTML =
            '<input type="hidden" name="suppliers[' + i + '][id]" value="' + esc(s.id || '') + '">' +
            '<input type="hidden" name="suppliers[' + i + '][contact_id]" value="' + esc(s.contact_id || '') + '">' +
            '<div style="flex:2;min-width:180px;"><input class="rq-in rq-sname" name="suppliers[' + i + '][name]" value="' + esc(s.name) + '" placeholder="' + esc(T.s_name_ph) + '" maxlength="185"' + (s.contact_id ? ' readonly style="background:#f9fafb;"' : '') + '>' +
            '<span class="rq-pill ' + (s.contact_id ? '' : 'new') + '" style="margin-top:4px;">' + esc(s.contact_id ? T.s_from_contacts : T.s_new) + '</span></div>' +
            '<input class="rq-in" name="suppliers[' + i + '][phone]" value="' + esc(s.phone) + '" placeholder="' + esc(T.s_phone_ph) + '" inputmode="tel" maxlength="38" style="flex:1;min-width:150px;">' +
            '<input class="rq-in" name="suppliers[' + i + '][email]" value="' + esc(s.email) + '" placeholder="' + esc(T.s_email_ph) + '" type="email" maxlength="185" style="flex:1;min-width:170px;">' +
            '<button type="button" class="rq-x" title="' + esc(T.remove) + '" aria-label="' + esc(T.remove) + '">&times;</button>';
        d.querySelector('.rq-x').onclick = function () { d.remove(); count(); };
        sbox.appendChild(d);
        count();
        if (focus) { d.querySelector(s.contact_id ? 'input[name$="[phone]"]' : '.rq-sname').focus(); }
    }
    lines.forEach(function (l) { addLine(l); });
    sups.forEach(function (s) { addSup(s); });
    count();

    function loc() { return document.getElementById('rq_location').value; }
    function finder(input, drop, url, render, pick, typed) {
        var timer = null, last = '';
        input.addEventListener('input', function () {
            clearTimeout(timer);
            var q = input.value.trim();
            if (q.length < 2) { drop.style.display = 'none'; return; }
            timer = setTimeout(function () {
                last = q;
                fetch(url(q), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.json(); }).then(function (rows) {
                        if (q !== last) { return; }
                        drop.innerHTML = '';
                        rows.forEach(function (r) {
                            var a = document.createElement('a'); a.href = '#'; a.innerHTML = render(r);
                            a.onclick = function (e) { e.preventDefault(); pick(r); input.value = ''; drop.style.display = 'none'; };
                            drop.appendChild(a);
                        });
                        if (typed) {
                            var a = document.createElement('a'); a.href = '#'; a.innerHTML = '<i class="fas fa-plus"></i> ' + esc(typed(q));
                            a.onclick = function (e) { e.preventDefault(); typed(q, true); input.value = ''; drop.style.display = 'none'; };
                            drop.appendChild(a);
                        }
                        drop.style.display = drop.children.length ? 'block' : 'none';
                    });
            }, 220);
        });
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var a = drop.querySelector('a'); a && a.click(); } });
        document.addEventListener('click', function (e) { if (!drop.contains(e.target) && e.target !== input) { drop.style.display = 'none'; } });
    }
    finder(document.getElementById('rq_find'), document.getElementById('rq_find_drop'),
        function (q) { return '{{ url('price-requests/find/products') }}?q=' + encodeURIComponent(q) + '&location_id=' + encodeURIComponent(loc()); },
        function (r) { return '<b>' + esc(r.name) + '</b><div class="s">' + esc(r.sku || '') + (r.stock !== null ? ' · ' + esc(T.stock) + ' ' + esc(+(+r.stock).toFixed(2)) : '') + '</div>'; },
        function (r) {
            if (has(r.vid)) { msg(T.already); return; }
            addLine({variation_id: r.vid, name: r.name, units: r.units, sub_unit_id: r.unit_id, stock: r.stock, quantity: ''}, true);
        },
        function (q, go) { if (!go) { return T.add_typed.replace(':name', q); } addLine({name: q, quantity: ''}, true); });
    finder(document.getElementById('rq_sfind'), document.getElementById('rq_sfind_drop'),
        function (q) { return '{{ url('price-requests/find/suppliers') }}?q=' + encodeURIComponent(q); },
        function (r) { return '<b>' + esc(r.name) + '</b><div class="s">' + esc(r.phone || '') + (r.email ? ' · ' + esc(r.email) : '') + '</div>'; },
        function (r) {
            if (sbox.querySelector('.rq-sup[data-cid="' + r.id + '"]')) { return; }
            addSup({contact_id: r.id, name: r.name, phone: r.phone, email: r.email});
        },
        function (q, go) { if (!go) { return T.s_none.replace(':name', q); } addSup({name: q}, true); });
    document.getElementById('rq_add_new').onclick = function () { addLine({name: '', quantity: ''}, true); };
    document.getElementById('rq_sadd_new').onclick = function () { addSup({name: ''}, true); };
    function msg(t) { var m = document.getElementById('rq_fill_msg'); m.textContent = t; }
    function fill(rows, text) {
        var k = 0;
        rows.forEach(function (r) { if (!has(r.variation_id)) { addLine(r); k++; } });
        msg(text.replace(':n', k));
    }
    document.getElementById('rq_add_low').onclick = function () {
        if (!loc()) { msg(T.pick_loc); document.getElementById('rq_location').focus(); return; }
        fetch('{{ url('price-requests/find/low-stock') }}?location_id=' + encodeURIComponent(loc()), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.json(); }).then(function (rows) {
                if (!rows.length) { msg(T.low_none); return; }
                if (rows.every(function (x) { return has(x.variation_id); })) { msg(T.low_all); return; }
                fill(rows, T.low_added);
            });
    };
    var fr = document.getElementById('rq_from_req');
    if (fr) {
        fr.onchange = function () {
            if (!fr.value) { return; }
            fetch('{{ url('price-requests/find/requisition') }}/' + encodeURIComponent(fr.value), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
                .then(function (r) { return r.json(); }).then(function (r) {
                    document.getElementById('rq_requisition_id').value = r.id || '';
                    if (r.location_id && !loc()) { document.getElementById('rq_location').value = r.location_id; }
                    fill(r.lines || [], T.req_added);
                    fr.value = '';
                });
        };
    }
    // the suppliers are optional while the open link is on
    (function () {
        var box = document.getElementById('rq_open_link');
        var sync = function () {
            document.getElementById('rq_sup_optional').style.display = box.checked ? '' : 'none';
            document.getElementById('rq_sup_open_hint').style.display = box.checked ? '' : 'none';
        };
        box.addEventListener('change', sync);
        sync();
    })();
    document.getElementById('rq_form').addEventListener('submit', function (e) {
        if (!box.querySelector('.rq-line')) { e.preventDefault(); msg(T.need_item); document.getElementById('rq_find').focus(); }
    });
})();
</script>
@endsection
