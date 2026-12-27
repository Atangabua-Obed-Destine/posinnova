{{-- the windows of oxygen: they serve every patient, filled in before they open. $bid, $care: who can be chosen (the page of all patients) --}}
@php
    $O = \App\Utils\OxygenCare::class;
    $ox_win = ['start' => ['oxygen.do_start', 'btn-success'], 'check' => ['oxygen.do_check', 'btn-success'], 'change' => ['oxygen.do_change', 'btn-success'], 'order' => ['oxygen.do_order', 'btn-success'], 'stop' => ['oxygen.do_stop', 'btn-danger']];
    $ox_t = ['here' => 'in_ward', 'store' => 'in_store', 'away' => 'in_other', 'mach' => 'machines', 'none' => 'no_source', 'full' => 's_full', 'using' => 'with', 'lasts' => 'lasts', 'until' => 'until', 'tom' => 'tomorrow', 'max' => 'gives', 'busy' => 'no_room', 'old' => 'old_q', 'now' => 'is_now', 'days' => 'n_days'];
@endphp
@foreach ($ox_win as $w => [$ox_h, $ox_cls])
    @continue($w === 'order' && ! $O::mayOrder())
    <div class="modal fade th-win mc-win ox-win" id="ox_{{ $w }}" tabindex="-1" role="dialog" aria-labelledby="ox_{{ $w }}_t"><div class="modal-dialog" role="document">
        <form class="modal-content ox-f" autocomplete="off" data-url="">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ox_{{ $w }}_t">@lang($ox_h)</h4></div>
            <div class="modal-body"><p class="ox-who" style="font-weight:700"></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                @if ($w === 'start')
                    @if ($care !== null)
                        <div class="form-group" data-f="who"><label for="oxs_who">@lang('lang_v1.patient') *</label><select name="who" id="oxs_who" class="form-control"><option value="">@lang('oxygen.choose')</option>
                            @foreach ($care as $k => $x)<option value="{{ $k }}" data-ward="{{ $x['ward'] }}">{{ $x['name'] }} · {{ $x['place'] }}</option>@endforeach</select><div class="err" role="alert"></div></div>
                    @else<div data-f="who"><input type="hidden" name="who"><div class="err" role="alert"></div></div>@endif
                    <div class="form-group" data-f="spo2"><label for="oxs_o2">@lang('oxygen.o2_before')</label><div class="ox-num"><input type="text" inputmode="numeric" name="spo2" id="oxs_o2" class="form-control" maxlength="3"> %</div><div class="err" role="alert"></div></div>
                @endif
                @if ($w === 'start' || $w === 'change')
                    <div class="form-group" data-f="device" role="radiogroup" aria-label="@lang('oxygen.device')"><b>@lang('oxygen.device') *</b><div class="mc-ch">@foreach ($O::DEVICES as $k)<label><input type="radio" name="device" value="{{ $k }}">{{ __('oxygen.d_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="lpm"><label for="ox{{ $w }}_l">@lang('oxygen.flow') *</label><div class="ox-num"><input type="text" inputmode="decimal" name="lpm" id="ox{{ $w }}_l" class="form-control" maxlength="5"> L/min</div>
                        <div class="mc-ch ox-quick" style="margin-top:6px">@foreach ([0.5, 1, 2, 3, 5, 10, 15] as $q)<button type="button" class="btn btn-default btn-sm" style="min-height:40px;min-width:44px" data-l="{{ $q }}">{{ $O::n($q) }}</button>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="source_id"><b>@lang('oxygen.from') *</b><div class="ox-src" role="radiogroup" aria-label="@lang('oxygen.from')"></div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="bar" data-ox="newbottle" style="display:none"><label for="ox{{ $w }}_b">@lang('oxygen.gauge_new')</label><div class="ox-num"><input type="text" inputmode="decimal" name="bar" id="ox{{ $w }}_b" class="form-control" maxlength="5"> bar</div><p class="help-block" style="margin:4px 0 0">@lang('oxygen.gauge_h')</p><div class="err" role="alert"></div></div>
                @endif
                @if ($w === 'start')
                    <div class="form-group" data-f="goal" role="radiogroup" aria-label="@lang('oxygen.goal')"><b>@lang('oxygen.goal')</b><div class="mc-ch">@foreach ($O::GOALS as $k => $g)<label><input type="radio" name="goal" value="{{ $k }}">{{ __('oxygen.g_' . $k) }}: {{ $g[0] }}–{{ $g[1] }} %</label>@endforeach</div></div>
                @elseif ($w === 'change')
                    <div class="form-group" data-f="old" data-ox="oldbottle" style="display:none" role="radiogroup" aria-label="@lang('oxygen.old')"><b class="ox-old"></b><div class="mc-ch"><label><input type="radio" name="old" value="empty">@lang('oxygen.old_empty')</label><label><input type="radio" name="old" value="some">@lang('oxygen.old_some')</label></div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="old_bar" data-ox="oldbar" style="display:none"><label for="oxc_ob">@lang('oxygen.gauge_old')</label><div class="ox-num"><input type="text" inputmode="decimal" name="old_bar" id="oxc_ob" class="form-control" maxlength="5"> bar</div><div class="err" role="alert"></div></div>
                @elseif ($w === 'check')
                    <div class="ox-row"><div class="form-group" data-f="spo2"><label for="oxk_o2">@lang('oxygen.blood')</label><div class="ox-num"><input type="text" inputmode="numeric" name="spo2" id="oxk_o2" class="form-control" maxlength="3"> %</div><div class="err" role="alert"></div></div>
                        <div class="form-group" data-f="rr"><label for="oxk_rr">@lang('oxygen.rr')</label><div class="ox-num"><input type="text" inputmode="numeric" name="rr" id="oxk_rr" class="form-control" maxlength="3"></div><div class="err" role="alert"></div></div>
                        <div class="form-group" data-f="pulse"><label for="oxk_p">@lang('oxygen.pulse')</label><div class="ox-num"><input type="text" inputmode="numeric" name="pulse" id="oxk_p" class="form-control" maxlength="3"></div><div class="err" role="alert"></div></div></div>
                    <p class="ox-goal mc-mute" data-t="@lang('oxygen.target')"></p>
                    <div class="form-group" data-f="bar" data-ox="isbottle"><label for="oxk_b" class="ox-gl" data-t="@lang('oxygen.gauge_of')"></label><div class="ox-num"><input type="text" inputmode="decimal" name="bar" id="oxk_b" class="form-control" maxlength="5"> bar</div><p class="help-block ox-exp" data-t="@lang('oxygen.gauge_exp')" style="margin:4px 0 0"></p><div class="err" role="alert"></div></div>
                @elseif ($w === 'order')
                    <div class="form-group" data-f="goal" role="radiogroup" aria-label="@lang('oxygen.goal')"><b>@lang('oxygen.goal') *</b><div class="mc-ch">@foreach ($O::GOALS as $k => $g)<label><input type="radio" name="goal" value="{{ $k }}" data-min="{{ $g[0] }}" data-max="{{ $g[1] }}">{{ __('oxygen.g_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="target_min"><b>@lang('oxygen.target_q') *</b><div class="ox-num" style="margin-top:6px"><input type="text" inputmode="numeric" name="target_min" class="form-control" maxlength="3" aria-label="@lang('oxygen.least')"> – <input type="text" inputmode="numeric" name="target_max" class="form-control" maxlength="3" aria-label="@lang('oxygen.most')"> %</div><div class="err" role="alert"></div></div>
                    <div class="form-group" role="radiogroup" aria-label="@lang('oxygen.every_q')"><b>@lang('oxygen.every_q')</b><div class="mc-ch">@foreach ($O::EVERY as $h)<label><input type="radio" name="every_h" value="{{ $h }}">{{ $h }} h</label>@endforeach</div></div>
                    <div class="form-group" data-f="order_note" style="margin:0"><label for="oxo_n">@lang('oxygen.words')</label><input type="text" name="order_note" id="oxo_n" class="form-control" maxlength="300" placeholder="@lang('oxygen.words_ph')"></div>
                @else
                    <div class="form-group" data-f="end_why" role="radiogroup" aria-label="@lang('oxygen.why')"><b>@lang('oxygen.why') *</b><div class="mc-ch">@foreach ($O::END as $k)<label><input type="radio" name="end_why" value="{{ $k }}">{{ __('oxygen.end_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="end_note"><label for="oxp_n">@lang('oxygen.note')</label><input type="text" name="end_note" id="oxp_n" class="form-control" maxlength="250"><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="spo2"><label for="oxp_o2">@lang('oxygen.o2_after')</label><div class="ox-num"><input type="text" inputmode="numeric" name="spo2" id="oxp_o2" class="form-control" maxlength="3"> %</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="bar" data-ox="isbottle"><label for="oxp_b" class="ox-gl" data-t="@lang('oxygen.gauge_of')"></label><div class="ox-num"><input type="text" inputmode="decimal" name="bar" id="oxp_b" class="form-control" maxlength="5"> bar</div><p class="help-block ox-exp" data-t="@lang('oxygen.gauge_exp')" style="margin:4px 0 0"></p>
                        <div class="mc-ch" style="margin-top:6px"><label><input type="checkbox" name="flat" value="1">@lang('oxygen.old_empty')</label></div><div class="err" role="alert"></div></div>
                @endif
                @if ($w !== 'order')@include('theatre.partials.when')@endif
                @include('theatre.partials.ask')
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn {{ $ox_cls }} th-save">@lang('messages.save')</button></div>
        </form></div></div>
@endforeach
<script>
// PosInnova: oxygen: one window serves every patient; each bottle says how long it lasts at the flow typed
(function () {
    var SRC = {!! json_encode($O::choices($bid), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}, T = {!! json_encode(array_map(fn ($k) => __('oxygen.' . $k), $ox_t), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
    function el(t, c, x) { var e = document.createElement(t); if (c) { e.className = c; } if (x !== undefined) { e.textContent = x; } return e; }
    function num(v) { v = parseFloat(String(v || '').replace(',', '.')); return isNaN(v) ? 0 : v; }
    function val(f, n) { var e = f.querySelector('[name="' + n + '"]:checked'); return e ? e.value : ''; }
    function box(f, n) { return f.querySelector('[name="' + n + '"]'); }
    function put(t, o) { Object.keys(o).forEach(function (k) { t = t.split(':' + k).join(o[k]); }); return t; }
    function span(m) { if (m < 60) { return Math.floor(m) + ' min'; } if (m < 2880) { return Math.floor(m / 60) + ' h'; } return T.days.replace(':n', Math.floor(m / 1440)); }
    function clock(m) {
        var d = new Date(Date.now() + m * 60000), n = new Date(), p = function (x) { return ('0' + x).slice(-2); }, h = p(d.getHours()) + ':' + p(d.getMinutes()); if (d.toDateString() === n.toDateString()) { return h; }
        n.setDate(n.getDate() + 1); return d.toDateString() === n.toDateString() ? T.tom.replace(':time', h) : p(d.getDate()) + '/' + p(d.getMonth() + 1) + ' ' + h;
    }
    function times(f) { // how long each one lasts at this flow
        var l = box(f, 'lpm'), v = f._v || {}; l = num(l && l.value);
        [].forEach.call(f.querySelectorAll('.ox-src label'), function (b) {
            var s = b._s, t = b.querySelector('.t'), others = s.lpm - (v.source === s.id ? v.lpm : 0); t.className = 't'; t.textContent = '';
            if (s.kind === 'bottle') { var m = l > 0 ? s.left / (l + others) : 0; if (l > 0) { t.textContent = put(T.lasts, { span: span(m) }) + ', ' + put(T.until, { time: clock(m) }); if (m < 60) { t.className = 't bad'; } } }
            else if (s.max) { var free = Math.round((s.max - others) * 100) / 100; t.textContent = free > 0 ? put(T.max, { n: free }) : T.busy; if (free <= 0 || l > free + .001) { t.className = 't bad'; } }
        });
    }
    function list(f) {
        var to = f.querySelector('.ox-src'), v = f._v || {}, keep = val(f, 'source_id') || (v.source ? String(v.source) : ''), g = { here: [], mach: [], store: [], away: [] }; if (! to) { return; } to.innerHTML = '';
        SRC.forEach(function (s) { var here = v.ward && s.ward === v.ward; g[s.id === v.source || (here && s.kind === 'bottle') ? 'here' : (s.kind !== 'bottle' ? (! s.ward || here || ! v.ward ? 'mach' : 'away') : (s.ward ? 'away' : 'store'))].push(s); });
        ['here', 'mach', 'store', 'away'].forEach(function (k) {
            if (! g[k].length) { return; } var into = to; g[k].sort(function (a, b) { return (b.id === v.source) - (a.id === v.source) || (b.state === 'part') - (a.state === 'part') || a.id - b.id; });
            if (k === 'away' && (g.here.length || g.store.length || g.mach.length)) { into = el('details'); into.appendChild(el('summary', '', T.away + ' (' + g[k].length + ')')); to.appendChild(into); } else { to.appendChild(el('div', 'g', T[k])); }
            g[k].forEach(function (s, n) {
                if (n === 5 && g[k].length > 6) { var d = el('details'); d.appendChild(el('summary', '', '+ ' + (g[k].length - 5))); into.appendChild(d); into = d; }
                var b = el('label'), i = el('input'), a = el('span'); i.type = 'radio'; i.name = 'source_id'; i.value = s.id; i.checked = keep === String(s.id); b._s = s;
                a.appendChild(el('b', '', s.name + (s.id === v.source ? ' (' + T.now + ')' : '')));
                a.appendChild(el('small', '', [s.kind === 'bottle' ? (s.state === 'full' ? T.full : s.bar + ' bar') + ', ' + s.size + ' L' : '', k === 'away' ? s.place : '', s.who && s.id !== v.source ? put(T.using, { names: s.who }) : ''].filter(Boolean).join(' · ')));
                b.appendChild(i); b.appendChild(a); b.appendChild(el('span', 't')); into.appendChild(b);
            });
        });
        if (! SRC.length) { to.appendChild(el('p', 'mc-amber', T.none)); }
        times(f);
    }
    function show(f) {
        var v = f._v || {}, s = SRC.filter(function (x) { return String(x.id) === val(f, 'source_id'); })[0], other = s && s.id !== v.source, on = { isbottle: v.bottle, newbottle: other && s.kind === 'bottle', oldbottle: other && v.bottle, oldbar: other && v.bottle && val(f, 'old') === 'some' };
        [].forEach.call(f.querySelectorAll('[data-ox]'), function (d) { d.style.display = on[d.dataset.ox] ? '' : 'none'; }); if (on.newbottle) { box(f, 'bar').placeholder = s.bar; }
    }
    function unask(f) { var a = f.querySelector('.th-askbox'), go = f.querySelector('.th-save'); delete f.dataset.sure; if (a) { a.style.display = 'none'; } if (go.dataset.t) { go.textContent = go.dataset.t; } }
    document.addEventListener('change', function (e) {
        var f = e.target.closest('form.ox-f'); if (! f) { return; } if (! e.target.closest('.th-askbox')) { unask(f); }
        if (e.target.name === 'who') { f._v.ward = +(e.target.selectedOptions[0].dataset.ward || 0); list(f); }
        if (e.target.name === 'goal' && e.target.dataset.min) { box(f, 'target_min').value = e.target.dataset.min; box(f, 'target_max').value = e.target.dataset.max; }
        show(f);
    });
    document.addEventListener('input', function (e) { var f = e.target.closest('form.ox-f'); if (f && e.target.name === 'lpm') { unask(f); times(f); } });
    document.addEventListener('click', function (e) {
        var q = e.target.closest('.ox-quick [data-l]');
        if (q) { var g = q.closest('form'), ms = g.querySelector('.miss[data-f=lpm]'); box(g, 'lpm').value = q.textContent; unask(g); times(g); if (ms) { ms.classList.remove('miss'); ms.querySelector('.err').textContent = ''; } return; }
        var b = e.target.closest('.ox-w'); if (! b) { return; }
        var f = document.querySelector('#' + b.dataset.thOpen + ' form'), v = JSON.parse(b.dataset.v), go = f.querySelector('.th-save'), who = f.querySelector('.ox-who'); f.reset(); f._v = v; f.dataset.url = b.dataset.url; go.dataset.t = go.dataset.t || go.textContent; go.disabled = false; unask(f);
        who.textContent = v.who; who.style.display = v.who ? '' : 'none'; if (v.key) { box(f, 'who').value = v.key; }
        ['device', 'goal'].forEach(function (n) { var r = v[n] && f.querySelector('[name=' + n + '][value="' + v[n] + '"]'); if (r) { r.checked = true; } });
        if (v.lpm && box(f, 'lpm')) { box(f, 'lpm').value = String(v.lpm); }
        if (box(f, 'target_min')) { box(f, 'target_min').value = v.min; box(f, 'target_max').value = v.max; box(f, 'order_note').value = v.note || ''; var ev = f.querySelector('[name=every_h][value="' + v.every + '"]'); if (ev) { ev.checked = true; } }
        [['.ox-gl', { bottle: v.src }], ['.ox-exp', { bar: v.bar }], ['.ox-goal', { min: v.min, max: v.max }]].forEach(function (p) { [].forEach.call(f.querySelectorAll(p[0]), function (x) { x.textContent = put(x.dataset.t, p[1]); }); });
        if (f.querySelector('.ox-old')) { f.querySelector('.ox-old').textContent = put(T.old, { bottle: v.src }); }
        if (f.querySelector('.ox-src')) { f.querySelector('.ox-src').innerHTML = ''; } list(f); show(f);
    }, true);
})();
</script>
