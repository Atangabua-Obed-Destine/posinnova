{{--
    PosInnova laboratory: how a test's result is typed (App\Utils\BloodCount). Automatic: by its name or code (FBC, NFS,
    U&E, ionogramme, LFT, bilan hépatique...); or always a blood count / kidneys and salts / liver tests; or always free
    text. Blood count: the machine's differential (5 or 3 kinds), RDW / MPV. Kidneys and liver: the laboratory's units.
    Each: the laboratory's own normal ranges for each age group. $lab_test (null: new).
--}}
@php
    $B = \App\Utils\BloodCount::class;
    $t = $lab_test ?? null;
    $o = $B::options($t);
    $panel = $t->panel ?? '';
    $sel = 'pi_fbcset_' . ($t->id ?? 'new');
    $names = collect($B::NAMES)->map(fn ($re) => preg_replace('~^/(.*)/[a-z]*$~s', '$1', $re))->all();
    $notSingle = preg_replace('~^/(.*)/[a-z]*$~s', '$1', $B::NOT_SINGLE);
@endphp
@if ($B::ready())
<div class="col-sm-12 fbcset" id="{{ $sel }}">
    <div class="form-group">
        <label for="{{ $sel }}_panel">@lang('bloodcount.set_form'):</label>
        <select name="panel" id="{{ $sel }}_panel" class="form-control fbcset-panel" style="max-width:420px;">
            <option value="" @if ($panel === '') selected @endif>@lang('bloodcount.set_auto')</option>
            @foreach ($B::PANELS as $p)
                <option value="{{ $p }}" @if ($panel === $p) selected @endif>{{ $B::setLabel($p) }}</option>
            @endforeach
            <option value="text" @if ($panel === 'text') selected @endif>@lang('bloodcount.set_text')</option>
        </select>
        @foreach ($B::PANELS as $p)
            <p class="help-block fbcset-auto" data-p="{{ $p }}" style="display:none;"><i class="fas fa-vial"></i> {{ $B::autoNowLabel($p) }}</p>
        @endforeach
    </div>
    @foreach ($B::PANELS as $p)
        @php $rname = $p === 'fbc' ? 'panel_ranges' : 'panel_ranges_' . $p; @endphp
        <div class="fbcset-more" data-p="{{ $p }}" hidden>
            @if ($p === 'fbc')
                <div class="form-group">
                    <label>@lang('bloodcount.set_diff'):</label>
                    @foreach (['5' => 'set_diff5', '3' => 'set_diff3', 'none' => 'set_diffnone'] as $v => $w)
                        <div class="radio" style="margin:2px 0;"><label><input type="radio" name="panel_diff" value="{{ $v }}" @if ($o['diff'] === (string) $v) checked @endif> @lang('bloodcount.' . $w)</label></div>
                    @endforeach
                </div>
                <div class="form-group">
                    <label>@lang('bloodcount.set_extra'):</label>
                    @foreach (['rdw', 'mpv'] as $k)
                        <label class="checkbox-inline"><input type="checkbox" name="panel_extra[]" value="{{ $k }}" @if (in_array($k, $o['extra'], true)) checked @endif> @lang('bloodcount.p_' . $k)</label>
                    @endforeach
                </div>
            @elseif (count($B::systemsFor($p)) > 1)
                <div class="form-group">
                    <label>@lang('bloodcount.set_units'):</label>
                    @foreach ($B::systemsFor($p) as $u)
                        <div class="radio" style="margin:2px 0;"><label><input type="radio" class="fbcset-u" name="panel_units_{{ $p }}" value="{{ $u }}" @if ($o['units'] === $u) checked @endif> {{ $B::unitLabel($u, $p) }}</label></div>
                    @endforeach
                    <p class="help-block">@lang('bloodcount.set_units_hint')</p>
                </div>
            @endif
            <details class="fbcset-ranges">
                <summary style="cursor:pointer;font-weight:600;">@lang('bloodcount.set_ranges')</summary>
                <p class="help-block">@lang('bloodcount.set_ranges_hint')</p>
                <div class="btn-group fbcset-tabs" role="group" style="flex-wrap:wrap;display:flex;gap:4px;margin-bottom:6px;">
                    @foreach ($B::GROUPS as $i => $g)
                        <button type="button" class="btn btn-xs {{ $i === 3 ? 'btn-primary' : 'btn-default' }}" data-g="{{ $g }}">@lang('bloodcount.g_' . $g)</button>
                    @endforeach
                </div>
                @foreach ($B::GROUPS as $i => $g)
                    <div class="table-responsive fbcset-g" data-g="{{ $g }}" @if ($i !== 3) hidden @endif>
                        <table class="table table-condensed" style="margin:0;max-width:520px;">
                            @foreach ($B::KEYS[$p] as $k)
                                @php
                                    [$unit, $f, $dec] = $B::unit($t, $k);
                                    $r = $B::rangeBase($t, $g, $k); $d = $B::RANGES[$g][$k] ?? null; $own = $r && $d && ($r[0] != $d[0] || $r[1] != $d[1]);
                                    $us = ['si' => [$B::PARAMS[$k][0], 1, $B::PARAMS[$k][1]]] + ($B::UNITS[$k] ?? []);
                                    $fd = $p === 'fbc' ? 2 : $dec;
                                @endphp
                                <tr @if ($own) style="background:#fffbeb;" @endif data-u="{{ json_encode($us) }}" data-f="{{ $f }}">
                                    <td style="vertical-align:middle;">@lang('bloodcount.p_' . $k) <small class="text-muted fbcset-unit">{{ $unit }}</small></td>
                                    <td style="width:90px;"><input type="text" inputmode="decimal" class="form-control input-sm" name="{{ $rname }}[{{ $g }}][{{ $k }}][0]" value="{{ $r ? $B::out($B::shown($r[0], $f, $dec), $dec, max(0, $fd - $dec)) : '' }}" aria-label="{{ __('bloodcount.p_' . $k) }} {{ __('bloodcount.set_low') }}"></td>
                                    <td style="width:20px;vertical-align:middle;">–</td>
                                    <td style="width:90px;"><input type="text" inputmode="decimal" class="form-control input-sm" name="{{ $rname }}[{{ $g }}][{{ $k }}][1]" value="{{ $r ? $B::out($B::shown($r[1], $f, $dec), $dec, max(0, $fd - $dec)) : '' }}" aria-label="{{ __('bloodcount.p_' . $k) }} {{ __('bloodcount.set_high') }}"></td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endforeach
            </details>
        </div>
    @endforeach
</div>
<script>
    (function () {
        var box = document.getElementById(@json($sel));
        if (!box) { return; }
        var form = box.closest('form'), sel = box.querySelector('.fbcset-panel'), names = @json($names), singles = @json($B::SINGLES), not1 = new RegExp(@json($notSingle), 'i'), res = {};
        Object.keys(names).forEach(function (p) { res[p] = new RegExp(names[p], 'i'); });
        function looks() {
            var n = form && form.querySelector('[name="name"]'), c = form && form.querySelector('[name="code"]'), nm = n ? n.value : '', s = nm + ' ' + (c ? c.value : '');
            for (var p in res) {
                if (singles.indexOf(p) >= 0) { if (!not1.test(nm) && res[p].test(nm)) { return p; } continue; }
                if (res[p].test(s)) { return p; }
            }
            return '';
        }
        function show() {
            var auto = sel.value === '' ? looks() : '', p = auto || (sel.value === 'text' ? '' : sel.value);
            [].forEach.call(box.querySelectorAll('.fbcset-auto'), function (x) { x.style.display = x.getAttribute('data-p') === auto ? '' : 'none'; });
            [].forEach.call(box.querySelectorAll('.fbcset-more'), function (x) { x.hidden = x.getAttribute('data-p') !== p; });
        }
        sel.addEventListener('change', show);
        if (form) { form.addEventListener('input', function (e) { if (e.target.name === 'name' || e.target.name === 'code') { show(); } }); }
        box.addEventListener('click', function (e) {
            var b = e.target.closest('.fbcset-tabs [data-g]');
            if (!b) { return; }
            var more = b.closest('.fbcset-more');
            [].forEach.call(more.querySelectorAll('.fbcset-tabs [data-g]'), function (x) { x.classList.toggle('btn-primary', x === b); x.classList.toggle('btn-default', x !== b); });
            [].forEach.call(more.querySelectorAll('.fbcset-g'), function (x) { x.hidden = x.getAttribute('data-g') !== b.getAttribute('data-g'); });
        });
        // another unit: the ranges shown are turned into it (they are saved in the unit chosen)
        box.addEventListener('change', function (e) {
            if (!e.target.classList.contains('fbcset-u')) { return; }
            var sys = e.target.value;
            [].forEach.call(e.target.closest('.fbcset-more').querySelectorAll('tr[data-u]'), function (tr) {
                var us = JSON.parse(tr.getAttribute('data-u')), u = us[sys] || us.si, was = parseFloat(tr.getAttribute('data-f'));
                [].forEach.call(tr.querySelectorAll('input'), function (i) {
                    var v = parseFloat(String(i.value).replace(',', '.'));
                    if (!isNaN(v)) { i.value = String(parseFloat((v * was / u[1]).toFixed(u[2]))); }
                });
                tr.setAttribute('data-f', u[1]);
                tr.querySelector('.fbcset-unit').textContent = u[0];
            });
        });
        show();
    })();
</script>
@endif
