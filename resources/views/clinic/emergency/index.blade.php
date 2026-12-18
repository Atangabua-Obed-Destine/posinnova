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
                                <td>{{ __('emergency.st_' . $st) }}</td>
                                <td><a href="{{ action([\App\Http\Controllers\VisitController::class, 'show'], [$v->id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">@lang('emergency.open')</a></td>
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
</style>
@endsection
