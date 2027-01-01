@extends('layouts.app')
@section('title', __('eye.menu') . ' · ' . __('reg.figures'))

@section('content')
@include('acts.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('eye.menu') <small>@lang('reg.figures')</small></h1></section>
<section class="content th-page rg-page">
    @include('eye.tabs', ['on' => 'figures'])@include('acts.period')
    <div class="mc-figs">@foreach ($x as $k => $n)<div><small>{{ __('eye.fg_' . $k) }}</small><b>{{ $n }}</b></div>@endforeach</div>
    <p class="mc-mute" style="margin-top:10px">@lang('eye.fg_note')</p>
</section>
@endsection
