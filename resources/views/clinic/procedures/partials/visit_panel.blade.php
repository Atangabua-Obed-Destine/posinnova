{{--
    PosInnova: on the visit's page: the procedures that belong to no consultation (asked at the front desk, done, crossed
    out) with their payment, and the consultation fee: free, less or more for this patient (App\Utils\VisitFee). $visit
--}}
@php
    $vn_on = \App\Utils\ClinicProcedures::available() && \App\Utils\VisitFee::ready();
    $vn_rows = $vn_on ? \App\Utils\ClinicProcedures::ofVisit((int) $visit->id) : collect();
    $vn_bills = $vn_on ? \App\Utils\VisitFee::bills($visit) : collect();
    $vn_may = $vn_on && \App\Utils\VisitFee::mayChange();
    $vn_tone = ['paid' => 'success', 'partial' => 'warning', 'due' => 'danger', 'free' => 'default', 'void' => 'default'];
    $vn_pay = auth()->user()->can('sell.payments');
    // what the doctor found is for those who read consultations, not for the front desk or the cashier
    $vn_reads = \App\Utils\ClinicProcedures::readsFindings();
@endphp
@if ($vn_on && ($visit->procedureOnly() || $vn_rows->isNotEmpty()))
    @component('components.widget', ['class' => 'box-solid', 'title' => __('procedures.panel_visit')])
        <div id="vn_procs">
            @if ($vn_rows->isEmpty())<p class="text-muted" id="vn_none">@lang('procedures.panel_visit_none')</p>@endif
            @foreach ($vn_rows as $p)
                <div class="vn-row {{ $p->struck_at ? 'is-off' : '' }}" data-id="{{ $p->id }}">
                    <div class="vn-main">
                        <strong>{{ \App\Utils\ClinicProcedures::displayName($p) }}</strong>
                        @if (! $p->struck_at)
                            <span class="label {{ $p->done_at ? 'label-success' : 'label-info' }}">{{ $p->done_at ? __('procedures.v_done') : __('procedures.to_do') }}</span>
                        @endif
                        <div class="text-muted small">
                            @if ($p->struck_at) {{ __('procedures.struck_line', ['why' => $p->struck_reason, 'date' => $p->struck_at->format('d/m/Y H:i')]) }}
                            @elseif ($p->done_at) {{ optional($p->doneBy)->user_full_name ?? '—' }} · {{ $p->done_at->format('d/m/Y H:i') }}
                            @else {{ __('procedures.asked_by', ['name' => optional(\App\User::find($p->booked_by))->user_full_name ?: '—', 'date' => optional($p->booked_at)->format('d/m/Y H:i')]) }} @endif
                        </div>
                        @if ($p->findings && $vn_reads)<div style="white-space:pre-line">{{ $p->findings }}</div>@endif
                    </div>
                    <div class="vn-money">
                        @if ((float) $p->fee > 0)<span>@format_currency($p->fee)</span>@endif
                        <span class="label label-{{ $vn_tone[$p->pay] ?? 'default' }}">@lang('procedures.pay_'.$p->pay)</span>
                        @if ($p->transaction && ! $p->struck_at)<small class="text-muted">{{ $p->transaction->invoice_no }}</small>@endif
                    </div>
                    <div class="vn-acts">
                        @if ($vn_pay && $p->transaction && in_array($p->pay, ['due', 'partial'], true))
                            <a href="{{ action([\App\Http\Controllers\TransactionPaymentController::class, 'addPayment'], [$p->transaction_id]) }}?post_to_register=1" class="add_payment_modal btn btn-sm btn-success vn-pay"><i class="fas fa-money-bill-alt"></i> @lang('clinic.take_payment')</a>
                        @endif
                        @if (\App\Utils\ClinicProcedures::mayStrike($p) && ! in_array($p->pay, ['paid', 'partial'], true))
                            <form method="POST" action="{{ url('clinic/procedures/done/'.$p->id.'/strike') }}" class="vn-strike js-asks" data-name="{{ \App\Utils\ClinicProcedures::displayName($p) }}">
                                @csrf
                                <input type="hidden" name="reason" value="">
                                <button type="submit" class="btn btn-sm btn-default"><i class="fas fa-times text-danger" style="font-size:12px"></i> @lang('procedures.strike')</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endcomponent
@endif

@if ($vn_on && ($vn_bills->isNotEmpty() || $visit->fee_waived_at))
    <div id="visit_fee" style="scroll-margin-top:80px">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('visitfee.card_title')])
        @if ($visit->fee_waived_at)
            <p id="vf_waived"><i class="fas fa-check-circle text-success" aria-hidden="true"></i> <strong>{{ __('visitfee.waived_line', ['reason' => $visit->fee_waived_reason]) }}</strong><br>
                <span class="text-muted">{{ __('visitfee.waived_by', ['name' => optional(\App\User::find($visit->fee_waived_by))->user_full_name ?: '—', 'date' => $visit->fee_waived_at->format('d/m/Y H:i'),
                    'amount' => app(\App\Utils\Util::class)->num_f((float) $visit->fee_waived_amount, true)]) }}</span></p>
        @endif
        @if ($vn_may && \App\Utils\VisitFee::mayPutBack($visit))
            @php $vf_mine = old('tx') === '0'; @endphp
            {{-- made free by mistake, the wrong patient for instance: on the bill again --}}
            <div class="vf-bill" data-tx="0">
                <button type="button" class="btn btn-sm btn-default vf-open" id="vf_back" aria-expanded="{{ $vf_mine ? 'true' : 'false' }}"><i class="fas fa-undo"></i> @lang('visitfee.put_back')</button>
                <form method="POST" action="{{ url('visits/'.$visit->id.'/fee') }}" class="vf-form" id="vf_back_form" style="margin-top:8px" @if (! $vf_mine) hidden @endif>
                    @csrf
                    <input type="hidden" name="tx" value="0"><input type="hidden" name="vf_mode" value="other">
                    <div class="vf-back-row">
                        <div><label for="vf_amount_0">@lang('visitfee.amount_back') *</label>
                            <input type="text" inputmode="decimal" name="vf_amount" id="vf_amount_0" class="form-control" maxlength="20" autocomplete="off" required value="{{ $vf_mine ? old('vf_amount') : (float) $visit->fee_waived_amount }}"></div>
                        <div style="flex:1 1 240px"><label for="vf_reason_0">@lang('visitfee.why') *</label>
                            <input type="text" name="vf_reason" id="vf_reason_0" class="form-control pi-caps" maxlength="255" required placeholder="{{ __('visitfee.put_back_ph') }}" value="{{ $vf_mine ? old('vf_reason') : '' }}"></div>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> @lang('visitfee.put_back')</button>
                </form>
            </div>
        @endif
        @foreach ($vn_bills as $b)
            @php
                $vf_why = \App\Utils\VisitFee::blocker($b->tx);
                $vf_mine = (int) old('tx') === (int) $b->tx->id;
            @endphp
            <div class="vf-bill" data-tx="{{ $b->tx->id }}">
                <div class="vn-row" style="border-top:0">
                    <div class="vn-main"><strong>@format_currency($b->amount)</strong>
                        <span class="label label-{{ $vn_tone[$b->state] ?? 'default' }}">@lang('procedures.pay_'.$b->state)</span>
                        <div class="text-muted small">@lang('visitfee.card_'.$b->kind) · {{ $b->tx->invoice_no }}@if ($b->consultation) · {{ $b->consultation->ref_no }}@endif</div></div>
                    <div class="vn-acts">
                        @if ($vn_may && ! $vf_why)
                            <button type="button" class="btn btn-sm btn-primary vf-open" aria-expanded="{{ $vf_mine ? 'true' : 'false' }}"><i class="fas fa-tag"></i> @lang('visitfee.btn_change')</button>
                        @endif
                    </div>
                </div>
                @if ($vf_why)
                    <p class="text-muted small vf-why">{{ $vf_why }}</p>
                @elseif (! $vn_may)
                    <p class="text-muted small vf-why">@lang('visitfee.no_right')</p>
                @else
                    <form method="POST" action="{{ url('visits/'.$visit->id.'/fee') }}" class="vf-form" @if (! $vf_mine) hidden @endif>
                        @csrf
                        <input type="hidden" name="tx" value="{{ $b->tx->id }}">
                        @include('clinic.procedures.partials.fee_fields', ['vf_id' => $b->tx->id, 'vf_keep' => null, 'vf_mine' => $vf_mine])
                        <button type="submit" class="btn btn-primary vf-save"><i class="fas fa-check"></i> @lang('visitfee.save')</button>
                    </form>
                @endif
            </div>
        @endforeach
    @endcomponent
    </div>
@endif

@if ($vn_on)
<style>
    .vn-row { display:flex; flex-wrap:wrap; gap:6px 14px; align-items:center; border-top:1px solid #eef2f6; padding:10px 0; }
    #vn_procs .vn-row:first-child { border-top:0; }
    .vn-row.is-off strong { text-decoration:line-through; color:#98a2b3; }
    .vn-main { flex:1 1 240px; min-width:0; }
    .vn-money { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
    .vn-acts { display:flex; flex-wrap:wrap; gap:6px; }
    .vf-form { border:1px dashed #c4b5fd; background:#faf5ff; border-radius:10px; padding:12px; margin-top:4px; }
    .vf-form[hidden] { display:none !important; }
    .vf-back-row { display:flex; flex-wrap:wrap; gap:8px 12px; margin-bottom:10px; }
</style>
<script>
(function () {
    document.querySelectorAll('.vn-strike').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var why = window.prompt({!! json_encode(__('procedures.strike_ask')) !!}.replace(':name', f.getAttribute('data-name')));
            if (! why || why.trim().length < 3) {
                e.preventDefault();
                if (why !== null && window.toastr) { toastr.error({!! json_encode(__('procedures.err_strike_reason')) !!}); }
                return;
            }
            f.querySelector('input[name=reason]').value = why.trim();
        });
    });
    document.querySelectorAll('.vf-open').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = b.closest('.vf-bill').querySelector('.vf-form');
            f.hidden = ! f.hidden; b.setAttribute('aria-expanded', f.hidden ? 'false' : 'true');
            if (! f.hidden) { var r = f.querySelector('input[type=radio]:checked') || f.querySelector('input[type=radio]'); if (r) { r.focus(); } }
        });
    });
})();
</script>
@endif
