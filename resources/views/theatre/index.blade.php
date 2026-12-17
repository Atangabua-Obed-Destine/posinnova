@extends('layouts.app')
@section('title', __('lang_v1.theatre'))

@section('content')
@include('theatre.partials.style')
@php
    $S = \App\Utils\TheatreSafety::class;
    $list = $p['list'];
    $d = $day->copy()->locale(app()->getLocale());
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.theatre') <small>@lang('theatre.sub')</small></h1></section>
<section class="content th-page" id="th_day">
    @include('theatre.partials.tabs', ['on' => 'day'])
    <div class="th-bar no-print">
        <a class="btn btn-default" href="{{ url('theatre?day=' . $day->copy()->subDay()->toDateString()) }}" aria-label="@lang('theatre.day_before')" title="@lang('theatre.day_before')"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
        <b style="font-size:17px;text-transform:capitalize">{{ $d->isoFormat('dddd D MMMM YYYY') }}</b>
        <a class="btn btn-default" href="{{ url('theatre?day=' . $day->copy()->addDay()->toDateString()) }}" aria-label="@lang('theatre.day_after')" title="@lang('theatre.day_after')"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
        @if (! $day->isToday())<a class="btn btn-default" href="{{ url('theatre') }}">@lang('theatre.today')</a>@endif
        <a class="btn btn-default push" target="_blank" href="{{ url('theatre/print?day=' . $day->toDateString()) }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('theatre.print_day')</a>
    </div>
    @if ($list->isNotEmpty())
        <div class="mc-figs">
            <div><small>@lang('theatre.n_planned')</small><b>{{ $list->where('status', 'scheduled')->count() }}</b></div>
            <div><small>@lang('theatre.n_now')</small><b>{{ $list->where('status', 'in_progress')->count() }}</b></div>
            <div><small>@lang('theatre.n_done')</small><b>{{ $list->where('status', 'completed')->count() }}</b></div>
        </div>
    @else
        <div class="th-card text-center" style="padding:34px"><b>@lang('theatre.no_op')</b></div>
    @endif
    @foreach ($list as $b)@include('theatre.partials.row')@endforeach

    @if ($p['left']->isNotEmpty())
        <div class="mc-hd"><i class="fas fa-history mc-amber" aria-hidden="true"></i> @lang('theatre.not_done') ({{ $p['left']->count() }})</div>
        <p class="mc-mute">@lang('theatre.not_done_help')</p>
        @foreach ($p['left'] as $b)@include('theatre.partials.row', ['dated' => true])@endforeach
    @endif
</section>
@endsection

@section('javascript')
<script>setInterval(function () { if (! document.hidden) { location.reload(); } }, 150000);</script>
@endsection
