@extends('layouts.app')
@section('title', __('wardstock.history_title'))

@section('content')
@include('medicine_chart.partials.style')
@include('ward_stock.partials.style')
@php $S = \App\Utils\WardStock::class; $sym = session('currency.symbol'); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('wardstock.history_title') <small>{{ optional($w)->name }}</small></h1></section>
<section class="content ws-wrap" id="ws_history">
    <form method="GET" action="{{ url('ward-stock/history') }}" class="mc-bar no-print">
        <select name="ward" class="form-control" aria-label="@lang('wardstock.choose_ward')">@foreach ($wards as $id => $n)<option value="{{ $id ?: 0 }}" {{ (int) optional($w)->id === (int) $id ? 'selected' : '' }}>{{ $id ? $n : __('wardstock.all_wards') }}</option>@endforeach</select>
        <select name="kind" class="form-control" aria-label="@lang('wardstock.col_what')"><option value="">@lang('wardstock.all_kinds')</option>@foreach (['in', 'use', 'lend', 'back', 'bill', 'out', 'send', 'get', 'count', 'loss'] as $k)<option value="{{ $k }}" {{ $kind === $k ? 'selected' : '' }}>@lang('wardstock.k_' . $k)</option>@endforeach</select>
        <label style="margin:0">@lang('wardstock.from') <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control" style="display:inline-block;width:auto"></label>
        <label style="margin:0">@lang('wardstock.to') <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control" style="display:inline-block;width:auto"></label>
        <button type="submit" class="btn btn-primary">@lang('wardstock.show')</button>
        @if ($w)<a href="{{ url('ward-stock?ward=' . $w->id) }}" class="btn btn-default mc-push"><i class="fas fa-box-open" aria-hidden="true"></i> @lang('wardstock.title')</a>@endif
    </form>
    @if (! $moves)
        <div class="ws-box">@lang('wardstock.choose_ward')</div>
    @elseif ($moves->isEmpty())
        <div class="ws-box text-center ws-mute">@lang('wardstock.no_history')</div>
    @else
        <table class="table table-bordered ws-t stack">
            <thead><tr><th>@lang('wardstock.col_when')</th><th>@lang('wardstock.col_what')</th><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_qty')</th><th>@lang('wardstock.col_by')</th><th class="no-print"></th></tr></thead>
            <tbody>
            @foreach ($moves as $m)
                @php
                    $who = $m->patient ? $m->patient->name : ($m->otherWard ? $m->otherWard->name : '');
                    $detail = [];
                    if ($m->kind === 'use') { $detail[] = $m->reason === 'bill' ? number_format((float) $m->units * (float) $m->unit_price, 0, '.', ',') . ' ' . $sym : __('wardstock.free_use'); }
                    if ($m->kind === 'lend' && $m->owed > 0) { $detail[] = __('wardstock.owed', ['n' => $S::qty($m->owed)]); }
                    if (in_array($m->kind, ['count', 'loss', 'out'], true) && $m->reason) { $detail[] = in_array($m->reason, $S::BACK_WHY, true) && $m->kind === 'out' ? __('wardstock.why_' . $m->reason) : __('wardstock.r_' . $m->reason); }
                    if ($m->kind === 'count') { $detail[] = __('wardstock.col_counted') . ' ' . $S::qty($m->units) . ($m->checkedBy ? ' · ' . trim($m->checkedBy->user_full_name) : ''); }
                    if ($m->expiry) { $detail[] = $m->expiry->format('d/m/Y'); }
                    if ($m->note) { $detail[] = '“' . $m->note . '”'; }
                    $with = $m->kind === 'use' && ! $m->voided_at ? $moves->filter(fn ($x) => $x->id !== $m->id && $x->kind === 'use' && ! $x->voided_at
                        && (($m->transaction_id && (int) $x->transaction_id === (int) $m->transaction_id) || ($m->token && $x->token === $m->token)))
                        ->map(fn ($x) => $S::qty($x->units) . ' × ' . $S::name($x->variation))->implode(', ') : '';
                @endphp
                <tr class="{{ $m->voided_at ? 'ws-void' : '' }}">
                    <td data-l="@lang('wardstock.col_when')" style="white-space:nowrap">{{ $m->done_at->format('d/m H:i') }}</td>
                    <td class="x" data-l="@lang('wardstock.col_what')"><b>@lang('wardstock.k_' . $m->kind)</b> {{ $who }}@if ($detail)<br><small class="ws-mute">{{ implode(' · ', $detail) }}</small>@endif
                        @if ($m->voided_at)<br><small class="ws-red">{{ __($m->request_id && $m->kind === 'out' && optional($m->request)->status === 'cancelled' ? 'wardstock.called_off_why' : 'wardstock.crossed', ['why' => $m->void_why]) }}</small>@endif</td>
                    <td class="nm x">{{ $S::name($m->variation) }}</td>
                    <td class="num x" data-l="@lang('wardstock.col_qty')"><b class="{{ $m->qty < 0 ? 'ws-red' : ($m->qty > 0 ? 'ws-green' : '') }}">{{ $m->qty > 0 ? '+' : '' }}{{ $m->qty != 0 ? $S::qty($m->qty) : $S::qty($m->units) }}</b></td>
                    <td data-l="@lang('wardstock.col_by')">{{ trim(optional($m->doneBy)->user_full_name) }}</td>
                    <td class="no-print" data-l="">@if ($S::mayVoid($m))<button type="button" class="btn btn-default btn-sm" data-void="{{ $m->id }}" data-what="{{ __('wardstock.k_' . $m->kind) }} {{ $who }} · {{ $S::name($m->variation) }}" data-with="{{ $with }}">@lang('wardstock.cross_out')</button>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $moves->links() }}
    @endif
</section>

<div class="modal fade ws-win" id="ws_void" tabindex="-1" role="dialog" aria-labelledby="ws_void_t"><div class="modal-dialog" role="document"><div class="modal-content"><form novalidate>
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ws_void_t">@lang('wardstock.w_void')</h4></div>
    <div class="modal-body"><p><b class="ws-item"></b></p><p class="ws-with" style="display:none"><small><b>@lang('wardstock.void_with')</b> <span></span></small><br><small class="ws-mute">@lang('wardstock.void_together')</small></p>
        <div class="form-group"><label for="ws_vwhy">@lang('wardstock.void_why')</label><input type="text" class="form-control" id="ws_vwhy" maxlength="300"></div><p class="ws-err" role="alert"></p></div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button type="submit" class="btn btn-danger ws-save">@lang('wardstock.cross_out')</button></div>
</form></div></div></div>
@endsection

@section('javascript')
<script>
(function () {
    var BASE = @json(url('ward-stock')), CSRF = @json(csrf_token()), T = @json(__('wardstock.js')), id = null, w = document.getElementById('ws_void');
    function say(t) { w.querySelector('.ws-err').textContent = t || ''; if (t) { setTimeout(function () { w.querySelector('.ws-save').disabled = false; }, 0); } }
    document.addEventListener('click', function (e) { var b = e.target.closest('[data-void]'); if (!b) { return; } id = b.dataset.void; w.querySelector('.ws-item').textContent = b.dataset.what; var wi = w.querySelector('.ws-with'); wi.style.display = b.dataset.with ? '' : 'none'; wi.querySelector('span').textContent = b.dataset.with || ''; document.getElementById('ws_vwhy').value = ''; say(''); w.querySelector('.ws-save').disabled = false; $(w).modal('show'); });
    w.querySelector('form').addEventListener('submit', function (e) {
        e.preventDefault(); e.stopImmediatePropagation(); var why = document.getElementById('ws_vwhy').value.trim(); if (why.length < 3) { return say(T.need_why); }
        var b = w.querySelector('.ws-save'); if (b.disabled) { return; } b.disabled = true; var fd = new FormData(); fd.append('_token', CSRF); fd.append('why', why);
        fetch(BASE + '/moves/' + id + '/void', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then(function (r) { return r.json(); })
            .then(function (j) { if (j.success) { location.reload(); } else { say(j.msg); } }).catch(function () { say(@json(__('messages.something_went_wrong'))); });
    }, true);
})();
</script>
@endsection
