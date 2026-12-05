@extends('layouts.app')
@section('title', $b->name)

@section('content')
@php($title = __('oversight.hospital_sub'))
@php($page = 'hospital')
@php($soFar = false)
@include('oversight.partials.bar')
@if(! $why)
    @component('components.widget', ['class' => 'box-solid', 'title' => __('oversight.datasets')])
        @if(! $datasets)
            <p class="text-muted" id="ov_no_list">@lang('oversight.no_datasets')</p>
        @else
            <ul class="list-unstyled" id="ov_datasets" style="font-size:15px">
                @foreach($datasets as $d)
                    <li style="margin-bottom:6px"><a href="{{ url('oversight/'.$b->id.'/statistics/'.$d['code'].'?start_date='.$d1.'&end_date='.$d2) }}"><i class="fas fa-chart-bar"></i> {{ $d['name'] }}</a> <small class="text-muted">{{ $d['code'] }}</small></li>
                @endforeach
            </ul>
        @endif
    @endcomponent
@endif
</section>
@endsection
