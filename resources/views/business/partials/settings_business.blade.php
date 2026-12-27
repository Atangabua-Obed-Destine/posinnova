<div class="pos-tab-content active">
    <div class="row">
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('name',__('business.business_name') . ':*') !!}
                {!! Form::text('name', $business->name, ['class' => 'form-control', 'required',
                'placeholder' => __('business.business_name')]); !!}
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('start_date', __('business.start_date') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-calendar"></i>
                    </span>
                    
                    {!! Form::text('start_date', @format_date($business->start_date), ['class' => 'form-control start-date-picker','placeholder' => __('business.start_date'), 'readonly']); !!}
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('default_profit_percent', __('business.default_profit_percent') . ':*') !!} @show_tooltip(__('tooltip.default_profit_percent'))
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-plus-circle"></i>
                    </span>
                    {!! Form::text('default_profit_percent', @num_format($business->default_profit_percent), ['class' => 'form-control input_number']); !!}
                </div>
            </div>
        </div>
        <div class="clearfix"></div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('currency_id', __('business.currency') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fas fa-money-bill-alt"></i>
                    </span>
                    {!! Form::select('currency_id', $currencies, $business->currency_id, ['class' => 'form-control select2','placeholder' => __('business.currency'), 'required']); !!}
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('currency_symbol_placement', __('lang_v1.currency_symbol_placement') . ':') !!}
                {!! Form::select('currency_symbol_placement', ['before' => __('lang_v1.before_amount'), 'after' => __('lang_v1.after_amount')], $business->currency_symbol_placement, ['class' => 'form-control select2', 'required']); !!}
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('time_zone', __('business.time_zone') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fas fa-clock"></i>
                    </span>
                    {!! Form::select('time_zone', $timezone_list, $business->time_zone, ['class' => 'form-control select2', 'required']); !!}
                </div>
            </div>
        </div>
        <div class="clearfix"></div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('business_logo', __('business.upload_logo') . ':') !!}
                    {!! Form::file('business_logo', ['accept' => 'image/*']); !!}
                    <p class="help-block"><i> @lang('business.logo_help')</i></p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('fy_start_month', __('business.fy_start_month') . ':') !!} @show_tooltip(__('tooltip.fy_start_month'))
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-calendar"></i>
                    </span>
                    {!! Form::select('fy_start_month', $months, $business->fy_start_month, ['class' => 'form-control select2', 'required']); !!}
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('accounting_method', __('business.accounting_method') . ':*') !!}
                @show_tooltip(__('tooltip.accounting_method'))
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-calculator"></i>
                    </span>
                    {!! Form::select('accounting_method', $accounting_methods, $business->accounting_method, ['class' => 'form-control select2', 'required']); !!}
                </div>
            </div>
        </div>
        <div class="clearfix"></div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('transaction_edit_days', __('business.transaction_edit_days') . ':*') !!}
                @show_tooltip(__('tooltip.transaction_edit_days'))
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-edit"></i>
                    </span>
                    {!! Form::number('transaction_edit_days', $business->transaction_edit_days, ['class' => 'form-control','placeholder' => __('business.transaction_edit_days'), 'required']); !!}
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('date_format', __('lang_v1.date_format') . ':*') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-calendar"></i>
                    </span>
                    {!! Form::select('date_format', $date_formats, $business->date_format, ['class' => 'form-control select2', 'required']); !!}
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('time_format', __('lang_v1.time_format') . ':*') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fas fa-clock"></i>
                    </span>
                    {!! Form::select('time_format', [12 => __('lang_v1.12_hour'), 24 => __('lang_v1.24_hour')], $business->time_format, ['class' => 'form-control select2', 'required']); !!}
                </div>
            </div>
        </div>

        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('currency_precision', __('lang_v1.currency_precision') . ':*') !!} @show_tooltip(__('lang_v1.currency_precision_help'))
                {!! Form::select('currency_precision', [0 =>0, 1=>1, 2=>2, 3=>3,4=>4], $business->currency_precision, ['class' => 'form-control select2', 'required']); !!}
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('quantity_precision', __('lang_v1.quantity_precision') . ':*') !!} @show_tooltip(__('lang_v1.quantity_precision_help'))
                {!! Form::select('quantity_precision', [0 =>0, 1=>1, 2=>2, 3=>3,4=>4], $business->quantity_precision, ['class' => 'form-control select2', 'required']); !!}
            </div>
        </div>
    </div>
     {{-- code --}}
    <div class="row hide">
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('code_label_1', __('lang_v1.code_1_name') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-info"></i>
                    </span>
                    {!! Form::text('code_label_1', $business->code_label_1, ['class' => 'form-control']); !!}
                </div>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('code_1', __('lang_v1.code_1') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-info"></i>
                    </span>
                    {!! Form::text('code_1', $business->code_1, ['class' => 'form-control']); !!}
                </div>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('code_label_2', __('lang_v1.code_2_name') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-info"></i>
                    </span>
                    {!! Form::text('code_label_2', $business->code_label_2, ['class' => 'form-control']); !!}
                </div>
            </div>
        </div>
        <div class="col-sm-6">
            <div class="form-group">
                {!! Form::label('code_2', __('lang_v1.code_2') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon">
                        <i class="fa fa-info"></i>
                    </span>
                    {!! Form::text('code_2', $business->code_2, ['class' => 'form-control']); !!}
                </div>
            </div>
        </div>
    </div>
    <div class="row hide">
        <div class="col-sm-8">
            <div class="form-group">
                <label>
                    {!! Form::checkbox('common_settings[is_enabled_export]', true, !empty($common_settings['is_enabled_export']) ? true : false ,
                    [ 'class' => 'input-icheck']); !!} {{ __( 'lang_v1.enable_export' ) }}
                </label>
            </div>
        </div>
    </div>
    {{-- PosInnova: the "check before recording" dialog (on unless turned off here) --}}
    <div class="row" id="record_confirm_settings">
        <div class="col-sm-12">
            <h4 style="margin-top:10px;"><i class="fas fa-clipboard-check"></i> @lang('lang_v1.rc_setting')</h4>
            <p class="help-block">@lang('lang_v1.rc_setting_help')</p>
            <div class="form-group" style="margin-bottom:6px;">
                <label>
                    {!! Form::checkbox('common_settings[record_confirm_off]', 1, ! empty($common_settings['record_confirm_off']), ['class' => 'input-icheck']); !!} @lang('lang_v1.rc_setting_off')
                </label>
            </div>
            <div class="form-group">
                <label>
                    {!! Form::checkbox('common_settings[record_confirm_off_pos]', 1, ! empty($common_settings['record_confirm_off_pos']), ['class' => 'input-icheck']); !!} @lang('lang_v1.rc_setting_off_pos')
                </label>
            </div>
        </div>
    </div>
    {{-- PosInnova: the reminders in the activity bubble (App\Utils\BusinessReminders) --}}
    <div class="row" id="pi_reminder_settings">
        <div class="col-sm-12">
            <h4 style="margin-top:10px;"><i class="fas fa-bell"></i> @lang('remind.setting')</h4>
            <p class="help-block">@lang('remind.setting_help')</p>
            <div class="form-group">
                <label>
                    {!! Form::checkbox('common_settings[pi_reminders_off]', 1, ! empty($common_settings['pi_reminders_off']), ['class' => 'input-icheck', 'id' => 'pi_reminders_off']); !!} @lang('remind.setting_off')
                </label>
            </div>
        </div>
    </div>
    {{-- PosInnova: control — blind cash count at closing, what Month-end & control lists (App\Utils\CashCount, MonthEndControl) --}}
    <div class="row" id="pi_control_settings">
        <div class="col-sm-12">
            <h4 style="margin-top:10px;"><i class="fas fa-user-shield"></i> @lang('control.set_title')</h4>
            <p class="help-block">@lang('control.set_help')</p>
            <div class="form-group">
                <label>
                    {!! Form::checkbox('common_settings[pi_blind_cash_count]', 1, ! empty($common_settings['pi_blind_cash_count']), ['class' => 'input-icheck', 'id' => 'pi_blind_cash_count']); !!} @lang('control.set_blind')
                </label>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                <label for="pi_discount_alert">@lang('control.set_discount')</label>
                {!! Form::number('common_settings[pi_discount_alert]', $common_settings['pi_discount_alert'] ?? \App\Utils\MonthEndControl::DISCOUNT_PCT, ['class' => 'form-control', 'id' => 'pi_discount_alert', 'min' => 1, 'max' => 100, 'step' => '0.5']); !!}
            </div>
        </div>
    </div>
    {{-- PosInnova: the AI assistant (App\Utils\Ai\BusinessAssistant) — on unless the business switches it off --}}
    <div class="row" id="pi_ai_settings">
        <div class="col-sm-12">
            <h4 style="margin-top:10px;"><i class="fas fa-magic"></i> @lang('ai.set_title')</h4>
            <p class="help-block">@lang('ai.set_help')</p>
            @if (\App\Utils\Ai\AiSettings::mode($business->id) === 'own' && ! \App\Utils\Ai\AiSettings::ready($business->id))
                <p class="help-block" id="pi_ai_wait"><b>@lang('ai.set_wait')</b></p>
            @endif
            <div class="form-group">
                <label>
                    {!! Form::checkbox('common_settings[pi_ai_off]', 1, ! empty($common_settings['pi_ai_off']), ['class' => 'input-icheck', 'id' => 'pi_ai_off']); !!} @lang('ai.set_off')
                </label>
            </div>
        </div>
    </div>
    {{-- PosInnova: the business's own staff sign-in page (/b/{slug}), in the look of its kind of business --}}
    @php
        $bl_slug = \App\Utils\BusinessTypes::ensureSlug($business);
        $bl_link = \App\Utils\BusinessHost::url($bl_slug, 'login') ?: route('business.login', $bl_slug);
    @endphp
    <div class="row" id="biz_login_settings">
        <div class="col-sm-12">
            <h4 style="margin-top:10px;"><i class="fas fa-door-open"></i> @lang('bizlogin.set_title')</h4>
            <p class="help-block">@lang('bizlogin.set_help')</p>
            <div class="form-group">
                <div class="input-group">
                    <input type="text" class="form-control" id="biz_login_link" value="{{ $bl_link }}" readonly onclick="this.select()">
                    <span class="input-group-btn">
                        <button type="button" class="btn btn-default" id="biz_login_copy" data-copied="@lang('bizlogin.copied')"><i class="fas fa-copy"></i> @lang('bizlogin.copy')</button>
                        <a class="btn btn-default" href="{{ $bl_link }}" target="_blank" rel="noopener" id="biz_login_open"><i class="fas fa-external-link-alt"></i> @lang('bizlogin.open')</a>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('business_type', __('bizlogin.set_type') . ':') !!}
                {!! Form::select('business_type', \App\Utils\BusinessTypes::choices(), \App\Utils\BusinessTypes::of($business), ['class' => 'form-control', 'id' => 'business_type']) !!}
                <p class="help-block">@lang('bizlogin.set_type_help')</p>
                <p class="help-block" id="type_warehouse_say" style="color:#93370d;font-weight:600;" hidden><i class="fas fa-warehouse"></i> @lang('bizlogin.set_type_warehouse')</p>
                <script>(function(){var s=document.getElementById('business_type'),p=document.getElementById('type_warehouse_say'),f=function(){p.hidden=s.value!=='warehouse';};s.addEventListener('change',f);f();})();</script>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('login_slug', __('bizlogin.set_slug') . ':') !!}
                <div class="input-group">
                    <span class="input-group-addon" style="font-size:12px;">/b/</span>
                    {!! Form::text('login_slug', $bl_slug, ['class' => 'form-control', 'id' => 'login_slug', 'maxlength' => 60, 'pattern' => '[A-Za-z0-9\-]+', 'spellcheck' => 'false']) !!}
                </div>
                <p class="help-block">@lang('bizlogin.set_slug_help')</p>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="form-group">
                {!! Form::label('login_tagline', __('bizlogin.set_tagline') . ':') !!}
                {!! Form::text('login_tagline', $business->login_tagline, ['class' => 'form-control', 'id' => 'login_tagline', 'maxlength' => 150, 'placeholder' => __('bizlogin.set_tagline_ph')]) !!}
            </div>
        </div>
    </div>
    <script>
        document.getElementById('biz_login_copy').addEventListener('click', function () {
            var b = this, inp = document.getElementById('biz_login_link'), old = b.innerHTML;
            var done = function () { b.innerHTML = '<i class="fas fa-check"></i> ' + b.getAttribute('data-copied'); setTimeout(function () { b.innerHTML = old; }, 1800); };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(inp.value).then(done, function () { inp.select(); document.execCommand('copy'); done(); }); }
            else { inp.select(); document.execCommand('copy'); done(); }
        });
    </script>
</div>