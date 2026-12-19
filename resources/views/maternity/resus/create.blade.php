@extends('layouts.app')
@section('title', __('resus.title_new'))
@php
    $NR = \App\Utils\NewbornResus::class;
    $born = $d ? \Carbon\Carbon::parse($d->delivery_date) : null;
    $chip = fn ($name, $value, $text, $bad = false) => '<label class="lb-chip' . ($bad ? ' bad' : '') . '"><input type="radio" name="' . $name . '" value="' . e($value) . '"' . ((string) old($name) === (string) $value ? ' checked' : '') . '><span>' . e($text) . '</span></label>';
    $time = function ($k, $btn = null) {
        return '<div class="col-xs-6 col-sm-3 form-group"><label for="rs_' . $k . '">' . e(__('resus.t_' . $k)) . '</label>'
            . '<div class="rs-t"><input type="text" inputmode="numeric" class="form-control lb-num" id="rs_' . $k . '" name="' . $k . '" value="' . e(old($k)) . '" placeholder="m:ss">'
            . ($btn ? '<button type="button" class="btn btn-default rs-stamp" data-to="rs_' . $k . '" aria-label="' . e(__('resus.stamp')) . '"><i class="fa fa-stopwatch"></i></button>' : '') . '</div></div>';
    };
    $oldHr = (array) old('hr_t', []);
@endphp

@section('content')
@include('maternity.labour.partials.style')
<style>
    .rs-clock { position: sticky; top: 0; z-index: 6; background: #0b1f3a; color: #fff; border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
    .rs-clock .big { font-size: 44px; font-weight: 800; font-variant-numeric: tabular-nums; line-height: 1; }
    .rs-clock .gm { display: inline-block; margin-left: 10px; padding: 4px 10px; border-radius: 999px; font-weight: 700; background: #12b76a; vertical-align: 10px; }
    .rs-clock .gm.late { background: #d92d20; } .rs-clock .gm.done { background: #475467; }
    .rs-steps { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; margin-top: 10px; }
    .rs-steps .btn { min-height: 54px; font-weight: 700; white-space: normal; line-height: 1.2; }
    .rs-steps .btn.done { background: #ecfdf3; border-color: #12b76a; color: #067647; }
    .rs-t { display: flex; gap: 6px; } .rs-t .btn { min-height: 44px; }
    .rs-hr td { vertical-align: middle !important; } .rs-hr input { max-width: 120px; }
    .lb-tick { font-weight: 600; display: flex; align-items: center; gap: 10px; min-height: 40px; margin: 0; } .lb-tick input { width: 22px; height: 22px; margin: 0; flex: none; }
</style>
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('resus.title_new')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">{{ optional($mother)->name }}</small></h1>
</section>
<section class="content">
    <form method="POST" action="{{ url('newborn-resus') }}" id="rs_form" autocomplete="off">
        @csrf
        @if ($d)<input type="hidden" name="delivery_record_id" value="{{ $d->id }}">@endif

        <div class="rs-clock" id="rs_clock">
            <div><span class="big" id="rs_elapsed">0:00</span><span class="gm" id="rs_gm" style="display:none"></span></div>
            <div style="margin-top:6px;opacity:.9" id="rs_born_line">@if ($born){{ __('resus.born_at', ['time' => $born->format('d/m/Y H:i')]) }}@else @lang('resus.clock_help') @endif</div>
            @if (! $d)
                <button type="button" class="btn btn-warning" id="rs_born_now" style="margin-top:8px;min-height:46px;font-weight:800"><i class="fa fa-baby"></i> @lang('resus.born_now')</button>
            @endif
            <div class="rs-steps" id="rs_steps">
                @foreach (['dried_s', 'suction_s', 'vent_s', 'hr', 'breath_s', 'compress_s', 'adrenaline_s', 'outcome_s'] as $k)
                    <button type="button" class="btn btn-default rs-step" data-step="{{ $k }}">{{ __('resus.b_' . $k) }}</button>
                @endforeach
            </div>
        </div>

        <div class="lb-sec">
            <h4><i class="fa fa-user"></i> @lang('resus.sec_who')</h4>
            @if (! $d)
                @if ($mother)
                    <input type="hidden" name="mother_contact_id" value="{{ $mother->id }}">
                    <p><b>@lang('resus.mother'):</b> {{ $mother->name }}</p>
                @else
                    <div class="form-group"><label for="rs_mother">@lang('resus.mother')</label>
                        <select name="mother_contact_id" id="rs_mother" class="form-control" style="width:100%" required></select></div>
                @endif
                <div class="form-group"><label for="rs_born_at">@lang('resus.f_born_at')</label>
                    <input type="datetime-local" class="form-control" style="max-width:260px" id="rs_born_at" name="born_at" value="{{ old('born_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(2)->format('Y-m-d\TH:i') }}" required></div>
            @else
                <p><b>@lang('resus.mother'):</b> {{ optional($mother)->name }} · {{ $d->ref_no }} · {{ $born->format('d/m/Y H:i') }}</p>
            @endif
            <div class="row">
                <div class="col-sm-6 form-group"><label for="rs_by">@lang('resus.f_done_by')</label>
                    <select name="done_by" id="rs_by" class="form-control" required>
                        <option value="">—</option>
                        @foreach ($staff as $id => $name)<option value="{{ $id }}" @if ((int) old('done_by', auth()->id()) === (int) $id) selected @endif>{{ $name }}</option>@endforeach
                    </select></div>
                <div class="col-sm-6 form-group"><label for="rs_helpers">@lang('resus.f_helpers')</label>
                    <input type="text" class="form-control" id="rs_helpers" name="helpers" maxlength="190" value="{{ old('helpers') }}"></div>
            </div>
            <label class="lb-tick"><input type="checkbox" name="meconium" value="1" @if (old('meconium')) checked @endif> @lang('resus.f_meconium')</label>
        </div>

        <div class="lb-sec">
            <h4><i class="fa fa-stopwatch"></i> @lang('resus.sec_steps')</h4>
            <p class="text-muted" style="margin-top:-6px">@lang('resus.sec_steps_help')</p>
            <div class="row">{!! $time('dried_s', true) !!}{!! $time('suction_s', true) !!}{!! $time('vent_s', true) !!}{!! $time('breath_s', true) !!}</div>
            <div class="row">
                <div class="col-xs-6 col-sm-3 form-group"><label for="rs_vent_min">@lang('resus.f_vent_min')</label>
                    <input type="text" inputmode="numeric" class="form-control lb-num" id="rs_vent_min" name="vent_min" value="{{ old('vent_min') }}"></div>
                {!! $time('compress_s', true) !!}{!! $time('adrenaline_s', true) !!}
                <div class="col-xs-6 col-sm-3 form-group"><label for="rs_adr">@lang('resus.f_adrenaline_dose')</label>
                    <input type="text" class="form-control" id="rs_adr" name="adrenaline_dose" maxlength="40" value="{{ old('adrenaline_dose') }}" placeholder="0.1 ml/kg 1:10 000"></div>
            </div>
            <label class="lb-tick"><input type="checkbox" name="oxygen" value="1" @if (old('oxygen')) checked @endif> @lang('resus.f_oxygen')</label>
            <h4 style="margin-top:14px">@lang('resus.sec_hr')</h4>
            <table class="table table-condensed rs-hr" id="rs_hr">
                <thead><tr><th>@lang('resus.t_hr_time')</th><th>@lang('resus.t_hr_bpm')</th></tr></thead>
                <tbody>
                @for ($i = 0; $i < 5; $i++)
                    <tr><td><input type="text" inputmode="numeric" class="form-control" name="hr_t[{{ $i }}]" value="{{ $oldHr[$i] ?? '' }}" placeholder="m:ss" aria-label="@lang('resus.t_hr_time')"></td>
                        <td><input type="text" inputmode="numeric" class="form-control" name="hr_v[{{ $i }}]" value="{{ ((array) old('hr_v', []))[$i] ?? '' }}" placeholder="/min" aria-label="@lang('resus.t_hr_bpm')"></td></tr>
                @endfor
                </tbody>
            </table>
            <p class="help-block">@lang('resus.hr_help')</p>
        </div>

        <div class="lb-sec">
            <h4><i class="fa fa-flag-checkered"></i> @lang('resus.sec_outcome')</h4>
            <div class="row">
                @foreach (['apgar_1', 'apgar_5', 'apgar_10'] as $k)
                    <div class="col-xs-4 col-sm-2 form-group"><label for="rs_{{ $k }}">@lang('resus.f_' . $k)</label>
                        <input type="text" inputmode="numeric" class="form-control lb-num" id="rs_{{ $k }}" name="{{ $k }}" value="{{ old($k) }}"></div>
                @endforeach
            </div>
            <div class="form-group"><label>@lang('resus.f_outcome')</label>
                <div class="lb-chips" role="radiogroup" id="rs_outcome">
                    @foreach ($NR::OUTCOMES as $o){!! $chip('outcome', $o, __('resus.o_' . $o), $o === 'died') !!}@endforeach
                </div></div>
            <div class="row">{!! $time('outcome_s', true) !!}</div>
            <div class="form-group" id="rs_hr_ever_box"><label>@lang('resus.f_hr_ever')</label>
                <div class="lb-chips" role="radiogroup">{!! $chip('hr_ever', 'yes', __('resus.hr_ever_yes')) !!}{!! $chip('hr_ever', 'no', __('resus.hr_ever_no'), true) !!}</div>
                <p class="help-block">@lang('resus.f_hr_ever_h')</p></div>
            <div class="form-group"><label for="rs_note">@lang('resus.f_note')</label>
                <textarea class="form-control" id="rs_note" name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></div>
        </div>

        <div class="lb-save"><button type="submit" class="btn btn-success" id="rs_save"><i class="fa fa-check"></i> @lang('resus.save')</button></div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    var born = {!! json_encode($born ? $born->getTimestamp() * 1000 : null) !!};
    var fmt = function (s) { s = Math.max(0, Math.round(s)); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); };
    var since = function () { return born ? (Date.now() - born) / 1000 : null; };
    var running = born && since() < 3600;
    function tick() {
        var s = since();
        if (!running || s === null) { $('#rs_elapsed').text(s !== null && s >= 3600 ? '60:00+' : '0:00'); return; }
        $('#rs_elapsed').text(fmt(s));
        var vent = $('#rs_vent_s').val();
        if (vent) { $('#rs_gm').show().attr('class', 'gm done').text({!! json_encode(__('resus.gm_started')) !!} + ' ' + vent); }
        else if (s <= 60) { $('#rs_gm').show().attr('class', 'gm').text({!! json_encode(__('resus.gm_left')) !!}.replace(':n', Math.ceil(60 - s))); }
        else { $('#rs_gm').show().attr('class', 'gm late').text({!! json_encode(__('resus.gm_past')) !!}); }
    }
    setInterval(tick, 500); tick();
    $('#rs_form').on('input change', 'input', tick); // a time typed by hand shows at once
    $('#rs_born_now').on('click', function () {
        born = Date.now(); running = true;
        var d = new Date(), p = function (n) { return ('0' + n).slice(-2); };
        $('#rs_born_at').val(d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes()));
        $('#rs_born_line').text({!! json_encode(__('resus.born_at', ['time' => ''])) !!} + p(d.getHours()) + ':' + p(d.getMinutes()));
        $(this).hide(); tick();
    });
    // the birth time typed by hand starts the clock from it
    $('#rs_born_at').on('change', function () { var t = Date.parse(this.value); if (!isNaN(t)) { born = t; running = since() < 3600 && since() >= 0; tick(); } });
    function stamp(id) { var s = since(); if (s === null || s < 0) { alert({!! json_encode(__('resus.no_clock')) !!}); return false; } $('#' + id).val(fmt(s)).trigger('change'); return true; }
    $('.rs-stamp').on('click', function () { stamp($(this).attr('data-to')); });
    $('.rs-step').on('click', function () {
        var k = $(this).attr('data-step');
        if (k === 'hr') {
            var s = since(); if (s === null || s < 0) { alert({!! json_encode(__('resus.no_clock')) !!}); return; }
            var bpm = prompt({!! json_encode(__('resus.ask_bpm')) !!}); if (bpm === null || bpm === '') { return; }
            var row = $('#rs_hr tbody tr').filter(function () { return !$(this).find('input').first().val(); }).first();
            row.find('input').eq(0).val(fmt(s)); row.find('input').eq(1).val(bpm);
        } else if (!stamp('rs_' + k)) { return; }
        $(this).addClass('done');
        if (k === 'outcome_s') { $('html,body').animate({ scrollTop: $('#rs_outcome').offset().top - 80 }, 200); }
    });
    function sync() { var o = $('input[name=outcome]:checked').val(); $('#rs_hr_ever_box').toggle(o === 'died' || !!$('input[name=hr_ever]:checked').val()); }
    $('input[name=outcome]').on('change click', function () { setTimeout(sync, 0); }); sync();
    @if (! $d && ! $mother)
    $('#rs_mother').select2({ ajax: { url: '{{ route('patients.search') }}', dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } },
        minimumInputLength: 1, placeholder: {!! json_encode(__('lang_v1.search_patient')) !!}, width: '100%' });
    @endif
    @include('maternity.labour.partials.chips_js')
});
</script>
@endsection
