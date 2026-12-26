{{-- PosInnova: the stock of every business, for the platform's administrators (App\Utils\StockHealth). Checked one after the other when the page opens. --}}
@extends('layouts.app')
@section('title', __('stockbook.s_title'))

@section('content')
@include('superadmin::layouts.nav')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('stockbook.s_title')</h1>
    <p class="text-muted sh-lead">@lang('stockbook.s_lead')</p>
</section>
<section class="content sh">
    <div class="sh-bar"><button type="button" class="btn btn-default" id="shb_again" disabled><i class="fas fa-sync-alt" aria-hidden="true"></i> @lang('stockbook.h_again')</button></div>
    <div class="sh-card" id="shb">
        <p id="shb_sum" role="status" class="sh-when"></p>
        @foreach($rows as $b)
            <div class="sh-row" data-id="{{ $b->id }}" data-name="{{ $b->name }}">
                <div class="sh-name"><b>{{ $b->name }}</b><small class="shb-n"></small></div>
                <div class="shb-say"><span class="text-muted">@lang('stockbook.s_waits')</span></div>
                <div class="shb-do">
                    <button type="button" class="btn btn-primary btn-sm shb-fix" style="display:none"></button>
                    <a class="btn btn-default btn-sm" href="{{ url('/superadmin/stock-check/'.$b->id) }}">@lang('stockbook.s_open')</a>
                </div>
            </div>
        @endforeach
    </div>
</section>
@include('stock_health.style')
<style>
    .shb-say{flex:1 1 220px;display:flex;flex-wrap:wrap;gap:6px}
    .shb-do{flex:0 0 auto;margin-left:auto}
    .shb-pill{border-radius:999px;padding:3px 10px;font-size:12.5px;font-weight:600;background:#f2f4f7;color:#344054}
    .shb-pill.ok{background:#ecfdf3;color:#05603a}
    .shb-pill.fix{background:#e8f1fd;color:#164a93}
    .shb-pill.count{background:#fff4de;color:#7a4b00}
    .shb-pill.bad{background:#fef3f2;color:#a32017}
</style>
@endsection

@section('javascript')
@include('stock_health.script')
@php
    $words = ['step' => __('stockbook.h_step')];
    foreach (['right', 'none', 'fix', 'count', 'below', 'products', 'error', 'checking', 'fix_btn', 'ask', 'sum', 'sum_ok'] as $k) {
        $words[$k] = __('stockbook.s_'.$k);
    }
@endphp
<script type="text/javascript">
$(document).ready(function () {
    var base = @json(url('/superadmin/stock-check')), running = false, T = @json($words);
    function pill(cls, text) { return $('<span class="shb-pill"></span>').addClass(cls).text(text); }

    function look($r) {
        $r.find('.shb-fix').hide();
        $r.find('.shb-say').html($('<span class="text-muted"></span>').text(T.checking));
        return $.ajax({url: base + '/' + $r.data('id') + '/run', data: {short: 1}, dataType: 'json'}).done(function (r) {
            var $s = $r.find('.shb-say').empty();
            $r.data('sure', r.sure).data('bad', r.sure.length + r.count + r.below);
            $r.find('.shb-n').text(shText(T.products, {n: r.products}));
            if (!r.products) { $s.append(pill('', T.none)); } else if (!r.sure.length && !r.count && !r.below) { $s.append(pill('ok', T.right)); }
            if (r.sure.length) {
                $s.append(pill('fix', shText(T.fix, {n: r.sure.length})));
                $r.find('.shb-fix').text(shText(T.fix_btn, {n: r.sure.length})).prop('disabled', false).show();
            }
            if (r.count) { $s.append(pill('count', shText(T.count, {n: r.count}))); }
            if (r.below) { $s.append(pill('count', shText(T.below, {n: r.below}))); }
        }).fail(function () { $r.data('bad', 1).find('.shb-say').empty().append(pill('bad', T.error)); });
    }

    function sum() {
        var bad = $('#shb .sh-row').filter(function () { return $(this).data('bad') > 0; }).length;
        $('#shb_sum').text(bad ? shText(T.sum, {n: bad}) : T.sum_ok);
    }

    function all() {
        if (running) { return; }
        running = true;
        $('#shb_again').prop('disabled', true);
        $('#shb_sum').text(T.checking);
        var rows = $('#shb .sh-row').toArray();
        (function next(i) {
            if (i >= rows.length) {
                running = false;
                $('#shb_again').prop('disabled', false);
                sum();
                // the ones with something to look at first
                $('#shb .sh-row').filter(function () { return $(this).data('bad') > 0; }).insertAfter('#shb_sum');
                return;
            }
            look($(rows[i])).always(function () { next(i + 1); });
        })(0);
    }

    $('#shb_again').on('click', all);
    $(document).on('click', '.shb-fix', function () {
        var $b = $(this), $r = $b.closest('.sh-row'), items = $r.data('sure') || [];
        swal({title: LANG.sure, text: shText(T.ask, {n: items.length, name: $r.data('name')}), icon: 'warning', buttons: [LANG.cancel, 'OK']}).then(function (ok) {
            if (!ok) { return; }
            $b.prop('disabled', true);
            shFix(base + '/' + $r.data('id') + '/fix', items, function (n) { $r.find('.shb-say').text(shText(T.step, {n: n, of: items.length})); }).then(function (t) {
                toastr[t.counting || t.failed || t.stopped ? 'warning' : 'success']($('<i></i>').text($r.data('name') + ': ' + shSay(t)).html());
                look($r).always(sum);
            });
        });
    });

    all();
});
</script>
@endsection
