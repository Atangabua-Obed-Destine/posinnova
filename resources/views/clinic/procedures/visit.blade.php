@extends('layouts.app')
@section('title', __('procedures.v_title'))

{{--
    PosInnova: a procedure without a consultation: the doctor's short page (VisitProcedureController). What was asked at the
    front desk (done / not done), what else was done, what was found. Saving finishes the visit; a consultation fee billed
    at check-in and not paid comes off the bill.
--}}
@php
    $vp_open = $visit->status === 'open' && in_array($visit->queue_status, ['waiting', 'with_doctor', 'no_show'], true);
    $vp_token = old('vp_token') ?: \Illuminate\Support\Str::random(40);
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('procedures.v_title')</h1>
</section>
<section class="content" id="vp_page">
    @include('clinic.procedures.partials.who')

    @if ($fee)
        <div class="vp-note {{ $fee['kept'] ? 'is-kept' : 'is-off' }}" id="vp_fee">
            <i class="fas {{ $fee['kept'] ? 'fa-info-circle' : 'fa-check-circle' }}" aria-hidden="true"></i>
            {{ $fee['kept'] ? __('procedures.v_fee_kept', ['amount' => app(\App\Utils\Util::class)->num_f($fee['amount'], true), 'why' => $fee['kept']])
                : __('procedures.v_fee_off', ['amount' => app(\App\Utils\Util::class)->num_f($fee['amount'], true)]) }}
        </div>
    @endif
    @if (! $vp_open)
        <div class="vp-note" id="vp_finished"><i class="fas fa-info-circle" aria-hidden="true"></i> @lang('procedures.v_done_visit')</div>
    @endif

    <form method="POST" action="{{ url('visits/'.$visit->id.'/procedure') }}" id="vp_form">
        @csrf
        <input type="hidden" name="vp_token" value="{{ $vp_token }}">
        @if ($late)
            <div class="vp-note" id="vp_late">
                <i class="fas fa-history" aria-hidden="true"></i>
                {{ __('clinic.late_text', ['day' => \Carbon\Carbon::parse($late['day'])->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY')]) }}
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:6px">
                    <label for="seen_at" style="margin:0">@lang('procedures.v_at')</label>
                    <input type="datetime-local" name="seen_at" id="seen_at" class="form-control" style="max-width:16em" value="{{ old('seen_at', $late['at']->format('Y-m-d\TH:i')) }}" min="{{ $late['min'] }}" max="{{ $late['max'] }}" required>
                </div>
            </div>
        @endif

        @if ($booked->isNotEmpty())
            @include('clinic.procedures.partials.booked', ['bk_rows' => $booked, 'bk_default' => 'done'])
        @endif
        @include('clinic.procedures.partials.box', ['pb_consultation' => null, 'pb_mode' => 'add', 'pb_visit' => $visit,
            'pb_title' => $booked->isNotEmpty() ? __('procedures.v_more_also') : __('procedures.v_more')])
        @include('clinic.partials.patient_price')

        <div class="vp-acts">
            <button type="submit" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold" id="vp_save"><i class="fas fa-check"></i> @lang('procedures.v_save')</button>
            @if ($vp_open && $visit->queue_status !== 'no_show')
                <a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'create'], ['visit_id' => $visit->id]) }}" class="tw-dw-btn tw-dw-btn-outline" id="vp_consult"><i class="fas fa-stethoscope"></i> @lang('procedures.v_consult')</a>
            @endif
            @can('visit.view')<a href="{{ url('visits/'.$visit->id) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>@endcan
        </div>
    </form>
    @if ($can_go_back)
        <form method="POST" action="{{ url('clinic/queue/'.$visit->id.'/uncall') }}" id="vp_uncall" class="vp-back">
            @csrf
            <button type="submit" class="btn btn-default"><i class="fas fa-undo"></i> @lang('visitfee.uncall')</button>
            <span class="text-muted small">@lang('visitfee.uncall_help')</span>
        </form>
    @endif
</section>
@include('clinic.procedures.partials.page_css')
@endsection

@section('javascript')
@include('clinic.partials.points_js')
<script>
(function () {
    var f = document.getElementById('vp_form'), b = document.getElementById('vp_save');
    f.addEventListener('submit', function () { setTimeout(function () { b.disabled = true; }, 0); });
    window.addEventListener('pageshow', function () { b.disabled = false; });
})();
</script>
@endsection
