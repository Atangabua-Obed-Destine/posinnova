@extends('layouts.app')
@section('title', __('procedures.title'))

{{--
    PosInnova: "Procedures we do" (App\Utils\ClinicProcedures). The shared list with this clinic's choices: tick what
    you do and set its price, add your own; lab tests that are really procedures are moved over from here.
--}}
@php
    $money = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $offered = $board['shared']->filter(fn ($s) => $s->row && $s->row->is_active)->count() + $board['own']->where('is_active', 1)->count();
@endphp

@section('content')
<style>
    #pr_page .pr-intro { background:#f0f9ff; border:1px solid #bae6fd; border-radius:8px; padding:10px 14px; margin-bottom:14px; color:#0c4a6e; }
    #pr_page .pr-intro ul { margin:6px 0 0 18px; padding:0; }
    #pr_move { border:2px solid #f59e0b; border-radius:8px; background:#fffbeb; padding:12px 14px; margin-bottom:14px; }
    #pr_move h4 { margin:0 0 6px; color:#92400e; }
    #pr_move .pr-m { border-top:1px solid #fde68a; padding:10px 0; display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
    #pr_move .pr-m:first-of-type { border-top:0; }
    #pr_move .pr-m-name { flex:1 1 260px; min-width:0; }
    #pr_move .pr-m-name small { display:block; color:#78350f; }
    .pr-filters { display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:10px; }
    .pr-filters input[type=search] { flex:1 1 220px; min-width:0; }
    .pr-filters select { flex:0 0 auto; width:auto; }
    #pr_table td, #pr_own td { vertical-align:middle; }
    #pr_table tr.pr-cat td { background:#f1f5f9; font-weight:700; color:#334155; }
    tr.pr-row.is-on td.pr-name strong { color:#065f46; }
    tr.pr-row:not(.is-on) td.pr-name strong { color:#64748b; font-weight:600; }
    tr.pr-row.is-changed { background:#fefce8; }
    td.pr-name small { color:#94a3b8; }
    .pr-fee { width:110px; display:inline-block; }
    .pr-free-lbl { font-weight:normal; font-size:12px; margin:0 0 0 6px; white-space:nowrap; cursor:pointer; }
    .pr-on { width:18px; height:18px; }
    #pr_bar { position:sticky; bottom:0; z-index:20; background:#fff; border-top:2px solid #e2e8f0; padding:10px 14px; display:flex; gap:12px; align-items:center; justify-content:flex-end; box-shadow:0 -4px 12px rgba(0,0,0,.05); }
    #pr_bar .pr-n { margin-right:auto; color:#475569; }
    #pr_own_form { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:8px 0 4px; }
    #pr_own_form input[name=name] { flex:1 1 240px; min-width:0; }
    #pr_own_form input[name=fee] { width:130px; }
    #pr_own_form select { width:auto; }
    @media (max-width: 767px) {
        #pr_table thead { display:none; }
        #pr_table tr.pr-row, #pr_own tr.pr-row { display:grid; grid-template-columns:40px minmax(0, 1fr); border-top:1px solid #e5e7eb; }
        #pr_table tr.pr-row td, #pr_own tr.pr-row td { border:0; padding:4px 6px; }
        #pr_table tr.pr-row td:nth-child(3), #pr_own tr.pr-row td:nth-child(3) { grid-column:2; padding-top:0; }
        #pr_table tr.pr-cat td { display:block; }
        .pr-fee { width:120px; }
    }
</style>

<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('procedures.title') <small>@lang('procedures.sub')</small></h1>
</section>

<section class="content" id="pr_page">
    @if (count($tabs))
        <ul class="nav nav-tabs" style="margin-bottom:12px">
            @foreach ($tabs as $t)
                <li><a href="{{ url('clinic/tests-offered?kind='.$t) }}"><i class="fas {{ $t === 'lab' ? 'fa-flask' : 'fa-x-ray' }}"></i> @lang('shared_tests.tab_'.$t)</a></li>
            @endforeach
            <li class="active"><a href="{{ url('clinic/procedures') }}" id="pr_tab"><i class="fas fa-user-md"></i> @lang('procedures.tab')</a></li>
        </ul>
    @endif

    <div class="pr-intro">
        <strong>@lang('procedures.intro_t')</strong>
        <ul>
            <li>@lang('procedures.intro_1')</li>
            <li>@lang('procedures.intro_2')</li>
            <li>@lang('procedures.intro_3')</li>
        </ul>
        <a href="{{ url('clinic/procedures/done') }}" class="btn btn-default btn-xs" style="margin-top:6px" id="pr_done_link"><i class="fas fa-list"></i> @lang('procedures.done_link')</a>
    </div>

    {{-- lab tests that are really procedures: moved over with everything asked of them --}}
    @if ($candidates->isNotEmpty())
        <div id="pr_move">
            <h4><i class="fas fa-exchange-alt"></i> @lang('procedures.move_t')</h4>
            <p class="small" style="margin:0 0 6px;color:#78350f">@lang('procedures.move_hint')</p>
            @foreach ($candidates as $c)
                <div class="pr-m" data-test="{{ $c->test->id }}">
                    <div class="pr-m-name">
                        <strong>{{ $c->test->name }}</strong> <span class="text-muted">· @format_currency($c->test->fee)</span>
                        <small>{{ $c->shared ? __('procedures.move_is', ['name' => \App\Utils\ClinicProcedures::sharedName($c->shared)]) : __('procedures.move_own') }}</small>
                        <small>{{ trans_choice('procedures.move_asked', $c->lines, ['n' => $c->lines]) }}@if ($c->lines) · @format_currency($c->amount)@endif</small>
                    </div>
                    <form method="POST" action="{{ url('clinic/procedures/move-lab/'.$c->test->id) }}" class="pr-move-form"
                          data-confirm="{{ trans_choice('procedures.move_confirm', $c->lines, ['name' => $c->test->name, 'n' => $c->lines]) }}">
                        @csrf
                        <button type="submit" class="btn btn-warning btn-sm"><i class="fas fa-exchange-alt"></i> @lang('procedures.move_btn')</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    @component('components.widget', ['class' => 'box-solid'])
        <div class="pr-filters">
            <input type="search" class="form-control" id="pr_q" placeholder="{{ __('procedures.find_ph') }}" autocomplete="off">
            <select class="form-control" id="pr_sp">
                <option value="">@lang('procedures.all_specialties')</option>
                @foreach (\App\Utils\ClinicProcedures::SPECIALTIES as $sp)
                    <option value="{{ $sp }}">{{ \App\Utils\ClinicProcedures::specialtyLabel($sp) }}</option>
                @endforeach
            </select>
            <select class="form-control" id="pr_show">
                <option value="">@lang('shared_tests.show_all')</option>
                <option value="on">@lang('procedures.show_on')</option>
                <option value="off">@lang('procedures.show_off')</option>
            </select>
            <span class="text-muted" id="pr_count">@lang('procedures.count', ['n' => $offered, 'total' => $board['shared']->count() + $board['own']->count()])</span>
        </div>

        <form method="POST" action="{{ url('clinic/procedures') }}" id="pr_form">
            @csrf
            <input type="hidden" name="changes" id="pr_changes" value="">
            <div class="table-responsive">
            <table class="table table-condensed" id="pr_table">
                <thead><tr><th style="width:44px">@lang('procedures.we_do_it')</th><th>@lang('procedures.procedure')</th><th>@lang('procedures.price') (FCFA)</th></tr></thead>
                <tbody>
                @php $prev = null; @endphp
                @foreach ($board['shared'] as $s)
                    @if ($s->specialty !== $prev)
                        @php $prev = $s->specialty; @endphp
                        <tr class="pr-cat" data-group="{{ $s->specialty }}"><td colspan="3">{{ \App\Utils\ClinicProcedures::specialtyLabel($s->specialty) }}</td></tr>
                    @endif
                    @php $r = $s->row; $on = $r && $r->is_active; @endphp
                    <tr class="pr-row {{ $on ? 'is-on' : '' }}" data-sid="{{ $s->id }}" data-group="{{ $s->specialty }}"
                        data-find="{{ \App\Utils\SharedTests::norm($s->name_en.' '.$s->name_fr.' '.$s->code.' '.$s->kw.' '.($r->name ?? '')) }}">
                        <td><input type="checkbox" class="pr-on" @checked($on) aria-label="{{ __('procedures.we_do_it') }}"></td>
                        <td class="pr-name"><strong>{{ $r ? \App\Utils\ClinicProcedures::displayName($r) : \App\Utils\ClinicProcedures::sharedName($s) }}</strong>
                            <br><small>{{ \App\Utils\ClinicProcedures::otherName($s) }}</small></td>
                        <td style="white-space:nowrap">
                            <input type="number" class="form-control input-sm pr-fee" min="0" step="any" value="{{ $r && (float) $r->fee > 0 ? $money($r->fee) : '' }}" aria-label="{{ __('procedures.price') }}">
                            <label class="pr-free-lbl"><input type="checkbox" class="pr-free" @checked($on && (float) $r->fee == 0)> @lang('procedures.free')</label>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>

            <h4 style="margin-top:18px">@lang('procedures.own_t')</h4>
            <p class="text-muted small">@lang('procedures.own_hint')</p>
            @if ($board['own']->isNotEmpty())
                <div class="table-responsive">
                <table class="table table-condensed" id="pr_own"><tbody>
                    @foreach ($board['own'] as $r)
                        <tr class="pr-row {{ $r->is_active ? 'is-on' : '' }}" data-id="{{ $r->id }}" data-group="{{ $r->specialty }}" data-find="{{ \App\Utils\SharedTests::norm($r->name.' '.$r->code) }}">
                            <td style="width:44px"><input type="checkbox" class="pr-on" @checked($r->is_active) aria-label="{{ __('procedures.we_do_it') }}"></td>
                            <td class="pr-name"><strong>{{ $r->name }}</strong><br><small>{{ \App\Utils\ClinicProcedures::specialtyLabel($r->specialty) }}</small></td>
                            <td style="white-space:nowrap">
                                <input type="number" class="form-control input-sm pr-fee" min="0" step="any" value="{{ (float) $r->fee > 0 ? $money($r->fee) : '' }}" aria-label="{{ __('procedures.price') }}">
                                <label class="pr-free-lbl"><input type="checkbox" class="pr-free" @checked($r->is_active && (float) $r->fee == 0)> @lang('procedures.free')</label>
                            </td>
                        </tr>
                    @endforeach
                </tbody></table>
                </div>
            @endif

            <div id="pr_bar">
                <span class="pr-n" id="pr_n">@lang('procedures.no_changes')</span>
                <button type="button" class="btn btn-default" id="pr_undo" disabled>@lang('procedures.undo')</button>
                <button type="submit" class="btn btn-primary" id="pr_save" disabled><i class="fas fa-save"></i> @lang('procedures.save')</button>
            </div>
        </form>

        <form method="POST" action="{{ url('clinic/procedures/own') }}" id="pr_own_form">
            @csrf
            <input type="text" name="name" class="form-control" maxlength="191" required placeholder="{{ __('procedures.own_name_ph') }}">
            <select name="specialty" class="form-control">
                <option value="">@lang('procedures.sp_other')</option>
                @foreach (\App\Utils\ClinicProcedures::SPECIALTIES as $sp)
                    <option value="{{ $sp }}">{{ \App\Utils\ClinicProcedures::specialtyLabel($sp) }}</option>
                @endforeach
            </select>
            <input type="number" name="fee" class="form-control" min="0" step="any" placeholder="{{ __('procedures.price') }}">
            <label class="pr-free-lbl"><input type="checkbox" name="free" value="1"> @lang('procedures.free')</label>
            <button type="submit" class="btn btn-default"><i class="fas fa-plus"></i> @lang('procedures.own_add')</button>
        </form>
    @endcomponent
</section>
@endsection

@section('javascript')
@php $prL = ['none' => __('procedures.no_changes'), 'n1' => __('procedures.n_changes_1'), 'n' => __('procedures.n_changes'), 'need_price' => __('procedures.need_price_named'), 'leave' => __('procedures.leave_unsaved')]; @endphp
<script>
(function () {
    var L = {!! json_encode($prL) !!};
    var form = document.getElementById('pr_form');
    var rows = Array.prototype.slice.call(document.querySelectorAll('#pr_form tr.pr-row'));
    var q = function (tr, c) { return tr.querySelector(c); };
    var state = function (tr) { return { on: q(tr, '.pr-on').checked, fee: q(tr, '.pr-fee').value.trim(), free: q(tr, '.pr-free').checked }; };
    rows.forEach(function (tr) { tr._init = state(tr); });
    var same = function (a, b) { return a.on === b.on && a.fee === b.fee && a.free === b.free; };
    var changed = function () { return rows.filter(function (tr) { return ! same(state(tr), tr._init); }); };
    var refresh = function () {
        var ch = changed();
        rows.forEach(function (tr) { tr.classList.toggle('is-changed', ch.indexOf(tr) !== -1); tr.classList.toggle('is-on', q(tr, '.pr-on').checked); });
        document.getElementById('pr_n').textContent = ch.length === 0 ? L.none : (ch.length === 1 ? L.n1 : L.n.replace(':n', ch.length));
        document.getElementById('pr_save').disabled = ch.length === 0;
        document.getElementById('pr_undo').disabled = ch.length === 0;
    };
    form.addEventListener('change', function (e) {
        var t = e.target, tr = t.closest('tr.pr-row');
        if (tr && t.classList.contains('pr-on') && t.checked && ! q(tr, '.pr-fee').value && ! q(tr, '.pr-free').checked) { q(tr, '.pr-fee').focus(); }
        if (tr && t.classList.contains('pr-free') && t.checked) { q(tr, '.pr-fee').value = ''; q(tr, '.pr-on').checked = true; }
        refresh();
    });
    form.addEventListener('input', function (e) {
        var t = e.target, tr = t.closest('tr.pr-row');
        if (tr && t.classList.contains('pr-fee') && t.value.trim() !== '') { q(tr, '.pr-on').checked = true; q(tr, '.pr-free').checked = false; }
        refresh();
    });
    document.getElementById('pr_undo').addEventListener('click', function () {
        rows.forEach(function (tr) { var s = tr._init; q(tr, '.pr-on').checked = s.on; q(tr, '.pr-fee').value = s.fee; q(tr, '.pr-free').checked = s.free; });
        refresh();
    });
    var saving = false;
    form.addEventListener('submit', function (e) {
        var out = [], bad = null;
        changed().forEach(function (tr) {
            var s = state(tr), x = { on: s.on ? 1 : 0, fee: s.fee, free: s.free ? 1 : 0 };
            if (tr.hasAttribute('data-sid')) { x.sid = parseInt(tr.getAttribute('data-sid'), 10); } else { x.id = parseInt(tr.getAttribute('data-id'), 10); }
            if (s.on && ! s.free && ! (parseFloat(s.fee) > 0) && ! bad) { bad = tr; }
            out.push(x);
        });
        if (bad) {
            e.preventDefault(); bad.style.display = ''; q(bad, '.pr-fee').focus();
            var m = L.need_price.replace(':name', q(bad, '.pr-name strong').textContent.trim());
            if (window.toastr) { toastr.error(m); } else { alert(m); }
            return;
        }
        document.getElementById('pr_changes').value = JSON.stringify(out);
        saving = true;
    });
    window.addEventListener('beforeunload', function (e) { if (! saving && changed().length) { e.preventDefault(); e.returnValue = L.leave; return L.leave; } });
    var norm = function (s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/œ/g, 'oe').replace(/[^a-z0-9]+/g, ' ').trim(); };
    var filter = function () {
        var words = norm(document.getElementById('pr_q').value).split(' ').filter(Boolean);
        var sp = document.getElementById('pr_sp').value, show = document.getElementById('pr_show').value, seen = {};
        rows.forEach(function (tr) {
            var hay = ' ' + tr.getAttribute('data-find') + ' ', on = q(tr, '.pr-on').checked;
            var ok = words.every(function (w) { return hay.indexOf(' ' + w) !== -1; }) && (! sp || tr.getAttribute('data-group') === sp) && (! show || (show === 'on') === on);
            tr.style.display = ok ? '' : 'none';
            if (ok) { seen[tr.getAttribute('data-group')] = true; }
        });
        document.querySelectorAll('tr.pr-cat').forEach(function (h) { h.style.display = seen[h.getAttribute('data-group')] ? '' : 'none'; });
    };
    ['pr_q', 'pr_sp', 'pr_show'].forEach(function (id) { document.getElementById(id).addEventListener(id === 'pr_q' ? 'input' : 'change', filter); });
    document.querySelectorAll('.pr-move-form').forEach(function (f) {
        f.addEventListener('submit', function (e) { if (! confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); } else { saving = true; } });
    });
    document.getElementById('pr_own_form').addEventListener('submit', function () { saving = true; });
    refresh();
})();
</script>
@endsection
