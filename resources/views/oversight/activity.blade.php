@extends('layouts.app')
@section('title', __('oversight.tab_activity').' · '.$b->name)

@section('content')
@php($title = __('oversight.tab_activity').($d1 ? ' · '.\Carbon\Carbon::parse($d1)->format('d/m/Y').' – '.\Carbon\Carbon::parse($d2)->format('d/m/Y') : ''))
@php($page = 'activity')
@php($keys = ['outpatients', 'admissions', 'deliveries', 'deaths', 'maternal_deaths', 'emergencies', 'referrals_out'])
@include('oversight.partials.bar')
@if(! $why)
    @if(! $days)
        <p class="text-muted" id="ov_no_days">@lang('oversight.no_activity')</p>
    @else
        @component('components.widget', ['class' => 'box-solid', 'title' => __('oversight.totals')])
            <div class="row" id="ov_totals">
                @foreach($keys as $k)
                    <div class="col-xs-6 col-sm-3" style="margin-bottom:8px"><div class="text-muted" style="font-size:12px">@lang('oversight.k_'.$k)</div><div style="font-size:22px;font-weight:700" data-key="{{ $k }}">{{ $totals[$k] ?? 0 }}</div></div>
                @endforeach
            </div>
            @if($notifiable)
                <p style="margin:6px 0 0"><strong>@lang('oversight.notifiable'):</strong>
                    @foreach($notifiable as $dis => $n){{ $dis }} ({{ $n }})@if(! $loop->last), @endif @endforeach</p>
            @endif
        @endcomponent
        @component('components.widget', ['class' => 'box-solid', 'title' => __('oversight.by_day')])
            <div class="table-responsive">
            <table class="table table-condensed table-striped" id="ov_days">
                <thead><tr><th>@lang('oversight.day')</th>@foreach($keys as $k)<th class="text-right">@lang('oversight.k_'.$k)</th>@endforeach<th>@lang('oversight.notifiable')</th></tr></thead>
                <tbody>
                @foreach($days as $d)
                    <tr><td>{{ \Carbon\Carbon::parse($d['date'])->translatedFormat('D d/m') }}</td>
                        @foreach($keys as $k)<td class="text-right">{{ $d[$k] }}</td>@endforeach
                        <td>{{ collect($d['notifiable'])->map(fn ($n) => $n['disease'].' '.$n['cases'])->implode(', ') }}</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endcomponent
    @endif
@endif
</section>
@endsection
