@extends('layouts.app')
@section('title', __('reg.pg_' . $program))

@section('content')
@include('theatre.partials.style')
@php $R = \App\Utils\Registers::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('reg.pg_' . $program) }}</h1></section>
<section class="content th-page" id="care_board">
    @include('registers.care.tabs', ['on' => 'board'])
    @if ($program !== 'tb')<p class="mc-mute"><i class="fas fa-lock" aria-hidden="true"></i> @lang('reg.quiet_note')</p>@endif
    <div class="mc-figs">
        <div><small>@lang('reg.fg_followed')</small><b>{{ $b['open'] }}</b></div><div><small>@lang('reg.fg_today')</small><b>{{ $b['today']->count() }}</b></div>
        <div><small>@lang('reg.fg_late')</small><b class="{{ $b['late']->count() ? 'mc-red' : '' }}">{{ $b['late']->count() }}</b></div><div><small>@lang('reg.fg_enter')</small><b class="{{ $b['enter'] ? 'mc-red' : '' }}">{{ count($b['enter']) }}</b></div>
    </div>
    <form method="GET" action="{{ url('registers/' . $program . '/all') }}" class="th-bar"><input type="hidden" name="status" value="all"><input type="search" name="q" class="form-control" style="width:280px;max-width:100%;min-height:42px" placeholder="@lang('reg.find_person')" aria-label="@lang('reg.find_person')"><button class="btn btn-default">@lang('blood.search')</button></form>

    @if ($tell && $tell['tell']->isNotEmpty())<div class="th-card warn" id="care_tell"><h3>@lang('reg.to_tell') <span class="th-sub">@lang('reg.to_tell_h')</span></h3>
        @foreach ($tell['tell'] as $t)<div class="bl-line"><div class="m"><b>{{ optional($t->patient)->name }}</b> <span class="mc-mute">{{ $R::line($t->patient) }}</span><div>{{ __('reg.tested_on', ['date' => $t->tested_on->format('d/m/Y')]) }} · <b class="{{ $t->result === 'pos' ? 'mc-red' : '' }}">{{ __('reg.r_' . $t->result) }}</b></div></div>
            <div class="go"><button type="button" class="btn btn-primary" data-th-post="{{ url('registers/hiv/tests/' . $t->id . '/told') }}" data-q="{{ __('reg.q_told', ['name' => optional($t->patient)->name]) }}">@lang('reg.told')</button></div></div>@endforeach</div>@endif
    @if ($b['enter'])<div class="th-card warn" id="care_enter"><h3>@lang('reg.to_enter') <span class="th-sub">{{ __('reg.to_enter_' . $program) }}</span></h3>
        @foreach ($b['enter'] as $x)<div class="bl-line"><div class="m"><b>{{ $x['contact']->name }}</b> <span class="mc-mute">{{ $R::line($x['contact']) }}</span><div>{{ __('reg.why_' . $x['why'], ['date' => $x['on']->format('d/m/Y')]) }}</div></div>
            <div class="go"><a class="btn btn-primary" href="{{ url('registers/' . $program . '/new?contact_id=' . $x['contact_id'] . ($x['mother'] ? '&mother=' . $x['mother'] : '')) }}">@lang('reg.enter')</a><button type="button" class="btn btn-default" data-th-open="w_pass{{ $x['contact_id'] }}">@lang('reg.not_here')</button></div></div>
            @component('blood.partials.win', ['id' => 'w_pass' . $x['contact_id'], 'title' => __('reg.not_here'), 'url' => url('registers/' . $program . '/pass'), 'save' => __('messages.save')])<input type="hidden" name="contact_id" value="{{ $x['contact_id'] }}">@include('registers.partials.who', ['p' => $x['contact']])@include('registers.partials.f', ['k' => 'pass_why', 'label' => __('reg.why'), 'need' => 1, 'pre' => 'p' . $x['contact_id'], 'hint' => __('reg.ph_pass')])@endcomponent
        @endforeach</div>@endif
    @if ($b['late']->isNotEmpty())<div class="th-card warn" id="care_late"><h3>@lang('reg.did_not_come') <span class="th-sub">@lang('reg.did_not_come_h')</span></h3>
        @foreach ($b['late'] as $c)@php $n = (int) $c->next_on->diffInDays(today()); $lost = $n >= \App\Utils\CareFollow::LOST[$program]; $lc = $c->visits->where('kind', 'call')->first(); @endphp
            @include('registers.care.line', ['c' => $c, 'call' => 1, 'hot' => $lost, 'say' => trans_choice('reg.late_n', $n, ['n' => $n, 'date' => $c->next_on->format('d/m/Y')]) . ($lc ? ' · ' . __('reg.called_on', ['date' => $lc->seen_on->format('d/m'), 'said' => mb_strtolower(__('reg.sd_' . $lc->d('said')))]) : '')])@endforeach</div>@endif
    @if ($b['do'])<div class="th-card" id="care_do"><h3>@lang('reg.to_do')</h3>@foreach ($b['do'] as $x)@include('registers.care.line', ['c' => $x['c'], 'call' => 0, 'hot' => $x['due'][0]['hot'], 'say' => collect($x['due'])->pluck('t')->implode(' · ')])@endforeach</div>@endif
    @foreach (['today' => 'reg.expected_today', 'soon' => 'reg.expected_week'] as $k => $w)
        @if ($b[$k]->isNotEmpty())<div class="th-card" id="care_{{ $k }}"><h3>{{ __($w) }}</h3>@foreach ($b[$k] as $c)@include('registers.care.line', ['c' => $c, 'call' => 0, 'hot' => 0, 'say' => $k === 'today' ? ($c->regimen ?: '') : $c->next_on->format('d/m/Y')])@endforeach</div>@endif
    @endforeach
    @if ($tell && $tell['again']->isNotEmpty())<div class="th-card" id="care_again"><h3>@lang('reg.test_again') <span class="th-sub">@lang('reg.test_again_h')</span></h3>
        @foreach ($tell['again'] as $t)<div class="bl-line"><div class="m"><b>{{ optional($t->patient)->name }}</b> <span class="mc-mute">{{ $R::line($t->patient) }}</span><div>{{ __('reg.since_day', ['date' => $t->again_on->format('d/m/Y')]) }}</div></div></div>@endforeach</div>@endif
    @if (! $b['open'] && ! $b['enter'] && ! ($tell && $tell['tell']->isNotEmpty()))<div class="th-card text-center" style="padding:34px"><b>{{ __('reg.empty_' . $program) }}</b><p class="mc-mute">@lang('reg.empty_h')</p></div>@endif
</section>
@include('registers.partials.js')
@endsection
