@extends('layouts.app')
@section('title', __('shared_tests.title'))

{{--
    PosInnova: "Tests and scans we offer" (App\Utils\SharedTests). The shared list with this hospital's choices:
    tick what you do, set its price (and for lab tests the normal range and turnaround), add your own tests;
    tests doctors asked "done here" before they were set up wait at the top for their price.
--}}
@php
    $isLab = $kind === 'lab';
    $money = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $groupOf = fn ($s) => $isLab ? $s->category : $s->modality;
    $offered = $board['shared']->filter(fn ($s) => $s->row && $s->row->is_active)->count() + $board['own']->where('is_active', 1)->count();
    $slips = session('stp_slips', []);
@endphp

@section('content')
<style>
    #stp_page .stp-intro { background:#f0f9ff; border:1px solid #bae6fd; border-radius:8px; padding:10px 14px; margin-bottom:14px; color:#0c4a6e; }
    #stp_page .stp-intro ul { margin:6px 0 0 18px; padding:0; }
    #stp_page .stp-tabs { margin-bottom:12px; }
    #stp_pending { border:2px solid #f59e0b; border-radius:8px; background:#fffbeb; padding:12px 14px; margin-bottom:14px; }
    #stp_pending h4 { margin:0 0 8px; color:#92400e; }
    #stp_pending .stp-p { border-top:1px solid #fde68a; padding:10px 0; display:flex; flex-wrap:wrap; gap:10px; align-items:flex-start; }
    #stp_pending .stp-p:first-of-type { border-top:0; }
    #stp_pending .stp-p-name { flex:1 1 260px; min-width:0; }
    #stp_pending .stp-p-name small { display:block; color:#78350f; }
    #stp_pending form { display:flex; gap:6px; align-items:center; flex-wrap:wrap; margin:0; }
    #stp_pending input[type=number] { width:120px; }
    .stp-filters { display:flex; gap:8px; flex-wrap:wrap; align-items:center; margin-bottom:10px; }
    .stp-filters input[type=search] { flex:1 1 220px; min-width:0; }
    .stp-filters select { flex:0 0 auto; width:auto; }
    #stp_table td, #stp_own td { vertical-align:middle; }
    #stp_table tr.stp-cat td { background:#f1f5f9; font-weight:700; color:#334155; }
    #stp_table tr.stp-cat label { font-weight:normal; font-size:12px; margin:0 0 0 12px; cursor:pointer; }
    tr.stp-row.is-on td.stp-name strong { color:#065f46; }
    tr.stp-row:not(.is-on) td.stp-name strong { color:#64748b; font-weight:600; }
    tr.stp-row.is-changed { background:#fefce8; }
    td.stp-name small { color:#94a3b8; }
    .stp-fee { width:110px; display:inline-block; }
    .stp-hours { width:70px; }
    .stp-free-lbl { font-weight:normal; font-size:12px; margin:0 0 0 6px; white-space:nowrap; cursor:pointer; }
    .stp-on-lbl { font-weight:normal; margin:0; cursor:pointer; display:flex; align-items:center; gap:6px; }
    .stp-on { width:18px; height:18px; }
    #stp_bar { position:sticky; bottom:0; z-index:20; background:#fff; border-top:2px solid #e2e8f0; padding:10px 14px; display:flex; gap:12px; align-items:center; justify-content:flex-end; box-shadow:0 -4px 12px rgba(0,0,0,.05); }
    #stp_bar .stp-n { margin-right:auto; color:#475569; }
    @media (max-width: 767px) {
        #stp_table .stp-hide-sm, #stp_own .stp-hide-sm { display:none; }
        /* on a phone: the tick, then the name with its price under it, no sideways scrolling */
        #stp_table thead { display:none; }
        #stp_table tr.stp-row, #stp_own tr.stp-row { display:grid; grid-template-columns:40px minmax(0, 1fr); border-top:1px solid #e5e7eb; }
        #stp_table tr.stp-row td, #stp_own tr.stp-row td { border:0; padding:4px 6px; }
        #stp_table tr.stp-row td:nth-child(3), #stp_own tr.stp-row td:nth-child(3) { grid-column:2; padding-top:0; }
        #stp_table tr.stp-cat td { display:block; }
        .stp-fee { width:120px; }
        #stp_pending input[type=number] { width:100px; }
    }
</style>

<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('shared_tests.title')
        <small>@lang('shared_tests.sub')</small>
    </h1>
</section>

<section class="content" id="stp_page" data-kind="{{ $kind }}">
    @php($pr_tab = \App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::canManage())
    @if(count($tabs) > 1 || $pr_tab)
        <ul class="nav nav-tabs stp-tabs">
            @foreach($tabs as $t)
                <li class="{{ $t === $kind ? 'active' : '' }}"><a href="{{ url('clinic/tests-offered?kind='.$t) }}" id="stp_tab_{{ $t }}">
                    <i class="fas {{ $t === 'lab' ? 'fa-flask' : 'fa-x-ray' }}"></i> @lang('shared_tests.tab_'.$t)</a></li>
            @endforeach
            {{-- PosInnova: procedures done in the room are set up beside the tests (App\Utils\ClinicProcedures) --}}
            @if($pr_tab)
                <li><a href="{{ url('clinic/procedures') }}" id="stp_tab_procedures"><i class="fas fa-user-md"></i> @lang('procedures.tab')</a></li>
            @endif
        </ul>
    @endif

    <div class="stp-intro">
        <strong>@lang('shared_tests.intro_t')</strong>
        <ul>
            <li>@lang('shared_tests.intro_1')</li>
            <li>@lang('shared_tests.intro_2')</li>
            <li>@lang('shared_tests.intro_3')</li>
        </ul>
    </div>

    @if($slips)
        <div class="alert alert-info" id="stp_slips">
            <strong>@lang('shared_tests.slips_made')</strong>
            @foreach($slips as $tid => $no)
                <a href="{{ url('clinic/outside-tests/'.$tid.'/slip') }}" target="_blank" class="btn btn-xs btn-default"><i class="fas fa-print"></i> {{ $no }}</a>
            @endforeach
        </div>
    @endif

    {{-- asked "done here" by a doctor, waiting for the price --}}
    @if($pending->isNotEmpty())
        <div id="stp_pending">
            <h4><i class="fas fa-exclamation-circle"></i> @lang('shared_tests.pending_t')</h4>
            <p class="small" style="margin:0 0 6px;color:#78350f">@lang('shared_tests.pending_hint')</p>
            @foreach($pending as $p)
                <div class="stp-p" data-row="{{ $p->id }}">
                    <div class="stp-p-name">
                        <strong>{{ $p->name }}</strong>
                        <small>@lang('shared_tests.asked_by', ['who' => trim(($p->asked_first ?? '').' '.($p->asked_last ?? '')) ?: '—', 'date' => $p->asked_at ? \Carbon\Carbon::parse($p->asked_at)->format('d/m/Y H:i') : '—'])</small>
                        @if($p->waiting->isNotEmpty())
                            <small>@lang('shared_tests.waiting_for'):
                                @foreach($p->waiting as $w)
                                    <a href="{{ url(($isLab ? 'lab-requests/' : 'imaging-requests/').$w->id) }}" target="_blank">{{ $w->ref_no }}</a> ({{ $w->patient }})@if(! $loop->last), @endif
                                @endforeach
                            </small>
                        @else
                            <small>@lang('shared_tests.waiting_none')</small>
                        @endif
                    </div>
                    <form method="POST" action="{{ url('clinic/tests-offered/'.$kind.'/'.$p->id.'/price') }}" class="stp-price-form">
                        @csrf
                        <input type="number" class="form-control input-sm" name="fee" min="0" step="any" placeholder="{{ __('shared_tests.price') }}" value="{{ (float) $p->fee > 0 ? $money($p->fee) : '' }}">
                        <label class="stp-free-lbl"><input type="checkbox" name="free" value="1"> @lang('shared_tests.free')</label>
                        <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> @lang('shared_tests.set_price')</button>
                    </form>
                    <form method="POST" action="{{ url('clinic/tests-offered/'.$kind.'/'.$p->id.'/not-here') }}" class="stp-nothere-form"
                          data-confirm="{{ __('shared_tests.not_here_confirm', ['name' => $p->name]) }}">
                        @csrf
                        <button type="submit" class="btn btn-default btn-sm"><i class="fas fa-share-square"></i> @lang('shared_tests.not_here')</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif

    @component('components.widget', ['class' => 'box-solid'])
        <div class="stp-filters">
            <input type="search" class="form-control" id="stp_q" placeholder="{{ __('shared_tests.find_ph') }}" autocomplete="off">
            <select class="form-control" id="stp_cat">
                <option value="">@lang($isLab ? 'shared_tests.all_categories' : 'shared_tests.all_modalities')</option>
                @foreach($isLab ? \App\Utils\SharedTests::LAB_CATEGORIES : \App\Utils\SharedTests::MODALITIES as $g)
                    <option value="{{ $g }}">{{ \App\Utils\SharedTests::groupLabel($kind, $g) }}</option>
                @endforeach
            </select>
            <select class="form-control" id="stp_show">
                <option value="">@lang('shared_tests.show_all')</option>
                <option value="on">@lang('shared_tests.show_on')</option>
                <option value="off">@lang('shared_tests.show_off')</option>
            </select>
            <span class="text-muted" id="stp_count">@lang('shared_tests.count', ['n' => $offered, 'total' => $board['shared']->count() + $board['own']->count()])</span>
        </div>

        <form method="POST" action="{{ url('clinic/tests-offered') }}" id="stp_form">
            @csrf
            <input type="hidden" name="kind" value="{{ $kind }}">
            <input type="hidden" name="changes" id="stp_changes" value="">
            <div class="table-responsive">
            <table class="table table-condensed" id="stp_table">
                <thead><tr>
                    <th style="width:44px">@lang('shared_tests.we_do_it')</th>
                    <th>@lang($isLab ? 'shared_tests.test' : 'shared_tests.exam')</th>
                    <th>@lang('shared_tests.price') (FCFA)</th>
                    @if($isLab)
                        <th class="stp-hide-sm">@lang('shared_tests.normal_range')</th>
                        <th class="stp-hide-sm">@lang('shared_tests.turnaround')</th>
                    @endif
                </tr></thead>
                <tbody>
                @php($prev = null)
                @foreach($board['shared'] as $s)
                    @php($g = $groupOf($s))
                    @if($g !== $prev)
                        @php($prev = $g)
                        <tr class="stp-cat" data-group="{{ $g }}">
                            <td colspan="{{ $isLab ? 5 : 3 }}">{{ \App\Utils\SharedTests::groupLabel($kind, $g) }}
                                <label><input type="checkbox" class="stp-cat-all" data-group="{{ $g }}"> @lang('shared_tests.tick_group')</label></td>
                        </tr>
                    @endif
                    @php($r = $s->row)
                    @php($on = $r && $r->is_active)
                    <tr class="stp-row {{ $on ? 'is-on' : '' }}" data-sid="{{ $s->id }}" data-group="{{ $g }}"
                        data-find="{{ \App\Utils\SharedTests::norm($s->name_en.' '.$s->name_fr.' '.$s->code.' '.$s->kw.' '.($r->name ?? '')) }}">
                        <td><label class="stp-on-lbl"><input type="checkbox" class="stp-on" @checked($on) aria-label="{{ __('shared_tests.we_do_it') }}"></label></td>
                        <td class="stp-name"><strong>{{ $r->name ?? \App\Utils\SharedTests::sharedName($s) }}</strong>
                            @if($r && $r->price_pending) <span class="label label-warning">@lang('shared_tests.badge_pending')</span> @endif
                            <br><small>{{ \App\Utils\SharedTests::otherName($s) }} · {{ $s->code }}@if($isLab && $s->unit) · {{ $s->unit }}@endif</small></td>
                        <td style="white-space:nowrap">
                            <input type="number" class="form-control input-sm stp-fee" min="0" step="any" value="{{ $r && ((float) $r->fee > 0) ? $money($r->fee) : '' }}" aria-label="{{ __('shared_tests.price') }}">
                            <label class="stp-free-lbl"><input type="checkbox" class="stp-free" @checked($r && $r->is_active && ! $r->price_pending && (float) $r->fee == 0)> @lang('shared_tests.free')</label>
                        </td>
                        @if($isLab)
                            <td class="stp-hide-sm"><input type="text" class="form-control input-sm stp-range" maxlength="191" value="{{ $r ? $r->normal_range : '' }}" placeholder="{{ $s->normal_range }}"></td>
                            <td class="stp-hide-sm"><input type="number" class="form-control input-sm stp-hours" min="0" max="2000" step="1" value="{{ $r->turnaround_hours ?? '' }}" placeholder="h"></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>

            <h4 style="margin-top:18px">@lang($isLab ? 'shared_tests.own_t_lab' : 'shared_tests.own_t_img')
                <a href="{{ url($isLab ? 'lab-tests' : 'imaging-catalogue') }}" class="btn btn-default btn-xs" id="stp_own_link"><i class="fas fa-plus"></i> @lang('shared_tests.own_add')</a></h4>
            <p class="text-muted small">@lang('shared_tests.own_hint')</p>
            @if($board['own']->isEmpty())
                <p class="text-muted" id="stp_own_none">@lang('shared_tests.own_none')</p>
            @else
                <div class="table-responsive">
                <table class="table table-condensed" id="stp_own">
                    <tbody>
                    @foreach($board['own'] as $r)
                        <tr class="stp-row {{ $r->is_active ? 'is-on' : '' }}" data-id="{{ $r->id }}" data-group="" data-find="{{ \App\Utils\SharedTests::norm($r->name.' '.$r->code) }}">
                            <td style="width:44px"><label class="stp-on-lbl"><input type="checkbox" class="stp-on" @checked($r->is_active) aria-label="{{ __('shared_tests.we_do_it') }}"></label></td>
                            <td class="stp-name"><strong>{{ $r->name }}</strong>
                                @if($r->price_pending) <span class="label label-warning">@lang('shared_tests.badge_pending')</span> @endif
                                <br><small>{{ $isLab ? $r->category : $r->modality }}@if($r->code) · {{ $r->code }}@endif</small></td>
                            <td style="white-space:nowrap">
                                <input type="number" class="form-control input-sm stp-fee" min="0" step="any" value="{{ (float) $r->fee > 0 ? $money($r->fee) : '' }}" aria-label="{{ __('shared_tests.price') }}">
                                <label class="stp-free-lbl"><input type="checkbox" class="stp-free" @checked($r->is_active && ! $r->price_pending && (float) $r->fee == 0)> @lang('shared_tests.free')</label>
                            </td>
                            @if($isLab)
                                <td class="stp-hide-sm"><input type="text" class="form-control input-sm stp-range" maxlength="191" value="{{ $r->normal_range }}"></td>
                                <td class="stp-hide-sm"><input type="number" class="form-control input-sm stp-hours" min="0" max="2000" step="1" value="{{ $r->turnaround_hours }}" placeholder="h"></td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            @endif

            <div id="stp_bar">
                <span class="stp-n" id="stp_n">@lang('shared_tests.no_changes')</span>
                <button type="button" class="btn btn-default" id="stp_undo" disabled>@lang('shared_tests.undo')</button>
                <button type="submit" class="btn btn-primary" id="stp_save" disabled><i class="fas fa-save"></i> @lang('shared_tests.save')</button>
            </div>
        </form>
    @endcomponent
</section>
@endsection

@section('javascript')
@php($stpL = ['none' => __('shared_tests.no_changes'), 'n1' => __('shared_tests.n_changes_1'), 'n' => __('shared_tests.n_changes'),
    'need_price' => __('shared_tests.need_price'), 'leave' => __('shared_tests.leave_unsaved')])
<script>
(function () {
    var L = {!! json_encode($stpL) !!};
    var isLab = {{ $isLab ? 'true' : 'false' }};
    var form = document.getElementById('stp_form');
    var rows = Array.prototype.slice.call(document.querySelectorAll('tr.stp-row'));
    var q = function (tr, c) { return tr.querySelector(c); };
    var state = function (tr) {
        return {
            on: q(tr, '.stp-on').checked, fee: q(tr, '.stp-fee').value.trim(), free: q(tr, '.stp-free').checked,
            range: isLab ? q(tr, '.stp-range').value.trim() : null, hours: isLab ? q(tr, '.stp-hours').value.trim() : null
        };
    };
    rows.forEach(function (tr) { tr._init = state(tr); });
    var same = function (a, b) { return a.on === b.on && a.fee === b.fee && a.free === b.free && a.range === b.range && a.hours === b.hours; };
    var changed = function () { return rows.filter(function (tr) { return ! same(state(tr), tr._init); }); };

    var refresh = function () {
        var ch = changed();
        rows.forEach(function (tr) {
            tr.classList.toggle('is-changed', ch.indexOf(tr) !== -1);
            tr.classList.toggle('is-on', q(tr, '.stp-on').checked);
        });
        document.getElementById('stp_n').textContent = ch.length === 0 ? L.none : (ch.length === 1 ? L.n1 : L.n.replace(':n', ch.length));
        document.getElementById('stp_save').disabled = ch.length === 0;
        document.getElementById('stp_undo').disabled = ch.length === 0;
    };

    document.addEventListener('change', function (e) {
        var t = e.target, tr = t.closest ? t.closest('tr.stp-row') : null;
        if (t.classList.contains('stp-cat-all')) {
            rows.forEach(function (r) {
                if (r.getAttribute('data-group') === t.getAttribute('data-group') && r.style.display !== 'none') { q(r, '.stp-on').checked = t.checked; }
            });
        }
        if (tr && t.classList.contains('stp-on') && t.checked && ! q(tr, '.stp-fee').value && ! q(tr, '.stp-free').checked) {
            q(tr, '.stp-fee').focus();
        }
        if (tr && t.classList.contains('stp-free') && t.checked) { q(tr, '.stp-fee').value = ''; }
        refresh();
    });
    document.addEventListener('input', function (e) {
        var t = e.target, tr = t.closest ? t.closest('tr.stp-row') : null;
        if (! tr) { return; }
        // typing a price means "we do it", at that price
        if (t.classList.contains('stp-fee') && t.value.trim() !== '') {
            q(tr, '.stp-on').checked = true;
            q(tr, '.stp-free').checked = false;
        }
        refresh();
    });

    document.getElementById('stp_undo').addEventListener('click', function () {
        rows.forEach(function (tr) {
            var s = tr._init;
            q(tr, '.stp-on').checked = s.on; q(tr, '.stp-fee').value = s.fee; q(tr, '.stp-free').checked = s.free;
            if (isLab) { q(tr, '.stp-range').value = s.range; q(tr, '.stp-hours').value = s.hours; }
        });
        refresh();
    });

    var saving = false;
    form.addEventListener('submit', function (e) {
        var ch = changed(), out = [], bad = null;
        ch.forEach(function (tr) {
            var s = state(tr), x = { on: s.on ? 1 : 0, fee: s.fee, free: s.free ? 1 : 0 };
            if (tr.hasAttribute('data-sid')) { x.sid = parseInt(tr.getAttribute('data-sid'), 10); } else { x.id = parseInt(tr.getAttribute('data-id'), 10); }
            if (isLab) {
                if (s.range !== tr._init.range) { x.range = s.range; }
                if (s.hours !== tr._init.hours) { x.hours = s.hours; }
            }
            if (s.on && ! s.free && ! (parseFloat(s.fee) > 0) && ! bad) { bad = tr; }
            out.push(x);
        });
        if (bad) {
            e.preventDefault();
            bad.style.display = '';
            q(bad, '.stp-fee').focus();
            if (window.toastr) { toastr.error(L.need_price.replace(':name', q(bad, '.stp-name strong').textContent.trim())); } else { alert(L.need_price.replace(':name', q(bad, '.stp-name strong').textContent.trim())); }
            return;
        }
        document.getElementById('stp_changes').value = JSON.stringify(out);
        saving = true;
    });
    window.addEventListener('beforeunload', function (e) {
        if (! saving && changed().length) { e.preventDefault(); e.returnValue = L.leave; return L.leave; }
    });

    // finding a test: words typed, a category, what we do or not
    var norm = function (s) {
        return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/œ/g, 'oe').replace(/[^a-z0-9]+/g, ' ').trim();
    };
    var filter = function () {
        var words = norm(document.getElementById('stp_q').value).split(' ').filter(Boolean);
        var cat = document.getElementById('stp_cat').value, show = document.getElementById('stp_show').value, seen = {};
        rows.forEach(function (tr) {
            var hay = ' ' + tr.getAttribute('data-find') + ' ', on = q(tr, '.stp-on').checked;
            var ok = words.every(function (w) { return hay.indexOf(' ' + w) !== -1; })
                && (! cat || tr.getAttribute('data-group') === cat || tr.getAttribute('data-group') === '')
                && (! show || (show === 'on') === on);
            if (cat && tr.getAttribute('data-group') === '') { ok = false; }
            tr.style.display = ok ? '' : 'none';
            if (ok) { seen[tr.getAttribute('data-group')] = true; }
        });
        document.querySelectorAll('tr.stp-cat').forEach(function (h) { h.style.display = seen[h.getAttribute('data-group')] ? '' : 'none'; });
    };
    ['stp_q', 'stp_cat', 'stp_show'].forEach(function (id) {
        document.getElementById(id).addEventListener(id === 'stp_q' ? 'input' : 'change', filter);
    });

    document.querySelectorAll('.stp-nothere-form').forEach(function (f) {
        f.addEventListener('submit', function (e) { if (! confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); } });
    });
    document.querySelectorAll('.stp-price-form').forEach(function (f) {
        f.addEventListener('submit', function () { saving = true; });
    });
    refresh();
})();
</script>
@endsection
