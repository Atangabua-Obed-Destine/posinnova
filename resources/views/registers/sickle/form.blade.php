@extends('layouts.app')
@section('title', __('sickle.menu'))

@section('content')
@include('acts.style')
@php $S = \App\Utils\SickleCare::class; $w = fn ($l, $pre) => collect($l)->mapWithKeys(fn ($k) => [$k => __($pre . $k)])->all(); $up = today()->toDateString(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __($f ? 'sickle.change' : 'sickle.new') }}@if ($p) <small>{{ $p->name }}</small>@endif</h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url($f ? 'registers/sickle/' . $f->id : 'registers/sickle') }}">&larr; @lang('sickle.menu')</a></p>
    <form class="th-form th-card" id="rs_form" data-url="{{ url($f ? 'registers/sickle/' . $f->id : 'registers/sickle') }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @if (! $f)@if ($p)<input type="hidden" name="contact_id" value="{{ $p->id }}">@else<div class="form-group" data-f="contact_id"><label for="rs_p">@lang('lang_v1.patient') *</label><select name="contact_id" id="rs_p" class="form-control ac-find" style="width:100%" data-url="{{ url('registers/find-patient') }}"></select><div class="err" role="alert"></div></div>@endif @endif
        @include('registers.partials.chips', ['k' => 'genotype', 'q' => __('sickle.f_type'), 'opts' => $w($S::TYPES, 'sickle.t_'), 'v' => optional($f)->genotype, 'many' => 0, 'plain' => 1, 'need' => 1, 'err_on' => null, 'bad' => [], 'good' => [], 'help' => null])
        @include('registers.partials.chips', ['k' => 'known', 'q' => __('sickle.f_sure'), 'opts' => $w($S::SURE, 'sickle.su_'), 'v' => optional($f)->sure, 'many' => 0, 'plain' => 1, 'need' => 1, 'err_on' => null, 'bad' => [], 'good' => [], 'help' => null])
        @include('registers.partials.f', ['k' => 'sure_on', 'label' => __('sickle.f_sure_on'), 'type' => 'date', 'max' => 10, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'rs_', 'v' => optional(optional($f)->sure_on)->toDateString(), 'upto' => $up])
        <div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'usual_hb', 'label' => __('sickle.f_usual_hb'), 'type' => 'number', 'max' => 9, 'need' => 0, 'help' => null, 'hint' => '7,5', 'unit' => 'g/dl', 'pre' => 'rs_', 'v' => $f && $f->usual_hb ? $f->usual_hb + 0 : null])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'usual_spleen', 'label' => __('sickle.f_usual_spleen'), 'type' => 'number', 'max' => 9, 'need' => 0, 'help' => null, 'hint' => '0', 'unit' => 'cm', 'pre' => 'rs_', 'v' => optional($f)->usual_spleen])</div></div>
        <p class="mc-mute" style="margin-top:-6px">@lang('sickle.usual_h')</p>
        @include('registers.partials.chips', ['k' => 'had[]', 'q' => __('sickle.f_had'), 'opts' => $w(array_values(array_diff($S::HAD, $p && \App\Utils\Registers::sex($p) === 'F' ? ['priapism'] : [])), 'sickle.h_'), 'v' => explode(',', (string) optional($f)->had), 'many' => 1, 'plain' => 1, 'need' => 0, 'err_on' => 'had', 'bad' => [], 'good' => [], 'help' => null])
        @include('registers.partials.chips', ['k' => 'takes[]', 'q' => __('sickle.f_takes'), 'opts' => $w($S::TAKES, 'sickle.tk_'), 'v' => explode(',', (string) optional($f)->takes), 'many' => 1, 'plain' => 1, 'need' => 0, 'err_on' => 'takes', 'bad' => [], 'good' => [], 'help' => null])
        <div data-if="takes[]=hu"><div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'hu_mg', 'label' => __('sickle.f_hu_mg'), 'type' => 'number', 'max' => 9, 'need' => 0, 'help' => null, 'hint' => '500', 'unit' => 'mg', 'pre' => 'rs_', 'v' => optional($f)->hu_mg])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'hu_since', 'label' => __('sickle.f_hu_since'), 'type' => 'date', 'max' => 10, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'rs_', 'v' => optional(optional($f)->hu_since)->toDateString(), 'upto' => $up])</div></div></div>
        @include('registers.partials.f', ['k' => 'helps', 'label' => __('sickle.f_helps'), 'type' => 'area', 'max' => 300, 'need' => 0, 'help' => null, 'hint' => __('sickle.f_helps_x'), 'unit' => null, 'pre' => 'rs_', 'v' => optional($f)->helps, 'rows' => 2])
        @include('registers.partials.f', ['k' => 'family', 'label' => __('sickle.f_family'), 'type' => 'area', 'max' => 300, 'need' => 0, 'help' => null, 'hint' => __('sickle.f_family_x'), 'unit' => null, 'pre' => 'rs_', 'v' => optional($f)->family, 'rows' => 2])
        @include('registers.partials.f', ['k' => 'next_on', 'label' => __('sickle.f_next'), 'type' => 'date', 'max' => 10, 'need' => 0, 'help' => $p ? trans_choice('sickle.every', $S::every(\App\Utils\Registers::age($p)), ['n' => $S::every(\App\Utils\Registers::age($p))]) : null, 'hint' => '', 'unit' => null, 'pre' => 'rs_', 'v' => $f && $f->next_on && $f->next_on->gt(today()) ? $f->next_on->toDateString() : null])
        @include('theatre.partials.ask')
        <button type="submit" class="btn btn-success btn-lg th-save">@lang('messages.save')</button>
    </form>
</section>
@include('acts.js')
@endsection
