{{-- PosInnova: what a new business writes about itself. Used twice: the public sign-up, in three short steps
     (business/register), and the administrator's form, on one page ($is_admin, superadmin::business.create).
     Rules and refusals: App\Utils\SignUp. Behaviour: public/js/signup.js. Look: public/css/signup.css --}}
@php
    use App\Utils\BusinessTypes; use App\Utils\CameroonPlaces; use App\Utils\PlanLevel;
    $admin = ! empty($is_admin); $lite = ! empty($lite_mode);
    $fr = app()->getLocale() === 'fr';
    $kinds = $lite ? array_merge(array_diff(BusinessTypes::TYPES, PlanLevel::PLUS_TYPES), PlanLevel::PLUS_TYPES) : BusinessTypes::TYPES;
    $pics = ['clinic' => 'heart', 'pharmacy' => 'pill', 'supermarket' => 'cart', 'restaurant' => 'fork', 'hotel' => 'bed', 'shop' => 'store', 'furniture' => 'sofa', 'warehouse' => 'truck', 'other' => 'box'];
    $regions = CameroonPlaces::regions();
    $one_currency = count($currencies) === 1;
    $min = $admin ? 5 : 6;
    // sent back by the server (a phone without scripts): open where the first refusal is
    $at = 1; foreach (['business_type' => 1, 'name' => 2, 'mobile' => 2, 'city' => 2, 'state' => 2, 'country' => 2, 'business_logo' => 2, 'first_name' => 3, 'username' => 3, 'password' => 3, 'email' => 3] as $k => $n) { if ($errors->has($k)) { $at = $n; break; } }
    $field = 'business.partials.signup_field';
@endphp
<div class="su-alert" id="su_alert" role="alert" tabindex="-1" @if (! $errors->any() && session('status.success') !== 0) hidden @endif>{{ $errors->any() ? __('signup.e_top') : session('status.msg') }}</div>

<section class="su-step{{ $at === 1 ? ' on' : '' }}" data-step="1" aria-labelledby="su_t1">
    <header><h2 id="su_t1" tabindex="-1">@lang($admin ? 'signup.a_s1' : 'signup.t1')</h2><p>@lang('signup.l1')</p></header>
    <div class="su-field{{ $errors->has('business_type') ? ' bad' : '' }}" data-f="business_type">
        <div class="reg-types" id="reg_type_grid" role="radiogroup" aria-labelledby="su_t1" aria-describedby="business_type_e">
            @foreach ($kinds as $bt)
                @php $btl = BusinessTypes::look($bt); $style = '--rt:'.$btl['brand'].';--rt-l:'.$btl['light']; @endphp
                @if ($lite && in_array($bt, PlanLevel::PLUS_TYPES, true))
                    {{-- set up by us: its card leads to the quotation form --}}
                    <a class="reg-type reg-type--plus" href="{{ route('plus.ask', array_filter(['type' => $bt, 'lang' => $fr ? 'fr' : 'en'])) }}" style="{{ $style }}"><span class="reg-type-ic"><svg class="ic" aria-hidden="true"><use href="#i-{{ $pics[$bt] }}"/></svg></span><span class="reg-type-tx"><b>@lang('bizlogin.type_'.$bt)</b><small>@lang('plans.reg_plus_t')</small></span></a>
                    @continue
                @endif
                <label class="reg-type" style="{{ $style }}"><input type="radio" name="business_type" value="{{ $bt }}" required data-msg="@lang('bizlogin.reg_type_required')" @checked(old('business_type') === $bt)><span class="reg-type-ic"><svg class="ic" aria-hidden="true"><use href="#i-{{ $pics[$bt] }}"/></svg></span><span class="reg-type-tx"><b>@lang('bizlogin.type_'.$bt)</b><small>@lang('bizlogin.type_'.$bt.'_sub')</small></span></label>
            @endforeach
        </div>
        <p class="su-err" id="business_type_e">{{ $errors->first('business_type') }}</p>
    </div>
</section>

<section class="su-step{{ $at === 2 ? ' on' : '' }}" data-step="2" aria-labelledby="su_t2">
    <header><h2 id="su_t2" tabindex="-1">@lang($admin ? 'signup.a_s2' : 'signup.t2')</h2>@if (! $admin)<p>@lang('signup.l2')</p>@endif</header>
    <div class="su-fields">
        @include($field, ['n' => 'name', 'label' => __('signup.name'), 'class' => 'all', 'msg' => __('signup.e_name'), 'attrs' => ['required' => 'required', 'maxlength' => 255, 'autocomplete' => 'organization', 'autocapitalize' => 'words', 'enterkeyhint' => 'next', 'placeholder' => __('signup.name_ph')]])
        @include($field, ['n' => 'mobile', 'label' => __('signup.phone'), 'type' => 'tel', 'opt' => ! $lite, 'msg' => __('plans.reg_phone_need'), 'attrs' => ['inputmode' => 'tel', 'maxlength' => 50, 'autocomplete' => 'tel', 'enterkeyhint' => 'next', 'placeholder' => '6XX XX XX XX'] + ($lite ? ['required' => 'required'] : [])])
        <div class="su-field{{ $errors->has('city') ? ' bad' : '' }}" data-f="city">
            <label for="city">@lang('signup.city')</label>
            <input id="city" name="city" value="{{ old('city') }}" list="su_towns" required maxlength="255" autocomplete="address-level2" autocapitalize="words" enterkeyhint="next" placeholder="@lang('signup.city_ph')" data-msg="@lang('signup.e_city')" aria-describedby="su_place city_e">
            <datalist id="su_towns">@foreach (CameroonPlaces::towns() as $town => $code)<option value="{{ $town }}" data-r="{{ $code }}">{{ $regions[$code] }}</option>@endforeach</datalist>
            <p class="su-hint" id="su_place" hidden></p>
            <p class="su-err" id="city_e">{{ $errors->first('city') }}</p>
        </div>
        {{-- the region follows from the town; it is asked only for a town that is not in the list, or another country --}}
        <div class="su-field all{{ $errors->has('state') ? ' bad' : '' }}" data-f="state" id="su_state">
            <label for="state">@lang('signup.region')</label>
            <select id="su_region" data-msg="@lang('signup.e_state')" aria-describedby="state_e" hidden><option value="">@lang('signup.region_pick')</option>@foreach ($regions as $code => $r)<option value="{{ $r }}" data-c="{{ $code }}">{{ $r }}</option>@endforeach</select>
            <input id="state" name="state" value="{{ old('state') }}" maxlength="255" autocomplete="address-level1" data-msg="@lang('signup.e_state')" aria-describedby="state_e">
            <p class="su-err" id="state_e">{{ $errors->first('state') }}</p>
        </div>
    </div>
    <details class="su-more" @if ($errors->hasAny(['country', 'time_zone', 'business_logo', 'currency_id', 'start_date'])) open @endif>
        <summary><span>@lang($lite ? 'signup.more' : ($admin ? 'signup.more' : 'signup.more_all'))</span> <small>(@lang('signup.opt'))</small><svg class="ic" aria-hidden="true"><use href="#i-plus"/></svg></summary>
        <div class="su-fields">
            <div class="su-field all{{ $errors->has('business_logo') ? ' bad' : '' }}" data-f="business_logo">
                <span class="su-label" id="su_logo_l">@lang('signup.logo')</span>
                <div class="su-logo"><span class="su-logo-pic" id="su_logo_pic"><svg class="ic" aria-hidden="true"><use href="#i-store"/></svg></span>
                    <label class="su-pick"><input type="file" id="business_logo" name="business_logo" accept="image/png,image/jpeg,image/webp,image/gif" data-msg="@lang('signup.e_logo')" aria-describedby="su_logo_l business_logo_e"><span id="su_logo_t" data-add="@lang('signup.logo_add')" data-change="@lang('signup.logo_change')">@lang('signup.logo_add')</span></label>
                    <button type="button" class="su-link" id="su_logo_x" hidden>@lang('signup.logo_remove')</button></div>
                <p class="su-err" id="business_logo_e">{{ $errors->first('business_logo') }}</p>
            </div>
            @include($field, ['n' => 'country', 'label' => __('signup.country'), 'msg' => __('signup.e_country'), 'attrs' => ['required' => 'required', 'maxlength' => 255, 'autocomplete' => 'country-name', 'data-home' => $fr ? 'Cameroun' : 'Cameroon']])
            @include($field, ['n' => 'time_zone', 'label' => __('signup.zone'), 'options' => $timezone_list, 'value' => old('time_zone', config('app.timezone')), 'msg' => __('signup.e_zone'), 'attrs' => ['required' => 'required']])
            @if ($one_currency)<input type="hidden" name="currency_id" value="{{ collect($currencies)->keys()->first() }}">
            @else @include($field, ['n' => 'currency_id', 'label' => __('signup.currency'), 'options' => $currencies, 'pick' => __('signup.choose'), 'msg' => __('signup.e_currency'), 'attrs' => ['required' => 'required']])
            @endif
            @if (! $lite)
                @include($field, ['n' => 'alternate_number', 'label' => __('signup.phone2'), 'type' => 'tel', 'attrs' => ['inputmode' => 'tel', 'maxlength' => 50]])
                @include($field, ['n' => 'website', 'label' => __('signup.website'), 'attrs' => ['inputmode' => 'url', 'maxlength' => 255, 'autocapitalize' => 'none']])
                @include($field, ['n' => 'start_date', 'label' => __('signup.started'), 'type' => 'date', 'msg' => __('signup.e_date'), 'attrs' => ['max' => date('Y-m-d')]])
                @if (! $admin)
                    @include($field, ['n' => 'fy_start_month', 'label' => __('signup.year'), 'options' => $months, 'value' => old('fy_start_month', 1)])
                    @include($field, ['n' => 'accounting_method', 'label' => __('signup.stock_method'), 'options' => $accounting_methods, 'value' => old('accounting_method', 'fifo')])
                    @foreach ([1, 2] as $i)
                        @include($field, ['n' => 'tax_label_'.$i, 'label' => __('signup.tax'.$i), 'attrs' => ['maxlength' => 10, 'placeholder' => __('signup.tax_ph')]])
                        @include($field, ['n' => 'tax_number_'.$i, 'label' => __('signup.tax'.$i.'_no'), 'attrs' => ['maxlength' => 100]])
                    @endforeach
                @endif
            @endif
        </div>
    </details>
</section>

<section class="su-step{{ $at === 3 ? ' on' : '' }}" data-step="3" aria-labelledby="su_t3">
    <header><h2 id="su_t3" tabindex="-1">@lang($admin ? 'signup.a_s3' : 'signup.t3')</h2>@if (! $admin)<p>@lang('signup.l3')</p>@endif</header>
    <div class="su-fields">
        <div class="su-pair all">
            @include($field, ['n' => 'first_name', 'label' => __('signup.first'), 'msg' => __($admin ? 'signup.a_first' : 'signup.e_first'), 'attrs' => ['required' => 'required', 'maxlength' => 255, 'autocomplete' => $admin ? 'off' : 'given-name', 'autocapitalize' => 'words', 'enterkeyhint' => 'next']])
            @include($field, ['n' => 'last_name', 'label' => __('signup.last'), 'opt' => true, 'attrs' => ['maxlength' => 255, 'autocomplete' => $admin ? 'off' : 'family-name', 'autocapitalize' => 'words', 'enterkeyhint' => 'next']])
        </div>
        @include($field, ['n' => 'username', 'label' => __('signup.user'), 'class' => 'all', 'hint' => __($admin ? 'signup.user_h_admin' : 'signup.user_h_name'), 'msg' => __('signup.e_user'), 'attrs' => ['required' => 'required', 'minlength' => 4, 'maxlength' => 255, 'autocomplete' => $admin ? 'off' : 'username', 'autocapitalize' => 'none', 'autocorrect' => 'off', 'spellcheck' => 'false', 'enterkeyhint' => 'next', 'data-taken' => __('signup.e_user_taken'), 'data-check' => route('business.postCheckUsername')] + ($admin ? [] : ['data-phone-hint' => __('signup.user_h')])])
        <div class="su-field all{{ $errors->has('password') ? ' bad' : '' }}" data-f="password">
            <label for="password">@lang('signup.password')</label>
            <div class="su-eye"><input id="password" name="password" type="password" required minlength="{{ $min }}" maxlength="255" autocomplete="new-password" autocapitalize="none" spellcheck="false" enterkeyhint="next" data-msg="@lang('signup.e_password', ['n' => $min])" data-same="{{ $admin ? '' : __('signup.e_password_name') }}" aria-describedby="password_h password_e"><button type="button" id="su_eye" aria-pressed="false" aria-controls="password" data-show="@lang('signup.show')" data-hide="@lang('signup.hide')">@lang('signup.show')</button></div>
            <p class="su-hint" id="password_h">@lang($admin ? 'signup.password_h_admin' : 'signup.password_h', ['n' => $min])</p>
            <p class="su-err" id="password_e">{{ $errors->first('password') }}</p>
        </div>
        @include($field, ['n' => 'email', 'label' => __('signup.email'), 'type' => 'email', 'opt' => true, 'class' => 'all', 'hint' => $admin ? null : __('signup.email_h'), 'msg' => __('signup.e_email'), 'attrs' => ['inputmode' => 'email', 'maxlength' => 255, 'autocomplete' => $admin ? 'off' : 'email', 'autocapitalize' => 'none', 'enterkeyhint' => 'done']])
        @if ($admin)
            @include($field, ['n' => 'surname', 'label' => __('signup.title'), 'opt' => true, 'attrs' => ['maxlength' => 10, 'placeholder' => __('signup.title_ph'), 'autocomplete' => 'off']])
            @include($field, ['n' => 'language', 'label' => __('signup.a_lang'), 'options' => ['fr' => 'Français', 'en' => 'English'], 'value' => old('language', ! empty($plan_request) ? $plan_request->lang : config('app.locale'))])
        @endif
        @if (! empty($system_settings['superadmin_enable_register_tc']) && ! empty($is_register))
            <div class="su-field all" data-f="accept_tc">
                <label class="su-tick"><input type="checkbox" name="accept_tc" value="1" required data-msg="@lang('signup.e_terms')" aria-describedby="accept_tc_e"> <span>@lang('signup.terms')</span></label>
                <p class="su-err" id="accept_tc_e"></p>
                @if (! empty($system_settings['superadmin_register_tc']))<details class="su-terms"><summary>@lang('signup.terms_read')</summary><div>{!! $system_settings['superadmin_register_tc'] !!}</div></details>@endif
            </div>
        @endif
        @if (config('constants.enable_recaptcha') && ! empty($is_register))
            <div class="su-field all" data-f="g-recaptcha-response"><div id="recaptcha-container" data-key="{{ config('constants.google_recaptcha_key') }}"></div><p class="su-err" id="g-recaptcha-response_e">{{ $errors->first('g-recaptcha-response') }}</p></div>
        @endif
    </div>
</section>
