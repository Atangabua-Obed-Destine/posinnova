@extends('layouts.app')
@section('title', __('mind.ask'))

@section('content')
@include('acts.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('mind.ask')@if ($p) <small>{{ $p->name }}</small>@endif</h1></section>
<section class="content th-page rg-page">
    @if ($p)<p><a href="{{ url('patients/' . $p->id) }}">&larr; @lang('dental.the_file')</a></p>@endif
    <form class="th-form th-card" id="rm_ask" data-url="{{ url('registers/mind/ask') }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <p class="mc-mute">@lang('mind.ask_h')</p>@if ($p)<input type="hidden" name="contact_id" value="{{ $p->id }}">@else<p>@lang('reg.e_patient')</p>@endif
        @include('registers.partials.f', ['k' => 'asked_why', 'label' => __('mind.f_asked_why'), 'type' => 'area', 'max' => 500, 'need' => 1, 'help' => null, 'hint' => __('mind.f_asked_why_x'), 'unit' => null, 'pre' => 'rs_', 'v' => null, 'rows' => 4])
        <label class="bl-pick"><input type="checkbox" name="asked_hot" value="1"><span>@lang('mind.f_hot')</span></label><p class="help-block">@lang('mind.f_hot_h')</p>
        @include('theatre.partials.ask')
        @if ($p)<button type="submit" class="btn btn-success btn-lg th-save">@lang('mind.send')</button>@endif
    </form>
</section>
@include('acts.js')
@endsection
