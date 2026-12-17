@extends('layouts.app')
@section('title', __($c ? 'reg.change_file' : 'reg.new_' . $program))

@section('content')
@include('theatre.partials.style')
@php
    $F = \App\Utils\CareFollow::class; $R = \App\Utils\Registers::class; $d = fn ($k) => $c ? $c->d($k) : null; $day = fn ($x) => optional($x)->toDateString(); $t = today()->toDateString();
    $w = fn ($pre, $l) => collect($l)->mapWithKeys(fn ($k) => [$k => __('reg.' . $pre . $k)])->all(); $man = $R::sex($p) === 'M'; $n = 2;
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __($c ? 'reg.change_file' : 'reg.new_' . $program) }} @if ($c)<small>{{ $c->number }}</small>@endif</h1></section>
<section class="content th-page rg-page">
    <form class="th-form" id="care_form" autocomplete="off" data-url="{{ url('registers/' . $program . ($c ? '/' . $c->id : '')) }}">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card"><h3><span class="th-dot on">1</span> {{ __('reg.who_' . $program) }}</h3><div style="margin-top:8px">
            @if ($p)@if (! $c)<input type="hidden" name="contact_id" value="{{ $p->id }}"><div data-f="contact_id"><div class="err" role="alert"></div></div>@endif @include('registers.partials.who', ['p' => $p])@else @include('registers.partials.find', ['k' => 'contact_id', 'label' => __($program === 'baby' ? 'reg.child' : 'reg.patient'), 'p' => null, 'only' => $program === 'baby' ? 'young' : '', 'help' => __('reg.no_file_yet')]) @endif
            @if ($program === 'baby')@if ($c)<p>{{ __('reg.mother') }}: <b>{{ optional($mother)->name }}</b></p>@else @include('registers.partials.find', ['k' => 'mother_contact_id', 'label' => __('reg.mother'), 'p' => $mother, 'only' => 'women']) @endif @endif
            @if (! $c)
                @include('registers.partials.chips', ['k' => 'came', 'q' => __('reg.q_came'), 'opts' => $w('cm_', $F::CAME), 'v' => 'new'])
                <div data-if="came=transfer" style="display:none">@include('registers.partials.f', ['k' => 'from_facility', 'label' => __('reg.f_from_facility'), 'need' => 1, 'max' => 150])</div>
            @endif
            <div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'number', 'label' => __('reg.number'), 'v' => optional($c)->number, 'max' => 40, 'hint' => $c ? '' : __('reg.number_auto'), 'help' => $c ? '' : __('reg.number_h')])</div>
                @if (! $c)<div class="col-sm-4">@include('registers.partials.f', ['k' => 'entered_on', 'type' => 'date', 'label' => __('reg.f_entered_on'), 'v' => $t, 'upto' => $t])</div>@endif</div></div></div>
        @if ($program === 'tb')
            <div class="th-card"><h3><span class="th-dot on">{{ $n++ }}</span> @lang('reg.the_illness')</h3><div style="margin-top:8px">
                @include('registers.partials.chips', ['k' => 'form', 'q' => __('reg.q_form'), 'opts' => $w('fm_', $F::FORMS), 'v' => $d('form'), 'need' => 1])
                <div data-if="form=tep" style="display:none">@include('registers.partials.f', ['k' => 'site', 'label' => __('reg.f_site'), 'v' => $d('site'), 'need' => 1, 'max' => 80, 'hint' => __('reg.ph_site')])</div>
                @if (! $c)<div data-if="came=new|before">@endif @include('registers.partials.chips', ['k' => 'category', 'q' => __('reg.q_category'), 'opts' => $w('ct_', $F::CATEGORIES), 'v' => $c ? $d('category') : 'new', 'help' => __('reg.category_h')]) @if (! $c)</div>@endif
                @include('registers.partials.chips', ['k' => 'hiv', 'q' => __('reg.q_hiv'), 'opts' => ['neg' => __('reg.r_neg'), 'pos' => __('reg.r_pos'), 'no' => __('reg.not_tested')], 'v' => $d('hiv'), 'help' => __('reg.q_hiv_h')])
                <div data-if="hiv=pos" style="display:none">@include('registers.partials.chips', ['k' => 'art', 'q' => __('reg.q_art'), 'opts' => $w('yn_', ['yes', 'no']), 'v' => $d('art')])@include('registers.partials.chips', ['k' => 'ctx', 'q' => __('reg.q_ctx'), 'opts' => $w('yn_', ['yes', 'no']), 'v' => $d('ctx')])</div></div></div>
        @endif
        @if ($program === 'hiv')
            <div class="th-card"><h3><span class="th-dot on">{{ $n++ }}</span> @lang('reg.the_state')</h3><div style="margin-top:8px">
                @include('registers.partials.f', ['k' => 'confirmed_on', 'type' => 'date', 'label' => __('reg.f_confirmed_on'), 'v' => $d('confirmed_on'), 'upto' => $t])
                @include('registers.partials.chips', ['k' => 'stage', 'q' => __('reg.q_stage'), 'opts' => [1 => '1', 2 => '2', 3 => '3', 4 => '4'], 'v' => $d('stage'), 'help' => __('reg.stage_h')])
                @if (! $man)@include('registers.partials.chips', ['k' => 'state', 'q' => __('reg.q_state'), 'opts' => $w('st_', ['none', 'pregnant', 'breast']), 'v' => $d('state') ?: ($p && ! $c && \App\Utils\Vaccines::pregnant($p->business_id, $p->id) ? 'pregnant' : null), 'help' => __('reg.state_h')])@endif</div></div>
        @endif
        @if ($program === 'baby')
            <div class="th-card"><h3><span class="th-dot on">{{ $n++ }}</span> @lang('reg.the_child')</h3><div style="margin-top:8px">
                @include('registers.partials.f', ['k' => 'syrup_on', 'type' => 'date', 'label' => __('reg.f_syrup_on'), 'v' => $d('syrup_on'), 'upto' => $t, 'help' => __('reg.syrup_h')])
                @include('registers.partials.chips', ['k' => 'feeding', 'q' => __('reg.q_feeding'), 'opts' => $w('fd_', ['breast', 'formula', 'mixed', 'stopped']), 'v' => $d('feeding')])
                @include('registers.partials.chips', ['k' => 'mother_treated', 'q' => __('reg.q_mother_treated'), 'opts' => $w('yn_', ['yes', 'no', 'unknown']), 'v' => $d('mother_treated')])</div></div>
        @endif
        <div class="th-card"><h3><span class="th-dot on">{{ $n++ }}</span> {{ __($program === 'baby' ? 'reg.next_visit' : 'reg.the_treatment') }}</h3>@if (! $c && $program !== 'baby')<p class="mc-mute">@lang('reg.treatment_h')</p>@endif<div class="row" style="margin-top:8px">
            @if ($program !== 'baby')<div class="col-sm-4">@include('registers.partials.f', ['k' => 'treatment_on', 'type' => 'date', 'label' => __('reg.f_treatment_on'), 'v' => $day(optional($c)->treatment_on), 'upto' => $t])</div>
                <div class="col-sm-5">@include('registers.partials.f', ['k' => 'regimen', 'label' => __('reg.f_regimen'), 'v' => optional($c)->regimen, 'max' => 60, 'among' => $F::REGIMENS[$program], 'hint' => $F::REGIMENS[$program][0]])</div>@endif
            <div class="col-sm-3">@include('registers.partials.f', ['k' => 'next_on', 'type' => 'date', 'label' => __('reg.f_next_on'), 'v' => $day(optional($c)->next_on)])</div></div></div>
        <div class="th-card"><h3><span class="th-dot on">{{ $n++ }}</span> @lang('reg.to_find_them')</h3><div class="row" style="margin-top:8px"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'helper_name', 'label' => __('reg.f_helper_name'), 'v' => $d('helper_name') ?: ($program === 'baby' ? optional($mother)->name : ''), 'max' => 120, 'help' => __('reg.helper_h')])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'helper_phone', 'type' => 'tel', 'label' => __('reg.f_helper_phone'), 'v' => $d('helper_phone') ?: ($program === 'baby' ? $R::phone($mother) : ''), 'max' => 40])</div>
            @if ($program === 'tb')<div class="col-sm-12">@include('registers.partials.f', ['k' => 'near', 'label' => __('reg.f_near'), 'v' => $d('near'), 'max' => 120, 'help' => __('reg.near_h')])</div>@endif</div>
            @include('registers.partials.chips', ['k' => 'may_call', 'q' => __('reg.q_may_call'), 'opts' => $w('yn_', ['yes', 'no']), 'v' => $d('may_call'), 'help' => $program === 'tb' ? null : __('reg.may_call_h')])</div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save">@lang('messages.save')</button><a href="{{ url('registers/' . $program . ($c ? '/' . $c->id : '')) }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('registers.partials.js')
@endsection
