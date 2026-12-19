@extends('layouts.app')
@section('title', __('resus.title'))
@php($NR = \App\Utils\NewbornResus::class)

@section('content')
@include('maternity.labour.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('resus.title')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('resus.sub')</small></h1>
</section>
<section class="content" id="rs_list">
    <div class="lb-sec">
        <p style="margin:0 0 8px">{{ __('resus.month_line', ['helped' => $month['helped'], 'golden' => $month['golden'], 'bag' => $month['bag'], 'lived' => $month['lived'], 'died' => $month['died']]) }}</p>
        @if ($NR::mayRecord(auth()->user()))
            <div class="lb-btns" style="margin-bottom:8px"><a class="btn btn-primary" id="rs_new" href="{{ url('newborn-resus/create') }}"><i class="fa fa-plus"></i> @lang('resus.new')</a></div>
        @endif
        <p class="text-muted" style="margin:0 0 6px">@lang('resus.list_help')</p>
    </div>
    @forelse ($rows as $r)
        <div class="lb-card {{ $r->struck_at ? '' : ($r->outcome === 'died' ? 'danger' : ($r->outcome === 'breathing' ? '' : 'warn')) }}">
            <h3><a href="{{ url('newborn-resus/' . $r->id) }}">{{ optional($r->mother)->name }}</a> <small>{{ $r->born_at->format('d/m/Y H:i') }}</small></h3>
            <p class="lb-meta">@if ($r->struck_at)<s>@endif{{ __('resus.o_' . $r->outcome) }}@if ($r->vent_s !== null) · {{ __('resus.bag_at', ['t' => $NR::clock($r->vent_s)]) }}@endif
                @if ($r->apgar_5 !== null) · Apgar 5 min: {{ $r->apgar_5 }}@endif · {{ optional($r->doneBy)->user_full_name }}@if ($r->struck_at)</s> · @lang('resus.struck_short')@endif</p>
        </div>
    @empty
        <div class="lb-card"><p class="lb-meta">@lang('resus.none')</p></div>
    @endforelse
</section>
@endsection
