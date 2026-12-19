@extends('layouts.app')
@section('title', __('emergency.board'))

@php use App\Utils\ClinicEmergency as Em; @endphp

@section('content')
<section class="content-header" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;justify-content:space-between">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black" style="margin:0"><i class="fas fa-ambulance" aria-hidden="true" style="color:#b42318"></i> @lang('emergency.board')</h1>
    @if(auth()->user()->can('emergency.register'))
        <a href="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'create']) }}" class="tw-dw-btn tw-border-none tw-text-white tw-font-bold" style="background:#b42318;min-height:44px">
            <i class="fas fa-plus" aria-hidden="true"></i> @lang('emergency.new')
        </a>
    @endif
</section>

<section class="content">
    @component('components.widget', ['class' => 'box-solid'])
        @if($visits->isEmpty())
            <p class="text-muted text-center" style="padding:24px 0">@lang('emergency.none_today')</p>
        @else
            <div class="table-responsive">
                <table class="table em-board">
                    <thead><tr>
                        <th>@lang('emergency.col_time')</th><th>@lang('emergency.col_triage')</th><th>@lang('emergency.col_patient')</th>
                        <th>@lang('emergency.col_complaint')</th><th>@lang('emergency.col_doctor')</th><th>@lang('emergency.col_status')</th><th></th>
                    </tr></thead>
                    <tbody>
                        @foreach($visits as $v)
                            @php
                                $l = (int) ($v->triage_level ?: 4);
                                $pd = optional($v->patient)->patientDetails;
                                $st = $v->status === 'admitted' ? 'admitted' : ($v->status !== 'open' ? 'closed' : ($v->queue_status ?: 'waiting'));
                                $st = in_array($st, ['waiting', 'with_doctor', 'seen', 'admitted', 'closed'], true) ? $st : 'closed';
                                $min = $v->checked_in_at ? $v->checked_in_at->diffInMinutes(now()) : null;
                            @endphp
                            <tr style="border-left:6px solid {{ Em::COLOURS[$l] }};{{ $st === 'waiting' ? 'background:' . Em::BG[$l] : '' }}" data-visit="{{ $v->id }}">
                                <td>{{ optional($v->checked_in_at)->format($v->checked_in_at && ! $v->checked_in_at->isToday() ? 'd/m H:i' : 'H:i') }}@if($st === 'waiting' && $min !== null)<br><small>{{ __('emergency.waiting_since', ['min' => $min]) }}</small>@endif</td>
                                <td>
                                    <span class="label" style="background:{{ Em::COLOURS[$l] }}">{{ Em::label($l) }}</span>
                                    @if(in_array($st, ['waiting', 'with_doctor'], true))
                                        <form method="POST" action="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'retriage'], [$v->id]) }}" class="em-retriage">
                                            @csrf
                                            <label class="sr-only" for="rt_{{ $v->id }}">@lang('emergency.retriage')</label>
                                            <select name="triage_level" id="rt_{{ $v->id }}" onchange="this.form.submit()" aria-label="@lang('emergency.retriage')">
                                                @foreach(Em::LEVELS as $o)<option value="{{ $o }}" @if($o === $l) selected @endif>{{ Em::label($o) }}</option>@endforeach
                                            </select>
                                        </form>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ action([\App\Http\Controllers\VisitController::class, 'show'], [$v->id]) }}" class="tw-text-gray-900"><b>{{ optional($v->patient)->name }}</b></a>
                                    @if(optional($pd)->is_unidentified)<br><span class="label label-warning">@lang('emergency.unidentified')</span>@endif
                                    @if(optional($pd)->file_number)<br><small class="text-muted">{{ $pd->file_number }}</small>@endif
                                </td>
                                @php $vc = \App\Utils\ComaScore::latestForVisit($v->id); @endphp
                                <td>{{ $v->chief_complaint }}@if($v->arrival_mode)<br><small class="text-muted">{{ __('emergency.arrival_' . $v->arrival_mode) }}</small>@endif
                                    @if($vc && \App\Utils\ComaScore::short($vc))<br><span class="em-coma" style="background:{{ \App\Utils\ComaScore::colour($vc) }};color:#fff;border-radius:999px;padding:1px 8px;font-size:12px;font-weight:700" title="{{ \App\Utils\ComaScore::line($vc) }}"><i class="fas fa-brain" aria-hidden="true"></i> {{ __('coma.scale_' . $vc->scale) }} {{ \App\Utils\ComaScore::short($vc) }}</span>@endif</td>
                                <td>{{ optional($v->doctor)->user_full_name ?: __('emergency.any_doctor') }}</td>
                                {{-- PosInnova: the latest vital signs and when to check again (App\Utils\VisitChecks) --}}
                                @php $due = \App\Utils\VisitChecks::due($v); @endphp
                                <td>{{ __('emergency.st_' . $st) }}
                                    @if ($v->status === 'open' && $v->hasVitals())<br><small class="text-muted em-vit">{{ $v->vitals_taken_at->format('H:i') }} · {{ \App\Utils\VisitChecks::shortLine($v) }}</small>@endif
                                    @if ($due)<br><span class="em-due em-due-{{ $due['state'] }}">@if ($due['state'] === 'late')<i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('vchecks.late', ['min' => $due['min']]) }}@elseif ($due['state'] === 'now')<i class="fas fa-bell" aria-hidden="true"></i> {{ __('vchecks.due_now') }}@else<i class="fas fa-clock" aria-hidden="true"></i> {{ __('vchecks.next_at', ['time' => $due['at']->format('H:i')]) }}@endif</span>@endif
                                </td>
                                <td class="em-acts">
                                    @if ($v->status === 'open' && auth()->user()->can('visit.record_vitals'))
                                        <a href="{{ action([\App\Http\Controllers\VisitController::class, 'vitals'], [$v->id]) }}?return=emergency" class="tw-dw-btn tw-dw-btn-sm {{ $due && $due['state'] !== 'later' ? 'em-check-due' : 'tw-dw-btn-outline' }}"><i class="fas fa-heartbeat" aria-hidden="true"></i> @lang('vchecks.btn_check')</a>
                                    @endif
                                    <a href="{{ action([\App\Http\Controllers\VisitController::class, 'show'], [$v->id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">@lang('emergency.open')</a>
                                    <a href="{{ action([\App\Http\Controllers\VisitController::class, 'printChecks'], [$v->id]) }}" target="_blank" rel="noopener" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline em-print" title="@lang('vchecks.paper_btn')" aria-label="@lang('vchecks.paper_btn')"><i class="fas fa-print" aria-hidden="true"></i></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endcomponent
</section>
<style>
    .em-board td { vertical-align: middle !important; }
    .em-retriage { display: inline-block; margin-left: 4px; }
    .em-retriage select { height: 32px; border-radius: 8px; border: 1px solid #d0d5dd; font-weight: 700; }
    .em-due { display: inline-block; margin-top: 3px; border-radius: 999px; padding: 1px 8px; font-size: 12px; font-weight: 700; white-space: nowrap; }
    .em-due-later { background: #eff8ff; color: #175cd3; }
    .em-due-now { background: #fef0c7; color: #93370d; }
    .em-due-late { background: #b42318; color: #fff; }
    .em-acts { white-space: nowrap; }
    .em-acts .tw-dw-btn { min-height: 36px; margin: 2px 0; }
    .em-check-due { background: #b42318; color: #fff; border: 0; }
    .em-vit { display: inline-block; max-width: 230px; white-space: normal; }
    /* a phone: one card per patient, the Check button in reach (nothing to scroll sideways) */
    @media (max-width: 600px) {
        .em-board thead { display: none; }
        .em-board, .em-board tbody { display: block; width: 100%; }
        .em-board tr { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; padding: 10px 8px 10px 10px; border-bottom: 1px solid #eaecf0; }
        .table-responsive > .em-board > tbody > tr > td, .em-board td { display: block; border: 0 !important; padding: 0 !important; white-space: normal !important; }
        .em-board td:nth-child(2) { order: 1; }
        .em-board td:nth-child(3) { order: 2; flex: 1 1 55%; }
        .em-board td:nth-child(1) { order: 3; width: 100%; color: #475467; font-size: 13px; }
        .em-board td:nth-child(4) { order: 4; width: 100%; }
        .em-board td:nth-child(5) { order: 5; font-size: 13px; color: #475467; }
        .em-board td:nth-child(6) { order: 6; width: 100%; }
        .table-responsive > .em-board > tbody > tr > td.em-acts, .em-board td.em-acts { order: 7; width: 100%; display: flex !important; gap: 8px; }
        .em-board td.em-acts .tw-dw-btn { flex: 1 1 0; min-height: 44px !important; height: 44px !important; }
        .em-board td.em-acts .tw-dw-btn.em-print { flex: 0 0 52px; }
        .em-vit { max-width: none; }
    }
</style>
@endsection
