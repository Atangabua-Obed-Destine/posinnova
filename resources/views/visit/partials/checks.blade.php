{{--
    PosInnova hospital: the checks of the vital signs of a visit, newest first (App\Utils\VisitChecks).
    $visit, $checks (all, oldest first), $strike (may cross out own checks here), $title (optional)
--}}
@php
    $VC = \App\Utils\VisitChecks::class;
    $age = $VC::age(optional(optional($visit->patient)->patientDetails)->date_of_birth);
    $live = $checks->whereNull('struck_at')->values();
    $prev = [];
    foreach ($live as $i => $c) { $prev[$c->id] = $i > 0 ? $live[$i - 1] : null; }
    $n = fn ($v) => $v === null ? null : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    $me = auth()->user();
    $admin = $me && $me->hasRole('Admin#' . $visit->business_id);
    $due = $VC::due($visit);
    $arrow = function ($c, $p, $f) {
        if (! $p || $c->{$f} === null || $p->{$f} === null || (float) $c->{$f} === (float) $p->{$f}) { return ''; }
        return (float) $c->{$f} > (float) $p->{$f} ? '<span class="vc-arr" title="' . e(__('vchecks.up')) . '">▲</span>' : '<span class="vc-arr" title="' . e(__('vchecks.down')) . '">▼</span>';
    };
@endphp
<div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 tw-mb-4 vc-box" id="{{ $id ?? 'visit_checks' }}">
    <div class="vc-head">
        <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold"><i class="fas fa-heartbeat" aria-hidden="true"></i> {{ $title ?? __('vchecks.checks') }}
            <a href="{{ action([\App\Http\Controllers\VisitController::class, 'printChecks'], [$visit->id]) }}" target="_blank" rel="noopener" class="vc-print" style="margin-left:8px;text-transform:none;font-weight:600"><i class="fas fa-print" aria-hidden="true"></i> {{ __('vchecks.paper_btn') }}</a></div>
        @if ($due)
            <span class="vc-due vc-due-{{ $due['state'] }}">
                @if ($due['state'] === 'late') <i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('vchecks.late', ['min' => $due['min']]) }}
                @elseif ($due['state'] === 'now') <i class="fas fa-bell" aria-hidden="true"></i> {{ __('vchecks.due_now') }}
                @else <i class="fas fa-clock" aria-hidden="true"></i> {{ __('vchecks.next_at', ['time' => $due['at']->format('H:i')]) }}@endif
                · {{ __('vchecks.every_set', ['every' => $VC::everyLabel($due['every'])]) }}
            </span>
        @endif
    </div>
    <div class="table-responsive" style="margin:8px 0 0;">
        <table class="table table-condensed vc-table">
            <thead><tr>
                <th>@lang('vchecks.col_time')</th><th>@lang('vchecks.col_bp')</th><th>@lang('vchecks.col_pulse')</th><th>SpO₂</th>
                <th>@lang('vchecks.col_rr')</th><th>@lang('vchecks.col_temp')</th><th>@lang('vchecks.col_coma')</th><th>@lang('vchecks.col_by')</th>
            </tr></thead>
            <tbody>
                @foreach ($checks->reverse() as $c)
                    @php
                        $bad = $c->struck_at ? [] : $VC::signs($c, $age);
                        $p = $prev[$c->id] ?? null;
                        $mine = ! $c->struck_at && ! empty($strike) && $visit->status === 'open' && ((int) $c->recorded_by === (int) optional($me)->id || $admin);
                        // what made the doctor be called (a danger sign that is new, a fall)
                        $wor = $c->struck_at ? [] : $VC::worries($c, $p, $age);
                        $L = fn ($k) => ' data-l="' . e(__('vchecks.col_' . $k)) . '"';
                    @endphp
                    <tr class="{{ $c->struck_at ? 'vc-struck' : '' }}" data-check="{{ $c->id }}">
                        <td class="vc-time"><b>{{ $c->observed_at->format($c->observed_at->isToday() ? 'H:i' : 'd/m H:i') }}</b></td>
                        <td class="{{ isset($bad['bp']) ? 'vc-bad' : '' }} {{ $c->bp_systolic ? '' : 'vc-empty' }}"{!! $L('bp') !!}>{!! $c->bp_systolic ? e($c->bp_systolic . '/' . $c->bp_diastolic) . $arrow($c, $p, 'bp_systolic') : '–' !!}</td>
                        <td class="{{ isset($bad['pulse']) ? 'vc-bad' : '' }} {{ $c->pulse ? '' : 'vc-empty' }}"{!! $L('pulse') !!}>{!! $c->pulse ? e($c->pulse) . $arrow($c, $p, 'pulse') : '–' !!}</td>
                        <td class="{{ isset($bad['spo2']) ? 'vc-bad' : '' }} {{ $c->spo2 ? '' : 'vc-empty' }}" data-l="SpO₂">{!! $c->spo2 ? e($c->spo2) . '%' . $arrow($c, $p, 'spo2') : '–' !!}</td>
                        <td class="{{ isset($bad['rr']) ? 'vc-bad' : '' }} {{ $c->resp_rate ? '' : 'vc-empty' }}"{!! $L('rr') !!}>{!! $c->resp_rate ? e($c->resp_rate) . $arrow($c, $p, 'resp_rate') : '–' !!}</td>
                        <td class="{{ isset($bad['temp']) ? 'vc-bad' : '' }} {{ $c->temperature !== null ? '' : 'vc-empty' }}"{!! $L('temp') !!}>{!! $c->temperature !== null ? e($n($c->temperature)) . $arrow($c, $p, 'temperature') : '–' !!}</td>
                        @php $cs = $c->coma ? \App\Utils\ComaScore::short($c->coma) : ''; @endphp
                        <td class="{{ $cs ? '' : 'vc-empty' }}"{!! $L('coma') !!}>@if ($cs)<span style="color:{{ \App\Utils\ComaScore::colour($c->coma) }};font-weight:700" title="{{ \App\Utils\ComaScore::line($c->coma) }}">{{ $cs }}</span>@else – @endif</td>
                        <td class="vc-by"{!! $L('by') !!}>{{ trim(optional($c->recordedBy)->user_full_name) ?: '–' }}</td>
                    </tr>
                    @if ($c->note || $c->weight || $c->struck_at || $mine || $wor)
                        <tr class="vc-sub {{ $c->struck_at ? 'vc-struck-note' : '' }}">
                            <td colspan="8">
                                @if ($wor)<div class="vc-worry"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ implode(' · ', $wor) }}</div>@endif
                                @if ($c->weight || $c->height)<span class="text-muted">{{ implode(' · ', array_filter([$c->weight ? $n($c->weight) . ' kg' : null, $c->height ? $n($c->height) . ' cm' : null])) }}</span>@endif
                                @if ($c->note)<em>{{ $c->note }}</em>@endif
                                @if ($c->struck_at)
                                    <div class="vc-why"><i class="fas fa-ban" aria-hidden="true"></i> {{ __('vchecks.struck', ['name' => trim(optional($c->struckBy)->user_full_name), 'time' => $c->struck_at->format('H:i'), 'reason' => $c->struck_reason]) }}</div>
                                @endif
                                @if ($mine)
                                    <details class="vc-strike">
                                        <summary>{{ __('vchecks.strike') }}</summary>
                                        <form method="POST" action="{{ action([\App\Http\Controllers\VisitController::class, 'strikeCheck'], [$visit->id, $c->id]) }}">
                                            @csrf
                                            <p>{{ __('vchecks.strike_q') }}</p>
                                            <label for="vc_reason_{{ $c->id }}">{{ __('vchecks.strike_reason') }}</label>
                                            <div class="vc-strike-row">
                                                <input type="text" name="strike_reason" id="vc_reason_{{ $c->id }}" class="form-control" maxlength="191" required minlength="3" placeholder="{{ __('vchecks.strike_ph') }}">
                                                <button type="submit" class="tw-dw-btn tw-dw-btn-sm" style="background:#b42318;color:#fff;border:0;">{{ __('vchecks.strike_go') }}</button>
                                            </div>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@once
<style>
    .vc-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; }
    .vc-due { border-radius: 999px; padding: 3px 10px; font-size: 13px; font-weight: 700; }
    .vc-due-later { background: #eff8ff; color: #175cd3; }
    .vc-due-now { background: #fef0c7; color: #93370d; }
    .vc-due-late { background: #fee4e2; color: #b42318; }
    .vc-table { margin: 0; font-size: 14px; }
    .vc-table th { white-space: nowrap; color: #475467; font-weight: 600; }
    .vc-table td { white-space: nowrap; }
    .vc-table td.vc-bad { color: #b42318; font-weight: 800; background: #fff5f4; }
    .vc-table .vc-arr { font-size: 10px; margin-left: 3px; color: #667085; }
    .vc-table tr.vc-sub td { border-top: 0; padding-top: 0; white-space: normal; font-size: 13px; }
    .vc-table tr.vc-struck td { text-decoration: line-through; color: #98a2b3; }
    .vc-table tr.vc-struck td.vc-bad { background: none; color: #98a2b3; }
    .vc-table .vc-by { color: #667085; font-size: 12px; }
    .vc-why { color: #912018; font-size: 13px; }
    .vc-strike summary { cursor: pointer; color: #b42318; font-weight: 600; display: inline-block; min-height: 32px; line-height: 32px; }
    .vc-strike form { margin: 6px 0; padding: 10px; border-radius: 8px; background: #fef3f2; max-width: 520px; }
    .vc-strike p { margin: 0 0 6px; }
    .vc-strike-row { display: flex; gap: 6px; flex-wrap: wrap; }
    .vc-strike-row .form-control { flex: 1 1 200px; min-height: 40px; }
    .vc-strike-row button { min-height: 40px; }
    .vc-worry { color: #b42318; font-weight: 700; font-size: 13px; }
    /* a phone: one card per check, nothing to scroll sideways */
    @media (max-width: 600px) {
        .vc-box .table-responsive { overflow: visible; border: 0; }
        .vc-table thead { display: none; }
        .vc-table, .vc-table tbody { display: block; width: 100%; }
        .vc-table tr { display: block; }
        .vc-table tr:not(.vc-sub) { display: flex; flex-wrap: wrap; gap: 2px 14px; padding: 8px 0 2px; border-top: 1px solid #eaecf0; }
        .vc-table tr:not(.vc-sub) td { display: block; border: 0 !important; padding: 0 !important; font-size: 15px; }
        .vc-table td.vc-time { width: 100%; }
        .vc-table td.vc-empty { display: none !important; }
        .vc-table td[data-l]::before { content: attr(data-l) " "; color: #667085; font-weight: 400; font-size: 12px; text-decoration: none; }
        .vc-table tr.vc-sub td { display: block; padding: 2px 0 8px !important; white-space: normal !important; }
        .vc-table tr:not(.vc-sub) td { white-space: nowrap !important; }
        .vc-strike form { max-width: none; }
    }
</style>
@endonce
