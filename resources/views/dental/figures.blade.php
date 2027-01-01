@extends('layouts.app')
@section('title', __('dental.menu') . ' · ' . __('reg.figures'))

@section('content')
@include('acts.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('dental.menu') <small>@lang('reg.figures')</small></h1></section>
<section class="content th-page rg-page">
    @include('dental.tabs', ['on' => 'figures'])@include('acts.period')
    <div class="mc-figs">@foreach (['patients', 'new', 'visits', 'out', 'out_milk', 'numb'] as $k)<div><small>{{ __('dental.fg_' . $k) }}</small><b>{{ $x[$k] + 0 }}</b></div>@endforeach</div>
    <div class="th-card rg-tbl"><h3>@lang('dental.fg_acts')</h3><table class="th-tbl"><thead><tr><th>@lang('dental.treatment')</th><th>@lang('dental.fg_n')</th>@if ($money)<th>@lang('dental.fg_billed')</th>@endif</tr></thead><tbody>@forelse ($x['acts'] as $a)<tr><td>{{ $a['name'] }}</td><td>{{ $a['n'] }}</td>@if ($money)<td>{{ \App\Utils\ActBill::money($a['amount']) }}</td>@endif</tr>@empty<tr><td colspan="3">@lang('reg.nothing')</td></tr>@endforelse</tbody></table></div>
    @if ($x['by'])<div class="th-card rg-tbl"><h3>@lang('dental.fg_by')</h3><table class="th-tbl"><tbody>@foreach ($x['by'] as $a)<tr><td>{{ $a['name'] }}</td><td>{{ $a['n'] }}</td></tr>@endforeach</tbody></table></div>@endif
</section>
@endsection
