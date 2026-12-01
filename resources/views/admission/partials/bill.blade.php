{{--
    PosInnova inpatient billing: the bill of a stay (App\Utils\AdmissionBill::statement).
    $a admission, $statement, $services (stay services in use), $pay_methods.
--}}
@php
    $st = $statement;
    $active = $a->status === 'active';
    $can_money = auth()->user()->can('sell.payments');
    $register_open = (bool) \App\Utils\ClinicCashier::openRegister(auth()->id());
    $can_service = (auth()->user()->can('admission.update') || auth()->user()->can('nursing.add_notes')) && $active && $services->count();
    $m = fn ($x) => '<span class="display_currency" data-currency_symbol="true">' . e((float) $x) . '</span>';
@endphp

<div class="ib-bill">
    {{-- where the stay stands --}}
    @if($st['balance'] > 0.004)
        <div class="ib-banner ib-owes" role="status">
            <strong>{!! __('inpatient.owes', ['amount' => $m($st['balance'])]) !!}</strong>
            @if($active)<div>{!! __('inpatient.top_up', ['amount' => $m($st['top_up'])]) !!}</div>@endif
        </div>
    @elseif($st['balance'] < -0.004)
        <div class="ib-banner ib-holds" role="status">
            <strong>{!! __('inpatient.holds', ['amount' => $m(-$st['balance'])]) !!}</strong>
            @if($active && $st['covers_days'] !== null)<div>{!! __('inpatient.covers', ['n' => $st['covers_days'], 'rate' => $m($st['rate_now'])]) !!}</div>@endif
        </div>
    @else
        <div class="ib-banner ib-holds" role="status"><strong>@lang('inpatient.settled')</strong></div>
    @endif
    @if($active)
        <p class="ib-meta">
            @if($st['rate_now'] > 0)
                {!! __('inpatient.rate_now', ['rate' => $m($st['rate_now'])]) !!} · {{ __('inpatient.days_posted', ['n' => $st['days']]) }}
                @if($st['tonight'] > 0) · {!! __('inpatient.tonight', ['amount' => $m($st['tonight'])]) !!}@endif
            @else
                @lang('inpatient.no_rate')
            @endif
        </p>
    @endif
    @if(! $active && (float) $a->discharge_balance > 0)
        <p class="ib-meta ib-warn">{!! __('inpatient.discharged_with_balance', ['amount' => $m($a->discharge_balance), 'reason' => e($a->discharge_balance_reason), 'by' => e(optional(\App\User::find($a->discharge_balance_by))->user_full_name)]) !!}</p>
    @endif

    {{-- the figures --}}
    <div class="ib-figs">
        <div><small>@lang('inpatient.charges')</small><b>{!! $m($st['gross']) !!}</b></div>
        @if($st['insurer'] > 0)<div><small>@lang('inpatient.insurer_pays')</small><b>{!! $m($st['insurer']) !!}</b></div>@endif
        <div><small>@lang('inpatient.patient_pays')</small><b>{!! $m($st['charges']) !!}</b></div>
        <div><small>@lang('inpatient.paid')</small><b>{!! $m($st['paid']) !!}</b></div>
        <div><small>@lang('inpatient.held')</small><b>{!! $m($st['credit']) !!}</b></div>
        <div class="{{ $st['balance'] > 0.004 ? 'ib-red' : 'ib-green' }}">
            <small>{{ $st['balance'] > 0.004 ? __('inpatient.to_pay') : ($st['balance'] < -0.004 ? __('inpatient.held_for_patient') : __('inpatient.nothing_owed')) }}</small>
            <b>{!! $m(abs($st['balance'])) !!}</b>
        </div>
    </div>

    {{-- what can be done --}}
    <div class="ib-actions">
        @if($can_money)
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-bg-green-600 tw-text-white tw-border-none" data-toggle="modal" data-target="#ib_pay_modal" data-kind="payment"><i class="fas fa-money-bill-alt" aria-hidden="true"></i> @lang('inpatient.take_payment')</button>
            @if($active)
                <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" data-toggle="modal" data-target="#ib_pay_modal" data-kind="deposit"><i class="fas fa-piggy-bank" aria-hidden="true"></i> @lang('inpatient.take_deposit')</button>
            @endif
            @if($st['credit'] > 0.004)
                <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" data-toggle="modal" data-target="#ib_refund_modal"><i class="fas fa-undo" aria-hidden="true"></i> @lang('inpatient.money_refund')</button>
            @endif
        @endif
        @if($can_service)
            <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" data-toggle="modal" data-target="#ib_service_modal"><i class="fas fa-syringe" aria-hidden="true"></i> @lang('inpatient.add_service')</button>
        @endif
        <a href="{{ action([\App\Http\Controllers\AdmissionController::class, 'printBill'], [$a->id]) }}" target="_blank" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline"><i class="fas fa-print" aria-hidden="true"></i> @lang('inpatient.print_bill')</a>
    </div>

    {{-- the charges, by kind --}}
    <div class="table-responsive">
        <table class="table table-condensed ib-table">
            <thead>
                <tr>
                    <th>@lang('inpatient.date')</th><th>@lang('inpatient.invoice')</th><th>@lang('inpatient.what')</th>
                    <th class="text-right">@lang('inpatient.patient_pays')</th>
                    @if($st['insurer'] > 0)<th class="text-right">@lang('inpatient.insurer_pays')</th>@endif
                    <th class="text-right">@lang('inpatient.paid')</th><th class="text-right">@lang('inpatient.due')</th>
                </tr>
            </thead>
            @forelse($st['groups'] as $cat => $g)
                <tbody>
                    <tr class="ib-cat">
                        <th colspan="3">{{ __('inpatient.cat_' . $cat) }} <small>({{ count($g['lines']) }})</small></th>
                        <th class="text-right">{!! $m($g['charges']) !!}</th>
                        @if($st['insurer'] > 0)<th class="text-right">{!! $m($g['insurer']) !!}</th>@endif
                        <th class="text-right">{!! $m($g['paid']) !!}</th><th class="text-right">{!! $m($g['due']) !!}</th>
                    </tr>
                    @foreach($g['lines'] as $t)
                        <tr>
                            <td>{{ @format_date($t->transaction_date) }}</td>
                            <td>{{ $t->invoice_no }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($t->what, 90) }}</td>
                            <td class="text-right">{!! $m($t->final_total) !!}</td>
                            @if($st['insurer'] > 0)<td class="text-right">{!! $t->insurer_amount > 0 ? $m($t->insurer_amount) : '' !!}</td>@endif
                            <td class="text-right">{!! $m($t->paid_amount) !!}</td>
                            <td class="text-right {{ $t->due > 0.004 ? 'ib-red' : '' }}">{!! $m($t->due) !!}</td>
                        </tr>
                    @endforeach
                </tbody>
            @empty
                <tbody><tr><td colspan="7" class="text-center text-muted">@lang('inpatient.no_charges')</td></tr></tbody>
            @endforelse
        </table>
    </div>

    {{-- money in and out --}}
    <h4 class="ib-h">@lang('inpatient.money_received')</h4>
    <div class="table-responsive">
        <table class="table table-condensed ib-table">
            <thead><tr><th>@lang('inpatient.date')</th><th></th><th>@lang('inpatient.method')</th><th class="text-right">@lang('inpatient.amount')</th><th>@lang('inpatient.ref')</th><th>@lang('inpatient.by')</th></tr></thead>
            <tbody>
                @forelse($st['money'] as $mv)
                    <tr>
                        <td>{{ @format_datetime($mv->created_at) }}</td>
                        <td>{{ __('inpatient.money_' . $mv->kind) }}@if($mv->note) <small class="text-muted">· {{ $mv->note }}</small>@endif</td>
                        <td>{{ $pay_methods[$mv->method] ?? $mv->method }}</td>
                        <td class="text-right">{{ $mv->kind === 'refund' ? '−' : '' }}{!! $m($mv->amount) !!}</td>
                        <td>{{ $mv->ref }}</td>
                        <td>{{ optional(\App\User::find($mv->created_by))->user_full_name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">@lang('inpatient.no_money')</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- ============ modals ============ --}}
@if($can_money)
<div class="modal fade" id="ib_pay_modal" tabindex="-1" role="dialog" aria-labelledby="ib_pay_title">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ action([\App\Http\Controllers\AdmissionController::class, 'takePayment'], [$a->id]) }}" class="modal-content" data-record-confirm="clinic_pay">
            @csrf
            <input type="hidden" name="kind" id="ib_pay_kind" value="payment">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="ib_pay_title" data-t-payment="@lang('inpatient.take_payment')" data-t-deposit="@lang('inpatient.take_deposit')">@lang('inpatient.take_payment')</h4>
            </div>
            <div class="modal-body">
                @if(! $register_open)<p class="ib-warn" role="note"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> @lang('inpatient.no_register')</p>@endif
                <div class="form-group">
                    <label for="ib_pay_amount">@lang('inpatient.amount')</label>
                    <input type="text" class="form-control input_number" id="ib_pay_amount" name="amount" required inputmode="decimal" data-confirm-amount
                        value="{{ $st['balance'] > 0.004 ? (float) $st['balance'] : '' }}">
                </div>
                <div class="form-group">
                    <label for="ib_pay_method">@lang('inpatient.method')</label>
                    <select class="form-control" id="ib_pay_method" name="method" data-confirm-label="@lang('inpatient.method')">
                        @foreach($pay_methods as $k => $v)<option value="{{ $k }}" @if($k === 'cash') selected @endif>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="ib_pay_txn">@lang('inpatient.ref') <small class="text-muted">(MoMo / card / cheque)</small></label>
                    <input type="text" class="form-control" id="ib_pay_txn" name="transaction_no" maxlength="100">
                </div>
                <div class="form-group">
                    <label for="ib_pay_note">@lang('inpatient.note')</label>
                    <input type="text" class="form-control" id="ib_pay_note" name="note" maxlength="180">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none">@lang('messages.save')</button>
                <button type="button" class="tw-dw-btn tw-dw-btn-outline" data-dismiss="modal">@lang('messages.close')</button>
            </div>
        </form>
    </div>
</div>
@if($st['credit'] > 0.004)
<div class="modal fade" id="ib_refund_modal" tabindex="-1" role="dialog" aria-labelledby="ib_refund_title">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ action([\App\Http\Controllers\AdmissionController::class, 'refund'], [$a->id]) }}" class="modal-content" data-record-confirm="default">
            @csrf
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="ib_refund_title">@lang('inpatient.money_refund')</h4>
            </div>
            <div class="modal-body">
                @if(! $register_open)<p class="ib-warn" role="note"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> @lang('inpatient.no_register')</p>@endif
                <p>{!! __('inpatient.holds', ['amount' => $m($st['credit'])]) !!}</p>
                <div class="form-group">
                    <label for="ib_refund_amount">@lang('inpatient.amount')</label>
                    <input type="text" class="form-control input_number" id="ib_refund_amount" name="amount" required inputmode="decimal" data-confirm-amount value="{{ (float) $st['credit'] }}">
                </div>
                <div class="form-group">
                    <label for="ib_refund_method">@lang('inpatient.method')</label>
                    <select class="form-control" id="ib_refund_method" name="method" data-confirm-label="@lang('inpatient.method')">
                        @foreach($pay_methods as $k => $v)<option value="{{ $k }}" @if($k === 'cash') selected @endif>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="ib_refund_note">@lang('inpatient.note')</label>
                    <input type="text" class="form-control" id="ib_refund_note" name="note" maxlength="180">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none">@lang('messages.save')</button>
                <button type="button" class="tw-dw-btn tw-dw-btn-outline" data-dismiss="modal">@lang('messages.close')</button>
            </div>
        </form>
    </div>
</div>
@endif
@endif
@if($can_service)
<div class="modal fade" id="ib_service_modal" tabindex="-1" role="dialog" aria-labelledby="ib_service_title">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ action([\App\Http\Controllers\AdmissionController::class, 'addService'], [$a->id]) }}" class="modal-content" data-record-confirm="default">
            @csrf
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="ib_service_title">@lang('inpatient.add_service')</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="ib_service_id">@lang('inpatient.service')</label>
                    <select class="form-control" id="ib_service_id" name="service_id" required data-confirm-label="@lang('inpatient.service')">
                        @foreach($services as $s)<option value="{{ $s->id }}" data-price="{{ (float) $s->price }}">{{ $s->name }} · @format_currency($s->price)</option>@endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="ib_service_qty">@lang('inpatient.quantity')</label>
                    <input type="number" class="form-control" id="ib_service_qty" name="quantity" value="1" min="1" step="1" required data-confirm-label="@lang('inpatient.quantity')">
                </div>
                <div class="form-group">
                    <label for="ib_service_note">@lang('inpatient.note')</label>
                    <input type="text" class="form-control" id="ib_service_note" name="note" maxlength="120">
                </div>
                <p class="ib-meta">@lang('inpatient.charges'): <b id="ib_service_total"></b></p>
                <input type="hidden" id="ib_service_amount" data-confirm-amount value="0">
            </div>
            <div class="modal-footer">
                <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none">@lang('messages.save')</button>
                <button type="button" class="tw-dw-btn tw-dw-btn-outline" data-dismiss="modal">@lang('messages.close')</button>
            </div>
        </form>
    </div>
</div>
@endif

<style>
    .ib-bill { font-size: 14px; }
    .ib-banner { border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; }
    .ib-banner div { margin-top: 4px; }
    .ib-owes { background: #fdecea; color: #8a1c1c; }
    .ib-holds { background: #e6f4ea; color: #14532d; }
    .ib-meta { color: #4b5563; margin: 4px 0 10px; }
    .ib-warn { color: #92400e; font-weight: 600; }
    .ib-figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 8px; margin: 10px 0 12px; }
    .ib-figs > div { background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 10px; display: flex; flex-direction: column; }
    .ib-figs small { color: #6b7280; font-weight: 600; }
    .ib-figs b { font-size: 17px; }
    .ib-red, .ib-figs .ib-red b { color: #b91c1c; }
    .ib-green b { color: #15803d; }
    .ib-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .ib-actions .tw-dw-btn { min-height: 40px; }
    .ib-table .ib-cat th { background: #f3f4f6; }
    .ib-h { font-size: 15px; font-weight: 700; margin-top: 18px; }
</style>
