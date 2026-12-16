@extends('layouts.app')
@section('title', __('social.form_title'))

@section('content')
@include('clinic.social.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('social.form_title')
        @if($patient)<small>{{ $patient->name }}@if(optional($patient->patientDetails)->file_number) · {{ $patient->patientDetails->file_number }}@endif</small>@endif
    </h1>
</section>
<section class="content" id="so_form_page" style="max-width:980px">
@if(! $patient)
    @component('components.widget', ['class' => 'box-solid'])
        <label for="so_patient">@lang('social.find_patient')</label>
        <select id="so_patient" class="form-control" style="width:100%"></select>
    @endcomponent
@elseif($due <= 0.004)
    @component('components.widget', ['class' => 'box-solid'])
        <p style="font-size:16px"><i class="fas fa-check-circle so-green" aria-hidden="true"></i> @lang('social.nothing_owed')</p>
        <a class="btn btn-default" href="{{ url('clinic/social') }}">@lang('social.paper_back')</a>
    @endcomponent
@else
    @php
        $m = fn ($x) => '<span class="display_currency" data-currency_symbol="true">' . e((float) $x) . '</span>';
        $pd = $patient->patientDetails;
        $fill = fn ($k, $else = '') => old($k, optional($last)->$k ?: $else);
        $ticked = (array) old('reasons', optional($last)->reasons ?: []);
    @endphp
    <form method="POST" action="{{ $case ? url('clinic/social/' . $case->id) : url('clinic/social') }}" id="so_form" data-record-confirm="default">
        @csrf
        <input type="hidden" name="contact_id" value="{{ $patient->id }}">

        @component('components.widget', ['class' => 'box-solid'])
            <div class="so-figs" style="max-width:260px"><div><small>@lang('social.owed_now')</small><b class="so-red" id="so_due">{!! $m($due) !!}</b></div></div>
            <details>
                <summary style="cursor:pointer">{{ __('social.owed_detail', ['n' => $invoices->count()]) }}</summary>
                <div class="table-responsive"><table class="table table-condensed" style="margin-top:6px"><tbody>
                    @foreach($invoices as $i)
                        <tr><td>{{ @format_date($i->transaction_date) }}</td><td>{{ $i->invoice_no }}</td><td>{{ \App\Utils\ClinicCashier::describe($i) }}</td><td class="text-right">{!! $m($i->due) !!}</td></tr>
                    @endforeach
                </tbody></table></div>
            </details>
            @if($stay)<p class="so-mute" id="so_still_in" style="margin:8px 0 0"><i class="fas fa-bed" aria-hidden="true"></i> @lang('social.still_in')</p>@endif
            @if($running)<p class="so-mute" id="so_running" style="margin:8px 0 0"><i class="fas fa-info-circle" aria-hidden="true"></i> {!! __('social.running_plan', ['ref' => e($running['case']->ref_no), 'left' => $m($running['left'])]) !!}</p>@endif
        @endcomponent

        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.why_title')])
            <p class="help-block" style="margin-top:0">@lang('social.why_help')</p>
            <div class="so-chips">
                @foreach(\App\Utils\SocialHelp::REASONS as $r)
                    <label class="so-chip"><input type="checkbox" name="reasons[]" value="{{ $r }}" @checked(in_array($r, $ticked, true))> {{ __('social.r_' . $r) }}</label>
                @endforeach
            </div>
            <div class="row">
                <div class="col-sm-9 form-group"><label for="situation">@lang('social.situation')</label>
                    <textarea class="form-control" id="situation" name="situation" rows="2" maxlength="{{ \App\Utils\SocialHelp::NOTE_MAX }}" placeholder="{{ __('social.situation_ph') }}">{{ $fill('situation') }}</textarea></div>
                <div class="col-sm-3 form-group"><label for="household">@lang('social.household')</label>
                    <input type="number" class="form-control" id="household" name="household" min="1" max="99" value="{{ $fill('household') }}"></div>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.family_title')])
            <p class="help-block" style="margin-top:0">@lang('social.family_help')</p>
            <div class="row">
                <div class="col-sm-4 form-group"><label for="family_name">@lang('social.family_name') *</label>
                    <input type="text" class="form-control" id="family_name" name="family_name" maxlength="191" required value="{{ $fill('family_name', optional($pd)->next_of_kin_name) }}" data-confirm-label="@lang('social.family_title')"></div>
                <div class="col-sm-3 form-group"><label for="family_phone">@lang('social.family_phone') *</label>
                    <input type="tel" class="form-control" id="family_phone" name="family_phone" maxlength="60" required value="{{ $fill('family_phone', optional($pd)->next_of_kin_phone) }}" data-confirm-label="@lang('social.family_phone')"></div>
                <div class="col-sm-2 form-group"><label for="family_link">@lang('social.family_link')</label>
                    <input type="text" class="form-control" id="family_link" name="family_link" maxlength="100" value="{{ $fill('family_link', optional($pd)->next_of_kin_relationship) }}"></div>
                <div class="col-sm-3 form-group"><label for="family_place">@lang('social.family_place')</label>
                    <input type="text" class="form-control" id="family_place" name="family_place" maxlength="191" value="{{ $fill('family_place') }}"></div>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.ask_title')])
            <p class="help-block" style="margin-top:0">@lang('social.ask_help')</p>
            @include('clinic.social.partials.amounts', ['kr' => 'ask_reduction', 'ks' => 'ask_sponsor', 'v' => $case])
            <p class="help-block" id="so_send_help" data-send="{{ __('social.send_help') }}" data-plan="{{ __('social.agree_help') }}">@lang('social.send_help')</p>
            <div class="so-acts">
                <button type="submit" class="btn btn-primary" id="so_send" data-send="{{ __('social.send') }}" data-plan="{{ __('social.agree_plan') }}">@lang('social.send')</button>
                <a class="btn btn-default" href="{{ $case ? url('clinic/social/' . $case->id) : url('clinic/social') }}">@lang('messages.cancel')</a>
            </div>
        @endcomponent
    </form>
@endif
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('#so_patient').select2({
        ajax: { url: '{{ route('patients.search') }}', dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } },
        minimumInputLength: 1, placeholder: @json(__('lang_v1.search_patient')), width: '100%',
    }).on('select2:select', function (e) { window.location = '{{ url('clinic/social/create') }}?contact=' + encodeURIComponent(e.params.data.id); });
    // a reason is needed to ask for money, not for a payment plan alone
    var gives = false;
    function why() {
        var f = document.getElementById('situation');
        if (f) { f.setCustomValidity(gives && !f.value.trim() && !$('#so_form [name="reasons[]"]:checked').length ? @json(__('social.err_why')) : ''); }
    }
    $('#so_form').on('input change', '#situation, [name="reasons[]"]', why);
    $(document).on('so:changed', function (e, s) {
        gives = s.gives;
        why();
        var k = !s.gives && s.plan ? 'plan' : 'send';
        $('#so_send').text($('#so_send').data(k));
        $('#so_send_help').text($('#so_send_help').data(k));
    });
});
</script>
@endsection
