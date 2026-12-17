@extends('layouts.app')
@section('title', __('reg.r_name_vaccine'))

@section('content')
@include('theatre.partials.style')
@php $R = \App\Utils\Registers::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('reg.r_name_vaccine') <small>@lang('reg.tab_people')</small></h1></section>
<section class="content th-page">
    @include('registers.vaccine.tabs', ['on' => 'all'])
    <form method="GET" class="th-bar no-print"><input type="search" name="q" value="{{ $q }}" class="form-control" style="width:300px;max-width:100%;min-height:42px" placeholder="@lang('reg.vac_search')" aria-label="@lang('reg.vac_search')"><button class="btn btn-default">@lang('blood.search')</button></form>
    <div class="th-card">
        @forelse ($list as $x)<div class="bl-line"><div class="m"><a href="{{ url('registers/vaccines/card/' . $x->contact_id) }}"><b>{{ optional($x->patient)->name }}</b></a> <span class="mc-mute">{{ $R::line($x->patient) }}{{ $x->guardian ? ' · ' . $x->guardian : '' }}{{ $x->card_no ? ' · ' . $x->card_no : '' }}</span>
            <div>@if ($x->closed_on){{ __('reg.cl_' . $x->closed_why) }} · {{ $x->closed_on->format('d/m/Y') }}@elseif ($x->next_on)<span class="{{ $x->next_on->lt(today()->subDays(14)) ? 'mc-red' : '' }}">{{ $x->next_on->lte(today()) ? __('reg.since_day', ['date' => $x->next_on->format('d/m/Y')]) : __('reg.next_is', ['date' => $x->next_on->format('d/m/Y')]) }}</span>@else<span class="mc-green">@lang('reg.nothing_due')</span>@endif</div></div></div>
        @empty<p class="text-center" style="padding:24px;margin:0"><b>@lang('reg.nothing')</b></p>@endforelse</div>{{ $list->links() }}
</section>
@include('registers.vaccine.new')
@include('registers.partials.js')
@endsection
