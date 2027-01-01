@extends('layouts.app')
@section('title', __('icu.menu'))

@section('content')
@include('icu.style')
@php $I = \App\Utils\IntensiveCare::class; $R = \App\Utils\Registers::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('icu.menu')</h1></section>
<section class="content th-page rg-page" id="ic_board">
    @forelse ($board as $x)@php $s = $x['s']; $h = $x['last']; $v = optional($h)->vital; @endphp
    <div class="th-card {{ $x['bad'] ? 'now' : ($x['late'] ? 'warn' : '') }}"><h3><a href="{{ url('icu/' . $s->id) }}">{{ $s->patient->name }}</a> <span class="mc-mute">{{ collect([$R::line($s->patient, false), optional($s->admission->ward)->name, optional($s->admission->bed)->bed_number])->filter()->implode(' · ') }}</span><span class="go"><a class="btn btn-primary" href="{{ url('icu/' . $s->id) }}">@lang('icu.open')</a></span></h3>
        <div>{{ $s->reason }}</div>
        @if ($h)<div style="margin-top:4px"><b>{{ $h->at->format($h->at->isToday() ? 'H:i' : 'd/m H:i') }}</b> {{ collect([$v && $v->bp_systolic ? $v->bp_systolic . '/' . $v->bp_diastolic : null, $h->map ? __('icu.r_map') . ' ' . $h->map : null, $v && $v->pulse ? __('icu.r_pulse') . ' ' . $v->pulse : null, $v && $v->spo2 ? 'SpO2 ' . $v->spo2 . ' %' : null, $h->mode ? __('icu.m_' . $h->mode) : null])->filter()->implode(' · ') }}</div>@else<div class="mc-mute">@lang('icu.nothing_yet')</div>@endif
        @if ($x['bad'])<ul class="ic-bad">@foreach ($x['bad'] as $t)<li>{{ $t }}</li>@endforeach</ul>@endif
        <div style="margin-top:4px">@if ($x['late'])<span class="th-tag urgent">{{ __('icu.late', ['time' => $x['due']->format('H:i')]) }}</span>@else<span class="mc-mute">{{ __('icu.next_at', ['time' => $x['due']->format('H:i')]) }}</span>@endif @if (! $x['day'] && now()->hour >= 12)<span class="th-tag">@lang('icu.day_missing')</span>@endif</div></div>
    @empty<div class="th-card"><p class="mc-mute">@lang('icu.nobody')</p></div>@endforelse
    <div class="th-card" id="ic_fig"><h3>@lang('icu.h_numbers')</h3>@include('acts.period')
        <div class="ic-now" style="margin-top:8px">@foreach (['all', 'air', 'days', 'died', 'pulled'] as $k)<div><b>{{ $fig[$k] ?? '–' }}{{ $k === 'died' && $fig['ended'] ? ' / ' . $fig['ended'] : '' }}</b><span>{{ __('icu.n_fig_' . $k) }}</span></div>@endforeach</div></div>
    @if ($past->count())<div class="th-card"><h3>@lang('icu.h_past')</h3>@foreach ($past as $s)<div class="bl-line"><div class="m"><a href="{{ url('icu/' . $s->id) }}"><b>{{ $s->patient->name }}</b></a> <span class="mc-mute">{{ $s->started_at->format('d/m/Y H:i') }} → {{ $s->ended_at->format('d/m/Y H:i') }}</span><div>{{ $s->reason }} · {{ __('icu.en_' . $s->end_why) }}</div></div></div>@endforeach{{ $past->links() }}</div>@endif
</section>
@include('acts.js')
@endsection
