{{-- PosInnova: on the page of an operation: the anaesthetist's visit, and what the patient must do before ($b) --}}
@php
    $P = \App\Utils\SurgeryPlan::class;
    [$an_s, $an_v] = $P::state($b);
    $an_wait = $P::before($b);
    $an_may = $an_wait && $P::mayVisit();
    $an_f = $an_wait ? $P::fasting($b) : null;
    $an_name = fn ($u) => trim((string) optional($u)->user_full_name);
    $an_t = fn ($d) => $d->format($d->isToday() ? 'H:i' : 'd/m/Y H:i');
@endphp
@if ($an_v || ($an_wait && ($an_s !== 'off' || $an_may)))
<div class="th-card {{ $an_wait && in_array($an_s, ['later', 'no'], true) ? 'warn' : '' }}" id="th_anv">
    <h3><span class="th-dot {{ ['fit' => 'ok', 'later' => 'bad', 'no' => 'bad'][$an_s] ?? ($an_wait && $an_s !== 'off' ? 'on' : '') }}"><i class="fas {{ ['fit' => 'fa-check', 'later' => 'fa-times', 'no' => 'fa-times'][$an_s] ?? 'fa-user-md' }}" aria-hidden="true"></i></span> @lang('oppre.visit')
        <span class="go">
            @if ($an_v)<a href="{{ url('theatre/anaesthesia/' . $an_v->id . '/paper') }}" target="_blank" class="btn btn-default btn-sm"><i class="fas fa-print" aria-hidden="true"></i> @lang('oppre.print')</a>@endif
            @if ($an_may)<a href="{{ url('theatre/' . $b->id . '/anaesthesia') }}" class="btn {{ $an_v && $an_s === 'fit' ? 'btn-default' : 'btn-primary' }} btn-sm" id="th_anv_do">{{ __($an_v ? 'oppre.visit_again' : 'oppre.visit_do') }}</a>@endif
        </span></h3>
    @if ($an_v)
        <p><b class="{{ ['fit' => 'mc-green', 'fit_if' => $an_v->cond_done_at ? 'mc-green' : 'mc-amber'][$an_v->decision] ?? 'mc-red' }}">{{ __('oppre.d_' . $an_v->decision) }}</b>{{ $an_v->decision_note ? ': ' . $an_v->decision_note : '' }} · <b>ASA {{ $an_v->asa }}</b> · {{ __('theatre.an_' . $an_v->anaesthesia) }} <span class="th-sub">({{ __('theatre.by_at', ['name' => $an_name($an_v->by), 'time' => $an_t($an_v->done_at)]) }})</span></p>
        @if ($an_s === 'old' && $an_wait)<p class="mc-amber" style="font-weight:600">@lang('oppre.b_old')</p>@endif
        @if ($an_v->decision === 'fit_if')
            @if ($an_v->cond_done_at)<p class="mc-green"><i class="fas fa-check" aria-hidden="true"></i> {{ __('oppre.cond_done', ['name' => $an_name($an_v->condBy), 'time' => $an_t($an_v->cond_done_at)]) }}</p>
            @elseif ($an_wait && \App\Utils\TheatreSafety::mayPrepare())<p><button type="button" class="btn btn-success btn-sm" style="min-height:40px" id="th_cond" data-th-post="{{ url('theatre/anaesthesia/' . $an_v->id . '/done') }}"><i class="fas fa-check" aria-hidden="true"></i> @lang('oppre.cond_do')</button></p>@endif
        @endif
        @foreach ($P::alerts($an_v) as $an_w)<p class="mc-red" style="font-weight:600"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ $an_w }}</p>@endforeach
        @if ($an_v->why_anyway)<p class="mc-red"><b>@lang('theatre.why_was')</b> {{ $an_v->why_anyway }}</p>@endif
        <details {{ $an_wait && ($an_v->orders || $an_v->medicines_note) ? 'open' : '' }}><summary>@lang('theatre.more')</summary>
            <dl class="th-facts" style="margin:8px 0 0">
                <dt>@lang('oppre.ill')</dt><dd>{{ $P::illnesses($an_v) }}</dd>
                @if (! empty($an_v->answers['medicines']))<dt>@lang('oppre.medicines')</dt><dd style="white-space:pre-line">{{ $an_v->answers['medicines'] }}</dd>@endif
                @if ($an_v->medicines_note)<dt>@lang('oppre.medicines_note')</dt><dd style="white-space:pre-line">{{ $an_v->medicines_note }}</dd>@endif
                @if ($an_v->orders)<dt>@lang('oppre.orders')</dt><dd style="white-space:pre-line"><b>{{ $an_v->orders }}</b></dd>@endif
                @if (! empty($an_v->answers['tests']))<dt>@lang('oppre.tests')</dt><dd>{{ $an_v->answers['tests'] }}</dd>@endif
            </dl>
            @if ($b->anaesthesiaVisits->count() > 1)<p class="mc-mute">@lang('oppre.earlier'): @foreach ($b->anaesthesiaVisits->slice(1) as $o)<a href="{{ url('theatre/anaesthesia/' . $o->id . '/paper') }}" target="_blank">{{ $o->done_at->format('d/m/Y H:i') }} ({{ __('oppre.d_' . $o->decision) }})</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>@endif
        </details>
    @elseif ($an_wait)
        <p class="{{ $an_s === 'none' ? 'mc-amber' : 'mc-mute' }}" @if ($an_s === 'none') style="font-weight:600" @endif>{{ __($an_s === 'none' ? 'oppre.b_none' : 'oppre.visit_off') }}</p>
    @endif
    @if ($an_wait)
        <div style="border-top:1px solid #eef2f6;margin-top:10px;padding-top:10px" id="th_advice"><b>@lang('oppre.advice')</b>
            @if ($an_f)<div>{{ __('oppre.p_food', ['time' => $P::at($an_f['food'])]) }}</div>@if ($an_f['milk'])<div>{{ __('oppre.p_milk', ['time' => $P::at($an_f['milk'])]) }}</div>@endif<div>{{ __('oppre.p_water', ['time' => $P::at($an_f['water'])]) }}</div>@else<div>@lang('oppre.p_local')</div>@endif
            <div class="th-bar" style="margin:10px 0 0"><a href="{{ url('theatre/' . $b->id . '/before/paper') }}" target="_blank" class="btn btn-default btn-sm" id="th_adv_print"><i class="fas fa-print" aria-hidden="true"></i> @lang('oppre.advice_print')</a>
                @if (optional($b->patient)->mobile)<a href="{{ url('theatre/' . $b->id . '/before/send') }}" target="_blank" rel="noopener" class="btn btn-default btn-sm" id="th_adv_wa"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#15803d"></i> @lang('oppre.advice_wa')</a>@endif</div></div>
    @endif
</div>
@endif
