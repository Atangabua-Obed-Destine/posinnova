@extends('layouts.app')
@section('title', __('wardstock.count_title', ['ward' => $w->name]))

@section('content')
@include('ward_stock.partials.style')
@php $S = \App\Utils\WardStock::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('wardstock.count_title', ['ward' => $w->name]) }}</h1></section>
<section class="content ws-wrap">
    <p><a href="{{ url('ward-stock?ward=' . $w->id) }}" class="btn btn-default"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('wardstock.title')</a></p>
    <div class="ws-box"><p class="ws-mute" style="margin:0">@lang('wardstock.count_help')</p></div>
    @if (empty($rows))
        <div class="ws-box text-center">@lang('wardstock.empty')</div>
    @else
    <form method="POST" action="{{ url('ward-stock/' . $w->id . '/count') }}" id="ws_count_form" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ old('token', \Illuminate\Support\Str::random(24)) }}">
        <table class="table table-bordered ws-t stack ws-count" id="ws_count">
            <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_have')</th><th class="num">@lang('wardstock.col_counted')</th><th class="num">@lang('wardstock.col_diff')</th><th>@lang('wardstock.reason')</th></tr></thead>
            <tbody>
            @foreach ($rows as $r)
                @php $v = $r['v']; @endphp
                <tr data-have="{{ $r['have'] }}" data-v="{{ $v }}">
                    <td class="nm">{{ $r['name'] }} @if ($r['expired'] > 0)<span class="ws-st exp">{{ __('wardstock.st_expired', ['n' => $S::qty($r['expired'])]) }}</span>@endif</td>
                    <td class="num" data-l="@lang('wardstock.col_have')"><span><b>{{ $S::qty($r['have']) }}</b> <small>{{ $r['unit'] }}</small></span></td>
                    <td class="num" data-l="@lang('wardstock.col_counted')"><input type="number" inputmode="decimal" min="0" step="any" class="form-control ws-qty" style="display:inline-block" name="c[{{ $v }}][n]" value="{{ old('c.' . $v . '.n') }}" aria-label="{{ $r['name'] }}"></td>
                    <td class="num" data-l="@lang('wardstock.col_diff')"><span class="diff"></span></td>
                    <td data-l="@lang('wardstock.reason')">
                        <div class="ws-why" style="display:none">
                            <select class="form-control less" name="c[{{ $v }}][reason]" aria-label="@lang('wardstock.reason') · {{ $r['name'] }}" disabled>
                                <option value="">—</option>@foreach ($S::LESS as $k)<option value="{{ $k }}" {{ old('c.' . $v . '.reason') === $k ? 'selected' : '' }}>@lang('wardstock.r_' . $k)</option>@endforeach
                            </select>
                            <select class="form-control more" name="c[{{ $v }}][reason]" aria-label="@lang('wardstock.reason') · {{ $r['name'] }}" disabled>
                                <option value="">—</option>@foreach ($S::MORE as $k)<option value="{{ $k }}" {{ old('c.' . $v . '.reason') === $k ? 'selected' : '' }}>@lang('wardstock.r_' . $k)</option>@endforeach
                            </select>
                            <input type="text" class="form-control" style="margin-top:4px" name="c[{{ $v }}][note]" value="{{ old('c.' . $v . '.note') }}" maxlength="300" placeholder="@lang('wardstock.note')" aria-label="@lang('wardstock.note') · {{ $r['name'] }}">
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="form-group" style="max-width:420px"><label for="ws_with">@lang('wardstock.counted_with')</label>
            <select class="form-control" id="ws_with" name="checked_by"><option value="">@lang('wardstock.nobody')</option>@foreach ($staff as $id => $n)<option value="{{ $id }}" {{ (int) old('checked_by') === (int) $id ? 'selected' : '' }}>{{ $n }}</option>@endforeach</select></div>
        <p class="ws-red" id="ws_count_err" role="alert" style="font-weight:600"></p>
        <button type="submit" class="btn btn-primary" style="min-height:46px;min-width:200px" id="ws_count_save"><i class="fas fa-save" aria-hidden="true"></i> @lang('wardstock.save_count')</button>
    </form>
    @endif
</section>
@endsection

@section('javascript')
<script>
(function () {
    var T = @json(__('wardstock.js'));
    function num(v) { v = parseFloat(String(v).replace(',', '.')); return isNaN(v) ? null : v; }
    function row(tr) {
        var n = num(tr.querySelector('input[type=number]').value), have = parseFloat(tr.dataset.have), d = n === null ? 0 : Math.round((n - have) * 100) / 100, s = tr.querySelector('.diff'), box = tr.querySelector('.ws-why');
        s.textContent = n === null || d === 0 ? (n === null ? '' : '0') : (d > 0 ? '+' : '') + d; s.className = 'diff ' + (d < 0 ? 'neg' : (d > 0 ? 'pos' : ''));
        box.style.display = d !== 0 ? '' : 'none';
        var less = box.querySelector('.less'), more = box.querySelector('.more');
        less.disabled = !(d < 0); less.style.display = d < 0 ? '' : 'none'; more.disabled = !(d > 0); more.style.display = d > 0 ? '' : 'none';
        return d;
    }
    var rows = [].slice.call(document.querySelectorAll('#ws_count tbody tr'));
    rows.forEach(row);
    var t = document.getElementById('ws_count'); if (!t) { return; }
    t.addEventListener('input', function (e) { var tr = e.target.closest('tr'); if (tr) { row(tr); } });
    document.getElementById('ws_count_form').addEventListener('submit', function (e) {
        var bad = rows.find(function (tr) { var d = row(tr); return d !== 0 && !tr.querySelector('select:not([disabled])').value; });
        if (bad) { e.preventDefault(); e.stopImmediatePropagation(); document.getElementById('ws_count_err').textContent = T.diff_reason + ' (' + bad.querySelector('.nm').textContent.trim() + ')'; bad.querySelector('select:not([disabled])').focus(); }
    }, true);
})();
</script>
@endsection
