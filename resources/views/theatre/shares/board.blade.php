@extends('layouts.app')
@section('title', __('opshare.title'))

@section('content')
@include('theatre.partials.style')
@include('theatre.shares.style')
@php $S = \App\Utils\StaffShares::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('opshare.title') <small>@lang('opshare.sub')</small></h1></section>
<section class="content th-page" id="ss_board">
    @if (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'shares'])@endif
    @include('theatre.shares.month', ['to' => 'theatre/shares'])
    <div class="ss-figs">
        <div class="due"><b id="ss_left">{{ $S::money($sum('left')) }}</b>@lang('opshare.left')</div>
        <div><b>{{ $S::money($sum('earned')) }}</b>@lang('opshare.earned')</div>
        <div><b>{{ $S::money($sum('paid')) }}</b>@lang('opshare.paid')</div>
        @if ($sum('wait') > 0)<div><b>{{ $S::money($sum('wait')) }}</b>@lang('opshare.wait')</div>@endif
    </div>
    @forelse ($people as $p)
        <a class="th-row {{ $p['left'] > 0 ? 'run' : 'ok' }}" href="{{ url('theatre/shares/' . $p['key']) }}?month={{ $m->format('Y-m') }}">
            <div class="m"><div class="th-op">{{ $p['who'] }}</div><div class="mc-mute">{{ trans_choice('opshare.operations', $p['n'], ['n' => $p['n']]) }}@if ($p['earned'] > 0) · @lang('opshare.earned'): {{ $S::money($p['earned']) }}@endif</div>
                @if ($p['wait'] > 0)<div class="mc-amber">@lang('opshare.wait'): {{ $S::money($p['wait']) }}</div>@endif</div>
            <div class="x">@if ($p['left'] > 0)<b style="font-size:18px">{{ $S::money($p['left']) }}</b><div class="mc-mute">@lang('opshare.state_due')</div>@else<span class="{{ $p['wait'] > 0 ? 'mc-amber' : 'mc-green' }}" style="font-weight:600">{{ __($p['wait'] > 0 ? 'opshare.state_wait' : 'opshare.state_paid') }}</span>@endif</div>
        </a>
    @empty
        <div class="th-card"><b>@lang('opshare.none')</b><p class="mc-mute">@lang('opshare.none_h')</p></div>
    @endforelse
    <div class="th-card" style="margin-top:16px">
        <div class="th-bar" style="margin:0"><a href="{{ url('theatre/shares/rules') }}" class="btn btn-default" id="ss_rules"><i class="fas fa-sliders-h" aria-hidden="true"></i> @lang('opshare.rules_go')</a>
            <button type="button" class="btn btn-default" id="ss_work" data-th-post="{{ url('theatre/shares/work-out') }}?month={{ $m->format('Y-m') }}"><i class="fas fa-redo" aria-hidden="true"></i> @lang('opshare.work_out')</button></div>
        <p class="mc-mute">@lang('opshare.work_out_h')</p>
    </div>
</section>
@include('theatre.partials.js')
@endsection
