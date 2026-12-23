@extends('site.layout')
@section('title', __('plans.ask_t'))
@section('desc', __('plans.ask_s'))

{{-- PosInnova: someone asks for Business Plus. $own: signed in, the business asks for itself. $sent: just asked --}}
@section('content')
@php
    $seller = \App\Http\Controllers\PlanController::seller();
    $val = fn ($k, $from = null) => old($k, $own[$from ?? $k] ?? '');
    $bad = fn ($k) => $errors->has($k) ? 'bad' : '';
@endphp
<div class="paper"><div class="page">
@if ($sent)
    <div class="box" style="text-align:center;margin-top:20px" id="asked" role="status">
        <div class="okay"><svg class="ic"><use href="#i-check"/></svg></div>
        <h1 class="h2">@lang('plans.sent_t')</h1>
        <p class="lead">{{ ! empty($sent['phone']) ? __('plans.sent_s', ['name' => $sent['name'], 'phone' => $sent['phone']]) : __('plans.sent_s0') }}</p>
        <div class="btns">
            <a class="btn btn--main" rel="noopener" href="https://wa.me/{{ $seller['whatsapp'] }}?text={{ rawurlencode(__('plans.sent_wa_text', ['name' => $sent['name'] ?? ''])) }}">@lang('plans.sent_wa')</a>
            <a class="btn btn--soft" href="{{ ! empty($sent['own']) ? url('/home') : url('/') }}">@lang(! empty($sent['own']) ? 'plans.sent_home' : 'plans.sent_site')</a>
        </div>
    </div>
@else
    <h1 class="h2" style="text-align:center">@lang('plans.ask_t')</h1>
    <p class="lead" style="text-align:center">@lang($own ? 'plans.ask_s_own' : 'plans.ask_s')</p>
    @if ($errors->any())<div class="note bad" role="alert">@lang('plans.f_check')</div>@endif
    <form method="POST" action="{{ route('plus.ask') }}" class="box" data-once novalidate id="ask_form">
        @csrf
        <div aria-hidden="true" style="position:absolute;left:-9999px"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="fields">
            <div class="field all {{ $bad('name') }}"><label for="f_name">@lang('plans.f_name')</label><input id="f_name" name="name" maxlength="150" autocomplete="organization" value="{{ $val('name') }}" required>@error('name')<p class="err">{{ $message }}</p>@enderror</div>
            <div class="field {{ $bad('business_type') }}"><label for="f_type">@lang('plans.f_type')</label>
                <select id="f_type" name="business_type" required><option value="">@lang('plans.f_choose')</option>@foreach (\App\Utils\BusinessTypes::choices() as $k => $t)<option value="{{ $k }}" @selected(old('business_type', $type) === $k)>{{ $t }}</option>@endforeach</select>@error('business_type')<p class="err">{{ $message }}</p>@enderror</div>
            <div class="field {{ $bad('city') }}"><label for="f_city">@lang('plans.f_city')</label><input id="f_city" name="city" maxlength="100" autocomplete="address-level2" value="{{ $val('city') }}" required>@error('city')<p class="err">{{ $message }}</p>@enderror</div>
            <div class="field {{ $bad('person') }}"><label for="f_person">@lang('plans.f_person')</label><input id="f_person" name="person" maxlength="100" autocomplete="name" value="{{ $val('person') }}" required>@error('person')<p class="err">{{ $message }}</p>@enderror</div>
            <div class="field {{ $bad('phone') }}"><label for="f_phone">@lang('plans.f_phone')</label><input id="f_phone" name="phone" type="tel" inputmode="tel" maxlength="30" autocomplete="tel" placeholder="6XX XX XX XX" value="{{ $val('phone') }}" required>@error('phone')<p class="err">{{ $message }}</p>@enderror</div>
            <div class="field"><label for="f_branches">@lang('plans.f_branches')</label><input id="f_branches" name="branches" type="number" inputmode="numeric" min="1" max="999" value="{{ $val('branches') ?: 1 }}"></div>
            <div class="field"><label for="f_users">@lang('plans.f_users')</label><input id="f_users" name="users" type="number" inputmode="numeric" min="1" max="9999" value="{{ $val('users') }}"></div>
            <fieldset class="field all"><legend>@lang('plans.f_needs')</legend>
                <div class="ticks">@foreach (\App\Utils\PlanQuotes::NEEDS as $n)<label class="tick"><input type="checkbox" name="needs[]" value="{{ $n }}" @checked(in_array($n, (array) old('needs', [])))> @lang('plans.need_'.$n)</label>@endforeach</div></fieldset>
            <div class="field all"><label for="f_message">@lang('plans.f_message') <small>(@lang('plans.f_opt'))</small></label><textarea id="f_message" name="message" maxlength="2000">{{ old('message') }}</textarea></div>
            <div class="field all {{ $bad('email') }}"><label for="f_email">@lang('plans.f_email') <small>(@lang('plans.f_opt'))</small></label><input id="f_email" name="email" type="email" maxlength="150" autocomplete="email" value="{{ $val('email') }}">@error('email')<p class="err">{{ $message }}</p>@enderror</div>
        </div>
        <button type="submit" class="btn btn--main btn--wide" style="margin-top:20px" data-wait="@lang('plans.f_sending')">@lang('plans.f_send')</button>
        <p class="small" style="margin-top:10px;text-align:center">@lang('plans.f_private')</p>
    </form>
@endif
</div></div>
@endsection
