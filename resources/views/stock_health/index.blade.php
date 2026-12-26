{{-- PosInnova: "Check and fix the stock" of a business (App\Utils\StockHealth); the platform's administrators open it for any business ($business). --}}
@extends('layouts.app')
@section('title', __('stockbook.h_title'))

@section('content')
@if($business)
    @include('superadmin::layouts.nav')
@endif
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('stockbook.h_title') @if($business)<small>{{ $business->name }}</small>@endif</h1>
    <p class="text-muted sh-lead">@lang('stockbook.h_lead')</p>
</section>

<section class="content sh" id="sh" data-base="{{ $base }}">
    <div class="sh-bar no-print">
        @if(count($places) > 1)
            <label class="sr-only" for="sh_place">@lang('purchase.business_location')</label>
            <select id="sh_place" class="form-control">
                <option value="">@lang('stockbook.h_all_places')</option>
                @foreach($places as $id => $name)
                    <option value="{{ $id }}" @selected($at === $id)>{{ $name }}</option>
                @endforeach
            </select>
        @endif
        <button type="button" class="btn btn-default" id="sh_again"><i class="fas fa-sync-alt" aria-hidden="true"></i> @lang('stockbook.h_again')</button>
        @if($business)
            <a class="btn btn-default" href="{{ url('/superadmin/stock-check') }}">@lang('stockbook.s_back')</a>
        @endif
    </div>
    <div id="sh_said" class="sh-card sh-said" role="status" hidden></div>
    <div id="sh_wait" class="sh-card sh-wait" role="status">
        <i class="fas fa-spinner fa-spin" aria-hidden="true"></i>
        <span><b id="sh_wait_t">@lang('stockbook.h_checking')</b><small>@lang('stockbook.h_slow')</small></span>
    </div>
    <div id="sh_result"></div>
</section>
@include('stock_health.style')
@endsection

@section('javascript')
@include('stock_health.script')
@php
    $words = ['ask' => __('stockbook.h_ask'), 'checking' => __('stockbook.h_checking'), 'step' => __('stockbook.h_step'), 'error' => __('stockbook.h_error'), 'count_first' => __('pstk.e_counted')];
@endphp
<script type="text/javascript">
$(document).ready(function () {
    var base = $('#sh').data('base'), sure = [], busy = false, T = @json($words);

    function wait(on, text) {
        busy = on;
        $('#sh_wait_t').text(text || T.checking);
        $('#sh_wait').prop('hidden', !on);
        $('#sh_again, #sh_place').prop('disabled', on);
    }
    function said(text, good) { $('#sh_said').prop('hidden', !text).toggleClass('sh-good', !!good).text(text || ''); }

    function check() {
        if (busy) { return; }
        wait(true);
        $('#sh_result').attr('aria-busy', 'true').css('opacity', .5);
        $.ajax({url: base + '/run', data: {location_id: $('#sh_place').val() || ''}, dataType: 'json'}).done(function (r) {
            sure = r.sure;
            $('#sh_result').html(r.html);
        }).fail(function () { said(T.error); }).always(function () {
            wait(false);
            $('#sh_result').removeAttr('aria-busy').css('opacity', '');
        });
    }

    $('#sh_again').on('click', function () { said(''); check(); });
    $('#sh_place').on('change', function () { said(''); check(); });

    $(document).on('click', '#sh_fix', function () {
        if (busy) { return; }
        swal({title: LANG.sure, text: $(this).data('say'), icon: 'warning', buttons: [LANG.cancel, 'OK']}).then(function (ok) {
            if (!ok || busy) { return; }
            wait(true, shText(T.step, {of: sure.length, n: 0}));
            $('#sh_fix').prop('disabled', true);
            shFix(base + '/fix', sure, function (n) { $('#sh_wait_t').text(shText(T.step, {of: sure.length, n: n})); }).then(function (t) {
                busy = false;
                said(shSay(t), !t.counting && !t.failed && !t.stopped);
                check();
            });
        });
    });

    // counted on the shelf
    $(document).on('submit', '.sh-count', function (e) {
        e.preventDefault();
        var $f = $(this), n = $.trim($f.find('[name=counted]').val());
        if (n === '') {
            $f.find('[name=counted]').focus();
            toastr.error(T.count_first);
            return;
        }
        swal({title: LANG.sure, text: shText(T.ask, {name: $f.data('name'), place: $f.data('place'), was: $f.data('was'), n: n}), icon: 'warning', buttons: [LANG.cancel, 'OK']}).then(function (ok) {
            if (!ok) { return; }
            var $b = $f.find('button').prop('disabled', true);
            $.ajax({url: base + '/count', method: 'POST', dataType: 'json', data: $f.serialize()}).done(function (r) {
                if (!r.success) {
                    toastr.error(r.msg);
                    $b.prop('disabled', false);
                    return;
                }
                $f.closest('.sh-row').addClass('sh-row-done').find('.sh-figs').html($('<b></b>').text(' ' + r.msg).prepend('<i class="fas fa-check-circle" aria-hidden="true"></i>'));
                $f.remove();
            }).fail(function () { toastr.error(T.error); $b.prop('disabled', false); });
        });
    });

    check();
});
</script>
@endsection
