@extends('layouts.app')
@section('title', __('stockbook.title'))

@section('content')
@php $out = ['sell', 'sell_transfer', 'department_issue', 'production_sell', 'stock_adjustment', 'purchase_return']; @endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('stockbook.title')</h1>
    <p class="text-muted" style="max-width:760px;margin:6px 0 0">@lang('stockbook.intro')</p>
</section>

<section class="content">
    @component('components.widget')
        <form method="get" action="{{ action([\App\Http\Controllers\ReportController::class, 'productStockDetails']) }}" id="sb_place_form" style="max-width:420px">
            {!! Form::label('location_id', __('purchase.business_location').':') !!}
            {!! Form::select('location_id', $business_locations, $location->id ?? null, ['class' => 'form-control select2', 'style' => 'width:100%', 'placeholder' => __('messages.please_select')]) !!}
        </form>
    @endcomponent

    @component('components.widget')
        @if(! $location)
            <p class="text-muted" style="margin:0">@lang('stockbook.choose')</p>
        @elseif(! count($rows))
            <p style="margin:0"><i class="fas fa-check-circle text-success" aria-hidden="true"></i> @lang('stockbook.all_good', ['place' => $location->name])</p>
        @else
            <div class="sbl-head">
                <strong>{{ trans_choice('stockbook.found', count($rows), ['n' => count($rows), 'place' => $location->name]) }}</strong>
                @if(count($rows) > 1)
                    <form method="post" action="{{ action([\App\Http\Controllers\ReportController::class, 'adjustProductStock']) }}" class="sb-fix"
                        data-say="{{ __('stockbook.all_sure', ['n' => count($rows), 'place' => $location->name]) }}">
                        @csrf
                        <input type="hidden" name="location_id" value="{{ $location->id }}">
                        <input type="hidden" name="all" value="1">
                        <button type="submit" class="btn btn-primary">@lang('stockbook.all_btn', ['n' => count($rows)])</button>
                    </form>
                @endif
            </div>
            @if($blocked)
                <p class="text-warning"><i class="fas fa-info-circle" aria-hidden="true"></i> {{ $blocked }}</p>
            @endif
            <div class="table-responsive">
                <table class="table sbl">
                    <thead>
                        <tr>
                            <th>@lang('stockbook.c_product')</th>
                            <th class="text-right">@lang('stockbook.c_in')</th>
                            <th class="text-right">@lang('stockbook.c_out')</th>
                            <th class="text-right">@lang('stockbook.c_right')</th>
                            <th class="text-right">@lang('stockbook.c_stock')</th>
                            <th class="text-right">@lang('stockbook.c_gap')</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($rows as $r)
                        @php
                            $went = -array_sum(array_intersect_key($r['sums'], array_flip($out))) + 0;
                            $came = $r['right'] + $went;
                            $gap = $r['stock'] - $r['right'];
                        @endphp
                        <tr>
                            <td>{{ $r['name'] }}
                                <div class="text-muted sbl-small">{{ $r['sku'] }} · <a href="{{ url('/products/stock-history/' . $r['product_id'] . '?location_id=' . $location->id . '&variation_id=' . $r['variation_id']) }}">@lang('stockbook.history')</a></div>
                            </td>
                            <td class="text-right" data-l="@lang('stockbook.c_in')">{{ @num_format($came) }}</td>
                            <td class="text-right" data-l="@lang('stockbook.c_out')">{{ @num_format($went) }}</td>
                            <td class="text-right" data-l="@lang('stockbook.c_right')"><span><strong>{{ @num_format($r['right']) }}</strong> {{ $r['unit'] }}</span></td>
                            <td class="text-right" data-l="@lang('stockbook.c_stock')">{{ @num_format($r['stock']) }} {{ $r['unit'] }}</td>
                            <td class="text-right" data-l="@lang('stockbook.c_gap')"><span class="{{ $gap < 0 ? 'text-danger' : 'text-warning' }}">{{ $gap > 0 ? '+' : '' }}{{ @num_format($gap) }}</span></td>
                            <td class="text-right">
                                <form method="post" action="{{ action([\App\Http\Controllers\ReportController::class, 'adjustProductStock']) }}" class="sb-fix"
                                    data-say="{{ __('stockbook.sure', ['was' => (new \App\Utils\Util())->num_f($r['stock'], false, null, true), 'now' => (new \App\Utils\Util())->num_f($r['right'], false, null, true)]) }}">
                                    @csrf
                                    <input type="hidden" name="location_id" value="{{ $location->id }}">
                                    <input type="hidden" name="variation_id" value="{{ $r['variation_id'] }}">
                                    <button type="submit" class="btn btn-default btn-sm">@lang('stockbook.correct', ['now' => (new \App\Utils\Util())->num_f($r['right'], false, null, true)])</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endcomponent
</section>
<style>
    .sbl-head{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:10px}
    .sbl-small{font-size:12px}
    .sbl td{vertical-align:middle !important}
    @media (max-width:767px){
        .sbl thead{display:none}
        .sbl,.sbl tbody,.sbl tr,.sbl td{display:block;width:100%}
        .table-responsive{border:0}
        .sbl tr{border:1px solid #e3e6ea;border-radius:8px;margin-bottom:10px;padding:6px 4px}
        .sbl td{border:0 !important;padding:4px 10px !important}
        .sbl td[data-l]{display:flex;justify-content:space-between;gap:12px;text-align:left !important}
        .sbl td[data-l]::before{content:attr(data-l);color:#5b6472}
        .sbl .sb-fix .btn{width:100%;margin-top:4px}
    }
</style>
@endsection

@section('javascript')
<script type="text/javascript">
    $(document).ready(function () {
        $('#location_id').on('change', function () { if (this.value) { $('#sb_place_form').submit(); } });
        $(document).on('submit', '.sb-fix', function (e) {
            var form = this;
            if (form.sure) { return; }
            e.preventDefault();
            swal({title: LANG.sure, text: $(form).data('say'), icon: 'warning', buttons: [LANG.cancel, 'OK']}).then(function (ok) {
                if (ok) { form.sure = true; $(form).find('button').prop('disabled', true); form.submit(); }
            });
        });
    });
</script>
@endsection
