{{-- The patient's own PIN. $first: he signed in with a PIN made by the system (sent by WhatsApp or given at
     reception) and must choose his own before anything else; otherwise a change from his profile, asking the
     current PIN first. 4 to 6 digits, not an easy one (0000, 1234), not the same as before. --}}
@extends('patient_portal.layouts.portal')
@section('title', $first ? __('clinic.pin_choose_title') : __('clinic.pin_change'))
@section('heading', __('clinic.pin_heading'))
@php $portal_group = 'profile'; @endphp

@unless ($first)
@section('back')
    <a href="{{ route('portal.profile') }}" class="portal-press tw-inline-flex tw-items-center tw-gap-1 tw-text-indigo-600 tw-font-medium"><i class="fas fa-chevron-left"></i> <span class="tw-hidden sm:tw-inline">@lang('lang_v1.my_profile')</span></a>
@endsection
@endunless

@section('content')
@php
    $field = 'tw-w-full tw-rounded-xl tw-border tw-border-gray-300 tw-bg-white tw-text-gray-900 tw-px-3 tw-py-3 tw-text-lg tw-tracking-widest focus:tw-ring-2 focus:tw-ring-indigo-500 focus:tw-border-indigo-500';
@endphp
<form method="POST" action="{{ route('portal.pin-update') }}" class="tw-space-y-4" id="pin_form" novalidate>
    @csrf
    <div class="tw-rounded-2xl tw-bg-white tw-ring-1 tw-ring-gray-200 tw-shadow-sm tw-p-4 tw-space-y-4">
        <div class="tw-flex tw-gap-3 tw-items-start" id="pin_intro">
            <span class="tw-inline-flex tw-items-center tw-justify-center tw-w-10 tw-h-10 tw-rounded-xl tw-bg-indigo-50 tw-text-indigo-600 tw-shrink-0"><i class="fas fa-key"></i></span>
            <div><p class="tw-text-base tw-font-semibold tw-text-gray-900 tw-m-0" id="pin_title">{{ $first ? __('clinic.pin_choose_title') : __('clinic.pin_change') }}</p>
                <p class="tw-text-sm tw-text-gray-600 tw-m-0">{{ $first ? __('clinic.pin_choose_intro') : __('clinic.pin_change_intro') }}</p></div>
        </div>
        @unless ($first)
            <div>
                <label for="current_pin" class="tw-block tw-text-sm tw-font-medium tw-text-gray-700 tw-mb-1.5">@lang('clinic.pin_current')</label>
                <input type="password" id="current_pin" name="current_pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="current-password" class="{{ $field }}" required>
                @error('current_pin')<p class="tw-text-sm tw-text-red-600 tw-mt-1" id="err_current_pin">{{ $message }}</p>@enderror
            </div>
        @endunless
        <div>
            <label for="new_pin" class="tw-block tw-text-sm tw-font-medium tw-text-gray-700 tw-mb-1.5">@lang('clinic.pin_new')</label>
            <input type="password" id="new_pin" name="new_pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="new-password" class="{{ $field }}" required @if ($first) autofocus @endif>
            <p class="tw-text-xs tw-text-gray-500 tw-mt-1">@lang('clinic.pin_rules')</p>
            @error('new_pin')<p class="tw-text-sm tw-text-red-600 tw-mt-1" id="err_new_pin">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="new_pin_confirmation" class="tw-block tw-text-sm tw-font-medium tw-text-gray-700 tw-mb-1.5">@lang('clinic.pin_again')</label>
            <input type="password" id="new_pin_confirmation" name="new_pin_confirmation" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="new-password" class="{{ $field }}" required>
            @error('new_pin_confirmation')<p class="tw-text-sm tw-text-red-600 tw-mt-1" id="err_new_pin_confirmation">{{ $message }}</p>@enderror
        </div>
        <label class="tw-flex tw-items-center tw-gap-2 tw-text-sm tw-text-gray-600 tw-cursor-pointer" style="min-height:40px;">
            <input type="checkbox" id="pin_show" style="width:18px; height:18px;"> @lang('clinic.pin_show')
        </label>
    </div>
    <button type="submit" id="pin_save" class="login-press portal-press tw-w-full tw-rounded-xl tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-font-semibold tw-py-3 tw-text-sm tw-shadow-lg"><i class="fas fa-check"></i> @lang('clinic.pin_save')</button>
</form>
@if ($first)
    <form method="POST" action="{{ route('portal.logout') }}" class="tw-text-center tw-mt-3">
        @csrf
        <button type="submit" class="tw-text-sm tw-text-gray-500 tw-underline" style="min-height:40px;">@lang('clinic.pin_later_signout')</button>
    </form>
@endif
<script>
(function () {
    var ids = ['current_pin', 'new_pin', 'new_pin_confirmation'];
    ids.forEach(function (id) {
        var el = document.getElementById(id);
        if (el) { el.addEventListener('input', function () { var v = el.value.replace(/\D+/g, '').slice(0, 6); if (v !== el.value) { el.value = v; } }); }
    });
    document.getElementById('pin_show').addEventListener('change', function () {
        var t = this.checked ? 'text' : 'password';
        ids.forEach(function (id) { var el = document.getElementById(id); if (el) { el.type = t; } });
    });
})();
</script>
@endsection
