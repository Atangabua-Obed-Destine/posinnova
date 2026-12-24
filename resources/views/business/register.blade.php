@extends('site.layout')
@section('title', __('signup.page'))
@section('bare', '1')

{{-- PosInnova: a business signs up. Three short steps, made for a telephone; beside them on a wide screen, the
     receipt its customers will get, writing itself. Fields: business/partials/register_form --}}
@section('head')
<link rel="stylesheet" href="{{ asset('css/signup.css') }}?v={{ config('constants.asset_version') }}">
@endsection

@section('content')
@php
    $lang = app()->getLocale() === 'fr' ? 'fr' : 'en';
    $free = $lite_mode && (int) $plan->trial_days > 0 ? (int) $plan->trial_days : 0;
    $price = ! empty($plan) && (float) $plan->price > 0 ? str_replace(' ', "\u{a0}", \App\Utils\SubscriptionPay::money($plan->price)).' '.\App\Utils\SubscriptionPay::period($plan) : null;
    $kinds = array_keys(__('signup.r_items')); $receipts = __('signup.r_items'); $now = \Carbon::now(config('app.timezone'));
@endphp
<div class="su-page">
<div class="su-main">
    <h1 class="sr">@lang('signup.page')</h1>
    <form method="POST" action="{{ route('business.postRegister') }}" id="business_register_form" class="su su--steps" enctype="multipart/form-data" novalidate
        data-kept="pi_signup" data-fresh="{{ route('business.getRegister') }}" data-net="@lang('signup.e_net')" data-top="@lang('signup.e_top')" data-slow="@lang('signup.slow')">
        @csrf
        <input type="hidden" name="lang" value="{{ $lang }}"><input type="hidden" name="language" value="{{ $lang }}"><input type="hidden" name="package_id" value="{{ $package_id }}">
        <ol class="su-prog" aria-label="@lang('signup.page')">@foreach ([1, 2, 3] as $i)<li data-p="{{ $i }}" @if ($i === 1) aria-current="step" @endif><span class="sr">@lang('signup.step', ['n' => $i])</span> @lang('signup.s'.$i)</li>@endforeach</ol>
        @if (! empty($plan))
            <div class="su-plan" id="reg_plan">
                @if ($free)<b>@lang('signup.free', ['n' => $free])</b> <span>@lang('signup.free_s', ['price' => $price])</span>
                @else<b>{{ $plan->name }}@if ($price): {{ $price }}@endif</b>@if ($price && \App\Utils\SubscriptionPay::ready()) <span>@lang('subpay.reg_pay_after')</span>@endif
                @endif <a href="{{ route('pricing', ['lang' => $lang]) }}">@lang('signup.change')</a></div>
        @endif
        @include('business.partials.register_form', ['is_register' => true])
        <div class="su-links"><p>@lang('signup.have') <a href="{{ route('login', ['lang' => $lang]) }}">@lang('signup.sign_in')</a></p><p><a href="https://wa.me/{{ \App\Http\Controllers\PlanController::seller()['whatsapp'] }}" rel="noopener" target="_blank">@lang('signup.help')</a></p></div>
        <div class="su-bar">
            @if ($free)<p class="su-free">@lang('signup.free_end', ['date' => \Carbon::today()->addDays($free)->format('d/m/Y')])</p>@endif
            <button type="button" class="su-back" id="su_back" aria-label="@lang('signup.back')"><svg class="ic" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
            <button type="submit" class="su-go" id="su_go" data-next="@lang('signup.next')" data-last="@lang('signup.create')" data-wait="@lang('signup.creating')">@lang('signup.create')</button>
        </div>
    </form>
</div>
<aside class="su-side paper" aria-hidden="true">
    <div class="su-print"><i class="su-mouth"></i>
        <div class="su-slip" id="su_slip" data-items="{{ json_encode($receipts, JSON_UNESCAPED_UNICODE) }}">
            <span class="su-slip-logo" id="r_logo" hidden></span>
            <b class="su-slip-name" id="r_name" data-none="@lang('signup.r_name')">@lang('signup.r_name')</b>
            <p><span id="r_city" data-none="@lang('signup.r_city')">@lang('signup.r_city')</span><br><span id="r_phone" data-none="@lang('signup.r_phone')">@lang('signup.r_phone')</span></p>
            <p class="su-slip-row"><span>@lang('signup.r_no')</span><span>{{ $now->format('d/m/Y H:i') }}</span></p>
            <div id="r_items">@foreach ($receipts['shop'] as [$t, $a])<p class="su-slip-row"><span>{{ $t }}</span><span>{{ number_format($a, 0, '', $lang === 'en' ? ',' : ' ') }}</span></p>@endforeach</div>
            <p class="su-slip-row su-slip-tot"><span>@lang('signup.r_total')</span><span id="r_total">{{ number_format(array_sum(array_column($receipts['shop'], 1)), 0, '', $lang === 'en' ? ',' : ' ') }} FCFA</span></p>
            <p class="su-slip-ok">@lang('signup.r_paid')</p><p>@lang('signup.r_thanks')</p>
        </div>
    </div>
    <p class="su-cap">@lang('signup.r_cap')</p>
</aside>
</div>
@endsection

@section('scripts')
<script src="{{ asset('js/signup.js') }}?v={{ config('constants.asset_version') }}" defer></script>
@if (config('constants.enable_recaptcha'))<script src="https://www.google.com/recaptcha/api.js?render=explicit" async defer></script>@endif
@endsection
