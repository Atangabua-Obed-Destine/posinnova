@extends('layouts.app')
@section('title', __('oxygen.title'))

@section('content')
@include('oxygen.style')
@php $O = \App\Utils\OxygenCare::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('oxygen.title') <small>@lang('oxygen.sub')</small></h1></section>
<section class="content th-page" id="ox_board">
    @include('oxygen.tabs', ['on' => 'board'])
    @if (! $used)
        <div class="th-card" id="ox_empty"><b>@lang('oxygen.begin')</b><p>@lang('oxygen.begin_h')</p>@if ($O::mayKeep())<p><a class="btn btn-success" style="min-height:44px" href="{{ url('oxygen/bottles') }}"><i class="fas fa-plus" aria-hidden="true"></i> @lang('oxygen.begin_do')</a></p>@endif</div>
    @else
        @include('oxygen.left', ['n' => count($list)])
        @if ($O::mayGive())<div class="th-bar"><button type="button" class="btn btn-success ox-w" id="ox_new" data-th-open="ox_start" data-url="{{ url('oxygen/start') }}" data-v="{{ json_encode(['key' => '', 'ward' => 0, 'who' => '', 'goal' => '']) }}"><i class="fas fa-plus" aria-hidden="true"></i> @lang('oxygen.do_start_who')</button></div>@endif
        @forelse ($list as $x)@include('oxygen.row', ['c' => $x['c'], 's' => $x['s'], 'board' => 1])@empty<div class="th-card mc-mute" id="ox_none">@lang('oxygen.nobody')</div>@endforelse
        <p class="mc-mute"><small>{{ __('oxygen.how') }} {{ __('medchart.updated', ['time' => now()->format('H:i')]) }}</small></p>
    @endif
</section>
@if ($O::mayGive() && $used)@include('oxygen.windows', ['care' => $O::inCare($bid)])@endif
@include('theatre.partials.js')
@endsection

@section('javascript')
<script>setInterval(function () { if (! document.hidden && ! document.querySelector('.modal.in')) { location.reload(); } }, 180000);</script>
@endsection
