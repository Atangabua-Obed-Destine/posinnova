@extends('layouts.app')
@section('title', !empty($shift_mode) ? __('lang_v1.sales_by_shift') : __('lang_v1.all_sales'))

@section('content')

    <!-- Content Header (Page header) -->
    <section class="content-header no-print">
        <h1  class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ !empty($shift_mode) ? __('lang_v1.sales_by_shift') : __('sale.sells') }} <span id="sell_list_selected_range" class="tw-text-gray-600 tw-font-normal tw-text-base">@if(!empty($shift_mode)){{ @format_date($shift_range_start) }} ~ {{ @format_date($shift_range_end) }}@else{{ @format_date(\Carbon\Carbon::now()->subDays(29)) }} ~ {{ @format_date(\Carbon\Carbon::now()) }}@endif</span>
        </h1>
    </section>

    <!-- Main content -->
    <section class="content no-print">
        @component('components.filters', ['title' => __('report.filters')])
            @include('sell.partials.sell_list_filters')
            @if ($payment_types)
                <div class="col-md-3">
                    <div class="form-group">
                        {!! Form::label('payment_method', __('lang_v1.payment_method') . ':') !!}
                        {!! Form::select('payment_method', $payment_types, null, [
                            'class' => 'form-control select2',
                            'style' => 'width:100%',
                            'placeholder' => __('lang_v1.all'),
                        ]) !!}
                    </div>
                </div>
            @endif

            @if (!empty($sources))
                <div class="col-md-3">
                    <div class="form-group">
                        {!! Form::label('sell_list_filter_source', __('lang_v1.sources') . ':') !!}

                        {!! Form::select('sell_list_filter_source', $sources, null, [
                            'class' => 'form-control select2',
                            'style' => 'width:100%',
                            'placeholder' => __('lang_v1.all'),
                        ]) !!}
                    </div>
                </div>
            @endif

            @if (!empty($shift_mode) && !empty(session('business.enable_shift')))
                {{-- PosInnova hospital shifts: shift filter (defaults to current shift) --}}
                <div class="col-md-3">
                    <div class="form-group">
                        {!! Form::label('sell_list_filter_shift', __('lang_v1.shift') . ':') !!}
                        {!! Form::select('sell_list_filter_shift', $shifts, $current_shift ?? null, [
                            'class' => 'form-control select2',
                            'id' => 'sell_list_filter_shift',
                            'style' => 'width:100%',
                            'placeholder' => __('report.all'),
                        ]) !!}
                    </div>
                </div>
            @endif
        @endcomponent
        @component('components.widget', ['class' => 'box-primary', 'title' => __('lang_v1.all_sales')])
            @can('direct_sell.access')
                @slot('tool')
                    <div class="box-tools">
                        <a class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full pull-right"
                            href="{{ action([\App\Http\Controllers\SellController::class, 'create']) }}">
                            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                class="icon icon-tabler icons-tabler-outline icon-tabler-plus">
                                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                <path d="M12 5l0 14" />
                                <path d="M5 12l14 0" />
                            </svg> @lang('messages.add')
                        </a>
                    </div>
                @endslot
            @endcan
            @if (auth()->user()->can('direct_sell.view') ||
                    auth()->user()->can('view_own_sell_only') ||
                    auth()->user()->can('view_commission_agent_sell'))
                @php
                    $custom_labels = json_decode(session('business.custom_labels'), true);
                @endphp
                <table class="table table-bordered table-striped ajax_view" id="sell_table">
                    <thead>
                        <tr>
                            <th>@lang('messages.action')</th>
                            <th>@lang('messages.date')</th>
                            <th>@lang('sale.invoice_no')</th>
                            <th>@lang('sale.customer_name')</th>
                            <th>@lang('lang_v1.contact_no')</th>
                            <th>@lang('sale.location')</th>
                            <th>@lang('sale.payment_status')</th>
                            <th>@lang('lang_v1.payment_method')</th>
                            <th>@lang('sale.total_amount')</th>
                            <th>Cost of Goods Sold</th>
                            <th>@lang('lang_v1.profit')</th>
                            <th>@lang('sale.total_paid')</th>
                            <th>@lang('lang_v1.sell_due')</th>
                            <th>@lang('lang_v1.sell_return_due')</th>
                            <th>@lang('lang_v1.shipping_status')</th>
                            <th>@lang('lang_v1.total_items')</th>
                            <th>@lang('sale.qty_sold') @show_tooltip(__('sale.qty_sold_help'))</th>
                            <th>@lang('lang_v1.types_of_service')</th>
                            <th>{{ $custom_labels['types_of_service']['custom_field_1'] ?? __('lang_v1.service_custom_field_1') }}
                            </th>
                            <th>{{ $custom_labels['sell']['custom_field_1'] ?? '' }}</th>
                            <th>{{ $custom_labels['sell']['custom_field_2'] ?? '' }}</th>
                            <th>{{ $custom_labels['sell']['custom_field_3'] ?? '' }}</th>
                            <th>{{ $custom_labels['sell']['custom_field_4'] ?? '' }}</th>
                            <th>@lang('lang_v1.added_by')</th>
                            <th>@lang('sale.sell_note')</th>
                            <th>@lang('sale.staff_note')</th>
                            <th>@lang('sale.shipping_details')</th>
                            <th>@lang('restaurant.table')</th>
                            <th>@lang('restaurant.service_staff')</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot>
                        <tr class="bg-gray font-17 footer-total text-center">
                            <td colspan="6"><strong>@lang('sale.total'):</strong></td>
                            <td class="footer_payment_status_count"></td>
                            <td class="payment_method_count"></td>
                            <td class="footer_sale_total"></td>
                            <td class="footer_total_cogs"></td>
                            <td class="footer_total_profit"></td>
                            <td class="footer_total_paid"></td>
                            <td class="footer_total_remaining"></td>
                            <td class="footer_total_sell_return_due"></td>
                            <td colspan="2"></td>
                            <td><span class="footer_total_qty"></span><div class="text-muted" style="font-size:11px;font-weight:normal;">@lang('sale.qty_sold_all_pages')</div></td>
                            <td class="service_type_count"></td>
                            <td colspan="11"></td>
                        </tr>
                    </tfoot>
                </table>
            @endif
        @endcomponent
    </section>
    <!-- /.content -->
    <div class="modal fade payment_modal" tabindex="-1" role="dialog" aria-labelledby="gridSystemModalLabel">
    </div>

    <div class="modal fade edit_payment_modal" tabindex="-1" role="dialog" aria-labelledby="gridSystemModalLabel">
    </div>

    <!-- This will be printed -->
    <section class="invoice print_section" id="receipt_section">
        </section> 

@stop

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            //Date range as a button
            @if(!empty($shift_mode))
            // Span the whole current shift (covers a night shift wrapping past
            // midnight, and any extension running into the next day).
            var startLast30 = moment('{{ $shift_range_start }}', 'YYYY-MM-DD');
            var endLast = moment('{{ $shift_range_end }}', 'YYYY-MM-DD');
            @else
            var startLast30 = moment().subtract(29, 'days');
            var endLast = moment();
            @endif

            // Function to update heading with date range
            function updateDateRangeHeading(start, end) {
                if (start && end) {
                    var formattedStart = start.format(moment_date_format);
                    var formattedEnd = end.format(moment_date_format);
                    $('#sell_list_selected_range').text(formattedStart + ' ~ ' + formattedEnd);
                } else {
                    @if(!empty($shift_mode))
                    // Shift mode default span (current shift, incl. midnight wrap).
                    $('#sell_list_selected_range').text(startLast30.format(moment_date_format) + ' ~ ' + endLast.format(moment_date_format));
                    @else
                    // Reset to default (last 30 days)
                    var defaultStart = moment().subtract(29, 'days').format(moment_date_format);
                    var defaultEnd = moment().format(moment_date_format);
                    $('#sell_list_selected_range').text(defaultStart + ' ~ ' + defaultEnd);
                    @endif
                }
            }
            
            $('#sell_list_filter_date_range').daterangepicker(
                $.extend(true, {}, dateRangeSettings, { startDate: startLast30, endDate: endLast }),
                function(start, end) {
                    updateDateRangeHeading(start, end);
                    sell_table.ajax.reload();
                }
            );
            @if(!empty($shift_mode))
            // Default the range to today so the initial load is the current shift's day.
            $('#sell_list_filter_date_range').val(startLast30.format(moment_date_format) + ' ~ ' + endLast.format(moment_date_format));
            updateDateRangeHeading(startLast30, endLast);
            @endif
            $('#sell_list_filter_date_range').on('cancel.daterangepicker', function(ev, picker) {
                $('#sell_list_filter_date_range').val('');
                updateDateRangeHeading(null, null);
                sell_table.ajax.reload();
            });

            sell_table = $('#sell_table').DataTable({
                processing: true,
                serverSide: true,
                fixedHeader:false,
                aaSorting: [
                    [1, 'desc']
                ],
                "ajax": {
                    "url": "/sells",
                    "data": function(d) {
                        if ($('#sell_list_filter_date_range').val()) {
                            var start = $('#sell_list_filter_date_range').data('daterangepicker')
                                .startDate.format('YYYY-MM-DD');
                            var end = $('#sell_list_filter_date_range').data('daterangepicker').endDate
                                .format('YYYY-MM-DD');
                            d.start_date = start;
                            d.end_date = end;
                        }
                        @if(empty($shift_mode))
                        d.is_direct_sale = 1;
                        @endif
                        @if(!empty($shift_mode))
                        if ($('#sell_list_filter_shift').length) {
                            d.shift = $('#sell_list_filter_shift').val();
                        }
                        @endif

                        d.location_id = $('#sell_list_filter_location_id').val();
                        d.customer_id = $('#sell_list_filter_customer_id').val();
                        d.payment_status = $('#sell_list_filter_payment_status').val();
                        d.origin = $('#sell_list_filter_origin').val() || '';
                        d.created_by = $('#created_by').val();
                        d.sales_cmsn_agnt = $('#sales_cmsn_agnt').val();
                        d.service_staffs = $('#service_staffs').val();
                        // PosInnova live list: the latest sale known, so a new one is counted at once
                        d.live_v = window.PI_LIVE_V || '';

                        if ($('#shipping_status').length) {
                            d.shipping_status = $('#shipping_status').val();
                        }

                        if ($('#sell_list_filter_source').length) {
                            d.source = $('#sell_list_filter_source').val();
                        }

                        if ($('#only_subscriptions').is(':checked')) {
                            d.only_subscriptions = 1;
                        }

                        if ($('#payment_method').length) {
                            d.payment_method = $('#payment_method').val();
                        }

                        d = __datatable_ajax_callback(d);
                    }
                },
                scrollY: "75vh",
                scrollX: true,
                scrollCollapse: true,
                columns: [{
                        data: 'action',
                        name: 'action',
                        orderable: false,
                        "searchable": false
                    },
                    {
                        data: 'transaction_date',
                        name: 'transaction_date'
                    },
                    {
                        data: 'invoice_no',
                        name: 'invoice_no'
                    },
                    {
                        data: 'conatct_name',
                        name: 'conatct_name'
                    },
                    {
                        data: 'mobile',
                        name: 'contacts.mobile'
                    },
                    {
                        data: 'business_location',
                        name: 'bl.name'
                    },
                    {
                        data: 'payment_status',
                        name: 'payment_status'
                    },
                    {
                        data: 'payment_methods',
                        orderable: false,
                        "searchable": false
                    },
                    {
                        data: 'final_total',
                        name: 'final_total'
                    },
                    {
                        data: 'total_cogs',
                        name: 'total_cogs',
                        "searchable": false
                    },
                    {
                        data: 'invoice_profit',
                        name: 'invoice_profit',
                        "searchable": false
                    },
                    {
                        data: 'total_paid',
                        name: 'total_paid',
                        "searchable": false
                    },
                    {
                        data: 'total_remaining',
                        name: 'total_remaining'
                    },
                    {
                        data: 'return_due',
                        orderable: false,
                        "searchable": false
                    },
                    {
                        data: 'shipping_status',
                        name: 'shipping_status'
                    },
                    {
                        data: 'total_items',
                        name: 'total_items',
                        "searchable": false
                    },
                    {
                        data: 'total_qty',
                        name: 'total_qty',
                        "searchable": false
                    },
                    {
                        data: 'types_of_service_name',
                        name: 'tos.name',
                        @if (empty($is_types_service_enabled))
                            visible: false
                        @endif
                    },
                    {
                        data: 'service_custom_field_1',
                        name: 'service_custom_field_1',
                        @if (empty($is_types_service_enabled))
                            visible: false
                        @endif
                    },
                    {
                        data: 'custom_field_1',
                        name: 'transactions.custom_field_1',
                        @if (empty($custom_labels['sell']['custom_field_1']))
                            visible: false
                        @endif
                    },
                    {
                        data: 'custom_field_2',
                        name: 'transactions.custom_field_2',
                        @if (empty($custom_labels['sell']['custom_field_2']))
                            visible: false
                        @endif
                    },
                    {
                        data: 'custom_field_3',
                        name: 'transactions.custom_field_3',
                        @if (empty($custom_labels['sell']['custom_field_3']))
                            visible: false
                        @endif
                    },
                    {
                        data: 'custom_field_4',
                        name: 'transactions.custom_field_4',
                        @if (empty($custom_labels['sell']['custom_field_4']))
                            visible: false
                        @endif
                    },
                    {
                        data: 'added_by',
                        name: 'u.first_name'
                    },
                    {
                        data: 'additional_notes',
                        name: 'additional_notes'
                    },
                    {
                        data: 'staff_note',
                        name: 'staff_note'
                    },
                    {
                        data: 'shipping_details',
                        name: 'shipping_details'
                    },
                    {
                        data: 'table_name',
                        name: 'tables.name',
                        @if (empty($is_tables_enabled))
                            visible: false
                        @endif
                    },
                    {
                        data: 'waiter',
                        name: 'ss.first_name',
                        @if (empty($is_service_staff_enabled))
                            visible: false
                        @endif
                    },
                ],
                "fnDrawCallback": function(oSettings) {
                    __currency_convert_recursively($('#sell_table'));
                },
                "footerCallback": function(row, data, start, end, display) {
                    var footer_sale_total = 0;
                    var footer_total_cogs = 0;
                    var footer_total_profit = 0;
                    var footer_total_paid = 0;
                    var footer_total_remaining = 0;
                    var footer_total_sell_return_due = 0;
                    for (var r in data) {
                        footer_sale_total += $(data[r].final_total).data('orig-value') ? parseFloat($(
                            data[r].final_total).data('orig-value')) : 0;
                        footer_total_cogs += $(data[r].total_cogs).data('orig-value') ? parseFloat($(
                            data[r].total_cogs).data('orig-value')) : 0;
                        footer_total_profit += $(data[r].invoice_profit).data('orig-value') ? parseFloat($(
                            data[r].invoice_profit).data('orig-value')) : 0;
                        footer_total_paid += $(data[r].total_paid).data('orig-value') ? parseFloat($(
                            data[r].total_paid).data('orig-value')) : 0;
                        footer_total_remaining += $(data[r].total_remaining).data('orig-value') ?
                            parseFloat($(data[r].total_remaining).data('orig-value')) : 0;
                        footer_total_sell_return_due += $(data[r].return_due).find('.sell_return_due')
                            .data('orig-value') ? parseFloat($(data[r].return_due).find(
                                '.sell_return_due').data('orig-value')) : 0;
                    }

                    $('.footer_total_sell_return_due').html(__currency_trans_from_en(
                        footer_total_sell_return_due));
                    $('.footer_total_remaining').html(__currency_trans_from_en(footer_total_remaining));
                    $('.footer_total_paid').html(__currency_trans_from_en(footer_total_paid));
                    $('.footer_total_cogs').html(__currency_trans_from_en(footer_total_cogs));
                    $('.footer_total_profit').html(__currency_trans_from_en(footer_total_profit));
                    $('.footer_sale_total').html(__currency_trans_from_en(footer_sale_total));

                    // PosInnova: units sold over every sale the filters select (the server adds them up, all pages)
                    var json = this.api().ajax.json();
                    if (json && json.footer_total_qty !== undefined) {
                        var q = parseFloat(json.footer_total_qty) || 0;
                        $('.footer_total_qty').html(__currency_trans_from_en(q, false, false, Math.round(q) == q ? 0 : __quantity_precision));
                    }

                    $('.footer_payment_status_count').html(__count_status(data, 'payment_status'));
                    $('.service_type_count').html(__count_status(data, 'types_of_service_name'));
                    $('.payment_method_count').html(__count_status(data, 'payment_methods'));
                },
                createdRow: function(row, data, dataIndex) {
                    $(row).find('td:eq(6)').attr('class', 'clickable_td');
                }
            });

            $(document).on('change',
                '#sell_list_filter_location_id, #sell_list_filter_customer_id, #sell_list_filter_payment_status, #created_by, #sales_cmsn_agnt, #service_staffs, #shipping_status, #sell_list_filter_source, #payment_method, #sell_list_filter_shift, #sell_list_filter_origin',
                function() {
                    sell_table.ajax.reload();
                });

            $('#only_subscriptions').on('ifChanged', function(event) {
                sell_table.ajax.reload();
            });
        });
    </script>
    <script src="{{ asset('js/payment.js?v=' . $asset_v) }}"></script>
    {{-- PosInnova: the list updates by itself when a sale is made (public/js/live_sales.js) --}}
    <style>
        .ls-mark { display: inline-flex; align-items: center; gap: 6px; margin-left: 10px; padding: 3px 4px 3px 10px; border-radius: 999px; background: #ecfdf3; color: #067647;
            font-size: 12.5px; font-weight: 600; vertical-align: middle; letter-spacing: 0; white-space: nowrap; }
        .ls-mark[data-state="off"] { background: #fffaeb; color: #b54708; }
        .ls-dot { width: 8px; height: 8px; border-radius: 50%; background: #12b76a; box-shadow: 0 0 0 0 rgba(18,183,106,.6); animation: ls-pulse 2s infinite; }
        .ls-mark[data-state="off"] .ls-dot { background: #f79009; animation: none; }
        .ls-count { background: #d92d20; color: #fff; border-radius: 999px; padding: 1px 8px; font-size: 11.5px; cursor: pointer; }
        .ls-bell { border: 0; background: transparent; color: inherit; width: 26px; height: 26px; border-radius: 50%; padding: 0; line-height: 26px; }
        .ls-bell:hover { background: rgba(0,0,0,.06); }
        @keyframes ls-pulse { 0% { box-shadow: 0 0 0 0 rgba(18,183,106,.55); } 70% { box-shadow: 0 0 0 7px rgba(18,183,106,0); } 100% { box-shadow: 0 0 0 0 rgba(18,183,106,0); } }
        .ls-stack { position: fixed; right: 18px; bottom: 70px; z-index: 1060; display: flex; flex-direction: column; gap: 10px; width: 340px; max-width: calc(100vw - 24px); }
        .ls-card { position: relative; display: flex; gap: 12px; padding: 12px 34px 12px 12px; border-radius: 12px; background: #fff; border: 1px solid #d1fadf;
            box-shadow: 0 12px 28px rgba(16,24,40,.18); cursor: pointer; animation: ls-in .25s ease-out; border-left: 4px solid #12b76a; }
        .ls-card:hover { background: #f6fef9; }
        .ls-card.ls-out { opacity: 0; transform: translateX(20px); transition: all .25s; }
        .ls-card-ico { flex: none; width: 36px; height: 36px; border-radius: 10px; background: #ecfdf3; color: #067647; display: flex; align-items: center; justify-content: center; }
        .ls-card-title { font-size: 12px; font-weight: 700; color: #067647; text-transform: uppercase; letter-spacing: .03em; }
        .ls-card-main { font-size: 15px; color: #101828; margin-top: 1px; }
        .ls-card-main strong { font-size: 17px; }
        .ls-card-meta { font-size: 12.5px; color: #475467; margin-top: 2px; }
        .ls-card-x { position: absolute; top: 6px; right: 6px; border: 0; background: transparent; font-size: 18px; line-height: 1; color: #98a2b3; width: 26px; height: 26px; border-radius: 6px; }
        .ls-card-x:hover { background: #f2f4f7; color: #101828; }
        @keyframes ls-in { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
        #sell_table tbody tr.ls-new > td { animation: ls-row 9s ease-out; }
        @keyframes ls-row { 0%, 40% { background-color: #d1fadf; } 100% { background-color: transparent; } }
        @media (max-width: 600px) { .ls-stack { right: 12px; left: 12px; width: auto; bottom: 60px; } .ls-mark { margin: 6px 0 0; } }
        @media print { .ls-mark, .ls-stack { display: none !important; } }
    </style>
    <script>
        window.LIVE_SALES = {!! json_encode([
            'url' => action([\App\Http\Controllers\SellController::class, 'liveCheck']),
            'view_url' => action([\App\Http\Controllers\SellController::class, 'show'], ['__ID__']),
            'text' => [
                'live' => __('lang_v1.ls_live'), 'live_title' => __('lang_v1.ls_live_title'), 'paused' => __('lang_v1.ls_paused'),
                'paused_short' => __('lang_v1.ls_paused_short'), 'stopped' => __('lang_v1.ls_stopped'), 'new_sale' => __('lang_v1.ls_new_sale'),
                'pos' => __('lang_v1.ls_pos'), 'by' => __('lang_v1.ls_by'), 'and_more' => __('lang_v1.ls_and_more'),
                'one_new' => __('lang_v1.ls_one_new'), 'n_new' => __('lang_v1.ls_n_new'), 'sound_on' => __('lang_v1.ls_sound_on'), 'sound_off' => __('lang_v1.ls_sound_off'),
            ],
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};
    </script>
    <script src="{{ asset('js/live_sales.js?v=' . $asset_v . '.' . @filemtime(public_path('js/live_sales.js'))) }}"></script>
@endsection
