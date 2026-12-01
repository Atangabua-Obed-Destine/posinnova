@extends('layouts.app')
@section('title', __('lang_v1.morgue_record'))

@php
    $r = $record;
@endphp

@section('content')
<section class="content">

    <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5 tw-mb-4">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-4">
            <div>
                <p class="tw-text-xl tw-font-semibold tw-text-gray-900 tw-mb-1">
                    <i class="fas fa-snowflake tw-text-sky-400"></i> {{ $r->deceased_name }}
                    <small class="tw-text-gray-500">· {{ $r->ref_no }}</small>
                </p>
                <p class="tw-text-sm tw-text-gray-500 tw-mb-0">
                    <span class="label {{ $r->status == 'in_storage' ? 'label-warning' : 'label-success' }}">{{ __('lang_v1.morgue_status_' . $r->status) }}</span>
                    @if($r->legal_hold)<span class="label label-danger">@lang('lang_v1.legal_hold')</span>@endif ·
                    {{ __('lang_v1.source_' . $r->source) }} · {{ $r->days_stored }} @lang('lang_v1.days')
                </p>
            </div>
            <a href="{{ action([\App\Http\Controllers\MorgueController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                <i class="fa fa-arrow-left"></i> @lang('messages.back')
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-md-5">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.deceased_details')])
                <table class="table table-bordered">
                    <tr><th width="45%">@lang('lang_v1.deceased_name')</th><td>{{ $r->deceased_name }}</td></tr>
                    <tr><th>@lang('lang_v1.age')</th><td>{{ $r->deceased_age ?? '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.sex')</th><td>{{ $r->deceased_sex ?: '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.date_of_death')</th><td>{{ @format_datetime($r->date_of_death) }}</td></tr>
                    <tr><th>@lang('lang_v1.cause_of_death')</th><td>{{ $r->cause_of_death ?: '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.certified_by')</th><td>{{ optional($r->certifiedBy)->user_full_name ?? '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.slot')</th><td>{{ optional($r->slot)->slot_number ?: '-' }}</td></tr>
                    <tr><th>@lang('lang_v1.received_at')</th><td>{{ @format_datetime($r->received_at) }}</td></tr>
                    <tr><th>@lang('lang_v1.family_contact')</th><td>{{ $r->family_contact_name ?: '-' }} {{ $r->family_contact_phone ? '(' . $r->family_contact_phone . ')' : '' }}</td></tr>
                </table>
            @endcomponent

            @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.storage_fees')])
                <table class="table table-bordered">
                    <tr><th width="55%">@lang('lang_v1.daily_storage_fee')</th><td><span class="display_currency" data-currency_symbol="true">{{ $r->daily_storage_fee }}</span></td></tr>
                    <tr><th>@lang('lang_v1.days')</th><td>{{ $r->days_stored }}</td></tr>
                    <tr><th>@lang('lang_v1.preparation_fee')</th><td><span class="display_currency" data-currency_symbol="true">{{ $r->preparation_fee }}</span></td></tr>
                    <tr><th>@lang('lang_v1.estimated_total')</th><td><strong><span class="display_currency" data-currency_symbol="true">{{ $r->computed_fee }}</span></strong></td></tr>
                    @if($r->status == 'released')
                        <tr><th>@lang('lang_v1.total_charged')</th><td><span class="display_currency" data-currency_symbol="true">{{ $r->total_fee_charged }}</span></td></tr>
                        <tr><th>@lang('lang_v1.released_to')</th><td>{{ $r->released_to }}</td></tr>
                        <tr><th>@lang('lang_v1.released_at')</th><td>{{ @format_datetime($r->released_at) }}</td></tr>
                        {{-- PosInnova: the fees are an invoice --}}
                        @if($r->transaction_id && ($mtx = \App\Transaction::find($r->transaction_id)))
                            <tr><th>@lang('inpatient.invoice')</th><td>{{ $mtx->invoice_no }} · @if(\App\Utils\MorgueBill::due($r) > 0.004)<span class="label label-warning">@lang('inpatient.due'): @format_currency(\App\Utils\MorgueBill::due($r))</span>@else<span class="label label-success">@lang('inpatient.paid')</span>@endif</td></tr>
                        @endif
                        @if((float) $r->release_balance > 0)
                            <tr><th></th><td class="text-warning">{{ __('inpatient.released_with_balance', ['amount' => '']) }}@format_currency($r->release_balance) · {{ $r->release_balance_reason }}</td></tr>
                        @endif
                    @endif
                </table>
            @endcomponent
        </div>
        <div class="col-md-7">
            @if($r->status == 'in_storage' && auth()->user()->can('morgue.release'))
                @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.release_body')])
                    @if($r->legal_hold)
                        <div class="alert alert-danger"><i class="fas fa-gavel"></i> @lang('lang_v1.legal_hold_blocks_release')</div>
                    @else
                        {!! Form::open(['url' => action([\App\Http\Controllers\MorgueController::class, 'release'], [$r->id]), 'method' => 'post', 'data-record-confirm' => 'default']) !!}
                        <div class="row">
                            <div class="col-sm-6"><div class="form-group">{!! Form::label('released_to', __('lang_v1.released_to') . ':*') !!}{!! Form::text('released_to', null, ['class' => 'form-control', 'required', 'placeholder' => __('lang_v1.released_to_placeholder')]) !!}</div></div>
                            <div class="col-sm-6"><div class="form-group">{!! Form::label('released_at', __('lang_v1.released_at') . ':') !!}{!! Form::text('released_at', \Carbon::now()->format('Y-m-d H:i'), ['class' => 'form-control']) !!}</div></div>
                            <div class="col-sm-12"><div class="form-group">{!! Form::label('release_authorized_by', __('lang_v1.release_authorized_by') . ':') !!}{!! Form::text('release_authorized_by', null, ['class' => 'form-control']) !!}</div></div>
                        </div>
                        @php
                            $mfee = \App\Utils\MorgueBill::fee($r);
                            $mpm = app(\App\Utils\Util::class)->payment_types(null, false, $r->business_id);
                            unset($mpm['advance']);
                        @endphp
                        <p><strong>@format_currency($mfee['total'])</strong> <small class="text-muted">({{ $mfee['days'] }} × @format_currency($r->daily_storage_fee) + @format_currency($r->preparation_fee))</small></p>
                        @if($mfee['total'] > 0 && auth()->user()->can('sell.payments'))
                            <div class="row">
                                <div class="col-sm-4"><div class="form-group">
                                    <label for="m_pay_amount">@lang('inpatient.release_pay')</label>
                                    <input type="text" class="form-control input_number" id="m_pay_amount" name="pay_amount" inputmode="decimal" value="{{ old('pay_amount') }}" data-confirm-amount data-confirm-label="@lang('inpatient.release_pay')">
                                    <button type="button" class="btn btn-link btn-xs" style="padding-left:0" onclick="document.getElementById('m_pay_amount').value='{{ (float) $mfee['total'] }}'">@lang('inpatient.pay_all', ['amount' => '']) @format_currency($mfee['total'])</button>
                                </div></div>
                                <div class="col-sm-4"><div class="form-group">
                                    <label for="m_pay_method">@lang('inpatient.method')</label>
                                    <select class="form-control" id="m_pay_method" name="pay_method" data-confirm-label="@lang('inpatient.method')">
                                        @foreach($mpm as $k => $v)<option value="{{ $k }}" @if($k === 'cash') selected @endif>{{ $v }}</option>@endforeach
                                    </select>
                                </div></div>
                                <div class="col-sm-4"><div class="form-group">
                                    <label for="m_pay_txn">@lang('inpatient.ref')</label>
                                    <input type="text" class="form-control" id="m_pay_txn" name="pay_transaction_no" maxlength="100">
                                </div></div>
                            </div>
                        @endif
                        @if($mfee['total'] > 0 && \App\Utils\ClinicSettings::get($r->business_id, 'morgue_release_needs_payment'))
                            <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:10px 12px;margin:8px 0 12px">
                                <label style="display:flex;gap:8px;align-items:center;margin:0;min-height:36px">
                                    <input type="checkbox" name="release_unpaid" value="1" id="release_unpaid" @if(! auth()->user()->can('morgue.release_unpaid')) disabled @endif @if(old('release_unpaid')) checked @endif>
                                    @lang('inpatient.release_unpaid')
                                </label>
                                <div class="form-group" style="margin:8px 0 0">
                                    <label for="m_unpaid_reason">@lang('inpatient.discharge_unpaid_reason')</label>
                                    <input type="text" class="form-control" id="m_unpaid_reason" name="unpaid_reason" maxlength="250" value="{{ old('unpaid_reason') }}">
                                </div>
                            </div>
                        @endif
                        <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none tw-font-bold">@lang('lang_v1.confirm_release')</button>
                        {!! Form::close() !!}
                    @endif
                @endcomponent
            @endif

            @if(auth()->user()->can('morgue.record_visit') && $r->status == 'in_storage')
                @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.record_family_visit')])
                    {!! Form::open(['url' => action([\App\Http\Controllers\MorgueController::class, 'recordVisit'], [$r->id]), 'method' => 'post', 'class' => 'form-inline']) !!}
                        {!! Form::text('visitor_name', null, ['class' => 'form-control', 'placeholder' => __('lang_v1.visitor_name'), 'required']) !!}
                        {!! Form::text('visitor_phone', null, ['class' => 'form-control', 'placeholder' => __('lang_v1.phone')]) !!}
                        {!! Form::text('relationship', null, ['class' => 'form-control', 'placeholder' => __('lang_v1.relationship')]) !!}
                        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white">@lang('messages.add')</button>
                    {!! Form::close() !!}
                @endcomponent
            @endif

            @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.family_visits')])
                <table class="table table-bordered table-striped">
                    <thead><tr><th>@lang('lang_v1.visitor_name')</th><th>@lang('lang_v1.phone')</th><th>@lang('lang_v1.relationship')</th><th>@lang('lang_v1.date')</th></tr></thead>
                    <tbody>
                        @forelse($r->familyVisits->sortByDesc('visited_at') as $v)
                            <tr>
                                <td>{{ $v->visitor_name }}</td>
                                <td>{{ $v->visitor_phone ?: '-' }}</td>
                                <td>{{ $v->relationship ?: '-' }}</td>
                                <td>{{ @format_datetime($v->visited_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">@lang('lang_v1.no_records_found')</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endcomponent
        </div>
    </div>

    {{-- PosInnova hospital: certificates and letters (App\Utils\ClinicDocuments) --}}
    @if(auth()->user()->can('clinic_document.issue') || auth()->user()->can('patient.view'))
        @include('clinic.documents.partials.list', ['doc_source' => 'morgue', 'doc_ids' => ['morgue_record_id' => $r->id]])
    @endif
</section>
@endsection
