<div class="modal-dialog modal-lg" role="document">
  <div class="modal-content">
    {!! Form::open(['url' => action([\App\Http\Controllers\CashRegisterController::class, 'postCloseRegister']), 'method' => 'post', 'data-record-confirm' => 'register_close', 'data-unusual-check' => url('unusual-check/register') ]) !!}
    {{-- PosInnova: blind count (Business settings > Control): the cashier counts without seeing what is expected --}}
    @php $pi_blind = \App\Utils\CashCount::blindOn(session('user.business_id')); @endphp
    {{-- PosInnova: what the "check before recording" dialog lists --}}
    @if (! $pi_blind)
    <span style="display:none" data-confirm-label="{{ __('lang_v1.rc_expected_cash') }}">{{ @num_format($register_details->cash_in_hand + $register_details->total_cash - $register_details->total_cash_refund - $register_details->total_cash_expense) }}</span>
    @endif

    {!! Form::hidden('user_id', $register_details->user_id); !!}
    <div class="modal-header">
      <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
      <h3 class="modal-title">@lang( 'cash_register.current_register' ) ( {{ \Carbon::createFromFormat('Y-m-d H:i:s', $register_details->open_time)->format('jS M, Y h:i A') }} - {{ \Carbon::now()->format('jS M, Y h:i A') }})</h3>
    </div>

    <div class="modal-body">
      @include('open_bills.at_close', ['location_id' => $register_details->location_id ?? null])
      @if(auth()->user()->can('view_cash_register') && ! $pi_blind)
        @include('cash_register.payment_details')
        <hr>
      @endif
      @if ($pi_blind)
        <div class="alert alert-info" id="pi_blind_note" style="border-radius:10px;"><i class="fas fa-hand-holding-usd"></i> @lang('control.blind_note')</div>
      @endif
      <div class="row">
      @if(auth()->user()->can('view_cash_register') || $pi_blind)
        <div class="col-sm-4">
          <div class="form-group">
            {!! Form::label('closing_amount', ($pi_blind ? __('control.blind_label') : __( 'cash_register.total_cash' )) . ':*') !!}
            @if ($pi_blind)
              {!! Form::text('closing_amount', null, ['class' => 'form-control input_number', 'required', 'id' => 'closing_amount', 'autocomplete' => 'off', 'placeholder' => __('control.blind_placeholder'), 'data-confirm-amount' => 1 ]); !!}
            @else
              {!! Form::text('closing_amount', @num_format($register_details->cash_in_hand + $register_details->total_cash - $register_details->total_cash_refund - $register_details->total_cash_expense), ['class' => 'form-control input_number', 'required', 'placeholder' => __( 'cash_register.total_cash' ), 'data-confirm-amount' => 1 ]); !!}
            @endif
          </div>
        </div>
        <div class="col-sm-4">
          <div class="form-group">
            {!! Form::label('total_card_slips', __( 'cash_register.total_card_slips' ) . ':*') !!} @show_tooltip(__('tooltip.total_card_slips'))
              {!! Form::number('total_card_slips', $register_details->total_card_slips, ['class' => 'form-control', 'required', 'placeholder' => __( 'cash_register.total_card_slips' ), 'min' => 0, 'data-confirm-label' => __('cash_register.total_card_slips') ]); !!}
          </div>
        </div> 
        <div class="col-sm-4">
          <div class="form-group">
            {!! Form::label('total_cheques', __( 'cash_register.total_cheques' ) . ':*') !!} @show_tooltip(__('tooltip.total_cheques'))
              {!! Form::number('total_cheques', $register_details->total_cheques, ['class' => 'form-control', 'required', 'placeholder' => __( 'cash_register.total_cheques' ), 'min' => 0, 'data-confirm-label' => __('cash_register.total_cheques') ]); !!}
          </div>
        </div> 
        <hr>
        <div class="col-md-8 col-sm-12">
          <h3>@lang( 'lang_v1.cash_denominations' )</h3>
          @if(!empty($pos_settings['cash_denominations']))
            <table class="table table-slim">
              <thead>
                <tr>
                  <th width="20%" class="text-right">@lang('lang_v1.denomination')</th>
                  <th width="20%">&nbsp;</th>
                  <th width="20%" class="text-center">@lang('lang_v1.count')</th>
                  <th width="20%">&nbsp;</th>
                  <th width="20%" class="text-left">@lang('sale.subtotal')</th>
                </tr>
              </thead>
              <tbody>
                @foreach(explode(',', $pos_settings['cash_denominations']) as $dnm)
                <tr>
                  <td class="text-right">{{$dnm}}</td>
                  <td class="text-center" >X</td>
                  <td>{!! Form::number("denominations[$dnm]", null, ['class' => 'form-control cash_denomination input-sm', 'min' => 0, 'data-denomination' => $dnm, 'style' => 'width: 100px; margin:auto;' ]); !!}</td>
                  <td class="text-center">=</td>
                  <td class="text-left">
                    <span class="denomination_subtotal">0</span>
                  </td>
                </tr>
                @endforeach
              </tbody>
              <tfoot>
                <tr>
                  <th colspan="4" class="text-center">@lang('sale.total')</th>
                  <td><span class="denomination_total">0</span></td>
                </tr>
              </tfoot>
            </table>
          @else
            <p class="help-block">@lang('lang_v1.denomination_add_help_text')</p>
          @endif
        </div>
      @endif
        <hr>

        <div class="col-sm-12">
          <div class="form-group">
            {!! Form::label('closing_note', __( 'cash_register.closing_note' ) . ':') !!}
              {!! Form::textarea('closing_note', null, ['class' => 'form-control', 'placeholder' => __( 'cash_register.closing_note' ), 'rows' => 3 ]); !!}
          </div>
        </div>
      </div> 

      <div class="row">
        <div class="col-xs-6">
          <b>@lang('report.user'):</b> {{ $register_details->user_name}}<br>
          <b>@lang('business.email'):</b> {{ $register_details->email}}<br>
          <b>@lang('business.business_location'):</b> {{ $register_details->location_name}}<br>
        </div>
        @if(!empty($register_details->closing_note))
          <div class="col-xs-6">
            <strong>@lang('cash_register.closing_note'):</strong><br>
            {{$register_details->closing_note}}
          </div>
        @endif
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang( 'messages.cancel' )</button>
      <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang( 'cash_register.close_register' )</button>
    </div>
    {!! Form::close() !!}
    @if ($pi_blind)
    <script>
      // blind count: the notes and coins counted add up into the cash counted
      $(document).off('change.piblind').on('change.piblind', '.cash_denomination', function () {
        var total = 0;
        $(this).closest('table').find('.cash_denomination').each(function () {
          total += (parseFloat($(this).attr('data-denomination')) || 0) * (parseInt($(this).val(), 10) || 0);
        });
        if (total > 0) { $('#closing_amount').val(__currency_trans_from_en(total, false)); }
      });
    </script>
    @endif
  </div><!-- /.modal-content -->
</div><!-- /.modal-dialog -->