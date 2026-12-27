@extends('layouts.app')
@section('title', __('labour.start_title'))

@section('content')
@include('maternity.labour.partials.style')
@php
    $rh = $anc && $anc->blood_group_mother && str_contains($anc->blood_group_mother, '-') ? __('labour.rh_neg', ['group' => $anc->blood_group_mother]) : null;
    $memb = old('membranes', 'no');
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('labour.start_title')</h1>
</section>
<section class="content">
    <p class="text-muted">@lang('labour.start_help')</p>
    <form method="POST" action="{{ url('labour') }}" id="lbr_start_form" autocomplete="off">
        @csrf
        <div class="lb-sec">
            <div class="form-group">
                <label for="lbr_mother">@lang('labour.f_mother') *</label>
                @if ($mother)
                    <input type="hidden" name="contact_id" value="{{ $mother->id }}">
                    <p class="form-control-static" style="font-size:17px"><b>{{ $mother->name }}</b>
                        @if (optional($mother->patientDetails)->file_number)<small class="text-muted">{{ $mother->patientDetails->file_number }}</small>@endif</p>
                @else
                    <select name="contact_id" id="lbr_mother" class="form-control" required style="width:100%"></select>
                @endif
                @if ($anc)<p class="help-block">{{ __('labour.from_anc', ['ref' => $anc->ref_no]) }}</p>@endif
                @if ($mother && ($cs_was = \App\Utils\CaesareanCare::previousWords($mother->business_id, $mother->id)))<p class="lb-bad" id="lbr_cs_before"><i class="fa fa-exclamation-triangle"></i> {{ $cs_was }} @lang('caesar.previous_h')</p>@endif
            </div>
            <div class="row">
                <div class="col-xs-4 form-group">
                    <label for="lbr_g">@lang('labour.f_gravida')</label>
                    <input type="number" inputmode="numeric" min="1" max="25" class="form-control lb-num" id="lbr_g" name="gravida" value="{{ old('gravida', optional($anc)->gravida) }}">
                </div>
                <div class="col-xs-4 form-group">
                    <label for="lbr_p">@lang('labour.f_para')</label>
                    <input type="number" inputmode="numeric" min="0" max="25" class="form-control lb-num" id="lbr_p" name="para" value="{{ old('para', optional($anc)->para) }}">
                </div>
                <div class="col-xs-4 form-group">
                    <label for="lbr_wk">@lang('labour.f_gest_weeks')</label>
                    <input type="number" inputmode="numeric" min="20" max="45" class="form-control lb-num" id="lbr_wk" name="gest_weeks" value="{{ old('gest_weeks', $weeks && $weeks >= 20 && $weeks <= 45 ? $weeks : null) }}">
                </div>
            </div>
            <div class="form-group">
                <label for="lbr_started">@lang('labour.f_started_at')</label>
                <input type="datetime-local" class="form-control" style="max-width:260px" id="lbr_started" name="started_at" value="{{ old('started_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(2)->format('Y-m-d\TH:i') }}">
                <p class="help-block">@lang('labour.f_started_help')</p>
            </div>
            <div class="form-group">
                <label>@lang('labour.f_membranes')</label>
                <div class="lb-chips" role="radiogroup">
                    <label class="lb-chip"><input type="radio" name="membranes" value="no" @if ($memb !== 'yes') checked @endif><span>@lang('labour.membranes_intact')</span></label>
                    <label class="lb-chip"><input type="radio" name="membranes" value="yes" @if ($memb === 'yes') checked @endif><span>@lang('labour.membranes_broken')</span></label>
                </div>
            </div>
            <div class="form-group" id="lbr_memb_at" @if ($memb !== 'yes') style="display:none" @endif>
                <label for="lbr_memb_time">@lang('labour.f_membranes_at')</label>
                <input type="datetime-local" class="form-control" style="max-width:260px" id="lbr_memb_time" name="membranes_at" value="{{ old('membranes_at') }}" max="{{ now()->addMinutes(2)->format('Y-m-d\TH:i') }}">
            </div>
            <div class="form-group">
                <label for="lbr_risks">@lang('labour.f_risks')</label>
                <input type="text" class="form-control" id="lbr_risks" name="risks" maxlength="255" placeholder="@lang('labour.f_risks_ph')" value="{{ old('risks', $rh) }}">
            </div>
            <div class="form-group">
                <label for="lbr_doctor">@lang('labour.f_doctor')</label>
                <select class="form-control" id="lbr_doctor" name="doctor_id" style="max-width:360px">
                    <option value="">@lang('labour.doctor_any')</option>
                    @foreach ($doctors as $id => $name)<option value="{{ $id }}" @if ((string) old('doctor_id') === (string) $id) selected @endif>{{ $name }}</option>@endforeach
                </select>
            </div>
        </div>

        <h4 style="margin:18px 0 4px">@lang('labour.first_exam')</h4>
        <p class="text-muted">@lang('labour.first_exam_help')</p>
        @include('maternity.labour.partials.fields', ['last' => null, 've' => null])

        <div class="lb-save">
            <button type="submit" class="btn btn-primary" id="lbr_start_save"><i class="fa fa-check"></i> @lang('labour.start')</button>
            <a href="{{ url('labour') }}" class="btn btn-default">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    @if (! $mother)
    $('#lbr_mother').select2({
        ajax: {
            url: '{{ route('patients.search') }}', dataType: 'json', delay: 250,
            data: function (params) { return { q: params.term }; },
            processResults: function (data) { return { results: data.results }; },
        },
        minimumInputLength: 1, placeholder: @json(__('lang_v1.search_patient')), width: '100%',
    });
    @endif
    $('input[name=membranes]').on('change', function () { $('#lbr_memb_at').toggle(this.value === 'yes' && this.checked); });
    @include('maternity.labour.partials.chips_js')
});
</script>
@endsection
