@extends('layouts.app')
@section('title', __('plans.i_new'))

{{-- PosInnova, administrator: someone who called or came to the office --}}
@section('content')
@include('superadmin::layouts.nav')
<section class="content">
    @include('subscription_pay.partials.css')
    <div class="sp-wrap" style="max-width:760px;">
        <h1 style="margin:0 0 14px;font-size:23px;font-weight:800;">@lang('plans.i_new')</h1>
        @if ($errors->any())<div class="sp-note bad" role="alert">@lang('plans.f_check')</div>@endif
        <form method="POST" action="{{ url('superadmin/quotations/new') }}" class="sp-card">@csrf
            <div class="row">
                <div class="col-sm-6 form-group"><label for="n_name">@lang('plans.f_name')</label><input class="form-control" id="n_name" name="name" maxlength="150" required value="{{ old('name') }}"></div>
                <div class="col-sm-6 form-group"><label for="n_type">@lang('plans.f_type')</label><select class="form-control" id="n_type" name="business_type" required><option value="">@lang('plans.f_choose')</option>@foreach (\App\Utils\BusinessTypes::choices() as $k => $t)<option value="{{ $k }}" @selected(old('business_type') === $k)>{{ $t }}</option>@endforeach</select></div>
                <div class="clearfix"></div>
                <div class="col-sm-6 form-group"><label for="n_person">@lang('plans.w_person')</label><input class="form-control" id="n_person" name="person" maxlength="100" required value="{{ old('person') }}"></div>
                <div class="col-sm-6 form-group"><label for="n_phone">@lang('plans.f_phone')</label><input class="form-control" id="n_phone" name="phone" type="tel" maxlength="30" required value="{{ old('phone') }}"></div>
                <div class="clearfix"></div>
                <div class="col-sm-6 form-group"><label for="n_city">@lang('plans.f_city')</label><input class="form-control" id="n_city" name="city" maxlength="100" value="{{ old('city') }}"></div>
                <div class="col-sm-6 form-group"><label for="n_email">@lang('plans.f_email')</label><input class="form-control" id="n_email" name="email" type="email" maxlength="150" value="{{ old('email') }}"></div>
                <div class="clearfix"></div>
                <div class="col-xs-6 col-sm-4 form-group"><label for="n_br">@lang('plans.f_branches')</label><input class="form-control" id="n_br" name="branches" type="number" min="1" max="999" value="{{ old('branches', 1) }}"></div>
                <div class="col-xs-6 col-sm-4 form-group"><label for="n_us">@lang('plans.f_users')</label><input class="form-control" id="n_us" name="users" type="number" min="1" max="9999" value="{{ old('users') }}"></div>
                <div class="col-sm-4 form-group"><label for="n_lang">@lang('plans.w_lang')</label><select class="form-control" id="n_lang" name="lang"><option value="fr">Français</option><option value="en" @selected(old('lang') === 'en')>English</option></select></div>
                <div class="clearfix"></div>
                <div class="col-xs-12 form-group"><b>@lang('plans.f_needs')</b><div class="row">@foreach (\App\Utils\PlanQuotes::NEEDS as $n)<div class="col-sm-6"><div class="checkbox" style="margin:6px 0;"><label><input type="checkbox" name="needs[]" value="{{ $n }}" @checked(in_array($n, (array) old('needs', [])))> @lang('plans.need_'.$n)</label></div></div>@endforeach</div></div>
                <div class="col-xs-12 form-group"><label for="n_msg">@lang('plans.f_message')</label><textarea class="form-control" id="n_msg" name="message" rows="3" maxlength="2000">{{ old('message') }}</textarea></div>
            </div>
            <button type="submit" class="sp-btn" style="width:auto;min-width:200px;">@lang('messages.save')</button>
        </form>
    </div>
</section>
@endsection
