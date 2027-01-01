@extends('layouts.app')
@section('title', __('icu.begin'))

@section('content')
@include('icu.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $a->patient->name }} <small>{{ \App\Utils\Registers::line($a->patient, false) }}</small></h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url('admissions/' . $a->id) }}">&larr; @lang('icu.the_stay')</a></p>
    <div class="th-card"><h3>@lang('icu.begin')</h3><p class="mc-mute">@lang('icu.begin_h')</p>
        <form class="th-form" id="ic_begin" data-url="{{ url('icu/new/' . $a->id) }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            @include('icu.goals', ['s' => $s, 'pre' => 'ig_'])
            @include('theatre.partials.ask')
            <button type="submit" class="btn btn-primary th-save" style="min-height:46px">@lang('icu.begin')</button></form></div>
</section>
@include('acts.js')
@endsection
