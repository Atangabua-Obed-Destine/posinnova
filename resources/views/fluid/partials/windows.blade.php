{{-- PosInnova hospital: the windows of the fluid chart (write a line, put up a bag, speed, take down, the doctor's instructions, cross out). --}}
@once
@php
    $ways = ['in' => \App\Utils\FluidBalance::IN_WAYS, 'out' => \App\Utils\FluidBalance::OUT_WAYS];
    $at = function ($k) {
        $days = ['0' => __('fluid.today'), '1' => __('fluid.yesterday')];

        return '<div class="form-group"><span class="fl-l">' . e(__('fluid.when')) . '</span><div class="mc-ch">'
            . '<label><input type="radio" name="' . $k . '_k" value="now" checked>' . e(__('fluid.now')) . '</label>'
            . '<label><input type="radio" name="' . $k . '_k" value="other">' . e(__('fluid.earlier')) . '</label></div>'
            . '<div class="mc-at fl-at" style="display:none"><select class="form-control fl-at-d" aria-label="' . e(__('fluid.day')) . '">' . collect($days)->map(fn ($n, $v) => '<option value="' . $v . '">' . e($n) . '</option>')->implode('') . '</select>'
            . '<select class="form-control fl-at-h" aria-label="' . e(__('fluid.hour')) . '">' . collect(range(0, 23))->map(fn ($h) => '<option>' . sprintf('%02d', $h) . '</option>')->implode('') . '</select>:'
            . '<select class="form-control fl-at-m" aria-label="' . e(__('fluid.minute')) . '">' . collect(range(0, 55, 5))->map(fn ($m) => '<option>' . sprintf('%02d', $m) . '</option>')->implode('') . '</select></div></div>';
    };
@endphp
<div class="modal fade fl-win" id="fl_write" tabindex="-1" role="dialog" aria-labelledby="fl_write_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')">&times;</button><h4 class="modal-title" id="fl_write_t">@lang('fluid.write_title')</h4></div>
    <div class="modal-body">
        <div class="mc-who"></div>
        <div class="form-group"><span class="fl-l">@lang('fluid.dir_q')</span><div class="mc-ch">
            <label><input type="radio" name="dir" value="in"> <i class="fas fa-arrow-down" aria-hidden="true"></i>&nbsp;@lang('fluid.went_in')</label>
            <label><input type="radio" name="dir" value="out"> <i class="fas fa-arrow-up" aria-hidden="true"></i>&nbsp;@lang('fluid.came_out')</label></div></div>
        @foreach ($ways as $dir => $list)
            <div class="form-group fl-ways" data-dir="{{ $dir }}" style="display:none"><span class="fl-l">@lang('fluid.what_q')</span><div class="mc-ch">
                @foreach ($list as $w)<label><input type="radio" name="way_{{ $dir }}" value="{{ $w }}">{{ __('fluid.w_' . $w) }}</label>@endforeach</div></div>
        @endforeach
        <div class="form-group fl-how" style="display:none"><span class="fl-l">@lang('fluid.how_q')</span><div class="mc-ch">
            <label><input type="radio" name="how" value="measured" checked>@lang('fluid.h_measured')</label>
            <label><input type="radio" name="how" value="estimated">@lang('fluid.h_estimated')</label>
            <label class="fl-nm"><input type="radio" name="how" value="not_measured">@lang('fluid.h_not_measured')</label></div></div>
        <div class="form-group fl-ml"><label for="fl_amount">@lang('fluid.amount')</label>
            <div class="fl-amt"><input type="number" inputmode="numeric" min="1" max="5000" step="1" class="form-control" id="fl_amount" name="amount_ml"> <b>ml</b></div>
            <div class="fl-pick" data-for="fl_amount"></div>
            <small class="fl-mute fl-hint"></small></div>
        {!! $at('fl_w') !!}
        <div class="form-group"><label for="fl_note">@lang('fluid.note')</label><input type="text" class="form-control" id="fl_note" name="note" maxlength="255" placeholder="@lang('fluid.note_ph')"></div>
        <div class="fl-err" role="alert"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary fl-save">@lang('messages.save')</button></div>
</form></div></div></div>

<div class="modal fade fl-win" id="fl_start" tabindex="-1" role="dialog" aria-labelledby="fl_start_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')">&times;</button><h4 class="modal-title" id="fl_start_t">@lang('fluid.put_up')</h4></div>
    <div class="modal-body">
        <div class="mc-who"></div>
        <div class="form-group fl-from"><label for="fl_med">@lang('fluid.which')</label><select class="form-control" id="fl_med" name="ward_medicine_id"></select></div>
        <div class="form-group fl-typed"><label for="fl_fluid">@lang('fluid.fluid')</label><input type="text" class="form-control" id="fl_fluid" name="fluid" maxlength="191" placeholder="@lang('fluid.fluid_ph')">
            <div class="fl-pick" id="fl_fluid_pick">@foreach (__('fluid.common') as $cf)<button type="button" data-fluid="{{ $cf }}">{{ $cf }}</button>@endforeach</div></div>
        <div class="fl-dose mc-tag a" style="display:none;padding:8px 10px"><label style="margin:0;font-weight:600"><input type="checkbox" name="dose_due" value=""> <span></span></label></div>
        <div class="form-group"><label for="fl_vol">@lang('fluid.volume')</label>
            <div class="fl-amt"><input type="number" inputmode="numeric" min="10" max="5000" class="form-control" id="fl_vol" name="volume_ml"> <b>ml</b></div>
            <div class="fl-pick" data-for="fl_vol">@foreach ([100, 250, 500, 1000] as $v)<button type="button" data-v="{{ $v }}">{{ $v }} ml</button>@endforeach</div></div>
        <div class="form-group"><label for="fl_added">@lang('fluid.added')</label><input type="text" class="form-control" id="fl_added" name="added" maxlength="191" placeholder="@lang('fluid.added_ph')"></div>
        @include('fluid.partials.speed_box', ['k' => 's'])
        {!! $at('fl_s') !!}
        <div class="form-group"><label for="fl_snote">@lang('fluid.note')</label><input type="text" class="form-control" id="fl_snote" name="note" maxlength="255"></div>
        <div class="fl-err" role="alert"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary fl-save">@lang('fluid.put_up_go')</button></div>
</form></div></div></div>

<div class="modal fade fl-win" id="fl_speed" tabindex="-1" role="dialog" aria-labelledby="fl_speed_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')">&times;</button><h4 class="modal-title" id="fl_speed_t">@lang('fluid.change_speed')</h4></div>
    <div class="modal-body">
        <div class="mc-who"></div>
        <p class="fl-now" style="font-weight:600"></p>
        <input type="hidden" name="pause" value="">
        <div class="fl-sp">@include('fluid.partials.speed_box', ['k' => 'p'])</div>
        <p class="fl-paus mc-tag a" style="display:none;padding:8px 10px">@lang('fluid.pause_help')</p>
        {!! $at('fl_p') !!}
        <div class="fl-err" role="alert"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary fl-save">@lang('messages.save')</button></div>
</form></div></div></div>

<div class="modal fade fl-win" id="fl_stop" tabindex="-1" role="dialog" aria-labelledby="fl_stop_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')">&times;</button><h4 class="modal-title" id="fl_stop_t">@lang('fluid.take_down')</h4></div>
    <div class="modal-body">
        <div class="mc-who"></div>
        <p class="fl-now" style="font-weight:600"></p>
        <div class="form-group"><span class="fl-l">@lang('fluid.why_down')</span><div class="mc-ch">
            @foreach (\App\Utils\FluidBalance::STOPS as $sr)<label class="{{ $sr === 'finished' ? 'g' : '' }}"><input type="radio" name="reason" value="{{ $sr }}">{{ __('fluid.s_' . $sr) }}</label>@endforeach</div></div>
        <div class="form-group fl-left" style="display:none"><label for="fl_left">@lang('fluid.left_q')</label>
            <div class="fl-amt"><input type="number" inputmode="numeric" min="0" class="form-control" id="fl_left" name="left_ml"> <b>ml</b></div>
            <small class="fl-mute fl-left-h"></small></div>
        {!! $at('fl_t') !!}
        <div class="form-group"><label for="fl_tnote">@lang('fluid.note')</label><input type="text" class="form-control" id="fl_tnote" name="note" maxlength="120"></div>
        <div class="fl-err" role="alert"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary fl-save">@lang('messages.save')</button></div>
</form></div></div></div>

<div class="modal fade fl-win" id="fl_order" tabindex="-1" role="dialog" aria-labelledby="fl_order_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')">&times;</button><h4 class="modal-title" id="fl_order_t">@lang('fluid.give_order')</h4></div>
    <div class="modal-body">
        <div class="mc-who"></div>
        <div class="checkbox"><label><input type="checkbox" name="measure_urine" value="1"> @lang('fluid.f_measure')</label></div>
        <div class="checkbox"><label><input type="checkbox" name="catheter" value="1"> @lang('fluid.f_catheter')</label></div>
        <div class="form-group"><label for="fl_every">@lang('fluid.f_every')</label><select class="form-control" id="fl_every" name="every_hours" style="max-width:260px"><option value="">@lang('fluid.f_every_none')</option>
            @foreach (\App\Utils\FluidBalance::EVERY as $eh)<option value="{{ $eh }}">{{ trans_choice('fluid.f_every_n', $eh, ['n' => $eh]) }}</option>@endforeach</select></div>
        <div class="form-group"><label for="fl_max">@lang('fluid.f_max')</label><div class="fl-amt"><input type="number" inputmode="numeric" min="100" max="10000" class="form-control" id="fl_max" name="max_in_ml"> <b>ml</b></div>
            <small class="fl-mute fl-need"></small></div>
        <div class="form-group"><label for="fl_min">@lang('fluid.f_min')</label><div class="fl-amt"><input type="number" inputmode="decimal" min="1" max="500" step="0.5" class="form-control" id="fl_min" name="min_urine_ml_h"> <b>ml/h</b></div>
            <small class="fl-mute fl-auto"></small></div>
        <div class="form-group"><label for="fl_onote">@lang('fluid.f_note')</label><textarea class="form-control" id="fl_onote" name="note" rows="2" maxlength="500" placeholder="@lang('fluid.f_note_ph')"></textarea></div>
        <div class="fl-err" role="alert"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-primary fl-save">@lang('messages.save')</button></div>
</form></div></div></div>

<div class="modal fade fl-win" id="fl_void" tabindex="-1" role="dialog" aria-labelledby="fl_void_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')">&times;</button><h4 class="modal-title" id="fl_void_t">@lang('fluid.cross_out')</h4></div>
    <div class="modal-body">
        <div class="mc-who"></div>
        <p class="fl-now" style="font-weight:600"></p>
        <div class="form-group"><label for="fl_why">@lang('fluid.void_q')</label><input type="text" class="form-control" id="fl_why" name="why" maxlength="255" required></div>
        <div class="fl-err" role="alert"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-danger fl-save">@lang('fluid.cross_out')</button></div>
</form></div></div></div>

<script>
(function () {
    var BASE = @json(url('nursing')), CSRF = @json(csrf_token()), T = @json(__('fluid.js')), now = {};
    var PICK = { in: { mouth: [50, 100, 200, 250, 330, 500], tube: [50, 100, 150, 200], iv: [5, 10, 20, 50, 100], blood: [250, 450] },
        out: { urine: [50, 100, 200, 300, 500, 800], vomit: [50, 100, 200, 300], stool: [100, 200, 300, 500], tube_out: [50, 100, 200, 300], drain: [20, 50, 100, 200], bleeding: [50, 100, 250, 500], other: [50, 100, 200] } };
    function el(id) { return document.getElementById(id); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function say(w, t) { w.querySelector('.fl-err').textContent = t || ''; if (t) { var b = w.querySelector('.fl-save'); setTimeout(function () { b.disabled = false; }, 0); } }
    function who(w, x) { w.querySelector('.mc-who').innerHTML = '<b>' + esc(x.name) + '</b>' + (x.file ? ' · ' + esc(x.file) : '') + '<br><small>' + esc(x.place) + '</small>'; }
    function token() { return Date.now().toString(36) + Math.random().toString(36).slice(2, 12); }
    function val(f, n) { var r = f.querySelector('[name="' + n + '"]:checked'); return r ? r.value : ''; }
    function num(v) { v = parseFloat(String(v || '').replace(',', '.')); return isNaN(v) ? 0 : v; }
    function clock(d) { return pad(d.getHours()) + ':' + pad(d.getMinutes()); }

    // ---- "when": now or earlier
    function resetAt(w) {
        var r = w.querySelector('input[name$="_k"][value=now]'); if (!r) { return; } r.checked = true; var b = w.querySelector('.fl-at'); b.style.display = 'none';
        var d = new Date(); b.querySelector('.fl-at-d').value = '0'; b.querySelector('.fl-at-h').value = pad(d.getHours()); b.querySelector('.fl-at-m').value = pad(5 * Math.floor(d.getMinutes() / 5));
    }
    function atOf(w, fd) {
        var k = w.querySelector('input[name$="_k"]:checked'); if (!k || k.value !== 'other') { return; } var b = w.querySelector('.fl-at'), d = new Date();
        d.setDate(d.getDate() - parseInt(b.querySelector('.fl-at-d').value, 10));
        fd.append('at', d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + ' ' + b.querySelector('.fl-at-h').value + ':' + b.querySelector('.fl-at-m').value);
    }

    // ---- the speed: hours or ml an hour, drops a minute, when it ends
    function calc(box) {
        var w = box.closest('.fl-win'), vol = num(box.dataset.vol || (w.querySelector('[name=volume_ml]') || {}).value), h = num(box.querySelector('[name=hours]').value), mlh = num(box.querySelector('[name=ml_h]').value),
            f = parseInt(val(box, box.dataset.k + '_factor') || '20', 10), out = box.querySelector('.fl-calc');
        if (!mlh && h && vol) { mlh = vol / h; }
        if (!mlh) { out.innerHTML = esc(T.calc_empty); return; }
        var drops = Math.round(mlh * f / 60), end = vol ? new Date(Date.now() + vol / mlh * 3600000) : null;
        out.innerHTML = '<b>' + drops + '</b> ' + esc(T.drops_min) + ' · ' + (Math.round(mlh * 10) / 10) + ' ml/h' + (drops ? ' · ' + esc(T.one_drop.replace(':s', (Math.round(600 / drops) / 10).toString())) : '')
            + (end ? '<br>' + esc(T.ends.replace(':time', clock(end))) : '');
    }

    // ---- the line to write: in or out, what, how much
    function writeWays(f) {
        var dir = val(f, 'dir'); [].forEach.call(f.querySelectorAll('.fl-ways'), function (b) { b.style.display = b.dataset.dir === dir ? '' : 'none'; });
        var way = dir ? val(f, 'way_' + dir) : '', how = f.querySelector('.fl-how'), nm = f.querySelector('.fl-nm');
        how.style.display = dir ? '' : 'none'; nm.style.display = dir === 'out' ? '' : 'none';
        if (dir === 'in' && val(f, 'how') === 'not_measured') { f.querySelector('[name=how][value=measured]').checked = true; }
        var off = val(f, 'how') === 'not_measured'; f.querySelector('.fl-ml').style.display = off ? 'none' : '';
        f.querySelector('.fl-pick[data-for=fl_amount]').innerHTML = (way && PICK[dir] && PICK[dir][way] ? PICK[dir][way] : []).map(function (v) { return '<button type="button" data-v="' + v + '">' + v + ' ml</button>'; }).join('');
        f.querySelector('.fl-hint').textContent = way === 'mouth' ? T.hint_mouth : (way === 'urine' ? (now.x && now.x.child ? T.hint_nappy : T.hint_urine) : '');
    }

    function open(b) {
        var x = JSON.parse(b.dataset.x), k = b.dataset.fl, w = el('fl_' + k), f = w.querySelector('form'); now = { x: x, token: token() };
        f.reset(); who(w, x); say(w, ''); resetAt(w); w.querySelector('.fl-save').disabled = false;
        if (k === 'write') {
            if (b.dataset.dir) { f.querySelector('[name=dir][value=' + b.dataset.dir + ']').checked = true; }
            if (b.dataset.way) { var r = f.querySelector('[name=way_' + b.dataset.dir + '][value=' + b.dataset.way + ']'); if (r) { r.checked = true; } }
            writeWays(f); el('fl_write_t').textContent = b.dataset.way ? T['t_' + b.dataset.way] || T.write : T.write;
        }
        if (k === 'start') {
            var s = el('fl_med'); s.innerHTML = (x.fluids || []).map(function (m, i) { return '<option value="' + m.id + '" data-i="' + i + '">' + esc(m.name) + (m.how ? ' — ' + esc(m.how) : '') + '</option>'; }).join('') + '<option value="">' + esc(T.other_fluid) + '</option>';
            w.querySelector('.fl-from').style.display = (x.fluids || []).length ? '' : 'none';
            var fr = f.querySelector('[name=s_factor][value="' + (x.factor || 20) + '"]'); if (fr) { fr.checked = true; }
            pickMed(f);
        }
        if (k === 'speed') {
            var pause = !!b.dataset.pause; f.querySelector('[name=pause]').value = pause ? '1' : '';
            w.querySelector('.fl-sp').style.display = pause ? 'none' : ''; w.querySelector('.fl-paus').style.display = pause ? '' : 'none';
            el('fl_speed_t').textContent = pause ? T.pause : (x.ml_h > 0 ? T.change_speed : T.run_again);
            w.querySelector('.fl-now').textContent = x.fluid + ' · ' + (x.ml_h > 0 ? T.now_speed.replace(':ml_h', x.ml_h) : T.now_paused) + ' · ' + T.left.replace(':ml', x.left);
            var sb = w.querySelector('.fl-speed'); sb.dataset.vol = x.left; var fr2 = f.querySelector('[name=p_factor][value="' + x.factor + '"]'); if (fr2) { fr2.checked = true; }
            sb.querySelector('.fl-hl').textContent = T.hours_left; if (!x.ml_h && x.last_ml_h) { sb.querySelector('[name=ml_h]').value = x.last_ml_h; }
            calc(sb);
        }
        if (k === 'stop') {
            w.querySelector('.fl-now').textContent = x.fluid + ' · ' + T.left.replace(':ml', x.left); f.querySelector('.fl-left').style.display = 'none';
            f.querySelector('.fl-left-h').textContent = T.left_guess.replace(':ml', x.left); el('fl_left').max = x.volume;
        }
        if (k === 'order') {
            var o = x.o || { measure_urine: true }; f.querySelector('[name=measure_urine]').checked = !!o.measure_urine; f.querySelector('[name=catheter]').checked = !!o.catheter;
            el('fl_every').value = o.every_hours || ''; el('fl_max').value = o.max_in_ml || ''; el('fl_min').value = o.min_urine_ml_h || ''; el('fl_onote').value = o.note || '';
            el('fl_order_t').textContent = x.o ? T.change_order : T.give_order;
            w.querySelector('.fl-auto').textContent = x.auto_min ? T.auto_min.replace(':ml', x.auto_min) : T.auto_none;
            w.querySelector('.fl-need').textContent = x.need ? T.need.replace(':ml', x.need) : '';
        }
        if (k === 'void') { w.querySelector('.fl-now').textContent = x.what; }
        jQuery(w).modal('show');
    }

    // the bag chosen from the medicine chart: its volume, its hours, its dose to mark
    function pickMed(f) {
        var s = el('fl_med'), o = s.options[s.selectedIndex], m = o && o.dataset.i !== undefined ? now.x.fluids[parseInt(o.dataset.i, 10)] : null, dose = f.querySelector('.fl-dose');
        f.querySelector('.fl-typed').style.display = m ? 'none' : '';
        if (m) { el('fl_fluid').value = m.fluid; if (m.volume) { el('fl_vol').value = m.volume; } if (m.hours) { f.querySelector('[name=hours]').value = m.hours; f.querySelector('[name=ml_h]').value = ''; } }
        else { el('fl_fluid').value = ''; }
        dose.style.display = m && m.due ? '' : 'none';
        var cb = dose.querySelector('input'); cb.checked = !!(m && m.due); cb.value = m && m.due ? m.due : ''; dose.querySelector('span').textContent = m && m.due ? T.mark_dose.replace(':time', m.due_at) : '';
        calc(f.querySelector('.fl-speed'));
    }

    function send(w, url, fd) {
        var b = w.querySelector('.fl-save'); if (b.disabled) { return; } b.disabled = true; say(w, ''); fd.append('_token', CSRF);
        fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
            if (d.success) { again(); return; } b.disabled = false; say(w, d.msg || T.wrong);
        }).catch(function () { b.disabled = false; say(w, T.wrong); });
    }
    function again() { if (document.getElementById('adm_fluid')) { history.replaceState(null, '', location.pathname + location.search + '#adm_fluid'); } location.reload(); }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-fl]'); if (b) { e.preventDefault(); open(b); return; }
        var p = e.target.closest('[data-fl-post]');
        if (p) {
            e.preventDefault(); if (p.disabled || (p.dataset.confirm && !window.confirm(p.dataset.confirm))) { return; } p.disabled = true; var fd = new FormData(); fd.append('_token', CSRF); if (p.dataset.end) { fd.append('end', '1'); }
            fetch(p.dataset.flPost, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); })
                .then(function (d) { if (d.success) { again(); } else { p.disabled = false; toastr.error(d.msg || T.wrong); } }).catch(function () { p.disabled = false; toastr.error(T.wrong); });
            return;
        }
        var v = e.target.closest('.fl-pick button');
        if (v) {
            e.preventDefault(); var pk = v.closest('.fl-pick');
            if (v.dataset.fluid) { el('fl_fluid').value = v.dataset.fluid; var vm = /(\d+)\s*ml/i.exec(v.dataset.fluid); if (vm && !el('fl_vol').value) { el('fl_vol').value = vm[1]; } calc(v.closest('form').querySelector('.fl-speed')); return; }
            var inp = el(pk.dataset.for); if (inp) { inp.value = v.dataset.v; inp.dispatchEvent(new Event('input', { bubbles: true })); }
            if (v.dataset.h) { var bx = v.closest('.fl-speed'); bx.querySelector('[name=hours]').value = v.dataset.h; bx.querySelector('[name=ml_h]').value = ''; calc(bx); }
        }
    });
    document.addEventListener('change', function (e) {
        var t = e.target, w = t.closest('.fl-win'); if (!w) { return; } say(w, '');
        if (/_k$/.test(t.name)) { w.querySelector('.fl-at').style.display = t.value === 'other' ? '' : 'none'; }
        if (w.id === 'fl_write' && (t.name === 'dir' || /^way_/.test(t.name) || t.name === 'how')) { writeWays(t.form); if (/^way_/.test(t.name)) { el('fl_amount').focus(); } }
        if (t.id === 'fl_med') { pickMed(t.form); }
        if (t.name === 'reason') { var fin = t.value === 'finished'; t.form.querySelector('.fl-left').style.display = fin ? 'none' : ''; if (!fin) { el('fl_left').focus(); } }
        if (/_factor$/.test(t.name)) { calc(t.closest('.fl-speed')); }
    });
    document.addEventListener('input', function (e) {
        var t = e.target, bx = t.closest('.fl-speed');
        if (bx) { if (t.name === 'hours' && t.value) { bx.querySelector('[name=ml_h]').value = ''; } if (t.name === 'ml_h' && t.value) { bx.querySelector('[name=hours]').value = ''; } calc(bx); }
        if (t.id === 'fl_vol') { calc(t.form.querySelector('.fl-speed')); }
    });
    document.addEventListener('submit', function (e) {
        var w = e.target.closest('.fl-win'); if (!w) { return; } e.preventDefault(); e.stopImmediatePropagation(); var f = e.target, x = now.x, fd = new FormData();
        if (w.id === 'fl_write') {
            var dir = val(f, 'dir'), way = dir ? val(f, 'way_' + dir) : '', how = val(f, 'how');
            if (!dir) { return say(w, T.need_dir); } if (!way) { return say(w, T.need_way); }
            fd.append('dir', dir); fd.append('way', way); fd.append('how', how); if (how !== 'not_measured') { fd.append('amount_ml', el('fl_amount').value); }
            fd.append('note', el('fl_note').value); fd.append('token', now.token); atOf(w, fd); return send(w, BASE + '/' + x.adm + '/fluids/entry', fd);
        }
        if (w.id === 'fl_start') {
            ['ward_medicine_id', 'fluid', 'volume_ml', 'added', 'hours', 'ml_h', 'note'].forEach(function (n) { var i = f.querySelector('[name=' + n + ']'); if (i) { fd.append(n, i.value); } });
            fd.append('drop_factor', val(f, 's_factor')); var cb = f.querySelector('[name=dose_due]'); if (cb.checked && cb.value) { fd.append('dose_due', cb.value); }
            fd.append('token', now.token); atOf(w, fd); return send(w, BASE + '/' + x.adm + '/fluids/drip', fd);
        }
        if (w.id === 'fl_speed') {
            fd.append('pause', f.querySelector('[name=pause]').value); fd.append('hours', f.querySelector('[name=hours]').value); fd.append('ml_h', f.querySelector('[name=ml_h]').value);
            atOf(w, fd); return send(w, BASE + '/' + x.adm + '/fluids/drip/' + x.drip + '/speed', fd);
        }
        if (w.id === 'fl_stop') {
            var r = val(f, 'reason'); if (!r) { return say(w, T.need_reason); } fd.append('reason', r); if (r !== 'finished') { fd.append('left_ml', el('fl_left').value); }
            fd.append('note', el('fl_tnote').value); atOf(w, fd); return send(w, BASE + '/' + x.adm + '/fluids/drip/' + x.drip + '/stop', fd);
        }
        if (w.id === 'fl_order') { fd = new FormData(f); return send(w, BASE + '/' + x.adm + '/fluids/order', fd); }
        if (w.id === 'fl_void') { fd.append('why', el('fl_why').value); return send(w, BASE + '/' + x.adm + '/fluids/' + x.kind + '/' + x.id + '/void', fd); }
    });
})();
</script>
@endonce
