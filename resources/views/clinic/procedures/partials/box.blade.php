{{--
    PosInnova: "Procedures done" - what the doctor did in the room (App\Utils\ClinicProcedures): an endoscopy, a hearing
    test, stitches. Ticked here, billed at the clinic's price, what was found written beside it. Never sent to the lab.
    $pb_consultation: the consultation being continued (or the finished one a procedure is added to), or null.
    $pb_mode: form (inside the consultation form) | add (the page adding a procedure to a consultation, and the short page
    of a visit without a consultation, which shows itself what was asked at the front desk).
    $pb_visit: the visit, when there is one: a procedure asked at the front desk is already on the bill, never ticked twice.
    Sends proc_ids[], proc_new_findings[id], proc_add[] ("sid:fee"), proc_add_findings[sid], proc_findings[id].
--}}
@php
    $pb_mode = $pb_mode ?? 'form';
    $pb_bid = (int) session('user.business_id');
    $pb_on = \App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::canRecord();
    $pb_manage = $pb_on && \App\Utils\ClinicProcedures::canManage();
    $pb_list = $pb_on ? \App\Utils\ClinicProcedures::offered($pb_bid) : collect();
    $pb_done = ($pb_on && ! empty($pb_consultation)) ? \App\Utils\ClinicProcedures::forConsultation($pb_consultation->id)->whereNull('struck_at') : collect();
    $pb_done_ids = $pb_done->pluck('clinic_procedure_id')->filter()->flip()->all();
    $pb_v = $pb_visit ?? ($pb_mode === 'form' ? ($visit ?? null) : null);
    $pb_booked = $pb_on && $pb_v && \App\Utils\VisitFee::ready() ? \App\Utils\ClinicProcedures::bookedOf((int) $pb_v->id) : collect();
    $pb_booked_ids = $pb_booked->pluck('clinic_procedure_id')->filter()->flip()->all();
    // paid at an earlier visit and never done: ticked here, it is not billed again
    $pb_paid = $pb_on && $pb_v ? \App\Utils\ClinicProcedures::paidWaiting($pb_bid, (int) $pb_v->contact_id, (int) $pb_v->id)->pluck('clinic_procedure_id')->flip()->all() : [];
    $pb_old = array_map('intval', (array) old('proc_ids', []));
    $pb_groups = $pb_list->count() > 12
        ? $pb_list->sortBy(fn ($p) => mb_strtolower(($p->specialty ?: 'zzz').' '.\App\Utils\ClinicProcedures::displayName($p)))->groupBy(fn ($p) => $p->specialty ?: '')
        : collect(['' => $pb_list->sortBy(fn ($p) => mb_strtolower(\App\Utils\ClinicProcedures::displayName($p)))]);
    $pb_L = ['none' => __('procedures.find_none'), 'price' => __('procedures.price'), 'findings_ph' => __('procedures.findings_ph'),
        'ask' => __('procedures.ask_manager'), 'add_here' => __('procedures.add_here'), 'remove' => __('procedures.remove'),
        'not_on_list' => __('procedures.not_on_list'), 'already' => __('procedures.already_picked'), 'need_price' => __('procedures.need_price')];
@endphp
@if ($pb_on && ($pb_list->isNotEmpty() || $pb_manage || $pb_done->isNotEmpty() || $pb_booked->isNotEmpty()))
<div class="cf-sec" id="cf_sec_proc" data-step="{{ __('procedures.step') }}">
@component('components.widget', ['class' => 'box-solid', 'title' => $pb_title ?? __('procedures.box_title')])
    @if ($pb_mode === 'form') @include('clinic.procedures.partials.whats_new') @endif
    <p class="cf-hint" id="pb_hint">@lang('procedures.box_hint')</p>

    @if ($pb_mode === 'form' && $pb_booked->isNotEmpty())
        @include('clinic.procedures.partials.booked', ['bk_rows' => $pb_booked, 'bk_default' => null])
    @endif
    @if ($pb_done->isNotEmpty())
        <div class="pb-done" id="pb_done">
            <strong>@lang('procedures.already_done')</strong>
            @foreach ($pb_done as $p)
                <div class="pb-done-row" data-id="{{ $p->id }}">
                    <div><strong>{{ \App\Utils\ClinicProcedures::displayName($p) }}</strong> @if ((float) $p->fee > 0) <small class="text-muted">@format_currency($p->fee)</small> @endif
                        <span class="label label-{{ ['paid' => 'success', 'partial' => 'warning', 'due' => 'danger', 'free' => 'default'][$p->pay] ?? 'default' }}">@lang('procedures.pay_'.$p->pay)</span></div>
                    @if ($pb_mode === 'form')
                        <textarea name="proc_findings[{{ $p->id }}]" class="form-control pi-points" rows="2" maxlength="5000" placeholder="{{ __('procedures.findings_ph') }}">{{ old('proc_findings.'.$p->id, $p->findings) }}</textarea>
                    @elseif ($p->findings)
                        <div class="text-muted" style="white-space:pre-line">{{ $p->findings }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="pb-find">
        <label for="pb_q"><i class="fas fa-search"></i> @lang('procedures.find')</label>
        <div class="pb-find-wrap">
            <input type="search" id="pb_q" class="form-control" autocomplete="off" maxlength="80" placeholder="{{ __('procedures.find_ph') }}">
            <div class="pb-find-res" id="pb_res" role="listbox" hidden></div>
        </div>
    </div>

    @if ($pb_list->isEmpty())
        <p class="alert alert-warning small" id="pb_none" style="padding:6px 10px;margin-top:8px">@lang($pb_manage ? 'procedures.none_manager' : 'procedures.none_doctor')</p>
    @endif
    @foreach ($pb_groups as $grp => $items)
        @if ($grp !== '' && $pb_groups->count() > 1)<h5 class="stp-cat-h">{{ \App\Utils\ClinicProcedures::specialtyLabel($grp) }}</h5>@endif
        <div class="row">
            @foreach ($items as $p)
                <div class="col-sm-6 col-md-4">
                    <div class="checkbox pb-item" data-find="{{ \App\Utils\ClinicProcedures::findText($p) }}">
                        <label>
                            <input type="checkbox" name="proc_ids[]" value="{{ $p->id }}" class="pb-tick" data-pp-fee="{{ (float) $p->fee }}" @checked(! isset($pb_booked_ids[$p->id]) && in_array($p->id, $pb_old, true)) @disabled(isset($pb_booked_ids[$p->id]))>
                            {{ \App\Utils\ClinicProcedures::displayName($p) }} <small class="text-muted">· @if ((float) $p->fee > 0) @format_currency($p->fee) @else @lang('procedures.free') @endif</small>
                            @if (isset($pb_done_ids[$p->id])) <span class="label label-info">@lang('procedures.done_badge')</span> @endif
                            @if (isset($pb_booked_ids[$p->id])) <span class="label label-info">@lang('procedures.v_booked')</span>
                            @elseif (isset($pb_paid[$p->id])) <span class="label label-success">@lang('procedures.paid_to_do')</span> @endif
                        </label>
                        <div class="pb-fwrap" @if (! in_array($p->id, $pb_old, true)) hidden @endif>
                            <textarea name="proc_new_findings[{{ $p->id }}]" class="form-control pb-findings pi-points" rows="2" maxlength="5000"
                                      placeholder="{{ __('procedures.findings_ph') }}">{{ old('proc_new_findings.'.$p->id) }}</textarea>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach

    <div class="pb-picks" id="pb_picks">
        @foreach ((array) old('proc_add', []) as $v)
            @if (preg_match('/^(\d+):(.*)$/', (string) $v, $pm) && ($ps = \Illuminate\Support\Facades\DB::table('shared_procedures')->where('id', (int) $pm[1])->first()))
                <div class="pb-pick" data-sid="{{ $ps->id }}">
                    <strong>{{ \App\Utils\ClinicProcedures::sharedName($ps) }}</strong> <small class="text-muted">@lang('procedures.not_on_list')</small>
                    <input type="hidden" name="proc_add[]" value="{{ $v }}">
                    <label>@lang('procedures.price') <input type="number" class="form-control input-sm pb-pick-fee" min="0" step="any" value="{{ $pm[2] }}" required></label>
                    <button type="button" class="btn btn-link btn-xs pb-pick-del">@lang('procedures.remove')</button>
                    <textarea name="proc_add_findings[{{ $ps->id }}]" class="form-control" rows="2" maxlength="5000" placeholder="{{ __('procedures.findings_ph') }}">{{ old('proc_add_findings.'.$ps->id) }}</textarea>
                </div>
            @endif
        @endforeach
    </div>
    @if ($pb_manage)
        <p class="small" style="margin:8px 0 0"><a href="{{ url('clinic/procedures') }}" target="_blank" rel="noopener" id="pb_setup_link"><i class="fas fa-cog"></i> @lang('procedures.setup_link')</a></p>
    @endif
@endcomponent
</div>

<style>
    /* one line per row, whatever the height of each (a badge, the findings open) */
    #cf_sec_proc .row { display:flex; flex-wrap:wrap; }
    #cf_sec_proc .row::before, #cf_sec_proc .row::after { display:none; }
    #cf_sec_proc .pb-done { background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:8px 12px; margin-bottom:10px; }
    #cf_sec_proc .pb-done-row { border-top:1px dashed #bbf7d0; padding:6px 0; }
    #cf_sec_proc .pb-done-row:first-of-type { border-top:0; }
    #cf_sec_proc .pb-find-wrap { position:relative; max-width:560px; }
    #cf_sec_proc .pb-find-res { position:absolute; left:0; right:0; top:100%; z-index:30; background:#fff; border:1px solid #cbd5e1; border-radius:6px; box-shadow:0 8px 20px rgba(0,0,0,.12); max-height:300px; overflow:auto; }
    #cf_sec_proc .pb-find-res button { display:block; width:100%; text-align:left; border:0; background:#fff; padding:7px 10px; border-bottom:1px solid #f1f5f9; }
    #cf_sec_proc .pb-find-res button:hover, #cf_sec_proc .pb-find-res button:focus { background:#eff6ff; outline:none; }
    #cf_sec_proc .pb-find-res small { color:#64748b; display:block; }
    #cf_sec_proc .pb-find-res .pb-none { padding:8px 10px; color:#64748b; }
    #cf_sec_proc .pb-fwrap { margin:4px 0 0 20px; }
    #cf_sec_proc .pb-fwrap[hidden] { display:none !important; }
    #cf_sec_proc .pb-item.pb-hide { display:none; }
    #cf_sec_proc .pb-pick { border:1px solid #fcd34d; background:#fffbeb; border-radius:6px; padding:8px 10px; margin-top:8px; }
    #cf_sec_proc .pb-pick label { font-weight:normal; margin:0 8px 0 0; display:inline-flex; gap:6px; align-items:center; }
    #cf_sec_proc .pb-pick input[type=number] { width:120px; }
    #cf_sec_proc .pb-pick textarea { margin-top:6px; }
    #cf_sec_proc .checkbox.stp-flash { background:#d1fae5; border-radius:4px; transition:background .3s; }
</style>
<script>
(function () {
    var L = {!! json_encode($pb_L) !!}, manage = {{ $pb_manage ? 'true' : 'false' }};
    var sec = document.getElementById('cf_sec_proc'), q = document.getElementById('pb_q'), res = document.getElementById('pb_res'), picks = document.getElementById('pb_picks');
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var norm = function (s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/œ/g, 'oe').replace(/[^a-z0-9]+/g, ' ').trim(); };
    var items = [].slice.call(sec.querySelectorAll('.pb-item'));
    // a ticked procedure opens its "what you found"
    sec.addEventListener('change', function (e) {
        if (! e.target.classList.contains('pb-tick')) { return; }
        var w = e.target.closest('.pb-item').querySelector('.pb-fwrap'), t = w && w.querySelector('textarea');
        if (w) { w.hidden = ! e.target.checked; if (e.target.checked && t) { t.focus(); } }
    });
    var flash = function (c) {
        var cb = c.querySelector('.pb-tick');
        if (cb && ! cb.checked) { cb.checked = true; cb.dispatchEvent(new Event('change', { bubbles: true })); }
        c.classList.remove('pb-hide');
        c.scrollIntoView({ block: 'center', behavior: 'smooth' });
        c.classList.add('stp-flash');
        setTimeout(function () { c.classList.remove('stp-flash'); }, 1600);
    };
    var syncPick = function (d) {
        d.querySelector('input[type=hidden]').value = d.getAttribute('data-sid') + ':' + d.querySelector('.pb-pick-fee').value.trim();
    };
    var addPick = function (it) {
        if (picks.querySelector('.pb-pick[data-sid="' + it.sid + '"]')) { if (window.toastr) { toastr.info(L.already); } return; }
        var d = document.createElement('div');
        d.className = 'pb-pick'; d.setAttribute('data-sid', it.sid);
        d.innerHTML = '<strong>' + esc(it.name) + '</strong> <small class="text-muted">' + esc(L.not_on_list) + '</small>'
            + '<input type="hidden" name="proc_add[]" value="">'
            + ' <label>' + esc(L.price) + ' <input type="number" class="form-control input-sm pb-pick-fee" min="0" step="any" required></label>'
            + '<button type="button" class="btn btn-link btn-xs pb-pick-del">' + esc(L.remove) + '</button>'
            + '<textarea name="proc_add_findings[' + it.sid + ']" class="form-control" rows="2" maxlength="5000" placeholder="' + esc(L.findings_ph) + '"></textarea>';
        picks.appendChild(d); syncPick(d); d.querySelector('.pb-pick-fee').focus();
    };
    picks.addEventListener('input', function (e) { var d = e.target.closest('.pb-pick'); if (d) { syncPick(d); } });
    picks.addEventListener('click', function (e) { if (e.target.classList.contains('pb-pick-del')) { e.target.closest('.pb-pick').remove(); } });

    var timer = null, shown = [];
    var run = function () {
        var v = q.value.trim(), words = norm(v).split(' ').filter(Boolean);
        // the clinic's own list is filtered in place
        items.forEach(function (c) {
            var hay = ' ' + c.getAttribute('data-find') + ' ';
            c.classList.toggle('pb-hide', words.length > 0 && ! c.querySelector('.pb-tick').checked && ! words.every(function (w) { return hay.indexOf(' ' + w) !== -1; }));
        });
        if (v.length < 2) { res.hidden = true; res.innerHTML = ''; return; }
        var here = items.filter(function (c) { return ! c.classList.contains('pb-hide'); }).slice(0, 6);
        $.getJSON('{{ url('clinic/procedures/search') }}', { q: v }, function (r) {
            if (q.value.trim() !== v) { return; }
            shown = here.map(function (c) { return { local: c, name: c.querySelector('label').textContent.replace(/\s+/g, ' ').trim() }; })
                .concat(((r && r.items) || []).map(function (x) { x.shared = true; return x; }));
            res.innerHTML = shown.length ? shown.map(function (it, i) {
                return '<button type="button" data-i="' + i + '"><strong>' + esc(it.name) + '</strong><small>'
                    + esc(it.local ? '' : (manage ? L.add_here : L.ask) + (it.group ? ' · ' + it.group : '')) + '</small></button>';
            }).join('') : '<div class="pb-none">' + esc(L.none) + '</div>';
            res.hidden = false;
        });
    };
    q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 250); });
    q.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); var b = res.querySelector('button'); if (b && ! res.hidden) { b.click(); } }
        if (e.key === 'Escape') { res.hidden = true; }
    });
    res.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (! b) { return; }
        var it = shown[parseInt(b.getAttribute('data-i'), 10)];
        res.hidden = true;
        if (it.local) { q.value = ''; run(); flash(it.local); return; }
        if (! manage) { if (window.toastr) { toastr.warning(L.ask); } else { alert(L.ask); } return; }
        q.value = ''; run(); addPick(it);
    });
    document.addEventListener('click', function (e) { if (! res.contains(e.target) && e.target !== q) { res.hidden = true; } });
    // a price is needed for one added here
    var form = sec.closest('form');
    if (form) {
        form.addEventListener('submit', function (e) {
            var bad = [].find.call(picks.querySelectorAll('.pb-pick-fee'), function (f) { return ! (parseFloat(f.value) > 0); });
            if (bad) { e.preventDefault(); e.stopImmediatePropagation(); bad.focus(); if (window.toastr) { toastr.error(L.need_price); } }
        }, true);
    }
    // from the lab search: "this is a procedure" opens it here
    window.PbProcedures = {
        open: function (name) {
            sec.scrollIntoView({ block: 'start', behavior: 'smooth' });
            q.value = name; run(); setTimeout(function () { q.focus(); }, 300);
        },
        tick: function (c) { flash(c); }
    };
})();
</script>
@endif
