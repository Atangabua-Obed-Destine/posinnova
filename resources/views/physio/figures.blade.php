@extends('layouts.app')
@section('title', __('physio.menu') . ' · ' . __('reg.figures'))

@section('content')
@include('acts.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('physio.menu') <small>@lang('reg.figures')</small></h1></section>
<section class="content th-page rg-page">
    @include('physio.tabs', ['on' => 'figures'])@include('acts.period')
    <div class="mc-figs">@foreach (['sessions', 'patients', 'begun', 'ended'] as $k)<div><small>{{ __('physio.fg_' . $k) }}</small><b>{{ $x[$k] }}</b></div>@endforeach</div>
    @foreach (['causes', 'outcomes', 'by'] as $k)@if ($x[$k])<div class="th-card rg-tbl"><h3>{{ __('physio.fg_' . $k) }}</h3><table class="th-tbl"><tbody>@foreach ($x[$k] as $a)<tr><td>{{ $a['name'] }}</td><td>{{ $a['n'] }}</td></tr>@endforeach</tbody></table></div>@endif @endforeach
</section>
@endsection
