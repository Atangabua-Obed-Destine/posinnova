@extends('layouts.app')
@section('title', __('reg.menu'))

@section('content')
@include('theatre.partials.style')
@php $R = \App\Utils\Registers::class; $ic = ['injury' => 'fa-user-injured', 'hiv' => 'fa-ribbon', 'tb' => 'fa-lungs', 'vaccine' => 'fa-syringe', 'sickle' => 'fa-tint', 'mind' => 'fa-hands-helping']; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('reg.menu')</h1></section>
<section class="content th-page">
    <div class="rg-home">
        @foreach ($mine as $k)
            <a href="{{ url($R::URL[$k]) }}" id="rg_{{ $k }}"><i class="fas {{ $ic[$k] }}" aria-hidden="true"></i><h3>{{ __('reg.r_name_' . $k) }}</h3><div class="mc-mute">{{ __('reg.r_help_' . $k) }}</div>
                <ul>@foreach ($wait[$k] as [$w, $n])@if ($n)<li class="{{ $loop->first ? 'mc-red' : '' }}"><b>{{ $n }}</b> {{ trans_choice($w, $n) }}</li>@endif @endforeach</ul></a>
        @endforeach
        @if ($count)<a href="{{ url('registers/figures/' . array_values($count)[0]) }}" id="rg_figures"><i class="fas fa-chart-bar" aria-hidden="true"></i><h3>@lang('reg.figures')</h3><div class="mc-mute">@lang('reg.figures_h')</div></a>@endif
    </div>
    @if (! $keepers && auth()->user()->can('clinic_settings.manage'))<div class="th-card" style="margin-top:14px" id="rg_nobody"><h3><i class="fas fa-lock" aria-hidden="true"></i> @lang('reg.hiv_closed')</h3><p>@lang('reg.hiv_closed_h')</p><p><a class="btn btn-default" href="{{ url('clinic/settings') }}#rg_settings">@lang('reg.hiv_name_them')</a></p></div>@endif
    @if (\App\Utils\MindCare::ready() && ! \App\Utils\MindCare::people(session('user.business_id')) && auth()->user()->can('clinic_settings.manage'))<div class="th-card" id="rg_nobody_mind"><h3><i class="fas fa-lock" aria-hidden="true"></i> @lang('mind.closed')</h3><p>@lang('mind.closed_h')</p><p><a class="btn btn-default" href="{{ url('clinic/settings') }}#rg_settings">@lang('reg.hiv_name_them')</a></p></div>@endif
</section>
@include('registers.partials.js')
@endsection
