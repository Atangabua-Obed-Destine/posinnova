@extends('layouts.app')
@section('title', __('tissue.title'))

@section('content')
@include('theatre.partials.style')
@php
    $Pc = \App\Utils\TissueCare::class;
    $groups = $live->groupBy(fn ($s) => $Pc::state($s));
    $groups['waiting'] = ($groups['waiting'] ?? collect())->sortBy(fn ($s) => optional($s->expected_on)->toDateString())->values();
    $icon = ['to_read' => 'fa-file-medical', 'to_tell' => 'fa-comment-medical', 'to_send' => 'fa-paper-plane', 'to_give' => 'fa-hands', 'waiting' => 'fa-hourglass-half'];
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('tissue.title') <small>@lang('tissue.sub')</small></h1></section>
<section class="content th-page" id="pc_board">
    @if (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'samples'])@endif

    @if ($fig['n'])<p class="mc-mute" id="pc_fig">{{ collect([trans_choice('tissue.fig_n', $fig['n'], ['n' => $fig['n']]), trans_choice('tissue.fig_back', $fig['back'], ['n' => $fig['back']]), $fig['days'] !== null ? trans_choice('tissue.fig_days', $fig['days'], ['n' => $fig['days']]) : null, $fig['cancer'] && $Pc::mayKnow() ? trans_choice('tissue.fig_cancer', $fig['cancer'], ['n' => $fig['cancer']]) : null, $fig['lost'] ? trans_choice('tissue.fig_lost', $fig['lost'], ['n' => $fig['lost']]) : null])->filter()->implode(' · ') }}</p>@endif

    @if ($missing->isNotEmpty())
        <div class="mc-hd" id="pc_missing"><i class="fas fa-pen" aria-hidden="true"></i> @lang('tissue.g_missing') ({{ $missing->count() }})</div>
        @foreach ($missing as $b)
            <div class="th-row pc-row"><div><b>{{ optional($b->patient)->name }}</b> <span class="mc-mute">{{ optional(optional($b->patient)->patientDetails)->file_number }}</span></div>
                <div class="th-op">{{ $b->done_name ?: $b->procedure_name }}</div><div class="mc-mute">{{ $b->ended_at->format('d/m/Y H:i') }}{{ $b->surgeon ? ' · ' . trim($b->surgeon->user_full_name) : '' }}</div>
                @if ($pc_said = $b->checks->firstWhere('step', 'sign_out')->notes['specimen'] ?? null)<div>{{ $pc_said }}</div>@endif
                <div class="acts"><a class="btn btn-primary" href="{{ url('theatre/' . $b->id) }}#th_samples"><i class="fas fa-pen" aria-hidden="true"></i> @lang('tissue.add')</a></div></div>
        @endforeach
    @endif
    @if ($live->isEmpty() && $missing->isEmpty())<div class="th-card mc-mute">@lang('tissue.nothing')</div>@endif
    @foreach ($Pc::STATES as $st)
        @continue(empty($groups[$st]) || $groups[$st]->isEmpty())
        <div class="mc-hd" id="pc_{{ $st }}"><i class="fas {{ $icon[$st] }}" aria-hidden="true"></i> {{ __('tissue.g_' . $st) }} ({{ $groups[$st]->count() }})</div>
        @foreach ($groups[$st] as $s)@include('theatre.samples.row', ['where' => 'board'])@endforeach
    @endforeach

    @if ($over->isNotEmpty())
        <details class="th-card" style="margin-top:16px" id="pc_over"><summary style="cursor:pointer;font-weight:700">@lang('tissue.g_over') ({{ $over->count() }})</summary><div style="margin-top:10px">@foreach ($over as $s)@include('theatre.samples.row', ['where' => 'board'])@endforeach</div></details>
    @endif

    @if (\App\Utils\TheatreCosts::mayManage())
        <div class="th-card" style="margin-top:18px"><h3><i class="fas fa-cog" aria-hidden="true"></i> @lang('oppre.habits') <span class="go"><button type="button" class="btn btn-default btn-sm" data-th-show="pc_set">@lang('messages.edit')</button></span></h3>
            <p class="mc-mute">{{ trans_choice('tissue.days_is', $Pc::days($bid), ['n' => $Pc::days($bid)]) }}</p>
            <form class="th-form" id="pc_set" data-url="{{ url('theatre/samples/settings') }}" style="display:none;margin-top:12px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                <div class="form-group" data-f="tissue_days"><label for="tissue_days">@lang('tissue.days_q')</label><input type="text" inputmode="numeric" name="tissue_days" id="tissue_days" class="form-control" style="max-width:120px" maxlength="3" value="{{ $Pc::days($bid) }}"><div class="err" role="alert"></div></div>
                <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button></form>
            <p class="mc-mute">@lang('tissue.setup_h') @can('clinic_settings.manage')<a href="{{ url('clinic/outside-tests/partners') }}">@lang('tissue.partners')</a>@endcan</p></div>
    @endif
</section>
@include('theatre.samples.windows')
@include('theatre.partials.js')
@endsection
