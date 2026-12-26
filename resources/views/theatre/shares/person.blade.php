@extends('layouts.app')
@section('title', $manage ? $who : __('opshare.mine'))

@section('content')
@include('theatre.partials.style')
@include('theatre.shares.style')
@php
    $S = \App\Utils\StaffShares::class;
    $due = $manage ? $list->filter(fn ($s) => $s->left > 0.004) : collect();
    $from = $m->copy()->startOfMonth();
    $tone = ['due' => '', 'wait' => 'mc-amber', 'paid' => 'mc-green', 'zero' => 'mc-mute'];
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $manage ? $who : __('opshare.mine') }} <small>@lang('opshare.line')</small></h1></section>
<section class="content th-page" id="ss_person">
    @if ($manage)<div class="th-bar"><a href="{{ url('theatre/shares') }}?month={{ $m->format('Y-m') }}" class="btn btn-default"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('opshare.back')</a></div>
    @elseif (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'shares'])@endif
    @include('theatre.shares.month', ['to' => $manage ? 'theatre/shares/' . $key : 'theatre/my-shares'])
    <div class="ss-figs">
        <div class="due"><b>{{ $S::money($sum['left']) }}</b>@lang('opshare.left')</div>
        <div><b>{{ $S::money($sum['earned']) }}</b>@lang('opshare.earned')</div>
        <div><b>{{ $S::money($sum['paid']) }}</b>@lang('opshare.paid')</div>
        @if ($sum['wait'] > 0)<div><b>{{ $S::money($sum['wait']) }}</b>@lang('opshare.wait')</div>@endif
    </div>
    <div class="th-card" id="ss_list">
        <h3>{{ \Illuminate\Support\Str::ucfirst(trans_choice('opshare.operations', $sum['n'], ['n' => $sum['n']])) }}
            <span class="go">@if ($due->count() > 1)<button type="button" class="btn btn-default btn-sm" id="ss_all">@lang('opshare.tick_all')</button>@endif
            @if ($list->isNotEmpty())<a href="{{ url('theatre/shares/' . $key . '/paper') }}?month={{ $m->format('Y-m') }}" target="_blank" rel="noopener" class="btn btn-default btn-sm" id="ss_paper"><i class="fas fa-print" aria-hidden="true"></i> @lang('opshare.statement')</a>@endif</span></h3>
        @if ($list->isEmpty())<p class="mc-mute">@lang('opshare.none_mine')</p>@endif
        <div style="margin-top:8px">
        @foreach ($list as $s)
            @php $b = $s->booking; $l = trim(optional($b)->procedure_name . ' · ' . optional(optional($b)->patient)->name, ' ·'); @endphp
            <div class="ss-line" data-share="{{ $s->id }}">
                @if ($manage && $s->left > 0.004)<input type="checkbox" class="ss-t" value="{{ $s->id }}" data-left="{{ $s->left }}" checked aria-label="@lang('opshare.tick'): {{ $l }}">@elseif ($due->isNotEmpty())<span class="ss-gap"></span>@endif
                <div class="m"><b>@if ($manage && $b && \App\Utils\TheatreCosts::maySee())<a href="{{ url('theatre/' . $b->id . '/costs') }}#ss_op">{{ $b->procedure_name }}</a>@else{{ optional($b)->procedure_name }}@endif</b>
                    <small>{{ collect([$s->done_at->format('d/m/Y'), optional(optional($b)->patient)->name, __('opshare.role_' . $s->role)])->filter()->implode(' · ') }}@if ($s->done_at->lt($from)) · <span class="mc-amber">@lang('opshare.older')</span>@endif</small>
                    <small>{{ $S::how($s) }}</small>
                    @foreach ($S::paidWords($s) as [$w, $p])<small class="mc-green">{{ $w }}@if ($manage && $p->salary_month) <button type="button" class="btn btn-default btn-xs ss-off" data-q="@lang('opshare.take_off_q')" data-th-post="{{ url('theatre/shares/salary/' . $p->id . '/remove') }}">@lang('opshare.take_off')</button>@endif</small>@endforeach
                    @if ($s->wait > 0.004)<small class="mc-amber">{{ __('opshare.part_wait', ['amount' => $S::money($s->wait)]) }}</small>@endif
                </div>
                <div class="x"><b>{{ $S::money($s->amount) }}</b><br><span class="{{ $tone[$s->state] }}" style="font-weight:600">{{ __('opshare.state_' . $s->state) }}@if ($s->state === 'due' && abs($s->left - $s->amount) > 0.004): {{ $S::money($s->left) }}@endif</span>
                    @if ($manage)<br><button type="button" class="btn btn-default btn-sm ss-ch" data-th-open="ss_change" data-id="{{ $s->id }}" data-amount="{{ (new \App\Utils\Util())->num_f($s->amount) }}" data-label="{{ $l }}" style="margin-top:5px" aria-label="@lang('opshare.change'): {{ $l }}">@lang('opshare.change')</button>@endif</div>
            </div>
        @endforeach
        </div>
    </div>
    @if ($due->isNotEmpty())
        <div class="ss-pay" id="ss_pay"><div class="s"><span class="mc-mute">@lang('opshare.ticked')</span><div class="th-op" id="ss_total">{{ $S::money($due->sum('left')) }}</div></div>
            @if ($salary)<button type="button" class="btn btn-default" data-th-open="ss_w_salary" data-ids="1">@lang('opshare.to_salary')</button>@endif
            <button type="button" class="btn btn-success" data-th-open="ss_w_pay" data-ids="1">@lang('opshare.pay')</button></div>
        @if ($why_not)<p class="mc-mute" style="margin-top:8px">@lang('opshare.to_salary'): {{ $why_not }}</p>@endif
    @endif
</section>
@if ($manage)
<div class="modal fade th-win mc-win" id="ss_change" tabindex="-1" role="dialog" aria-labelledby="ss_change_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-url="">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ss_change_t">@lang('opshare.change_t')</h4></div>
        <div class="modal-body"><p><b id="ss_c_l"></b></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="form-group" data-f="amount"><label for="ss_c_a">@lang('opshare.amount')</label><input type="text" inputmode="decimal" name="amount" id="ss_c_a" class="form-control" maxlength="15"><div class="err" role="alert"></div></div>
            <div class="form-group" data-f="why"><label for="ss_c_w">@lang('opshare.why')</label><input type="text" name="why" id="ss_c_w" class="form-control" maxlength="250" placeholder="@lang('opshare.why_ph')"><div class="err" role="alert"></div></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
    </form></div></div>
@if ($due->isNotEmpty())
<div class="modal fade th-win mc-win" id="ss_w_pay" tabindex="-1" role="dialog" aria-labelledby="ss_w_pay_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/shares/pay') }}"><input type="hidden" name="token" value="{{ \Illuminate\Support\Str::random(20) }}"><span class="ss-ids"></span>
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ss_w_pay_t">@lang('opshare.pay')</h4></div>
        <div class="modal-body"><div class="th-op">{{ $who }}: <span class="ss-sum"></span></div><p class="mc-mute" style="margin:6px 0 14px">@lang('opshare.pay_h') {{ __($register ? 'opshare.pay_register' : 'opshare.pay_no_register') }}</p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="form-group" data-f="method"><label for="ss_p_m">@lang('opshare.method')</label><select name="method" id="ss_p_m" class="form-control">@foreach ($methods as $k => $v)<option value="{{ $k }}" {{ $k === 'cash' ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select><div class="err" role="alert"></div></div>
            <div class="form-group"><label for="ss_p_r">@lang('opshare.reference')</label><input type="text" name="reference" id="ss_p_r" class="form-control" maxlength="100"></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('opshare.pay')</button></div>
    </form></div></div>
@if ($salary)
<div class="modal fade th-win mc-win" id="ss_w_salary" tabindex="-1" role="dialog" aria-labelledby="ss_w_salary_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/shares/salary') }}"><input type="hidden" name="token" value="{{ \Illuminate\Support\Str::random(20) }}"><span class="ss-ids"></span>
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ss_w_salary_t">@lang('opshare.to_salary')</h4></div>
        <div class="modal-body"><div class="th-op">{{ $who }}: <span class="ss-sum"></span></div><p class="mc-mute" style="margin:6px 0 14px">@lang('opshare.to_salary_h')</p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="form-group" data-f="month"><label for="ss_s_m">@lang('opshare.which_month')</label><select name="salary_month" id="ss_s_m" class="form-control">@foreach ([-2, -1, 0, 1] as $i)@php $x = now()->startOfMonth()->addMonths($i); @endphp<option value="{{ $x->format('Y-m') }}" {{ $i === 0 ? 'selected' : '' }}>{{ $S::monthName($x) }}</option>@endforeach</select><div class="err" role="alert"></div></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
    </form></div></div>
@endif
@endif
<script>
(function () {
    var ZERO = {!! json_encode($S::money(0)) !!}, SEP = {!! json_encode(session('currency.thousand_separator', ' ')) !!}, URL = {!! json_encode(url('theatre/shares')) !!}, box = document.getElementById('ss_list');
    function ticks() { return [].slice.call(box.querySelectorAll('.ss-t:checked')); }
    function words(n) { return ZERO.replace(/0([.,]0+)?/, Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, SEP)); }
    function count() {
        var t = ticks(), w = words(t.reduce(function (a, i) { return a + parseFloat(i.dataset.left); }, 0)), e = document.getElementById('ss_total');
        if (!e) { return; } e.textContent = w; [].forEach.call(document.querySelectorAll('.ss-sum'), function (s) { s.textContent = w; });
        [].forEach.call(document.querySelectorAll('#ss_pay [data-ids]'), function (b) { b.disabled = !t.length; });
    }
    box.addEventListener('change', count); count();
    var all = document.getElementById('ss_all'); if (all) { all.addEventListener('click', function () { var on = ticks().length < box.querySelectorAll('.ss-t').length; [].forEach.call(box.querySelectorAll('.ss-t'), function (i) { i.checked = on; }); count(); }); }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-th-open]'); if (!b) { return; } var f = document.getElementById(b.dataset.thOpen).querySelector('form');
        if (b.dataset.ids) { var s = f.querySelector('.ss-ids'); s.innerHTML = ''; ticks().forEach(function (i) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'ids[]'; h.value = i.value; s.appendChild(h); }); }
        if (b.classList.contains('ss-ch')) { f.dataset.url = URL + '/' + b.dataset.id + '/change'; document.getElementById('ss_c_l').textContent = b.dataset.label; document.getElementById('ss_c_a').value = b.dataset.amount; document.getElementById('ss_c_w').value = ''; }
    }, true);
})();
</script>
@endif
@include('theatre.partials.js')
@endsection
