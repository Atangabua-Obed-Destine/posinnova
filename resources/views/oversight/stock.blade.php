@extends('layouts.app')
@section('title', __('oversight.tab_stock').' · '.$b->name)

@section('content')
@php($title = __('oversight.tab_stock').(! $why ? ' · '.__('oversight.at_close', ['date' => \Carbon\Carbon::parse($date)->format('d/m/Y')]) : ''))
@php($page = 'stock')
@php($d1 = null)
@php($d2 = $why ? null : $date)
@include('oversight.partials.bar')
@if(! $why)
    @php($out = collect($items)->filter(fn ($i) => $i['qty'] <= 0)->count())
    @php($low = collect($items)->filter(fn ($i) => $i['qty'] > 0 && $i['qty'] <= $i['min'])->count())
    <p id="ov_stock_summary"><span class="label label-danger">{{ trans_choice('oversight.n_out', $out, ['n' => $out]) }}</span>
        <span class="label label-warning">{{ trans_choice('oversight.n_low', $low, ['n' => $low]) }}</span>
        <span class="text-muted">{{ trans_choice('oversight.n_items', count($items), ['n' => count($items)]) }}</span></p>
    @component('components.widget', ['class' => 'box-solid'])
        @if(! $items)
            <p class="text-muted">@lang('oversight.no_essential')</p>
        @else
            <div class="table-responsive">
            <table class="table table-condensed table-striped" id="ov_stock">
                <thead><tr><th>@lang('oversight.medicine')</th><th class="text-right">@lang('oversight.qty')</th><th class="text-right">@lang('oversight.minimum')</th><th></th></tr></thead>
                <tbody>
                @foreach($items as $i)
                    <tr><td>{{ $i['name'] }}</td><td class="text-right">{{ rtrim(rtrim(number_format($i['qty'], 2, '.', ' '), '0'), '.') }}</td><td class="text-right">{{ rtrim(rtrim(number_format($i['min'], 2, '.', ' '), '0'), '.') }}</td>
                        <td>@if($i['qty'] <= 0)<span class="label label-danger">@lang('oversight.out')</span>@elseif($i['qty'] <= $i['min'])<span class="label label-warning">@lang('oversight.low')</span>@endif</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    @endcomponent
@endif
</section>
@endsection
