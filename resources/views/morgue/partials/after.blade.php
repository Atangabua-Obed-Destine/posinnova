{{-- A released body ($r): who took it, the paper to print, and what the family still owes since. --}}
@php
    $BR = \App\Utils\BodyRelease::class;
    $owed = (float) $r->release_balance > 0 ? $BR::owedNow($r) : 0;
    $late = $owed > 0.004 && $r->pay_by && $r->pay_by < today()->toDateString();
    $mpm = app(\App\Utils\Util::class)->payment_types(null, false, $r->business_id);
    unset($mpm['advance']);
@endphp
<div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 {{ $owed > 0.004 ? 'tw-ring-amber-200' : 'tw-ring-gray-200' }} tw-p-4 tw-mb-4" id="mg_after">
    <div style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:flex-start">
        <div>
            <p class="tw-font-semibold tw-mb-1"><i class="fas fa-door-open tw-text-green-600" aria-hidden="true"></i> {{ __('morgue.released_on', ['date' => optional($r->released_at)->format('d/m/Y H:i')]) }}</p>
            <p class="tw-text-sm tw-mb-0">{{ $r->released_to }}@if ($r->released_to_link) <span class="text-muted">({{ $r->released_to_link }})</span>@endif
                @if ($r->released_to_phone) · {{ $r->released_to_phone }}@endif @if ($r->released_to_id_no) · @lang('morgue.id_short') {{ $r->released_to_id_no }}@endif
                @if ($r->burial_place)<br><span class="text-muted">@lang('morgue.burial_place'):</span> {{ $r->burial_place }}@endif</p>
        </div>
        <a href="{{ url('morgue/' . $r->id . '/release-form') }}" target="_blank" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" style="min-height:40px" id="mg_paper"><i class="fas fa-print" aria-hidden="true"></i> @lang('morgue.print_paper')</a>
    </div>
    @if ((float) $r->release_balance > 0)
        <div style="margin-top:10px;padding:10px 12px;border-radius:10px;{{ $owed > 0.004 ? 'background:#fff7ed;border:1px solid #fed7aa' : 'background:#ecfdf3;border:1px solid #abefc6' }}">
            @if ($owed > 0.004)
                <p style="margin:0;font-weight:700;color:#9a3412">{{ __('morgue.owed_now', ['now' => app(\App\Utils\Util::class)->num_f($owed, true), 'then' => app(\App\Utils\Util::class)->num_f($r->release_balance, true)]) }}</p>
            @else
                <p style="margin:0;font-weight:700;color:#067647"><i class="fas fa-check" aria-hidden="true"></i> {{ __('morgue.settled', ['amount' => app(\App\Utils\Util::class)->num_f($r->release_balance, true)]) }}</p>
            @endif
            <p style="margin:4px 0 0">@lang('morgue.col_debtor'): <b>{{ $r->debtor_name }}</b>@if ($r->debtor_link) ({{ $r->debtor_link }})@endif
                @if ($r->debtor_phone) · <a href="tel:{{ preg_replace('/[^\d+]/', '', $r->debtor_phone) }}">{{ $r->debtor_phone }}</a>@endif @if ($r->debtor_id_no) · @lang('morgue.id_short') {{ $r->debtor_id_no }}@endif
                @if ($r->debtor_place)<br><span class="text-muted">{{ $r->debtor_place }}</span>@endif</p>
            <p style="margin:4px 0 0">@if ($r->pay_by)@lang('morgue.pay_by'): <span class="{{ $late ? 'text-danger' : '' }}" style="{{ $late ? 'font-weight:700' : '' }}">{{ \Carbon\Carbon::parse($r->pay_by)->format('d/m/Y') }}@if ($late) · @lang('morgue.late')@endif</span>@endif
                @if ($r->release_balance_reason)<br><small class="text-muted">{{ $r->release_balance_reason }}</small>@endif</p>
            @if ($owed > 0.004 && auth()->user()->can('sell.payments'))
                <form method="POST" action="{{ url('morgue/' . $r->id . '/receive') }}" class="row" style="margin-top:8px" data-record-confirm="default">
                    @csrf
                    <div class="col-sm-4"><div class="form-group"><label for="mg_a_amount">@lang('morgue.amount')</label>
                        <input type="text" class="form-control input_number" id="mg_a_amount" name="amount" inputmode="decimal" required value="{{ old('amount') }}" data-confirm-amount data-confirm-label="@lang('morgue.amount')">
                        <button type="button" class="btn btn-link btn-xs" style="padding-left:0" id="mg_a_all" onclick="document.getElementById('mg_a_amount').value='{{ (float) $owed }}'">@lang('morgue.pay_all') @format_currency($owed)</button></div></div>
                    <div class="col-sm-4"><div class="form-group"><label for="mg_a_method">@lang('inpatient.method')</label>
                        <select class="form-control" id="mg_a_method" name="method" data-confirm-label="@lang('inpatient.method')">@foreach ($mpm as $k => $v)<option value="{{ $k }}" @if ($k === 'cash') selected @endif>{{ $v }}</option>@endforeach</select></div></div>
                    <div class="col-sm-4"><div class="form-group"><label for="mg_a_ref">@lang('inpatient.ref')</label><input type="text" class="form-control" id="mg_a_ref" name="transaction_no" maxlength="100"></div></div>
                    <div class="col-sm-12"><button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-primary tw-text-white" style="min-height:40px" id="mg_a_save">@lang('morgue.take_payment')</button></div>
                </form>
            @endif
        </div>
    @endif
</div>
