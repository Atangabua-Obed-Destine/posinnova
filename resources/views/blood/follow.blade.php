@extends('layouts.app')
@section('title', __('blood.menu') . ' · ' . __('theatre.tab_follow'))

@section('content')
@include('theatre.partials.style')
@php $pc = fn ($n, $of) => $of ? round(100 * $n / $of, 1) . ' %' : '—'; $S = \App\Utils\TheatreSafety::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.menu') <small>@lang('theatre.tab_follow')</small></h1></section>
<section class="content th-page" id="bl_follow">
    @include('blood.partials.tabs', ['on' => 'follow'])
    <form method="GET" action="{{ url('blood-bank/follow-up') }}" class="th-bar no-print">
        <label for="fo_f" style="margin:0">@lang('theatre.f_from')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="from" id="fo_f" value="{{ $r['from']->toDateString() }}">
        <label for="fo_t" style="margin:0">@lang('theatre.f_to')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="to" id="fo_t" value="{{ $r['to']->toDateString() }}">
        <button class="btn btn-primary">@lang('theatre.f_show')</button> <button type="button" class="btn btn-default push" onclick="window.print()"><i class="fas fa-print" aria-hidden="true"></i> @lang('medchart.paper_print')</button>
    </form>
    <p class="mc-mute">{{ $r['from']->format('d/m/Y') }} – {{ $r['to']->format('d/m/Y') }}</p>
    @if (! $r['came'] && ! $r['asked'] && ! $r['received'] && ! $r['out'] && $r['thrown']->isEmpty())<div class="th-card text-center" style="padding:34px"><b>@lang('blood.nothing')</b></div>@else
        <div class="mc-figs">
            <div><small>@lang('blood.fo_given')</small><b>{{ $r['given'] }}</b><small>{{ __('blood.fo_kinds', ['family' => $r['family'], 'free' => $r['free']]) }}</small></div>
            <div><small>@lang('blood.fo_refused')</small><b>{{ $r['refused'] }}</b></div>
            <div><small>@lang('blood.fo_received')</small><b>{{ $r['received'] }}</b></div>
            <div><small>@lang('blood.fo_asked')</small><b>{{ $r['asked'] }}</b><small>{{ trans_choice('blood.bags', $r['units'], ['n' => $r['units']]) }}</small></div>
            <div><small>@lang('blood.fo_served')</small><b>{{ $r['served'] }}</b><small>{{ $pc($r['served'], $r['asked']) }}</small></div>
            <div><small>@lang('blood.c_no_blood')</small><b class="{{ $r['nothing'] ? 'mc-red' : '' }}">{{ $r['nothing'] }}</b></div>
            <div><small>@lang('blood.fo_out')</small><b>{{ $r['out'] }}</b></div>
            <div><small>@lang('blood.fo_patients')</small><b>{{ $r['patients'] }}</b></div>
            <div><small>@lang('blood.fo_wait')</small><b>{{ $r['wait'] === null ? '—' : $S::minutes($r['wait']) }}</b><small>@lang('blood.fo_wait_h')</small></div>
            <div><small>@lang('blood.fo_reactions')</small><b class="{{ $r['reactions']->count() ? 'mc-red' : '' }}">{{ $r['reactions']->count() }}</b></div>
            <div><small>@lang('blood.fo_thrown')</small><b>{{ $r['thrown']->sum() }}</b></div>
            @if ($r['call_back'])<div><small>@lang('blood.call_back')</small><b class="mc-red">{{ $r['call_back'] }}</b></div>@endif
        </div>
        <div class="row"><div class="col-md-6">
            <div class="th-card"><h3>@lang('blood.fo_tests')</h3><table class="th-tbl" style="margin-top:8px"><thead><tr><th></th><th>@lang('blood.fo_done')</th><th>@lang('blood.r_pos')</th></tr></thead><tbody>@foreach ($r['positive'] as $k => [$n, $pos])<tr><td>{{ __('blood.' . $k) }}</td><td>{{ $n }}</td><td><b>{{ $pos }}</b> <span class="mc-mute">{{ $pc($pos, $n) }}</span></td></tr>@endforeach</tbody></table></div>
            @if ($r['thrown']->isNotEmpty())<div class="th-card"><h3>@lang('blood.fo_why_thrown')</h3><table class="th-tbl" style="margin-top:8px"><tbody>@foreach ($r['thrown'] as $k => $n)<tr><td>{{ __('blood.th_' . $k) }}</td><td style="width:60px"><b>{{ $n }}</b></td></tr>@endforeach</tbody></table></div>@endif
        </div><div class="col-md-6">
            @if ($r['reasons']->isNotEmpty())<div class="th-card"><h3>@lang('blood.fo_why')</h3><table class="th-tbl" style="margin-top:8px"><tbody>@foreach ($r['reasons'] as $k => $n)<tr><td>{{ __('blood.re_' . $k) }}</td><td style="width:60px"><b>{{ $n }}</b></td></tr>@endforeach</tbody></table></div>@endif
            @if ($r['by_group']->isNotEmpty())<div class="th-card"><h3>@lang('blood.fo_groups')</h3><p>@foreach ($r['by_group'] as $k => $n)<span class="bl-g">{{ $k }}</span> <b>{{ $n }}</b> &nbsp; @endforeach</p></div>@endif
        </div></div>
        <div class="th-card"><h3>@lang('blood.fo_reactions')</h3>
            @forelse ($r['reactions'] as $i)<div style="border-top:1px solid #eef2f6;padding:9px 0"><a href="{{ url('blood-bank/requests/' . $i->request_id) }}"><b>{{ optional($i->patient)->name }}</b></a> · {{ $i->bag->number }} · {{ $i->reaction_at->format('d/m H:i') }} · <b class="{{ $i->severity === 'serious' ? 'mc-red' : '' }}">{{ __('blood.sev_' . $i->severity) }}</b><div>{{ collect((array) $i->signs)->map(fn ($s) => __('blood.s_' . $s))->implode(', ') }}</div><div class="mc-mute">{{ $i->finding ? __('blood.found') . ': ' . $i->finding : __('blood.no_finding') }}</div></div>
            @empty<p><i class="fas fa-check-circle mc-green" aria-hidden="true"></i> @lang('blood.no_reaction')</p>@endforelse</div>
        <div class="th-card" id="fo_look"><h3>@lang('theatre.f_look')</h3><p class="mc-mute">@lang('blood.fo_look_h')</p>
            @forelse ($r['look'] as $x)<div style="border-top:1px solid #eef2f6;padding:9px 0"><a href="{{ url('blood-bank/requests/' . $x['i']->request_id) }}"><b>{{ optional($x['i']->patient)->name }}</b></a> · {{ $x['i']->bag->number }} <span class="mc-mute">{{ $x['i']->out_at->format('d/m H:i') }}{{ $x['i']->starter ? ' · ' . trim($x['i']->starter->user_full_name) : '' }}</span><ul style="margin:4px 0 0;padding-left:18px">@foreach ($x['what'] as $w)<li>{{ $w }}</li>@endforeach</ul></div>
            @empty<p><i class="fas fa-check-circle mc-green" aria-hidden="true"></i> @lang('theatre.f_look_none')</p>@endforelse</div>
    @endif
</section>
@include('blood.partials.js')
@endsection
