@extends('layouts.app')
@section('title', __('signup.a_title'))

{{-- PosInnova: the administrator adds a business. Same fields as the public sign-up, all on one page
     (resources/views/business/partials/register_form, public/js/signup.js) --}}
@section('css')
<link rel="stylesheet" href="{{ asset('css/signup.css') }}?v={{ config('constants.asset_version') }}">
@endsection

@section('content')
@include('superadmin::layouts.nav')
@include('site.icons')
<section class="content">
    {!! Form::open(['url' => action([\Modules\Superadmin\Http\Controllers\BusinessController::class, 'store']), 'method' => 'post', 'id' => 'business_register_form', 'class' => 'su su--admin', 'files' => true, 'novalidate', 'data-fresh' => request()->fullUrl(), 'data-net' => __('signup.e_net'), 'data-top' => __('signup.e_top'), 'data-slow' => __('signup.slow')]) !!}
    <header><h1>@lang('signup.a_title')</h1><p>@lang('signup.a_lead')</p></header>
    @if (! empty($plan_request))
        <input type="hidden" name="plan_request" value="{{ $plan_request->id }}">
        <p class="su-note">@lang('plans.prefilled', ['name' => $plan_request->name])</p>
    @endif
    @include('business.partials.register_form')
    <section class="su-step" data-step="4" aria-labelledby="su_t4">
        <header><h2 id="su_t4">@lang('signup.a_s4')</h2><p>@lang('signup.a_s4_l')</p></header>
        <div class="su-fields">
            @include('business.partials.signup_field', ['n' => 'package_id', 'label' => __('signup.a_plan'), 'options' => $packages, 'pick' => __('signup.a_none')])
            @include('business.partials.signup_field', ['n' => 'paid_via', 'label' => __('signup.a_paid'), 'options' => $gateways, 'pick' => __('signup.choose'), 'msg' => __('signup.e_paid'), 'attrs' => ['data-with' => 'package_id']])
            @include('business.partials.signup_field', ['n' => 'payment_transaction_id', 'label' => __('signup.a_ref'), 'opt' => true, 'attrs' => ['maxlength' => 190, 'autocomplete' => 'off']])
        </div>
    </section>
    <div class="su-bar">
        <a class="su-back" href="{{ ! empty($plan_request) ? action([\App\Http\Controllers\PlanAdminController::class, 'show'], [$plan_request->id]) : action([\Modules\Superadmin\Http\Controllers\BusinessController::class, 'index']) }}">@lang('signup.a_cancel')</a>
        <button type="submit" class="su-go" id="su_go" data-last="@lang('signup.a_save')" data-wait="@lang('signup.creating_admin')">@lang('signup.a_save')</button>
    </div>
    {!! Form::close() !!}
</section>
@endsection

@section('javascript')
<script src="{{ asset('js/signup.js') }}?v={{ config('constants.asset_version') }}"></script>
@endsection
