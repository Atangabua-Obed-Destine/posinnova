@extends('layouts.app')
@section('title', __('lang_v1.delivery_record'))

@php
    $d = $delivery;
@endphp

@section('content')
<section class="content">

    <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5 tw-mb-4">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-4">
            <div>
                <p class="tw-text-xl tw-font-semibold tw-text-gray-900 tw-mb-1">
                    <i class="fas fa-baby tw-text-pink-500"></i> {{ optional($d->mother)->name }}
                    <small class="tw-text-gray-500">· {{ $d->ref_no }}</small>
                </p>
                <p class="tw-text-sm tw-text-gray-500 tw-mb-0">
                    {{ __('lang_v1.delivery_type_' . $d->delivery_type) }} · {{ @format_datetime($d->delivery_date) }}
                </p>
            </div>
            <div class="tw-flex tw-flex-wrap tw-items-center tw-gap-2">
            {{-- PosInnova: care after the birth (App\Utils\Postnatal) --}}
            @if (\App\Utils\Postnatal::on($d->business_id) && \App\Utils\Postnatal::mayView(auth()->user()))
                <a href="{{ url('postnatal/' . $d->id) }}" id="del_pnc_btn" class="tw-dw-btn tw-dw-btn-sm tw-bg-indigo-600 tw-text-white tw-border-none"><i class="fas fa-baby"></i> @lang('postnatal.care_after')</a>
            @endif
            {{-- PosInnova: the baby helped to breathe at birth (App\Utils\NewbornResus) --}}
            @if (\App\Utils\NewbornResus::on($d->business_id))
                @if (! empty($resus))
                    <a href="{{ url('newborn-resus/' . $resus->id) }}" id="del_resus_btn" class="tw-dw-btn tw-dw-btn-sm tw-bg-rose-600 tw-text-white tw-border-none"><i class="fas fa-lungs"></i> @lang('resus.title')</a>
                @elseif (($d->baby_outcome ?: 'alive') !== 'stillbirth_macerated' && \App\Utils\NewbornResus::mayRecord(auth()->user()) && $d->delivery_date->gt(now()->subDays(7)))
                    <a href="{{ url('newborn-resus/create?delivery=' . $d->id) }}" id="del_resus_btn" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline"><i class="fas fa-lungs"></i> @lang('resus.write_one')</a>
                @endif
            @endif
            <a href="{{ action([\App\Http\Controllers\DeliveryController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                <i class="fa fa-arrow-left"></i> @lang('messages.back')
            </a>
            </div>
        </div>
        @include('registers.partials.of_patient', ['who' => $d->baby, 'card' => 1])
    </div>

    <div class="row">
        <div class="col-md-6">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.delivery_details')])
                <table class="table table-bordered">
                    <tr><th width="45%">@lang('lang_v1.mother')</th><td>{{ optional($d->mother)->name }}</td></tr>
                    <tr><th>@lang('lang_v1.delivery_date')</th><td>{{ @format_datetime($d->delivery_date) }}</td></tr>
                    <tr><th>@lang('lang_v1.delivery_type')</th><td>{{ __('lang_v1.delivery_type_' . $d->delivery_type) }}</td></tr>
                    @include('maternity.caesarean.on_birth')
                    <tr><th>@lang('lang_v1.attended_by')</th><td>{{ optional($d->attendedBy)->user_full_name ?? '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.complications')</th><td style="white-space:pre-line;">{{ $d->complications ?: '-' }}</td></tr>
                    @if ($d->notes)
                        <tr><th>@lang('lang_v1.notes')</th><td style="white-space:pre-line;">{{ $d->notes }}</td></tr>
                    @endif
                    {{-- PosInnova: the medicine against bleeding after the birth (the third stage) --}}
                    @if (! empty($d->uterotonic))
                        <tr id="del_third_stage"><th>@lang('labour.ut_title')</th><td>{{ __('labour.ut_' . $d->uterotonic) }}@if ($d->uterotonic_min !== null) · {{ trans_choice('labour.ut_after', $d->uterotonic_min, ['n' => $d->uterotonic_min]) }}@endif
                            @if (! empty($d->stock_token)) · @lang('labour.cb_from')@endif</td></tr>
                    @endif
                    <tr><th>@lang('lang_v1.delivery_fee')</th><td><span class="display_currency" data-currency_symbol="true">{{ $d->fee }}</span></td></tr>
                </table>
            @endcomponent
        </div>
        <div class="col-md-6">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.baby_details')])
                <table class="table table-bordered">
                    <tr><th width="45%">@lang('lang_v1.baby_outcome')</th><td>{{ __('lang_v1.baby_outcome_' . ($d->baby_outcome ?: 'alive')) }}</td></tr>
                    <tr><th>@lang('lang_v1.baby_sex')</th><td>{{ $d->baby_sex == 'M' ? __('lang_v1.male') : ($d->baby_sex == 'F' ? __('lang_v1.female') : __('lang_v1.unknown')) }}</td></tr>
                    <tr><th>@lang('lang_v1.baby_weight')</th><td>{{ $d->baby_weight ? $d->baby_weight + 0 . ' kg' : '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.apgar_1min')</th><td>{{ $d->apgar_1min ?? '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.apgar_5min')</th><td>{{ $d->apgar_5min ?? '-' }}</td></tr>
                    {{-- PosInnova: helped to breathe at birth (App\Utils\NewbornResus) --}}
                    @if (! empty($resus))
                        <tr id="del_resus_row"><th>@lang('resus.title')</th><td><a href="{{ url('newborn-resus/' . $resus->id) }}">{{ __('resus.o_' . $resus->outcome) }}</a>@if ($resus->vent_s !== null) · {{ __('resus.bag_at', ['t' => \App\Utils\NewbornResus::clock($resus->vent_s)]) }}@endif</td></tr>
                    @endif
                    <tr><th>@lang('lang_v1.baby_patient')</th>
                        <td>
                            @if($d->baby)
                                <a href="{{ action([\App\Http\Controllers\PatientController::class, 'show'], [$d->baby->id]) }}">
                                    {{ $d->baby->name }}
                                    @if(optional($d->baby->patientDetails)->file_number)<span class="label label-info">{{ $d->baby->patientDetails->file_number }}</span>@endif
                                </a>
                            @else
                                <span class="text-muted">@lang('lang_v1.baby_not_registered')</span>
                            @endif
                        </td>
                    </tr>
                </table>
            @endcomponent
        </div>
    </div>

    {{-- PosInnova hospital: certificates and letters (App\Utils\ClinicDocuments) --}}
    @if(auth()->user()->can('clinic_document.issue') || auth()->user()->can('patient.view'))
        @include('clinic.documents.partials.list', ['doc_source' => 'delivery', 'doc_ids' => ['delivery_id' => $delivery->id]])
    @endif

    {{-- PosInnova (safety step 4): a delivery recorded by mistake is voided with a reason, never edited away --}}
    @can('delivery.record')
    <div class="row no-print"><div class="col-md-8">
        <details id="del_void_box" style="margin-top:14px;border:1px solid #fecaca;border-radius:10px;padding:10px 14px;background:#fff7f7">
            <summary style="cursor:pointer;font-weight:600;color:#b91c1c">@lang('checks.void_delivery_title')</summary>
            <p style="margin:10px 0 6px">@lang('checks.void_delivery_what')</p>
            <ul style="margin:0 0 10px 18px">
                <li>@lang('checks.void_delivery_c1')</li>
                <li>@lang('checks.void_delivery_c2')</li>
                <li>@lang('checks.void_delivery_c3')</li>
                <li>@lang('checks.void_delivery_c4')</li>
            </ul>
            <form method="POST" action="{{ action([\App\Http\Controllers\DeliveryController::class, 'void'], [$delivery->id]) }}" id="del_void_form"
                  onsubmit="return confirm(@json(__('checks.void_delivery_confirm', ['ref' => $delivery->ref_no])));">
                @csrf
                <label for="del_void_reason">@lang('checks.void_reason_label')</label>
                <textarea name="void_reason" id="del_void_reason" class="form-control" rows="2" required minlength="5" placeholder="@lang('checks.void_reason_ph')"></textarea>
                <button type="submit" class="btn btn-danger" style="margin-top:8px">@lang('checks.void_delivery_btn')</button>
            </form>
        </details>
    </div></div>
    @endcan
</section>
@endsection
