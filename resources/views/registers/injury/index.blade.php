@extends('layouts.app')
@section('title', __('reg.r_name_injury'))

@section('content')
@include('theatre.partials.style')
@php $I = \App\Utils\InjuryCases::class; $R = \App\Utils\Registers::class; $show = $f['show'] ?? ''; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('reg.r_name_injury')</h1></section>
<section class="content th-page">
    <div class="th-bar no-print">
        <a href="{{ url('registers/accidents') }}" class="btn {{ $show === '' ? 'btn-primary' : 'btn-default' }}">@lang('reg.all')</a>
        <a href="{{ url('registers/accidents?show=todo') }}" class="btn {{ $show === 'todo' ? 'btn-primary' : 'btn-default' }}">@lang('reg.asked_paper') @if ($waiting)<span class="badge" style="background:#b42318">{{ $waiting }}</span>@endif</a>
        <a href="{{ url('registers/accidents?show=no_paper') }}" class="btn {{ $show === 'no_paper' ? 'btn-primary' : 'btn-default' }}">@lang('reg.no_paper')</a>
        <a href="{{ url('registers/figures/injury') }}" class="btn btn-default">@lang('reg.figures')</a>
        <span class="push"></span><a href="{{ url('registers/accidents/new') }}" class="btn btn-success" id="inj_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('reg.inj_new')</a>
    </div>
    <form method="GET" class="th-bar no-print">@if ($show)<input type="hidden" name="show" value="{{ $show }}">@endif
        <input type="search" name="q" value="{{ $f['q'] ?? '' }}" class="form-control" style="width:240px;max-width:100%;min-height:42px" placeholder="@lang('reg.find_case')" aria-label="@lang('reg.find_case')">
        <select name="cause" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('reg.cause')"><option value="">@lang('reg.any_cause')</option>@foreach ($I::CAUSES as $k)<option value="{{ $k }}" {{ ($f['cause'] ?? '') === $k ? 'selected' : '' }}>{{ __('reg.ca_' . $k) }}</option>@endforeach</select>
        <input type="date" name="from" value="{{ $f['from'] ?? '' }}" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('theatre.f_from')"><input type="date" name="to" value="{{ $f['to'] ?? '' }}" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('theatre.f_to')">
        <button class="btn btn-default">@lang('blood.search')</button>
    </form>
    @forelse ($list as $c)
        @php $td = $I::todo($c); $pap = $c->papers->whereNull('voided_at'); @endphp
        <a class="th-row {{ $c->voided_at ? 'off' : (collect($td)->contains('hot', true) ? 'emergency' : 'run') }}" href="{{ url('registers/accidents/' . $c->id) }}">
            <div class="h" style="font-size:15px">{{ $c->created_at->format('d/m') }}<small style="display:block;font-weight:400">{{ $c->created_at->format('H:i') }}</small></div>
            <div class="m"><div class="th-op">{{ optional($c->patient)->name }} <span class="th-sub">{{ $R::line($c->patient, false) }}</span></div>
                <div><b>{{ __('reg.ca_' . $c->cause) }}</b>{{ $c->happened_where ? ' · ' . $c->happened_where : '' }} <span class="mc-mute">{{ $c->number }}</span></div>
                @if ($c->voided_at)<div class="mc-mute">{{ __('reg.voided') }}: {{ $c->void_reason }}</div>@elseif ($td)<div class="mc-mute">{{ collect($td)->pluck('t')->implode(' · ') }}</div>@endif</div>
            <div class="x">@foreach ($pap as $d)<span class="th-tag {{ $d->handed_at ? 'ok' : 'urgent' }}">{{ $d->number }}</span> @endforeach</div>
        </a>
    @empty<div class="th-card text-center" style="padding:34px"><b>@lang('reg.nothing')</b></div>@endforelse
    {{ $list->links() }}
</section>
@include('registers.partials.js')
@endsection
