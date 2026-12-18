@extends('layouts.app')
@section('title', __('wardstock.list_title', ['ward' => $w->name]))

@section('content')
@include('medicine_chart.partials.style')
@include('ward_stock.partials.style')
@php
    $S = \App\Utils\WardStock::class;
    $sym = session('currency.symbol');
    $listed = collect($rows)->filter(fn ($r) => $r['listed']);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('wardstock.list_title', ['ward' => $w->name]) }}</h1></section>
<section class="content ws-wrap" id="ws_list">
    <p><a href="{{ url('ward-stock?ward=' . $w->id) }}" class="btn btn-default"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('wardstock.title')</a></p>
    <div class="ws-box"><p class="ws-mute" style="margin:0">@lang('wardstock.list_help')</p></div>
    @if ($may)
        <div class="ws-box">
            <label for="ws_pfind" class="ws-l" style="font-weight:700">@lang('wardstock.find_product')</label>
            <input type="search" class="form-control" id="ws_pfind" autocomplete="off" style="max-width:460px">
            <div class="ws-pts" id="ws_pres" style="margin-top:6px;max-width:460px"></div>
            @if ($other_wards->isNotEmpty())
                <form method="POST" action="{{ url('ward-stock/' . $w->id . '/list/copy') }}" class="mc-bar" style="margin:12px 0 0">@csrf
                    <label for="ws_copy" style="margin:0;font-weight:700">@lang('wardstock.copy_from')</label>
                    <select class="form-control" id="ws_copy" name="from">@foreach ($other_wards as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
                    <button type="submit" class="btn btn-default">@lang('wardstock.copy')</button>
                </form>
            @endif
        </div>
    @endif
    <table class="table table-bordered ws-t stack" id="ws_items">
        <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_have')</th><th>@lang('wardstock.keep_qty')</th><th>@lang('wardstock.ask_at')</th><th>@lang('wardstock.bill_patient')</th>@if ($may)<th></th>@endif</tr></thead>
        <tbody>
        @forelse ($listed as $r)
            <tr data-v="{{ $r['v'] }}">
                <td class="nm">{{ $r['name'] }}<br><small class="ws-mute">{{ number_format($r['price'], 0, '.', ',') }} {{ $sym }}</small></td>
                <td class="num" data-l="@lang('wardstock.col_have')"><span>{{ $S::qty($r['have']) }} <small>{{ $r['unit'] }}</small></span></td>
                <td data-l="@lang('wardstock.keep_qty')"><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty k" value="{{ $S::qty($r['keep']) }}" {{ $may ? '' : 'disabled' }} aria-label="@lang('wardstock.keep_qty') · {{ $r['name'] }}"></td>
                <td data-l="@lang('wardstock.ask_at')"><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty a" value="{{ $r['item']->ask_at !== null ? $S::qty($r['item']->ask_at) : '' }}" placeholder="{{ $S::qty($r['ask_at']) }}" {{ $may ? '' : 'disabled' }} aria-label="@lang('wardstock.ask_at') · {{ $r['name'] }}"></td>
                <td data-l="@lang('wardstock.bill_patient')"><input type="checkbox" class="b" style="width:22px;height:22px" {{ $r['bill'] ? 'checked' : '' }} {{ $may ? '' : 'disabled' }} aria-label="@lang('wardstock.bill_patient') · {{ $r['name'] }}"></td>
                @if ($may)<td data-l=""><button type="button" class="btn btn-primary btn-sm sv">@lang('messages.save')</button> <button type="button" class="btn btn-default btn-sm rm">@lang('wardstock.remove_item')</button> <small class="st" aria-live="polite"></small></td>@endif
            </tr>
        @empty
            <tr class="none"><td colspan="6" class="text-center ws-mute">@lang('wardstock.list_empty')</td></tr>
        @endforelse
        </tbody>
    </table>
    <p class="ws-mute"><small>@lang('wardstock.ask_at_help') @lang('wardstock.bill_patient_help')</small></p>
</section>
@endsection

@section('javascript')
@if ($may)
<script>
(function () {
    var BASE = @json(url('ward-stock')), WARD = {{ (int) $w->id }}, CSRF = @json(csrf_token()), T = @json(__('wardstock.js')), SAVED = @json(__('wardstock.saved_item'));
    var SYM = @json($sym), L = {!! json_encode(['keep' => __('wardstock.keep_qty'), 'ask' => __('wardstock.ask_at'), 'bill' => __('wardstock.bill_patient'), 'save' => __('messages.save'), 'rm' => __('wardstock.remove_item')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function post(url, fd, done) {
        fd.append('_token', CSRF);
        fetch(url, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(done)
            .catch(function () { done({ success: false, msg: @json(__('messages.something_went_wrong')) }); });
    }
    var tb = document.querySelector('#ws_items tbody');
    tb.addEventListener('click', function (e) {
        var tr = e.target.closest('tr'); if (!tr) { return; } var st = tr.querySelector('.st');
        if (e.target.closest('.sv')) {
            var fd = new FormData(); fd.append('v', tr.dataset.v); fd.append('keep', tr.querySelector('.k').value); fd.append('ask_at', tr.querySelector('.a').value); fd.append('bill', tr.querySelector('.b').checked ? 1 : 0);
            st.textContent = '…'; st.className = 'st';
            post(BASE + '/' + WARD + '/list', fd, function (j) { st.textContent = j.success ? SAVED : j.msg; st.className = 'st ' + (j.success ? 'ws-green' : 'ws-red'); });
        }
        if (e.target.closest('.rm') && window.confirm(T.confirm_remove)) {
            var f2 = new FormData(); f2.append('v', tr.dataset.v); post(BASE + '/' + WARD + '/list/remove', f2, function (j) { if (j.success) { tr.remove(); } else { st.textContent = j.msg; } });
        }
    });
    var timer, find = document.getElementById('ws_pfind'), res = document.getElementById('ws_pres');
    find.addEventListener('input', function () {
        clearTimeout(timer); var q = find.value.trim(); if (q.length < 2) { res.innerHTML = ''; return; }
        timer = setTimeout(function () {
            fetch(BASE + '/products?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (list) {
                res.innerHTML = list.map(function (p) { return '<label><input type="radio" name="np" value="' + p.id + '" data-name="' + esc(p.name) + '" data-price="' + p.price + '"><span>' + esc(p.name) + '</span></label>'; }).join('');
            });
        }, 300);
    });
    res.addEventListener('change', function (e) {
        var r = e.target; if (r.name !== 'np') { return; } var none = tb.querySelector('tr.none'); if (none) { none.remove(); }
        var ex = tb.querySelector('tr[data-v="' + r.value + '"]');
        if (!ex) {
            tb.insertAdjacentHTML('afterbegin', '<tr data-v="' + r.value + '"><td class="nm">' + esc(r.dataset.name) + '<br><small class="ws-mute">' + Math.round(r.dataset.price) + ' ' + esc(SYM) + '</small></td><td class="num">0</td>'
                + '<td data-l="' + esc(L.keep) + '"><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty k" aria-label="' + esc(L.keep) + '"></td>'
                + '<td data-l="' + esc(L.ask) + '"><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty a" aria-label="' + esc(L.ask) + '"></td>'
                + '<td data-l="' + esc(L.bill) + '"><input type="checkbox" class="b" style="width:22px;height:22px" checked aria-label="' + esc(L.bill) + '"></td>'
                + '<td><button type="button" class="btn btn-primary btn-sm sv">' + esc(L.save) + '</button> <button type="button" class="btn btn-default btn-sm rm">' + esc(L.rm) + '</button> <small class="st" aria-live="polite"></small></td></tr>');
            ex = tb.querySelector('tr[data-v="' + r.value + '"]');
        }
        res.innerHTML = ''; find.value = ''; ex.querySelector('.k').focus();
    });
})();
</script>
@endif
@endsection
