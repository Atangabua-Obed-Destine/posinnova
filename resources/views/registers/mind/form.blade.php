@extends('layouts.app')
@section('title', __('mind.menu'))

@section('content')
@include('acts.style')
@php $M = \App\Utils\MindCare::class; $w = fn ($l, $pre) => collect($l)->mapWithKeys(fn ($k) => [$k => __($pre . $k)])->all(); $begun = $f && $f->status === 'open'; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __($begun ? 'sickle.change' : 'sickle.new') }}@if ($p) <small>{{ $p->name }}</small>@endif</h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url($begun ? 'registers/mind/' . $f->id : 'registers/mind') }}">&larr; @lang('mind.menu')</a></p>
    @if ($f && $f->status === 'asked')<div class="ac-strip soft"><b>{{ trim((string) optional($f->asker)->user_full_name) }}, {{ optional($f->asked_at)->format('d/m/Y H:i') }}{{ $f->asked_hot ? ' · ' . __('mind.hot') : '' }}</b><div style="white-space:pre-line">{{ $f->asked_why }}</div></div>@endif
    <form class="th-form th-card" id="rm_form" data-url="{{ url($f ? 'registers/mind/' . $f->id : 'registers/mind') }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @if (! $f)@if ($p)<input type="hidden" name="contact_id" value="{{ $p->id }}">@else<div class="form-group" data-f="contact_id"><label for="rs_p">@lang('lang_v1.patient') *</label><select name="contact_id" id="rs_p" class="form-control ac-find" style="width:100%" data-url="{{ url('registers/find-patient') }}"></select><div class="err" role="alert"></div></div>@endif @endif
        @include('registers.partials.chips', ['k' => 'about[]', 'q' => __('mind.f_about'), 'opts' => $w($M::ABOUT, 'mind.ab_'), 'v' => explode(',', (string) optional($f)->about), 'many' => 1, 'plain' => 1, 'need' => 1, 'err_on' => 'about', 'bad' => [], 'good' => [], 'help' => null])
        @include('registers.partials.chips', ['k' => 'came', 'q' => __('mind.f_came'), 'opts' => $w($M::CAME, 'mind.cm_'), 'v' => optional($f)->came ?: ($f && $f->asked_by ? 'doctor' : null), 'many' => 0, 'plain' => 1, 'need' => 0, 'err_on' => null, 'bad' => [], 'good' => [], 'help' => null])
        @include('registers.partials.f', ['k' => 'story', 'label' => __('mind.f_story'), 'type' => 'area', 'max' => 5000, 'need' => 0, 'help' => null, 'hint' => __('mind.f_story_x'), 'unit' => null, 'pre' => 'rs_', 'v' => optional($f)->story, 'rows' => 5])
        @include('registers.partials.f', ['k' => 'medicines', 'label' => __('mind.f_medicines'), 'type' => 'area', 'max' => 500, 'need' => 0, 'help' => null, 'hint' => __('mind.f_medicines_x'), 'unit' => null, 'pre' => 'rs_', 'v' => optional($f)->medicines, 'rows' => 2])
        @include('registers.partials.chips', ['k' => 'reach', 'q' => __('mind.f_reach'), 'opts' => $w($M::REACH, 'mind.rc_'), 'v' => optional($f)->reach, 'many' => 0, 'plain' => 1, 'need' => 1, 'err_on' => null, 'bad' => [], 'good' => [], 'help' => __('mind.f_reach_h')])
        <div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'trusted_name', 'label' => __('mind.f_trusted_name'), 'type' => 'text', 'max' => 120, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'rs_', 'v' => optional($f)->trusted_name])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'trusted_phone', 'label' => __('mind.f_trusted_phone'), 'type' => 'tel', 'max' => 30, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'rs_', 'v' => optional($f)->trusted_phone])</div></div>
        @include('registers.partials.f', ['k' => 'word', 'label' => __('mind.f_word'), 'type' => 'text', 'max' => 200, 'need' => 0, 'help' => __('mind.f_word_h'), 'hint' => __('mind.f_word_x'), 'unit' => null, 'pre' => 'rs_', 'v' => optional($f)->word])
        <label class="bl-pick"><input type="checkbox" name="word_ok" value="1" {{ optional($f)->word ? 'checked' : '' }}><span>@lang('mind.f_word_ok')</span></label>
        @include('registers.partials.f', ['k' => 'next_on', 'label' => __('mind.f_next'), 'type' => 'date', 'max' => 10, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'rs_', 'v' => $f && $f->next_on && $f->next_on->gt(today()) ? $f->next_on->toDateString() : null])
        @include('theatre.partials.ask')
        <button type="submit" class="btn btn-success btn-lg th-save">@lang('messages.save')</button>
    </form>
</section>
@include('acts.js')
@endsection
