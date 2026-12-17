{{-- one request: $r --}}
@php
    $c = \App\Utils\BloodCare::count($r);
    $pd = optional($r->patient)->patientDetails;
    $cls = $r->status === 'cancelled' ? 'off' : ($r->status === 'done' ? 'ok' : ($r->urgency === 'now' ? 'emergency' : 'run'));
    $at = $r->status === 'open' && $r->urgency === 'planned' ? $r->needed_at : $r->created_at;
@endphp
<a class="th-row {{ $cls }}" href="{{ url('blood-bank/requests/' . $r->id) }}">
    <div class="h">{{ $at->format('H:i') }}@if (! $at->isToday())<small style="display:block;font-size:13px;font-weight:600">{{ $at->format('d/m') }}</small>@endif</div>
    <div class="m">
        <div class="th-op">{{ optional($r->patient)->name }} @if ($r->status === 'open' && $r->urgency !== 'planned')<span class="th-tag {{ $r->urgency === 'now' ? 'emergency' : 'urgent' }}">{{ __('blood.urg_' . $r->urgency) }}</span>@endif</div>
        <div><b>{{ trans_choice('blood.bags', $r->units, ['n' => $r->units]) }}</b> · {{ __('blood.p_' . $r->product) }} @if ($r->patient_group)<span class="bl-g">{{ $r->patient_group }}</span>@else<span class="bl-g none">@lang('blood.no_group')</span>@endif</div>
        <div class="mc-mute">{{ collect([optional($pd)->file_number, optional(optional($r->admission)->ward)->name, __('blood.re_' . $r->reason), trim((string) optional($r->by)->user_full_name)])->filter()->implode(' · ') }}</div>
    </div>
    <div class="x">
        @if ($r->status === 'cancelled')<span class="th-tag">@lang('blood.rs_cancelled')</span><div class="mc-mute">{{ __('blood.c_' . $r->cancel_reason) }}</div>
        @elseif ($r->status === 'done')<span class="th-tag ok">@lang('blood.rs_done')</span><div class="mc-mute">{{ trans_choice('blood.n_out', $c['out'], ['n' => $c['out']]) }}</div>
        @else
            @if ($c['left'])<span class="th-tag run">{{ trans_choice('blood.n_left', $c['left'], ['n' => $c['left']]) }}</span>@else<span class="th-tag ok">@lang('blood.all_ready')</span>@endif
            <div class="mc-mute">{{ collect([$c['kept'] ? trans_choice('blood.n_kept', $c['kept'], ['n' => $c['kept']]) : null, $c['out'] ? trans_choice('blood.n_out', $c['out'], ['n' => $c['out']]) : null])->filter()->implode(' · ') }}</div>
        @endif
    </div>
</a>
