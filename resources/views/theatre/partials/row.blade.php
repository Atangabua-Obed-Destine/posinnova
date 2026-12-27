{{-- one operation of the programme: $b, $dated --}}
@php
    $S = \App\Utils\TheatreSafety::class;
    $c = $b->checks->keyBy('step');
    $warn = $S::warnings($b);
    $pd = optional($b->patient)->patientDetails;
    $cls = ['in_progress' => 'run', 'completed' => 'ok', 'cancelled' => 'off'][$b->status] ?? ($b->urgency === 'emergency' ? 'emergency' : '');
    $late = $b->status === 'scheduled' && empty($dated) && $b->scheduled_at->lt(now()->subMinutes(30));
@endphp
<a class="th-row {{ $cls }}" href="{{ url('theatre/' . $b->id) }}">
    <div class="h {{ $late ? 'mc-red' : '' }}">{{ $b->scheduled_at->format('H:i') }}@if (! empty($dated) || ! $b->scheduled_at->isSameDay($day))<small style="display:block;font-size:13px;font-weight:600">{{ $b->scheduled_at->format('d/m') }}</small>@endif</div>
    <div class="m">
        <div class="th-op">{{ $b->procedure_name }} @if ($b->side && $b->side !== 'none')<span class="th-tag side">{{ mb_strtoupper(__('theatre.side_' . $b->side)) }}</span>@endif @if ($b->urgency !== 'planned')<span class="th-tag {{ $b->urgency }}">{{ __('theatre.urg_' . $b->urgency) }}</span>@endif</div>
        <div><b>{{ optional($b->patient)->name }}</b> <span class="mc-mute">{{ collect([optional($pd)->file_number, optional($pd)->sex, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null])->filter()->implode(' · ') }}</span></div>
        <div class="mc-mute">{{ collect([$b->room, $b->admission ? optional($b->admission->ward)->name . ($b->admission->bed ? ', ' . __('theatre.bed', ['bed' => $b->admission->bed->bed_number]) : '') : null, $b->surgeon ? trim($b->surgeon->user_full_name) : null, $b->anaesthetist ? trim($b->anaesthetist->user_full_name) : null])->filter()->implode(' · ') }}</div>
        @foreach (\App\Utils\TheatreCosts::badges($b) as [$cw, $cc])<span class="{{ $cc }}" style="font-weight:600;margin-right:10px;white-space:nowrap">{{ $cw }}</span>@endforeach
        @if ($an_b = \App\Utils\SurgeryPlan::badge($b))<span class="{{ $an_b[1] }}" style="font-weight:600;margin-right:10px">{{ $an_b[0] }}</span>@endif
        @if ($warn && $b->status !== 'completed')<div class="mc-red" style="font-weight:600"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ implode(' · ', $warn) }}</div>@endif
    </div>
    <div class="x">
        @if ($b->status === 'cancelled')<span class="th-tag">@lang('lang_v1.theatre_status_cancelled')</span><div class="mc-mute">{{ $b->cancel_reason ? __('theatre.x_' . $b->cancel_reason) : '' }}</div>
        @elseif ($b->status === 'in_progress')<span class="th-tag run">@lang('theatre.n_now')</span><div class="mc-mute">{{ $b->started_at ? __('theatre.since', ['time' => $b->started_at->format('H:i')]) : '' }}</div>
        @elseif ($b->status === 'completed')<span class="th-tag ok">{{ __('theatre.o_' . ($b->outcome ?: 'done')) }}</span><div class="mc-mute">{{ collect([$b->started_at ? $b->started_at->format('H:i') : null, $b->ended_at ? $b->ended_at->format('H:i') : null])->filter()->implode(' – ') }}</div>@if (! $b->reported_at)<div class="mc-amber" style="font-weight:600">@lang('theatre.w_report')</div>@endif
        @elseif (isset($c['sign_in']))<span class="th-tag run">@lang('theatre.s_sign_in') ✓</span>
        @elseif (isset($c['ready']))<span class="th-tag ok">@lang('theatre.adm_ready') ✓</span>
        @else<span class="th-tag">@lang('theatre.adm_to_prepare')</span>@endif
    </div>
</a>
