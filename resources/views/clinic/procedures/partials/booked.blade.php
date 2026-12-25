{{--
    PosInnova: the procedures asked at the front desk (already on the bill): the doctor says done or not done, and what
    he found (App\Utils\ClinicProcedures::finishBooked). $bk_rows: ClinicProcedures::bookedOf(); $bk_default: 'done' on
    the short page (what the patient came for), null in the consultation form (the doctor must say).
    Sends proc_booked[id] = done | not, proc_booked_findings[id].
--}}
<div class="bk-box" id="bk_box">
    <strong><i class="fas fa-clipboard-list" aria-hidden="true"></i> @lang('procedures.v_booked')</strong>
    <p class="bk-hint">@lang('procedures.v_booked_hint')</p>
    @foreach ($bk_rows as $p)
        @php
            $bk_name = \App\Utils\ClinicProcedures::displayName($p);
            $bk_say = old('proc_booked.'.$p->id, $bk_default ?? null);
            $bk_paid = in_array($p->pay, ['paid', 'partial'], true);
        @endphp
        <div class="bk-row" data-id="{{ $p->id }}">
            <div class="bk-head">
                <span class="bk-name">{{ $bk_name }}</span>
                @if ((float) $p->fee > 0)<small class="text-muted">@format_currency($p->fee)</small>@endif
                <span class="label label-{{ ['paid' => 'success', 'partial' => 'warning', 'due' => 'danger'][$p->pay] ?? 'default' }}">@lang('procedures.pay_'.$p->pay)</span>
                <span class="bk-say" role="radiogroup" aria-label="{{ $bk_name }}">
                    <label class="bk-opt bk-yes"><input type="radio" name="proc_booked[{{ $p->id }}]" value="done" @checked($bk_say === 'done')> @lang('procedures.v_done')</label>
                    <label class="bk-opt bk-no"><input type="radio" name="proc_booked[{{ $p->id }}]" value="not" @checked($bk_say === 'not')> @lang('procedures.v_not')</label>
                </span>
            </div>
            @if ($bk_paid)<p class="bk-paid small" @if ($bk_say !== 'not') hidden @endif>@lang('procedures.v_not_paid')</p>@endif
            <textarea name="proc_booked_findings[{{ $p->id }}]" class="form-control pi-points bk-find" rows="2" maxlength="5000" aria-label="{{ __('procedures.findings') }}: {{ $bk_name }}"
                      placeholder="{{ __('procedures.findings_ph') }}" @if ($bk_say === 'not') hidden @endif>{{ old('proc_booked_findings.'.$p->id, $p->findings) }}</textarea>
        </div>
    @endforeach
</div>
<style>
    .bk-box { background:#eff6ff; border:1px solid #bfdbfe; border-radius:10px; padding:10px 12px; margin-bottom:12px; }
    .bk-hint { color:#475467; margin:2px 0 6px; font-size:13px; }
    .bk-row { background:#fff; border:1px solid #dbeafe; border-radius:8px; padding:8px 10px; margin-top:8px; }
    .bk-row.bk-ask { border-color:#f04438; box-shadow:0 0 0 2px #fee4e2; }
    .bk-head { display:flex; flex-wrap:wrap; align-items:center; gap:6px 10px; }
    .bk-name { font-weight:700; font-size:15px; }
    .bk-say { display:inline-flex; gap:8px; margin-left:auto; }
    .bk-opt { display:inline-flex; align-items:center; gap:6px; margin:0; min-height:40px; padding:6px 14px; border:1px solid #d0d5dd; border-radius:999px; font-weight:600; cursor:pointer; background:#fff; }
    .bk-opt input { margin:0; }
    .bk-opt.is-on.bk-yes { background:#ecfdf3; border-color:#12b76a; color:#027a48; }
    .bk-opt.is-on.bk-no { background:#fef3f2; border-color:#f97066; color:#b42318; }
    .bk-paid { color:#b54708; margin:6px 0 0; }
    .bk-find { margin-top:8px; }
    .bk-paid[hidden], .bk-find[hidden], .bk-find[hidden] + .pi-pts-btn { display:none !important; }
    @media (max-width:600px) { .bk-say { margin-left:0; width:100%; } .bk-opt { flex:1; justify-content:center; } }
</style>
<script>
(function () {
    var box = document.getElementById('bk_box'), form = box.closest('form');
    function look(row) {
        var on = row.querySelector('input[type=radio]:checked'), v = on ? on.value : '';
        row.querySelectorAll('.bk-opt').forEach(function (l) { l.classList.toggle('is-on', l.querySelector('input').checked); });
        var t = row.querySelector('.bk-find'), p = row.querySelector('.bk-paid');
        if (t) { t.hidden = v === 'not'; }
        if (p) { p.hidden = v !== 'not'; }
        if (v) { row.classList.remove('bk-ask'); }
    }
    box.querySelectorAll('.bk-row').forEach(function (row) { look(row); row.addEventListener('change', function () { look(row); }); });
    if (! form) { return; }
    form.addEventListener('submit', function (e) {
        var b = e.submitter;
        if (b && b.name === 'action' && b.value === 'draft') { return; }   // saved to go on later: nothing to say yet
        var bad = [].find.call(box.querySelectorAll('.bk-row'), function (r) { return ! r.querySelector('input[type=radio]:checked'); });
        if (! bad) { return; }
        e.preventDefault(); e.stopImmediatePropagation();
        bad.classList.add('bk-ask'); bad.scrollIntoView({ block: 'center', behavior: 'smooth' });
        if (window.toastr) { toastr.error({!! json_encode(__('procedures.err_say_booked')) !!}.replace(':name', bad.querySelector('.bk-name').textContent.trim())); }
    }, true);
})();
</script>
