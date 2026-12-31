@extends('layouts.app')
@section('title', __('refer.menu'))

@section('content')
@include('theatre.partials.style')
@include('referrals.style')
@php
    $R = \App\Utils\HospitalReferrals::class; $u = 'referrals/' . $r->id; $p = $r->patient; $when = $R::whenWords($r); $open = ! in_array($st, ['cancelled', 'answered'], true); $a = $r->appointment; $had = $R::arrival($r); $me = auth()->user();
    $file = $r->to_contact_id ?: optional($a)->contact_id; $likely = $mine ? null : $R::likely($r); $timed = in_array($st, ['asked', 'booked'], true);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ optional($p)->name }} <small>{{ collect([$R::who($r), $R::serviceName($r)])->filter()->implode(' · ') }}</small></h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url('referrals?tab=' . ($mine ? 'out' : 'in')) }}">&larr; @lang('refer.menu')</a></p>
    <div class="th-card" id="rf_state"><h3>@include('referrals.tag', ['here' => ! $mine])</h3>
        <p style="font-size:17px">{{ $mine ? __('refer.to_x', ['place' => $r->to_name]) : __('refer.from_x', ['place' => $r->from->name]) }}</p>
        @if ($when && $open)<p style="font-size:19px;font-weight:700">{{ $when }}{{ $r->doctor ? ' · ' . trim($r->doctor->user_full_name) : '' }}</p>@if ($st === 'asked')<p class="mc-mute">{{ __($mine ? 'refer.asked_out' : 'refer.asked_in') }}</p>@endif @endif
        @if ($r->given_note)<p>{{ $r->given_note }}</p>@endif
        @if (in_array($st, ['declined', 'cancelled'], true) && $R::why($r))<div class="th-warn">{{ $R::why($r) }}</div>@endif
        @if ($mine && $R::late($r, $st))<div class="th-warn">@lang('refer.late')</div>@endif
        <ul class="rf-steps">
            <li>{{ __('refer.step_sent', ['date' => $r->created_at->format('d/m/Y H:i'), 'who' => trim(optional($r->sender)->user_full_name)]) }}</li>
            @if ($r->received_at)<li>{{ __('refer.step_received', ['date' => $r->received_at->format('d/m/Y H:i')]) }}</li>@endif
            @if ($had)<li>{{ __('refer.step_came', ['date' => $had->format('d/m/Y H:i')]) }}</li>@endif
            @if ($r->answered_at)<li>{{ __('refer.step_answered', ['date' => $r->answered_at->format('d/m/Y H:i'), 'who' => $r->answer_by]) }}</li>@endif
        </ul>
        <div class="th-bar" style="margin:12px 0 0">
        @if ($mine)
            <a class="btn btn-default" href="{{ url('clinic/documents/' . $r->document_id) }}" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('refer.print')</a>
            @if ($open && ! $had && ($l = $R::hospitalLink($r)))<a class="btn btn-success" href="{{ $l }}" target="_blank" rel="noopener" id="rf_wa_h"><i class="fab fa-whatsapp" aria-hidden="true"></i> @lang('refer.tell_hospital')</a>@endif
            @if ($open && ! $had && ($l = $R::patientLink($r)))<a class="btn btn-default" href="{{ $l }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> @lang('refer.tell_patient')</a>@endif
            @if ($r->to_phone && ($t = \App\Utils\SpecialistGuides::dial($r->to_phone)))<a class="btn btn-default" href="tel:{{ $t }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ $r->to_phone }}</a>@endif
            @if ($open && ! $had && $R::maySend($me))<button type="button" class="btn btn-default" data-th-open="w_cancel">@lang('refer.cancel')</button>@endif
            @if ($st === 'declined' && $R::maySend($me))<a class="btn btn-primary" href="{{ url('referrals/new?contact_id=' . $r->contact_id . ($r->document->consultation_id ? '&consultation_id=' . $r->document->consultation_id : '')) }}">@lang('refer.elsewhere')</a>@endif
        @elseif ($open && $R::mayReceive($me))
            @if (! $had)
                @if ($st === 'asked' && $me->can('appointment.manage'))<a class="btn btn-primary" href="{{ url('clinic/appointments?date=' . $a->date->toDateString()) }}">@lang('refer.go_request')</a>@endif
                @if (! $timed && $r->urgency !== 'emergency')<button type="button" class="btn btn-primary" data-th-open="w_time">@lang('refer.give_time')</button>@endif
                <button type="button" class="btn btn-success" data-th-open="w_file">@lang('refer.is_here')</button>
                @if (! $r->received_at && ! $timed)<button type="button" class="btn {{ $r->urgency === 'emergency' ? 'btn-primary' : 'btn-default' }}" data-th-post="{{ url($u . '/received') }}">@lang('refer.we_wait')</button>@endif
                <button type="button" class="btn btn-default" data-th-open="w_no">@lang('refer.say_no')</button>
            @elseif ($file && $me->can('clinic_document.issue'))<a class="btn btn-success" href="{{ url('clinic/documents/create?type=counter_referral&contact_id=' . $file . '&referral_id=' . $r->id) }}" id="rf_answer">@lang('refer.write_answer')</a>@endif
            @if ($file && $me->can('patient.view'))<a class="btn btn-default" href="{{ url('patients/' . $file) }}">@lang('refer.open_file')</a>@endif
            @if ($r->patient_phone)<a class="btn btn-default" href="tel:{{ \App\Utils\SpecialistGuides::dial($r->patient_phone) }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ $r->patient_phone }}</a>@endif
            @if ($timed && $a && $a->contact_id && ($l = \App\Utils\ClinicAppointments::whatsappFor($a)))<a class="btn btn-default" href="{{ $l }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> @lang('refer.tell_patient')</a>@endif
        @endif
        </div>
        @if ($mine && $r->token && $open)<p class="mc-mute" style="margin:10px 0 0">{{ __('refer.link_h') }} <b style="letter-spacing:.08em">{{ $r->code }}</b></p>@endif
    </div>
    @if ($r->answered_at)<div class="th-card" id="rf_back"><h3>{{ __('refer.h_answer', ['place' => $r->to_name]) }}</h3>
        @if (! $read)<p class="mc-mute">@lang('refer.not_you')</p>@elseif ($r->answerDocument)@include('referrals.letter', ['doc' => $r->answerDocument])@else<p style="white-space:pre-line">{{ $r->answer }}</p><p class="mc-mute">{{ $r->answer_by }}</p>@endif</div>@endif
    <div class="th-card" id="rf_letter"><h3>@lang('hdocs.t_referral')</h3>@if ($read)@include('referrals.letter', ['doc' => $r->document])@else<p class="mc-mute">@lang('refer.not_you')</p>@endif</div>
</section>
@if ($mine && $open)
    @component('blood.partials.win', ['id' => 'w_cancel', 'title' => __('refer.cancel'), 'url' => url($u . '/cancel'), 'save' => __('refer.cancel'), 'cls' => 'btn-danger'])<p style="margin-top:0">@lang('refer.cancel_h')</p>@include('registers.partials.f', ['k' => 'reason', 'label' => __('refer.f_why'), 'need' => 1, 'max' => 300, 'pre' => 'rc'])@endcomponent
@elseif ($open && ! $had)
    @component('blood.partials.win', ['id' => 'w_no', 'title' => __('refer.say_no'), 'url' => url($u . '/decline'), 'save' => __('refer.say_no'), 'cls' => 'btn-danger'])<p style="margin-top:0">{{ __('refer.no_h', ['place' => $r->from->name]) }}</p>@include('registers.partials.f', ['k' => 'reason', 'label' => __('refer.f_why'), 'need' => 1, 'max' => 300, 'pre' => 'rn'])@endcomponent
    @component('blood.partials.win', ['id' => 'w_file', 'title' => __('refer.is_here'), 'url' => url($u . '/file'), 'save' => __('refer.go_on'), 'cls' => 'btn-success'])<p style="margin-top:0">@lang('refer.file_h')</p>@include('referrals.who')@endcomponent
    @if (! $timed)@component('blood.partials.win', ['id' => 'w_time', 'title' => __('refer.give_time'), 'url' => url($u . '/time'), 'save' => __('messages.save')])
        <div class="form-group" data-f="doctor_id"><label for="rt_doc">@lang('refer.f_doctor') *</label><select name="doctor_id" id="rt_doc" class="form-control"><option value="">@lang('blood.choose')</option>@foreach ($doctors as $id => $nm)<option value="{{ $id }}" {{ (int) $r->doctor_id === (int) $id ? 'selected' : '' }}>{{ $nm }}</option>@endforeach</select><div class="err" role="alert"></div></div>
        <div class="form-group" data-f="date"><label for="rt_date">@lang('refer.f_date') *</label><select name="date" id="rt_date" class="form-control"></select><div class="err" role="alert"></div></div>
        <div data-f="start"><div class="rf-slots" id="rt_slots" role="group" aria-label="@lang('refer.f_time')"></div><div class="err" role="alert"></div></div>
        <div style="margin-top:12px">@include('referrals.who')</div>
    @endcomponent
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var doc = document.getElementById('rt_doc'), date = document.getElementById('rt_date'), slots = document.getElementById('rt_slots'), U = @json(url($u . '/times')), n = 0, T = { none: @json(__('refer.no_hours')), pick: @json(__('blood.choose')), full: @json(__('refer.no_slot')) };
        function get(q, cb) { var me = ++n; fetch(U + '?' + q, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) { if (me === n) { cb(d); } }).catch(function () {}); }
        function days() { date.innerHTML = ''; slots.innerHTML = ''; if (!doc.value) { return; } get('doctor=' + doc.value, function (d) { [['', d.days.length ? T.pick : T.none]].concat(d.days.map(function (x) { return [x.date, x.label]; })).forEach(function (x) { var o = document.createElement('option'); o.value = x[0]; o.textContent = x[1]; date.appendChild(o); }); }); }
        function times() { slots.innerHTML = ''; if (!date.value) { return; } get('doctor=' + doc.value + '&date=' + date.value, function (d) { slots.innerHTML = ''; if (!d.slots.length) { slots.textContent = T.full; } d.slots.forEach(function (x) { var l = document.createElement('label'), i = document.createElement('input'); i.type = 'radio'; i.name = 'start'; i.value = x; l.appendChild(i); l.appendChild(document.createTextNode(x)); slots.appendChild(l); }); }); }
        doc.addEventListener('change', days); date.addEventListener('change', times); days();
    });
    </script>@endif
@endif
@include('registers.partials.js')
@endsection
