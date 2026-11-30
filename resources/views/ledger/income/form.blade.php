@extends('layouts.app')
@section('title', __('ledger_income.income'))

{{-- paxhitestbed admin/income/create + edit (admin.account.partials.transaction_form): the same fields,
     grouped into the three questions being answered — what it is, how it was received, what proves it.
     Saving opens the review dialog (what it will post), then records and posts. --}}
@section('content')
@include('ledger.partials.style')
@php
    $isEdit = (bool) $income;
    $val = fn ($field, $default = null) => old($field, $income ? $income->{$field} : $default);
    $dateVal = old('date', $income ? $income->date->format('Y-m-d') : date('Y-m-d'));
@endphp
<style>
    .in-sec { padding:14px 0; border-top:1px solid #eef2f7; }
    .in-sec:first-of-type { border-top:0; }
    .in-sec-head { font-size:.78rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:#1856a4; margin-bottom:10px; }
    .in-label { font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#64748b; }
    .in-form label span.req { color:#b91c1c; }
</style>
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('ledger_income.income')</h1>
</section>
<section class="content in-form">
    <div class="row">
        <div class="col-lg-10">
            <div class="box box-solid">
                <div class="box-body">
                    <div class="in-label">@lang('ledger_income.income')</div>
                    <h4 style="margin:2px 0 0; font-weight:700;">{{ $isEdit ? __('ledger_income.form_head_edit') : __('ledger_income.form_head_create') }}</h4>
                    @if($isEdit)
                        <div class="ap-muted">@lang('ledger_income.recorded') {{ $income->created_at->format('d/m/Y') }}@if($income->recordedBy) · {{ $income->recordedBy->user_full_name }}@endif</div>
                    @endif

                    @if($categories->isEmpty())
                        <div class="ap-note is-warn" style="margin-top:12px;" id="income_no_category">
                            @lang('ledger_income.no_category_yet')
                            @can('income-category-create') <a href="{{ route('ledger.income-category.index') }}">@lang('ledger_income.income_category')</a>@endcan
                        </div>
                    @endif

                    <form method="POST" enctype="multipart/form-data" id="income_form"
                          action="{{ $isEdit ? route('ledger.income.update', $income->id) : route('ledger.income.store') }}"
                          data-review="{{ $isEdit ? __('ledger_income.confirm_update') : __('ledger_income.confirm_create') }}"
                          data-review-label="{{ __('ledger_income.save') }}" style="margin-top:8px;">
                        @csrf
                        @if($isEdit) @method('PUT') @endif

                        <div class="in-sec">
                            <div class="in-sec-head">@lang('ledger_income.section_what')</div>
                            <div class="row">
                                <div class="form-group col-md-4">
                                    <label for="category_id">@lang('ledger_income.category') <span class="req">*</span></label>
                                    <select class="form-control" name="category_id" id="category_id" required>
                                        <option value="">@lang('ledger_income.select')</option>
                                        @foreach($categories as $c)
                                            <option value="{{ $c->id }}" @selected((string) $val('category_id') === (string) $c->id)>{{ $c->title }}</option>
                                        @endforeach
                                    </select>
                                    @error('category_id')<span class="help-block text-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group col-md-4">
                                    <label for="title">@lang('ledger_income.title') <span class="req">*</span></label>
                                    <input type="text" class="form-control" name="title" id="title" value="{{ $val('title') }}" maxlength="191" required>
                                    @error('title')<span class="help-block text-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group col-md-2">
                                    <label for="amount">@lang('ledger_income.amount') <span class="req">*</span></label>
                                    <input type="number" step="0.01" min="0.01" class="form-control" name="amount" id="amount" value="{{ $val('amount') !== null ? rtrim(rtrim(number_format((float) $val('amount'), 2, '.', ''), '0'), '.') : '' }}" inputmode="decimal" required>
                                    @error('amount')<span class="help-block text-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group col-md-2">
                                    <label for="date">@lang('ledger_income.date') <span class="req">*</span></label>
                                    <input type="date" class="form-control" name="date" id="date" value="{{ $dateVal }}" max="{{ date('Y-m-d') }}" required>
                                    @error('date')<span class="help-block text-danger">{{ $message }}</span>@enderror
                                </div>
                            </div>
                        </div>

                        <div class="in-sec">
                            <div class="in-sec-head">@lang('ledger_income.section_how')</div>
                            <div class="row">
                                <div class="form-group col-md-4">
                                    <label for="payment_method">@lang('ledger_income.payment_method') <span class="req">*</span></label>
                                    <select class="form-control" name="payment_method" id="payment_method" required>
                                        @foreach($methods as $k => $label)
                                            <option value="{{ $k }}" @selected($val('payment_method', 'cash') === $k)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group col-md-4">
                                    <label for="account_id">@lang('ledger_income.payment_account')</label>
                                    <select class="form-control" name="account_id" id="account_id">
                                        <option value="">@lang('ledger_income.select_account_optional')</option>
                                        @foreach($accounts as $a)
                                            <option value="{{ $a->id }}" @selected((string) $val('account_id') === (string) $a->id)>{{ $a->name }}@if(! $a->chart_of_account_id) — @lang('ledger_income.not_linked')@endif</option>
                                        @endforeach
                                    </select>
                                    <span class="help-block">@lang('ledger_income.payment_account_help')</span>
                                    @error('account_id')<span class="help-block text-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group col-md-4">
                                    <label for="location_id">@lang('ledger_income.location')</label>
                                    <select class="form-control" name="location_id" id="location_id">
                                        <option value="">@lang('ledger_income.select_optional')</option>
                                        @foreach($locations as $l)
                                            <option value="{{ $l->id }}" @selected((string) $val('location_id') === (string) $l->id)>{{ $l->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="clearfix"></div>
                                <div class="form-group col-md-4">
                                    <label for="invoice_id">@lang('ledger_income.invoice_id')</label>
                                    <input type="text" class="form-control" name="invoice_id" id="invoice_id" value="{{ $val('invoice_id') }}" maxlength="100">
                                </div>
                                <div class="form-group col-md-4">
                                    <label for="reference">@lang('ledger_income.reference')</label>
                                    <input type="text" class="form-control" name="reference" id="reference" value="{{ $val('reference') }}" maxlength="191">
                                </div>
                            </div>
                        </div>

                        <div class="in-sec">
                            <div class="in-sec-head">@lang('ledger_income.section_evidence')</div>
                            <div class="row">
                                <div class="form-group col-md-4">
                                    <label for="attach">@lang('ledger_income.attach')</label>
                                    <input type="file" class="form-control" name="attach" id="attach" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx,.csv">
                                    @if($isEdit)
                                        @if($income->attach)
                                            <div class="ap-muted" style="margin-top:4px;"><i class="fa fa-paperclip"></i> @lang('ledger_income.attached_file'): <a href="{{ asset('uploads/ledger_income/'.$income->attach) }}" target="_blank">{{ $income->attach }}</a><br>@lang('ledger_income.replace_file')</div>
                                        @else
                                            <div class="ap-muted" style="margin-top:4px;"><i class="fa fa-paperclip"></i> @lang('ledger_income.no_attachment')</div>
                                        @endif
                                    @endif
                                    @error('attach')<span class="help-block text-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group col-md-8">
                                    <label for="note">@lang('ledger_income.note')</label>
                                    <textarea class="form-control" name="note" id="note" rows="3" maxlength="2000">{{ $val('note') }}</textarea>
                                </div>
                            </div>
                        </div>

                        <div class="in-sec" style="display:flex; gap:8px;">
                            <button type="submit" class="btn btn-primary" id="income_save"><i class="fa fa-check"></i> @lang('ledger_income.save')</button>
                            <a href="{{ route('ledger.income.index') }}" class="btn btn-default"><i class="fa fa-arrow-left"></i> @lang('ledger_income.back')</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>
@include('ledger.partials.review_modal')
@endsection

@section('javascript')
@include('ledger.partials.review_script')
@endsection
