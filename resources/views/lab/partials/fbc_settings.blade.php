{{--
    PosInnova laboratory: how a test's result is typed (App\Utils\BloodCount). Automatic: a blood count when its name or code
    says so (FBC, NFS, hémogramme...); or always a blood count; or always free text. For a blood count: the differential of
    the machine (5 or 3 kinds), RDW / MPV, and the machine's own normal ranges for each age group. $lab_test (null: new).
--}}
@php
    $B = \App\Utils\BloodCount::class;
    $t = $lab_test ?? null;
    $o = $B::options($t);
    $panel = $t->panel ?? '';
    $sel = 'pi_fbcset_' . ($t->id ?? 'new');
@endphp
@if ($B::ready())
<div class="col-sm-12 fbcset" id="{{ $sel }}">
    <div class="form-group">
        <label for="{{ $sel }}_panel">@lang('bloodcount.set_form'):</label>
        <select name="panel" id="{{ $sel }}_panel" class="form-control fbcset-panel" style="max-width:420px;">
            <option value="" @if ($panel === '') selected @endif>@lang('bloodcount.set_auto')</option>
            <option value="fbc" @if ($panel === 'fbc') selected @endif>@lang('bloodcount.set_fbc')</option>
            <option value="text" @if ($panel === 'text') selected @endif>@lang('bloodcount.set_text')</option>
        </select>
        <p class="help-block fbcset-auto" hidden><i class="fas fa-vial"></i> @lang('bloodcount.set_auto_now')</p>
    </div>
    <div class="fbcset-more" hidden>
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
                        @foreach (array_keys($B::PARAMS) as $k)
                            @php $r = $B::range($t, $g, $k); $d = $B::RANGES[$g][$k] ?? null; $own = $r && $d && ($r[0] != $d[0] || $r[1] != $d[1]); @endphp
                            <tr @if ($own) style="background:#fffbeb;" @endif>
                                <td style="vertical-align:middle;">@lang('bloodcount.p_' . $k) <small class="text-muted">{{ $B::PARAMS[$k][0] }}</small></td>
                                <td style="width:90px;"><input type="text" inputmode="decimal" class="form-control input-sm" name="panel_ranges[{{ $g }}][{{ $k }}][0]" value="{{ $r ? $B::fmt($r[0], 2) : '' }}" aria-label="{{ __('bloodcount.p_' . $k) }} {{ __('bloodcount.set_low') }}"></td>
                                <td style="width:20px;vertical-align:middle;">–</td>
                                <td style="width:90px;"><input type="text" inputmode="decimal" class="form-control input-sm" name="panel_ranges[{{ $g }}][{{ $k }}][1]" value="{{ $r ? $B::fmt($r[1], 2) : '' }}" aria-label="{{ __('bloodcount.p_' . $k) }} {{ __('bloodcount.set_high') }}"></td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        </details>
    </div>
</div>
<script>
    (function () {
        var box = document.getElementById(@json($sel));
        if (!box) { return; }
        var form = box.closest('form'), sel = box.querySelector('.fbcset-panel');
        var re = /full\s*blood\s*count|complete\s*blood\s*count|blood\s*count|num[eé]ration\s*formule|h[eé]mogramme|\b(nfs|fbc|cbc)\b/i;
        function looks() {
            var n = form && form.querySelector('[name="name"]'), c = form && form.querySelector('[name="code"]');
            return re.test((n ? n.value : '') + ' ' + (c ? c.value : ''));
        }
        function show() {
            var auto = sel.value === '' && looks();
            box.querySelector('.fbcset-auto').hidden = !auto;
            box.querySelector('.fbcset-more').hidden = !(sel.value === 'fbc' || auto);
        }
        sel.addEventListener('change', show);
        if (form) { form.addEventListener('input', function (e) { if (e.target.name === 'name' || e.target.name === 'code') { show(); } }); }
        box.addEventListener('click', function (e) {
            var b = e.target.closest('.fbcset-tabs [data-g]');
            if (!b) { return; }
            [].forEach.call(box.querySelectorAll('.fbcset-tabs [data-g]'), function (x) { x.classList.toggle('btn-primary', x === b); x.classList.toggle('btn-default', x !== b); });
            [].forEach.call(box.querySelectorAll('.fbcset-g'), function (x) { x.hidden = x.getAttribute('data-g') !== b.getAttribute('data-g'); });
        });
        show();
    })();
</script>
@endif
