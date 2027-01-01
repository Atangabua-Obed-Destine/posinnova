@extends('layouts.app')
@section('title', __('mind.menu'))

@section('content')
@include('acts.style')
@php $M = \App\Utils\MindCare::class; $u = fn ($f) => url('registers/mind/' . $f->id); $tag = fn ($f) => $f->risk === 'now' ? ['urgent', __('mind.rk_now')] : ($f->risk === 'some' ? ['', __('mind.rk_some')] : null); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('mind.menu')</h1></section>
<section class="content th-page rg-page" id="rm_board">
    @include('registers.mind.tabs', ['on' => 'board'])
    @if ($asked->isNotEmpty())<div class="th-card now" id="asked"><h3>@lang('mind.h_asked_t') <span class="mc-mute">{{ $asked->count() }}</span></h3>@foreach ($asked as $f)@include('acts.row', ['p' => $f->patient, 'url' => $u($f), 'sub' => trim((string) optional($f->asker)->user_full_name) . ', ' . optional($f->asked_at)->format('d/m/Y H:i') . ': ' . $f->asked_why, 'tag' => $f->asked_hot ? ['urgent', __('mind.hot')] : null, 'wa' => null, 'call' => 0])@endforeach</div>@endif
    <div class="th-card"><h3>@lang('dental.h_today') <span class="mc-mute">{{ $today->count() }}</span></h3>@forelse ($today as $f)@include('acts.row', ['p' => $f->patient, 'url' => $u($f), 'sub' => $f->number . ' · ' . $M::aboutWords($f), 'tag' => $tag($f), 'wa' => null, 'call' => 0])@empty<p class="mc-mute">@lang('dental.none_today')</p>@endforelse</div>
    @if ($late->isNotEmpty())<div class="th-card warn" id="late"><h3>@lang('dental.h_missed') <span class="mc-mute">{{ $late->count() }}</span></h3>@foreach ($late as $f)@php $d = $M::dial($f); @endphp<div class="bl-line"><div class="m"><a href="{{ $u($f) }}"><b>{{ $f->patient->name }}</b></a> @if ($t = $tag($f))<span class="th-tag {{ $t[0] }}">{{ $t[1] }}</span>@endif<div>{{ __('dental.was_due', ['date' => $f->next_on->format('d/m/Y')]) }} · {{ __('mind.rc_' . $f->reach) }}{{ $d && $d[1] ? ': ' . $d[1] : '' }}</div></div><div class="go">@if ($wa = $M::reminder($f, $clinic))<a class="btn btn-default" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" style="color:#15803d" aria-hidden="true"></i> @lang('dental.remind')</a>@endif @if ($d)<a class="btn btn-default" href="tel:{{ $d[0] }}"><i class="fas fa-phone" aria-hidden="true"></i> @lang('dental.call')</a>@endif<a class="btn btn-primary" href="{{ $u($f) }}">@lang('wardcare.al_open')</a></div></div>@endforeach</div>@endif
</section>
@include('acts.js')
@endsection
