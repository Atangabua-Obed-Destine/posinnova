@extends('layouts.app')
@section('title', __('reg.did_not_come'))

@section('content')
@include('theatre.partials.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('reg.r_name_vaccine') <small>@lang('reg.did_not_come')</small></h1></section>
<section class="content th-page" id="vac_late">
    @include('registers.vaccine.tabs', ['on' => 'late'])
    <p class="mc-mute">@lang('reg.vac_late_h')</p>
    <div class="th-card">@forelse ($lines as $x)@include('registers.vaccine.line', ['x' => $x, 'late' => 1, 'call' => 1])@empty<p class="text-center" style="padding:24px;margin:0"><b>@lang('reg.nobody_late')</b></p>@endforelse</div>{{ $list->links() }}
</section>
@include('registers.vaccine.new')
@include('registers.partials.js')
@endsection
