@if(empty($is_admin))
    <h3>@lang('business.business')</h3>
@endif
{!! Form::hidden('language', request()->lang); !!}

<fieldset>
<legend class="text-black">@lang('business.business_details'):</legend>
{{-- the kind of business: switches on what it needs, and the look of its own sign-in page (App\Utils\BusinessTypes) --}}
<div class="col-md-12">
    <div class="form-group">
        <label>@lang('bizlogin.reg_type') *</label>
        <p class="help-block" style="margin-top:0;">@lang('bizlogin.reg_type_help')</p>
        <div class="reg-types" id="reg_type_grid" role="radiogroup" aria-label="@lang('bizlogin.reg_type')">
            @foreach (! empty($lite_mode) ? array_merge(array_diff(\App\Utils\BusinessTypes::TYPES, \App\Utils\PlanLevel::PLUS_TYPES), \App\Utils\PlanLevel::PLUS_TYPES) : \App\Utils\BusinessTypes::TYPES as $bt)
                @php $btl = \App\Utils\BusinessTypes::look($bt); @endphp
                @if (! empty($lite_mode) && in_array($bt, \App\Utils\PlanLevel::PLUS_TYPES, true))
                    {{-- set up by us: its card leads to the quotation form --}}
                    <a class="reg-type reg-type--plus" href="{{ route('plus.ask', array_filter(['type' => $bt, 'lang' => request()->lang])) }}" style="--rt:{{ $btl['brand'] }};--rt-l:{{ $btl['light'] }};">
                        <span class="reg-type-ic"><i class="fas {{ $btl['icon'] }}" aria-hidden="true"></i></span>
                        <span class="reg-type-tx"><b>@lang('bizlogin.type_' . $bt)</b><small>@lang('plans.reg_plus_t')</small></span></a>
                    @continue
                @endif
                <label class="reg-type" style="--rt:{{ $btl['brand'] }};--rt-l:{{ $btl['light'] }};">
                    <input type="radio" name="business_type" value="{{ $bt }}" required data-msg-required="@lang('bizlogin.reg_type_required')" @checked(old('business_type') === $bt)>
                    <span class="reg-type-ic"><i class="fas {{ $btl['icon'] }}" aria-hidden="true"></i></span>
                    <span class="reg-type-tx"><b>@lang('bizlogin.type_' . $bt)</b><small>@lang('bizlogin.type_' . $bt . '_sub')</small></span>
                </label>
            @endforeach
        </div>
    </div>
</div>
<style>
    .reg-types { display:grid; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr)); gap:10px; }
    .reg-types .reg-type { position:relative; display:flex !important; align-items:center; gap:12px; margin:0 !important; padding:12px 14px; border:1.5px solid #e2e6ec; border-radius:14px; background:#fff; cursor:pointer; font-weight:400; transition:border-color .15s, box-shadow .15s, background .15s; }
    .reg-type:hover { border-color:var(--rt); }
    .reg-type input { position:absolute; opacity:0; width:1px; height:1px; margin:0; }
    .reg-type-ic { width:40px; height:40px; flex:none; border-radius:12px; display:flex; align-items:center; justify-content:center; background:var(--rt-l); color:var(--rt); font-size:18px; }
    .reg-type-tx b { display:block; font-size:14.5px; color:#101828; }
    .reg-type-tx small { display:block; font-size:12.5px; color:#667085; line-height:1.35; }
    .reg-type:has(input:checked) { border-color:var(--rt); background:var(--rt-l); box-shadow:0 0 0 3px color-mix(in srgb, var(--rt) 20%, transparent); }
    .reg-type:has(input:checked) .reg-type-ic { background:var(--rt); color:#fff; }
    .reg-type:has(input:focus-visible) { outline:3px solid #f59e0b; outline-offset:2px; }
    #reg_type_grid + label.error, .reg-types ~ label.error { display:block; margin-top:6px; }
</style>
<script>
    // the "choose a kind" message goes under the cards, not inside the first one
    window.addEventListener('load', function () {
        if (!window.jQuery) { return; }
        jQuery(function () { // after login.js has set the form's checks up, whichever comes first
        var v = jQuery('#business_register_form').data('validator');
        if (!v) { return; }
        var orig = v.settings.errorPlacement;
        v.settings.errorPlacement = function (error, element) {
            if (element.attr('name') === 'business_type') { error.insertAfter('#reg_type_grid'); }
            else if (orig) { orig(error, element); }
            else { error.insertAfter(element); }
        };
        });
    });
</script>
<div class="col-md-12">
    <div class="form-group">
        {!! Form::label('name', __('business.business_name') . ':*' ) !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-suitcase"></i>
            </span>
            {!! Form::text('name', null, ['class' => 'form-control','placeholder' => __('business.business_name'), 'required']); !!}
        </div>
    </div>
</div>
        
@if (empty($lite_mode))
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('start_date', __('business.start_date') . ':') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-calendar"></i>
        </span>
        {!! Form::text('start_date', null, ['class' => 'form-control start-date-picker','placeholder' => __('business.start_date'), 'readonly']); !!}
    </div>
    </div>
</div>
@endif
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('currency_id', __('business.currency') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fas fa-money-bill-alt"></i>
        </span>
        {!! Form::select('currency_id', $currencies, '', ['class' => 'form-control select2_register','placeholder' => __('business.currency_placeholder'), 'required']); !!}
    </div>
    </div>
</div>
@if (empty($lite_mode))
<div class="clearfix"></div>
@endif
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('business_logo', __('business.upload_logo') . ':') !!}
        {!! Form::file('business_logo', ['accept' => 'image/*']); !!}
    </div>
</div>
@if (empty($lite_mode))
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('website', __('lang_v1.website') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-globe"></i>
            </span>
            {!! Form::text('website', null, ['class' => 'form-control','placeholder' => __('lang_v1.website')]); !!}
        </div>
    </div>
</div>
@endif
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('mobile', ! empty($lite_mode) ? __('plans.reg_phone') . ':*' : __('lang_v1.business_telephone') . ':') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-phone"></i>
        </span>
        {!! Form::text('mobile', null, ['class' => 'form-control', 'inputmode' => 'tel', 'autocomplete' => 'tel', 'placeholder' => __('lang_v1.business_telephone')] + (! empty($lite_mode) ? ['required', 'minlength' => 8, 'data-msg' => __('plans.reg_phone_need')] : [])); !!}
    </div>
    </div>
</div>

@if (empty($lite_mode))
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('alternate_number', __('business.alternate_number') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-phone"></i>
            </span>
            {!! Form::text('alternate_number', null, ['class' => 'form-control','placeholder' => __('business.alternate_number')]); !!}
        </div>
    </div>
</div>

<div class="clearfix"></div>
@endif

<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('country', __('business.country') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-globe"></i>
        </span>
        {!! Form::text('country', null, ['class' => 'form-control','placeholder' => __('business.country'), 'required']); !!}
    </div>
    </div>
</div>

@if (! empty($lite_mode))
<div class="clearfix"></div>
@endif
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('state',__('business.state') . ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-map-marker"></i>
        </span>
        {!! Form::text('state', null, ['class' => 'form-control','placeholder' => __('business.state'), 'required']); !!}
    </div>
    </div>
</div>
@if (empty($lite_mode))
<div class="clearfix"></div>
@endif
<div class="col-md-6">
    <div class="form-group">
    {!! Form::label('city',__('business.city'). ':*') !!}
    <div class="input-group">
        <span class="input-group-addon">
            <i class="fa fa-map-marker"></i>
        </span>
        {!! Form::text('city', null, ['class' => 'form-control','placeholder' => __('business.city'), 'required']); !!}
    </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('time_zone', __('business.time_zone') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fas fa-clock"></i>
            </span>
            {!! Form::select('time_zone', $timezone_list, config('app.timezone'), ['class' => 'form-control select2_register','placeholder' => __('business.time_zone'), 'required']); !!}
        </div>
    </div>
</div>
</fieldset>

<!-- tax details -->
@php $short_form = ! empty($lite_mode) && ! config('constants.enable_recaptcha'); @endphp
@if ($short_form)
    {!! Form::hidden('fy_start_month', 1) !!}{!! Form::hidden('accounting_method', 'fifo') !!}
@endif
@if(empty($is_admin) && ! $short_form)
    <h3>@lang('business.business_settings')</h3>

    <fieldset>
    <legend class="text-black">@lang('business.business_settings'):</legend>
    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_label_1', __('business.tax_1_name') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_label_1', null, ['class' => 'form-control','placeholder' => __('business.tax_1_placeholder')]); !!}
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_number_1', __('business.tax_1_no') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_number_1', null, ['class' => 'form-control']); !!}
            </div>
        </div>
    </div>
    <div class="clearfix"></div>
    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_label_2',__('business.tax_2_name') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_label_2', null, ['class' => 'form-control','placeholder' => __('business.tax_1_placeholder')]); !!}
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('tax_number_2',__('business.tax_2_no') . ':') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-info"></i>
                </span>
                {!! Form::text('tax_number_2', null, ['class' => 'form-control',]); !!}
            </div>
        </div>
    </div>
    <div class="clearfix"></div>
    <div class="col-md-6">
        <div class="form-group">
            {!! Form::label('fy_start_month', __('business.fy_start_month') . ':*') !!} @show_tooltip(__('tooltip.fy_start_month'))
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-calendar"></i>
                </span>
                {!! Form::select('fy_start_month', $months, null, ['class' => 'form-control select2_register', 'required', 'style' => 'width:100%;']); !!}
            </div>
        </div>
    </div>
    <div class="col-sm-6">
        <div class="form-group">
            {!! Form::label('accounting_method', __('business.accounting_method') . ':*') !!}
            <div class="input-group">
                <span class="input-group-addon">
                    <i class="fa fa-calculator"></i>
                </span>
                {!! Form::select('accounting_method', $accounting_methods, null, ['class' => 'form-control select2_register', 'required', 'style' => 'width:100%;']); !!}
            </div>
        </div>
    </div>
    </fieldset>
@endif

<!-- Owner Information -->
@if(empty($is_admin))
    <h3>@lang('business.owner')</h3>
@endif

<fieldset>
<legend class="text-black">@lang('business.owner_info')</legend>
<div class="col-md-4">
    <div class="form-group">
        {!! Form::label('surname', __('business.prefix') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-info"></i>
            </span>
            {!! Form::text('surname', null, ['class' => 'form-control','placeholder' => __('business.prefix_placeholder')]); !!}
        </div>
    </div>
</div>

<div class="col-md-4">
    <div class="form-group">
        {!! Form::label('first_name', __('business.first_name') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-info"></i>
            </span>
            {!! Form::text('first_name', null, ['class' => 'form-control','placeholder' => __('business.first_name'), 'required']); !!}
        </div>
    </div>
</div>

<div class="col-md-4">
    <div class="form-group">
        {!! Form::label('last_name', __('business.last_name') . ':') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-info"></i>
            </span>
            {!! Form::text('last_name', null, ['class' => 'form-control','placeholder' =>  __('business.last_name')]); !!}
        </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('username', __('business.username') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-user"></i>
            </span>
            {!! Form::text('username', null, ['class' => 'form-control','placeholder' => __('business.username'), 'required']); !!}
        </div>
    </div>
</div>

<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('email', __('business.email') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-envelope"></i>
            </span>
            {!! Form::text('email', null, ['class' => 'form-control','placeholder' => __('business.email'), 'required']); !!}
        </div>
    </div>
</div>
<div class="clearfix"></div>
<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('password', __('business.password') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-lock"></i>
            </span>
            {!! Form::password('password', ['class' => 'form-control','placeholder' => __('business.password'), 'required']); !!}
        </div>
    </div>
</div>

<div class="col-md-6">
    <div class="form-group">
        {!! Form::label('confirm_password', __('business.confirm_password') . ':*') !!}
        <div class="input-group">
            <span class="input-group-addon">
                <i class="fa fa-lock"></i>
            </span>
            {!! Form::password('confirm_password', ['class' => 'form-control','placeholder' => __('business.confirm_password'), 'required']); !!}
        </div>
    </div>
</div>
<div class="clearfix"></div>
    @if(!empty($system_settings['superadmin_enable_register_tc']) && !empty($is_register))
        <div class="col-md-6">
            <div>
                <label>
                    {!! Form::checkbox('accept_tc', 0, false, ['required', 'class' => 'input-check-box']); !!}
                    <a class="terms_condition cursor-pointer" data-toggle="modal" data-target="#tc_modal">
                        @lang('lang_v1.accept_terms_and_conditions') <i></i>
                    </a>
                </label>
            </div>
            @include('business.partials.terms_conditions')
        </div>
    @endif

    @if(config('constants.enable_recaptcha') && !empty($is_register))
        <div class="col-md-6">
            <div class="form-group">
                <div id="recaptcha-container"></div>
                @if ($errors->has('g-recaptcha-response'))
                    <span class="text-danger">{{ $errors->first('g-recaptcha-response') }}</span>
                @endif
            </div>
        </div>
    @endif
<div class="clearfix"></div>
</fieldset>
@if(config('constants.enable_recaptcha') && !empty($is_register))
    <script>
        window.RECAPTCHA_SITE_KEY = "{{ config('constants.google_recaptcha_key') }}";
    </script>
@endif
