{{-- PosInnova: "deposit received now" on the new sales order form; saved with the order (App\Utils\OrderDeposits::take) --}}
@component('components.widget', ['class' => 'box-solid', 'id' => 'so_deposit_box', 'title' => __('shopkit.dep_now')])
    <p class="text-muted" style="margin-top:-6px;">{{ \App\Utils\ClinicCashier::openRegister(auth()->id()) ? __('shopkit.dep_lead') : __('shopkit.dep_register_no') }}</p>
    <div class="row">
        <div class="col-sm-4 col-xs-6"><div class="form-group">
            <label for="deposit_amount">@lang('shopkit.dep_amount')</label>
            <input type="text" inputmode="decimal" class="form-control input_number" name="deposit_amount" id="deposit_amount" autocomplete="off" placeholder="0">
        </div></div>
        <div class="col-sm-4 col-xs-6"><div class="form-group">
            <label for="deposit_method">@lang('shopkit.dep_method')</label>
            {!! Form::select('deposit_method', array_diff_key($payment_types, ['advance' => 1]), null, ['class' => 'form-control', 'id' => 'deposit_method']) !!}
        </div></div>
        <div class="col-sm-4 col-xs-12"><div class="form-group">
            <label for="deposit_note">@lang('shopkit.dep_note')</label>
            <input type="text" class="form-control" name="deposit_note" id="deposit_note" maxlength="100">
        </div></div>
    </div>
    <div id="deposit_error" role="alert" style="display:none;color:#b91c1c;font-weight:600;"></div>
@endcomponent
<script>
    // before the form's own save: a deposit needs a named customer and cannot be more than the order
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('#submit-sell, #save-and-print');
        if (!b) { return; }
        var err = $('#deposit_error').hide(), v = __read_number($('#deposit_amount')) || 0;
        if (v <= 0) { return; }
        var total = __read_number($('#final_total_input')) || 0, msg = '';
        if ($('#customer_id').val() == $('#walk_in_customer_contact_id').val()) {
            msg = @json(__('shopkit.e_walkin'));
        } else if (v > total + 0.004) {
            msg = @json(__('shopkit.e_more')).replace(':left', __currency_trans_from_en(total, true));
        }
        if (msg) {
            e.preventDefault(); e.stopImmediatePropagation();
            err.text(msg).show(); toastr.error(msg);
            document.getElementById('so_deposit_box').scrollIntoView({ block: 'center' });
        }
    }, true);
    // the message goes as soon as something is corrected
    document.addEventListener('input', function (e) { if (e.target.id === 'deposit_amount') { $('#deposit_error').hide(); } });
</script>
