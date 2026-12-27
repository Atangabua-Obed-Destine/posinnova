@extends('layouts.app')
@section('title', __('caesar.need'))

{{-- PosInnova: a caesarean is needed: why, how fast (App\Utils\CaesareanCare). $w, $anc, $mother, $c (decided before), $list, $back --}}
@section('content')
@include('theatre.partials.style')
@php
    $book = \App\Utils\TheatreSafety::mayBook();
    $was = $mother ? \App\Utils\CaesareanCare::previousWords($mother->business_id, $mother->id, optional($w)->started_at) : null;
    $speed = optional($c)->urgency ?: ($anc ? 'planned' : '');
    $pd = optional($mother)->patientDetails;
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang($anc ? 'caesar.need_plan' : 'caesar.need')</h1></section>
<section class="content th-page" id="cs_new" style="max-width:820px">
    <p class="mc-mute">@lang('caesar.new_h')</p>
    <form class="th-form" id="cs_form" autocomplete="off" data-url="{{ url('caesareans') }}">
        @if ($w)<input type="hidden" name="labour_watch_id" value="{{ $w->id }}">@endif
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card">
            @if ($mother)
                <input type="hidden" name="contact_id" value="{{ $mother->id }}">
                <div class="th-op">{{ $mother->name }} <span class="th-sub">{{ collect([optional($pd)->file_number, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null, optional($w)->ref_no ?: optional($anc)->ref_no])->filter()->implode(' · ') }}</span></div>
                @if ($was)<p class="mc-red" style="font-weight:600;margin:6px 0 0"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ $was }}</p>@endif
            @else
                <div class="form-group" data-f="contact_id" style="margin-bottom:0"><label for="cs_mother">@lang('caesar.mother') *</label><select name="contact_id" id="cs_mother" class="form-control" style="width:100%"></select><div class="err" role="alert"></div></div>
            @endif
        </div>
        <div class="th-card">
            @include('maternity.caesarean.reasons', ['c' => $c, 'id' => 'cs'])
            <div class="th-q" data-f="urgency">
                <div class="q" id="cs_uq">@lang('caesar.fast') *</div>
                <div class="mc-ch" role="radiogroup" aria-labelledby="cs_uq">
                    @foreach (['emergency', 'urgent', 'planned'] as $k)<label class="{{ $k === 'emergency' ? 'b' : '' }}"><input type="radio" name="urgency" value="{{ $k }}" {{ $speed === $k ? 'checked' : '' }}><span><b>{{ __('caesar.f_' . $k) }}</b><br><small>{{ __('caesar.f_' . $k . '_h') }}</small></span></label>@endforeach
                </div>
                <div class="err" role="alert"></div>
                <p class="mc-mute" style="margin:8px 0 0">@lang($book && $list->isNotEmpty() ? 'caesar.now_book' : 'caesar.now_call')</p>
            </div>
            @if ($list->count() > 1)
                <div class="form-group" data-f="procedure_id"><label for="cs_p">@lang('caesar.which') *</label><select name="procedure_id" id="cs_p" class="form-control"><option value="">@lang('messages.please_select')</option>
                    @foreach ($list as $p)<option value="{{ $p->id }}" {{ (int) optional(optional($c)->ask)->procedure_id === (int) $p->id || (int) optional(optional($c)->booking)->procedure_id === (int) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>@endforeach</select><div class="err" role="alert"></div></div>
            @elseif ($list->isEmpty())
                <div class="th-askbox" id="cs_no_op">@lang('caesar.no_op') @can('theatre.manage_catalogue')<a href="{{ url('theatre-procedures') }}">@lang('caesar.no_op_link')</a>@endcan</div>
            @endif
        </div>
        <div class="th-bar">
            <button type="submit" class="btn btn-success btn-lg th-save">@lang('caesar.save')</button>
            <a href="{{ $back }}" class="btn btn-default">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
@include('theatre.partials.js')
@endsection

@section('javascript')
@if (! $mother)
<script>
$(function () {
    $('#cs_mother').select2({ ajax: { url: '{{ route('patients.search') }}', dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } },
        minimumInputLength: 1, placeholder: @json(__('lang_v1.search_patient')), width: '100%' });
});
</script>
@endif
@endsection
