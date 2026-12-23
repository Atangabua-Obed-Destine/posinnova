@extends('layouts.auth2')
@section('title', __('lang_v1.register'))
@section('right-max-width', 'auth-form--xl')

@section('content')

    <div class="tw-w-full">
        <div class="ia-head">
            <div class="ia-head-ic">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10l9-6.5 9 6.5"/><path d="M5 9v11h14V9"/><path d="M10 20v-6h4v6"/></svg>
            </div>
            <h1>@lang('lang_v1.auth_reg_title')</h1>
            <p>@lang('business.register_and_get_started_in_minutes')</p>
        </div>

        @if (session('status') && ! session('status.success'))<div role="alert" id="reg_error" style="margin:18px 0 0;padding:12px 14px;border:1px solid #fecdca;border-radius:12px;background:#fef3f2;color:#912018;font-weight:600;">{{ session('status.msg') }}</div>@endif
        @if (! empty($plan))
            @include('subscription_pay.partials.css')
            <div class="sp-card sp-now" id="reg_plan" style="margin:18px 0 0;">
                <div><div class="sp-muted">@lang('subpay.reg_plan')</div>
                    @if ($lite_mode && (int) $plan->trial_days > 0)
                        @php $prices = array_filter([$plan->price > 0 ? \App\Utils\SubscriptionPay::money($plan->price).' '.\App\Utils\SubscriptionPay::period($plan) : null]); @endphp
                        <b style="font-size:17px;">{{ $plan->name }}</b>: @lang('plans.reg_trial', ['n' => (int) $plan->trial_days, 'date' => \Carbon::today()->addDays((int) $plan->trial_days)->format('d/m/Y'), 'price' => implode(', ', $prices)])
                        <div class="sp-muted">@lang('plans.reg_trial_s')</div></div>
                    @else
                    <b style="font-size:17px;">{{ $plan->name }}</b>: {{ (float) $plan->price > 0 ? \App\Utils\SubscriptionPay::money($plan->price).' '.\App\Utils\SubscriptionPay::period($plan) : __('subpay.free') }}
                    @if ((float) $plan->price > 0 && \App\Utils\SubscriptionPay::ready())<div class="sp-muted">@lang('subpay.reg_pay_after')</div>@endif</div>
                    @endif
                <a href="{{ route('pricing') }}{{ request()->lang ? '?lang='.request()->lang : '' }}"><b>@lang('subpay.reg_change')</b></a>
            </div>
        @endif
        <div class="ia-card ia-card--reg">
            {!! Form::open([
                'url' => route('business.postRegister'),
                'method' => 'post',
                'id' => 'business_register_form',
                'files' => true,
            ]) !!}
            @include('business.partials.register_form', ['is_register' => true])
            {!! Form::hidden('package_id', $package_id) !!}
            {!! Form::close() !!}
        </div>
    </div>
@stop
@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            $('.change_lang').click(function() {
                window.location = "{{ route('business.getRegister') }}?lang=" + $(this).attr('value'){!! ! empty($plan) ? " + '&package=".$plan->id."'" : '' !!};
            });
        })
    </script>
@endsection
