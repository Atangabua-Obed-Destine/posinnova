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
                @if ($canSetUp)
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

        {{-- the indicators --}}
        <form method="POST" action="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'save']) }}" id="hi_form">
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="dataset" value="{{ $dataset['code'] }}">
            <input type="hidden" name="then" value="" id="hi_then">
            @component('components.widget', ['class' => 'box-solid', 'title' => $nm($dataset, 'name')])
                <div class="table-responsive">
                <table class="table table-condensed" id="hi_table" style="margin-bottom:0;">
                    <thead><tr><th>@lang('hindicators.col_indicator')</th><th style="width:16em;">@lang('hindicators.col_value')</th><th style="width:14em;">@lang('hindicators.col_how')</th></tr></thead>
                    <tbody>
                    @php $section = null; @endphp
                    @foreach ($month['rows'] as $row)
                        @php
                            $ind = $row['indicator'];
                            $res = $row['result'];
                            $code = $ind['code'];
                            $sec = $nm($ind, 'section');
                            $cells = \App\EdutrustPay\Indicators\Catalogue::cells($ind['disaggregation']);
                            $entered = $res['entered'];
                            $enteredBy = $entered && $entered->by_json ? json_decode($entered->by_json, true) : [];
                        @endphp
                        @if ($sec !== $section)
                            @php $section = $sec; @endphp
                            <tr class="active"><td colspan="3"><strong>{{ $sec }}</strong></td></tr>
                        @endif
                        <tr data-code="{{ $code }}" data-mode="{{ $res['mode'] }}">
                            <td>
                                {{ $nm($ind, 'name') }}
                                <div class="text-muted" style="font-size:11px;">{{ $code }}</div>
                            </td>
                            <td>
                                @if ($res['mode'] === 'auto')
                                    <strong class="hi-value" style="font-size:16px;">{{ $fmt($res['value']) }}</strong>
                                    @if ($res['by'])
                                        <a href="#" class="hi-toggle" data-target="#hi_by_{{ md5($code) }}" style="font-size:12px;margin-left:6px;">@lang('hindicators.show_breakdown')</a>
                                    @endif
                                @elseif ($ind['disaggregation'] === 'none')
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
                        @if ($ind['disaggregation'] !== 'none' && ($res['by'] || $res['mode'] === 'manual'))
                            @php
                                $rowsS = $ind['disaggregation'] === 'age' ? [null] : ($ind['disaggregation'] === 'sex' ? [null] : \App\EdutrustPay\Indicators\Catalogue::SEXES);
                                $colsB = $ind['disaggregation'] === 'sex' ? \App\EdutrustPay\Indicators\Catalogue::SEXES : \App\EdutrustPay\Indicators\Catalogue::BANDS;
                            @endphp
                            <tr id="hi_by_{{ md5($code) }}" class="hi-by" style="{{ $res['mode'] === 'manual' && ! $enteredBy ? '' : 'display:none;' }}">
                                <td colspan="3" style="border-top:0;padding-top:0;">
                                    @if ($res['mode'] === 'manual')<div class="text-muted" style="font-size:12px;margin-bottom:4px;">@lang('hindicators.enter_breakdown')</div>@endif
                                    <table class="table table-bordered table-condensed hi-grid" style="width:auto;font-size:12px;margin-bottom:6px;">
                                        <tr><th></th>
                                            @foreach ($colsB as $c)<th class="text-center">{{ $ind['disaggregation'] === 'sex' ? $sexLabel($c) : $bandLabel($c) }}</th>@endforeach
                                        </tr>
                                        @foreach ($rowsS as $s)
                                            <tr><th>{{ $s ? $sexLabel($s) : '' }}</th>
                                                @foreach ($colsB as $c)
                                                    @php $cell = $s ? $s.'.'.$c : $c; @endphp
                                                    <td class="text-center">
                                                        @if ($res['mode'] === 'auto')
                                                            {{ $res['by'][$cell] ?? 0 }}
                                                        @else
                                                            <input type="text" inputmode="numeric" class="form-control input-sm hi-cell" style="width:4.5em;" autocomplete="off"
                                                                   aria-label="{{ $nm($ind, 'name') }} — {{ $s ? $sexLabel($s).', ' : '' }}{{ $ind['disaggregation'] === 'sex' ? $sexLabel($c) : $bandLabel($c) }}"
                                                                   name="e[{{ $code }}][by][{{ $cell }}]" value="{{ $enteredBy[$cell] ?? '' }}">
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </table>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>
                </div>
            @endcomponent

            <div style="margin-bottom:30px;">
                <button type="submit" class="tw-dw-btn tw-dw-btn-outline" id="hi_save">@lang('hindicators.save')</button>
                @if ($period < now()->format('Y-m'))
                    <button type="button" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="hi_confirm"
                            data-q="{{ __('hindicators.confirm_q', ['month' => ucfirst($months[$period] ?? $period)]) }}">
                        <i class="fas fa-check"></i> @lang('hindicators.save_confirm')</button>
                @else
                    <span class="text-muted" style="margin-left:8px;">@lang('hindicators.month_not_over')</span>
                @endif
            </div>
        </form>
    @endif
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $(document).on('click', '.hi-toggle', function (e) {
        e.preventDefault();
        $($(this).data('target')).toggle();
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
    $(document).on('input', '.hi-input', function () {
        if ($.trim(this.value) !== '') { $(this).closest('td').find('.hi-reason').prop('checked', false); }
    });
    $('#hi_confirm').on('click', function () {
        var q = $(this).data('q');
        swal({ text: q, icon: 'info', buttons: true }).then(function (ok) {
            if (ok) { $('#hi_then').val('confirm'); $('#hi_form').trigger('submit'); }
        });
    });
});
</script>
@endsection
