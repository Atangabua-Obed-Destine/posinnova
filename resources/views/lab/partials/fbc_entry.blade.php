{{--
    PosInnova laboratory: a blood test typed value by value (App\Utils\BloodCount): the full blood count, the kidneys
    and salts (U&E) or the liver tests (LFT), in the units the laboratory chose for the test. One box per value, the patient's
    normal range beside it, the flag shown while typing, the value of the last blood count. $line (LabRequestLine), $pd
    (the patient's details), $contact_id, $name (the field name the values go under, e.g. results[12][p]), $values (typed values
    to start from: [key => value]), $notes (null: no notes box), $id (unique on the page). A paper from another facility
    (no request line): $line null, $entry_test (BloodCount::testForOutside), $entry_at (its date), $entry_before
    (BloodCount::before for it), $entry_paper (true: "type the values from the paper").
--}}
@php
    $B = \App\Utils\BloodCount::class;
    $test = $entry_test ?? $B::testOf($line);
    $keys = $B::keys($test);
    $panel = $B::panelOf($test) ?? 'fbc';
    $group = $B::group(optional($pd)->date_of_birth, optional($pd)->sex, ($entry_at ?? null) ?: (optional($line)->resulted_at ?: now()));
    $diff = $B::diffKeys($test);
    $before = isset($entry_test) ? ($entry_before ?? []) : $B::before($contact_id, $line->id, $panel);
    $prevAt = $before ? (reset($before)->at ?? null) : null;
    $anc = $B::spec($test, 'anc', $group);
    $words = collect(['f_normal', 'f_low', 'f_high', 'f_critical_low', 'f_critical_high', 'diff_sum', 'anc_auto'])->mapWithKeys(fn ($w) => [$w => __('bloodcount.' . $w)])->all()
        + ['impossible' => __('bloodcount.f_impossible')];
@endphp
<div class="fbc fbc-{{ $panel }}" id="{{ $id }}" data-panel="{{ $panel }}" data-words="{{ json_encode($words) }}" data-anc="{{ json_encode([$anc['low'], $anc['high'], $anc['clo']]) }}">
    <p class="fbc-hint"><i class="fas fa-vial" aria-hidden="true"></i>
        @if (! empty($entry_paper))
            {{ $group ? __('bloodcount.hint_paper', ['group' => __('bloodcount.g_' . $group)]) : __('bloodcount.hint_paper_nogroup') }}
        @else
            {{ $group ? __('bloodcount.hint', ['group' => __('bloodcount.g_' . $group)]) : __('bloodcount.hint_nogroup') }}
        @endif
        @if ($prevAt)<br><span class="fbc-prev-on">{{ $B::beforeLabel($panel, \Carbon\Carbon::parse($prevAt)->format('d/m/Y')) }}@if (! empty(reset($before)->where)) · {{ reset($before)->where }}@endif</span>@endif
    </p>
    <div class="fbc-head" aria-hidden="true">
        <span>@lang('bloodcount.col_value')</span><span>@lang('bloodcount.col_result')</span><span>@lang('bloodcount.col_range')</span><span>@lang('bloodcount.col_flag')</span>@if ($before)<span>@lang('bloodcount.col_before')</span>@endif
    </div>
    @foreach ($keys as $k)
        @php
            $sp = $B::spec($test, $k, $group);
            $dec = $sp['dec'];
            $v = $values[$k] ?? '';
            $req = $sp['required'];
        @endphp
        @if ($diff && $k === $diff[0])
            <div class="fbc-sub">@lang('bloodcount.diff_title')</div>
        @endif
        <div class="fbc-row" data-k="{{ $k }}" data-part="{{ $sp['part'] }}" data-lo="{{ $sp['low'] }}" data-hi="{{ $sp['high'] }}" data-clo="{{ $sp['clo'] }}" data-chi="{{ $sp['chi'] }}" data-min="{{ $sp['min'] }}" data-max="{{ $sp['max'] }}">
            <label class="fbc-label" for="{{ $id }}_{{ $k }}">@lang('bloodcount.p_' . $k)@if ($req) <span class="fbc-req" title="*">*</span>@endif</label>
            <span class="fbc-in"><input type="text" inputmode="decimal" autocomplete="off" class="form-control fbc-v" id="{{ $id }}_{{ $k }}" name="{{ $name }}[{{ $k }}]" value="{{ $v }}" @if ($req) data-req="1" @endif><span class="fbc-unit">{{ $sp['unit'] }}</span></span>
            <span class="fbc-range">{{ $sp['low'] !== null ? $B::out($sp['low'], $dec, 1) . ' – ' . $B::out($sp['high'], $dec, 1) : '' }}</span>
            <span class="fbc-flag" data-flag></span>
            @if ($before)<span class="fbc-before">{{ isset($before[$k]) ? $B::out($before[$k]->value, $B::decFor($k, $before[$k]->unit)) . ($before[$k]->unit !== $sp['unit'] ? ' ' . $before[$k]->unit : '') . $B::arrow($before[$k]->flag) : '' }}</span>@endif
        </div>
        @if ($diff && $k === end($diff))
            <div class="fbc-sum" data-sum></div>
            @if (in_array('neut', $diff, true) || in_array('gran', $diff, true))<div class="fbc-sum" data-ancline></div>@endif
        @endif
    @endforeach
    <p class="fbc-note"><i class="fas fa-bell" aria-hidden="true"></i> @lang('bloodcount.critical_note')</p>
    @if ($notes !== null)
        <label class="fbc-label" for="{{ $id }}_notes" style="margin-top:8px;">{{ __($panel === 'fbc' ? 'bloodcount.notes' : 'bloodcount.notes_chem') }}</label>
        <textarea name="{{ $notes }}" id="{{ $id }}_notes" class="form-control pi-points pi-quiet" rows="1" maxlength="2000">{{ $notes_value ?? '' }}</textarea>
    @endif
</div>
@once
<style>
    .fbc-hint { color: #475569; font-size: 13px; margin: 0 0 10px; }
    .fbc-prev-on { color: #64748b; }
    .fbc-head, .fbc-row { display: grid; grid-template-columns: minmax(0, 2fr) minmax(150px, 1.4fr) minmax(0, 1fr) minmax(0, 1.4fr) minmax(0, .8fr); gap: 4px 10px; align-items: center; }
    .fbc-head { font-size: 12px; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: .02em; padding: 0 4px 4px; border-bottom: 1px solid #e5e7eb; }
    .fbc-row { padding: 5px 4px; border-bottom: 1px solid #f1f5f9; }
    .fbc-row.fbc-low, .fbc-row.fbc-high { background: #fffbeb; }
    .fbc-row.fbc-critical_low, .fbc-row.fbc-critical_high, .fbc-row.fbc-bad { background: #fef2f2; }
    .fbc-label { font-weight: 600; font-size: 14px; color: #1e293b; margin: 0; }
    .fbc-req { color: #dc2626; }
    .fbc-in { display: flex; align-items: center; gap: 6px; }
    .fbc-in .form-control { font-size: 16px; font-weight: 700; max-width: 96px; text-align: right; padding: 4px 8px; height: 36px; }
    .fbc-unit { color: #64748b; font-size: 12px; white-space: nowrap; }
    .fbc-range { color: #475569; font-size: 13px; }
    .fbc-before { color: #64748b; font-size: 13px; }
    .fbc-flag { font-size: 12px; font-weight: 700; }
    .fbc-flag .fl { display: inline-block; padding: 2px 8px; border-radius: 999px; }
    .fbc-flag .fl-normal { background: #dcfce7; color: #166534; }
    .fbc-flag .fl-low, .fbc-flag .fl-high { background: #fef3c7; color: #92400e; }
    .fbc-flag .fl-critical_low, .fbc-flag .fl-critical_high, .fbc-flag .fl-bad { background: #dc2626; color: #fff; }
    .fbc-sub { margin: 10px 0 2px; font-weight: 700; color: #0f766e; font-size: 13px; }
    .fbc-sum { font-size: 13px; color: #334155; padding: 4px; }
    .fbc-sum.off { color: #b45309; font-weight: 700; }
    .fbc-sum.crit { color: #dc2626; font-weight: 700; }
    .fbc-note { color: #64748b; font-size: 12px; margin: 8px 0 0; }
    @media (max-width: 767px) {
        .fbc-head { display: none; }
        /* the number box keeps its width; a long flag ("Très bas : prévenir le médecin tout de suite") wraps beside it */
        .fbc-row { grid-template-columns: minmax(130px, auto) minmax(0, 1fr); grid-template-areas: "l l" "i f" "r b"; padding: 8px 4px; }
        .fbc-flag .fl { white-space: normal; line-height: 1.3; }
        .fbc-label { grid-area: l; }
        .fbc-in { grid-area: i; }
        .fbc-flag { grid-area: f; text-align: right; }
        .fbc-range { grid-area: r; font-size: 12px; }
        .fbc-before { grid-area: b; text-align: right; font-size: 12px; }
        .fbc-in .form-control { max-width: 120px; }
    }
</style>
<script>
    // PosInnova: the flag of each value while it is typed (the server decides again when saving)
    window.PiFbc = window.PiFbc || (function () {
        function num(s) { s = String(s || '').replace(',', '.').replace(/\s+/g, ''); return s === '' ? null : (/^-?\d+(\.\d+)?$/.test(s) ? parseFloat(s) : NaN); }
        function f(x) { return x === '' || x === null || x === undefined ? null : parseFloat(x); }
        function fmt(n, d) { return n.toFixed(d); } // as the lab writes it: 2.50, 100.0
        function flagOf(row, v) {
            var clo = f(row.getAttribute('data-clo')), chi = f(row.getAttribute('data-chi')), lo = f(row.getAttribute('data-lo')), hi = f(row.getAttribute('data-hi'));
            if (clo !== null && v < clo) { return 'critical_low'; }
            if (chi !== null && v > chi) { return 'critical_high'; }
            if (lo !== null && v < lo) { return 'low'; }
            if (hi !== null && v > hi) { return 'high'; }
            return 'normal';
        }
        function badge(el, cls, text) { el.innerHTML = cls ? '<span class="fl fl-' + cls + '"></span>' : ''; if (cls) { el.firstChild.textContent = text; } }
        function update(box) {
            var W = JSON.parse(box.getAttribute('data-words') || '{}'), sum = 0, nd = 0, vals = {};
            [].forEach.call(box.querySelectorAll('.fbc-row'), function (row) {
                var v = num(row.querySelector('.fbc-v').value), el = row.querySelector('[data-flag]'), fl = '';
                row.className = 'fbc-row';
                if (v === null) { badge(el, '', ''); return; }
                if (isNaN(v) || v < f(row.getAttribute('data-min')) || v > f(row.getAttribute('data-max'))) { fl = 'bad'; badge(el, 'bad', W.impossible); }
                else { fl = flagOf(row, v); badge(el, fl, W['f_' + fl]); vals[row.getAttribute('data-k')] = v; }
                row.classList.add('fbc-' + fl);
                if (fl !== 'bad' && /^d[35]$/.test(row.getAttribute('data-part'))) { sum += v; nd++; }
            });
            var s = box.querySelector('[data-sum]');
            if (s) { s.textContent = nd ? W.diff_sum.replace(':sum', fmt(sum, 1)) : ''; s.className = 'fbc-sum' + (nd && Math.abs(sum - 100) > 3 ? ' off' : ''); }
            var a = box.querySelector('[data-ancline]'), pct = vals.neut !== undefined ? vals.neut : vals.gran;
            if (a) {
                var r = JSON.parse(box.getAttribute('data-anc') || '[]');
                if (pct !== undefined && vals.wbc !== undefined) {
                    var anc = vals.wbc * pct / 100;
                    a.textContent = W.anc_auto.replace(':v', fmt(anc, 2));
                    a.className = 'fbc-sum' + (r[2] !== null && anc < r[2] ? ' crit' : ((r[0] !== null && anc < r[0]) || (r[1] !== null && anc > r[1]) ? ' off' : ''));
                } else { a.textContent = ''; }
            }
        }
        document.addEventListener('input', function (e) { var b = e.target.closest && e.target.closest('.fbc'); if (b) { update(b); } });
        function all() { [].forEach.call(document.querySelectorAll('.fbc'), update); }
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', all); } else { all(); }
        return {
            update: update,
            // "Hb 6.1 · WBC 3.2 · …" for the check before recording; '' when nothing typed
            summary: function (box) {
                var W = JSON.parse(box.getAttribute('data-words') || '{}');
                return [].map.call(box.querySelectorAll('.fbc-row'), function (row) {
                    var v = row.querySelector('.fbc-v').value.trim(), fl = row.querySelector('[data-flag]').textContent;
                    return v ? row.querySelector('.fbc-label').firstChild.textContent.trim() + ' ' + v + (fl && fl !== W.f_normal ? ' (' + fl + ')' : '') : '';
                }).filter(Boolean).join(' · ');
            },
            // the first needed value left empty (Hb, white cells, platelets), or null; kidneys and liver: the first box when none is typed
            missing: function (box) {
                if (box.getAttribute('data-panel') !== 'fbc') {
                    var ins = box.querySelectorAll('.fbc-v');
                    return [].some.call(ins, function (i) { return i.value.trim() !== ''; }) ? null : (ins[0] || null);
                }
                return [].filter.call(box.querySelectorAll('.fbc-v[data-req]'), function (i) { return i.value.trim() === ''; })[0] || null;
            },
            bad: function (box) { return box.querySelector('.fbc-row.fbc-bad .fbc-v'); }
        };
    })();
</script>
@endonce
