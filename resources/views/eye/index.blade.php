@extends('layouts.app')
@section('title', __('eye.menu'))

@section('content')
@include('acts.style')
@php $E = \App\Utils\EyeCare::class; $w = $E::mayWork(); $u = fn ($x) => url('eyes/' . $x->contact_id); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('eye.menu')</h1></section>
<section class="content th-page rg-page" id="ey_list">
    @include('eye.tabs', ['on' => 'list'])
    <div class="th-card"><label for="ey_find">@lang('eye.find')</label><select id="ey_find" class="form-control ac-find" style="width:100%" data-url="{{ url('eyes/find') }}" data-go="{{ url('eyes') }}/"></select></div>
    @if ($ready->isNotEmpty())<div class="th-card" id="ready"><h3>@lang('eye.h_ready') <span class="mc-mute">{{ $ready->count() }}</span></h3>@foreach ($ready as $x)@include('acts.row', ['p' => $x->patient, 'url' => $u($x), 'sub' => collect([__('eye.ready_since', ['date' => $x->ready_on->format('d/m/Y')]), $x->frame])->filter()->implode(' · '), 'tag' => $x->ready_on->lt(today()->subDays(14)) ? ['urgent', __('eye.not_collected')] : null, 'wa' => $w ? $E::message($x, $clinic, 'ready') : null, 'call' => 1])@endforeach</div>@endif
    @if ($ordered->isNotEmpty())<div class="th-card" id="ordered"><h3>@lang('eye.h_ordered') <span class="mc-mute">{{ $ordered->count() }}</span></h3>@foreach ($ordered as $x)@include('acts.row', ['p' => $x->patient, 'url' => $u($x), 'sub' => collect([$x->due_on ? __('eye.due_is', ['date' => $x->due_on->format('d/m/Y')]) : __('eye.ordered_is', ['date' => $x->ordered_on->format('d/m/Y')]), $x->maker, $x->frame])->filter()->implode(' · '), 'tag' => $x->due_on && $x->due_on->lt(today()) ? ['urgent', __('eye.late')] : null, 'wa' => null, 'call' => 0])@endforeach</div>@endif
    <div class="th-card"><h3>@lang('dental.h_today') <span class="mc-mute">{{ $today->count() }}</span></h3>@forelse ($today as $x)@include('acts.row', ['p' => $x->patient, 'url' => $u($x), 'sub' => null, 'tag' => null, 'wa' => null, 'call' => 0])@empty<p class="mc-mute">@lang('dental.none_today')</p>@endforelse</div>
    @if ($missed->isNotEmpty())<div class="th-card warn" id="missed"><h3>@lang('dental.h_missed') <span class="mc-mute">{{ $missed->count() }}</span></h3>@foreach ($missed as $x)@include('acts.row', ['p' => $x->patient, 'url' => $u($x), 'sub' => __('dental.was_due', ['date' => $x->next_on->format('d/m/Y')]), 'tag' => null, 'wa' => $w ? $E::message($x, $clinic, 'next') : null, 'call' => 1])@endforeach</div>@endif
    <div class="th-card"><h3>@lang('eye.h_recent')</h3>@forelse ($recent as $x)@include('acts.row', ['p' => $x->patient, 'url' => $u($x), 'sub' => $x->seen_on->format('d/m/Y') . ($x->glasses ? ' · ' . __('eye.glasses') : ''), 'tag' => null, 'wa' => null, 'call' => 0])@empty<p class="mc-mute">@lang('eye.none')</p>@endforelse{{ $recent->links() }}</div>
</section>
@include('acts.js')
@endsection
