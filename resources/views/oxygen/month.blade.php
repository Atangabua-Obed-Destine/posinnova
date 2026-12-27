@extends('layouts.app')
@section('title', __('oxygen.t_month'))

@section('content')
@include('oxygen.style')
@php $O = \App\Utils\OxygenCare::class; $m = fn ($n) => \App\Utils\TheatreCosts::money($n); $h = fn ($n) => number_format(round($n), 0, '', ' ') . ' h'; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('oxygen.t_month') <small>@lang('oxygen.sub_month')</small></h1></section>
<section class="content th-page" id="ox_month">
    @include('oxygen.tabs', ['on' => 'month'])
    <form method="GET" action="{{ url('oxygen/month') }}" class="th-bar no-print">
        <label for="oxf_f" style="margin:0">@lang('theatre.f_from')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="from" id="oxf_f" value="{{ $r['from']->toDateString() }}">
        <label for="oxf_t" style="margin:0">@lang('theatre.f_to')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="to" id="oxf_t" value="{{ $r['to']->toDateString() }}">
        <button class="btn btn-primary">@lang('theatre.f_show')</button>
    </form>
    <div class="mc-figs">
        <div><small>@lang('oxygen.m_patients')</small><b>{{ $r['patients'] }}</b></div>
        <div><small>@lang('oxygen.m_hours')</small><b>{{ $h($r['hours']) }}</b></div>
        <div><small>@lang('oxygen.m_bottles_l')</small><b>{{ $O::litres($r['from_bottles']) }}</b></div>
        @if ($r['from_machines'] > 0)<div><small>@lang('oxygen.m_machines_l')</small><b>{{ $O::litres($r['from_machines']) }}</b></div>@endif
        <div><small>@lang('oxygen.m_lost')</small><b class="{{ $r['lost_pct'] >= 20 ? 'mc-red' : '' }}">{{ $O::litres($r['lost']) }}</b><small>{{ $r['lost_pct'] }} %</small></div>
    </div>
    @if ($r['lost_pct'] >= 20)<div class="ox-al a" style="margin:0 0 12px"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span>{{ __('oxygen.m_lost_h', ['pct' => $r['lost_pct']]) }}</span></div>@endif
    <div class="th-card"><h3>@lang('oxygen.m_bottles')</h3>
        <ul class="th-ans"><li><span>@lang('oxygen.m_received')</span><b>{{ $r['received'] }}@if ($r['received']) · {{ $O::litres($r['received_l']) }}@endif</b></li><li><span>@lang('oxygen.m_emptied')</span><b>{{ $r['emptied'] }}</b></li><li><span>@lang('oxygen.m_sent')</span><b>{{ $r['sent'] }}</b></li>
            @foreach ($r['missing'] as $s)<li><span>{{ $O::label($s) }} · {{ __('oxygen.gone_' . $s->gone_why) }} · {{ $s->gone_at->format('d/m') }}{{ $s->gone_note ? ' · ' . $s->gone_note : '' }}</span><b class="bad">{{ $s->ward ? $s->ward->name : __('oxygen.the_store') }}</b></li>@endforeach</ul></div>
    @if ($money)
        <div class="th-card" id="ox_money"><h3>@lang('oxygen.m_money')</h3>
            <ul class="th-ans"><li><span>@lang('oxygen.m_cost')</span><b>{{ $m($r['cost']) }}</b></li><li><span>@lang('oxygen.m_billed')</span><b>{{ $m($r['billed']) }}</b></li></ul>
            @if ($r['no_cost'])<p class="mc-amber">{{ trans_choice('oxygen.m_no_cost', $r['no_cost'], ['n' => $r['no_cost']]) }}</p>@endif
            @if ($r['received_l'] > 0 && $r['cost'] > 0 && ! $r['no_cost'])<p class="mc-mute">{{ __('oxygen.m_per', ['price' => $m(1000 * $r['cost'] / $r['received_l'])]) }}</p>@endif</div>
    @endif
    @if ($r['wards'])
        <div class="th-card"><h3>@lang('oxygen.m_wards')</h3><table class="ox-tbl"><thead><tr><th>@lang('oxygen.where')</th><th>@lang('oxygen.m_patients')</th><th>@lang('oxygen.m_hours')</th><th>@lang('oxygen.m_litres')</th></tr></thead><tbody>
            @foreach ($r['wards'] as $w)<tr><td><b>{{ $w['name'] }}</b></td><td>{{ trans_choice('oxygen.n_patients', $w['patients'], ['n' => $w['patients']]) }}</td><td>{{ $h($w['hours']) }}</td><td>{{ $O::litres($w['litres']) }}</td></tr>@endforeach</tbody></table></div>
    @endif
    <p class="mc-mute"><small>@lang('oxygen.m_how')</small></p>
</section>
@endsection
