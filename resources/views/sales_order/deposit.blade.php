{{-- PosInnova: the deposit window of a sales order (App\Utils\OrderDeposits) --}}
@php $m = fn ($v) => (new \App\Utils\Util())->num_f($v, true); @endphp
<div class="modal-dialog" role="document" id="od_window" data-url="{{ action([\App\Http\Controllers\OrderDepositController::class, 'show'], [$order->id]) }}">
<style>
    #od_window .od-figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; margin-bottom: 14px; }
    #od_window .od-fig { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px 10px; color: #475569; font-size: 12.5px; }
    #od_window .od-fig b { display: block; font-size: 16px; color: #0f172a; white-space: nowrap; }
    #od_window .od-fig.held { background: #ecfdf5; border-color: #a7f3d0; } #od_window .od-fig.left { background: #fff7ed; border-color: #fed7aa; }
    #od_window .od-row { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px solid #eef2f7; font-size: 13.5px; }
    #od_window .od-row small { color: #64748b; display: block; } #od_window .od-row b { white-space: nowrap; }
    #od_window .od-box { border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px; margin-top: 14px; }
    #od_window .od-box h5 { margin: 0 0 4px; font-weight: 700; font-size: 15px; }
    #od_window .od-lead { color: #475569; margin: 0 0 10px; font-size: 13px; }
    #od_window input.form-control, #od_window select.form-control { height: 42px; font-size: 16px; }
    #od_window .od-err { color: #b91c1c; font-weight: 600; margin-top: 8px; display: none; }
    #od_window .btn { min-height: 42px; }
</style>
<div class="modal-content">
    <div class="modal-header">
        <button type="button" class="close no-print" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button>
        <h4 class="modal-title">@lang('shopkit.dep_title') · {{ $order->invoice_no }}<br><small>{{ optional($order->contact)->name }} {{ optional($order->contact)->mobile }}</small></h4>
    </div>
    <div class="modal-body">
        <div class="od-figs">
            <div class="od-fig">@lang('shopkit.dep_order_total')<b>{{ $m($order->final_total) }}</b></div>
            <div class="od-fig">@lang('shopkit.dep_received')<b id="od_received">{{ $m($sum['received']) }}</b></div>
            @if ($sum['used'] > 0)<div class="od-fig">@lang('shopkit.dep_used')<b>{{ $m($sum['used']) }}</b></div>@endif
            @if ($sum['refunded'] > 0)<div class="od-fig">@lang('shopkit.dep_refunded')<b>{{ $m($sum['refunded']) }}</b></div>@endif
            <div class="od-fig held">@lang('shopkit.dep_held')<b id="od_held">{{ $m($sum['held']) }}</b></div>
            @if ($order->status === 'ordered')<div class="od-fig left">@lang('shopkit.dep_left')<b id="od_left">{{ $m($left) }}</b></div>@endif
        </div>

        @forelse ($lines as $l)
            <div class="od-row">
                <span>{{ __('shopkit.dep_kind_'.$l['kind'], ['no' => $l['invoice']]) }}@if ($l['method']) · {{ $l['method'] }}@endif
                    <small>{{ @format_datetime($l['date']) }}@if ($l['by']) · {{ $l['by'] }}@endif @if ($l['ref'])· {{ $l['ref'] }}@endif</small></span>
                <b>{{ $l['kind'] === 'deposit' ? '' : '−' }}{{ $m($l['amount']) }}</b>
            </div>
        @empty
            <p class="text-muted">@lang('shopkit.dep_none')</p>
        @endforelse

        @if (optional($order->contact)->is_default)
            <div class="alert alert-warning" style="margin-top:12px;">@lang('shopkit.e_walkin')</div>
        @endif

        @if ($can_take && $left > 0.004)
            <form class="od-box od-form" id="od_take" action="{{ action([\App\Http\Controllers\OrderDepositController::class, 'take'], [$order->id]) }}">
                <h5>@lang('shopkit.dep_take')</h5>
                <p class="od-lead">{{ $has_register ? __('shopkit.dep_lead') : __('shopkit.dep_register_no') }}</p>
                <div class="row">
                    <div class="col-xs-6"><label for="od_amount">@lang('shopkit.dep_amount')</label><input type="text" inputmode="decimal" class="form-control input_number" name="amount" id="od_amount" autocomplete="off" required></div>
                    <div class="col-xs-6"><label for="od_method">@lang('shopkit.dep_method')</label>{!! Form::select('method', $methods, null, ['class' => 'form-control', 'id' => 'od_method']) !!}</div>
                    <div class="col-xs-12" style="margin-top:8px;"><input type="text" class="form-control" name="note" maxlength="100" placeholder="@lang('shopkit.dep_note')" aria-label="@lang('shopkit.dep_note')"></div>
                </div>
                <div class="od-err" role="alert"></div>
                <button type="submit" class="btn btn-success btn-block" style="margin-top:10px;"><i class="fas fa-hand-holding-usd"></i> @lang('shopkit.dep_save')</button>
            </form>
        @endif

        @if ($can_back && $sum['held'] > 0.004)
            <details class="od-box">
                <summary style="cursor:pointer;font-weight:700;">@lang('shopkit.dep_give_back')</summary>
                <form class="od-form" id="od_back" data-sure="@lang('shopkit.dep_give_back_sure')" action="{{ action([\App\Http\Controllers\OrderDepositController::class, 'giveBack'], [$order->id]) }}" style="margin-top:8px;">
                    <p class="od-lead">@lang('shopkit.dep_give_back_lead')</p>
                    <div class="row">
                        <div class="col-xs-6"><label for="od_b_amount">@lang('sale.amount')</label><input type="text" inputmode="decimal" class="form-control input_number" name="amount" id="od_b_amount" value="{{ @num_format($back_max) }}" autocomplete="off" required></div>
                        <div class="col-xs-6"><label for="od_b_method">@lang('shopkit.dep_method')</label>{!! Form::select('method', $methods, null, ['class' => 'form-control', 'id' => 'od_b_method']) !!}</div>
                        <div class="col-xs-12" style="margin-top:8px;"><input type="text" class="form-control" name="note" maxlength="100" placeholder="@lang('shopkit.dep_note')" aria-label="@lang('shopkit.dep_note')"></div>
                    </div>
                    <div class="od-err" role="alert"></div>
                    <button type="submit" class="btn btn-danger btn-block" style="margin-top:10px;">@lang('shopkit.dep_give_back_go')</button>
                </form>
                <form class="od-form" id="od_keep" data-sure="@lang('shopkit.dep_keep_sure')" action="{{ action([\App\Http\Controllers\OrderDepositController::class, 'keep'], [$order->id]) }}">
                    <div class="od-err" role="alert"></div>
                    <button type="submit" class="btn btn-default btn-block" style="margin-top:8px;">@lang('shopkit.dep_keep')</button>
                </form>
            </details>
        @endif
    </div>
    <div class="modal-footer" style="display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;">
        <a class="btn btn-default" id="od_paper" target="_blank" rel="noopener" href="{{ action([\App\Http\Controllers\OrderDepositController::class, 'paper'], [$order->id]) }}"><i class="fas fa-print"></i> @lang('shopkit.dep_print')</a>
        @if ($can_invoice)
            <a class="btn btn-primary" id="od_invoice" href="{{ action([\App\Http\Controllers\SellController::class, 'create']) }}?sales_order={{ $order->id }}"><i class="fas fa-file-invoice"></i> @lang('shopkit.dep_invoice')</a>
        @endif
    </div>
</div>
<script>
(function () {
    var $w = $('#od_window');
    $w.find('form.od-form').on('submit', function (e) {
        e.preventDefault();
        var f = $(this), b = f.find('button[type=submit]'), err = f.find('.od-err').hide();
        var sure = f.data('sure');
        function go() {
            b.prop('disabled', true);
            $.ajax({ method: 'POST', url: f.attr('action'), data: f.serialize(), dataType: 'json' }).done(function (r) {
                if (!r.success) { err.text(r.msg).show(); b.prop('disabled', false); return; }
                toastr.success(r.msg);
                if (window.sell_table && window.sell_table.ajax) { window.sell_table.ajax.reload(null, false); }
                $.get($w.data('url'), function (h) { $w.closest('.modal').html(h); });
            }).fail(function () { err.text(LANG.something_went_wrong).show(); b.prop('disabled', false); });
        }
        if (!sure) { return go(); }
        swal({ title: LANG.sure, text: sure, icon: 'warning', buttons: true }).then(function (y) { if (y) { go(); } });
    });
})();
</script>
</div>
