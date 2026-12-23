<div class="col-md-12">
	<form action="{{action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'confirm'], [$package->id])}}" method="POST">
	 	{{ csrf_field() }}
	 	<input type="hidden" name="gateway" value="{{$k}}">
		 <input type="hidden" name="price" value="{{$package->price}}">
		 <input type="hidden" name="coupon_code" value="{{request()->get('code') ?? null}}">

	 	<button type="submit" class="sp-btn alt"> <i class="fas fa-handshake" aria-hidden="true"></i> @lang('subpay.offline_btn')</button>
	</form>
	<p class="help-block">@lang('subpay.offline_help')</p>
	<p class="help-block">{!! nl2br((string) $offline_payment_details) !!}</p>
</div>