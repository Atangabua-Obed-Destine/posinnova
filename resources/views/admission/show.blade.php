@extends('layouts.app')
@section('title', __('lang_v1.view_admission'))

@php
    $a = $admission;
    $pd = optional($a->patient)->patientDetails;
@endphp

@section('content')
<section class="content">

    <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5 tw-mb-4">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-4">
            <div>
                <p class="tw-text-xl tw-font-semibold tw-text-gray-900 tw-mb-1">@can('patient.view')<a href="{{ action([\App\Http\Controllers\PatientController::class, 'show'], [$a->contact_id]) }}" class="tw-text-gray-900 hover:tw-underline">{{ optional($a->patient)->name }}</a>@else{{ optional($a->patient)->name }}@endcan
                    <small class="tw-text-gray-500">{{ optional($pd)->file_number ? '· ' . $pd->file_number : '' }}</small>
                </p>
                <p class="tw-text-sm tw-text-gray-500 tw-mb-0">
                    <span class="label label-info">{{ $a->ref_no }}</span>
                    {{ optional($a->ward)->name }} @if($a->bed) · {{ __('lang_v1.bed') }} {{ $a->bed->bed_number }} @elseif($a->status == 'active') · <span class="label label-warning" id="adm_no_bed">@lang('wardcare.no_bed')</span> @endif ·
                    @if(optional($pd)->sex || optional($pd)->date_of_birth){{ optional($pd)->sex }} {{ optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : '' }} · @endif
                    <span class="label {{ $a->status == 'active' ? 'label-success' : 'label-default' }}">{{ __('lang_v1.admission_status_' . $a->status) }}</span>
                </p>
            </div>
            <div class="tw-flex tw-flex-wrap tw-items-center tw-gap-2">
                @if($a->status == 'active')
                    @if($care['round_url'])
                        <a href="{{ $care['round_url'] }}" class="tw-dw-btn tw-dw-btn-sm tw-text-white tw-border-none" style="background:#4f46e5" id="adm_round"><i class="fas fa-user-md"></i> @lang('wardcare.write_round')</a>
                    @endif
                    @if(auth()->user()->can('theatre.book') && \App\Utils\ClinicSettings::sectionOn(session('user.business_id'), 'theatre'))
                        <a href="{{ action([\App\Http\Controllers\TheatreController::class, 'create'], ['contact_id' => $a->contact_id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="adm_theatre"><i class="fas fa-cut"></i> @lang('lang_v1.book_theatre')</a>
                    @endif
                    @if(\App\Utils\BloodCare::mayAsk() && \App\Utils\BloodBank::on(session('user.business_id')))
                        <a href="{{ url('blood-bank/ask?contact_id=' . $a->contact_id) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="adm_blood"><i class="fas fa-tint"></i> @lang('blood.ask')</a>
                    @endif
                    @if(! $a->bed_id && $free_beds->where('ward_id', $a->ward_id)->isNotEmpty())
                        <button type="button" class="tw-dw-btn tw-dw-btn-sm" style="background:#b54708;color:#fff;border:none" data-toggle="modal" data-target="#bed_modal" id="adm_give_bed"><i class="fas fa-bed"></i> @lang('wardcare.give_bed')</button>
                    @endif
                    @if(auth()->user()->can('ward_dispense.create') && auth()->user()->can('sell.create'))
                        <a href="{{ action([\App\Http\Controllers\SellPosController::class, 'create']) }}?admission_id={{ $a->id }}"
                            class="tw-dw-btn tw-dw-btn-sm tw-bg-green-600 tw-text-white tw-border-none">
                            <i class="fas fa-pills"></i> @lang('lang_v1.dispense_to_patient')
                        </a>
                    @endif
                    @can('ward_transfer.create')
                        <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" data-toggle="modal" data-target="#transfer_modal">
                            <i class="fas fa-exchange-alt"></i> @lang('lang_v1.transfer_ward')
                        </button>
                    @endcan
                    @can('admission.discharge')
                        <a href="{{ action([\App\Http\Controllers\AdmissionController::class, 'dischargeForm'], [$a->id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-bg-green-600 tw-text-white tw-border-none">
                            <i class="fas fa-sign-out-alt"></i> @lang('lang_v1.discharge')
                        </a>
                    @endcan
                @endif
                @if((($a->status == 'discharged' && $a->discharge_outcome === 'died') || ! empty(optional($pd)->deceased_at)) && \App\Utils\ClinicSettings::sectionOn(session('user.business_id'), 'morgue'))
                    @php $mg_rec = \App\MorgueRecord::forBusiness($a->business_id)->where('contact_id', $a->contact_id)->latest('id')->first(); @endphp
                    @if($mg_rec && auth()->user()->can('morgue.view'))
                        <a href="{{ action([\App\Http\Controllers\MorgueController::class, 'show'], [$mg_rec->id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="adm_morgue"><i class="fas fa-procedures"></i> @lang('morgue.in_morgue') {{ $mg_rec->ref_no }}</a>
                    @elseif(! $mg_rec && auth()->user()->can('morgue.receive'))
                        <a href="{{ action([\App\Http\Controllers\MorgueController::class, 'create'], ['contact_id' => $a->contact_id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-text-white tw-border-none" style="background:#334155" id="adm_morgue"><i class="fas fa-procedures"></i> @lang('morgue.to_morgue')</a>
                    @endif
                @endif
                <a href="{{ action([\App\Http\Controllers\AdmissionController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                    <i class="fa fa-arrow-left"></i> @lang('messages.back')
                </a>
            </div>
        </div>
        @if($a->status == 'active')
            @include('clinic.partials.allergies_of', ['contact' => $a->patient])
        @endif
        @include('theatre.partials.of_stay')
        @include('blood.partials.of_patient', ['contact_id' => $a->contact_id])
        @include('ward_stock.partials.of_stay', ['a' => $a])
        @include('oxygen.of_patient', ['bid' => $a->business_id, 'contact_id' => $a->contact_id, 'adm' => $a, 'visit' => null])
        @include('icu.of_stay', ['a' => $a])
        @include('registers.partials.of_patient', ['who' => $a->patient])
    </div>

    <div class="nav-tabs-custom">
        <ul class="nav nav-tabs">
            <li class="active"><a href="#adm_overview" data-toggle="tab"><i class="fas fa-info-circle"></i> @lang('lang_v1.overview')</a></li>
            <li><a href="#adm_caretakers" data-toggle="tab"><i class="fas fa-user-friends"></i> @lang('lang_v1.caretakers')</a></li>
            @if($care['may_read'])<li><a href="#adm_doctor" data-toggle="tab"><i class="fas fa-user-md"></i> @lang('wardcare.tab_doctor')@if($care['notes']->count()) <span class="badge">{{ $care['notes']->count() }}</span>@endif</a></li>@endif
            <li><a href="#adm_vitals" data-toggle="tab"><i class="fas fa-heartbeat"></i> @lang('lang_v1.vitals_chart')</a></li>
            <li><a href="#adm_mar" data-toggle="tab"><i class="fas fa-pills"></i> @lang('medchart.tab_chart')@if(! empty($chart['n_now'])) <span class="badge" style="background:#b42318">{{ $chart['n_now'] }}</span>@endif</a></li>
            @if($fluid)<li><a href="#adm_fluid" data-toggle="tab"><i class="fas fa-water"></i> @lang('fluid.tab')@if(count($fluid['alerts'])) <span class="badge" style="background:#b42318">{{ count($fluid['alerts']) }}</span>@elseif(count($fluid['running'])) <span class="badge" style="background:#0e7490">{{ count($fluid['running']) }}</span>@endif</a></li>@endif
            <li><a href="#adm_notes" data-toggle="tab"><i class="fas fa-notes-medical"></i> @lang('lang_v1.nursing_notes')</a></li>
            <li><a href="#adm_transfers" data-toggle="tab"><i class="fas fa-exchange-alt"></i> @lang('lang_v1.ward_transfers')</a></li>
            <li><a href="#adm_bill" data-toggle="tab"><i class="fas fa-file-invoice"></i> @lang('lang_v1.running_bill')</a></li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane active" id="adm_overview">
                <table class="table table-bordered">
                    <tr><th width="30%">@lang('lang_v1.ward')</th><td>{{ optional($a->ward)->name }}</td></tr>
                    <tr><th>@lang('lang_v1.bed')</th><td>{{ optional($a->bed)->bed_number ?: '-' }}
                        @if($a->status == 'active' && $free_beds->where('ward_id', $a->ward_id)->isNotEmpty()) <button type="button" class="btn btn-xs btn-default" data-toggle="modal" data-target="#bed_modal" id="adm_bed_btn">{{ $a->bed_id ? __('wardcare.change_bed') : __('wardcare.give_bed') }}</button>@endif</td></tr>
                    <tr><th>@lang('lang_v1.admission_date')</th><td>{{ @format_datetime($a->admission_date) }}</td></tr>
                    <tr><th>@lang('lang_v1.days_admitted')</th><td>{{ $a->days_admitted }}</td></tr>
                    <tr><th>@lang('lang_v1.admitting_doctor')</th><td>{{ optional($a->admittingDoctor)->user_full_name ?? '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.admitted_by')</th><td>{{ optional($a->admittedBy)->user_full_name ?? '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.deposit')</th><td><span class="display_currency" data-currency_symbol="true">{{ $a->deposit_amount }}</span></td></tr>
                    <tr><th>@lang('lang_v1.reason_for_admission')</th><td style="white-space:pre-line;">{{ $a->reason_for_admission ?: '-' }}</td></tr>
                    @if($a->status == 'discharged')
                        <tr><th>@lang('lang_v1.discharge_date')</th><td>{{ @format_datetime($a->discharge_date) }}</td></tr>
                        @if ($a->discharge_outcome)<tr><th>@lang('phealth.outcome_label')</th><td id="adm_outcome">@lang('phealth.out_' . $a->discharge_outcome)</td></tr>@endif
                        <tr><th>@lang('lang_v1.discharge_notes')</th><td style="white-space:pre-line;">{{ $a->discharge_notes ?: '-' }}</td></tr>
                    @endif
                </table>
            </div>

            <div class="tab-pane" id="adm_caretakers">
                @can('admission.update')
                    @if($a->status == 'active')
                        {!! Form::open(['url' => action([\App\Http\Controllers\AdmissionController::class, 'addCaretaker'], [$a->id]), 'method' => 'post', 'class' => 'form-inline tw-mb-3']) !!}
                            {!! Form::text('name', null, ['class' => 'form-control', 'placeholder' => __('lang_v1.caretaker_name'), 'required']) !!}
                            {!! Form::text('phone', null, ['class' => 'form-control', 'placeholder' => __('lang_v1.caretaker_phone')]) !!}
                            {!! Form::text('relationship', null, ['class' => 'form-control', 'placeholder' => __('lang_v1.relationship')]) !!}
                            <label class="checkbox-inline">{!! Form::checkbox('is_primary', 1) !!} @lang('lang_v1.primary')</label>
                            <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white">@lang('messages.add')</button>
                        {!! Form::close() !!}
                    @endif
                @endcan
                <table class="table table-bordered table-striped">
                    <thead><tr><th>@lang('lang_v1.caretaker_name')</th><th>@lang('lang_v1.caretaker_phone')</th><th>@lang('lang_v1.relationship')</th><th>@lang('lang_v1.primary')</th></tr></thead>
                    <tbody>
                        @forelse($a->caretakers as $ct)
                            <tr>
                                <td>{{ $ct->name }}</td>
                                <td>{{ $ct->phone ?: '-' }}</td>
                                <td>{{ $ct->relationship ?: '-' }}</td>
                                <td>@if($ct->is_primary)<span class="label label-success">@lang('lang_v1.primary')</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">@lang('lang_v1.no_records_found')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="tab-pane" id="adm_transfers">
                <table class="table table-bordered table-striped">
                    <thead><tr><th>@lang('lang_v1.date')</th><th>@lang('lang_v1.from')</th><th>@lang('lang_v1.to')</th><th>@lang('lang_v1.reason')</th></tr></thead>
                    <tbody>
                        @forelse($a->transfers->sortByDesc('transfer_date') as $t)
                            <tr>
                                <td>{{ @format_datetime($t->transfer_date) }}</td>
                                <td>{{ optional($t->fromWard)->name ?: '-' }}</td>
                                <td>{{ optional($t->toWard)->name ?: '-' }}</td>
                                <td>{{ $t->reason ?: '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">@lang('lang_v1.no_records_found')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- ============ PosInnova: THE DOCTORS: rounds, tests, operations (App\Utils\WardCare::ofStay) ============ --}}
            @if($care['may_read'])
            <div class="tab-pane" id="adm_doctor">
                @include('admission.partials.doctor')
            </div>
            @endif

            {{-- ============ NURSING: VITALS ============ --}}
            <div class="tab-pane" id="adm_vitals">
                @php $lv = $nursing['latest_vital']; @endphp

                {{-- KPI strip --}}
                <div class="tw-grid tw-grid-cols-2 sm:tw-grid-cols-4 tw-gap-3 tw-mb-4">
                    @if(! $lv)
                    {{-- PosInnova: nothing measured is not "stable" --}}
                    <div class="tw-rounded-xl tw-ring-1 tw-ring-amber-300 tw-bg-amber-50 tw-p-3" id="adm_no_vitals">
                        <p class="tw-text-xs tw-text-gray-500 tw-mb-1">@lang('lang_v1.latest_status')</p>
                        <p class="tw-text-base tw-font-bold" style="color:#93370d"><i class="fas fa-question-circle"></i> @lang('wardcare.no_vitals')</p>
                    </div>
                    @else
                    <div class="tw-rounded-xl tw-ring-1 {{ $nursing['kpis']['abnormal_latest'] ? 'tw-ring-red-200 tw-bg-red-50' : 'tw-ring-green-200 tw-bg-green-50' }} tw-p-3">
                        <p class="tw-text-xs tw-text-gray-500 tw-mb-1">@lang('lang_v1.latest_status')</p>
                        <p class="tw-text-base tw-font-bold {{ $nursing['kpis']['abnormal_latest'] ? 'tw-text-red-600' : 'tw-text-green-600' }}">
                            <i class="fas fa-{{ $nursing['kpis']['abnormal_latest'] ? 'exclamation-triangle' : 'check-circle' }}"></i>
                            {{ $nursing['kpis']['abnormal_latest'] ? __('lang_v1.needs_attention') : __('lang_v1.stable') }}
                        </p>
                    </div>
                    @endif
                    <div class="tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-bg-white tw-p-3">
                        <p class="tw-text-xs tw-text-gray-500 tw-mb-1">@lang('lang_v1.vitals_today')</p>
                        <p class="tw-text-xl tw-font-bold tw-text-gray-900">{{ $nursing['kpis']['vitals_today'] }}</p>
                    </div>
                    <div class="tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-bg-white tw-p-3">
                        <p class="tw-text-xs tw-text-gray-500 tw-mb-1">@lang('lang_v1.meds_given_today')</p>
                        <p class="tw-text-xl tw-font-bold tw-text-gray-900">{{ $nursing['kpis']['meds_given_today'] }}</p>
                    </div>
                    <div class="tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-bg-white tw-p-3">
                        <p class="tw-text-xs tw-text-gray-500 tw-mb-1">@lang('lang_v1.last_obs')</p>
                        <p class="tw-text-sm tw-font-semibold tw-text-gray-900">{{ $lv ? $lv->observed_at->diffForHumans() : '—' }}</p>
                    </div>
                </div>

                {{-- Trend sparklines --}}
                <div class="tw-grid tw-grid-cols-2 lg:tw-grid-cols-4 tw-gap-3 tw-mb-4">
                    @include('nursing.partials.sparkline', ['series' => $nursing['vital_series']['temperature'], 'label' => __('lang_v1.temperature_c'), 'unit' => '°C', 'color' => '#e67e22', 'lo' => 36.1, 'hi' => 37.9])
                    @include('nursing.partials.sparkline', ['series' => $nursing['vital_series']['pulse'], 'label' => __('lang_v1.pulse_bpm'), 'unit' => 'bpm', 'color' => '#e74c3c', 'lo' => $nursing['bands']['pulse'][0] ?? 60, 'hi' => $nursing['bands']['pulse'][1] ?? 100])
                    @include('nursing.partials.sparkline', ['series' => $nursing['vital_series']['spo2'], 'label' => __('lang_v1.spo2'), 'unit' => '%', 'color' => '#2980b9', 'lo' => 95, 'hi' => 100])
                    @include('nursing.partials.sparkline', ['series' => $nursing['vital_series']['bp_systolic'], 'label' => __('lang_v1.bp_systolic'), 'unit' => 'mmHg', 'color' => '#8e44ad', 'lo' => $nursing['bands']['bp_systolic'][0] ?? 90, 'hi' => $nursing['bands']['bp_systolic'][1] ?? 130])
                </div>

                {{-- PosInnova: the coma score over time (App\Utils\ComaScore) --}}
                @php $comas = $nursing['coma'] ?? collect(); $coma_by_vital = $comas->whereNotNull('nursing_vital_id')->keyBy('nursing_vital_id'); @endphp
                @include('clinic.partials.coma_history', ['comas' => $comas, 'id' => 'adm_coma'])
                @if($a->status == 'active' && auth()->user()->can('nursing.chart_vitals'))
                    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.record_vitals')])
                        {!! Form::open(['url' => action([\App\Http\Controllers\NursingController::class, 'storeVitals'], [$a->id]), 'method' => 'post']) !!}
                        <div class="row">
                            <div class="col-sm-2 col-xs-6"><div class="form-group">{!! Form::label('temperature', __('lang_v1.temperature_c')) !!}{!! Form::number('temperature', null, ['class' => 'form-control', 'step' => '0.1', 'min' => 0]) !!}</div></div>
                            <div class="col-sm-2 col-xs-6"><div class="form-group">{!! Form::label('pulse', __('lang_v1.pulse_bpm')) !!}{!! Form::number('pulse', null, ['class' => 'form-control', 'min' => 0]) !!}</div></div>
                            <div class="col-sm-2 col-xs-6"><div class="form-group">{!! Form::label('respiratory_rate', __('lang_v1.resp_rate')) !!}{!! Form::number('respiratory_rate', null, ['class' => 'form-control', 'min' => 0]) !!}</div></div>
                            <div class="col-sm-3 col-xs-12"><div class="form-group">{!! Form::label('bp', __('lang_v1.blood_pressure')) !!}<div class="tw-flex tw-items-center tw-gap-1">{!! Form::number('bp_systolic', null, ['class' => 'form-control', 'placeholder' => 'Sys']) !!}<span>/</span>{!! Form::number('bp_diastolic', null, ['class' => 'form-control', 'placeholder' => 'Dia']) !!}</div></div></div>
                            <div class="col-sm-3 col-xs-12"><div class="form-group">{!! Form::label('spo2', __('lang_v1.spo2')) !!}{!! Form::number('spo2', null, ['class' => 'form-control', 'min' => 0, 'max' => 100]) !!}</div></div>
                            <div class="col-sm-2 col-xs-6"><div class="form-group">{!! Form::label('pain_score', __('lang_v1.pain_score')) !!}{!! Form::number('pain_score', null, ['class' => 'form-control', 'min' => 0, 'max' => 10]) !!}</div></div>
                            <div class="col-sm-2 col-xs-6"><div class="form-group">{!! Form::label('blood_sugar', __('lang_v1.blood_sugar')) !!}{!! Form::number('blood_sugar', null, ['class' => 'form-control', 'min' => 0]) !!}</div></div>
                            <div class="col-sm-2 col-xs-6"><div class="form-group">{!! Form::label('weight', __('lang_v1.weight_kg')) !!}{!! Form::number('weight', null, ['class' => 'form-control', 'step' => '0.01', 'min' => 0]) !!}</div></div>
                            <div class="col-sm-6"><div class="form-group">{!! Form::label('notes', __('lang_v1.notes')) !!}{!! Form::textarea('notes', null, ['class' => 'form-control pi-points pi-quiet', 'rows' => 1, 'maxlength' => 2000]) !!}</div></div>
                        </div>
                        @include('clinic.partials.coma_picker', ['id' => 'adm_coma_pick', 'open' => $comas->isNotEmpty() && $comas->last()->observed_at->gt(now()->subDay()), 'dob' => optional(optional($a->patient)->patientDetails)->date_of_birth])
                        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white">@lang('lang_v1.record_vitals')</button>
                        {!! Form::close() !!}
                    @endcomponent
                @endif

                <div class="table-responsive">
                    <table class="table table-bordered table-condensed table-striped">
                        <thead><tr>
                            <th>@lang('lang_v1.time')</th><th>@lang('lang_v1.temperature_c')</th><th>@lang('lang_v1.pulse_bpm')</th>
                            <th>@lang('lang_v1.resp_rate')</th><th>@lang('lang_v1.blood_pressure')</th><th>@lang('lang_v1.spo2')</th>
                            <th>@lang('lang_v1.pain_score')</th>@if($coma_by_vital->isNotEmpty())<th>@lang('coma.col')</th>@endif<th>@lang('lang_v1.by')</th>
                        </tr></thead>
                        <tbody>
                            @forelse($nursing['vitals']->sortByDesc('observed_at') as $v)
                                <tr @if($v->is_abnormal) style="background-color:#fff3cd;" @endif>
                                    <td>{{ @format_datetime($v->observed_at) }}</td>
                                    <td>{{ $v->temperature !== null ? $v->temperature + 0 : '-' }}</td>
                                    <td>{{ $v->pulse ?? '-' }}</td>
                                    <td>{{ $v->respiratory_rate ?? '-' }}</td>
                                    <td>{{ ($v->bp_systolic && $v->bp_diastolic) ? $v->bp_systolic.'/'.$v->bp_diastolic : '-' }}</td>
                                    <td>{{ $v->spo2 ? $v->spo2.'%' : '-' }}</td>
                                    <td>{{ $v->pain_score !== null ? $v->pain_score.'/10' : '-' }}</td>
                                    @if($coma_by_vital->isNotEmpty())@php $cv = $coma_by_vital[$v->id] ?? null; @endphp<td>@if($cv)<span style="color:{{ \App\Utils\ComaScore::colour($cv) }};font-weight:700">{{ \App\Utils\ComaScore::short($cv) }}</span>@if($cv->pupil_r === 'fixed' || $cv->pupil_l === 'fixed' || ($cv->pupil_size && $cv->pupil_size !== 'equal')) <i class="fas fa-eye" style="color:#b42318" title="{{ \App\Utils\ComaScore::pupilsLine($cv) }}"></i>@endif @else-@endif</td>@endif
                                    <td>{{ optional($v->recordedBy)->user_full_name ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">@lang('lang_v1.no_vitals_yet')</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- ============ PosInnova: THE MEDICINE CHART (App\Utils\MedicineChart) ============ --}}
            <div class="tab-pane" id="adm_mar">
                @if($chart['ready'])@include('medicine_chart.partials.chart')@endif
            </div>

            {{-- ============ PosInnova: THE FLUID BALANCE CHART (App\Utils\FluidBalance) ============ --}}
            @if($fluid)
            <div class="tab-pane" id="adm_fluid">
                @include('fluid.partials.tab', ['a' => $admission])
            </div>
            @endif

            {{-- ============ NURSING: NOTES ============ --}}
            <div class="tab-pane" id="adm_notes">
                @if($a->status == 'active' && auth()->user()->can('nursing.add_notes'))
                    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.add_nursing_note')])
                        {!! Form::open(['url' => action([\App\Http\Controllers\NursingController::class, 'storeNote'], [$a->id]), 'method' => 'post']) !!}
                        <div class="row">
                            <div class="col-sm-3"><div class="form-group">{!! Form::label('shift', __('lang_v1.shift')) !!}{!! Form::select('shift', ['' => '-', 'morning' => __('lang_v1.morning'), 'afternoon' => __('lang_v1.afternoon'), 'night' => __('lang_v1.night')], null, ['class' => 'form-control']) !!}</div></div>
                            <div class="col-sm-3"><div class="form-group">{!! Form::label('note_type', __('lang_v1.note_type')) !!}{!! Form::select('note_type', ['general' => __('lang_v1.note_type_general'), 'observation' => __('lang_v1.note_type_observation'), 'intervention' => __('lang_v1.note_type_intervention'), 'incident' => __('lang_v1.note_type_incident'), 'handover' => __('lang_v1.note_type_handover')], 'general', ['class' => 'form-control']) !!}</div></div>
                            <div class="col-sm-12"><div class="form-group">{!! Form::label('note', __('lang_v1.note') . ':*') !!}{!! Form::textarea('note', null, ['class' => 'form-control pi-points', 'rows' => 3, 'required']) !!}</div></div>
                        </div>
                        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white">@lang('lang_v1.add_note')</button>
                        {!! Form::close() !!}
                    @endcomponent
                @endif

                {{-- Timeline --}}
                <div class="tw-relative tw-pl-6">
                    @php $note_icons = ['observation'=>'fa-eye','intervention'=>'fa-hand-holding-medical','incident'=>'fa-exclamation-triangle','handover'=>'fa-people-arrows','general'=>'fa-comment-medical']; @endphp
                    @forelse($nursing['notes'] as $n)
                        <div class="tw-relative tw-pb-4 tw-border-l-2 tw-border-gray-200 tw-pl-4 tw--ml-px">
                            <span class="tw-absolute tw--left-[9px] tw-top-1 tw-w-4 tw-h-4 tw-rounded-full tw-bg-indigo-500 tw-ring-2 tw-ring-white tw-flex tw-items-center tw-justify-center">
                                <i class="fas {{ $note_icons[$n->note_type] ?? 'fa-comment-medical' }} tw-text-white tw-text-[8px]"></i>
                            </span>
                            <div class="tw-flex tw-items-center tw-gap-2 tw-flex-wrap">
                                <span class="tw-text-sm tw-font-semibold tw-text-gray-900">{{ __('lang_v1.note_type_' . $n->note_type) }}</span>
                                @if($n->shift)<span class="label label-default">{{ __('lang_v1.' . $n->shift) }}</span>@endif
                                <span class="tw-text-xs tw-text-gray-400">{{ @format_datetime($n->noted_at) }} · {{ optional($n->recordedBy)->user_full_name }}</span>
                            </div>
                            <p class="tw-text-sm tw-text-gray-700 tw-mt-1 tw-mb-0" style="white-space: pre-wrap;">{{ $n->note }}</p>
                        </div>
                    @empty
                        <p class="text-muted text-center" style="padding:20px 0;">@lang('lang_v1.no_notes_yet')</p>
                    @endforelse
                </div>
            </div>

            <div class="tab-pane" id="adm_bill">
                {{-- PosInnova inpatient billing: App\Utils\AdmissionBill --}}
                @if($statement !== null)
                    @include('admission.partials.bill', ['a' => $admission])
                @else
                    {{-- no "View patient bills": no money shown, but a nurse still records the services she gives --}}
                    @php $nb_service = (auth()->user()->can('admission.update') || auth()->user()->can('nursing.add_notes')) && $admission->status === 'active' && $services->count(); @endphp
                    <div class="text-center" style="padding:20px 0;" id="adm_bill_no_access">
                        <p class="text-muted">@lang('inpatient.bill_no_access')</p>
                        @if($nb_service)
                            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" data-toggle="modal" data-target="#ib_service_modal"><i class="fas fa-syringe" aria-hidden="true"></i> @lang('inpatient.add_service')</button>
                        @endif
                    </div>
                    @if($nb_service)
                        @include('admission.partials.service_modal', ['a' => $admission, 'services' => $services])
                    @endif
                @endif
            </div>
        </div>
    </div>

    {{-- Ward transfer modal --}}
    @if($a->status == 'active')
        @can('ward_transfer.create')
            <div class="modal fade" id="transfer_modal" tabindex="-1" role="dialog">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        {!! Form::open(['url' => action([\App\Http\Controllers\AdmissionController::class, 'transferWard'], [$a->id]), 'method' => 'post']) !!}
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal">&times;</button>
                            <h4 class="modal-title">@lang('lang_v1.transfer_ward')</h4>
                        </div>
                        <div class="modal-body">
                            <div class="form-group">
                                {!! Form::label('to_ward_id', __('lang_v1.to_ward') . ':*') !!}
                                {!! Form::select('to_ward_id', \App\Ward::forDropdown(session('user.business_id'), true), null, ['class' => 'form-control', 'required']) !!}
                            </div>
                            {{-- PosInnova: the bed is chosen with the ward (the patient used to arrive there without one) --}}
                            @php $beds_by_ward = $free_beds->groupBy('ward_id')->map(fn ($b) => $b->map(fn ($x) => [$x->id, $x->bed_number])->values()); @endphp
                            <div class="form-group">
                                <label for="to_bed_id">@lang('wardcare.bed_optional'):</label>
                                <select name="to_bed_id" id="to_bed_id" class="form-control" data-beds="{{ $beds_by_ward->toJson() }}" data-later="{{ __('wardcare.bed_later') }}" data-none="{{ __('wardcare.no_free_bed') }}"></select>
                            </div>
                            <div class="form-group">
                                {!! Form::label('reason', __('lang_v1.reason') . ':') !!}
                                {!! Form::textarea('reason', null, ['class' => 'form-control pi-points pi-quiet', 'rows' => 2]) !!}
                            </div>
                            <p class="help-block">@lang('lang_v1.transfer_bed_note')</p>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('lang_v1.transfer')</button>
                            <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
                        </div>
                        {!! Form::close() !!}
                    </div>
                </div>
            </div>
        @endcan
        @if($free_beds->where('ward_id', $a->ward_id)->isNotEmpty())
            <div class="modal fade" id="bed_modal" tabindex="-1" role="dialog">
                <div class="modal-dialog modal-sm" role="document"><div class="modal-content">
                    <form method="POST" action="{{ action([\App\Http\Controllers\AdmissionController::class, 'setBed'], [$a->id]) }}">
                        @csrf
                        <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">{{ $a->bed_id ? __('wardcare.change_bed') : __('wardcare.give_bed') }}</h4></div>
                        <div class="modal-body"><label for="set_bed_id">{{ optional($a->ward)->name }}</label>
                            <select name="bed_id" id="set_bed_id" class="form-control" required>@foreach($free_beds->where('ward_id', $a->ward_id) as $fb)<option value="{{ $fb->id }}">{{ $fb->bed_number }}</option>@endforeach</select></div>
                        <div class="modal-footer"><button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('messages.save')</button></div>
                    </form>
                </div></div>
            </div>
        @endif
    @endif

    {{-- Pay-due modal (reuse customer payment flow) --}}
    <div class="modal fade pay_contact_due_modal" tabindex="-1" role="dialog" aria-labelledby="gridSystemModalLabel"></div>

    {{-- PosInnova hospital: certificates and letters (App\Utils\ClinicDocuments) --}}
    @if(auth()->user()->can('clinic_document.issue') || auth()->user()->can('patient.view'))
        @include('clinic.documents.partials.list', ['doc_source' => 'admission', 'doc_ids' => ['contact_id' => $admission->contact_id, 'visit_id' => $admission->visit_id, 'admission_id' => $admission->id]])
    @endif
</section>
@if($fluid)@include('fluid.partials.windows')@endif
@include('clinic.partials.points_js')
@endsection

@section('javascript')
<script>
    // PosInnova inpatient billing
    $(function () {
        if (/^#adm_[a-z]+$/.test(location.hash)) { $('.nav-tabs a[href="' + location.hash + '"]').tab('show'); }
        // PosInnova: the free beds of the ward chosen in the transfer window
        var $tb = $('#to_bed_id');
        $('#transfer_modal [name=to_ward_id]').on('change', function () {
            var beds = ($tb.data('beds') || {})[$(this).val()] || [];
            $tb.empty().append(new Option(beds.length ? $tb.data('later') : $tb.data('none'), ''));
            $.each(beds, function (i, b) { $tb.append(new Option(b[1], b[0])); });
            if (beds.length) { $tb.val(beds[0][0]); }
        }).trigger('change');
        $('#ib_pay_modal').on('show.bs.modal', function (e) {
            var kind = $(e.relatedTarget).data('kind') || 'payment', $t = $('#ib_pay_title');
            $('#ib_pay_kind').val(kind);
            $t.text($t.data('t-' + kind));
            if (kind === 'deposit') { $('#ib_pay_amount').val(''); }
        });
        var ibTotal = function () {
            var p = parseFloat($('#ib_service_id option:selected').data('price')) || 0, q = parseFloat($('#ib_service_qty').val()) || 0;
            $('#ib_service_amount').val(p * q);
            $('#ib_service_total').text(__currency_trans_from_en(p * q, true));
        };
        $(document).on('change input', '#ib_service_id, #ib_service_qty', ibTotal);
        ibTotal();
    });
</script>
    <script src="{{ asset('js/payment.js?v=' . $asset_v) }}"></script>
    <script>
        $(document).ready(function () {
            // Re-open the relevant tab after a nursing form submit.
            @if(session('open_tab'))
                var target = '#{{ session('open_tab') }}';
                $('.nav-tabs a[href="' + target + '"]').tab('show');
            @endif
        });
    </script>
@endsection
