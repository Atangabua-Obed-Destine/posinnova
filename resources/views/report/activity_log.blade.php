@extends('layouts.app')
@section('title', __('lang_v1.activity_log'))

@section('css')
{{-- PosInnova: the audit trail (App\Utils\AuditReader) --}}
<style>
    .al-sub { color: #667085; margin: 2px 0 0; font-size: 14px; }
    .al-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .al-card { background: #fff; border: 1px solid #e4e7ec; border-radius: 10px; padding: 10px 13px; text-align: left; width: 100%; min-height: 84px; cursor: pointer; }
    .al-card:hover { border-color: #98a2b3; }
    .al-card:focus-visible { outline: 2px solid #1570ef; outline-offset: 1px; }
    .al-card.on { border-color: #1570ef; box-shadow: inset 0 0 0 1px #1570ef; }
    .al-card b { display: block; font-size: 22px; line-height: 1.2; color: #101828; font-variant-numeric: tabular-nums; }
    .al-card span { display: block; font-size: 13px; color: #344054; }
    .al-card small { display: block; font-size: 11.5px; color: #667085; line-height: 1.3; margin-top: 2px; }
    .al-card.red b { color: #b42318; }
    #activity_log_table td { vertical-align: top; }
    #activity_log_table td.al-what { min-width: 320px; max-width: 620px; overflow-wrap: anywhere; }
    #activity_log_table td.al-who { min-width: 110px; }
    #activity_log_table td.al-about { min-width: 150px; }
    .al-l3 td:first-child { box-shadow: inset 3px 0 0 #d92d20; }
    .al-title { font-weight: 600; color: #101828; }
    .al-list { margin: 3px 0 0; padding: 0; list-style: none; font-size: 13px; }
    .al-list li { padding: 1px 0; }
    .al-list .al-label { color: #475467; }
    .al-was { color: #667085; text-decoration: line-through; }
    .al-op { font-weight: 600; } .al-op-removed { color: #b42318; } .al-op-added { color: #067647; }
    .al-chip { display: inline-block; font-size: 11.5px; line-height: 1.4; border-radius: 10px; padding: 1px 8px; margin: 3px 4px 0 0; background: #f2f4f7; color: #344054; }
    .al-chip.red { background: #fee4e2; color: #912018; }
    .al-muted { color: #667085; font-size: 12.5px; }
    .al-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .al-people td, .al-people th { white-space: nowrap; }
    .al-people td:first-child { white-space: normal; }
    .al-detail h4 { font-size: 14px; font-weight: 600; margin: 16px 0 6px; color: #101828; }
    .al-detail .table { margin-bottom: 4px; }
    .al-detail .table td { overflow-wrap: anywhere; }
    .al-kv { display: grid; grid-template-columns: minmax(110px, 160px) 1fr; gap: 3px 12px; font-size: 13.5px; }
    .al-kv dt { font-weight: normal; color: #667085; } .al-kv dd { margin: 0; overflow-wrap: anywhere; }
    .al-history li { padding: 6px 0; border-bottom: 1px solid #f2f4f7; font-size: 13px; }
    .al-history li.on { background: #f5faff; padding-left: 8px; border-left: 3px solid #1570ef; }
    .al-filterbar .form-group { margin-bottom: 8px; }
    @media (max-width: 767px) {
        .al-cards { grid-template-columns: 1fr 1fr; gap: 8px; }
        .al-card { padding: 9px 10px; min-height: 76px; }
        /* one action per block: when and who, what happened, the document, the amount */
        #activity_log_table, #activity_log_table tbody { display: block; width: 100% !important; }
        #activity_log_table thead { display: none; }
        #activity_log_table tbody tr { display: flex; flex-wrap: wrap; gap: 2px 12px; align-items: baseline; border-bottom: 1px solid #e4e7ec; padding: 10px 4px 10px 10px; }
        #activity_log_table tbody tr.al-l3 { box-shadow: inset 3px 0 0 #d92d20; }
        #activity_log_table tbody td { display: block; width: auto !important; min-width: 0 !important; max-width: none; border: 0 !important; padding: 0 !important; box-shadow: none !important; }
        #activity_log_table tbody td:empty { display: none; }
        #activity_log_table tbody td.al-what, #activity_log_table tbody td.al-about { flex: 0 0 100%; }
        #activity_log_table tbody td.al-num { font-weight: 600; }
        #activity_log_table tbody td:last-child { margin-left: auto; }
        #activity_log_table .al-open { min-height: 36px; padding: 6px 14px; }
        .al-kv { grid-template-columns: 105px 1fr; }
        .al-detail .table-responsive > .table > thead > tr > th, .al-detail .table-responsive > .table > tbody > tr > td { white-space: normal; padding: 6px 5px; font-size: 12.5px; }
    }
</style>
@endsection

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('lang_v1.activity_log') }}</h1>
    <p class="al-sub">{{ __('audit.sub') }}</p>
</section>

<section class="content">
    @component('components.filters', ['title' => __('report.filters')])
        <div class="al-filterbar">
            <div class="col-md-3 col-sm-6">
                <div class="form-group">
                    {!! Form::label('al_date_filter', __('report.date_range') . ':') !!}
                    {!! Form::text('al_date_filter', null, ['placeholder' => __('lang_v1.select_a_date_range'), 'class' => 'form-control', 'readonly']) !!}
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="form-group">
                    {!! Form::label('al_focus', __('audit.show') . ':') !!}
                    <select id="al_focus" class="form-control">
                        <option value="important">{{ __('audit.show_important') }}</option>
                        @foreach (\App\Utils\AuditReader::FOCUS as $f)
                            <option value="{{ $f }}">{{ __('audit.c_' . $f) }}</option>
                        @endforeach
                        <option value="all">{{ __('audit.show_all') }}</option>
                    </select>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="form-group">
                    {!! Form::label('al_users_filter', __('audit.person') . ':') !!}
                    {!! Form::select('al_users_filter', $users, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'id' => 'al_users_filter', 'placeholder' => __('lang_v1.all')]) !!}
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="form-group">
                    {!! Form::label('subject_type', __('audit.record') . ':') !!}
                    {!! Form::select('subject_type', $transaction_types, null, ['class' => 'form-control select2', 'style' => 'width:100%', 'id' => 'subject_type', 'placeholder' => __('lang_v1.all')]) !!}
                </div>
            </div>
        </div>
    @endcomponent

    <div id="al_summary" aria-live="polite"></div>

    @component('components.widget', ['class' => 'box-primary'])
        <div class="tw-mb-2" style="text-align:right;">
            <button type="button" class="btn btn-success btn-sm" id="al_excel" title="{{ __('audit.excel_hint') }}"><i class="fas fa-file-excel"></i> {{ __('audit.excel') }}</button>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered" id="activity_log_table" style="width:100%"
                data-export-title="{{ __('lang_v1.activity_log') }}" data-export-filter-container="#collapseFilter">
                <thead>
                    <tr>
                        <th>{{ __('audit.h_when') }}</th>
                        <th>{{ __('audit.h_who') }}</th>
                        <th>{{ __('audit.h_what') }}</th>
                        <th>{{ __('audit.h_about') }}</th>
                        <th>{{ __('audit.h_amount') }}</th>
                        <th>{{ __('messages.action') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
    @endcomponent
</section>

<div class="modal fade" id="al_modal" tabindex="-1" role="dialog" aria-label="{{ __('audit.details') }}"></div>
@endsection

@section('javascript')
<script type="text/javascript">
$(document).ready(function () {
    var base = '{{ url('reports/activity-log') }}';
    var $date = $('#al_date_filter');

    function filters() {
        var f = { user_id: $('#al_users_filter').val() || '', subject_type: $('#subject_type').val() || '', focus: $('#al_focus').val() || 'important' };
        if ($date.val()) {
            f.start_date = $date.data('daterangepicker').startDate.format('YYYY-MM-DD');
            f.end_date = $date.data('daterangepicker').endDate.format('YYYY-MM-DD');
        }
        return f;
    }

    var settings = $.extend({}, dateRangeSettings, { startDate: moment().subtract(29, 'days'), endDate: moment() });
    function showDates(s, e) { $date.val(s.format(moment_date_format) + ' ~ ' + e.format(moment_date_format)); }
    $date.daterangepicker(settings, function (s, e) { showDates(s, e); reload(true); });
    showDates($date.data('daterangepicker').startDate, $date.data('daterangepicker').endDate);
    $date.on('cancel.daterangepicker', function () { $date.val(''); reload(true); });

    activity_log_table = $('#activity_log_table').DataTable({
        processing: true,
        serverSide: true,
        fixedHeader: false,
        aaSorting: [[0, 'desc']],
        searchDelay: 400,
        ajax: { url: base, data: function (d) { $.extend(d, filters()); } },
        language: $.extend({}, (typeof LANG !== 'undefined' && LANG.dt) || {}, { searchPlaceholder: @json(__('audit.search_ph')), emptyTable: @json(__('audit.empty')), zeroRecords: @json(__('audit.empty')) }),
        columns: [
            { data: 'created_at', name: 'created_at' },
            { data: 'created_by', orderable: false, className: 'al-who' },
            { data: 'what', orderable: false, className: 'al-what' },
            { data: 'about', orderable: false, className: 'al-about' },
            { data: 'amount', orderable: false, className: 'al-num' },
            { data: 'action', orderable: false, searchable: false }
        ],
        createdRow: function (row, data) { $(row).addClass('al-l' + data.level).attr('data-line', data.id); }
    });

    var summary_call = null;
    function loadSummary() {
        if (summary_call) { summary_call.abort(); }
        summary_call = $.get(base + '/summary', filters(), function (html) {
            $('#al_summary').html(html);
            mark();
        });
    }
    function mark() {
        var f = $('#al_focus').val();
        $('#al_summary .al-card').each(function () { var on = $(this).data('focus') === f; $(this).toggleClass('on', on).attr('aria-pressed', on ? 'true' : 'false'); });
    }
    // the figures at the top do not depend on "Show": they are its choices
    function reload(figures) { activity_log_table.ajax.reload(); figures ? loadSummary() : mark(); }

    $(document).on('change', '#al_users_filter, #subject_type', function () { reload(true); });
    $(document).on('change', '#al_focus', function () { reload(false); });
    $(document).on('click', '#al_summary .al-card', function () {
        var f = $(this).data('focus');
        $('#al_focus').val($('#al_focus').val() === f ? 'important' : f);
        reload(false);
    });
    $(document).on('click', '#al_summary .al-person', function () { $('#al_users_filter').val(String($(this).data('user'))).trigger('change'); });

    $(document).on('click', '.al-open', function () {
        var $m = $('#al_modal');
        $.get(base + '/' + $(this).data('id'), function (html) { $m.html(html); if (!$m.hasClass('in')) { $m.modal('show'); } $m.scrollTop(0); });
    });
    // the document itself opens in the usual window, once this one is closed
    $(document).on('click', '#al_modal .al-doc', function () {
        var href = $(this).data('url');
        $('#al_modal').one('hidden.bs.modal', function () {
            $.get(href, function (html) { $('.view_modal').html(html).modal('show'); });
        }).modal('hide');
    });
    $(document).on('click', '#activity_log_table .al-doc', function () {
        $.get($(this).data('url'), function (html) { $('.view_modal').html(html).modal('show'); });
    });

    $('#al_excel').on('click', function () {
        window.location.href = base + '/export?' + $.param($.extend(filters(), { q: activity_log_table.search() }));
    });

    loadSummary();
});
</script>
@endsection
