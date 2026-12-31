@extends('layouts.app')
@section('title', __('lang_v1.view_visit'))

@php
    $pd = optional($visit->patient)->patientDetails;
@endphp

@section('content')
<section class="content">
    @include('registers.partials.of_patient', ['who' => $visit->patient, 'visit_id' => $visit->id])
    @include('campaigns.of_patient', ['who' => $visit->patient])
    {{-- PosInnova emergency (App\Utils\ClinicEmergency) --}}
    @if($visit->type === 'emergency')
        @php $eml = (int) ($visit->triage_level ?: 4); @endphp
        <div class="em-visit" style="border-left:8px solid {{ \App\Utils\ClinicEmergency::COLOURS[$eml] }};background:{{ \App\Utils\ClinicEmergency::BG[$eml] }};border-radius:12px;padding:12px 14px;margin-bottom:12px;display:flex;flex-wrap:wrap;gap:10px 18px;align-items:center">
            <span class="label" style="background:{{ \App\Utils\ClinicEmergency::COLOURS[$eml] }};font-size:14px">{{ __('emergency.tag', ['colour' => mb_strtoupper(\App\Utils\ClinicEmergency::label($eml))]) }}</span>
            @if($visit->chief_complaint)<strong>{{ $visit->chief_complaint }}</strong>@endif
            @if($visit->arrival_mode)<span>{{ __('emergency.arrival') }}: {{ __('emergency.arrival_' . $visit->arrival_mode) }}</span>@endif
            <span>@lang('emergency.pay_later')</span>
            @if($visit->status === 'open' && (auth()->user()->can('emergency.register') || auth()->user()->can('visit.receive_patients')))
                <form method="POST" action="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'retriage'], [$visit->id]) }}" style="display:flex;gap:6px;align-items:center;margin:0">
                    @csrf
                    <label for="em_rt" style="margin:0">@lang('emergency.retriage')</label>
                    <select name="triage_level" id="em_rt" class="form-control input-sm" style="width:auto">
                        @foreach(\App\Utils\ClinicEmergency::LEVELS as $o)<option value="{{ $o }}" @if($o === $eml) selected @endif>{{ \App\Utils\ClinicEmergency::label($o) }}</option>@endforeach
                    </select>
                    <button type="submit" class="btn btn-default btn-sm">OK</button>
                </form>
            @endif
            @if(optional($pd)->is_unidentified && (auth()->user()->can('emergency.register') || auth()->user()->can('visit.receive_patients')))
                <button type="button" class="btn btn-default btn-sm" data-toggle="modal" data-target="#em_person_modal" id="em_person_btn"><i class="fas fa-user-edit" aria-hidden="true"></i> @lang('wardcare.correct_person')</button>
            @endif
        </div>
        @if(optional($pd)->is_unidentified && (auth()->user()->can('emergency.register') || auth()->user()->can('visit.receive_patients')))
            @include('clinic.emergency.person_modal')
        @endif
    @endif

    <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5 tw-mb-4">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-4">
            <div>
                <p class="tw-text-xl tw-font-semibold tw-text-gray-900 tw-mb-1">
                    {{-- PosInnova: the name opens the patient's file (a doctor had no way there from the visit) --}}
                    @if ($visit->patient && auth()->user()->can('patient.view'))
                        <a href="{{ action([\App\Http\Controllers\PatientController::class, 'show'], [$visit->contact_id]) }}" id="visit_patient_link" class="tw-text-gray-900 hover:tw-underline">{{ $visit->patient->name }}</a>
                    @else
                        {{ optional($visit->patient)->name }}
                    @endif
                    <small class="tw-text-gray-500">{{ optional($pd)->file_number ? '· ' . $pd->file_number : '' }}</small>
                </p>
                <p class="tw-text-sm tw-text-gray-500 tw-mb-0">
                    <span class="label label-info">{{ $visit->ref_no }}</span>
                    {{ __('lang_v1.visit_type_' . $visit->type) }} ·
                    {{ @format_date($visit->visit_date) }} ·
                    <span class="label {{ $visit->status == 'open' ? 'label-success' : 'label-default' }}">{{ __('lang_v1.visit_status_' . $visit->status) }}</span>
                </p>
            </div>
            <div class="tw-flex tw-items-center tw-gap-2" style="flex-wrap:wrap">
                @php $v_stay = \App\Utils\WardCare::activeAdmission($visit->business_id, $visit->contact_id); @endphp
                @if ($v_stay && auth()->user()->can('admission.view'))
                    <a href="{{ url('admissions/' . $v_stay->id) }}" class="tw-dw-btn tw-dw-btn-sm tw-bg-sky-600 tw-text-white tw-border-none" id="visit_stay"><i class="fas fa-procedures"></i> {{ __('wardcare.in_bed', ['ward' => optional($v_stay->ward)->name]) }}</a>
                @elseif (! $v_stay && $visit->status == 'open' && \App\Utils\WardCare::mayAdmit(auth()->user(), $visit->business_id, $visit->contact_id) && \App\Utils\ClinicSettings::sectionOn($visit->business_id, 'wards'))
                    <a href="{{ action([\App\Http\Controllers\AdmissionController::class, 'create'], ['contact_id' => $visit->contact_id, 'visit_id' => $visit->id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="visit_admit"><i class="fas fa-procedures"></i> @lang('lang_v1.admit')</a>
                @endif
                {{-- PosInnova: a procedure without a consultation, back to the waiting room, undoing a check-in after the call --}}
                @include('clinic.procedures.partials.visit_actions')
                @if($visit->status == 'open')
                    @can('consultation.create')
                        @if ($visit->queue_status == 'waiting' && auth()->user()->can('visit.receive_patients'))
                            {{-- queued patients are called in through the queue (pay-first gate, timings) --}}
                            <form method="POST" action="{{ action([\App\Http\Controllers\ClinicQueueController::class, 'start'], [$visit->id]) }}" style="display:inline;">
                                @csrf
                                <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none" {{ $pay_blocks ? 'disabled' : '' }}>
                                    <i class="fas fa-stethoscope"></i> @lang('clinic.call_in')
                                </button>
                            </form>
                        @elseif (! $pay_blocks)
                            <a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'create']) }}?visit_id={{ $visit->id }}"
                                class="tw-dw-btn tw-dw-btn-sm tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none">
                                <i class="fas fa-stethoscope"></i> @lang('lang_v1.new_consultation')
                            </a>
                        @endif
                    @endcan
                    @can('visit.close')
                        <form method="POST" action="{{ action([\App\Http\Controllers\VisitController::class, 'close'], [$visit->id]) }}" style="display:inline;">
                            @csrf
                            <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                                <i class="fas fa-check-circle"></i> @lang('lang_v1.close_visit')
                            </button>
                        </form>
                    @endcan
                @endif
                <a href="{{ action([\App\Http\Controllers\VisitController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                    <i class="fa fa-arrow-left"></i> @lang('messages.back')
                </a>
            </div>
        </div>
    </div>

    {{-- PosInnova clinic: check-in (queue number, doctor, package, invoice) --}}
    @if ($visit->queue_no || $visit->fee_transaction_id)
        @php
            $fee = $visit->feeTransaction;
            $fee_paid = $fee ? (float) $fee->payment_lines()->sum('amount') : 0;
            $pay_state = $fee && $visit->procedureOnly() ? ($fee->payment_status ?: $pay_state) : $pay_state;   // here the fee's own, not the procedures'
            $pay_cls = ['paid' => 'label-success', 'partial' => 'label-warning', 'due' => 'label-danger'][$pay_state] ?? 'label-default';
        @endphp
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5 tw-mb-4" id="checkin_panel">
            <div class="tw-flex tw-flex-wrap tw-items-center tw-gap-6">
                @if ($visit->queue_no)
                    <div class="tw-text-center" style="min-width:110px;">
                        <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold">@lang('clinic.queue_no')</div>
                        <div class="tw-font-bold" style="font-size:44px; line-height:1; color:#1d4ed8;" id="queue_no_big">{{ $visit->queue_no }}</div>
                        @if ($visit->queue_status)
                            <span class="label {{ ['waiting' => 'label-info', 'with_doctor' => 'label-warning', 'seen' => 'label-success', 'no_show' => 'label-default', 'cancelled' => 'label-danger'][$visit->queue_status] ?? 'label-default' }}">{{ __('clinic.queue_' . $visit->queue_status) }}</span>
                        @endif
                    </div>
                @endif
                <div style="min-width:180px;">
                    <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold">@lang('clinic.doctor')</div>
                    <div class="tw-font-semibold tw-text-gray-900">{{ optional($visit->doctor)->user_full_name ?: '-' }}</div>
                    <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold tw-mt-2">@lang('clinic.package')</div>
                    <div class="tw-font-semibold tw-text-gray-900">{{ optional($visit->package)->name ?: '-' }}</div>
                </div>
                @if ($fee)
                    <div style="min-width:200px;">
                        <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold">@lang('clinic.checkin_invoice')</div>
                        <div class="tw-font-semibold tw-text-gray-900">{{ $fee->invoice_no }}
                            <span class="label {{ $pay_cls }}">{{ __('lang_v1.' . ($pay_state == 'none' ? 'paid' : $pay_state)) }}</span></div>
                        <div class="tw-text-sm tw-text-gray-700">
                            @lang('sale.total'): <strong><span class="display_currency" data-currency_symbol="true">{{ $fee->final_total }}</span></strong>
                            · @lang('clinic.paid_so_far'): <span class="display_currency" data-currency_symbol="true">{{ $fee_paid }}</span>
                        </div>
                        @if ($visit->cover_until)
                            {{-- the fee also covers return visits for a while --}}
                            <div class="tw-text-sm tw-text-green-700" id="cover_info"><i class="fas fa-redo"></i>
                                {{ __('clinic.cover_paid_until', ['until' => @format_date($visit->cover_until)]) }}
                                · {{ $visit->cover_max_visits ? __('clinic.cover_used_n_of', ['n' => $cover_used, 'max' => $visit->cover_max_visits]) : trans_choice('clinic.cover_used_n', $cover_used, ['n' => $cover_used]) }}
                                @if ($visit->cover_same_doctor) · @lang('clinic.cover_desc_same_doctor')@endif
                            </div>
                        @endif
                    </div>
                @elseif ($visit->procedureOnly() || $visit->fee_waived_at)
                    @include('clinic.procedures.partials.visit_purpose')
                @elseif ($visit->covered_by_visit_id)
                    <div style="min-width:200px;" id="cover_info">
                        <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold">@lang('clinic.checkin_invoice')</div>
                        <div class="tw-font-semibold tw-text-green-700"><i class="fas fa-redo"></i> @lang('clinic.cover_return_visit')</div>
                        @if ($visit->coveredBy)
                            <div class="tw-text-sm tw-text-gray-700">{{ __('clinic.cover_paid_on', ['date' => @format_date($visit->coveredBy->visit_date)]) }}
                                · <a href="{{ action([\App\Http\Controllers\VisitController::class, 'show'], [$visit->covered_by_visit_id]) }}">{{ $visit->coveredBy->ref_no }}</a></div>
                        @endif
                    </div>
                @elseif ($visit->subscription_period_id)
                    @php $plan_period = $visit->subscriptionPeriod; @endphp
                    <div style="min-width:200px;">
                        <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold">@lang('clinic.checkin_invoice')</div>
                        <div class="tw-font-semibold tw-text-green-700"><i class="fas fa-id-card"></i> {{ __('clinic.covered_by_plan', ['plan' => optional($visit->package)->name]) }}</div>
                        @if ($plan_period)
                            <div class="tw-text-sm tw-text-gray-700">{{ @format_date($plan_period->period_start) }} – {{ @format_date($plan_period->period_end) }}</div>
                        @endif
                    </div>
                @endif
                <div class="tw-flex tw-flex-wrap tw-gap-2 tw-ml-auto">
                    @if ($fee && $pay_state != 'paid')
                        @can('sell.payments')
                            <a href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$fee->id]) }}?post_to_register=1" class="add_payment_modal tw-dw-btn tw-dw-btn-sm tw-dw-btn-success tw-text-white">
                                <i class="fas fa-money-bill-alt"></i> @lang('clinic.take_payment')
                            </a>
                        @endcan
                    @endif
                    @if ($fee)
                        <a href="#" data-href="{{ route('sell.printInvoice', [$fee->id]) }}" class="print-invoice tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                            <i class="fas fa-print"></i> @lang('clinic.print_receipt')
                        </a>
                    @endif
                    @include('clinic.receipts.partials.visit_button', ['rcpt_visit_id' => $visit->id])
                    @can('patient.view_bill')
                        <a href="{{ action([\App\Http\Controllers\ClinicAccountController::class, 'show'], [$visit->contact_id]) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                            <i class="fas fa-wallet"></i> @lang('clinic.patient_account')
                        </a>
                    @endcan
                    @if ($visit->status == 'open' && in_array($visit->queue_status, ['waiting', 'no_show']))
                        @if ($pay_blocks && $visit->queue_status == 'waiting')
                            @can('visit.override_pay_first')
                                <form method="POST" action="{{ action([\App\Http\Controllers\ClinicQueueController::class, 'letThrough'], [$visit->id]) }}" style="display:inline;" class="js-confirm" data-confirm="{{ __('clinic.let_through_confirm') }}">
                                    @csrf
                                    <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-warning"><i class="fas fa-door-open"></i> @lang('clinic.let_through')</button>
                                </form>
                            @endcan
                        @endif
                        @can('visit.create')
                            {{-- PosInnova: another doctor before being seen (the first was called away, or the wrong one was chosen) --}}
                            @php $chdoc = \App\Utils\ClinicQueue::doctors(session('user.business_id')); @endphp
                            @if (count($chdoc) > 1)
                                <form method="POST" action="{{ action([\App\Http\Controllers\VisitController::class, 'changeDoctor'], [$visit->id]) }}" id="visit_chdoc_form" style="display:inline-flex;gap:4px;align-items:center;">
                                    @csrf
                                    <select name="doctor_id" class="form-control input-sm" aria-label="@lang('clinic.chdoc_label')" style="width:auto;" required>
                                        @foreach ($chdoc as $did => $dname)
                                            <option value="{{ $did }}" @if ((int) $did === (int) $visit->doctor_id) selected @endif>{{ $dname }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline"><i class="fas fa-exchange-alt"></i> @lang('clinic.chdoc_btn')</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ action([\App\Http\Controllers\VisitController::class, 'cancel'], [$visit->id]) }}" style="display:inline;" class="js-confirm" data-confirm="{{ __('clinic.cancel_checkin_confirm') }}">
                                @csrf
                                <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-error"><i class="fas fa-ban"></i> @lang('clinic.cancel_checkin')</button>
                            </form>
                        @endcan
                    @endif
                    @can('visit.create')
                        <a href="{{ action([\App\Http\Controllers\VisitController::class, 'create']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-primary">
                            <i class="fas fa-plus"></i> @lang('clinic.check_in_next')
                        </a>
                    @endcan
                </div>
            </div>
            @if ($pay_blocks)
                <div class="callout callout-warning" style="margin:12px 0 0;">
                    <i class="fas fa-lock"></i> @lang('clinic.pay_first_blocked')
                </div>
            @elseif ($visit->pay_override_at)
                <p class="text-muted" style="margin:10px 0 0;"><i class="fas fa-door-open"></i>
                    {{ __('clinic.let_through_by', ['user' => optional(\App\User::find($visit->pay_override_by))->user_full_name ?: '-', 'date' => app(\App\Utils\Util::class)->format_date($visit->pay_override_at, true)]) }}</p>
            @endif
        </div>

        {{-- vitals taken at the front desk, before the doctor --}}
        @if ($visit->queue_no)
            <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 tw-mb-4" id="vitals_panel"
                style="display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
                <div style="flex:1; min-width:220px;">
                    <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold"><i class="fas fa-heartbeat"></i> @lang('lang_v1.vitals')</div>
                    @if ($visit->hasVitals())
                        <div class="tw-font-semibold tw-text-gray-900">{{ $visit->vitalsSummary() }}</div>
                        @if ($visit->vitals_note)<div class="tw-text-sm tw-text-gray-700"><em>{{ $visit->vitals_note }}</em></div>@endif
                        <div class="tw-text-xs tw-text-gray-500">{{ __('clinic.vit_taken_by', ['time' => $visit->vitals_taken_at->format('H:i'), 'name' => trim(optional($visit->vitalsTakenBy)->user_full_name)]) }}</div>
                    @else
                        <div class="tw-text-gray-500">@lang('clinic.vit_not_taken')</div>
                    @endif
                </div>
                @if ($visit->status == 'open' && auth()->user()->can('visit.record_vitals'))
                    <a href="{{ action([\App\Http\Controllers\VisitController::class, 'vitals'], [$visit->id]) }}" class="tw-dw-btn tw-dw-btn-sm {{ $visit->hasVitals() ? 'tw-dw-btn-outline' : 'tw-dw-btn-primary tw-text-white' }}">
                        <i class="fas fa-heartbeat"></i> {{ $visit->hasVitals() ? (\App\Utils\VisitChecks::ready() ? __('vchecks.btn_repeat') : __('clinic.vit_edit')) : __('clinic.vit_take') }}</a>
                @endif
                @if ($visit->hasVitals() || $visit->type === 'emergency')
                    <a href="{{ action([\App\Http\Controllers\VisitController::class, 'printChecks'], [$visit->id]) }}" target="_blank" rel="noopener" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="visit_chart_print"><i class="fas fa-print" aria-hidden="true"></i> @lang('vchecks.paper_btn')</a>
                @endif
            </div>
        @endif
        {{-- PosInnova: the checks of the vital signs, when more than one was taken or more are planned (App\Utils\VisitChecks) --}}
        @php $visit_checks = \App\Utils\VisitChecks::forVisit($visit->id); @endphp
        @if ($visit_checks->count() > 1 || ($visit_checks->isNotEmpty() && $visit->check_every_min))
            @include('visit.partials.checks', ['visit' => $visit, 'checks' => $visit_checks, 'strike' => auth()->user()->can('visit.record_vitals')])
        @endif
        {{-- PosInnova: the coma scores of this visit, when more than one was taken (App\Utils\ComaScore) --}}
        @php $visit_comas = \App\Utils\ComaScore::forVisit($visit->id); @endphp
        @if ($visit_comas->count() > 1)@include('clinic.partials.coma_history', ['comas' => $visit_comas, 'id' => 'visit_coma'])@endif
    @endif

    @include('oxygen.of_patient', ['bid' => $visit->business_id, 'contact_id' => $visit->contact_id, 'adm' => null, 'visit' => $visit])
    {{-- PosInnova: the procedures without a consultation, and the consultation fee of this patient (App\Utils\VisitFee) --}}
    @include('clinic.procedures.partials.visit_panel')

    @component('components.widget', ['class' => 'box-primary', 'title' => __('lang_v1.consultations')])
        <div class="table-responsive">
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>@lang('purchase.ref_no')</th>
                        <th>@lang('lang_v1.consultation_type')</th>
                        <th>@lang('lang_v1.diagnosis')</th>
                        <th>@lang('lang_v1.prescriptions')</th>
                        <th>@lang('lang_v1.consulted_by')</th>
                        <th>@lang('lang_v1.status')</th>
                        <th>@lang('lang_v1.date')</th>
                        <th>@lang('messages.action')</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($consultations as $c)
                        <tr>
                            <td>{{ $c->ref_no }}</td>
                            <td>{{ __('lang_v1.consultation_type_' . $c->consultation_type) }}{{ $c->specialty ? ' · ' . $c->specialty : '' }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($c->diagnosis, 60) ?: '-' }}</td>
                            <td>{{ $c->prescriptions->count() }}</td>
                            <td>{{ optional($c->consultedBy)->user_full_name ?? '-' }}</td>
                            <td><span class="label {{ $c->status == 'final' ? 'label-success' : 'label-warning' }}">{{ __('lang_v1.consultation_status_' . $c->status) }}</span></td>
                            <td>{{ @format_datetime($c->consulted_at ?: $c->created_at) }}</td>
                            <td>
                                <a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'show'], [$c->id]) }}" class="btn btn-xs btn-info">
                                    <i class="fas fa-eye"></i> @lang('messages.view')
                                </a>
                                @if ($c->prescriptions->count() > 0)
                                    <a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'prescription'], [$c->id]) }}" target="_blank" class="btn btn-xs btn-primary visit-print-rx" title="{{ __('clinic.rpt_print_rx_help') }}">
                                        <i class="fas fa-prescription"></i> @lang('lang_v1.print_prescription')
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted">@lang('lang_v1.no_records_found')</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endcomponent

</section>

<div class="modal fade payment_modal" tabindex="-1" role="dialog"></div>
<div class="modal fade edit_payment_modal" tabindex="-1" role="dialog"></div>
<section class="invoice print_section" id="receipt_section">    {{-- PosInnova hospital: certificates and letters (App\Utils\ClinicDocuments) --}}
    @if(auth()->user()->can('clinic_document.issue') || auth()->user()->can('patient.view'))
        @include('clinic.documents.partials.list', ['doc_source' => 'visit', 'doc_ids' => ['contact_id' => $visit->contact_id, 'visit_id' => $visit->id]])
    @endif
</section>
@endsection

@section('javascript')
    <script src="{{ asset('js/payment.js?v=' . $asset_v) }}"></script>
    <script>$(document).on('submit', 'form.js-confirm', function () { return confirm($(this).data('confirm')); });</script>
@endsection
