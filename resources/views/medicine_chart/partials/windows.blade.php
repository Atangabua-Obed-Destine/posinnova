{{--
    PosInnova hospital: the windows of the medicine chart (record, hours, stop, add, take back), used on the medicine round
    and on the page of a stay. A button opens one with data-mc="give|hours|stop|add|void" and data-x='{...}'. Every form is
    sent in the background: what is refused or asked is said in the window, on the medicine it is about.
--}}
@php
    $mc_bid = session('user.business_id');
    $mc_user = auth()->user();
    $mc_prescribes = \App\Utils\MedicineChart::mayPrescribe($mc_user);
    $mc_is_doctor = $mc_prescribes && \App\Utils\ClinicQueue::isDoctor($mc_user, $mc_bid);
    $mc_staff = \App\Utils\WardCare::staffOptions($mc_bid);
    $mc_doctors = \App\Utils\ClinicQueue::doctors($mc_bid);
    $mc_h = array_map(fn ($h) => \App\Utils\MedicineTimes::clean($h), \App\Utils\MedicineTimes::hours($mc_bid));
    $mc_quick = ['1' => $mc_h['1'], '2' => $mc_h['2'], '3' => $mc_h['3'], '4' => $mc_h['4'], '6' => ['02:00', '06:00', '10:00', '14:00', '18:00', '22:00'], 'night' => $mc_h['night']];
    $mc_t = ['given' => __('medchart.given'), 'not_given' => __('medchart.not_given'), 'leave' => __('medchart.leave'), 'dose_other' => __('medchart.dose_other'), 'dose_given' => __('medchart.dose_given'),
        'dangerous' => __('medchart.dangerous'), 'checked_with' => __('medchart.checked_with'), 'checked_nobody' => __('medchart.checked_nobody'), 'why_not' => __('medchart.why_not'), 'note' => __('medchart.note'), 'note_ph' => __('medchart.note_ph'),
        'why' => __('medchart.why'), 'read_first' => __('medchart.read_first'), 'save' => __('medchart.save'), 'anyway' => __('medchart.give_anyway'), 'wrong' => __('messages.something_went_wrong'), 'remove_hour' => __('medchart.remove_hour'), 'hour' => __('medchart.hour'),
        'set_hours' => __('medchart.set_hours'), 'change_hours' => __('medchart.change_hours'), 'days_ph' => __('medchart.for_days_ph'), 'days_keep' => __('medchart.for_days_keep'), 'allergic' => __('phealth.alg_title')];
    $mc_reasons = collect(array_keys(\App\Utils\MedicineChart::REASONS))->map(fn ($k) => [$k, __('medchart.r_'.$k)])->all();
    $mc_staff_list = collect($mc_staff)->map(fn ($l, $g) => ['g' => $g, 'l' => collect($l)->map(fn ($n, $i) => [$i, trim($n)])->values()->all()])->values()->all();
@endphp

{{-- the doses of one patient --}}
<div class="modal fade mc-win" id="mc_give" tabindex="-1" role="dialog" aria-labelledby="mc_give_t">
    <div class="modal-dialog" role="document"><form class="modal-content" autocomplete="off">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="mc_give_t">@lang('medchart.sheet_title')</h4></div>
        <div class="modal-body">
            <div class="mc-who"><b class="mc-name"></b> <span class="mc-mute mc-file"></span><div class="mc-mute mc-place"></div><div class="mc-red mc-alg" style="font-weight:700"></div></div>
            <div class="alert alert-danger mc-msg" role="alert" style="display:none"></div>
            <div class="mc-items"></div>
            <div class="form-group" style="margin-bottom:0">
                <label>@lang('medchart.time_given')</label>
                <div class="mc-ch" style="margin-top:4px">
                    <label><input type="radio" name="mc_at_k" value="now" checked>@lang('medchart.just_now')</label>
                    <label><input type="radio" name="mc_at_k" value="other">@lang('medchart.other_time')</label>
                </div>
                {{-- lists and not the browser's own box, which says AM and PM on many computers --}}
                <div id="mc_at" class="mc-at" style="display:none">
                    <select class="form-control" id="mc_at_d" aria-label="@lang('medchart.day')">@foreach (['today', 'yesterday', 'days_ago'] as $i => $k)<option value="{{ now()->subDays($i)->toDateString() }}">{{ __('medchart.' . $k) }}</option>@endforeach</select>
                    <select class="form-control" id="mc_at_h" aria-label="@lang('medchart.hour')">@for ($i = 0; $i < 24; $i++)<option>{{ sprintf('%02d', $i) }}</option>@endfor</select><b>:</b>
                    <select class="form-control" id="mc_at_m" aria-label="@lang('medchart.minutes')">@for ($i = 0; $i < 60; $i += 5)<option>{{ sprintf('%02d', $i) }}</option>@endfor</select>
                </div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success mc-save">@lang('medchart.save')</button></div>
    </form></div>
</div>

{{-- the hours of one medicine --}}
<div class="modal fade mc-win" id="mc_hours" tabindex="-1" role="dialog" aria-labelledby="mc_hours_t">
    <div class="modal-dialog" role="document"><form class="modal-content" autocomplete="off">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="mc_hours_t">@lang('medchart.set_hours')</h4></div>
        <div class="modal-body">
            <div class="mc-who"><b class="mc-name"></b><div class="mc-mute mc-place"></div></div>
            <div class="alert alert-danger mc-msg" role="alert" style="display:none"></div>
            @include('medicine_chart.partials.when')
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-primary mc-save">@lang('messages.save')</button></div>
    </form></div>
</div>

{{-- stop --}}
<div class="modal fade mc-win" id="mc_stop" tabindex="-1" role="dialog" aria-labelledby="mc_stop_t">
    <div class="modal-dialog" role="document"><form class="modal-content" autocomplete="off">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="mc_stop_t">@lang('medchart.stop_title')</h4></div>
        <div class="modal-body">
            <div class="mc-who"><b class="mc-name"></b><div class="mc-mute mc-place"></div></div>
            <div class="alert alert-danger mc-msg" role="alert" style="display:none"></div>
            <div class="mc-ch" style="margin:0 0 12px">
                @foreach (\App\Utils\MedicineChart::STOPS as $k)<label><input type="radio" name="reason" value="{{ $k }}">{{ __('medchart.st_' . $k) }}</label>@endforeach
            </div>
            @unless ($mc_prescribes)
                <div class="form-group mc-told"><label for="mc_stop_doctor">@lang('medchart.which_doctor')</label>
                    <select name="doctor_id" id="mc_stop_doctor" class="form-control"><option value=""></option>@foreach ($mc_doctors as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
            @endunless
            <div class="form-group" style="margin-bottom:0"><label for="mc_stop_note">@lang('medchart.note')</label><input type="text" name="note" id="mc_stop_note" class="form-control" maxlength="200"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-danger mc-save">@lang('medchart.stop')</button></div>
    </form></div>
</div>

{{-- recorded by mistake --}}
<div class="modal fade mc-win" id="mc_void" tabindex="-1" role="dialog" aria-labelledby="mc_void_t">
    <div class="modal-dialog" role="document"><form class="modal-content" autocomplete="off">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="mc_void_t">@lang('medchart.void_title')</h4></div>
        <div class="modal-body">
            <div class="mc-who"><b class="mc-name"></b><div class="mc-mute mc-place"></div></div>
            <div class="alert alert-danger mc-msg" role="alert" style="display:none"></div>
            <p>@lang('medchart.void_help')</p>
            <div class="form-group" style="margin-bottom:0"><label for="mc_void_why">@lang('lang_v1.reason')</label><input type="text" name="why" id="mc_void_why" class="form-control" maxlength="200"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-danger mc-save">@lang('medchart.void_title')</button></div>
    </form></div>
</div>

@if (\App\Utils\MedicineChart::mayGive($mc_user))
{{-- a medicine told by a doctor --}}
<div class="modal fade mc-win" id="mc_add" tabindex="-1" role="dialog" aria-labelledby="mc_add_t">
    <div class="modal-dialog" role="document"><form class="modal-content" autocomplete="off">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="mc_add_t">@lang('medchart.add')</h4></div>
        <div class="modal-body">
            <div class="mc-who"><b class="mc-name"></b><div class="mc-mute mc-place"></div><div class="mc-red mc-alg" style="font-weight:700"></div></div>
            <p class="mc-mute">@lang('medchart.add_help')</p>
            <div class="alert alert-danger mc-msg" role="alert" style="display:none"></div>
            <div class="form-group"><label for="mc_add_drug">@lang('medchart.drug')</label><input type="text" name="drug_name" id="mc_add_drug" class="form-control" maxlength="190"></div>
            <div class="mc-askadd alert alert-warning" style="display:none"><div class="q" style="font-weight:700"></div><label for="mc_add_why" style="margin-top:8px">@lang('medchart.why')</label><input type="text" name="allergy_reason" id="mc_add_why" class="form-control" maxlength="180"></div>
            <div class="row">
                <div class="col-xs-6"><div class="form-group"><label for="mc_add_dose">@lang('medchart.dose')</label><input type="text" name="dose" id="mc_add_dose" class="form-control" maxlength="100" placeholder="@lang('medchart.dose_ph')"></div></div>
                <div class="col-xs-6"><div class="form-group"><label for="mc_add_route">@lang('medchart.route')</label><input type="text" name="route" id="mc_add_route" class="form-control" maxlength="60" list="mc_routes">
                    <datalist id="mc_routes">@foreach (\App\Utils\ClinicOptions::forReader($mc_bid)['rx_route'] ?? [] as $o)<option value="{{ is_array($o) ? ($o['label'] ?? reset($o)) : $o }}">@endforeach</datalist></div></div>
            </div>
            @unless ($mc_is_doctor)
                <div class="form-group"><label for="mc_add_doctor">@lang('medchart.which_doctor')</label>
                    <select name="ordered_by" id="mc_add_doctor" class="form-control"><option value=""></option>@foreach ($mc_doctors as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
            @endunless
            @include('medicine_chart.partials.when')
            <div class="form-group" style="margin:12px 0 0"><label for="mc_add_ins">@lang('medchart.instructions')</label><input type="text" name="instructions" id="mc_add_ins" class="form-control" maxlength="250"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success mc-save">@lang('messages.add')</button></div>
    </form></div>
</div>
@endif

<script>
// PosInnova medicine chart: plain events, as jQuery comes after this part of the page
(function () {
    var T = @json($mc_t), REASONS = @json($mc_reasons), STAFF = @json($mc_staff_list), QUICK = @json($mc_quick), ME = {{ (int) $mc_user->id }};
    var BASE = @json(url('nursing')), CSRF = @json(csrf_token());
    var esc = function (s) { var d = document.createElement('div'); d.textContent = s === null || s === undefined ? '' : String(s); return d.innerHTML.replace(/"/g, '&quot;'); };
    var now = {}, uid = 0;
    function say(win, msg) { var m = win.querySelector('.mc-msg'); m.textContent = msg || ''; m.style.display = msg ? '' : 'none'; if (msg) { m.scrollIntoView({ block: 'nearest' }); } }
    function who(win, x) {
        win.querySelector('.mc-name').textContent = x.name || ''; win.querySelector('.mc-place').textContent = x.place || '';
        var f = win.querySelector('.mc-file'), a = win.querySelector('.mc-alg');
        if (f) { f.textContent = x.file ? '· ' + x.file : ''; } if (a) { a.textContent = x.allergy ? T.allergic + ': ' + x.allergy : ''; }
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    var el = function (id) { return document.getElementById(id); };

    // ---- recording
    function item(it, i, n, pre) {
        var k = 'mci' + i, one = n === 1, staff = STAFF.map(function (g) { return '<optgroup label="' + esc(g.g) + '">' + g.l.filter(function (u) { return +u[0] !== ME; }).map(function (u) { return '<option value="' + u[0] + '">' + esc(u[1]) + '</option>'; }).join('') + '</optgroup>'; }).join('');
        return '<div class="mc-i" data-i="' + i + '"><div class="t"><strong>' + esc(it.name) + '</strong> <span class="dose">' + esc([it.dose, it.route].filter(Boolean).join(' · ')) + '</span></div>'
            + '<div class="mc-mute">' + esc([it.when, it.late, it.last].filter(Boolean).join(' · ')) + '</div>' + (it.ins ? '<div><i class="fas fa-info-circle" aria-hidden="true"></i> ' + esc(it.ins) + '</div>' : '')
            + (it.allergy ? '<div class="mc-red" style="font-weight:700"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ' + esc(it.allergy) + '</div>' : '')
            + '<div class="mc-ch"><label class="g"><input type="radio" name="' + k + 'g" value="1"' + (pre === 1 ? ' checked' : '') + '>' + esc(T.given) + '</label><label class="b"><input type="radio" name="' + k + 'g" value="0"' + (pre === 0 ? ' checked' : '') + '>' + esc(T.not_given) + '</label>'
            + (one ? '' : '<label><input type="radio" name="' + k + 'g" value="">' + esc(T.leave) + '</label>') + '</div>'
            + '<div class="yes" style="display:none">' + (it.danger ? '<div class="mc-danger" style="margin-top:10px"><i class="fas fa-user-friends" aria-hidden="true"></i> ' + esc(T.dangerous) + '</div><label for="' + k + 'c" style="margin-top:6px">' + esc(T.checked_with) + '</label><select class="form-control chk" id="' + k + 'c"><option value="">' + esc(T.checked_nobody) + '</option>' + staff + '</select>' : '')
            + '<a href="#" class="od" style="display:inline-block;margin-top:10px">' + esc(T.dose_other) + '</a><div class="odb" style="display:none;margin-top:8px"><label for="' + k + 'd">' + esc(T.dose_given) + '</label><input type="text" class="form-control dose-in" id="' + k + 'd" maxlength="90" value="' + esc(it.dose) + '"></div></div>'
            + '<div class="no" style="display:none"><div style="font-weight:700;margin-top:12px">' + esc(T.why_not) + '</div><div class="mc-ch" style="margin-top:6px">' + REASONS.map(function (r) { return '<label><input type="radio" name="' + k + 'r" value="' + r[0] + '">' + esc(r[1]) + '</label>'; }).join('') + '</div>'
            + '<label for="' + k + 'n" style="margin-top:10px">' + esc(T.note) + '</label><input type="text" class="form-control note-in" id="' + k + 'n" maxlength="400" placeholder="' + esc(T.note_ph) + '"></div>'
            + '<div class="askb" style="display:none"><div class="q"></div><div class="w" style="display:none"><label for="' + k + 'w" style="margin-top:8px">' + esc(T.why) + '</label><input type="text" class="form-control why-in" id="' + k + 'w" maxlength="180"></div></div><div class="err" role="alert"></div></div>';
    }
    function shown(box) { var v = box.querySelector('input[type=radio][name$="g"]:checked'); v = v ? v.value : ''; box.querySelector('.yes').style.display = v === '1' ? '' : 'none'; box.querySelector('.no').style.display = v === '0' ? '' : 'none'; if (v !== '1') { box.querySelector('.askb').style.display = 'none'; } box.querySelector('.err').textContent = ''; }
    function openGive(x, pre) {
        var w = document.getElementById('mc_give'); now = { x: x, sure: 0, token: Date.now().toString(36) + Math.random().toString(36).slice(2, 12) };
        who(w, x); say(w, ''); w.querySelector('.mc-items').innerHTML = x.items.map(function (it, i) { return item(it, i, x.items.length, pre); }).join('');
        [].forEach.call(w.querySelectorAll('.mc-i'), shown);
        w.querySelector('[name=mc_at_k][value=now]').checked = true; var d = new Date(); el('mc_at').style.display = 'none'; el('mc_at_d').selectedIndex = 0; el('mc_at_h').value = pad(d.getHours()); el('mc_at_m').value = pad(5 * Math.floor(d.getMinutes() / 5));
        w.querySelector('.mc-save').textContent = T.save;
    }
    function sendGive(w) {
        var fd = new FormData(), n = 0;
        [].forEach.call(w.querySelectorAll('.mc-i'), function (b) {
            var i = b.dataset.i, it = now.x.items[i], g = b.querySelector('input[name$="g"]:checked'), P = 'items[' + i + ']';
            b.querySelector('.err').textContent = ''; if (!g || g.value === '') { return; } n++;
            fd.append(P + '[m]', it.m); fd.append(P + '[due]', it.due); fd.append(P + '[give]', g.value);
            if (g.value === '1') { var c = b.querySelector('.chk'); fd.append(P + '[dose]', b.querySelector('.dose-in').value); fd.append(P + '[why]', b.querySelector('.why-in').value); if (c) { fd.append(P + '[checked_by]', c.value); } }
            else { var r = b.querySelector('input[name$="r"]:checked'); fd.append(P + '[reason]', r ? r.value : ''); fd.append(P + '[note]', b.querySelector('.note-in').value); }
        });
        if (w.querySelector('[name=mc_at_k]:checked').value === 'other') { fd.append('at', el('mc_at_d').value + ' ' + el('mc_at_h').value + ':' + el('mc_at_m').value); }
        fd.append('sure', now.sure); fd.append('token', now.token);
        send(w, BASE + '/' + now.x.adm + '/medicines/give', fd, function (d) {
            var first = null;
            [].forEach.call(w.querySelectorAll('.mc-i'), function (b) {
                var e = (d.errors || {})[b.dataset.i], q = (d.ask || {})[b.dataset.i], ab = b.querySelector('.askb');
                b.querySelector('.err').textContent = e || ''; ab.style.display = q ? '' : 'none';
                if (q) { ab.querySelector('.q').textContent = q.msgs.join(' '); ab.querySelector('.w').style.display = q.why ? '' : 'none'; now.sure = 1; w.querySelector('.mc-save').textContent = T.anyway; if (q.why && !first) { first = ab.querySelector('.why-in'); } }
                if (e || q) { b.scrollIntoView({ block: 'center' }); }
            });
            if (first) { first.focus(); }
        });
    }

    // ---- sending: refused or asked stays in the window; done = the page again
    function send(w, url, fd, refused) {
        var b = w.querySelector('.mc-save'); if (b.disabled) { return; } b.disabled = true; say(w, ''); fd.append('_token', CSRF);
        fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
            if (d.success) { again(); return; }
            b.disabled = false; say(w, d.msg || T.wrong); if (refused) { refused(d); }
        }).catch(function () { b.disabled = false; say(w, T.wrong); });
    }
    function again() { if (document.getElementById('adm_mar')) { history.replaceState(null, '', location.pathname + location.search + '#adm_mar'); } location.reload(); }

    // ---- hours
    function hour(v) {
        var l = [''], i; for (i = 0; i < 48; i++) { l.push(pad(Math.floor(i / 2)) + ':' + (i % 2 ? '30' : '00')); } if (l.indexOf(v) < 0) { l.push(v); l.sort(); }
        return '<span><select name="times[]" aria-label="' + esc(T.hour) + '">' + l.map(function (h) { return '<option' + (h === v ? ' selected' : '') + '>' + esc(h) + '</option>'; }).join('') + '</select><button type="button" class="mc-delh" aria-label="' + esc(T.remove_hour) + '">&times;</button></span>';
    }
    function setHours(f, l) { f.querySelector('.mc-hours').innerHTML = l.map(hour).join(''); }
    function kind(f) { var k = f.querySelector('[name=kind]:checked'); k = k ? k.value : ''; [].forEach.call(f.querySelectorAll('.mc-k'), function (e) { e.style.display = e.dataset.k === k ? '' : 'none'; }); }
    function fill(f, x) {
        [].forEach.call(f.querySelectorAll('[name=kind]'), function (r) { r.checked = r.value === (x.kind || ''); });
        setHours(f, x.times && x.times.length ? x.times : QUICK['3']); f.querySelector('[name=every_days]').value = String(x.every || 1); if (!f.querySelector('[name=every_days]').value) { f.querySelector('[name=every_days]').value = '1'; }
        f.querySelector('[name=gap_hours]').value = x.gap || 6; f.querySelector('[name=days]').value = ''; f.querySelector('.mc-dh').textContent = x.add ? T.days_ph : T.days_keep;
        f.querySelector('[name=first][value=' + (x.first || 'now') + ']').checked = true; kind(f);
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mc]');
        if (b) {
            e.preventDefault(); var x = JSON.parse(b.dataset.x), w = document.getElementById('mc_' + b.dataset.mc), f = w.querySelector('form'); now = { x: x };
            w.querySelector('.mc-save').disabled = false;
            if (b.dataset.mc === 'give') { openGive(x, b.dataset.pre === '0' ? 0 : 1); } else { f.reset(); who(w, x); say(w, ''); }
            if (b.dataset.mc === 'hours') { document.getElementById('mc_hours_t').textContent = x.kind ? T.change_hours : T.set_hours; fill(f, x); }
            if (b.dataset.mc === 'add') { f.querySelector('.mc-askadd').style.display = 'none'; fill(f, { add: 1, kind: 'once' }); }
            if (b.dataset.mc === 'stop' && x.reason) { var r = f.querySelector('[name=reason][value=' + x.reason + ']'); r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
            jQuery(w).modal('show'); return;
        }
        var p = e.target.closest('[data-mc-post]');
        if (p) { e.preventDefault(); if (p.disabled) { return; } p.disabled = true; var fd = new FormData(); fd.append('_token', CSRF);
            fetch(p.dataset.mcPost, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); })
                .then(function (d) { if (d.success) { again(); } else { p.disabled = false; toastr.error(d.msg || T.wrong); } }).catch(function () { p.disabled = false; toastr.error(T.wrong); }); return; }
        if (e.target.closest('.mc-win .od')) { e.preventDefault(); var o = e.target.closest('.yes').querySelector('.odb'); o.style.display = ''; e.target.closest('.od').style.display = 'none'; o.querySelector('input').focus(); return; }
        if (e.target.closest('.mc-delh')) { e.target.closest('span').remove(); return; }
        if (e.target.closest('.mc-addh')) { e.target.closest('form').querySelector('.mc-hours').insertAdjacentHTML('beforeend', hour('')); return; }
        var q = e.target.closest('.mc-q'); if (q) { setHours(q.closest('form'), QUICK[q.dataset.q]); }
    });
    document.addEventListener('change', function (e) {
        var t = e.target, b = t.closest('.mc-i');
        if (b && /g$/.test(t.name)) { shown(b); }
        if (b && /r$/.test(t.name) && t.value === 'other') { b.querySelector('.note-in').focus(); }
        if (t.name === 'mc_at_k') { el('mc_at').style.display = t.value === 'other' ? '' : 'none'; if (t.value === 'other') { el('mc_at_h').focus(); } }
        if (b) { b.querySelector('.err').textContent = ''; say(t.closest('.mc-win'), ''); }
        if (t.name === 'kind' && t.closest('.mc-win')) { kind(t.closest('form')); }
        if (t.name === 'reason' && t.closest('#mc_stop')) { var d = document.querySelector('#mc_stop .mc-told'); if (d) { d.style.display = t.value === 'not_ward' ? 'none' : ''; } }
    });
    document.addEventListener('submit', function (e) {
        var w = e.target.closest('.mc-win'); if (!w) { return; } e.preventDefault(); var x = now.x;
        if (w.id === 'mc_give') { return sendGive(w); }
        var fd = new FormData(e.target), k = fd.get('kind'); if (k !== 'times') { fd.delete('times[]'); }
        if (w.id === 'mc_hours') { send(w, BASE + '/' + x.adm + '/medicines/' + x.m + '/hours', fd); }
        if (w.id === 'mc_stop') { send(w, BASE + '/' + x.adm + '/medicines/' + x.m + '/stop', fd); }
        if (w.id === 'mc_void') { send(w, BASE + '/' + x.adm + '/medicines/record/' + x.r + '/void', fd); }
        if (w.id === 'mc_add') { send(w, BASE + '/' + x.adm + '/medicines', fd, function (d) { var q = (d.ask || {})[0], b = w.querySelector('.mc-askadd'); b.style.display = q ? '' : 'none'; if (q) { b.querySelector('.q').textContent = q.msgs.join(' '); b.querySelector('input').focus(); } }); }
    });
})();
</script>
