@extends('layouts.app')
@section('title', __('lang_v1.discharge'))

@php
    $a = $admission;
    $pd = optional($a->patient)->patientDetails;
    $st = $statement;
    $m = fn ($x) => '<span class="display_currency" data-currency_symbol="true">' . e((float) $x) . '</span>';
    $can_money = auth()->user()->can('sell.payments');
    $can_leave = auth()->user()->can('admission.discharge_unpaid');
    $credit_after = $owed_at_discharge < -0.004 ? -$owed_at_discharge : 0;
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.discharge')
        <small class="tw-text-gray-600">{{ $a->ref_no }}</small>
    </h1>
</section>

<section class="content">
    <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 tw-mb-4">
        <span class="tw-text-lg tw-font-semibold">{{ optional($a->patient)->name }}</span>
        <span class="tw-text-sm tw-text-gray-600 tw-ml-3"><strong>@lang('lang_v1.file_number'):</strong> {{ optional($pd)->file_number ?: '-' }}</span>
        <span class="tw-text-sm tw-text-gray-600 tw-ml-3"><strong>@lang('lang_v1.ward'):</strong> {{ optional($a->ward)->name }} @if($a->bed)· {{ $a->bed->bed_number }}@endif</span>
        <span class="tw-text-sm tw-text-gray-600 tw-ml-3"><strong>@lang('lang_v1.days_admitted'):</strong> {{ $a->days_admitted }}</span>
    </div>

    @include('oxygen.of_patient', ['bid' => $a->business_id, 'contact_id' => $a->contact_id, 'adm' => $a, 'visit' => null, 'only' => 1])
    @include('ward_stock.partials.discharge_loans', ['a' => $a])

    {!! Form::open(['url' => action([\App\Http\Controllers\AdmissionController::class, 'discharge'], [$a->id]), 'method' => 'post', 'id' => 'discharge_form', 'data-record-confirm' => 'default']) !!}

    {{-- PosInnova inpatient billing: the bill as it will stand when the patient leaves --}}
    @component('components.widget', ['class' => 'box-solid', 'title' => __('inpatient.discharge_bill')])
        <div class="ib-dis">
            <div class="ib-dis-row"><span>@lang('inpatient.charges')</span><b>{!! $m($st['gross']) !!}</b></div>
            @if($st['insurer'] > 0)<div class="ib-dis-row"><span>@lang('inpatient.insurer_pays')</span><b>− {!! $m($st['insurer']) !!}</b></div>@endif
            @if(($st['help'] ?? 0) > 0)<div class="ib-dis-row"><span>@lang('social.help_given')</span><b>− {!! $m($st['help']) !!}</b></div>@endif
            @if(($st['sponsor'] ?? 0) > 0)<div class="ib-dis-row"><span>@lang('social.help_sponsor')</span><b>− {!! $m($st['sponsor']) !!}</b></div>@endif
            <div class="ib-dis-row"><span>@lang('inpatient.paid')</span><b>− {!! $m($st['paid']) !!}</b></div>
            <div class="ib-dis-row"><span>@lang('inpatient.due')</span><b>{!! $m($st['due']) !!}</b></div>
            @if($st['credit'] > 0)<div class="ib-dis-row"><span>@lang('inpatient.held')</span><b>{!! $m($st['credit']) !!}</b></div>@endif
            @if($to_add_amount > 0)
                <div class="ib-dis-row"><span>{{ __('inpatient.days_posted', ['n' => count($to_add)]) }} <small class="text-muted">(@lang('inpatient.discharge_bill_help'))</small></span><b>+ {!! $m($to_add_amount) !!}</b></div>
            @endif
            <div class="ib-dis-row ib-dis-total {{ $owed_at_discharge > 0.004 ? 'ib-red' : 'ib-green' }}">
                @if($owed_at_discharge > 0.004)
                    <span>@lang('inpatient.to_pay')</span><b>{!! $m($owed_at_discharge) !!}</b>
                @elseif($owed_at_discharge < -0.004)
                    <span>@lang('inpatient.held_for_patient')</span><b>{!! $m(-$owed_at_discharge) !!}</b>
                @else
                    <span>@lang('inpatient.nothing_owed')</span><b>{!! $m(0) !!}</b>
                @endif
            </div>
            @if($st['older'] > 0.004)
                <p class="ib-meta ib-warn" id="ib_older">{!! __('wardcare.older_debt', ['amount' => $m($st['older'])]) !!}
                    @can('patient.view_bill')<a href="{{ action([\App\Http\Controllers\ClinicAccountController::class, 'show'], [$a->contact_id]) }}">@lang('wardcare.open_account')</a>@endcan</p>
            @endif
            <p class="ib-meta"><a href="{{ action([\App\Http\Controllers\AdmissionController::class, 'printBill'], [$a->id]) }}" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('inpatient.print_bill')</a></p>
        </div>

        @if($owed_at_discharge > 0.004 && $can_money)
            <h4 class="ib-h">@lang('inpatient.discharge_pay')</h4>
            <div class="row">
                <div class="col-sm-4">
                    <div class="form-group">
                        <label for="pay_amount">@lang('inpatient.amount')</label>
                        <input type="text" class="form-control input_number" id="pay_amount" name="pay_amount" inputmode="decimal" value="{{ old('pay_amount') }}" data-confirm-label="@lang('inpatient.discharge_pay')" data-confirm-amount>
                        <button type="button" class="btn btn-link btn-xs" style="padding-left:0" onclick="document.getElementById('pay_amount').value='{{ (float) $owed_at_discharge }}'">@lang('inpatient.pay_all', ['amount' => ''])<span class="display_currency" data-currency_symbol="true">{{ (float) $owed_at_discharge }}</span></button>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        <label for="pay_method">@lang('inpatient.method')</label>
                        <select class="form-control" id="pay_method" name="pay_method" data-confirm-label="@lang('inpatient.method')">
                            @foreach($pay_methods as $k => $v)<option value="{{ $k }}" @if($k === old('pay_method', 'cash')) selected @endif>{{ $v }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        <label for="pay_transaction_no">@lang('inpatient.ref') <small class="text-muted">(MoMo / card / cheque)</small></label>
                        <input type="text" class="form-control" id="pay_transaction_no" name="pay_transaction_no" maxlength="100">
                    </div>
                </div>
            </div>
        @endif

        @if($help_leave && $owed_at_discharge > 0.004)
            <div class="ib-leave" id="ib_help_leave" style="background:#e6f4ea;border-color:#b7dfc3"><i class="fas fa-check-circle" style="color:#15803d" aria-hidden="true"></i>
                {{ __('social.leave_ok', ['by' => optional($help_leave->decidedBy)->user_full_name, 'ref' => $help_leave->ref_no]) }}</div>
        @endif
        @if($owed_at_discharge > 0.004)@include('clinic.social.partials.cant_pay', ['contact_id' => $a->contact_id, 'owes' => ! $help_leave])@endif
        @if($owed_at_discharge > 0.004 && $needs_payment && ! $help_leave)
            {{-- PosInnova: a death ends the stay at once; the bill is settled at the release of the body --}}
            <p class="help-block" id="dis_died_note" style="display:none;color:#9a3412;font-weight:600"><i class="fas fa-info-circle" aria-hidden="true"></i> @lang('morgue.died_note')</p>
            <div class="ib-leave {{ $can_leave ? '' : 'ib-leave-off' }}" id="dis_unpaid_box">
                <label class="ib-check">
                    <input type="checkbox" name="discharge_unpaid" value="1" id="discharge_unpaid" @if(! $can_leave) disabled @endif @if(old('discharge_unpaid')) checked @endif>
                    <span>@lang('inpatient.discharge_unpaid')</span>
                </label>
                <p class="help-block">@lang('inpatient.discharge_unpaid_help')</p>
                <div class="form-group" id="unpaid_reason_box" style="{{ old('discharge_unpaid') ? '' : 'display:none' }}">
                    <label for="unpaid_reason">@lang('inpatient.discharge_unpaid_reason')</label>
                    <input type="text" class="form-control" id="unpaid_reason" name="unpaid_reason" maxlength="250" value="{{ old('unpaid_reason') }}" data-confirm-label="@lang('inpatient.discharge_unpaid_reason')">
                </div>
            </div>
        @endif

        @if($credit_after > 0.004)
            <h4 class="ib-h">{!! __('inpatient.credit_left', ['amount' => $m($credit_after)]) !!}</h4>
            <div class="ib-choice">
                @if($can_money)
                    <label class="ib-check"><input type="radio" name="credit_action" value="refund" checked> <span>@lang('inpatient.refund_now')</span></label>
                    <select class="form-control ib-inline" name="refund_method" aria-label="@lang('inpatient.method')">
                        @foreach($pay_methods as $k => $v)<option value="{{ $k }}" @if($k === 'cash') selected @endif>{{ $v }}</option>@endforeach
                    </select>
                @endif
                <label class="ib-check"><input type="radio" name="credit_action" value="keep" @if(! $can_money) checked @endif> <span>@lang('inpatient.keep_credit')</span></label>
            </div>
        @endif
    @endcomponent

    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.discharge_details')])
        <div class="row">
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('discharge_date', __('lang_v1.discharge_date') . ':*') !!}
                    {!! Form::text('discharge_date', old('discharge_date', \Carbon::now()->format('Y-m-d H:i')), ['class' => 'form-control', 'required', 'data-confirm-label' => __('lang_v1.discharge_date')]) !!}
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-group">
                    <label for="discharge_outcome">@lang('phealth.outcome_label'):*</label>
                    <select name="discharge_outcome" id="discharge_outcome" class="form-control" required data-confirm-label="@lang('phealth.outcome_label')">
                        <option value="">—</option>
                        @foreach (['recovered', 'improved', 'referred', 'against_advice', 'absconded', 'died'] as $o)
                            <option value="{{ $o }}" @selected(old('discharge_outcome') === $o)>@lang('phealth.out_' . $o)</option>
                        @endforeach
                    </select>
                    <p class="help-block" style="margin-bottom:0">@lang('phealth.outcome_help')</p>
                </div>
            </div>
            <div class="col-sm-12">
                <div class="form-group">
                    {!! Form::label('discharge_notes', __('lang_v1.discharge_notes') . ':') !!}
                    {!! Form::textarea('discharge_notes', old('discharge_notes'), ['class' => 'form-control pi-points', 'rows' => 4, 'placeholder' => __('lang_v1.discharge_summary_placeholder')]) !!}
                </div>
            </div>
        </div>
        <p class="help-block">@lang('lang_v1.discharge_frees_bed_note')</p>
    @endcomponent

    <div class="row">
        <div class="col-md-12 text-center" style="margin-bottom:20px;">
            <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none tw-font-bold" id="confirm_discharge">
                <i class="fas fa-sign-out-alt"></i> @lang('lang_v1.confirm_discharge')
            </button>
            <a href="{{ action([\App\Http\Controllers\AdmissionController::class, 'show'], [$a->id]) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
        </div>
    </div>

    {!! Form::close() !!}
</section>
<style>
    .ib-dis { max-width: 560px; }
    .ib-dis-row { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-bottom: 1px solid #f0f0f0; }
    .ib-dis-total { font-size: 18px; border-bottom: 0; padding-top: 10px; }
    .ib-red b { color: #b91c1c; } .ib-green b { color: #15803d; }
    .ib-meta { color: #4b5563; margin: 8px 0; }
    .ib-h { font-size: 15px; font-weight: 700; margin-top: 16px; }
    .ib-leave { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 10px; padding: 10px 12px; margin-top: 12px; }
    .ib-leave-off { opacity: .6; }
    .ib-check { display: flex; align-items: center; gap: 8px; font-weight: 600; min-height: 40px; margin: 0; }
    .ib-check input { width: 20px; height: 20px; margin: 0; }
    .ib-choice { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; }
    .ib-inline { width: auto; display: inline-block; }
</style>
@include('clinic.partials.points_js')
@endsection

@section('javascript')
    <script>
        $(document).on('change', '#discharge_unpaid', function () { $('#unpaid_reason_box').toggle(this.checked); });
        // PosInnova: "died": no payment asked first (the note says why)
        $(document).on('change', '#discharge_outcome', function () { var d = this.value === 'died'; $('#dis_died_note').toggle(d); $('#dis_unpaid_box').toggle(!d); }).find('#discharge_outcome').trigger('change');
    </script>
@endsection
