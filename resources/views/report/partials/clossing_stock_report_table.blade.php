<table class="table table-striped">
    <tr>
        <th>{{ __('report.closing_stock') }} <br><small class="text-muted">(@lang('lang_v1.by_purchase_price'))</small>:</th>
        <td>
            <span class="display_currency" data-currency_symbol="true">{{$data['closing_stock']}}</span>
        </td>
    </tr>
    <tr>
        <th>{{ __('report.closing_stock') }} <br><small class="text-muted">(@lang('lang_v1.by_sale_price'))</small>:</th>
        <td>
        @if(isset($stocks['closing_stock_by_sp']))
            <span class="display_currency" data-currency_symbol="true">{{ $stocks['closing_stock_by_sp'] }}</span>
        @else
             <span id="closing_stock_by_sp"><i class="fa fa-sync fa-spin fa-fw "></i></span>
        @endif
        </td>
    </tr>
    <tr>
        <th>{{ __('home.total_sell') }}: <br>
            <!-- sub type for total sales -->
            @if(count($data['total_sell_by_subtype']) > 1)
            <ul>
                @foreach($data['total_sell_by_subtype'] as $sell)
                    <li>
                        <span class="display_currency" data-currency_symbol="true">
                            {{$sell->total_before_tax}}    
                        </span>
                        @if(!empty($sell->sub_type))
                            &nbsp;<small class="text-muted">({{ucfirst($sell->sub_type)}})</small>
                        @endif
                    </li>
                @endforeach
            </ul>
            @endif
            <small class="text-muted">
                (@lang('product.exc_of_tax'), @lang('sale.discount'))
            </small>
            {{-- PosInnova: where the sales were made (till, patient bills, hotel...) and goods / services
                 (stock products, account 701 / services, 706), App\Utils\SaleOrigin --}}
            @php
                $pi_so = $data['sales_by_origin'] ?? [];
                $pi_so_goods = array_sum(array_column($pi_so, 'goods'));
                $pi_so_services = array_sum(array_column($pi_so, 'services'));
            @endphp
            @if (count($pi_so) > 1 || abs($pi_so_services) > 0.005)
                <div id="pl_sales_origin" style="font-weight:normal;font-size:12.5px;margin-top:6px;">
                    @if (count($pi_so) > 1)
                        @foreach ($pi_so as $r)
                            <div>{{ $r['label'] }}: <span class="display_currency" data-currency_symbol="true">{{ $r['total'] }}</span>
                                @if (abs($r['services']) > 0.005 && abs($r['goods']) > 0.005)
                                    <small class="text-muted">({{ __('lang_v1.so_goods') }} <span class="display_currency" data-currency_symbol="true">{{ $r['goods'] }}</span>,
                                        {{ __('lang_v1.so_services') }} <span class="display_currency" data-currency_symbol="true">{{ $r['services'] }}</span>)</small>
                                @endif
                            </div>
                        @endforeach
                    @endif
                    <div style="margin-top:3px;">
                        <strong>{{ __('lang_v1.so_goods_sold') }}</strong>: <span class="display_currency" data-currency_symbol="true">{{ $pi_so_goods }}</span>
                        &middot; <strong>{{ __('lang_v1.so_services_sold') }}</strong>: <span class="display_currency" data-currency_symbol="true">{{ $pi_so_services }}</span>
                    </div>
                </div>
            @endif
        </th>
        <td>
            <span class="display_currency" data-currency_symbol="true">{{$data['total_sell']}}</span>
        </td>
    </tr>
    <tr>
        <th>{{ __('lang_v1.total_sell_shipping_charge') }}:</th>
        <td>
            <span class="display_currency" data-currency_symbol="true">{{$data['total_sell_shipping_charge']}}</span>
        </td>
    </tr>
    <tr>
        <th>{{ __('lang_v1.sell_additional_expense') }}:</th>
        <td>
            <span class="display_currency" data-currency_symbol="true">{{$data['total_sell_additional_expense']}}</span>
        </td>
    </tr>
    <tr>
        <th>{{ __('report.total_stock_recovered') }}:</th>
        <td>
             <span class="display_currency" data-currency_symbol="true">{{$data['total_recovered']}}</span>
        </td>
    </tr>
    <tr>
        <th>{{ __('lang_v1.total_purchase_return') }}:</th>
        <td>
             <span class="display_currency" data-currency_symbol="true">{{$data['total_purchase_return']}}</span>
        </td>
    </tr>
    <tr>
        <th>{{ __('lang_v1.total_purchase_discount') }}:</th>
        <td>
            <span class="display_currency" data-currency_symbol="true">{{$data['total_purchase_discount']}}</span>
        </td>
    </tr>
    <tr>
        <th>{{ __('lang_v1.total_sell_round_off') }}:</th>
        <td>
            <span class="display_currency" data-currency_symbol="true">{{$data['total_sell_round_off']}}</span>
        </td>
    </tr>
    <tr>
        <td colspan="2">
        &nbsp;
        </td>
    </tr>
    @foreach($data['right_side_module_data'] as $module_data)
        <tr>
            <th>{{ $module_data['label'] }}:</th>
            <td>
                <span class="display_currency" data-currency_symbol="true">{{ $module_data['value'] }}</span>
            </td>
        </tr>
    @endforeach
</table>