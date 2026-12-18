{{-- What the family owes for the deceased ($r): every unpaid invoice, the morgue fees up to now, money taken here. --}}
@php
    $BR = \App\Utils\BodyRelease::class;
    $acc = $BR::account($r);
    $may_pay = auth()->user()->can('sell.payments');
    $mpm = app(\App\Utils\Util::class)->payment_types(null, false, $r->business_id);
    unset($mpm['advance']);
@endphp
<div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 tw-mb-4" id="mg_account">
    <p class="tw-font-semibold tw-mb-1"><i class="fas fa-file-invoice-dollar tw-text-sky-600" aria-hidden="true"></i> @lang('morgue.account_title')</p>
    <p class="tw-text-sm tw-text-gray-500 tw-mb-2">@lang('morgue.account_help')</p>
    <table class="table table-condensed" style="margin-bottom:8px">
        <tbody>
        @foreach ($acc['invoices'] as $i)
            <tr><td style="width:90px">{{ \Carbon\Carbon::parse($i->transaction_date)->format('d/m/Y') }}</td><td>{{ $i->what ?: $i->invoice_no }} <small class="text-muted">· {{ $i->invoice_no }}</small>@if ((float) $i->paid > 0)<br><small class="text-muted">@lang('morgue.already_paid') @format_currency($i->paid)</small>@endif</td><td class="text-right" style="white-space:nowrap">@format_currency($i->due)</td></tr>
        @endforeach
        @if ($acc['fee'] > 0)
            @if ($r->transaction_id)
                <tr><td></td><td>@lang('morgue.fees_more_days')<br><small class="text-muted">@lang('morgue.fees_billed_at_release')</small></td><td class="text-right" style="white-space:nowrap">@format_currency($acc['fee'])</td></tr>
            @else
                <tr><td></td><td>@lang('morgue.fees_to_date', ['days' => $acc['days']]) <small class="text-muted">({{ $acc['days'] }} × @format_currency($r->daily_storage_fee) + @format_currency($r->preparation_fee))</small><br><small class="text-muted">@lang('morgue.fees_billed_at_release')</small></td><td class="text-right" style="white-space:nowrap">@format_currency($acc['fee'])</td></tr>
            @endif
        @endif
        @if ($acc['invoices']->isEmpty() && $acc['fee'] <= 0)
            <tr><td colspan="3" class="text-muted">@lang('morgue.nothing_owed')</td></tr>
        @endif
        </tbody>
        <tfoot><tr><th colspan="2">@lang('morgue.total_to_settle')</th><th class="text-right" style="white-space:nowrap;font-size:17px" id="mg_total" data-total="{{ (float) $acc['total'] }}">@format_currency($acc['total'])</th></tr></tfoot>
    </table>
    @if ($may_pay && $acc['total'] > 0.004)
        <details @if (old('mg_receive')) open @endif>
            <summary class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" style="list-style:none;min-height:40px;color:#0369a1;border-color:#7dd3fc" id="mg_r_open"><i class="fas fa-hand-holding-usd" aria-hidden="true"></i> @lang('morgue.receive_before')</summary>
            <form method="POST" action="{{ url('morgue/' . $r->id . '/receive') }}" class="row" style="margin-top:8px" data-record-confirm="default">
                @csrf <input type="hidden" name="mg_receive" value="1">
                <div class="col-sm-4"><div class="form-group"><label for="mg_r_amount">@lang('morgue.amount')</label>
                    <input type="text" class="form-control input_number" id="mg_r_amount" name="amount" inputmode="decimal" required value="{{ old('amount') }}" data-confirm-amount data-confirm-label="@lang('morgue.amount')">
                    <small class="text-muted">@lang('morgue.up_to', ['amount' => '']) @format_currency($acc['total'])</small>
                    <button type="button" class="btn btn-link btn-xs" style="padding-left:0" id="mg_r_all" onclick="document.getElementById('mg_r_amount').value='{{ (float) $acc['total'] }}'">@lang('morgue.pay_all') @format_currency($acc['total'])</button></div></div>
                <div class="col-sm-4"><div class="form-group"><label for="mg_r_method">@lang('inpatient.method')</label>
                    <select class="form-control" id="mg_r_method" name="method" data-confirm-label="@lang('inpatient.method')">@foreach ($mpm as $k => $v)<option value="{{ $k }}" @if ($k === (old('method') ?: 'cash')) selected @endif>{{ $v }}</option>@endforeach</select></div></div>
                <div class="col-sm-4"><div class="form-group"><label for="mg_r_ref">@lang('inpatient.ref')</label><input type="text" class="form-control" id="mg_r_ref" name="transaction_no" maxlength="100" value="{{ old('transaction_no') }}"></div></div>
                <div class="col-sm-12"><button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white" style="min-height:40px" id="mg_r_save">@lang('morgue.take_payment')</button></div>
            </form>
        </details>
    @endif
    @if ($r->contact_id && \App\Utils\SocialHelp::available() && \App\Utils\SocialHelp::canAsk() && $acc['billed'] > 0.004)
        @php $sw = \App\Utils\SocialHelp::waitingFor($r->business_id, $r->contact_id); $sh = $BR::helpFor($r); @endphp
        <p style="margin:8px 0 0">
            @if ($sh)<span class="text-success"><i class="fas fa-check" aria-hidden="true"></i> {{ __('morgue.help_allows', ['ref' => $sh->ref_no]) }}</span>
            @elseif ($sw)<a href="{{ url('clinic/social/' . $sw->id) }}"><i class="fas fa-hands-helping" aria-hidden="true"></i> {{ __('morgue.help_waiting', ['ref' => $sw->ref_no]) }}</a>
            @else<a href="{{ url('clinic/social/create?contact=' . $r->contact_id) }}" id="mg_help"><i class="fas fa-hands-helping" aria-hidden="true"></i> @lang('morgue.cant_pay')</a>@endif
        </p>
    @endif
</div>
