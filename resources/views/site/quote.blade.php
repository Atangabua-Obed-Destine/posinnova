@extends('site.layout')
@section('title', __('plans.quotation').' '.$q->number)
@section('private', '1')

{{-- PosInnova: the quotation as its client sees it: what it costs, what they get, yes or no, then paying --}}
@section('content')
@php
    $m = fn ($n) => \App\Utils\SubscriptionPay::money($n);
    $d = fn ($x) => $x->format('d/m/Y');
    $lang = app()->getLocale();
    $every = $q->interval === 'months' ? 'month' : 'year';
    $names = (new \App\Utils\ModuleUtil())->availableModules();
    $paid = $q->paid(); $left = $q->left(); $now = $q->toPay();
    $first = $q->first_payment !== null && $paid < $q->first_payment;
    $open = $back && $back->isOpen();
    $fee = \App\Utils\SubscriptionPay::settings();
    $done = $q->status === 'accepted' && $left <= 0;
@endphp
<div class="paper"><div class="page page--wide">
    @if (session('plan_ok'))<div class="note good" role="status">{{ session('plan_ok') }}</div>@endif
    @if (session('plan_error'))<div class="note bad" role="alert">{{ session('plan_error') }}</div>@endif
    @if ($q->status === 'draft')<div class="note warn">@lang('plans.q_draft_seen')</div>@endif

    @if ($back)
        <div class="note {{ $back->status === 'successful' ? 'good' : ($open ? 'warn' : 'bad') }}" id="pay_state" role="status" @if ($open) data-ask="{{ $q->url().'/pay/'.$back->external_id }}" @endif>
            @if ($back->status === 'successful')<b>@lang('plans.back_ok', ['amount' => $m($back->price)])</b>
            @elseif ($open)<b>@lang('plans.back_wait')</b> @lang('plans.back_wait_s')
            @elseif ($back->status === 'problem')<b>@lang('plans.back_problem')</b>
            @else<b>@lang('plans.back_no')</b>@endif
        </div>
    @endif

    <div class="box">
        <div style="display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;align-items:flex-start">
            <div><p class="small">{{ $seller['name'] }}</p><h1 class="h2" style="margin-top:2px">@lang('plans.quotation')</h1><p class="small">{{ $q->number }}</p></div>
            <a class="btn btn--soft btn--s no-print" href="{{ $q->url() }}/pdf?lang={{ $lang }}"><svg class="ic"><use href="#i-file"/></svg> PDF</a>
        </div>
        <dl class="facts" style="margin-top:18px">
            <div><dt>@lang('plans.q_for')</dt><dd>{{ $r->name }}</dd></div><div><dt>@lang('plans.q_attn')</dt><dd>{{ $r->person }}</dd></div>
            <div><dt>@lang('plans.q_date')</dt><dd>{{ $d($q->sent_at ?: $q->created_at) }}</dd></div><div><dt>@lang('plans.q_until')</dt><dd>{{ $d($q->valid_until) }}</dd></div>
        </dl>
    </div>

    <div class="box">
        <h2>@lang('plans.q_costs')</h2>
        <table class="bill"><thead><tr><th>@lang('plans.c_what')</th><th>@lang('plans.c_amount')</th></tr></thead><tbody>
            @foreach (['once' => __('plans.c_once'), 'period' => __('plans.c_'.$every)] as $kind => $title)
                @php $some = array_filter($q->lines, fn ($l) => $l['every'] === $kind); @endphp
                @if ($some)<tr class="sec"><td>{{ $title }}</td><td>{{ $m($sums[$kind]) }}</td></tr>
                    @foreach ($some as $l)<tr><td>{{ $l['what'] }}@if ($l['qty'] > 1)<small>{{ $l['qty'] }} × {{ $m($l['price']) }}</small>@endif</td><td>{{ $l['price'] > 0 ? $m($l['qty'] * $l['price']) : __('plans.c_included') }}</td></tr>@endforeach
                @endif
            @endforeach
            @if ($sums['discount'] > 0)<tr><td>@lang('plans.c_discount')</td><td>− {{ $m($sums['discount']) }}</td></tr>@endif
            <tr class="tot"><td>@lang('plans.c_total')</td><td>{{ $m($q->total) }}</td></tr>
        </tbody></table>
        @if ($q->renewal > 0)<p class="note" style="margin:14px 0 0">@lang('plans.c_then_'.$every, ['amount' => $m($q->renewal)])</p>@endif
        @if ($q->first_payment !== null)<p class="note" style="margin:10px 0 0">@lang('plans.c_first', ['amount' => $m($q->first_payment), 'rest' => $m($q->total - $q->first_payment)])</p>@endif
    </div>

    <div class="box">
        <h2>@lang('plans.q_gets')</h2>
        <div class="mods"><span class="tag t">{{ trans_choice('plans.g_branches', $q->branches, ['n' => $q->branches]) }}</span><span class="tag t">{{ trans_choice('plans.g_users', $q->users, ['n' => $q->users]) }}</span><span class="tag">@lang('plans.g_lite')</span>
            @foreach ((array) $q->modules as $k)<span class="tag">{{ $names[$k]['name'] ?? $k }}</span>@endforeach</div>
        @if ($q->note)<p style="margin-top:16px;white-space:pre-line">{{ $q->note }}</p>@endif
    </div>

    @if ($q->status === 'accepted')
        <div class="box" id="pay">
            <h2>{{ $done ? __('plans.p_done') : __('plans.p_t') }}</h2>
            <p class="small">@lang('plans.p_yes', ['name' => $q->answered_by, 'date' => $d($q->answered_at)])</p>
            <table class="bill" style="margin:10px 0 16px"><tbody>
                @foreach ($q->payments->where('status', 'successful') as $p)<tr><td>@lang('plans.p_got', ['date' => $d($p->paid_at)])</td><td>{{ $m($p->price) }}</td></tr>@endforeach
                <tr class="tot"><td>@lang($done ? 'plans.p_all' : 'plans.p_left')</td><td>{{ $m($done ? $paid : $left) }}</td></tr>
            </tbody></table>
            @if ($done)<p class="note good" style="margin:0">@lang($q->subscription_id ? 'plans.p_live' : 'plans.p_next')</p>
            @elseif ($can_pay && ! $open)
                <form method="POST" action="{{ $q->url() }}/pay" data-once class="no-print">@csrf<input type="hidden" name="lang" value="{{ $lang }}">
                    <div class="mm"><span>MTN MoMo</span><span>Orange Money</span></div>
                    <div class="pay-in"><div class="field"><label for="p_amount">@lang($first ? 'plans.p_first' : 'plans.p_amount')</label><input id="p_amount" name="amount" inputmode="numeric" value="{{ number_format($now, 0, '', ' ') }}"></div>
                        <button type="submit" class="btn btn--main" data-wait="@lang('plans.p_opening')">@lang('plans.p_btn')</button></div>
                    <p class="small" style="margin-top:10px">@lang((float) $fee['fee_percent'] > 0 || (float) $fee['fee_fixed'] > 0 ? 'plans.p_help_fee' : 'plans.p_help')</p>
                </form>
            @elseif (! $can_pay)<p class="note" style="margin:0">@lang('plans.p_off', ['phone' => $seller['phone']])</p>@endif
        </div>
    @elseif ($closed)
        <div class="box"><p class="note warn" style="margin:0" id="closed">{{ $closed }}</p></div>
    @else
        <form method="POST" action="{{ $q->url() }}/answer" class="box no-print" id="answer" data-once>@csrf<input type="hidden" name="lang" value="{{ $lang }}">
            <h2>@lang('plans.a_t')</h2><p style="margin-bottom:14px">@lang('plans.a_s')</p>
            <div class="fields">
                <div class="field all"><label for="a_name">@lang('plans.a_name')</label><input id="a_name" name="name" maxlength="110" autocomplete="name" value="{{ old('name', $r->person) }}" required></div>
                <div class="field all"><label for="a_note">@lang('plans.a_note') <small>(@lang('plans.f_opt'))</small></label><input id="a_note" name="note" maxlength="480" value="{{ old('note') }}"></div>
            </div>
            <div class="btns" style="margin-top:18px"><button type="submit" name="answer" value="yes" class="btn btn--main" style="flex:2 1 220px">@lang('plans.a_yes')</button><button type="submit" name="answer" value="no" class="btn btn--soft" style="flex:1 1 160px">@lang('plans.a_no')</button></div>
        </form>
    @endif

    <p style="text-align:center" class="no-print"><a rel="noopener" style="text-decoration:underline;font-weight:600;display:inline-block;padding:10px" href="https://wa.me/{{ $seller['whatsapp'] }}?text={{ rawurlencode(__('plans.wa_question', ['number' => $q->number])) }}">@lang('plans.q_question')</a></p>
</div></div>
@endsection

@section('scripts')
@if ($open)
<script>
// the telephone is confirming: ask every 10 seconds, then more slowly
(function () {
    var box = document.getElementById('pay_state'), t0 = Date.now();
    function next() { var s = (Date.now() - t0) / 1000; if (s < 1800) { setTimeout(ask, s < 240 ? 10000 : 30000); } }
    function ask() { fetch(box.dataset.ask, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (r) { if (!r.open) { location.reload(); } else { next(); } }).catch(next); }
    setTimeout(ask, 5000);
})();
</script>
@endif
@endsection
