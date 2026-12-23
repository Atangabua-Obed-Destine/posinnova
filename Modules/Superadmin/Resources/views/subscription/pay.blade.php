@extends('layouts.app')
@section('title', __('subpay.pay_title'))

{{-- PosInnova: what is bought, from when to when, the amount; Mobile Money first, the other ways below --}}
@section('content')
<section class="content">
    @include('superadmin::layouts.partials.currency')
    @include('subscription_pay.partials.css')
    @php
        $sp = \App\Utils\SubscriptionPay::class;
        $mm = isset($gateways['fapshi']) ? $sp::quote($offer['price']) : null;
        $others = collect($gateways)->except('fapshi');
        $list = (float) $package->price;
        // the older payment forms below read the price from the package
        $package->price = number_format($offer['price'], 2, '.', '');
    @endphp
    <div class="sp-wrap sp-narrow">
        @if (! empty($form_register))
            <ol class="sp-steps"><li class="done"><i>&#10003;</i>@lang('subpay.step_1')</li><li class="done"><i>&#10003;</i>@lang('subpay.step_2')</li><li class="now"><i>3</i>@lang('subpay.step_3')</li></ol>
        @endif
        <p style="margin:0 0 10px;"><a href="{{ action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'index']) }}">&lsaquo; @lang('subpay.back')</a></p>

        <div class="sp-card">
            <h2>@lang('subpay.pay_title')</h2>
            <table class="sp-sum" id="sp_sum">
                <tr><td>@lang('subpay.sum_plan')</td><td>{{ $package->name }}</td></tr>
                <tr><td>@lang('subpay.sum_from')</td><td>{{ $starts->isToday() ? __('subpay.today') : $sp::date($starts) }}
                    @if (! $starts->isToday())<small>@lang('subpay.after_current')</small>@endif</td></tr>
                <tr><td>@lang('subpay.sum_to')</td><td>{{ $sp::date($ends) }}</td></tr>
                <tr><td>@lang('subpay.sum_price')</td><td>{{ $sp::money($list) }} <small>{{ $sp::period($package) }}</small></td></tr>
                @if ($offer['code'])<tr><td>@lang('subpay.sum_coupon') {{ $offer['code'] }}</td><td>&minus; {{ $sp::money($offer['discount']) }}</td></tr>@endif
                @if ($mm && $mm['fee'] > 0)<tr><td>@lang('subpay.sum_fee')</td><td>{{ $sp::money($mm['fee']) }}</td></tr>@endif
                <tr class="tot"><td>@lang('subpay.sum_total')</td><td id="sp_total">{{ $sp::money($mm ? $mm['amount'] : $offer['price']) }}</td></tr>
            </table>
            @if ($coupon_status['status'] === 'danger')
                <div class="sp-note bad" id="sp_coupon_bad">{{ $coupon_status['msg'] }}</div>
            @elseif ($offer['code'])
                <div class="sp-note good">@lang('subpay.coupon_ok', ['amount' => $sp::money($offer['discount'])])</div>
            @endif
            <details class="sp-fold" style="margin-top:10px;" {{ $coupon_status['status'] === 'danger' ? 'open' : '' }}>
                <summary>@lang('subpay.coupon_have')</summary>
                <form method="get" id="coupon_check" class="sp-row" style="margin-top:6px;">
                    <input type="text" name="code" class="form-control" value="{{ request()->get('code') }}" required aria-label="@lang('subpay.sum_coupon')" autocomplete="off">
                    <button type="submit" class="sp-btn alt">@lang('subpay.coupon_apply')</button>
                </form>
            </details>
        </div>

        @if ($mm)
            <div class="sp-card" id="sp_mm">
                <div class="sp-mm"><span class="mtn">MTN MoMo</span><span class="om">Orange Money</span></div>
                @if (\App\Utils\SubscriptionPay::client()->env() === 'sandbox')<div class="sp-note warn">@lang('subpay.mm_test')</div>@endif
                <form method="POST" action="{{ url('subscription/'.$package->id.'/mobile-money') }}" id="sp_mm_form">
                    @csrf
                    <input type="hidden" name="code" value="{{ $offer['code'] }}">
                    <button type="submit" class="sp-btn" id="sp_mm_btn" data-wait="@lang('subpay.mm_wait')"><i class="fas fa-mobile-alt" aria-hidden="true"></i> @lang('subpay.mm_btn', ['amount' => $sp::money($mm['amount'])])</button>
                </form>
                <p class="sp-muted" style="margin:10px 0 0;">@lang('subpay.mm_help')</p>
            </div>
        @endif

        @if ($others->isNotEmpty())
            <div class="sp-card" id="sp_others">
                <h2>@lang($mm ? 'subpay.other_ways' : 'subpay.pay_title')</h2>
                @foreach ($others as $k => $v)
                    <div class="row" id="paymentdiv_{{ $k }}" style="margin-bottom:12px;">
                        @includeIf('superadmin::subscription.partials.pay_'.$k)
                    </div>
                @endforeach
            </div>
        @elseif (! $mm)
            <div class="sp-card"><div class="sp-note">@lang('subpay.no_way')</div></div>
        @endif
    </div>
</section>
@endsection

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            // one tap, one payment
            $('#sp_mm_form').on('submit', function() {
                var b = $('#sp_mm_btn');
                setTimeout(function() { b.prop('disabled', true).text(b.data('wait')); }, 0);
            });
            // back from the payment page with the browser's arrow: the button works again
            window.addEventListener('pageshow', function(e) { if (e.persisted) { location.reload(); } });
        });
    </script>
@endsection
