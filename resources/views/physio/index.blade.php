@extends('layouts.app')
@section('title', __('physio.menu'))

@section('content')
@include('acts.style')
@php $F = \App\Utils\PhysioCare::class; $w = $F::mayWork(); $sub = fn ($c) => collect([$F::partWords($c), $c->cause ? __('physio.c_' . $c->cause) : null, $c->status === 'asked' ? null : __('physio.n_of', ['n' => $c->n_done, 'of' => $c->planned ?: '–'])])->filter()->implode(' · '); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('physio.menu')</h1></section>
<section class="content th-page rg-page" id="ph_list">
    @include('physio.tabs', ['on' => 'list'])
    @if ($asked->isNotEmpty())<div class="th-card now"><h3>@lang('physio.h_asked') <span class="mc-mute">{{ $asked->count() }}</span></h3>@foreach ($asked as $c)@include('acts.row', ['p' => $c->patient, 'url' => url('physio/' . $c->id), 'sub' => $sub($c) . ' · ' . $F::askedBy($c) . ', ' . $c->created_at->format('d/m/Y'), 'tag' => null, 'wa' => null])@endforeach</div>@endif
    <div class="th-card"><h3>@lang('dental.h_today') <span class="mc-mute">{{ $today->count() }}</span></h3>@forelse ($today as $c)@include('acts.row', ['p' => $c->patient, 'url' => url('physio/' . $c->id), 'sub' => $sub($c), 'tag' => null, 'wa' => null])@empty<p class="mc-mute">@lang('dental.none_today')</p>@endforelse</div>
    @if ($missed->isNotEmpty())<div class="th-card warn" id="missed"><h3>@lang('dental.h_missed') <span class="mc-mute">{{ $missed->count() }}</span></h3>@foreach ($missed as $c)@include('acts.row', ['p' => $c->patient, 'url' => url('physio/' . $c->id), 'sub' => __('dental.was_due', ['date' => $c->next_on->format('d/m/Y')]) . ' · ' . $sub($c), 'tag' => null, 'wa' => $w ? $F::reminder($c, $clinic) : null, 'call' => 1])@endforeach</div>@endif
    <div class="th-card"><h3>@lang('physio.h_others') <span class="mc-mute">{{ $others->count() }}</span></h3>@forelse ($others as $c)@include('acts.row', ['p' => $c->patient, 'url' => url('physio/' . $c->id), 'sub' => $sub($c), 'tag' => $c->next_on && $c->next_on->gt(today()) ? ['', $c->next_on->format('d/m/Y')] : ['urgent', __('physio.no_day')], 'wa' => null])@empty<p class="mc-mute">@lang('physio.none')</p>@endforelse</div>
    @if ($ended->isNotEmpty())<div class="th-card"><details><summary>@lang('physio.h_ended')</summary>@foreach ($ended as $c)@include('acts.row', ['p' => $c->patient, 'url' => url('physio/' . $c->id), 'sub' => $sub($c) . ' · ' . $c->ended_on->format('d/m/Y'), 'tag' => [in_array($c->outcome, ['reached', 'better'], true) ? 'ok' : '', __('physio.o_' . $c->outcome)], 'wa' => null])@endforeach</details></div>@endif
</section>
@include('acts.js')
@endsection
