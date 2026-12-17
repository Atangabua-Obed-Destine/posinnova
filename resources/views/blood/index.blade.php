@extends('layouts.app')
@section('title', __('blood.menu'))

@section('content')
@include('theatre.partials.style')
@php
    $B = \App\Utils\BloodBank::class;
    $stock = $b['stock'];
    $cells = fn ($g) => ($stock['whole'][$g] ?? 0) + ($stock['red'][$g] ?? 0);
    $other = collect(['plasma', 'platelets'])->filter(fn ($p) => ! empty($stock[$p]));
    $sep = ! empty($stock['red']);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.menu') <small>@lang('blood.sub')</small></h1></section>
<section class="content th-page" id="bl_board">
    @include('blood.partials.tabs', ['on' => 'board'])

    <div class="mc-hd" style="margin-top:4px">@lang('blood.in_stock')</div>
    <div class="bl-grid" id="bl_stock">
        @foreach ($B::GROUPS as $g)
            @php $n = $cells($g); $cls = $n === 0 ? 'zero' : ($n <= $b['min'] ? 'low' : ''); @endphp
            <{{ $work ? 'a' : 'div' }} class="{{ $cls }}" @if ($work) href="{{ url('blood-bank/bags?status=free&group=' . urlencode($g)) }}" @endif><span class="bl-g">{{ $g }}</span><b>{{ $n }}</b><small>{{ $n === 0 ? __('blood.none_left') : ($cls ? __('blood.few_left') : ($sep ? __('blood.of_which_red', ['n' => $stock['red'][$g] ?? 0]) : trans_choice('blood.bag_word', $n))) }}</small></{{ $work ? 'a' : 'div' }}>
        @endforeach
    </div>
    <p class="mc-mute" style="margin-top:6px">@lang('blood.stock_help')</p>
    @foreach ($other as $p)<p><b>{{ __('blood.p_' . $p) }}:</b> @foreach ($stock[$p] as $g => $n){{ $g }} <b>{{ $n }}</b>{{ $loop->last ? '' : ' · ' }}@endforeach</p>@endforeach

    <div class="mc-hd"><i class="fas fa-tint mc-red" aria-hidden="true"></i> @lang('blood.asked_for') ({{ $b['requests']->count() }})</div>
    @forelse ($b['requests'] as $r)@include('blood.partials.request_row')@empty<div class="th-card mc-mute">@lang('blood.none_asked')</div>@endforelse

    @if ($b['out']->isNotEmpty())
        <div class="mc-hd"><i class="fas fa-procedures" aria-hidden="true"></i> @lang('blood.with_patients') ({{ $b['out']->count() }})</div>
        <div class="th-card" id="bl_out">@foreach ($b['out'] as $i)
            <div class="bl-line"><div class="m"><a href="{{ url('blood-bank/requests/' . $i->request_id) }}"><b>{{ optional($i->patient)->name }}</b></a> · {{ $i->bag->number }} <span class="bl-g">{{ $i->bag->blood_group }}</span><div class="mc-mute">{{ collect([optional(optional($i->request->admission)->ward)->name, __('blood.taken_at', ['name' => $i->taken_by, 'time' => $i->out_at->format($i->out_at->isToday() ? 'H:i' : 'd/m H:i')])])->filter()->implode(' · ') }}</div></div>
                <div>@if ($i->status === 'running')<span class="th-tag run">{{ __('blood.runs_since', ['time' => $i->started_at->format('H:i')]) }}</span>@elseif ($i->out_at->lt(now()->subHours(6)))<span class="th-tag urgent">@lang('blood.w_not_written')</span>@else<span class="th-tag">@lang('blood.not_started')</span>@endif</div></div>
        @endforeach</div>
    @endif

    @if ($work)
        @if ($b['past']->isNotEmpty())
            <div class="mc-hd"><i class="fas fa-exclamation-triangle mc-red" aria-hidden="true"></i> @lang('blood.past_title') ({{ $b['past']->count() }})</div>
            <div class="th-card warn" id="bl_past">@foreach ($b['past'] as $g)@include('blood.partials.bag_line')@endforeach
                <button type="button" class="btn btn-danger" style="min-height:42px;margin-top:8px" data-th-post="{{ url('blood-bank/throw-past') }}" data-q="@lang('blood.past_q')">{{ trans_choice('blood.past_go', $b['past']->count(), ['n' => $b['past']->count()]) }}</button></div>
        @endif
        @if ($b['to_test']->isNotEmpty())
            <div class="mc-hd"><i class="fas fa-vial mc-amber" aria-hidden="true"></i> @lang('blood.to_test') ({{ $b['to_test']->count() }})</div>
            <div class="th-card" id="bl_to_test">@foreach ($b['to_test'] as $g)@include('blood.partials.bag_line', ['right' => '<a class="btn btn-primary" href="' . url('blood-bank/bags/' . $g->id) . '#w_test">' . e(__('blood.write_tests')) . '</a>'])@endforeach</div>
        @endif
        @if ($b['call_back']->isNotEmpty())
            <div class="mc-hd"><i class="fas fa-user-clock mc-amber" aria-hidden="true"></i> @lang('blood.call_back') ({{ $b['call_back']->count() }})</div>
            <div class="th-card" id="bl_call"><p class="mc-mute" style="margin:0 0 4px">@lang('blood.call_back_help')</p>@foreach ($b['call_back'] as $d)<div class="bl-line"><div class="m"><a href="{{ url('blood-bank/donors/' . $d->donor_id) }}"><b>{{ $d->donor->name }}</b></a><div class="mc-mute">{{ collect([$d->donor->phone, $d->came_at->format('d/m/Y')])->filter()->implode(' · ') }}</div></div><div class="go"><a class="btn btn-default" href="{{ url('blood-bank/donors/' . $d->donor_id) }}">@lang('wardcare.al_open')</a></div></div>@endforeach</div>
        @endif
        @php $long = $b['held']->filter(fn ($i) => $i->matched_at->lt(now()->subHours($B::HOLD)) || $i->request->status !== 'open'); @endphp
        @if ($long->isNotEmpty())
            <div class="mc-hd"><i class="fas fa-hourglass-half mc-amber" aria-hidden="true"></i> @lang('blood.kept_long') ({{ $long->count() }})</div>
            <div class="th-card" id="bl_long">@foreach ($long as $i)<div class="bl-line"><div class="m"><b>{{ $i->bag->number }}</b> <span class="bl-g">{{ $i->bag->blood_group }}</span> · <a href="{{ url('blood-bank/requests/' . $i->request_id) }}">{{ optional($i->patient)->name }}</a><div class="mc-mute">{{ __('blood.kept_since', ['time' => $i->matched_at->format('d/m H:i')]) }}</div></div><div class="go"><button type="button" class="btn btn-default" data-th-post="{{ url('blood-bank/issues/' . $i->id . '/let-go') }}">@lang('blood.let_go')</button></div></div>@endforeach</div>
        @endif
        @if ($b['soon']->isNotEmpty())
            <div class="mc-hd"><i class="fas fa-calendar-day mc-amber" aria-hidden="true"></i> {{ __('blood.soon_title', ['n' => $B::SOON]) }} ({{ $b['soon']->count() }})</div>
            <div class="th-card" id="bl_soon"><p class="mc-mute" style="margin:0 0 4px">@lang('blood.soon_help')</p>@foreach ($b['soon'] as $g)@include('blood.partials.bag_line')@endforeach</div>
        @endif
    @endif
</section>
@include('blood.partials.js')
@endsection

@section('javascript')
<script>setInterval(function () { if (! document.hidden && ! document.querySelector('.modal.in')) { location.reload(); } }, 150000);</script>
@endsection
