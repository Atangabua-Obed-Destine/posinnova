@extends('layouts.app')
@section('title', __('dental.menu'))

@section('content')
@include('acts.style')
@php $D = \App\Utils\DentalCare::class; $w = $D::mayWork(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('dental.menu')</h1></section>
<section class="content th-page rg-page" id="dn_list">
    @include('dental.tabs', ['on' => 'list'])
    <div class="th-card"><label for="dn_find">@lang('dental.find')</label><select id="dn_find" class="form-control ac-find" style="width:100%" data-url="{{ url('dental/find') }}" data-go="{{ url('dental') }}/"></select></div>
    <div class="th-card"><h3>@lang('dental.h_today') <span class="mc-mute">{{ $today->count() }}</span></h3>
        @forelse ($today as $f)@include('acts.row', ['p' => $f->patient, 'url' => url('dental/' . $f->contact_id), 'sub' => $f->next_why, 'tag' => null, 'wa' => null])@empty<p class="mc-mute">@lang('dental.none_today')</p>@endforelse</div>
    @if ($missed->isNotEmpty())<div class="th-card warn" id="missed"><h3>@lang('dental.h_missed') <span class="mc-mute">{{ $missed->count() }}</span></h3>
        @foreach ($missed as $f)@include('acts.row', ['p' => $f->patient, 'url' => url('dental/' . $f->contact_id), 'sub' => collect([__('dental.was_due', ['date' => $f->next_on->format('d/m/Y')]), $f->next_why])->filter()->implode(' · '), 'tag' => null, 'wa' => $w ? $D::reminder($f, $clinic) : null, 'call' => 1])@endforeach</div>@endif
    <div class="th-card"><h3>@lang('dental.h_waiting') <span class="mc-mute">{{ $waiting->count() }}</span></h3>
        @forelse ($waiting as $x)@include('acts.row', ['p' => $x['patient'], 'url' => url('dental/' . $x['patient']->id), 'sub' => $x['what'] . ($x['n'] > 3 ? ' …' : ''), 'tag' => $x['paid'] ? ['ok', __('dental.p_paid')] : null, 'wa' => null])@empty<p class="mc-mute">@lang('dental.none_waiting')</p>@endforelse</div>
</section>
@include('acts.js')
@endsection
