@extends('layouts.app')
@section('title', __('wound.figures'))

@section('content')
@include('theatre.partials.style')
@php
    $W = \App\Utils\WoundCare::class;
    $pc = fn ($n, $of) => $of ? str_replace('.', app()->getLocale() === 'fr' ? ',' : '.', (string) round(100 * $n / $of, 1)) . ' %' : '—';
    $top = max(1, collect($r['months'])->max('inf'));
    $tables = [['by_op', 'theatre.operation', fn ($k) => $k], ['by_urgency', 'wound.f_urgency', fn ($k) => __('wound.u_' . $k)], ['by_antibiotic', 'wound.f_antibiotic', fn ($k) => __('wound.' . $k)], ['by_class', 'wound.class', fn ($k) => $k === 'none' ? __('theatre.not_said') : __('wound.k_' . $k)], ['by_surgeon', 'wound.f_surgeon', fn ($k) => $k]];
@endphp
<style>.wd-bar { background: #e2e8f0; border-radius: 5px; height: 12px; overflow: hidden; min-width: 70px; margin-top: 5px; } .wd-bar i { display: block; height: 100%; background: #b42318; border-radius: 5px; }</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('wound.figures') <small>@lang('wound.figures_sub')</small></h1></section>
<section class="content th-page" id="wd_figures">
    @if (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'wounds'])@endif
    <form method="GET" action="{{ url('theatre/wounds/figures') }}" class="th-bar no-print">
        <a class="btn btn-default" href="{{ url('theatre/wounds') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('wound.title')</a>
        <label for="wf_f" style="margin:0">@lang('theatre.f_from')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="from" id="wf_f" value="{{ $r['from']->toDateString() }}">
        <label for="wf_t" style="margin:0">@lang('theatre.f_to')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="to" id="wf_t" value="{{ $r['to']->toDateString() }}">
        <button class="btn btn-primary">@lang('theatre.f_show')</button>
    </form>
    @if (! $r['n'])<div class="th-card text-center" style="padding:34px"><b>@lang('theatre.f_none')</b></div>
    @else
        <div class="mc-figs" id="wf_figs">
            <div><small>@lang('wound.f_ops')</small><b>{{ $r['n'] }}</b></div>
            <div><small>@lang('wound.f_inf')</small><b class="{{ $r['inf'] ? 'mc-red' : '' }}">{{ $r['inf'] }}</b><small>{{ $pc($r['inf'], $r['n']) }}</small></div>
            @foreach ($W::DEPTHS as $d)@if (! empty($r['depth'][$d]))<div><small>{{ __('wound.d_' . $d) }}</small><b>{{ $r['depth'][$d] }}</b></div>@endif @endforeach
            <div><small>@lang('wound.f_fine')</small><b>{{ $r['fine'] }}</b></div>
            <div><small>@lang('wound.f_waiting')</small><b>{{ $r['waiting'] }}</b></div>
            <div><small>@lang('wound.f_unknown')</small><b class="{{ $r['unknown'] ? 'mc-amber' : '' }}">{{ $r['unknown'] }}</b></div>
        </div>
        @if ($r['unknown'])<p class="mc-mute" id="wf_unknown">{{ trans_choice('wound.f_unknown_h', $r['unknown'], ['n' => $r['unknown']]) }}</p>@endif
        @if ($r['after'])<p class="mc-mute">{{ trans_choice('wound.f_after', $r['after'], ['n' => $r['after']]) }}</p>@endif
        @if ($r['links'])
            <div class="th-card warn" id="wf_links"><h3><i class="fas fa-search" aria-hidden="true"></i> @lang('wound.f_links')</h3><p class="mc-mute">@lang('wound.f_links_h')</p>
                <table class="th-tbl" style="margin-top:8px"><tbody>@foreach ($r['links'] as [$kind, $name, $in, $n, $out, $rest])<tr><td><b>{{ $name }}</b> <span class="mc-mute">{{ __('wound.lk_' . $kind) }}</span></td><td>{{ __('wound.lk_with', ['a' => $in, 'n' => $n]) }}<div class="mc-mute">{{ __('wound.lk_without', ['a' => $out, 'n' => $rest]) }}</div></td></tr>@endforeach</tbody></table></div>
        @endif
        <div class="row">
            <div class="col-md-6"><div class="th-card" id="wf_months"><h3>@lang('wound.f_months')</h3><table class="th-tbl" style="margin-top:8px"><thead><tr><th>@lang('wound.f_month')</th><th>@lang('wound.f_ops')</th><th colspan="2">@lang('wound.f_inf')</th></tr></thead><tbody>
                @foreach ($r['months'] as $m => $x)<tr><td>{{ \Carbon\Carbon::parse($m . '-01')->format('m/Y') }}</td><td>{{ $x['n'] }}</td><td style="white-space:nowrap"><b class="{{ $x['inf'] ? 'mc-red' : '' }}">{{ $x['inf'] }}</b> <span class="mc-mute">{{ $pc($x['inf'], $x['n']) }}</span></td><td style="width:34%"><div class="wd-bar" aria-hidden="true"><i style="width:{{ round(100 * $x['inf'] / $top) }}%"></i></div></td></tr>@endforeach</tbody></table></div>
                @if ($r['list']->isNotEmpty())<div class="th-card" id="wf_list"><h3>@lang('wound.f_list')</h3>@foreach ($r['list'] as $b)<div style="border-top:1px solid #eef2f6;padding:8px 0"><a href="{{ url('theatre/' . $b->id) }}#th_wound"><b>{{ $b->done_name ?: $b->procedure_name }}</b> · {{ optional($b->patient)->name }}</a><div class="mc-mute">{{ __('wound.d_' . $b->woundFollow->depth) }} · {{ $b->woundFollow->infected_on->format('d/m/Y') }}, {{ __('wound.day', ['n' => $W::days($b, $b->woundFollow->infected_on)]) }}{{ $b->woundFollow->germ ? ' · ' . $b->woundFollow->germ : '' }} · {{ $b->woundFollow->healed_on ? __('wound.l_healed', ['date' => $b->woundFollow->healed_on->format('d/m/Y')]) : __('wound.f_treated') }}</div></div>@endforeach</div>@endif</div>
            <div class="col-md-6">@foreach ($tables as [$k, $t, $say])@if ($r[$k]->isNotEmpty())<div class="th-card" id="wf_{{ $k }}"><h3>@lang($t)</h3><table class="th-tbl" style="margin-top:8px"><thead><tr><th></th><th>@lang('wound.f_ops')</th><th>@lang('wound.f_inf')</th></tr></thead><tbody>
                @foreach ($r[$k] as $n => $x)<tr><td>{{ $say($n) }}</td><td>{{ $x['n'] }}</td><td><b class="{{ $x['inf'] ? 'mc-red' : '' }}">{{ $x['inf'] }}</b> <span class="mc-mute">{{ $pc($x['inf'], $x['n']) }}</span></td></tr>@endforeach</tbody></table>@if ($k === 'by_surgeon')<p class="mc-mute">@lang('wound.f_surgeon_h')</p>@endif</div>@endif @endforeach</div>
        </div>
        <p class="mc-mute">@lang('wound.f_rule')</p>
    @endif
</section>
@endsection
