@extends('layouts.app')
@section('title', __('reg.tab_tests'))

@section('content')
@include('theatre.partials.style')
@php $T = \App\Utils\HivTesting::class; $R = \App\Utils\Registers::class; $w = fn ($pre, $l) => collect($l)->mapWithKeys(fn ($k) => [$k => __('reg.' . $pre . $k)])->all(); $day = today()->toDateString(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('reg.pg_hiv') }} <small>@lang('reg.tab_tests')</small></h1></section>
<section class="content th-page">
    @include('registers.care.tabs', ['program' => 'hiv', 'on' => 'tests'])
    <p class="mc-mute">@lang('reg.tests_h')</p>
    <form method="GET" class="th-bar no-print"><input type="search" name="q" value="{{ $f['q'] ?? '' }}" class="form-control" style="width:240px;max-width:100%;min-height:42px" placeholder="@lang('reg.find_person')" aria-label="@lang('reg.find_person')">
        <select name="result" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('reg.q_result')"><option value="">@lang('reg.any_result')</option>@foreach (array_merge($T::RESULTS, [$T::TO_CONFIRM]) as $k)<option value="{{ $k }}" {{ ($f['result'] ?? '') === $k ? 'selected' : '' }}>{{ __('reg.r_' . $k) }}</option>@endforeach</select>
        <input type="date" name="from" value="{{ $f['from'] ?? '' }}" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('theatre.f_from')"><input type="date" name="to" value="{{ $f['to'] ?? '' }}" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('theatre.f_to')"><button class="btn btn-default">@lang('blood.search')</button></form>
    <div class="th-card">
        @forelse ($list as $x)<div class="bl-line"><div class="m" style="{{ $x->voided_at ? 'text-decoration:line-through;opacity:.65' : '' }}"><b>{{ $x->patient ? $x->patient->name : $x->code }}</b> <span class="mc-mute">{{ $x->patient ? $R::line($x->patient, false) : collect([$x->sex ? __('reg.sex_' . $x->sex) : null, $x->age !== null ? __('theatre.p_age', ['n' => $x->age]) : null, __('reg.no_name')])->filter()->implode(' · ') }}</span>
                <div>{{ $x->tested_on->format('d/m/Y') }} · {{ __('reg.pt_at_' . $x->point) }} · <b class="{{ $x->result === 'neg' ? 'mc-green' : 'mc-red' }}">{{ __('reg.r_' . $x->result) }}</b>@if ($x->t1) <span class="mc-mute">({{ collect([$x->t1, $x->t2, $x->t3])->filter()->map(fn ($r) => $r === 'pos' ? '+' : '–')->implode(' ') }})</span>@endif @if ($x->lab_line_id)<span class="mc-mute">@lang('reg.from_lab')</span>@endif</div>
                <div class="mc-mute">{{ collect([$x->told_on ? __('reg.told_on', ['date' => $x->told_on->format('d/m/Y')]) : null, $x->again_on ? __('reg.again_on', ['date' => $x->again_on->format('d/m/Y')]) : null, $x->note, $x->voided_at ? __('reg.voided') . ': ' . $x->void_reason : null])->filter()->implode(' · ') }}</div></div>
            @if (! $x->voided_at)<div class="go">@if (! $x->told_on)<button type="button" class="btn btn-default" data-th-post="{{ url('registers/hiv/tests/' . $x->id . '/told') }}" data-q="{{ __('reg.q_told', ['name' => $x->patient ? $x->patient->name : $x->code]) }}">@lang('reg.told')</button>@endif
                @if ($x->result === 'pos' && $x->contact_id)@if ($in->has($x->contact_id))<a class="btn btn-default" href="{{ url('registers/hiv/' . $in[$x->contact_id]) }}">@lang('reg.the_file')</a>@else<a class="btn btn-primary" href="{{ url('registers/hiv/new?contact_id=' . $x->contact_id) }}">@lang('reg.enter')</a>@endif @endif<button type="button" class="btn btn-default" data-th-open="w_tv{{ $x->id }}">@lang('reg.cancel_line')</button></div>
                @component('blood.partials.win', ['id' => 'w_tv' . $x->id, 'title' => __('reg.cancel_line'), 'url' => url('registers/hiv/tests/' . $x->id . '/void'), 'save' => __('reg.cancel_line'), 'cls' => 'btn-danger'])<p class="mc-mute" style="margin-top:0">@lang('reg.void_h')</p>@include('registers.partials.f', ['k' => 'void_reason', 'label' => __('reg.why'), 'need' => 1, 'pre' => 'tv' . $x->id])@endcomponent @endif</div>
        @empty<p class="text-center" style="padding:24px;margin:0"><b>@lang('reg.nothing')</b></p>@endforelse</div>{{ $list->links() }}
</section>
@component('blood.partials.win', ['id' => 'w_test', 'title' => __('reg.test_new'), 'url' => url('registers/hiv/tests'), 'save' => __('messages.save'), 'cls' => 'btn-success'])
    @include('registers.partials.chips', ['k' => 'who', 'q' => __('reg.q_who'), 'opts' => ['patient' => __('reg.has_file'), 'code' => __('reg.gives_no_name')], 'v' => 'patient'])
    <div data-if="who=patient">@include('registers.partials.find', ['k' => 'contact_id', 'label' => __('reg.patient'), 'p' => null])</div>
    <div data-if="who=code" style="display:none"><div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'code', 'label' => __('reg.f_code'), 'max' => 40, 'need' => 1, 'pre' => 'ht'])</div><div class="col-xs-7 col-sm-4">@include('registers.partials.chips', ['k' => 'sex', 'q' => __('reg.pp_sex'), 'opts' => $w('sex_', ['M', 'F']), 'v' => null, 'plain' => 1])</div><div class="col-xs-5 col-sm-3">@include('registers.partials.f', ['k' => 'age', 'type' => 'number', 'label' => __('reg.f_age'), 'max' => 3, 'pre' => 'ht'])</div></div></div>
    <div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'tested_on', 'type' => 'date', 'label' => __('reg.f_tested_on'), 'v' => $day, 'upto' => $day, 'pre' => 'ht'])</div>
        <div class="col-sm-7"><div class="form-group" data-f="point"><label for="htpoint">@lang('reg.q_point') *</label><select name="point" id="htpoint" class="form-control"><option value="">@lang('blood.choose')</option>@foreach ($T::POINTS as $k)<option value="{{ $k }}">{{ __('reg.pt_at_' . $k) }}</option>@endforeach</select><div class="err" role="alert"></div></div></div></div>
    <p class="mc-mute">@lang('reg.three_h')</p>
    @foreach (['t1', 't2', 't3'] as $i => $k)<div @if ($i) data-if="t{{ $i }}=pos" style="display:none" @endif>@include('registers.partials.chips', ['k' => $k, 'q' => __('reg.q_' . $k), 'opts' => ['neg' => __('reg.r_neg'), 'pos' => __('reg.r_pos')], 'v' => null])</div>@endforeach
    @include('registers.partials.chips', ['k' => 'result', 'q' => __('reg.q_final'), 'opts' => $w('r_', $T::RESULTS), 'v' => null, 'need' => 1])
    <div data-if="result=unclear" style="display:none">@include('registers.partials.f', ['k' => 'again_on', 'type' => 'date', 'label' => __('reg.f_again_on'), 'v' => today()->addDays(14)->toDateString(), 'pre' => 'ht'])</div>
    <label style="font-weight:600"><input type="checkbox" name="told" value="1" style="width:20px;height:20px;vertical-align:-5px"> @lang('reg.told_now')</label>
    @include('registers.partials.f', ['k' => 'note', 'label' => __('reg.f_note'), 'max' => 250, 'pre' => 'ht'])
@endcomponent
@include('registers.partials.js')
@endsection
