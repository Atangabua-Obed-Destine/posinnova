{{-- PosInnova: in the consultation form: this patient needs an operation (App\Utils\SurgeryPlan). $consultation (the draft, or null) --}}
@if (\App\Utils\SurgeryPlan::on(session('user.business_id')) && \App\Utils\SurgeryPlan::mayAsk())
    @php
        $op_ask = \App\Utils\SurgeryPlan::ofConsultation($consultation ?? null);
        $op_live = $op_ask && $op_ask->status === 'open' ? $op_ask : null;
        $op_old = old('op');
        $op_v = is_array($op_old) ? $op_old : ($op_live ? ['want' => 1, 'procedure_id' => $op_live->procedure_id, 'name' => $op_live->procedure_name, 'side' => $op_live->side, 'urgency' => $op_live->urgency, 'note' => $op_live->note] : []);
    @endphp
    <style>
        #cf_op { border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px 14px; margin-top: 4px; } #cf_op .want { font-weight: 700; font-size: 15px; cursor: pointer; margin: 0; display: flex; align-items: center; gap: 10px; min-height: 32px; } #cf_op .want input { margin: 0; width: 20px; height: 20px; flex: none; }
        #cf_op .more { display: none; margin-top: 12px; } #cf_op:has(.want input:checked) .more { display: block; } #cf_op:has(.want input:checked) { border-color: #0e7490; background: #f8feff; }
        #cf_op .mc-ch { display: flex; flex-wrap: wrap; gap: 8px; } #cf_op .mc-ch label { margin: 0; font-weight: 600; cursor: pointer; border: 1px solid #d1d5db; border-radius: 12px; padding: 8px 14px; background: #fff; min-height: 44px; display: inline-flex; align-items: center; } #cf_op .mc-ch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        #cf_op .mc-ch label:has(input:checked) { border-color: #0e7490; background: #ecfeff; box-shadow: inset 0 0 0 1px #0e7490; } #cf_op .mc-ch label.b:has(input:checked) { background: #b42318; border-color: #b42318; color: #fff; } #cf_op .mc-ch label:has(input:focus-visible) { outline: 2px solid #0e7490; outline-offset: 2px; }
        #cf_op:has(.op-sel option:not([value=""]):checked) .op-name { display: none; }
    </style>
    <div id="cf_op">
        @if ($op_ask && $op_ask->status === 'booked')
            <b><i class="fas fa-procedures" aria-hidden="true"></i> {{ $op_ask->procedure_name }}</b>: {{ $op_ask->booking ? __('oppre.has_day', ['date' => $op_ask->booking->scheduled_at->format('d/m/Y H:i')]) : '' }}
        @else
            <input type="hidden" name="op[present]" value="1">
            <label class="want"><input type="checkbox" name="op[want]" value="1" {{ ! empty($op_v['want']) ? 'checked' : '' }}> <span><i class="fas fa-procedures" aria-hidden="true"></i> @lang('oppre.box')</span></label>
            <div class="more">
                @include('theatre.asks.fields', ['pre' => 'op', 'id' => 'cfop', 'o' => $op_v, 'procs' => \App\Procedure::forBusiness(session('user.business_id'))->active()->orderBy('name')->get(['id', 'name'])])
                <p class="help-block" style="margin-bottom:0">@lang('oppre.box_h')</p>
            </div>
        @endif
    </div>
@endif
