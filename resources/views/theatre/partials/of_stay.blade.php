{{-- the stay of a patient: the operations to come, or going on ($care, $a) --}}
@if (\App\Utils\TheatreSafety::available() && \App\Utils\TheatreSafety::maySee() && \App\Utils\ClinicSettings::sectionOn(session('user.business_id'), 'theatre'))
    @foreach ($care['operations']->whereIn('status', ['scheduled', 'in_progress'])->sortBy('scheduled_at') as $op)
        @php
            $done = $op->checks->pluck('step');
            $state = $op->status === 'in_progress' ? 'adm_in_room' : ($done->contains('ready') || $done->contains('sign_in') ? 'adm_ready' : 'adm_to_prepare');
            $soon = $state === 'adm_to_prepare' && $op->scheduled_at->lt(now()->addHours(16));
        @endphp
        <div class="adm-op" style="margin-top:10px;padding:10px 14px;border-radius:10px;border:1px solid {{ $soon ? '#f0b429' : '#c7d2fe' }};background:{{ $soon ? '#fff8e6' : '#eef2ff' }};display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center">
            <i class="fas fa-procedures" aria-hidden="true"></i> <b>{{ __('theatre.adm_op', ['op' => $op->procedure_name, 'time' => $op->scheduled_at->format($op->scheduled_at->isToday() ? 'H:i' : 'd/m H:i')]) }}</b>
            <span class="label {{ ['adm_in_room' => 'label-warning', 'adm_ready' => 'label-success', 'adm_to_prepare' => 'label-default'][$state] }}">{{ __('theatre.' . $state) }}</span>
            @if ($op->consent_by === 'refused')<span class="label label-danger">@lang('theatre.c_refused')</span>@elseif (! $op->consent_by)<span style="color:#b42318;font-weight:600">@lang('theatre.w_consent')</span>@endif
            <a href="{{ url('theatre/' . $op->id) }}" class="btn btn-sm {{ $soon ? 'btn-primary' : 'btn-default' }}" style="margin-left:auto">{{ __($state === 'adm_to_prepare' ? 'theatre.al_prepare_go' : 'theatre.adm_open') }}</a>
        </div>
    @endforeach
@endif
