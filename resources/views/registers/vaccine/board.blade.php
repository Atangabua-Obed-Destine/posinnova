@extends('layouts.app')
@section('title', __('reg.r_name_vaccine'))

@section('content')
@include('theatre.partials.style')
@php $V = \App\Utils\Vaccines::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('reg.r_name_vaccine')</h1></section>
<section class="content th-page" id="vac_board">
    @include('registers.vaccine.tabs', ['on' => 'board'])
    <div class="th-card now"><div class="form-group" style="margin:0"><label for="vac_find">@lang('reg.vac_find')</label><select id="vac_find" class="form-control rg-find" data-go="{{ url('registers/vaccines/card') }}/" style="width:100%"></select><p class="help-block" style="margin-bottom:0">@lang('reg.vac_find_h')</p></div></div>
    <div class="mc-figs">
        <div><small>@lang('reg.vac_today')</small><b>{{ $b['today'] }}</b></div><div><small>@lang('reg.vac_due')</small><b>{{ $b['due']->count() }}</b></div>
        <div><small>@lang('reg.fg_late')</small><b class="{{ $b['late'] ? 'mc-red' : '' }}">{{ $b['late'] }}</b></div><div><small>@lang('reg.vac_files')</small><b>{{ $b['files'] }}</b></div>
    </div>
    @if ($b['alerts'])<div class="th-card warn" id="vac_alerts"><h3>@lang('reg.batch_look')</h3>@foreach ($b['alerts'] as $a)<div class="{{ $a['past'] ? 'mc-red' : '' }}">{{ $V::name($a['b']->vaccine) }} · {{ $a['b']->number }}: {{ __($a['past'] ? 'reg.batch_past' : 'reg.batch_ends', ['date' => $a['b']->expires_on->format('d/m/Y')]) }}</div>@endforeach<p style="margin:8px 0 0"><a class="btn btn-default" href="{{ url('registers/vaccines/stock') }}">@lang('reg.tab_stock')</a></p></div>@endif
    @if ($b['due']->isNotEmpty())<div class="th-card" id="vac_due"><h3>@lang('reg.vac_due') <span class="th-sub">@lang('reg.vac_due_h')</span></h3>@foreach ($b['due'] as $x)@include('registers.vaccine.line', ['x' => $x, 'late' => 0, 'call' => 0])@endforeach</div>@endif
    @if ($b['soon']->isNotEmpty())<div class="th-card" id="vac_soon"><h3>@lang('reg.expected_week')</h3>@foreach ($b['soon'] as $x)@include('registers.vaccine.line', ['x' => $x, 'late' => 0, 'call' => 0])@endforeach</div>@endif
    @if (! $b['files'])<div class="th-card text-center" style="padding:34px"><b>@lang('reg.empty_vaccine')</b><p class="mc-mute">@lang('reg.empty_vaccine_h')</p></div>@endif
</section>
@include('registers.vaccine.new')
@include('registers.partials.js')
@endsection
