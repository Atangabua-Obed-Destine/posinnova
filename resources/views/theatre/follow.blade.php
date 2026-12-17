@extends('layouts.app')
@section('title', __('theatre.tab_follow'))

@section('content')
@include('theatre.partials.style')
@php
    $S = \App\Utils\TheatreSafety::class;
    $pc = fn ($n, $of) => $of ? round(100 * $n / $of) . ' %' : '—';
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.theatre') <small>@lang('theatre.tab_follow')</small></h1></section>
<section class="content th-page" id="th_follow">
    @include('theatre.partials.tabs', ['on' => 'follow'])
    <form method="GET" action="{{ url('theatre/follow-up') }}" class="th-bar no-print">
        <label for="fo_f" style="margin:0">@lang('theatre.f_from')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="from" id="fo_f" value="{{ $r['from']->toDateString() }}">
        <label for="fo_t" style="margin:0">@lang('theatre.f_to')</label><input type="date" class="form-control" style="width:auto;min-height:42px" name="to" id="fo_t" value="{{ $r['to']->toDateString() }}">
        <button class="btn btn-primary">@lang('theatre.f_show')</button> <span class="mc-mute">{{ $r['from']->format('d/m/Y') }} – {{ $r['to']->format('d/m/Y') }}</span>
    </form>
    @if (! $r['planned'] && $r['moved']->isEmpty())
        <div class="th-card text-center" style="padding:34px"><b>@lang('theatre.f_none')</b></div>
    @else
        <div class="mc-figs" id="fo_figs">
            <div><small>@lang('theatre.f_planned')</small><b>{{ $r['planned'] }}</b></div>
            <div><small>@lang('theatre.f_done')</small><b>{{ $r['done'] }}</b><small>{{ $r['emergency'] }} {{ __('theatre.f_emergency') }}</small></div>
            <div><small>@lang('theatre.f_cancelled')</small><b>{{ $r['cancelled']->count() }}</b><small>{{ $pc($r['cancelled']->count(), $r['planned']) }}</small></div>
            <div><small>@lang('theatre.f_moved')</small><b>{{ $r['moved']->count() }}</b></div>
            <div><small>@lang('theatre.f_full')</small><b class="{{ $r['with_checks'] && $r['full'] < $r['with_checks'] ? 'mc-red' : '' }}">{{ $pc($r['full'], $r['with_checks']) }}</b></div>
            <div><small>@lang('theatre.f_on_time')</small><b>{{ $pc($r['on_time'], $r['timed']) }}</b></div>
            <div><small>@lang('theatre.f_no_report')</small><b class="{{ $r['no_report'] ? 'mc-red' : '' }}">{{ $r['no_report'] }}</b></div>
            @if ($r['stopped'])<div><small>@lang('theatre.f_stopped')</small><b>{{ $r['stopped'] }}</b></div>@endif
            @if ($r['died'])<div><small>@lang('theatre.f_died')</small><b class="mc-red">{{ $r['died'] }}</b></div>@endif
            @if ($r['left'])<div><small>@lang('theatre.not_done')</small><b class="mc-red">{{ $r['left'] }}</b></div>@endif
        </div>
        @if ($r['timed'])<p class="mc-mute">{{ __('theatre.f_on_time_h', ['time' => $S::minutes($r['delay'])]) }}</p>@endif
        <div class="row">
            <div class="col-md-6"><div class="th-card" id="fo_why"><h3>@lang('theatre.f_reasons')</h3>
                @if ($r['reasons']->isEmpty())<p class="mc-mute">—</p>@else
                    <table class="th-tbl" style="margin-top:8px"><tbody>@foreach ($r['reasons'] as $k => $n)<tr><td>{{ __('theatre.x_' . $k) }}</td><td style="width:60px"><b>{{ $n }}</b></td></tr>@endforeach</tbody></table>
                    <p class="mc-mute">@lang('theatre.f_reasons_h')</p>
                @endif</div></div>
            <div class="col-md-6">
                @if ($r['with_checks'])<div class="th-card"><h3>{{ __('theatre.f_steps', ['n' => $r['with_checks']]) }}</h3><table class="th-tbl" style="margin-top:8px"><tbody>@foreach ($r['steps'] as $s => $n)<tr><td>{{ __('theatre.s_' . $s) }}</td><td style="width:110px"><b class="{{ $n < $r['with_checks'] ? 'mc-red' : '' }}">{{ $n }}</b> <span class="mc-mute">{{ $pc($n, $r['with_checks']) }}</span></td></tr>@endforeach</tbody></table></div>@endif
                @if ($r['by_op']->isNotEmpty())<div class="th-card"><h3>@lang('theatre.f_by_op')</h3><table class="th-tbl" style="margin-top:8px"><thead><tr><th>@lang('theatre.operation')</th><th>@lang('theatre.f_number')</th><th>@lang('theatre.f_average')</th></tr></thead><tbody>@foreach ($r['by_op'] as $op => $x)<tr><td>{{ $op }}</td><td><b>{{ $x['n'] }}</b></td><td>{{ $x['min'] === null ? '—' : $S::minutes($x['min']) }}</td></tr>@endforeach</tbody></table></div>@endif
            </div>
        </div>
        <div class="th-card" id="fo_look"><h3>@lang('theatre.f_look')</h3><p class="mc-mute">@lang('theatre.f_look_h')</p>
            @forelse ($r['look'] as $x)
                <div style="border-top:1px solid #eef2f6;padding:9px 0"><a href="{{ url('theatre/' . $x['b']->id) }}"><b>{{ $x['b']->procedure_name }}</b> · {{ optional($x['b']->patient)->name }}</a> <span class="mc-mute">{{ ($x['b']->started_at ?: $x['b']->scheduled_at)->format('d/m H:i') }} · {{ trim((string) optional($x['b']->surgeon)->user_full_name) }}</span>
                    <ul style="margin:4px 0 0;padding-left:18px">@foreach ($x['what'] as $w)<li>{{ $w }}</li>@endforeach</ul></div>
            @empty
                <p><i class="fas fa-check-circle mc-green" aria-hidden="true"></i> @lang('theatre.f_look_none')</p>
            @endforelse
        </div>
        @if ($r['cancelled']->isNotEmpty() || $r['moved']->isNotEmpty())
            <div class="th-card"><h3>@lang('theatre.f_list_cancelled')</h3><div class="table-responsive"><table class="th-tbl" style="margin-top:8px"><tbody>
                @foreach ($r['cancelled'] as $b)<tr><td>{{ $b->scheduled_at->format('d/m H:i') }}</td><td><a href="{{ url('theatre/' . $b->id) }}">{{ $b->procedure_name }} · {{ optional($b->patient)->name }}</a></td><td>@lang('theatre.f_cancelled')</td><td>{{ $b->cancel_reason ? __('theatre.x_' . $b->cancel_reason) : '—' }} {{ $b->cancel_note }}</td></tr>@endforeach
                @foreach ($r['moved'] as $m)<tr><td>{{ $m->created_at->format('d/m H:i') }}</td><td><a href="{{ url('theatre/' . $m->theatre_booking_id) }}">{{ $m->booking->procedure_name }} · {{ optional($m->booking->patient)->name }}</a></td><td>@lang('theatre.moved')</td><td>{{ $m->reason ? __('theatre.x_' . $m->reason) : '' }} · {{ $m->body }}</td></tr>@endforeach
            </tbody></table></div></div>
        @endif
    @endif
</section>
@endsection
