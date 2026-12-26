<div class="sh-name">
    <b>{{ $r['name'] }}</b>
    <small>{{ $r['sku'] }}@if($many_places) · {{ $r['place'] }}@endif @if($may_count)· <a href="{{ url('/products/stock-history/'.$r['product_id'].'?location_id='.$r['location_id'].'&variation_id='.$r['variation_id']) }}" target="_blank" rel="noopener">@lang('stockbook.history')</a>@endif</small>
</div>
