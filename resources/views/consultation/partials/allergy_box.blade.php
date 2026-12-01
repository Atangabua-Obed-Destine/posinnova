{{--
    PosInnova hospital step 3: the patient's allergies at the top of the consultation (App\Utils\ClinicAllergies).
    Not asked yet → ask now (no known allergy / which ones), recorded on the patient's file at once.
    window.PiAllergy carries the rules the prescription rows are checked against (same rules as the server).
    $allergy, $allergy_rules, $patient
--}}
@php
    $alg_can = auth()->user()->can('patient.update') || auth()->user()->can('consultation.create');
    $alg_common = collect(\App\Utils\ClinicAllergies::COMMON)->map(fn ($k) => __('phealth.alg_' . $k))->all();
    $alg_t = [
        'none' => __('phealth.alg_none'), 'not_asked' => __('phealth.alg_not_asked'), 'title' => __('phealth.alg_title'),
        'asked_on' => __('phealth.alg_asked_on'), 'saved' => __('phealth.alg_saved'), 'error' => __('messages.something_went_wrong'),
        'reason_ph' => __('phealth.alg_reason_ph'), 'reason_label' => __('phealth.alg_reason_label'), 'hit_tag' => __('phealth.alg_hit_tag'),
    ];
@endphp
<div id="alg_box" class="alg-box alg-{{ $allergy['status'] }}" role="status" aria-live="polite">
    <div class="alg-line">
        <span class="alg-ico" aria-hidden="true"><i class="fas {{ $allergy['status'] === 'known' ? 'fa-exclamation-triangle' : ($allergy['status'] === 'none' ? 'fa-check-circle' : 'fa-question-circle') }}"></i></span>
        <span class="alg-text">
            @if ($allergy['status'] === 'known')
                <strong>@lang('phealth.alg_title'):</strong>
                @foreach ($allergy['list'] as $a)<span class="alg-chip">{{ $a }}</span>@endforeach
            @elseif ($allergy['status'] === 'none')
                <strong>@lang('phealth.alg_none')</strong>
                @if ($allergy['checked_at'])<small class="alg-when">· {{ __('phealth.alg_asked_on', ['date' => \Carbon::parse($allergy['checked_at'])->format('d/m/Y')]) }}</small>@endif
            @else
                <strong>@lang('phealth.alg_not_asked')</strong> <span>@lang('phealth.alg_ask_now')</span>
            @endif
        </span>
        @if ($alg_can)
            <span class="alg-acts">
                @if ($allergy['status'] !== 'none')
                    <button type="button" class="alg-btn" id="alg_none_btn">@lang('phealth.alg_btn_none')</button>
                @endif
                <button type="button" class="alg-btn alg-btn-red" id="alg_add_btn">{{ $allergy['status'] === 'known' ? __('phealth.alg_btn_more') : __('phealth.alg_btn_has') }}</button>
            </span>
        @endif
    </div>
    @if ($alg_can)
        <div class="alg-edit" id="alg_edit" hidden>
            <div class="alg-common" role="group" aria-label="@lang('phealth.alg_common')">
                @foreach ($alg_common as $c)<button type="button" class="alg-pick" data-v="{{ $c }}">{{ $c }}</button>@endforeach
            </div>
            <div class="alg-row">
                <label for="alg_input" class="sr-only">@lang('phealth.alg_input_label')</label>
                <input type="text" id="alg_input" maxlength="250" class="form-control" placeholder="@lang('phealth.alg_input_ph')">
                <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-bg-red-600 tw-text-white tw-border-none" id="alg_save">@lang('phealth.alg_save')</button>
            </div>
        </div>
    @endif
</div>
<style>
    .alg-box { margin-top: 8px; border-radius: 10px; padding: 8px 12px; font-size: 14px; }
    .alg-known { background: #fef3f2; border: 1px solid #fda29b; color: #912018; }
    .alg-none { background: #ecfdf3; border: 1px solid #abefc6; color: #05603a; }
    .alg-unknown { background: #fffaeb; border: 1px solid #fedf89; color: #7a2e0e; }
    .alg-line { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; }
    .alg-text { flex: 1 1 260px; }
    .alg-chip { display: inline-block; background: #fff; border: 1px solid #fda29b; border-radius: 999px; padding: 1px 10px; margin: 2px 4px 2px 0; font-weight: 700; }
    .alg-when { opacity: .8; }
    .alg-acts { display: flex; gap: 6px; flex-wrap: wrap; }
    .alg-btn { min-height: 34px; padding: 0 12px; border-radius: 8px; border: 1px solid currentColor; background: #fff; color: inherit; font-weight: 600; }
    .alg-btn-red { color: #b42318; }
    .alg-edit { margin-top: 8px; }
    .alg-common { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; }
    .alg-pick { border: 1px solid #d0d5dd; background: #fff; border-radius: 999px; padding: 4px 12px; min-height: 32px; color: #344054; }
    .alg-pick.is-on { background: #fee4e2; border-color: #f04438; color: #912018; font-weight: 700; }
    .alg-row { display: flex; gap: 8px; }
    .alg-row .form-control { flex: 1; }
    #prescription_rows .rx-alg { margin-top: 6px; background: #fef3f2; border: 1px solid #f04438; border-radius: 8px; padding: 6px 8px; color: #912018; font-size: 13px; }
    #prescription_rows .rx-alg strong { display: block; }
    #prescription_rows .rx-alg input { margin-top: 4px; }
    #prescription_rows tr.rx-has-alg > td:first-child { box-shadow: inset 4px 0 0 #f04438; }
    .ui-autocomplete .rx-alg-tag { color: #b42318; font-weight: 700; }
</style>
<script>
/* PosInnova: allergy rules (App\Utils\ClinicAllergies::rulesFromText) — the same matching as the server */
(function () {
    var A = window.PiAllergy = {
        rules: @json($allergy_rules),
        t: @json($alg_t),
        norm: function (s) {
            s = String(s || '').toLowerCase().replace(/œ/g, 'oe').replace(/æ/g, 'ae').replace(/’/g, "'");
            try { s = s.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (e) { /* old browser */ }
            return s.replace(/\s+/g, ' ').trim();
        },
        hasWord: function (text, term) {
            if (!term || term.length < 3) { return false; }
            return new RegExp('(^|[^a-z0-9])' + term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).test(text);
        },
        match: function (name) {
            var n = A.norm(name), i, j, k, r;
            if (!n) { return null; }
            for (i = 0; i < A.rules.length; i++) {
                r = A.rules[i];
                for (j = 0; j < r.terms.length; j++) {
                    if (A.hasWord(n, r.terms[j])) { return { allergy: r.allergy, kind: 'same', label: r.label }; }
                }
            }
            for (i = 0; i < A.rules.length; i++) {
                r = A.rules[i];
                for (k = 0; k < (r.related || []).length; k++) {
                    for (j = 0; j < r.related[k].terms.length; j++) {
                        if (A.hasWord(n, r.related[k].terms[j])) { return { allergy: r.allergy, kind: 'related', label: r.related[k].label }; }
                    }
                }
            }
            return null;
        },
        onChange: [],
    };

    // jQuery comes with the page's scripts, after this box
    document.addEventListener('DOMContentLoaded', wire);
    function wire() {
    var box = document.getElementById('alg_box');
    if (!box || !document.getElementById('alg_add_btn')) { return; }
    var url = @json(action([\App\Http\Controllers\ClinicPublicHealthController::class, 'allergies'], [$patient->id]));
    var edit = document.getElementById('alg_edit'), input = document.getElementById('alg_input');
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    function paint(sum) {
        box.className = 'alg-box alg-' + sum.status;
        var ico = box.querySelector('.alg-ico i');
        ico.className = 'fas ' + (sum.status === 'known' ? 'fa-exclamation-triangle' : (sum.status === 'none' ? 'fa-check-circle' : 'fa-question-circle'));
        var html;
        if (sum.status === 'known') {
            html = '<strong>' + esc(A.t.title) + ':</strong> ' + sum.list.map(function (a) { return '<span class="alg-chip">' + esc(a) + '</span>'; }).join('');
        } else if (sum.status === 'none') {
            html = '<strong>' + esc(A.t.none) + '</strong> <small class="alg-when">· ' + esc(A.t.asked_on.replace(':date', sum.date || '')) + '</small>';
        } else {
            html = '<strong>' + esc(A.t.not_asked) + '</strong>';
        }
        box.querySelector('.alg-text').innerHTML = html;
        var nb = document.getElementById('alg_none_btn');
        if (nb) { nb.hidden = sum.status === 'none'; }
        A.rules = sum.rules || [];
        A.onChange.forEach(function (fn) { fn(); });
    }
    function send(data) {
        data._token = @json(csrf_token());
        $.post(url, data).done(function (r) {
            if (r && r.success) {
                paint(r.summary);
                edit.hidden = true;
                input.value = '';
                $(edit).find('.alg-pick').removeClass('is-on');
                if (window.toastr) { toastr.success(A.t.saved); }
            } else if (window.toastr) { toastr.error((r && r.msg) || A.t.error); }
        }).fail(function () { if (window.toastr) { toastr.error(A.t.error); } });
    }
    document.getElementById('alg_add_btn').addEventListener('click', function () { edit.hidden = !edit.hidden; if (!edit.hidden) { input.focus(); } });
    var nb = document.getElementById('alg_none_btn');
    if (nb) { nb.addEventListener('click', function () { send({ status: 'none' }); }); }
    $(edit).on('click', '.alg-pick', function () {
        $(this).toggleClass('is-on');
        var picked = $(edit).find('.alg-pick.is-on').map(function () { return $(this).data('v'); }).get();
        var typed = input.value.split(/[;,]/).map(function (x) { return x.trim(); }).filter(function (x) { return x && $(edit).find('.alg-pick').filter(function () { return $(this).data('v') === x; }).length === 0; });
        input.value = typed.concat(picked).join('; ');
    });
    document.getElementById('alg_save').addEventListener('click', function () {
        if (input.value.trim() === '') { input.focus(); return; }
        send({ status: 'known', add: input.value });
    });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('alg_save').click(); } });
    }
})();
</script>
