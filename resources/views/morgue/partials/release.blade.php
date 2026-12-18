{{-- Releasing the body ($r in storage): who takes it, money taken now, and who answers for what is left. --}}
@php
    $BR = \App\Utils\BodyRelease::class;
    $acc = $BR::account($r);
    $pay_first = $BR::payFirst((int) $r->business_id);
    $help = $BR::helpFor($r);
    $may_pay = auth()->user()->can('sell.payments');
    $may_owe = auth()->user()->can('morgue.release_unpaid');
    $mpm = app(\App\Utils\Util::class)->payment_types(null, false, $r->business_id);
    unset($mpm['advance']);
    $same = old('_mg') ? (bool) old('debtor_same') : true;
@endphp
<form method="POST" action="{{ url('morgue/' . $r->id . '/release') }}" id="mg_release" data-record-confirm="default" novalidate>
    @csrf <input type="hidden" name="_mg" value="1">
    <p class="tw-font-semibold tw-mb-2">@lang('morgue.who_takes')</p>
    <div class="row">
        <div class="col-sm-6"><div class="form-group"><label for="released_to">@lang('morgue.taker_name') *</label><input type="text" class="form-control" id="released_to" name="released_to" maxlength="191" required value="{{ old('released_to', $r->family_contact_name) }}" data-confirm-label="@lang('morgue.taker_name')"></div></div>
        <div class="col-sm-6"><div class="form-group"><label for="released_to_link">@lang('morgue.taker_link') *</label><input type="text" class="form-control" id="released_to_link" name="released_to_link" maxlength="100" required value="{{ old('released_to_link', $r->family_relationship) }}" placeholder="@lang('morgue.link_ph')"></div></div>
        <div class="col-sm-6"><div class="form-group"><label for="released_to_phone">@lang('lang_v1.phone')</label><input type="tel" class="form-control" id="released_to_phone" name="released_to_phone" maxlength="60" value="{{ old('released_to_phone', $r->family_contact_phone) }}"></div></div>
        <div class="col-sm-6"><div class="form-group"><label for="released_to_id_no">@lang('morgue.id_no')</label><input type="text" class="form-control" id="released_to_id_no" name="released_to_id_no" maxlength="60" value="{{ old('released_to_id_no') }}"></div></div>
        <div class="col-sm-6"><div class="form-group"><label for="burial_place">@lang('morgue.burial_place')</label><input type="text" class="form-control" id="burial_place" name="burial_place" maxlength="191" value="{{ old('burial_place') }}"></div></div>
        <div class="col-sm-6"><div class="form-group"><label for="released_at">@lang('lang_v1.released_at')</label><input type="text" class="form-control" id="released_at" name="released_at" value="{{ old('released_at', now()->format('Y-m-d H:i')) }}"></div></div>
        <div class="col-sm-12"><div class="form-group"><label for="release_authorized_by">@lang('lang_v1.release_authorized_by')</label><input type="text" class="form-control" id="release_authorized_by" name="release_authorized_by" maxlength="191" value="{{ old('release_authorized_by') }}" placeholder="{{ auth()->user()->user_full_name }}"></div></div>
    </div>

    @if ($acc['total'] > 0.004)
        <p class="tw-font-semibold tw-mb-1" style="margin-top:6px">@lang('morgue.pay_now_title') <small class="text-muted">· @lang('morgue.total_to_settle') @format_currency($acc['total'])</small></p>
        @if ($may_pay)
            <div class="row">
                <div class="col-sm-4"><div class="form-group"><label for="mg_pay">@lang('morgue.amount')</label>
                    <input type="text" class="form-control input_number" id="mg_pay" name="pay_amount" inputmode="decimal" value="{{ old('pay_amount') }}" data-confirm-amount data-confirm-label="@lang('morgue.pay_now_title')">
                    <button type="button" class="btn btn-link btn-xs" style="padding-left:0" id="mg_pay_all">@lang('morgue.pay_all') @format_currency($acc['total'])</button></div></div>
                <div class="col-sm-4"><div class="form-group"><label for="mg_method">@lang('inpatient.method')</label>
                    <select class="form-control" id="mg_method" name="pay_method" data-confirm-label="@lang('inpatient.method')">@foreach ($mpm as $k => $v)<option value="{{ $k }}" @if ($k === (old('pay_method') ?: 'cash')) selected @endif>{{ $v }}</option>@endforeach</select></div></div>
                <div class="col-sm-4"><div class="form-group"><label for="mg_ref">@lang('inpatient.ref')</label><input type="text" class="form-control" id="mg_ref" name="pay_transaction_no" maxlength="100" value="{{ old('pay_transaction_no') }}"></div></div>
            </div>
        @else
            <p class="text-muted"><small>@lang('morgue.cashier_takes')</small></p>
        @endif

        <div id="mg_owe" style="background:#fff7ed;border:1px solid #fed7aa;border-radius:10px;padding:10px 12px;margin:6px 0 12px">
            <p style="margin:0 0 6px;font-weight:700;color:#9a3412"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span id="mg_left_txt">@lang('morgue.still_owed')</span> <span id="mg_left"></span></p>
            @if (! $help && $pay_first && ! $may_owe)
                {{-- not allowed to let it go owing: say who can, ask nothing --}}
                <p style="margin:0" id="mg_owe_who">@lang('morgue.owe_who_can')</p>
            @else
            @if ($help)
                <p class="text-success" style="margin:0 0 6px"><i class="fas fa-check" aria-hidden="true"></i> {{ __('morgue.help_allows_by', ['ref' => $help->ref_no, 'by' => optional($help->decidedBy)->user_full_name]) }}</p>
            @elseif ($pay_first)
                <label style="display:flex;gap:8px;align-items:center;margin:0;min-height:40px">
                    <input type="checkbox" name="release_unpaid" value="1" id="release_unpaid" style="width:20px;height:20px" @if (old('release_unpaid')) checked @endif>
                    @lang('morgue.release_owing')
                </label>
                <div class="form-group" style="margin:6px 0"><label for="m_unpaid_reason">@lang('morgue.why_owing')</label><input type="text" class="form-control" id="m_unpaid_reason" name="unpaid_reason" maxlength="250" value="{{ old('unpaid_reason') }}"></div>
            @endif
            <p style="margin:8px 0 4px;font-weight:600">@lang('morgue.who_answers')</p>
            <label style="display:flex;gap:8px;align-items:center;margin:0 0 6px;min-height:36px;font-weight:400"><input type="checkbox" name="debtor_same" value="1" id="debtor_same" style="width:20px;height:20px" @if ($same) checked @endif> @lang('morgue.debtor_same')</label>
            <div class="row" id="mg_debtor" style="{{ $same ? 'display:none' : '' }}">
                <div class="col-sm-6"><div class="form-group"><label for="debtor_name">@lang('morgue.debtor_name')</label><input type="text" class="form-control" id="debtor_name" name="debtor_name" maxlength="191" value="{{ old('debtor_name', optional($help)->family_name) }}"></div></div>
                <div class="col-sm-6"><div class="form-group"><label for="debtor_link">@lang('morgue.taker_link')</label><input type="text" class="form-control" id="debtor_link" name="debtor_link" maxlength="100" value="{{ old('debtor_link', optional($help)->family_link) }}"></div></div>
                <div class="col-sm-6"><div class="form-group"><label for="debtor_phone">@lang('lang_v1.phone')</label><input type="tel" class="form-control" id="debtor_phone" name="debtor_phone" maxlength="60" value="{{ old('debtor_phone', optional($help)->family_phone) }}"></div></div>
                <div class="col-sm-6"><div class="form-group"><label for="debtor_id_no">@lang('morgue.id_no')</label><input type="text" class="form-control" id="debtor_id_no" name="debtor_id_no" maxlength="60" value="{{ old('debtor_id_no') }}"></div></div>
            </div>
            <div class="row">
                <div class="col-sm-6"><div class="form-group"><label for="debtor_place">@lang('morgue.debtor_place')</label><input type="text" class="form-control" id="debtor_place" name="debtor_place" maxlength="191" value="{{ old('debtor_place', optional($help)->family_place) }}" placeholder="@lang('morgue.place_ph')"></div></div>
                <div class="col-sm-6"><div class="form-group"><label for="pay_by">@lang('morgue.pay_by') {{ $help && (float) $help->plan_total > 0 ? '' : '*' }}</label><input type="date" class="form-control" id="pay_by" name="pay_by" min="{{ today()->toDateString() }}" max="{{ today()->addMonths($BR::PAY_BY_MONTHS)->toDateString() }}" value="{{ old('pay_by') }}" data-confirm-label="@lang('morgue.pay_by')">
                    @if ($help && (float) $help->plan_total > 0)<small class="text-muted">@lang('morgue.plan_running')</small>@endif</div></div>
            </div>
            <p class="text-muted" style="margin:0"><small>@lang('morgue.paper_help')</small></p>
            @endif
        </div>
    @endif
    <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none tw-font-bold" style="min-height:46px" id="mg_release_btn">@lang('lang_v1.confirm_release')</button>
</form>
<script>
(function () {
    var total = {{ (float) $acc['total'] }}, pay = document.getElementById('mg_pay'), box = document.getElementById('mg_owe'), left = document.getElementById('mg_left');
    var SYM = @json(session('currency.symbol'));
    function num(v) { v = parseFloat(String(v || '').replace(/[\s,]/g, '')); return isNaN(v) ? 0 : v; }
    function money(n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',') + ' ' + SYM; }
    function run() { if (!box) { return; } var l = Math.max(0, total - (pay ? num(pay.value) : 0)); box.style.display = l > 0.004 ? '' : 'none'; left.textContent = money(l); }
    if (pay) { pay.addEventListener('input', run); document.getElementById('mg_pay_all').addEventListener('click', function () { pay.value = total; run(); }); }
    var same = document.getElementById('debtor_same');
    if (same) { same.addEventListener('change', function () { document.getElementById('mg_debtor').style.display = this.checked ? 'none' : ''; }); }
    run();
})();
</script>
