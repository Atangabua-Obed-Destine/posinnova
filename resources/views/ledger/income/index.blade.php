@extends('layouts.app')
@section('title', __('ledger_income.income'))

{{-- paxhitestbed admin/income/index (admin.account.partials.transactions_index): what period, how much,
     how it came in, then the records. On PosInnova's Bootstrap 3, with the ledger's ap- styles. --}}
@section('content')
@include('ledger.partials.style')
@php
    $money = fn ($v) => \App\Ledger\Ledger::money($v);
    $shades = ['#2a78d6', '#5593e0', '#7faeea', '#aac9f3', '#d4e4f9'];
    $total = max((float) $summary['total'], 0.0001);
    $q = fn (array $extra) => array_filter(array_merge(['title' => $filter['title'] ?: null, 'category' => $filter['categories'] ?: null], $extra), fn ($v) => $v !== null && $v !== []);
@endphp
<style>
    .in-band { display:flex; flex-wrap:wrap; justify-content:space-between; gap:16px; align-items:flex-end; }
    .in-label { font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#64748b; }
    .in-band h4 { margin:2px 0 0; font-size:1.15rem; font-weight:700; color:#0f172a; }
    .in-figure { text-align:right; }
    .in-figure .v { font-size:1.9rem; font-weight:800; color:#1856a4; font-variant-numeric:tabular-nums; line-height:1.1; }
    .in-sub { font-size:.8rem; color:#64748b; }
    .in-split { margin-top:14px; }
    .in-split-bar { display:flex; height:10px; border-radius:6px; overflow:hidden; background:#eef2f7; }
    .in-split-key { display:flex; flex-wrap:wrap; gap:6px 16px; margin-top:8px; font-size:.82rem; color:#334155; }
    .in-split-key .dot { display:inline-block; width:9px; height:9px; border-radius:50%; margin-right:5px; vertical-align:middle; }
    .in-split-key i { color:#94a3b8; font-style:normal; margin-left:4px; }
    .in-tabs { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
    .in-tab { display:inline-flex; align-items:center; min-height:34px; padding:0 12px; border-radius:999px; border:1px solid #cbd5e1; background:#fff; color:#334155; font-size:.85rem; font-weight:600; text-decoration:none !important; }
    .in-tab.is-on { background:#1856a4; border-color:#1856a4; color:#fff; }
    .in-tools { margin-left:auto; display:flex; gap:6px; flex-wrap:wrap; }
    .in-tag { display:inline-block; padding:2px 9px; border-radius:10px; background:#eff6ff; color:#1856a4; font-size:.78rem; font-weight:600; }
    .in-what { font-weight:600; color:#0f172a; }
    .in-rows { margin:0; }
    .in-rows .r { display:flex; justify-content:space-between; gap:12px; padding:7px 0; border-bottom:1px solid #eef2f7; }
    .in-rows dt { color:#64748b; font-weight:500; }
    .in-rows dd { margin:0; font-weight:600; color:#0f172a; text-align:right; }
    .in-record-head .v { font-size:1.6rem; font-weight:800; color:#1856a4; font-variant-numeric:tabular-nums; }
</style>

<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('ledger_income.income_list')</h1>
</section>
<section class="content">
    {{-- What period, what it comes to, and how it came in --}}
    <div class="ap-card" id="income_band">
        <div class="in-band">
            <div>
                <div class="in-label">@lang('ledger_income.showing')</div>
                <h4>{{ $filter['label'] }}</h4>
                @if($filter['start'] && $filter['end'])
                    <div class="in-sub">{{ \Carbon\Carbon::parse($filter['start'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($filter['end'])->format('d/m/Y') }}</div>
                @endif
            </div>
            <div class="in-figure">
                <div class="in-label">@lang('ledger_income.income')</div>
                <div class="v" id="income_total">{{ $money($summary['total']) }}</div>
                <div class="in-sub">{{ number_format($summary['count']) }} @lang('ledger_income.records')</div>
            </div>
        </div>
        @if(count($summary['methods']))
            <div class="in-split">
                <div class="in-split-bar">
                    @foreach(array_values($summary['methods']) as $i => $m)
                        <span style="width: {{ round($m['total'] / $total * 100, 2) }}%; background: {{ $shades[$i % count($shades)] }};" title="{{ $m['label'] }}"></span>
                    @endforeach
                </div>
                <div class="in-split-key">
                    @foreach(array_values($summary['methods']) as $i => $m)
                        <span><span class="dot" style="background: {{ $shades[$i % count($shades)] }};"></span>{{ $m['label'] }} <b class="ap-num">{{ $money($m['total']) }}</b><i>{{ $m['count'] }}</i></span>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- Quick ranges carry the same start_date/end_date the filter posts, so a bookmark keeps working --}}
    <div class="in-tabs" style="margin-bottom:12px;">
        @foreach($filter['ranges'] as $range)
            <a href="{{ route('ledger.income.index', $q(['start_date' => $range['start'], 'end_date' => $range['end'], 'all' => $range['start'] === null ? 1 : null])) }}"
               class="in-tab {{ $range['active'] ? 'is-on' : '' }}">{{ $range['label'] }}</a>
        @endforeach
        <div class="in-tools">
            <a href="{{ route('ledger.income.report', $q(['start_date' => $filter['start'], 'end_date' => $filter['end'], 'all' => $filter['start'] === null && $filter['end'] === null ? 1 : null])) }}"
               class="btn btn-default btn-sm" id="income_report" title="@lang('ledger_income.report_help')"><i class="fa fa-file-pdf"></i> @lang('ledger_income.report')</a>
            @can('income-create')
                <a href="{{ route('ledger.income.create') }}" class="btn btn-primary btn-sm" id="income_add"><i class="fa fa-plus"></i> @lang('ledger_income.add_new')</a>
            @endcan
        </div>
    </div>

    <div class="box box-solid">
        <div class="box-body">
            <form method="get" action="{{ route('ledger.income.index') }}" class="ap-filters" id="income_filters">
                <div class="form-group">
                    <label for="f_title">@lang('ledger_income.title')</label>
                    <input type="text" class="form-control input-sm" name="title" id="f_title" value="{{ $filter['title'] }}" placeholder="@lang('ledger_income.search')">
                </div>
                <div class="form-group" style="min-width:220px;">
                    <label for="f_category">@lang('ledger_income.category') <span class="ap-muted">(@lang('ledger_income.select_multiple'))</span></label>
                    <select class="form-control input-sm select2" name="category[]" id="f_category" multiple data-placeholder="@lang('ledger_income.all')" style="width:100%;">
                        @foreach($categories as $c)
                            <option value="{{ $c->id }}" @selected(in_array($c->id, $filter['categories']))>{{ $c->title }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="f_start">@lang('ledger_income.from_date')</label>
                    <input type="date" class="form-control input-sm" name="start_date" id="f_start" value="{{ $filter['start'] }}">
                </div>
                <div class="form-group">
                    <label for="f_end">@lang('ledger_income.to_date')</label>
                    <input type="date" class="form-control input-sm" name="end_date" id="f_end" value="{{ $filter['end'] }}">
                </div>
                <div class="form-group"><button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-search"></i> @lang('ledger_income.filter')</button></div>
            </form>
        </div>
    </div>

    <div class="box box-solid">
        <div class="box-body">
            @if($rows->isEmpty())
                <div class="text-center ap-muted" style="padding:28px 0;" id="income_empty">
                    <i class="fa fa-folder-open fa-2x"></i>
                    <p style="margin:8px 0 2px; font-weight:600; color:#334155;">@lang('ledger_income.no_records')</p>
                    <small>@lang('ledger_income.no_records_hint')</small>
                </div>
            @else
            <div class="table-responsive">
                <table class="table table-bordered table-hover ap-table" id="income_table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>@lang('ledger_income.date')</th>
                            <th>@lang('ledger_income.title')</th>
                            <th>@lang('ledger_income.category')</th>
                            <th>@lang('ledger_income.payment_method')</th>
                            <th>@lang('ledger_income.invoice_id')</th>
                            <th class="ap-num">@lang('ledger_income.amount')</th>
                            <th>@lang('ledger_income.in_ledger')</th>
                            <th class="ap-num">@lang('ledger_income.action')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $key => $row)
                            @php $post = $postings->get($row->id); @endphp
                            <tr data-income="{{ $row->id }}">
                                <td class="ap-muted">{{ $key + 1 }}</td>
                                <td data-order="{{ $row->date->format('Y-m-d') }}">{{ $row->date->format('d/m/Y') }}</td>
                                <td><span class="in-what">{{ $row->title }}</span>@if($row->attach) <i class="fa fa-paperclip ap-muted" title="@lang('ledger_income.attach')"></i>@endif</td>
                                <td><span class="in-tag">{{ $row->category->title ?? '—' }}</span></td>
                                <td class="ap-muted">{{ $methods[$row->payment_method] ?? __('ledger_income.not_recorded') }}</td>
                                <td class="ap-muted">{{ $row->invoice_id }}</td>
                                <td class="ap-num">{{ $money($row->amount) }}</td>
                                <td>
                                    @if($post && $post->status === 'posted')
                                        <a href="{{ route('ledger.journal-entries.show', $post->journal_entry_id) }}" class="ap-chip posted">@lang('ledger_income.posted')</a>
                                    @elseif($post && $post->status === 'failed')
                                        <span class="ap-chip failed" title="{{ $post->error }}">@lang('ledger_income.not_posted')</span>
                                    @else
                                        <span class="ap-chip draft">@lang('ledger_income.waiting')</span>
                                    @endif
                                </td>
                                <td class="ap-num" style="white-space:nowrap;">
                                    <button type="button" class="btn btn-default btn-xs" data-toggle="modal" data-target="#showIncome-{{ $row->id }}" title="@lang('ledger_income.view')"><i class="fa fa-eye"></i></button>
                                    @can('income-edit')
                                        <a href="{{ route('ledger.income.edit', $row->id) }}" class="btn btn-default btn-xs" title="@lang('ledger_income.edit')"><i class="fa fa-edit"></i></a>
                                    @endcan
                                    @can('income-delete')
                                        <form action="{{ route('ledger.income.destroy', $row->id) }}" method="POST" style="display:inline-block;"
                                              data-review="{{ __('ledger_income.confirm_delete') }}" data-review-label="{{ __('ledger_income.delete') }}" data-review-class="btn-danger">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-default btn-xs" title="@lang('ledger_income.delete')"><i class="fa fa-trash"></i></button>
                                        </form>
                                    @endcan
                                    @include('ledger.income.show', ['row' => $row])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="ap-total-row">
                            <td colspan="6" class="text-right">@lang('ledger_income.total')</td>
                            <td class="ap-num">{{ $money($rows->sum('amount')) }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @endif
        </div>
    </div>
</section>
@include('ledger.partials.review_modal')
@endsection

@section('javascript')
@include('ledger.partials.review_script')
<script>
    $(function () { if ($.fn.select2) { $('#f_category').select2({ placeholder: $('#f_category').data('placeholder') }); } });
</script>
@endsection
