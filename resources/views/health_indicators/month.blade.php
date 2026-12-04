@extends('layouts.app')
@section('title', __('hindicators.close_month'))

@php
    $nm = fn ($o, $k) => $fr ? (($o[$k.'_fr'] ?? '') ?: ($o[$k.'_en'] ?? '')) : ($o[$k.'_en'] ?? '');
    $day = fn ($d) => \Carbon\Carbon::parse($d)->locale(app()->getLocale())->isoFormat('ddd D MMM');
    $today = now()->toDateString();
    $monthName = ucfirst($months[$period] ?? $period);
    $over = $period < now()->format('Y-m');
    $steps = [
        ['key' => 'services', 'label' => __('hindicators.step_services'), 'date' => $days['services']],
        ['key' => 'confirm', 'label' => __('hindicators.step_confirm'), 'date' => $days['confirm']],
        ['key' => 'due', 'label' => __('hindicators.step_due'), 'date' => $days['due']],
    ];
    $allSecs = collect($sum)->flatMap(fn ($d) => $d['sections']);
    $secsTotal = $allSecs->count();
    $secsReady = $allSecs->filter(fn ($s) => $s['done'] || ! $s['to_type'])->count();
    $confirmed = collect($sum)->filter(fn ($d) => $d['confirmed'] && ! $d['confirmed']['changed'])->count();
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('hindicators.close_month') <small class="tw-text-gray-600">{{ $monthName }}</small></h1>
</section>

<section class="content" id="hi_month">
    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px;">
        <form method="GET" class="form-inline" style="margin:0;">
            <select name="period" id="hm_period" class="form-control" onchange="this.form.submit()" aria-label="{{ __('hindicators.month') }}">
                @foreach ($months as $k => $label)
                    <option value="{{ $k }}" {{ $k === $period ? 'selected' : '' }}>{{ ucfirst($label) }}</option>
                @endforeach
            </select>
        </form>
        <a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'index'], ['period' => $period]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline"><i class="fas fa-arrow-left"></i> @lang('hindicators.title')</a>
        @if ($canSetUp)
            <a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'assign']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline"><i class="fas fa-users"></i> @lang('hindicators.who_fills')</a>
        @endif
    </div>

    {{-- the Ministry's timetable for this month --}}
    <div class="hm-steps" role="list" aria-label="{{ __('hindicators.timetable') }}">
        @foreach ($steps as $st)
            @php $past = $today > $st['date']; $now = $today === $st['date']; @endphp
            <div class="hm-step {{ $past ? 'past' : '' }} {{ $now ? 'now' : '' }}" role="listitem">
                <div class="hm-step-date">{{ $day($st['date']) }}</div>
                <div class="hm-step-label">{{ $st['label'] }}</div>
            </div>
        @endforeach
    </div>

    <div class="row" style="margin-top:12px;">
        <div class="col-sm-4"><div class="hm-fig"><b id="hm_ready">{{ $secsReady }} / {{ $secsTotal }}</b><span>@lang('hindicators.hm_sections_ready')</span></div></div>
        <div class="col-sm-4"><div class="hm-fig"><b id="hm_left">{{ collect($sum)->sum('to_type') }}</b><span>@lang('hindicators.hm_lines_left')</span></div></div>
        <div class="col-sm-4"><div class="hm-fig"><b id="hm_confirmed">{{ $confirmed }} / {{ count($sum) }}</b><span>@lang('hindicators.hm_reports_confirmed')</span></div></div>
    </div>

    @foreach ($sum as $code => $d)
        @php
            $ready = collect($d['sections'])->filter(fn ($s) => $s['done'] || ! $s['to_type'])->count();
            $pct = count($d['sections']) ? round($ready * 100 / count($d['sections'])) : 100;
        @endphp
        @component('components.widget', ['class' => 'box-solid'])
            <div class="hm-ds-head">
                <div>
                    <h3 style="margin:0;font-size:17px;">{{ $nm($d, 'name') }}</h3>
                    <div class="hm-bar" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('hindicators.hm_sections_ready') }}"><span style="width:{{ $pct }}%"></span></div>
                    <div class="text-muted" style="font-size:12px;">@lang('hindicators.hm_ds_line', ['ready' => $ready, 'total' => count($d['sections']), 'left' => $d['to_type']])</div>
                </div>
                <div class="hm-ds-state">
                    @if ($d['confirmed'] && ! $d['confirmed']['changed'])
                        <span class="label label-success"><i class="fas fa-check-double"></i> @lang('hindicators.hm_confirmed', ['name' => $userNames[$d['confirmed']['by']] ?? '—', 'date' => \Carbon\Carbon::parse($d['confirmed']['at'])->format('d/m H:i')])</span>
                    @elseif ($d['confirmed'])
                        <span class="label label-warning">@lang('hindicators.hm_changed')</span>
                    @endif
                    <a class="tw-dw-btn tw-dw-btn-sm {{ $over && ! $d['confirmed'] && $ready === count($d['sections']) ? 'tw-dw-btn-primary tw-text-white' : 'tw-dw-btn-outline' }}"
                       href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'index'], ['period' => $period, 'dataset' => $code]) }}">
                        {{ $over && ! $d['confirmed'] && $ready === count($d['sections']) ? __('hindicators.hm_check_confirm') : __('hindicators.hm_open') }}</a>
                </div>
            </div>
            <div class="table-responsive">
            <table class="table table-condensed hm-table" style="margin:8px 0 0;">
                <thead><tr><th>@lang('hindicators.hm_section')</th><th>@lang('hindicators.hm_who')</th><th class="text-center">@lang('hindicators.hm_left')</th><th>@lang('hindicators.hm_state')</th></tr></thead>
                <tbody>
                @foreach ($d['sections'] as $key => $s)
                    @php $late = ! $s['done'] && $s['to_type'] && $today > $days['services']; @endphp
                    <tr class="{{ $late ? 'hm-late' : '' }}">
                        <td><a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'index'], ['period' => $period, 'dataset' => $code]) }}#hi_s_{{ md5($key) }}">{{ $nm($s, 'section') ?: $nm($d, 'name') }}</a>
                            <div class="text-muted" style="font-size:11px;">@lang('hindicators.hm_lines', ['n' => $s['lines'], 'auto' => $s['auto']])</div></td>
                        <td>@if ($s['roles']){{ collect($s['roles'])->map(fn ($id) => $roleNames[$id] ?? '?')->implode(', ') }}@else<span class="text-warning">@lang('hindicators.not_given')</span>@endif</td>
                        <td class="text-center">{{ $s['to_type'] ?: '—' }}
                            @if ($s['to_match'] && $canSetUp)<div style="font-size:11px;"><a href="{{ action([\App\Http\Controllers\HealthIndicatorController::class, 'matching']) }}">@lang('hindicators.hm_match_first', ['n' => $s['to_match']])</a></div>@endif</td>
                        <td>
                            @if ($s['done'])
                                <span class="text-success"><i class="fas fa-check"></i> @lang('hindicators.done_by', ['name' => $userNames[$s['done']['by']] ?? '—', 'date' => \Carbon\Carbon::parse($s['done']['at'])->format('d/m H:i')])</span>
                                @if ($s['to_type'])<div class="text-warning" style="font-size:11px;">@lang('hindicators.hm_left_blank', ['n' => $s['to_type']])</div>@endif
                            @elseif (! $s['to_type'])
                                <span class="text-success"><i class="fas fa-database"></i> @lang('hindicators.hm_all_counted')</span>
                            @elseif ($late)
                                <span class="text-danger"><i class="fas fa-clock"></i> @lang('hindicators.hm_late', ['date' => $day($days['services'])])</span>
                            @else
                                <span class="text-muted">@lang('hindicators.hm_to_do', ['date' => $day($days['services'])])</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endcomponent
    @endforeach
</section>
@endsection

@section('css')
<style>
    .hm-steps { display: flex; gap: 0; border: 1px solid #eaecf0; border-radius: 12px; overflow: hidden; background: #fff; }
    .hm-step { flex: 1; padding: 10px 14px; border-right: 1px solid #eaecf0; }
    .hm-step:last-child { border-right: 0; }
    .hm-step-date { font-weight: 700; font-size: 15px; color: #101828; }
    .hm-step-label { font-size: 12px; color: #475467; }
    .hm-step.past { background: #f9fafb; }
    .hm-step.past .hm-step-date { color: #667085; }
    .hm-step.now { background: #eff8ff; box-shadow: inset 0 -3px 0 #2e90fa; }
    .hm-fig { background: #fff; border: 1px solid #eaecf0; border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
    .hm-fig b { display: block; font-size: 22px; color: #101828; }
    .hm-fig span { font-size: 12px; color: #475467; }
    .hm-ds-head { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; align-items: flex-start; }
    .hm-ds-head > div:first-child { flex: 1; min-width: 220px; }
    .hm-ds-state { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .hm-bar { height: 6px; background: #eaecf0; border-radius: 4px; margin: 8px 0 4px; max-width: 420px; }
    .hm-bar span { display: block; height: 6px; background: #12b76a; border-radius: 4px; }
    .hm-late td { background: #fef3f2; }
    @media (max-width: 600px) { .hm-steps { flex-direction: column; } .hm-step { border-right: 0; border-bottom: 1px solid #eaecf0; } }
</style>
@endsection
