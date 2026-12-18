@extends('layouts.app')
@section('title', __('wardstock.report_title'))

@section('content')
@include('medicine_chart.partials.style')
@include('ward_stock.partials.style')
@php
    $S = \App\Utils\WardStock::class;
    $sym = session('currency.symbol');
    $m = fn ($n) => number_format(round((float) $n), 0, '.', ',');
    $tot = fn ($k) => collect($rows)->sum($k);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('wardstock.report_title') <small>@lang('wardstock.report_sub')</small></h1></section>
<section class="content ws-wrap" id="ws_report">
    <form method="GET" action="{{ url('ward-stock/report') }}" class="mc-bar no-print">
        <label style="margin:0">@lang('wardstock.from') <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control" style="display:inline-block;width:auto"></label>
        <label style="margin:0">@lang('wardstock.to') <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control" style="display:inline-block;width:auto"></label>
        <select name="ward" class="form-control" aria-label="@lang('wardstock.choose_ward')">@foreach ($wards as $id => $n)<option value="{{ $id }}" {{ (int) optional($w)->id === (int) $id ? 'selected' : '' }}>{{ $id ? $n : __('wardstock.all_wards') }}</option>@endforeach</select>
        <button type="submit" class="btn btn-primary">@lang('wardstock.show')</button>
        <button type="button" class="btn btn-default mc-push" onclick="window.print()"><i class="fas fa-print" aria-hidden="true"></i> @lang('wardstock.b_print')</button>
    </form>
    <p class="ws-mute">{{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }} · {{ $sym }}</p>
    <div style="overflow-x:auto">
    <table class="table table-bordered ws-t" id="ws_rep">
        <thead><tr><th>@lang('wardstock.choose_ward')</th><th class="num">@lang('wardstock.r_in')</th><th class="num">@lang('wardstock.r_billed')</th><th class="num">@lang('wardstock.r_free')</th><th class="num">@lang('wardstock.r_lent')</th><th class="num">@lang('wardstock.r_owed')</th><th class="num">@lang('wardstock.r_losses')</th><th class="num">@lang('wardstock.r_out')</th><th class="num">@lang('wardstock.r_now')</th></tr></thead>
        <tbody>
        @forelse ($rows as $id => $r)
            <tr><td><a href="{{ url('ward-stock/report?ward=' . $id . '&from=' . $from->toDateString() . '&to=' . $to->toDateString()) }}">{{ $r['ward']->name }}</a></td>
                <td class="num">{{ $m($r['in'] + $r['get']) }}</td><td class="num">{{ $m($r['billed'] + $r['loan_billed']) }}</td><td class="num">{{ $m($r['free']) }}</td>
                <td class="num">{{ $m($r['lent']) }}</td><td class="num {{ $r['owed'] > 0 ? 'ws-amber' : '' }}">{{ $m($r['owed']) }}</td>
                <td class="num {{ $r['losses'] > 0 ? 'ws-red' : '' }}" title="{{ collect($r['loss'])->map(fn ($v, $k) => __('wardstock.r_' . $k) . ': ' . $m($v))->implode(' · ') }}">{{ $m($r['losses']) }}@if ($r['loss'])<br><small class="ws-mute">{{ collect($r['loss'])->map(fn ($v, $k) => __('wardstock.r_' . $k) . ' ' . $m($v))->implode(' · ') }}</small>@endif</td>
                <td class="num">{{ $m($r['out'] + $r['send']) }}</td><td class="num"><b>{{ $m($r['now']) }}</b></td></tr>
        @empty
            <tr><td colspan="9" class="text-center ws-mute">@lang('wardstock.no_history')</td></tr>
        @endforelse
        </tbody>
        @if (count($rows) > 1)
        <tfoot><tr><th></th><th class="num">{{ $m($tot('in') + $tot('get')) }}</th><th class="num">{{ $m($tot('billed') + $tot('loan_billed')) }}</th><th class="num">{{ $m($tot('free')) }}</th><th class="num">{{ $m($tot('lent')) }}</th><th class="num">{{ $m($tot('owed')) }}</th><th class="num">{{ $m($tot('losses')) }}</th><th class="num">{{ $m($tot('out') + $tot('send')) }}</th><th class="num">{{ $m($tot('now')) }}</th></tr></tfoot>
        @endif
    </table>
    </div>
    <p class="ws-mute"><small>@lang('wardstock.r_help')</small></p>

    @if ($w && $items !== null)
        <h4>{{ __('wardstock.r_items', ['ward' => $w->name]) }}</h4>
        <table class="table table-bordered ws-t stack">
            <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.r_in')</th><th class="num">@lang('wardstock.r_billed')</th><th class="num">@lang('wardstock.r_free')</th><th class="num">@lang('wardstock.r_lent')</th><th class="num">@lang('wardstock.brought_back')</th><th class="num">@lang('wardstock.r_losses')</th><th class="num">@lang('wardstock.r_out')</th><th class="num">@lang('wardstock.r_now')</th></tr></thead>
            <tbody>
            @foreach ($items as $i)
                <tr><td class="nm">{{ $i['name'] }} <small class="ws-mute">{{ $i['unit'] }}</small></td>
                    <td class="num" data-l="@lang('wardstock.r_in')">{{ $S::qty($i['in']) }}</td><td class="num" data-l="@lang('wardstock.r_billed')">{{ $S::qty($i['billed']) }}</td><td class="num" data-l="@lang('wardstock.r_free')">{{ $S::qty($i['free']) }}</td>
                    <td class="num" data-l="@lang('wardstock.r_lent')">{{ $S::qty($i['lent']) }}</td><td class="num" data-l="@lang('wardstock.brought_back')">{{ $S::qty($i['back']) }}</td>
                    <td class="num {{ $i['losses'] > 0 ? 'ws-red' : '' }}" data-l="@lang('wardstock.r_losses')">{{ $S::qty($i['losses']) }}</td><td class="num" data-l="@lang('wardstock.r_out')">{{ $S::qty($i['out']) }}</td><td class="num" data-l="@lang('wardstock.r_now')"><b>{{ $S::qty($i['now']) }}</b></td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
