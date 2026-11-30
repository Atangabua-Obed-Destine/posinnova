@extends('layouts.app')
@section('title', __('ledger_income.income_category'))

{{-- paxhitestbed admin/income-category/index (admin.account.partials.category_index): the add form beside
     the list, an edit dialog per row. PosInnova adds the income account each category posts to. --}}
@section('content')
@include('ledger.partials.style')
<style>
    .in-sec-head { font-size:.78rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:#1856a4; margin-bottom:10px; }
    .in-state { display:inline-flex; align-items:center; gap:6px; font-size:.85rem; }
    .in-dot { width:9px; height:9px; border-radius:50%; display:inline-block; }
    .in-dot.is-on { background:#16a34a; } .in-dot.is-off { background:#94a3b8; }
</style>
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('ledger_income.income_category')</h1>
</section>
<section class="content">
    <div class="row">
        @can('income-category-create')
        <div class="col-lg-4">
            <form method="POST" action="{{ route('ledger.income-category.store') }}" id="income_category_form">
                @csrf
                <div class="box box-solid">
                    <div class="box-body">
                        <div class="in-sec-head">@lang('ledger_income.cat_new')</div>
                        <div class="form-group">
                            <label for="new_title">@lang('ledger_income.title') <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="title" id="new_title" value="{{ old('title') }}" maxlength="191" required>
                            @error('title')<span class="help-block text-danger">{{ $message }}</span>@enderror
                        </div>
                        <div class="form-group">
                            <label for="new_account">@lang('ledger_income.income_account')</label>
                            <select class="form-control" name="account_id" id="new_account">
                                <option value="">@lang('ledger_income.default_account', ['account' => $defaultAccount ? $defaultAccount->account_code.' '.\App\Ledger\Services\Preview::accountName($defaultAccount) : '—'])</option>
                                @foreach($accounts as $id => $label)
                                    <option value="{{ $id }}" @selected((string) old('account_id') === (string) $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <span class="help-block">@lang('ledger_income.income_account_help')</span>
                            @error('account_id')<span class="help-block text-danger">{{ $message }}</span>@enderror
                        </div>
                        <div class="form-group">
                            <label for="new_description">@lang('ledger_income.description')</label>
                            <textarea class="form-control" name="description" id="new_description" rows="2" maxlength="1000">{{ old('description') }}</textarea>
                        </div>
                        <button type="submit" class="btn btn-primary" id="income_category_save"><i class="fa fa-plus"></i> @lang('ledger_income.save')</button>
                    </div>
                </div>
            </form>
        </div>
        @endcan

        <div class="col-lg-{{ auth()->user()->can('income-category-create') ? '8' : '12' }}">
            <div class="box box-solid">
                <div class="box-header with-border">
                    <h3 class="box-title">@lang('ledger_income.cat_list') <small class="ap-muted">{{ number_format($rows->count()) }} @lang('ledger_income.cat_count')</small></h3>
                </div>
                <div class="box-body">
                    @if($rows->isEmpty())
                        <div class="text-center ap-muted" style="padding:24px 0;">
                            <i class="fa fa-tags fa-2x"></i>
                            <p style="margin:8px 0 2px; font-weight:600; color:#334155;">@lang('ledger_income.cat_none')</p>
                            <small>@lang('ledger_income.cat_none_hint')</small>
                        </div>
                    @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover ap-table" id="income_category_table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>@lang('ledger_income.title')</th>
                                    <th>@lang('ledger_income.income_account')</th>
                                    <th>@lang('ledger_income.status')</th>
                                    <th class="ap-num">@lang('ledger_income.records')</th>
                                    <th class="ap-num">@lang('ledger_income.action')</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $key => $row)
                                    @php $own = $row->ownAccountId(); @endphp
                                    <tr data-category="{{ $row->id }}">
                                        <td class="ap-muted">{{ $key + 1 }}</td>
                                        <td style="font-weight:600;">{{ $row->title }}</td>
                                        <td>{{ $own ? ($accounts[$own] ?? '#'.$own) : __('ledger_income.uses_default') }}</td>
                                        <td><span class="in-state"><span class="in-dot {{ $row->status ? 'is-on' : 'is-off' }}"></span>{{ $row->status ? __('ledger_income.active') : __('ledger_income.inactive') }}</span></td>
                                        <td class="ap-num">{{ $row->incomes_count }}</td>
                                        <td class="ap-num" style="white-space:nowrap;">
                                            @can('income-category-edit')
                                                <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#editCat-{{ $row->id }}" title="@lang('ledger_income.edit')"><i class="fa fa-edit"></i></button>
                                            @endcan
                                            @can('income-category-delete')
                                                @if(! $row->incomes_count)
                                                <form method="POST" action="{{ route('ledger.income-category.destroy', $row->id) }}" style="display:inline-block;" onsubmit="return confirm(@json(__('ledger_income.cat_confirm_delete')));">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-default btn-xs" title="@lang('ledger_income.delete')"><i class="fa fa-trash"></i></button>
                                                </form>
                                                @endif
                                            @endcan
                                            @can('income-category-edit')
                                            <div class="modal fade text-left" id="editCat-{{ $row->id }}" tabindex="-1" role="dialog" style="white-space:normal;">
                                                <div class="modal-dialog" role="document">
                                                    <form method="POST" action="{{ route('ledger.income-category.update', $row->id) }}" class="modal-content">
                                                        @csrf @method('PUT')
                                                        <div class="modal-header">
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="@lang('ledger.close')"><span aria-hidden="true">&times;</span></button>
                                                            <h4 class="modal-title">@lang('ledger_income.edit') — {{ $row->title }}</h4>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="form-group">
                                                                <label>@lang('ledger_income.title') <span class="text-danger">*</span></label>
                                                                <input type="text" class="form-control" name="title" value="{{ $row->title }}" maxlength="191" required>
                                                            </div>
                                                            <div class="form-group">
                                                                <label>@lang('ledger_income.income_account')</label>
                                                                <select class="form-control" name="account_id">
                                                                    <option value="">@lang('ledger_income.default_account', ['account' => $defaultAccount ? $defaultAccount->account_code.' '.\App\Ledger\Services\Preview::accountName($defaultAccount) : '—'])</option>
                                                                    @foreach($accounts as $id => $label)
                                                                        <option value="{{ $id }}" @selected($own === (int) $id)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                                <span class="help-block">@lang('ledger_income.income_account_change_help')</span>
                                                            </div>
                                                            <div class="form-group">
                                                                <label>@lang('ledger_income.description')</label>
                                                                <textarea class="form-control" name="description" rows="2" maxlength="1000">{{ $row->description }}</textarea>
                                                            </div>
                                                            <div class="checkbox"><label><input type="checkbox" name="status" value="1" {{ $row->status ? 'checked' : '' }}> @lang('ledger_income.active')</label></div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-default" data-dismiss="modal">@lang('ledger.close')</button>
                                                            <button type="submit" class="btn btn-primary">@lang('ledger_income.save')</button>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
