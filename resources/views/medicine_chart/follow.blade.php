@extends('layouts.app')
@section('title', __('medchart.follow_title'))

@section('content')
@include('medicine_chart.partials.style')
@php
    $t = $r['total'];
    $pct = fn ($n, $of) => $of ? round(100 * $n / $of) . ' %' : '';
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('medchart.title') <small>@lang('medchart.follow_title')</small></h1></section>
<section class="content" id="mc_follow">
    @include('medicine_chart.partials.tabs', ['on' => 'follow'])
    <form method="GET" action="{{ url('medicine-round/follow-up') }}" class="mc-bar">
        <label style="margin:0">@lang('medchart.from') <input type="date" name="from" class="form-control" style="display:inline-block;width:auto;min-height:42px" value="{{ $r['from']->toDateString() }}" max="{{ now()->toDateString() }}"></label>
        <label style="margin:0">@lang('medchart.to') <input type="date" name="to" class="form-control" style="display:inline-block;width:auto;min-height:42px" value="{{ $r['to']->toDateString() }}" max="{{ now()->toDateString() }}"></label>
        <button class="btn btn-primary">@lang('medchart.show')</button>
    </form>
    @if (! $t['due'])
        <div class="mc-p quiet text-center" style="padding:30px">@lang('medchart.no_doses')</div>
    @else
        <div class="mc-figs">
            @foreach (['due' => '', 'on_time' => 'mc-green', 'late' => 'mc-amber', 'not_given' => 'mc-red', 'none' => 'mc-red'] as $k => $c)
                <div data-fig="{{ $k }}"><small>{{ __('medchart.f_' . $k) }}</small><b class="{{ $t[$k] ? $c : '' }}">{{ $t[$k] }}</b> <span class="mc-mute">{{ $k !== 'due' ? $pct($t[$k], $t['due']) : '' }}</span></div>
            @endforeach
        </div>
        <p class="mc-mute">@lang('medchart.on_time_help')</p>
        <div class="row">
            <div class="col-md-7">
                @component('components.widget', ['class' => 'box-solid', 'title' => __('medchart.by_ward')])
                    <div class="table-responsive"><table class="table table-striped">
                        <thead><tr><th>@lang('medchart.ward')</th>@foreach (['due', 'on_time', 'late', 'not_given', 'none'] as $k)<th class="text-right">{{ __('medchart.f_' . $k) }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach ($r['wards'] as $w => $v)
                            <tr><td>{{ $w }}</td><td class="text-right">{{ $v['due'] }}</td>@foreach (['on_time', 'late', 'not_given', 'none'] as $k)<td class="text-right">{{ $v[$k] }} <small class="mc-mute">{{ $pct($v[$k], $v['due']) }}</small></td>@endforeach</tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endcomponent
            </div>
            <div class="col-md-5">
                @component('components.widget', ['class' => 'box-solid', 'title' => __('medchart.reasons')])
                    <table class="table table-condensed"><tbody>
                        @forelse ($r['reasons'] as $k => $n)
                            <tr><td>{{ __('medchart.r_' . $k) }}</td><td class="text-right">{{ $n }}</td></tr>
                        @empty
                            <tr><td class="mc-mute">—</td></tr>
                        @endforelse
                    </tbody></table>
                    @if ($r['reasons'])<p class="help-block">@lang('medchart.reasons_help')</p>@endif
                @endcomponent
            </div>
        </div>
        @component('components.widget', ['class' => 'box-solid', 'title' => __('medchart.list')])
            @if ($r['list'])
                <div class="table-responsive"><table class="table table-striped" id="mc_list" style="width:100%">
                    <thead><tr><th>@lang('medchart.col_due')</th><th>@lang('medchart.patient')</th><th>@lang('medchart.ward')</th><th>@lang('medchart.drug')</th><th>@lang('lang_v1.reason')</th><th>@lang('medchart.recorded_by')</th></tr></thead>
                    <tbody>
                    @foreach ($r['list'] as $d)
                        @php $adm = $d['m']->admission; @endphp
                        <tr><td data-order="{{ $d['due']->timestamp }}" style="white-space:nowrap">{{ $d['due']->format('d/m/Y H:i') }}</td>
                            <td>@can('admission.view')<a href="{{ url('admissions/' . $adm->id . '?chart=' . $d['due']->toDateString()) }}#adm_mar">{{ optional($adm->patient)->name }}</a>@else{{ optional($adm->patient)->name }}@endcan</td>
                            <td>{{ optional($adm->ward)->name }}</td><td>{{ $d['m']->drug_name }} <span class="mc-mute">{{ $d['m']->dose }}</span></td>
                            <td>{{ $d['k'] === 'not_given' ? __('medchart.r_' . ($d['rec']->reason ?: 'other')) . ($d['rec']->notes ? ': ' . $d['rec']->notes : '') : __('medchart.f_' . $d['k']) }}</td>
                            <td>{{ $d['rec'] ? trim(optional($d['rec']->administeredBy)->user_full_name) . ' ' . $d['rec']->administered_at->format('H:i') : '' }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
                @if ($r['more'])<p class="mc-mute">{{ __('medchart.list_more', ['n' => $r['more']]) }}</p>@endif
            @else
                <p class="text-center mc-green" style="padding:16px"><i class="fas fa-check-circle" aria-hidden="true"></i> @lang('medchart.all_given')</p>
            @endif
        @endcomponent
    @endif
</section>
@endsection

@section('javascript')
<script>$(function () { if ($('#mc_list').length) { $('#mc_list').DataTable({ order: [[0, 'desc']] }); } });</script>
@endsection
