@extends('layouts.app')
@section('title', __('hindicators.title'))

@php
    $nm = fn ($o, $k) => $fr ? ($o[$k.'_fr'] ?: $o[$k.'_en']) : $o[$k.'_en'];
    $bandLabel = fn ($b) => __('phealth.band_'.$b);
    $sexLabel = fn ($s) => __('hindicators.sex_'.$s);
    $fmt = fn ($v) => $v === null ? '' : (is_int($v) ? number_format($v, 0, '.', ' ') : $v);
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('hindicators.title')
        <small class="tw-text-gray-600">@lang('hindicators.subtitle')</small>
    </h1>
</section>

<section class="content" id="hi_page">
    <p style="max-width:70em;">@lang('hindicators.intro')</p>

    @if (! $cat)
        @component('components.widget', ['class' => 'box-warning'])
            <h4 style="margin-top:0;" id="hi_no_list">@lang('hindicators.no_list')</h4>
            <p>@lang('hindicators.no_list_help')</p>
            @if ($canSetUp)
                <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'refresh']) }}" style="display:inline;">@csrf
                    <button class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="hi_get_list">@lang('hindicators.get_list')</button>
                </form>
                <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'starter']) }}" style="display:inline;">@csrf
                    <input type="hidden" name="which" value="rma2">
                    <button class="tw-dw-btn tw-dw-btn-outline" id="hi_starter_rma2">@lang('hindicators.load_rma2')</button>
                </form>
                <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'starter']) }}" style="display:inline;">@csrf
                    <button class="tw-dw-btn tw-dw-btn-outline" id="hi_starter">@lang('hindicators.load_starter')</button>
                </form>
            @else
                <p class="text-muted">@lang('hindicators.set_up_note')</p>
            @endif
        @endcomponent
    @else
        {{-- which month, which report --}}
        @component('components.widget', ['class' => 'box-primary'])
            <form method="GET" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'index']) }}" class="form-inline" id="hi_pick">
                <div class="form-group" style="margin-right:12px;">
                    <label for="hi_period">@lang('hindicators.month')</label>
                    <select name="period" id="hi_period" class="form-control" onchange="this.form.submit()">
                        @foreach ($months as $k => $label)
                            <option value="{{ $k }}" {{ $k === $period ? 'selected' : '' }}>{{ ucfirst($label) }}{{ $k === now()->format('Y-m') ? ' …' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin-right:12px;">
                    <label for="hi_dataset">@lang('hindicators.dataset')</label>
                    <select name="dataset" id="hi_dataset" class="form-control" onchange="this.form.submit()">
                        @foreach ($cat['datasets'] as $d)
                            <option value="{{ $d['code'] }}" {{ $d['code'] === $dataset['code'] ? 'selected' : '' }}>
                                {{ $nm($d, 'name') }}{{ isset($statuses[$d['code']]) ? ' ✓' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="btn btn-default">@lang('hindicators.show')</button></noscript>
                @if ($manages)
                    <a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'month'], ['period' => $period]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="hi_month_link" style="margin-left:6px;">
                        <i class="fas fa-flag-checkered"></i> @lang('hindicators.close_month')</a>
                @endif
                @if ($canSetUp)
                    <a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'assign']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="hi_assign_link" style="margin-left:6px;">
                        <i class="fas fa-users"></i> @lang('hindicators.who_fills')</a>
                    <a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'matching']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="hi_matching_link" style="margin-left:6px;">
                        <i class="fas fa-link"></i> @lang('hindicators.matching')</a>
                @endif
            </form>
            <p class="text-muted" style="margin:10px 0 0;font-size:12px;">
                @lang('hindicators.list_from', ['source' => $cat['source'] === 'console' ? __('hindicators.source_console') : __('hindicators.source_file'), 'version' => \Illuminate\Support\Str::limit($cat['catalogue_version'], 24)])
                @if ($canSetUp)
                    · <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'refresh']) }}" style="display:inline;">@csrf
                        <button type="submit" class="btn btn-link btn-xs" style="padding:0;" id="hi_refresh">@lang('hindicators.get_list')</button></form>
                @endif
                @if (! empty($cat['last_fetch_error']))
                    <br><span class="text-warning">@lang('hindicators.last_fetch_error', ['why' => $cat['last_fetch_error']])</span>
                @endif
            </p>
        @endcomponent

        @php $fmtDay = fn ($d) => \Carbon\Carbon::parse($d)->locale(app()->getLocale())->isoFormat('D MMMM'); @endphp
        @if (! $manages)
            <div class="callout callout-info" id="hi_fill_banner" style="margin-bottom:12px;">
                <i class="fas fa-info-circle"></i> @lang('hindicators.fill_banner', ['month' => ucfirst($months[$period] ?? $period), 'date' => $fmtDay($days['services'])])
            </div>
        @endif
        {{-- where the month stands --}}
        @php
            $total = count($month['rows']);
            $done = $total - $month['missing'];
            $conf = $month['confirmation'];
        @endphp
        <div class="row" id="hi_status">
            <div class="col-sm-4">
                <div class="info-box" style="min-height:70px;">
                    <span class="info-box-icon {{ $month['complete'] ? 'bg-green' : 'bg-yellow' }}" style="height:70px;line-height:70px;"><i class="fas fa-list-check"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">@lang('hindicators.filled', ['done' => $done, 'total' => $total])</span>
                        <span class="info-box-number" id="hi_missing">{{ $month['complete'] ? __('hindicators.all_filled') : __('hindicators.missing_n', ['n' => $month['missing']]) }}</span>
                    </div>
                </div>
            </div>
            <div class="col-sm-8">
                <div class="info-box" style="min-height:70px;">
                    <span class="info-box-icon {{ $conf && ! $month['changed'] && ! $staleList ? 'bg-green' : 'bg-gray' }}" style="height:70px;line-height:70px;"><i class="fas fa-check-double"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">{{ ucfirst($months[$period] ?? $period) }}</span>
                        <span class="info-box-number" id="hi_confirm_state" style="font-size:15px;">
                            @if ($conf)
                                @lang('hindicators.confirmed_on', ['date' => \Carbon\Carbon::parse($conf->confirmed_at)->format('d/m/Y H:i'), 'who' => $confirmedBy ?: '—'])
                                @if (! empty($checkedDespite))
                                    <span class="help-block" id="hi_despite" style="margin:2px 0 0;font-size:12.5px;font-weight:normal;">
                                        <i class="fas fa-exclamation-triangle text-warning"></i>
                                        {{ trans_choice('hindicators.confirmed_despite', count($checkedDespite['warnings']), ['n' => count($checkedDespite['warnings'])]) }}@if($checkedDespite['reason']) — “{{ $checkedDespite['reason'] }}”@endif
                                    </span>
                                @endif
                            @else
                                @lang('hindicators.not_confirmed')
                            @endif
                        </span>
                    </div>
                </div>
            </div>
        </div>
        @if ($conf && $month['changed'])
            <div class="callout callout-warning" id="hi_changed"><i class="fas fa-exclamation-triangle"></i> @lang('hindicators.changed_since')</div>
        @elseif ($staleList)
            <div class="callout callout-warning" id="hi_stale"><i class="fas fa-exclamation-triangle"></i> @lang('hindicators.stale_list')</div>
        @endif

        {{-- the indicators, by section: a long report (the RMA has hundreds of lines) is read section by section --}}
        @php
            $bySec = [];
            foreach ($month['rows'] as $row) {
                $bySec[$nm($row['indicator'], 'section')][] = $row;
            }
            $nAuto = count(array_filter($month['rows'], fn ($r) => $r['result']['mode'] === 'auto'));
            $nTodo = count(array_filter($month['rows'], fn ($r) => $r['result']['mode'] === 'manual' && $r['result']['value'] === null));
            $folded = count($month['rows']) > 60;
            $optLabel = function ($ind, $code) use ($nm) {
                foreach ($ind['options'] ?? [] as $o) {
                    if ($o['code'] === $code) {
                        return $nm($o, 'name');
                    }
                }

                return $code;
            };
        @endphp
        <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'save']) }}" id="hi_form">
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="dataset" value="{{ $dataset['code'] }}">
            <input type="hidden" name="then" value="" id="hi_then">
            @component('components.widget', ['class' => 'box-solid', 'title' => $nm($dataset, 'name')])
                <div class="hi-tools" id="hi_tools">
                    <div class="btn-group" role="group" aria-label="{{ __('hindicators.show_lines') }}">
                        <button type="button" class="btn btn-default btn-sm hi-filter active" data-f="all" aria-pressed="true">@lang('hindicators.f_all', ['n' => count($month['rows'])])</button>
                        <button type="button" class="btn btn-default btn-sm hi-filter" data-f="todo" aria-pressed="false" id="hi_f_todo">@lang('hindicators.f_todo', ['n' => $nTodo])</button>
                        <button type="button" class="btn btn-default btn-sm hi-filter" data-f="auto" aria-pressed="false">@lang('hindicators.f_auto', ['n' => $nAuto])</button>
                    </div>
                    <input type="search" class="form-control input-sm" id="hi_search" placeholder="{{ __('hindicators.find_line') }}" aria-label="{{ __('hindicators.find_line') }}">
                    <button type="button" class="btn btn-link btn-sm" id="hi_open_all">@lang('hindicators.open_all')</button>
                    <button type="button" class="btn btn-link btn-sm" id="hi_close_all">@lang('hindicators.close_all')</button>
                </div>
                <div class="table-responsive">
                <table class="table table-condensed" id="hi_table" style="margin-bottom:0;">
                    <thead><tr><th>@lang('hindicators.col_indicator')</th><th style="width:16em;">@lang('hindicators.col_value')</th><th style="width:14em;">@lang('hindicators.col_how')</th></tr></thead>
                    @foreach ($bySec as $sec => $secRows)
                        @php
                            $si = $loop->index;
                            $secDone = count(array_filter($secRows, fn ($r) => $r['result']['value'] !== null || ($r['result']['entered']->reason ?? null)));
                            $secOpen = ! $folded;
                            $secKey = \App\EdutrustPay\Indicators\Workflow::sectionOf($secRows[0]['indicator']);
                            $secInfo = $sectionInfo[$secKey] ?? null;
                            $secMark = md5($secKey);
                        @endphp
                        <tbody class="hi-sec" data-sec="{{ $si }}" id="hi_s_{{ $secMark }}">
                        <tr class="active hi-sec-head" data-sec="{{ $si }}" tabindex="0" role="button" aria-expanded="{{ $secOpen ? 'true' : 'false' }}" aria-controls="hi_sec_{{ $si }}">
                            <td colspan="3">
                                <i class="fas {{ $secOpen ? 'fa-chevron-down' : 'fa-chevron-right' }} hi-chev" aria-hidden="true"></i>
                                <strong>{{ $sec ?: $nm($dataset, 'name') }}</strong>
                                <span class="hi-sec-count {{ $secDone === count($secRows) ? 'text-success' : 'text-muted' }}">@lang('hindicators.sec_done', ['done' => $secDone, 'total' => count($secRows)])</span>
                                <span class="hi-sec-act">
                                    @if ($manages && $secInfo)
                                        <span class="hi-sec-who">{{ $secInfo['roles'] ? __('hindicators.filled_by', ['roles' => collect($secInfo['roles'])->map(fn ($id) => $roleNames[$id] ?? '?')->implode(', ')]) : __('hindicators.not_given') }}</span>
                                    @endif
                                    @if ($secInfo && $secInfo['done'])
                                        <span class="label label-success hi-done-chip"><i class="fas fa-check"></i> @lang('hindicators.done_by', ['name' => $userNames[$secInfo['done']['by']] ?? '—', 'date' => \Carbon\Carbon::parse($secInfo['done']['at'])->format('d/m H:i')])</span>
                                        <button type="submit" name="then" value="undo:{{ $secMark }}" class="btn btn-link btn-xs hi-undo">@lang('hindicators.open_again')</button>
                                    @elseif (! $conf)
                                        <button type="submit" name="then" value="done:{{ $secMark }}" class="btn btn-default btn-xs hi-mark-done"><i class="fas fa-check"></i> @lang('hindicators.mark_done')</button>
                                    @endif
                                </span>
                            </td>
                        </tr>
                        </tbody>
                        <tbody id="hi_sec_{{ $si }}" class="hi-sec-body" data-sec="{{ $si }}" style="{{ $secOpen ? '' : 'display:none;' }}">
                        @foreach ($secRows as $row)
                            @php
                                $ind = $row['indicator'];
                                $res = $row['result'];
                                $code = $ind['code'];
                                $split = \App\EdutrustPay\Indicators\Breakdown::of($ind) !== null;
                                $entered = $res['entered'];
                                $enteredBy = $entered && $entered->by_json ? json_decode($entered->by_json, true) : [];
                                $todo = $res['mode'] === 'manual' && $res['value'] === null;
                            @endphp
                            <tr data-code="{{ $code }}" data-mode="{{ $res['mode'] }}" class="hi-line {{ $todo ? 'hi-todo' : '' }}" data-find="{{ mb_strtolower($nm($ind, 'name').' '.$code) }}">
                                <td>
                                    {{ $nm($ind, 'name') }}
                                    <div class="text-muted" style="font-size:11px;">{{ $code }}
                                        @if (($ind['frequency'] ?? 'monthly') === 'quarterly')<span class="label label-info" style="font-size:10px;margin-left:4px;">@lang('hindicators.quarterly')</span>@endif
                                    </div>
                                </td>
                                <td>
                                    @if ($res['mode'] === 'auto')
                                        <strong class="hi-value" style="font-size:16px;">{{ $fmt($res['value']) }}</strong>
                                        @if ($res['by'])
                                            <a href="#" class="hi-toggle" data-target="#hi_by_{{ md5($code) }}" style="font-size:12px;margin-left:6px;">@lang('hindicators.show_breakdown')</a>
                                        @endif
                                    @elseif ($ind['value_type'] === 'option')
                                        <select class="form-control input-sm hi-input" name="e[{{ $code }}][value]" aria-label="{{ $nm($ind, 'name') }}" style="max-width:13em;">
                                            <option value="">—</option>
                                            @foreach ($ind['options'] as $o)
                                                <option value="{{ $o['code'] }}" {{ $entered && $entered->value === $o['code'] ? 'selected' : '' }}>{{ $nm($o, 'name') }}</option>
                                            @endforeach
                                        </select>
                                    @elseif (! $split)
                                        <input type="text" inputmode="decimal" class="form-control input-sm hi-input" name="e[{{ $code }}][value]" aria-label="{{ $nm($ind, 'name') }}" style="max-width:9em;display:inline-block;"
                                               value="{{ $entered && $entered->value !== null ? $entered->value : '' }}" autocomplete="off">
                                    @else
                                        <strong class="hi-value hi-sum" style="font-size:16px;">{{ $fmt($res['value']) }}</strong>
                                        <a href="#" class="hi-toggle" data-target="#hi_by_{{ md5($code) }}" style="font-size:12px;margin-left:6px;">@lang('hindicators.show_breakdown')</a>
                                    @endif
                                    @if ($res['mode'] === 'manual')
                                        <div style="font-size:12px;margin-top:4px;">
                                            <label style="font-weight:normal;margin:0;">
                                                <input type="checkbox" name="e[{{ $code }}][reason]" value="not_recorded" class="hi-reason" {{ $entered && $entered->reason === 'not_recorded' ? 'checked' : '' }}>
                                                @lang('hindicators.not_recorded')
                                            </label>
                                            <label style="font-weight:normal;margin:0 0 0 8px;">
                                                <input type="checkbox" name="e[{{ $code }}][reason]" value="not_applicable" class="hi-reason" {{ $entered && $entered->reason === 'not_applicable' ? 'checked' : '' }}>
                                                @lang('hindicators.not_applicable')
                                            </label>
                                        </div>
                                    @endif
                                </td>
                                <td style="font-size:12px;">
                                    @if ($res['mode'] === 'auto')
                                        <span class="label label-success"><i class="fas fa-database"></i> @lang('hindicators.auto')</span>
                                    @else
                                        <span class="label label-default"><i class="fas fa-keyboard"></i> @lang('hindicators.manual')</span>
                                        <div class="text-muted" style="margin-top:3px;">@lang('hindicators.hint_'.$res['hint'])</div>
                                    @endif
                                </td>
                            </tr>
                            @if ($split && ($res['by'] || $res['mode'] === 'manual'))
                                @php $grid = \App\EdutrustPay\Indicators\Breakdown::grid($ind); @endphp
                                <tr id="hi_by_{{ md5($code) }}" class="hi-by" data-code="{{ $code }}" data-open="{{ $res['mode'] === 'manual' && ! $enteredBy ? 1 : 0 }}" style="{{ $res['mode'] === 'manual' && ! $enteredBy ? '' : 'display:none;' }}">
                                    <td colspan="3" style="border-top:0;padding-top:0;">
                                        @if ($res['mode'] === 'manual')<div class="text-muted" style="font-size:12px;margin-bottom:4px;">@lang('hindicators.enter_breakdown')</div>@endif
                                        <div class="table-responsive">
                                        <table class="table table-bordered table-condensed hi-grid" style="width:auto;font-size:12px;margin-bottom:6px;">
                                            <tr><th></th>@foreach ($grid['cols'] as $c)<th class="text-center" scope="col">{{ $c }}</th>@endforeach</tr>
                                            @foreach ($grid['rows'] as $gr)
                                                <tr><th scope="row" style="white-space:nowrap;">{{ $gr['label'] }}</th>
                                                    @foreach ($gr['cells'] as $ci => $cell)
                                                        <td class="text-center">
                                                            @if ($res['mode'] === 'auto')
                                                                {{ $res['by'][$cell] ?? 0 }}
                                                            @else
                                                                <input type="text" inputmode="numeric" class="form-control input-sm hi-cell" style="width:4.5em;" autocomplete="off"
                                                                       aria-label="{{ $nm($ind, 'name') }} — {{ $gr['label'] ? $gr['label'].', ' : '' }}{{ $grid['cols'][$ci] }}"
                                                                       name="e[{{ $code }}][by][{{ $cell }}]" value="{{ $enteredBy[$cell] ?? '' }}">
                                                            @endif
                                                        </td>
                                                    @endforeach
                                                </tr>
                                            @endforeach
                                        </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                        </tbody>
                    @endforeach
                </table>
                </div>
                <p class="text-muted" id="hi_no_match" style="display:none;margin:10px 0 0;">@lang('hindicators.no_line_match')</p>
            @endcomponent

            <div style="margin-bottom:30px;">
                <button type="submit" class="tw-dw-btn tw-dw-btn-outline" id="hi_save">@lang('hindicators.save')</button>
                @if ($period < now()->format('Y-m'))
                    @php $openSecs = count(array_filter($sectionInfo, fn ($x) => ! $x['done'] && $x['to_type'] > 0)); @endphp
                    @if ($manages)
                    <button type="button" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="hi_confirm"
                            data-q="{{ __('hindicators.confirm_q', ['month' => ucfirst($months[$period] ?? $period)]) }}{{ $openSecs ? ' '.trans_choice('hindicators.confirm_open_secs', $openSecs, ['n' => $openSecs]) : '' }}">
                        <i class="fas fa-check"></i> @lang('hindicators.save_confirm')</button>
                    @endif
                @else
                    <span class="text-muted" style="margin-left:8px;">@lang('hindicators.month_not_over')</span>
                @endif
            </div>
        </form>
    @endif
</section>
@endsection

@section('css')
<style>
    .hi-tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
    .hi-tools #hi_search { width: 16em; max-width: 100%; }
    .hi-sec-head { cursor: pointer; }
    .hi-sec-head:focus { outline: 2px solid #3c8dbc; outline-offset: -2px; }
    .hi-sec-count { margin-left: 8px; font-size: 12px; font-weight: normal; }
    .hi-chev { width: 14px; color: #667085; }
    .hi-sec-act { float: right; display: inline-flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 12px; font-weight: normal; }
    .hi-sec-who { color: #475467; }
    @media (max-width: 767px) { .hi-sec-act { float: none; display: flex; margin-top: 6px; } }
</style>
@endsection

@section('javascript')
<script>
$(function () {
    $(document).on('click', '.hi-toggle', function (e) {
        e.preventDefault();
        var $g = $($(this).data('target')).toggle();
        $g.data('open', $g.is(':visible') ? '1' : '0');
    });
    // one reason at a time; a reason clears the figure
    $(document).on('change', '.hi-reason', function () {
        var $td = $(this).closest('td');
        if (this.checked) {
            $td.find('.hi-reason').not(this).prop('checked', false);
            $td.find('.hi-input').val('');
            var $row = $(this).closest('tr[data-code]');
            $row.next('tr.hi-by').find('.hi-cell').val('');
            $row.find('.hi-sum').text('');
        }
    });
    // typed breakdown: show the total as it is typed
    $(document).on('input', '.hi-cell', function () {
        var $grid = $(this).closest('tr.hi-by'), sum = 0, any = false;
        $grid.find('.hi-cell').each(function () { var v = $.trim(this.value); if (v !== '') { any = true; sum += parseInt(v, 10) || 0; } });
        $grid.prev('tr').find('.hi-sum').text(any ? sum : '');
        if (any) { $grid.prev('tr').find('.hi-reason').prop('checked', false); }
    });
    $(document).on('input change', '.hi-input', function () {
        if ($.trim(this.value) !== '') { $(this).closest('td').find('.hi-reason').prop('checked', false); }
    });
    // sections fold; the filter and the search open what they find
    function setSec(i, open) {
        $('#hi_sec_' + i).toggle(open);
        var $h = $('.hi-sec-head[data-sec="' + i + '"]').attr('aria-expanded', open ? 'true' : 'false');
        $h.find('.hi-chev').toggleClass('fa-chevron-down', open).toggleClass('fa-chevron-right', !open);
    }
    $(document).on('click keydown', '.hi-sec-head', function (e) {
        if ($(e.target).closest('.hi-sec-act').length) { return; }
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') { return; }
        e.preventDefault();
        var i = $(this).data('sec');
        setSec(i, !$('#hi_sec_' + i).is(':visible'));
    });
    $('#hi_open_all').on('click', function () { $('.hi-sec-head').each(function () { setSec($(this).data('sec'), true); }); });
    $('#hi_close_all').on('click', function () { $('.hi-sec-head').each(function () { setSec($(this).data('sec'), false); }); });
    var filter = 'all';
    function applyFilter() {
        var q = $.trim($('#hi_search').val() || '').toLowerCase(), shown = 0;
        $('.hi-sec-body').each(function () {
            var i = $(this).data('sec'), any = 0;
            $(this).find('tr.hi-line').each(function () {
                var $r = $(this), ok = (filter === 'all' || (filter === 'todo' ? $r.hasClass('hi-todo') : $r.data('mode') === 'auto'))
                    && (q === '' || String($r.data('find')).indexOf(q) >= 0);
                $r.toggle(ok);
                // a grid to type in comes back with its line; one opened by hand stays as the person left it
                var $by = $r.next('tr.hi-by');
                if (!ok) { $by.hide(); } else if (String($by.data('open')) === '1') { $by.show(); }
                any += ok ? 1 : 0;
            });
            var $head = $('.hi-sec-head[data-sec="' + i + '"]');
            $head.closest('tbody').toggle(any > 0);
            if (any === 0) { $(this).hide(); }
            else if (filter !== 'all' || q !== '') { setSec(i, true); }
            else { setSec(i, $head.attr('aria-expanded') === 'true'); }
            shown += any;
        });
        $('#hi_no_match').toggle(shown === 0);
    }
    $('.hi-filter').on('click', function () {
        filter = $(this).data('f');
        $('.hi-filter').removeClass('active').attr('aria-pressed', 'false');
        $(this).addClass('active').attr('aria-pressed', 'true');
        applyFilter();
    });
    $('#hi_search').on('input', applyFilter);

    $('#hi_confirm').on('click', function () {
        var q = $(this).data('q');
        swal({ text: q, icon: 'info', buttons: true }).then(function (ok) {
            if (ok) { $('#hi_then').val('confirm'); $('#hi_form').trigger('submit'); }
        });
    });
});
</script>
@endsection
