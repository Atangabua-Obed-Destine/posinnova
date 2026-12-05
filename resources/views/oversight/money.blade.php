@extends('layouts.app')
@section('title', __('oversight.tab_money').' · '.$b->name)

@section('content')
@php($title = __('oversight.tab_money').($d1 ? ' · '.\Carbon\Carbon::parse($d1)->format('d/m/Y').' – '.\Carbon\Carbon::parse($d2)->format('d/m/Y') : ''))
@php($page = 'money')
@php($m = fn ($v) => number_format((float) $v, 0, '.', ' '))
@include('oversight.partials.bar')
@if(! $why)
    @component('components.widget', ['class' => 'box-solid', 'title' => __('oversight.totals')])
        <div class="row" id="ov_money_totals">
            <div class="col-sm-4"><div class="text-muted">@lang('oversight.money_in')</div><div style="font-size:22px;font-weight:700" data-key="in">{{ $m($in) }}</div></div>
            <div class="col-sm-4"><div class="text-muted">@lang('oversight.money_out')</div><div style="font-size:22px;font-weight:700" data-key="out">{{ $m($out) }}</div></div>
            <div class="col-sm-4"><div class="text-muted">@lang('oversight.money_net')</div><div style="font-size:22px;font-weight:700">{{ $m($in - $out) }}</div></div>
        </div>
        <p class="text-muted" style="margin:8px 0 0;font-size:12px">@lang('oversight.money_help')</p>
    @endcomponent
    @component('components.widget', ['class' => 'box-solid', 'title' => __('oversight.by_day')])
        <div class="table-responsive">
        <table class="table table-condensed table-striped" id="ov_money_days">
            <thead><tr><th>@lang('oversight.day')</th><th class="text-right">@lang('oversight.money_in')</th><th class="text-right">@lang('oversight.money_out')</th></tr></thead>
            <tbody>
            @foreach($days as $d)
                <tr><td>{{ \Carbon\Carbon::parse($d['date'])->translatedFormat('D d/m') }}</td><td class="text-right">{{ $m((string) $d['money_in']) }}</td><td class="text-right">{{ $m((string) $d['money_out']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @endcomponent
@endif
</section>
@endsection
