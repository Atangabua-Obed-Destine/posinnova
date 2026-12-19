@extends('layouts.app')
@section('title', __('resus.title'))
@php
    $cl = app()->getLocale() === 'fr' ? ' :' : ':';
    $NR = \App\Utils\NewbornResus::class;
    $g = $NR::golden($r);
@endphp

@section('content')
@include('maternity.labour.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('resus.title')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">{{ optional($r->mother)->name }}</small></h1>
</section>
<section class="content" id="rs_show">
    <div class="lb-card {{ $r->struck_at ? '' : ($r->outcome === 'died' ? 'danger' : ($r->outcome === 'breathing' ? '' : 'warn')) }}">
        <h3>{{ __('resus.o_' . $r->outcome) }}@if ($r->outcome_s !== null) <small>{{ __('resus.at_min', ['t' => $NR::clock($r->outcome_s)]) }}</small>@endif</h3>
        <p class="lb-meta">{{ __('resus.born_at', ['time' => $r->born_at->format('d/m/Y H:i')]) }} · @lang('resus.mother'){{ $cl }} {{ optional($r->mother)->name }}
            @if ($r->delivery) · <a href="{{ url('deliveries/' . $r->delivery_record_id) }}" id="rs_delivery_link">{{ $r->delivery->ref_no }}</a>@endif
            @if ($r->baby) · @lang('resus.baby'){{ $cl }} {{ $r->baby->name }}@endif</p>
        @if ($r->outcome === 'died')<p class="lb-meta"><b>{{ $r->hr_ever === false ? __('resus.fresh_sb') : __('resus.neonatal_death') }}</b></p>@endif
        <p style="margin:6px 0">
            @if ($g !== null)<span class="lb-place {{ $g ? 'ok' : 'alert' }}" id="rs_golden">{{ $g ? __('resus.gm_ok', ['t' => $NR::clock($r->vent_s)]) : __('resus.gm_late', ['t' => $NR::clock($r->vent_s)]) }}</span>@endif
            @if ($r->apgar_1 !== null || $r->apgar_5 !== null || $r->apgar_10 !== null)<span class="lb-place">Apgar {{ collect([$r->apgar_1, $r->apgar_5, $r->apgar_10])->map(fn ($x) => $x ?? '–')->implode(' / ') }}</span>@endif
            @if ($r->meconium)<span class="lb-place alert">@lang('resus.f_meconium')</span>@endif
            @if ($r->oxygen)<span class="lb-place">@lang('resus.f_oxygen')</span>@endif
            @if ($r->vent_min)<span class="lb-place">{{ __('resus.vent_for', ['n' => $r->vent_min]) }}</span>@endif
        </p>
        <p class="lb-meta">@lang('resus.f_done_by'){{ $cl }} <b>{{ optional($r->doneBy)->user_full_name }}</b>@if ($r->helpers) · {{ $r->helpers }}@endif · @lang('resus.recorded_by'){{ $cl }} {{ optional($r->recordedBy)->user_full_name }}</p>
        @if (! $r->struck_at && $r->outcome !== 'died')<p class="lb-meta" style="color:#175cd3"><b>{{ $NR::after($r) }}</b></p>@endif
        @foreach ((array) $r->warnings as $w)<p class="lb-bad"><i class="fa fa-exclamation-triangle"></i> {{ $w }}</p>@endforeach
        @if ($r->note)<p><i>{{ $r->note }}</i></p>@endif
        @if ($r->struck_at)<p class="lb-bad">{{ __('resus.struck_line', ['who' => optional($r->struckBy)->user_full_name, 'why' => $r->struck_reason]) }}</p>@endif
    </div>

    <h4>@lang('resus.timeline')</h4>
    <div class="table-responsive"><table class="table table-bordered table-condensed lb-tbl" id="rs_timeline">
        <thead><tr><th style="width:110px">@lang('resus.col_after')</th><th>@lang('resus.col_what')</th></tr></thead>
        <tbody>
        @forelse ($NR::timeline($r) as [$s, $what])
            <tr class="{{ $r->struck_at ? 'lb-struck' : '' }}"><td><b>{{ $NR::clock($s) }}</b></td><td>{{ $what }}</td></tr>
        @empty
            <tr><td colspan="2" class="text-muted">@lang('resus.no_times')</td></tr>
        @endforelse
        </tbody>
    </table></div>

    @if (! $r->struck_at && (int) $r->recorded_by === (int) auth()->id())
        <details class="lb-sec" id="rs_strike" style="margin-top:14px">
            <summary style="cursor:pointer;font-weight:700;padding:4px 0 10px;color:#d92d20">@lang('resus.strike')</summary>
            <form method="POST" action="{{ url('newborn-resus/' . $r->id . '/strike') }}">
                @csrf
                <input type="text" name="strike_reason" class="form-control" required minlength="3" maxlength="255" placeholder="@lang('resus.strike_why')" aria-label="@lang('resus.strike_why')">
                <button type="submit" class="btn btn-danger" style="margin-top:8px">@lang('resus.strike')</button>
            </form>
        </details>
    @endif
    <p style="margin-top:14px"><a href="{{ url('newborn-resus') }}" class="btn btn-default"><i class="fa fa-list"></i> @lang('resus.all')</a></p>
</section>
@endsection
