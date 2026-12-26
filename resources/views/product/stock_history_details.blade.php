@php
	$common_settings = session()->get('business.common_settings');
@endphp
<div class="row">
	<div class="col-md-12">
		<h4>{{$stock_details['variation']}}</h4>
		@if($say === 'kept')
			@php $q = fn ($n) => '<span class="display_currency" data-is_quantity="true">' . (float) $n . '</span> ' . e($stock_details['unit']); @endphp
			<div class="sb-kept" role="status">
				<strong>@lang('stockbook.kept')</strong>
				<div>{!! __('stockbook.kept_say', ['was' => $q($stock_details['current_stock']), 'now' => $q($stock_details['right'])]) !!}</div>
			</div>
		@elseif($say !== 'same')
			@php $q = fn ($n) => '<span class="display_currency" data-is_quantity="true">' . (float) $n . '</span> ' . e($stock_details['unit']); @endphp
			<div class="sb-differs" role="status">
				<div>
					<strong>@lang('stockbook.differs')</strong>
					<div>{!! __($say === 'fix' ? 'stockbook.differs_say' : 'stockbook.count_say', ['was' => $q($stock_details['current_stock']), 'now' => $q($stock_details['right']), 'left' => $q($left)]) !!}</div>
					@if ($say === 'count' && $paper > 0)
						<div>@lang('stockbook.paper_say', ['n' => $q($paper)])</div>
					@endif
				</div>
				@if($may_correct)
					<button type="button" class="btn btn-primary sb-correct" data-variation="{{ $variation_id }}" data-location="{{ $location_id }}"
						data-was="{{ $stock_details['current_stock'] }}" data-now="{{ $stock_details['right'] }}">{!! __('stockbook.correct', ['now' => $q($stock_details['right'])]) !!}</button>
				@else
					<span class="text-muted">@lang('stockbook.ask')</span>
				@endif
			</div>
		@endif
	</div>
	<div class="col-md-4 col-sm-4 col-xs-12">
		<strong>@lang('stockbook.g_in')</strong>
		<table class="table table-condensed">
			<tr>
				<th>@lang('report.total_purchase')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_purchase']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			<tr>
				<th>@lang('lang_v1.opening_stock')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_opening_stock']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			<tr>
				<th>@lang('stockbook.t_sell_return')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_sell_return']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			<tr>
				<th>@lang('stockbook.t_transfer_in')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_purchase_transfer']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@if((float) $stock_details['total_ward_back'] != 0)
			<tr>
				<th>@lang('stockbook.t_ward_back')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_ward_back']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@endif
			@if((float) $stock_details['total_made'] != 0)
			<tr>
				<th>@lang('stockbook.t_made')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_made']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@endif
		</table>
	</div>
	<div class="col-md-4 col-sm-4 col-xs-12">
		<strong>@lang('stockbook.g_out')</strong>
		<table class="table table-condensed">
			<tr>
				<th>@lang('lang_v1.total_sold')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_sold']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			<tr>
				<th>@lang('stockbook.t_adjusted')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_adjusted']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			<tr>
				<th>@lang('stockbook.t_purchase_return')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_purchase_return']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			
			<tr>
				<th>@lang('stockbook.t_transfer_out')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_sell_transfer']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@if((float) $stock_details['total_issued'] != 0)
			<tr>
				<th>@lang('stockbook.t_issue')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_issued']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@endif
			@if((float) $stock_details['total_used'] != 0)
			<tr>
				<th>@lang('stockbook.t_used')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['total_used']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@endif
		</table>
	</div>

	<div class="col-md-4 col-sm-4 col-xs-12">
		<strong>@lang('lang_v1.totals')</strong>
		<table class="table table-condensed">
			<tr>
				<th>@lang('report.current_stock')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['current_stock']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@if($say !== 'same')
			<tr>
				<th>@lang('stockbook.by_moves')</th>
				<td>
					<span class="display_currency" data-is_quantity="true">{{$stock_details['right']}}</span> {{$stock_details['unit']}}
				</td>
			</tr>
			@endif
		</table>
	</div>
</div>
<div class="row">
	<div class="col-md-12">
		<hr>
		<div class="sb-scroll">
		<table class="table table-slim" id="stock_history_table">
			<thead>
			<tr>
				<th>@lang('lang_v1.type')</th>
				<th>@lang('lang_v1.quantity_change')</th>
				@if(!empty($common_settings['enable_secondary_unit']))
					<th>@lang('lang_v1.quantity_change') (@lang('lang_v1.secondary_unit'))</th>
				@endif
				<th>@lang('lang_v1.new_quantity')</th>
				@if(!empty($common_settings['enable_secondary_unit']))
					<th>@lang('lang_v1.new_quantity') (@lang('lang_v1.secondary_unit'))</th>
				@endif
				<th>@lang('lang_v1.date')</th>
				<th>@lang('purchase.ref_no')</th>
				<th>@lang('lang_v1.customer_supplier_info')</th>
			</tr>
			</thead>
			<tbody>
			@forelse($stock_history as $history)
				<tr>
					<td>{{$history['type_label']}}
						@if($history['elsewhere'] !== '')
							<div class="sb-away"><i class="fas fa-map-marker-alt" aria-hidden="true"></i> {{ $history['elsewhere'] }}</div>
						@endif
					</td>
					@if($history['quantity_change'] > 0 )
						<td class="text-success"> +<span class="display_currency" data-is_quantity="true">{{$history['quantity_change']}}</span>
						</td>
					@else
						<td class="text-danger"><span class="display_currency text-danger" data-is_quantity="true">{{$history['quantity_change']}}</span>
						</td>
					@endif

					@if(!empty($common_settings['enable_secondary_unit']))
						@if($history['quantity_change'] > 0 )
							<td class="text-success">
								@if(!empty($history['purchase_secondary_unit_quantity']))
									+<span class="display_currency" data-is_quantity="true">{{$history['purchase_secondary_unit_quantity']}}</span> {{$stock_details['second_unit']}}
								@endif
							</td>
						@else
							<td class="text-danger">
								@if(!empty($history['sell_secondary_unit_quantity']))
									-<span class="display_currency" data-is_quantity="true">{{$history['sell_secondary_unit_quantity']}}</span> {{$stock_details['second_unit']}}
								@endif
							</td>
						@endif
					@endif
					<td>
						<span class="display_currency" data-is_quantity="true">{{$history['stock']}}</span>
					</td>
					@if(!empty($common_settings['enable_secondary_unit']))
						<td>
							@if(!empty($stock_details['second_unit']))
								<span class="display_currency" data-is_quantity="true">{{$history['stock_in_second_unit']}}</span> {{$stock_details['second_unit']}}
							@endif
						</td>
					@endif
					<td>{{@format_datetime($history['date'])}}</td>
					<td>
						{{$history['ref_no']}}

						@if(!empty($history['additional_notes']))
							@if(!empty($history['ref_no']))
							<br>
							@endif
							{{$history['additional_notes']}}
						
						@endif
					</td>
					<td>
						{{$history['contact_name'] ?? '--'}} 
						@if(!empty($history['supplier_business_name']))
						 - {{$history['supplier_business_name']}}
						@endif
					</td>
				</tr>
			@empty
				<tr><td colspan="5" class="text-center">
					@lang('lang_v1.no_stock_history_found')
				</td></tr>
			@endforelse
			</tbody>
		</table>
		</div>
	</div>
</div>
@if(count($sent_elsewhere))
	<div class="sb-elsewhere">
		<strong>@lang('stockbook.elsewhere_t')</strong>
		<ul>
			@foreach($sent_elsewhere as $x)
				<li><span class="text-muted">{{@format_date($x->date)}} · {{ $x->ref_no }}</span>
					{!! __('stockbook.elsewhere_l', ['qty' => '<span class="display_currency" data-is_quantity="true">' . (float) $x->q . '</span> ' . e($stock_details['unit']), 'to' => '<b>' . e($x->to) . '</b>']) !!}</li>
			@endforeach
		</ul>
	</div>
@endif
<style>
	.sb-differs{display:flex;flex-wrap:wrap;gap:10px 16px;align-items:center;justify-content:space-between;border:1px solid #f0c36d;background:#fff8e6;color:#5c4100;border-radius:8px;padding:12px 14px;margin:4px 0 14px}
	.sb-kept{border:1px solid #b7d9c2;background:#f1faf4;color:#1d4d2f;border-radius:8px;padding:12px 14px;margin:4px 0 14px}
	.sb-differs > div{flex:1 1 280px;min-width:0}
	.sb-differs .btn{white-space:normal}
	.sb-away{font-size:12px;color:#5b6472;margin-top:2px}
	@media (max-width:767px){.sb-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}.sb-scroll th,.sb-scroll td{padding-right:14px !important}.sb-away{min-width:150px}}
	.sb-elsewhere{margin-top:14px;font-size:13px}
	.sb-elsewhere ul{margin:6px 0 0;padding-left:18px}
</style>
