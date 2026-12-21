@extends('layouts.app')
@section('title', __('lang_v1.stock_transfers'))

@section('content')

<!-- Content Header (Page header) -->
<section class="content-header no-print">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.stock_transfers')
    </h1>
</section>

<!-- Main content -->
<section class="content no-print">
    @component('components.widget', ['class' => 'box-primary', 'title' => __('lang_v1.all_stock_transfers')])
        @slot('tool')
            <div class="box-tools">
                @if(auth()->user()->can('stock_transfer.create') && \App\Utils\BranchTransfers::branchCount((int) session('user.business_id')) > 1)
                    <a class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-warning tw-rounded-full pull-right" style="margin-left:8px" id="bt_ask_btn"
                        href="{{ url('stock-transfers/create?ask=1') }}"><i class="fa fa-hand-paper"></i> @lang('branchx.ask_btn')</a>
                @endif
                @if(auth()->user()->can('stock_transfer.create'))
                    <a class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-font-bold tw-text-white tw-border-none tw-rounded-full pull-right"
                        href="{{action([\App\Http\Controllers\StockTransferController::class, 'create'])}}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                            class="icon icon-tabler icons-tabler-outline icon-tabler-plus">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M12 5l0 14" />
                            <path d="M5 12l14 0" />
                        </svg> @lang('messages.add')
                    </a>
                @endif
            </div>
        @endslot
        <div class="table-responsive">
            <table class="table table-bordered table-striped ajax_view" id="stock_transfer_table">
                <thead>
                    <tr>
                        <th>@lang('messages.date')</th>
                        <th>@lang('purchase.ref_no')</th>
                        <th>@lang('lang_v1.location_from')</th>
                        <th>@lang('lang_v1.location_to')</th>
                        <th>@lang('sale.status')</th>
                        <th>@lang('lang_v1.shipping_charges')</th>
                        <th>@lang('stock_adjustment.total_amount')</th>
                        <th>@lang('purchase.additional_notes')</th>
                        <th class="tw-w-full">@lang('messages.action')</th>
                    </tr>
                </thead>
            </table>
        </div>
    @endcomponent
</section>

@include('stock_transfer.partials.update_status_modal')

{{-- PosInnova (BranchTransfers): the receiving branch confirms what arrived --}}
<div class="modal fade" id="bt_receive_modal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document"><div class="modal-content">
        <form id="bt_receive_form">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">@lang('branchx.receive_title') <span id="bt_receive_ref"></span></h4></div>
            <div class="modal-body">
                <p>@lang('branchx.receive_lead')</p>
                <div id="bt_receive_items" class="well well-sm" style="max-height:220px;overflow:auto"></div>
                <label for="bt_receive_note">@lang('branchx.receive_note')</label>
                <textarea id="bt_receive_note" name="note" class="form-control" rows="2" maxlength="500" placeholder="@lang('branchx.receive_note_ph')"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
                <button type="submit" class="tw-dw-btn tw-dw-btn-success tw-text-white" id="bt_receive_go"><i class="fa fa-check"></i> @lang('branchx.receive_go')</button>
            </div>
        </form>
    </div></div>
</div>

<section id="receipt_section" class="print_section"></section>

<!-- /.content -->
@stop
@section('javascript')
	<script src="{{ asset('js/stock_transfer.js?v=' . $asset_v) }}"></script>
	<script>
	(function () {
	    var href = null;
	    function openReceive(btn) {
	        href = btn.data('href');
	        $('#bt_receive_ref').text(btn.data('ref') || '');
	        $('#bt_receive_note').val('');
	        $('#bt_receive_items').html('<i class="fa fa-spinner fa-spin"></i>');
	        $('#bt_receive_modal').modal('show');
	        $.get('/stock-transfers/' + btn.data('id'), function (h) {
	            var t = $('<div>').html(h).find('table').first();
	            $('#bt_receive_items').html(t.length ? t : '');
	        });
	    }
	    $(document).on('click', '.bt-receive', function (e) { e.preventDefault(); openReceive($(this)); });
	    $('#bt_receive_form').on('submit', function (e) {
	        e.preventDefault();
	        var b = $('#bt_receive_go').prop('disabled', true);
	        $.ajax({ method: 'post', url: href, dataType: 'json', data: { status: 'completed', note: $('#bt_receive_note').val(), _token: $('meta[name=csrf-token]').attr('content') } })
	            .done(function (r) {
	                if (r.success) { $('#bt_receive_modal').modal('hide'); toastr.success(r.msg); stock_transfer_table.ajax.reload(); }
	                else { toastr.error(r.msg); }
	            })
	            .always(function () { b.prop('disabled', false); });
	    });
	    // from the bubble: ?receive=<id> opens that transfer's confirmation once the list is drawn
	    var want = new URLSearchParams(location.search).get('receive');
	    if (want) {
	        $('#stock_transfer_table').one('draw.dt', function () {
	            var btn = $('.bt-receive[data-id="' + want + '"]');
	            if (btn.length) { openReceive(btn); }
	        });
	    }
	})();
	</script>
@endsection

@cannot('view_purchase_price')
    <style>
        .show_price_with_permission {
            display: none !important;
        }
    </style>
@endcannot