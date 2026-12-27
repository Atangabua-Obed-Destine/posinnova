{{-- the stay of a patient: the operations to come, or going on ($care, $a) --}}
@if (\App\Utils\SurgeryPlan::on(session('user.business_id')) && \App\Utils\TheatreSafety::maySee())
    @foreach (\App\Utils\SurgeryPlan::waitingList($a->business_id, $a->contact_id) as $oq)
        <div class="adm-op adm-ask" style="margin-top:10px;padding:10px 14px;border-radius:10px;border:1px solid #f0b429;background:#fff8e6;display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center">
            <i class="fas fa-calendar-plus" aria-hidden="true"></i> <b>{{ __('oppre.needs', ['op' => $oq->procedure_name]) }}</b> <span>{{ $oq->waiting ? __('oppre.wait_for') . ' ' . __('oppre.wt_' . $oq->waiting) : __('oppre.no_day') }}</span>
            @if (\App\Utils\TheatreSafety::mayBook())<a href="{{ url('theatre/create?ask=' . $oq->id) }}" class="btn btn-sm btn-primary" style="margin-left:auto">@lang('oppre.choose_day')</a>@elseif (\App\Utils\SurgeryPlan::mayAsk())<a href="{{ url('theatre/before') }}#ask{{ $oq->id }}" class="btn btn-sm btn-default" style="margin-left:auto">@lang('oppre.see_list')</a>@endif
        </div>
    @endforeach
@endif
@include('theatre.wounds.strip', ['bid' => $a->business_id, 'contact_id' => $a->contact_id, 'sheet' => 1])
@if (\App\Utils\TissueCare::on(session('user.business_id')) && \App\Utils\TissueCare::maySee())
    @foreach (\App\Utils\TissueCare::live($a->business_id, $a->contact_id) as $pc)
        <div class="adm-op adm-piece" style="margin-top:10px;padding:10px 14px;border-radius:10px;border:1px solid #c7d2fe;background:#eef2ff;display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center">
            <i class="fas fa-microscope" aria-hidden="true"></i> <b>{{ $pc->piece }}</b> <span>{{ \App\Utils\TissueCare::line($pc) }}</span>
            <a href="{{ url('theatre/' . $pc->theatre_booking_id) }}#th_samples" class="btn btn-sm btn-default" style="margin-left:auto">@lang('theatre.adm_open')</a>
        </div>
    @endforeach
@endif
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
