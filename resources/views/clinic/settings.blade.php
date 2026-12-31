@extends('layouts.app')
@section('title', __('clinic.clinic_settings'))

@php
    $s = $settings;
    $fmt = function ($n) { return app(\App\Utils\Util::class)->num_f((float) $n); };
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('clinic.clinic_settings')
        <small class="tw-text-gray-600">@lang('clinic.clinic_settings_help')</small>
    </h1>
</section>

<section class="content">
    {!! Form::open(['url' => action([\App\Http\Controllers\ClinicSettingsController::class, 'update']), 'method' => 'post', 'id' => 'clinic_settings_form']) !!}

    <div class="row">
        <div class="col-md-6">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.reception')])
                <div class="form-group">
                    {!! Form::label('hospital_file_prefix', __('clinic.file_number_prefix') . ':*') !!}
                    {!! Form::text('hospital_file_prefix', $business->hospital_file_prefix ?: 'PMI', ['class' => 'form-control', 'required', 'maxlength' => 20, 'pattern' => '[A-Za-z0-9]+', 'style' => 'max-width:220px; text-transform:uppercase;']) !!}
                    <p class="help-block">@lang('clinic.file_number_prefix_help', ['example' => $next_file_number])</p>
                    {{-- PosInnova: "PMI" is the column's default for every business; flag it where it is not this clinic's own --}}
                    @if (strtoupper((string) $business->hospital_file_prefix) === 'PMI' && stripos((string) session('business.name'), 'PMI') !== 0)
                        <div class="callout callout-warning" style="margin-bottom:0;" id="prefix_default_warning">@lang('clinic.file_number_prefix_default')</div>
                    @endif
                </div>
                <div class="form-group">
                    {!! Form::label('consultation_fee', __('clinic.consultation_fee_default') . ':') !!}
                    {!! Form::text('consultation_fee', $fmt($business->consultation_fee), ['class' => 'form-control input_number', 'style' => 'max-width:220px;']) !!}
                </div>
                <div class="form-group">
                    {!! Form::label('report_fee', __('clinic.rpt_fee') . ':') !!}
                    {!! Form::text('report_fee', $fmt($s['report_fee'] ?? 0), ['class' => 'form-control input_number', 'style' => 'max-width:220px;']) !!}
                    <p class="help-block">@lang('clinic.rpt_fee_help')</p>
                </div>
                {{-- PosInnova step 3: ICD-10 coded diagnoses (App\Utils\ClinicIcd10) --}}
                <div class="form-group">
                    <input type="hidden" name="icd_required" value="0">
                    <div class="checkbox"><label>{!! Form::checkbox('icd_required', 1, ! empty($s['icd_required'])) !!} @lang('phealth.set_icd_required')</label></div>
                    <p class="help-block">@lang('phealth.set_icd_required_help')</p>
                </div>
                {{-- PosInnova emergency (App\Utils\ClinicEmergency) --}}
                <div class="form-group">
                    {!! Form::label('emergency_fee', __('emergency.fee_setting') . ':') !!}
                    {!! Form::text('emergency_fee', $fmt($s['emergency_fee'] ?? 0), ['class' => 'form-control input_number', 'style' => 'max-width:220px;']) !!}
                    <p class="help-block">@lang('emergency.fee_setting_help')</p>
                </div>
                {{-- PosInnova: tests and scans done in another facility (App\Utils\OutsideTests) --}}
                <div class="form-group">
                    {!! Form::label('outside_slip_fee', __('outside.fee_setting') . ':') !!}
                    {!! Form::text('outside_slip_fee', $fmt($s['outside_slip_fee'] ?? 0), ['class' => 'form-control input_number', 'style' => 'max-width:220px;']) !!}
                    <p class="help-block">@lang('outside.fee_setting_help') <a href="{{ url('clinic/outside-tests/partners') }}">@lang('outside.partners_link')</a></p>
                </div>
                <div class="form-group">
                    <label>@lang('clinic.when_patients_pay'):</label>
                    <div class="radio">
                        <label>{!! Form::radio('pay_first', 0, ! $s['pay_first']) !!} <strong>@lang('clinic.pay_after')</strong></label>
                        <p class="help-block" style="margin-left:20px;">@lang('clinic.pay_after_help')</p>
                    </div>
                    <div class="radio">
                        <label>{!! Form::radio('pay_first', 1, $s['pay_first']) !!} <strong>@lang('clinic.pay_before')</strong></label>
                        <p class="help-block" style="margin-left:20px;">@lang('clinic.pay_before_help')</p>
                    </div>
                </div>
                <div class="form-group" id="role_doctors">
                    <label>@lang('clinic.doctors_by_role'):</label>
                    @if (! empty($role_doctors))
                        <ul class="list-unstyled" style="margin:0 0 4px;">
                            @foreach ($role_doctors as [$rd_name, $rd_roles])
                                <li style="padding:2px 0;"><i class="fas fa-user-md text-muted"></i> <strong>{{ $rd_name }}</strong>
                                    @if ($rd_roles)<span class="label label-default" style="margin-left:4px;">{{ $rd_roles }}</span>@endif</li>
                            @endforeach
                        </ul>
                        <p class="help-block" style="margin-top:0;">@lang('clinic.doctors_by_role_help')</p>
                    @else
                        <p class="help-block" style="margin-top:0;">@lang('clinic.doctors_by_role_none')
                            @can('roles.view') <a href="{{ url('roles') }}">@lang('clinic.doctors_by_role_link')</a>@endcan</p>
                    @endif
                </div>
                @if (! empty($admins))
                    <div class="form-group">
                        <label>@lang('clinic.admin_doctors'):</label>
                        <p class="help-block" style="margin-top:0;">@lang('clinic.admin_doctors_help')</p>
                        @foreach ($admins as $admin_id => $admin_name)
                            <div class="checkbox" style="margin-top:0;">
                                <label>{!! Form::checkbox('admin_doctors[]', $admin_id, in_array($admin_id, (array) ($s['admin_doctors'] ?? []))) !!} {{ $admin_name }}</label>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endcomponent

            @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.hospital_sections')])
                <p class="help-block" style="margin-top:0;">@lang('clinic.hospital_sections_help')</p>
                @foreach (\App\Utils\ClinicSettings::SECTIONS as $sec)
                    <div class="checkbox">
                        <label>
                            {!! Form::checkbox('sections[' . $sec . ']', 1, ! empty($s['sections'][$sec])) !!} @lang('clinic.section_' . $sec)
                        </label>
                    </div>
                @endforeach
                @if (! empty($s['sections']['morgue']))
                    <div class="form-group" style="margin-top:10px;">
                        {!! Form::label('morgue_daily_fee', __('clinic.morgue_daily_fee') . ':') !!}
                        {!! Form::text('morgue_daily_fee', $fmt($business->morgue_daily_fee), ['class' => 'form-control input_number', 'style' => 'max-width:220px;']) !!}
                    </div>
                @endif
            @endcomponent

            @include('clinic.partials.blood_settings')
            @include('clinic.partials.register_settings')
            {{-- PosInnova: the hours of the medicine rounds (App\Utils\MedicineTimes) --}}
            @if (! empty($s['sections']['wards']))
                @component('components.widget', ['class' => 'box-solid', 'title' => __('medchart.set_title')])
                    <p class="help-block" style="margin-top:0;">@lang('medchart.set_help')</p>
                    @foreach (\App\Utils\MedicineTimes::hours(session('user.business_id')) as $mh => $hours)
                        <div class="form-group"><label for="medicine_hours_{{ $mh }}">{{ __('medchart.set_' . $mh) }}</label>
                            <input type="text" class="form-control" id="medicine_hours_{{ $mh }}" name="medicine_hours[{{ $mh }}]" value="{{ old('medicine_hours.' . $mh, $hours) }}" maxlength="60" style="max-width:280px"></div>
                    @endforeach
                @endcomponent
                {{-- PosInnova: the fluid balance chart (App\Utils\FluidBalance) --}}
                @component('components.widget', ['class' => 'box-solid', 'title' => __('fluid.set_title')])
                    <div class="form-group"><label for="fluid_day_starts">@lang('fluid.set_day')</label>
                        <select class="form-control" id="fluid_day_starts" name="fluid_day_starts" style="max-width:140px">@for ($fh = 0; $fh < 24; $fh++)<option value="{{ $fh }}" {{ (int) ($s['fluid_day_starts'] ?? 7) === $fh ? 'selected' : '' }}>{{ sprintf('%02d:00', $fh) }}</option>@endfor</select>
                        <p class="help-block">@lang('fluid.set_day_help')</p></div>
                    <div class="form-group"><label for="fluid_drops_ml">@lang('fluid.set_drops')</label>
                        <select class="form-control" id="fluid_drops_ml" name="fluid_drops_ml" style="max-width:280px">@foreach ([20, 15] as $fd)<option value="{{ $fd }}" {{ (int) ($s['fluid_drops_ml'] ?? 20) === $fd ? 'selected' : '' }}>{{ __('fluid.drops_set', ['n' => $fd]) }}</option>@endforeach</select>
                        <p class="help-block">@lang('fluid.set_drops_help')</p></div>
                @endcomponent
            @endif
            {{-- PosInnova inpatient billing (App\Utils\AdmissionBill) --}}
            @if (! empty($s['sections']['wards']) || ! empty($s['sections']['morgue']))
                @component('components.widget', ['class' => 'box-solid', 'title' => __('inpatient.set_title')])
                    @if (! empty($s['sections']['wards']))
                        <div class="form-group">
                            <label>@lang('inpatient.set_rule')</label>
                            <div class="radio"><label>{!! Form::radio('bed_day_rule', 'nights', ($s['bed_day_rule'] ?? 'nights') !== 'days') !!} @lang('inpatient.set_rule_nights')</label></div>
                            <div class="radio"><label>{!! Form::radio('bed_day_rule', 'days', ($s['bed_day_rule'] ?? 'nights') === 'days') !!} @lang('inpatient.set_rule_days')</label></div>
                        </div>
                        <input type="hidden" name="discharge_needs_payment" value="0">
                        <div class="checkbox"><label>{!! Form::checkbox('discharge_needs_payment', 1, ! empty($s['discharge_needs_payment'])) !!} @lang('inpatient.set_discharge_pay')</label></div>
                    @endif
                    @if (! empty($s['sections']['morgue']))
                        <input type="hidden" name="morgue_release_needs_payment" value="0">
                        <div class="checkbox"><label>{!! Form::checkbox('morgue_release_needs_payment', 1, ! empty($s['morgue_release_needs_payment'])) !!} @lang('inpatient.set_morgue_pay')</label></div>
                    @endif
                    @can('hospital_service.manage')
                        <p style="margin:10px 0 0"><a href="{{ action([\App\Http\Controllers\HospitalServiceController::class, 'index']) }}"><i class="fas fa-syringe" aria-hidden="true"></i> @lang('inpatient.services_title')</a></p>
                    @endcan
                @endcomponent
            @endif
        </div>

        <div class="col-md-6">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.monthly_plans')])
                <div class="form-group">
                    <label>@lang('clinic.bill_each_period'):</label>
                    <div class="radio"><label>{!! Form::radio('plan_billing_anchor', 'start', $s['plan_billing_anchor'] === 'start') !!} @lang('clinic.anchor_start')</label></div>
                    <div class="radio"><label>{!! Form::radio('plan_billing_anchor', 'fixed', $s['plan_billing_anchor'] === 'fixed') !!} @lang('clinic.anchor_fixed')</label></div>
                </div>
                <div class="form-group">
                    {!! Form::label('plan_fixed_day', __('clinic.fixed_day') . ':') !!}
                    {!! Form::number('plan_fixed_day', $s['plan_fixed_day'], ['class' => 'form-control', 'min' => 1, 'max' => 28, 'style' => 'max-width:120px;']) !!}
                </div>
                <div class="form-group">
                    {!! Form::label('plan_grace_days', __('clinic.grace_days') . ':') !!}
                    {!! Form::number('plan_grace_days', $s['plan_grace_days'], ['class' => 'form-control', 'min' => 0, 'max' => 60, 'style' => 'max-width:120px;']) !!}
                    <p class="help-block">@lang('clinic.grace_days_help')</p>
                </div>
                <div class="form-group">
                    {!! Form::label('plan_unpaid_rule', __('clinic.unpaid_rule') . ':') !!}
                    {!! Form::select('plan_unpaid_rule', ['charge' => __('clinic.unpaid_charge'), 'block' => __('clinic.unpaid_block'), 'cover' => __('clinic.unpaid_cover')], $s['plan_unpaid_rule'], ['class' => 'form-control']) !!}
                </div>
                <div class="checkbox">
                    <label>{!! Form::checkbox('insurance_covers_plans', 1, $s['insurance_covers_plans']) !!} @lang('clinic.insurance_covers_plans')</label>
                    <p class="help-block">@lang('clinic.insurance_covers_plans_help')</p>
                </div>
            @endcomponent

            @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.appt_menu')])
                <div class="checkbox">
                    <label>{!! Form::checkbox('appointments_enabled', 1, $s['appointments_enabled']) !!} @lang('clinic.appt_setting_enabled')</label>
                </div>
                <div class="checkbox">
                    <label>{!! Form::checkbox('appointments_portal', 1, $s['appointments_portal']) !!} @lang('clinic.appt_setting_portal')</label>
                </div>
                <div class="checkbox">
                    <label>{!! Form::checkbox('appointments_booked_first', 1, $s['appointments_booked_first']) !!} @lang('clinic.appt_setting_booked_first')</label>
                </div>
                <div class="checkbox">
                    <label>{!! Form::checkbox('appointments_whatsapp_bot', 1, $s['appointments_whatsapp_bot']) !!} @lang('clinic.appt_setting_wa_bot')</label>
                    <p class="help-block" style="margin-top:0;">@lang('clinic.appt_setting_wa_bot_help')</p>
                </div>
                <div class="row">
                    <div class="col-xs-6">
                        <div class="form-group">
                            {!! Form::label('appointments_days_ahead', __('clinic.appt_setting_days_ahead') . ':') !!}
                            {!! Form::number('appointments_days_ahead', $s['appointments_days_ahead'], ['class' => 'form-control', 'min' => 1, 'max' => 180]) !!}
                        </div>
                    </div>
                    <div class="col-xs-6">
                        <div class="form-group">
                            {!! Form::label('appointments_min_notice_hours', __('clinic.appt_setting_notice') . ':') !!}
                            {!! Form::number('appointments_min_notice_hours', $s['appointments_min_notice_hours'], ['class' => 'form-control', 'min' => 0, 'max' => 72]) !!}
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-xs-6">
                        <div class="form-group">
                            {!! Form::label('appointments_approval', __('clinic.appt_setting_approval') . ':') !!}
                            {!! Form::select('appointments_approval', ['reception' => __('clinic.appt_approval_reception'), 'doctor' => __('clinic.appt_approval_doctor'), 'both' => __('clinic.appt_approval_both')], $s['appointments_approval'], ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-xs-6">
                        <div class="form-group">
                            {!! Form::label('appointments_daily_cap', __('clinic.appt_setting_daily_cap') . ':') !!}
                            {!! Form::number('appointments_daily_cap', $s['appointments_daily_cap'], ['class' => 'form-control', 'min' => 0, 'max' => 100]) !!}
                            <p class="help-block" style="margin-bottom:0;">@lang('clinic.appt_setting_daily_cap_help')</p>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    {!! Form::label('whatsapp_country_code', __('clinic.appt_setting_cc') . ':') !!}
                    {!! Form::text('whatsapp_country_code', $s['whatsapp_country_code'], ['class' => 'form-control', 'style' => 'max-width:120px;', 'maxlength' => 5]) !!}
                    <p class="help-block">@lang('clinic.appt_setting_cc_help')</p>
                </div>
                <p style="margin:0;"><a href="{{ action([\App\Http\Controllers\ClinicWhatsAppController::class, 'index']) }}" class="btn btn-sm btn-default">
                    <i class="fab fa-whatsapp" style="color:#16a34a;"></i> @lang('clinic.wa_settings_link')</a></p>
            @endcomponent

            @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.pub_setting_title')])
                <div class="checkbox">
                    <label>{!! Form::checkbox('public_page_enabled', 1, $settings['public_page_enabled']) !!} @lang('clinic.pub_setting_enabled')</label>
                </div>
                <div class="form-group">
                    {!! Form::label('public_slug', __('clinic.pub_setting_slug') . ':') !!}
                    <div class="input-group">
                        <span class="input-group-addon">{{ url('c') }}/</span>
                        {!! Form::text('public_slug', $business->slug, ['class' => 'form-control', 'maxlength' => 150, 'placeholder' => 'my-clinic']) !!}
                    </div>
                    @if ($business->slug)
                        <p class="help-block" style="margin-bottom:2px;">
                            <i class="fas fa-link"></i> <a href="{{ url('c/'.$business->slug) }}" target="_blank">{{ url('c/'.$business->slug) }}</a>
                <p><a href="{{ url('specialist-guides') }}" id="sg_link"><i class="fas fa-book-medical"></i> @lang('sguide.set_link')</a></p>
                        </p>
                        <p class="help-block" style="margin-top:0;">@lang('clinic.pub_setting_doctor_link'): <code>{{ url('c/'.$business->slug.'/dr/{id}') }}</code></p>
                    @else
                        <p class="help-block">@lang('clinic.pub_setting_slug_help')</p>
                    @endif
                </div>
                <div class="form-group">
                    {!! Form::label('public_tagline', __('clinic.pub_setting_tagline') . ':') !!}
                    {!! Form::text('public_tagline', $settings['public_tagline'], ['class' => 'form-control', 'maxlength' => 150]) !!}
                </div>
                <div class="form-group">
                    {!! Form::label('public_description', __('clinic.pub_setting_description') . ':') !!}
                    {!! Form::textarea('public_description', $settings['public_description'], ['class' => 'form-control', 'rows' => 3, 'maxlength' => 2000]) !!}
                </div>
                <div class="row">
                    <div class="col-xs-6">
                        <div class="form-group">
                            {!! Form::label('public_map_lat', __('clinic.pub_setting_lat') . ':') !!}
                            {!! Form::text('public_map_lat', $settings['public_map_lat'], ['class' => 'form-control', 'placeholder' => '4.0511']) !!}
                        </div>
                    </div>
                    <div class="col-xs-6">
                        <div class="form-group">
                            {!! Form::label('public_map_lng', __('clinic.pub_setting_lng') . ':') !!}
                            {!! Form::text('public_map_lng', $settings['public_map_lng'], ['class' => 'form-control', 'placeholder' => '9.7679']) !!}
                        </div>
                    </div>
                </div>
                <p class="help-block" style="margin-top:-6px;">@lang('clinic.pub_setting_map_help')</p>
                <div class="form-group">
                    {!! Form::label('public_doctors', __('clinic.pub_setting_doctors') . ':') !!}
                    {!! Form::select('public_doctors[]', $doctors, $settings['public_doctors'], ['class' => 'form-control', 'multiple' => true, 'id' => 'public_doctors']) !!}
                    <p class="help-block">@lang('clinic.pub_setting_doctors_help')</p>
                </div>
                <p class="help-block"><i class="fas fa-map-marker-alt"></i> @lang('clinic.pub_setting_gbp_tip')</p>
            @endcomponent

            @if (! empty($doctors))
                @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.sp_admin_title')])
                    <p class="help-block" style="margin-top:0;">@lang('clinic.sp_admin_help')</p>
                    <table class="table table-condensed" id="sp_admin_table" style="margin-bottom:0;">
                        @foreach ($doctors as $doc_id => $doc_name)
                            @php
                                $sp_now = $doctor_specialties[$doc_id] ?? null;
                                $sp_opts = ['' => __('clinic.sp_general')] + array_combine($specialty_choices, $specialty_choices);
                                if ($sp_now && ! isset($sp_opts[$sp_now])) { $sp_opts[$sp_now] = $sp_now; }
                            @endphp
                            <tr>
                                <td style="vertical-align:middle; width:45%;"><label for="sp_doc_{{ $doc_id }}" style="margin:0; font-weight:600;">{{ $doc_name }}</label></td>
                                <td>{!! Form::select('doctor_specialty['.$doc_id.']', $sp_opts, $sp_now ?? '', ['class' => 'form-control input-sm', 'id' => 'sp_doc_'.$doc_id]) !!}</td>
                            </tr>
                        @endforeach
                    </table>
                    <p class="help-block" style="margin-bottom:0;"><a href="{{ url('clinic/doctor-lists') }}">@lang('clinic.dl_specialty')</a></p>
                @endcomponent
            @endif

            @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.patient_portal')])
                <div class="checkbox">
                    <label>{!! Form::checkbox('portal_enabled', 1, $s['portal_enabled']) !!} @lang('clinic.portal_enabled')</label>
                </div>
                {{-- the clinic's own portal: its logo and name on the sign-in page, and only its patients sign in there --}}
                <div class="form-group" id="portal_link_box">
                    <label>@lang('clinic.pl_link_label'):</label>
                    @if ($business->slug)
                        @php $pl_link = \App\Utils\PortalClinic::shortUrl($business->slug); @endphp
                        <div class="input-group" style="max-width:560px;">
                            <input type="text" class="form-control" id="portal_link" value="{{ $pl_link }}" readonly onclick="this.select()">
                            <span class="input-group-btn">
                                <button type="button" class="btn btn-default" id="portal_link_copy" data-done="{{ __('clinic.mp_copied') }}"><i class="fas fa-copy"></i> @lang('clinic.mp_copy')</button>
                                <a class="btn btn-default" href="{{ $pl_link }}" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i></a>
                            </span>
                        </div>
                        <p class="help-block">@lang('clinic.pl_link_help')</p>
                        <script>
                            document.getElementById('portal_link_copy').addEventListener('click', function () {
                                var b = this, v = document.getElementById('portal_link').value, done = function () { var t = b.innerHTML; b.textContent = b.getAttribute('data-done'); setTimeout(function () { b.innerHTML = t; }, 2500); };
                                if (navigator.clipboard) { navigator.clipboard.writeText(v).then(done).catch(function () { document.getElementById('portal_link').select(); }); } else { document.getElementById('portal_link').select(); }
                            });
                        </script>
                    @else
                        <p class="help-block" style="margin-top:0;">@lang('clinic.pl_link_no_slug')</p>
                    @endif
                </div>
                <div class="form-group">
                    {!! Form::label('portal_idle_minutes', __('clinic.portal_idle_minutes') . ':') !!}
                    {!! Form::number('portal_idle_minutes', $s['portal_idle_minutes'], ['class' => 'form-control', 'min' => 5, 'max' => 240, 'style' => 'max-width:120px;']) !!}
                </div>
                <div class="form-group">
                    {!! Form::label('portal_consultation_detail', __('clinic.portal_consultation_detail') . ':') !!}
                    {!! Form::select('portal_consultation_detail', ['diagnosis' => __('clinic.detail_diagnosis'), 'full' => __('clinic.detail_full')], $s['portal_consultation_detail'], ['class' => 'form-control']) !!}
                    <p class="help-block">@lang('clinic.rpt_portal_setting_help')</p>
                </div>
            @endcomponent
        </div>
    </div>

    <div class="row">
        <div class="col-md-12 text-center">
            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-dw-btn-lg tw-text-white">@lang('messages.save')</button>
        </div>
    </div>
    {!! Form::close() !!}
</section>
@endsection
