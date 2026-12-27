@extends('layouts.app')
@section('title', __($b ? 'theatre.edit_title' : 'theatre.book'))

@section('content')
@include('theatre.partials.style')
@php
    $S = \App\Utils\TheatreSafety::class;
    $at = $b ? $b->scheduled_at : now()->addHour()->minute(0);
    $days = collect(range(0, 60))->map(fn ($i) => today()->addDays($i)->toDateString());
    if (! $days->contains($at->toDateString())) {
        $days->prepend($at->toDateString());
    }
    $say = function ($x) {
        $c = \Carbon\Carbon::parse($x)->locale(app()->getLocale());

        return ($c->isToday() ? __('theatre.today') . ', ' : ($c->isTomorrow() ? __('medchart.tomorrow') . ', ' : '')) . $c->isoFormat('dddd D MMM YYYY');
    };
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __($b ? 'theatre.edit_title' : 'theatre.book') }}</h1></section>
<section class="content th-page" style="max-width:900px">
    <form class="th-form" id="theatre_form" autocomplete="off" data-url="{{ $b ? url('theatre/' . $b->id) : url('theatre') }}" @if ($b) data-method="PUT" @endif>
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @if (! $b && ! empty($ask))
            @if (request()->filled('ask'))<input type="hidden" name="ask_id" value="{{ $ask->id }}">@endif
            <div class="th-card" id="th_from_ask" style="background:#ecfeff;border-color:#a5f3fc"><b>{{ __('oppre.needs', ['op' => $ask->procedure_name]) }}</b> · {{ __('oppre.asked_by', ['name' => trim((string) optional($ask->by)->user_full_name) ?: '—', 'date' => $ask->asked_at->format('d/m/Y')]) }}
                @if (! $ask->procedure_id)<div class="mc-amber" style="font-weight:600">@lang('oppre.pick_listed')</div>@endif
                @if ($an_b = \App\Utils\SurgeryPlan::badge($ask))<div class="{{ $an_b[1] }}" style="font-weight:600">{{ $an_b[0] }}</div>@endif</div>
        @endif
        <div class="th-card">
            <h3>@lang('theatre.who_what')</h3>
            <div class="row" style="margin-top:10px">
                <div class="col-sm-6"><div class="form-group" data-f="contact_id"><label for="theatre_patient_id">@lang('theatre.patient') *</label>
                    @if ($b)<div class="th-op">{{ optional($b->patient)->name }} <span class="th-sub">{{ optional(optional($b->patient)->patientDetails)->file_number }}</span></div>
                    @else
                        <select name="contact_id" id="theatre_patient_id" class="form-control" style="width:100%">@if ($patient)<option value="{{ $patient->id }}" selected>{{ $patient->name }}@if (optional($patient->patientDetails)->file_number) ({{ $patient->patientDetails->file_number }})@endif</option>@endif</select>
                    @endif
                    <div class="err" role="alert"></div></div></div>
                <div class="col-sm-6"><div class="form-group" data-f="procedure_id"><label for="th_proc">@lang('theatre.operation') *</label>
                    <select name="procedure_id" id="th_proc" class="form-control select2" style="width:100%"><option value=""></option>@foreach ($procedures as $x)<option value="{{ $x->id }}" {{ $f && (int) $f->procedure_id === (int) $x->id ? 'selected' : '' }}>{{ $x->name }}</option>@endforeach</select>
                    <div class="err" role="alert"></div>
                    @if ($procedures->isEmpty())<p class="help-block text-warning">@lang('lang_v1.no_procedures_create_first') @can('theatre.manage_catalogue')<a href="{{ url('theatre-procedures') }}" target="_blank">@lang('lang_v1.procedure_catalogue')</a>@endcan</p>@endif</div></div>
                <div class="col-sm-12"><div class="form-group"><label>@lang('theatre.side')</label>
                    <div class="mc-ch" style="margin-top:2px">@foreach ($S::SIDES as $k)<label><input type="radio" name="side" value="{{ $k }}" {{ $f && $f->side === $k ? 'checked' : '' }}>{{ __('theatre.side_' . $k) }}</label>@endforeach</div></div></div>
                <div class="col-sm-12"><div class="form-group"><label for="th_diag">@lang('theatre.diagnosis')</label><input type="text" name="diagnosis" id="th_diag" class="form-control" maxlength="240" value="{{ optional($f)->diagnosis }}" placeholder="@lang('theatre.diagnosis_ph')"></div></div>
                <div class="col-sm-12"><div class="form-group" data-f="urgency" style="margin-bottom:0"><label>@lang('theatre.urgency') *</label>
                    <div class="mc-ch" style="margin-top:2px">@foreach ($S::URGENCY as $k)<label class="{{ $k === 'emergency' ? 'b' : '' }}"><input type="radio" name="urgency" value="{{ $k }}" {{ $f && $f->urgency === $k ? 'checked' : '' }}><span>{{ __('theatre.urg_' . $k) }}<small style="display:block;font-weight:400">{{ __('theatre.urg_' . $k . '_h') }}</small></span></label>@endforeach</div><div class="err" role="alert"></div></div></div>
            </div>
        </div>
        <div class="th-card">
            <h3>@lang('theatre.when_where')</h3>
            <div class="row" style="margin-top:10px">
                <div class="col-sm-5"><div class="form-group" data-f="day"><label for="th_d">@lang('theatre.day') *</label><select name="day" id="th_d" class="form-control th-at">@foreach ($days as $x)<option value="{{ $x }}" {{ $x === $at->toDateString() ? 'selected' : '' }}>{{ $say($x) }}</option>@endforeach</select><div class="err" role="alert"></div></div></div>
                <div class="col-sm-3 col-xs-6"><div class="form-group"><label for="th_h">@lang('theatre.hour') *</label><div class="mc-at" style="margin-top:0"><select name="hour" id="th_h" class="form-control th-at">@for ($i = 0; $i < 24; $i++)<option {{ $i === $at->hour ? 'selected' : '' }}>{{ sprintf('%02d', $i) }}</option>@endfor</select><b>:</b><select name="minute" class="form-control th-at" aria-label="@lang('theatre.minutes')">@foreach (array_unique([0, 15, 30, 45, $at->minute]) as $i)<option {{ $i === $at->minute ? 'selected' : '' }}>{{ sprintf('%02d', $i) }}</option>@endforeach</select></div></div></div>
                <div class="col-sm-4 col-xs-6"><div class="form-group"><label for="th_len">@lang('theatre.length')</label><select name="est_minutes" id="th_len" class="form-control"><option value="">@lang('theatre.not_said')</option>@foreach (collect([30, 45, 60, 90, 120, 180, 240, 360])->push((int) optional($b)->est_minutes)->filter()->unique()->sort() as $i)<option value="{{ $i }}" {{ (int) optional($b)->est_minutes === $i ? 'selected' : '' }}>{{ $S::minutes($i) }}</option>@endforeach</select><p class="help-block">@lang('theatre.length_h')</p></div></div>
                <div class="col-sm-5"><div class="form-group"><label for="th_room">@lang('theatre.room')</label><input type="text" name="room" id="th_room" class="form-control" maxlength="60" list="th_rooms" value="{{ $b ? $b->room : (count($rooms) === 1 ? $rooms[0] : '') }}"><datalist id="th_rooms">@foreach ($rooms as $x)<option value="{{ $x }}">@endforeach</datalist></div></div>
            </div>
            @if ($b)
                <div id="th_moved" style="display:none" class="th-askbox"><div data-f="move_reason"><b>@lang('theatre.move_why')</b>
                    <div class="mc-ch">@foreach ($S::REASONS as $k)@if ($k !== 'died')<label><input type="radio" name="move_reason" value="{{ $k }}">{{ __('theatre.x_' . $k) }}</label>@endif @endforeach</div><div class="err" role="alert"></div></div>
                    <label for="th_mn" style="margin-top:10px">@lang('theatre.move_note')</label><input type="text" name="move_note" id="th_mn" class="form-control" maxlength="240"><p style="margin:8px 0 0">@lang('theatre.move_help')</p></div>
                <p class="mc-mute">@lang('theatre.change_help')</p>
            @endif
        </div>
        <div class="th-card">
            <h3>@lang('theatre.the_team')</h3>
            <div class="row" style="margin-top:10px">
                <div class="col-sm-6"><div class="form-group"><label for="th_sur">@lang('theatre.surgeon')</label>@include('theatre.partials.staff', ['name' => 'surgeon_id', 'id' => 'th_sur', 'class' => 'select2', 'value' => optional($f)->surgeon_id, 'empty' => __('theatre.not_said')])</div></div>
                <div class="col-sm-6"><div class="form-group"><label for="th_ana">@lang('theatre.anaesthetist')</label>@include('theatre.partials.staff', ['name' => 'anaesthetist_id', 'id' => 'th_ana', 'class' => 'select2', 'value' => optional($f)->anaesthetist_id, 'empty' => __('theatre.not_said')])</div></div>
                <div class="col-sm-12"><div class="form-group"><label>@lang('theatre.anaesthesia')</label><div class="mc-ch" style="margin-top:2px">@foreach ($S::ANAESTHESIA as $k)<label><input type="radio" name="anaesthesia" value="{{ $k }}" {{ $f && $f->anaesthesia === $k ? 'checked' : '' }}>{{ __('theatre.an_' . $k) }}</label>@endforeach</div></div></div>
                <div class="col-sm-6"><div class="form-group"><label for="th_blood">@lang('theatre.blood_units')</label><select name="blood_units" id="th_blood" class="form-control"><option value="0">@lang('theatre.blood_0')</option>@for ($i = 1; $i <= 10; $i++)<option {{ (int) optional($f)->blood_units === $i ? 'selected' : '' }}>{{ $i }}</option>@endfor</select></div></div>
                <div class="col-sm-12"><div class="form-group" style="margin-bottom:0"><label for="th_pre">@lang('theatre.notes_before')</label><textarea name="preop_notes" id="th_pre" class="form-control pi-points" rows="2" maxlength="5000" placeholder="@lang('theatre.notes_before_ph')">{{ optional($f)->preop_notes }}</textarea></div></div>
            </div>
        </div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save" id="th_save">{{ $b ? __('messages.save') : __('theatre.book') }}</button><a href="{{ $b ? url('theatre/' . $b->id) : url('theatre') }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('theatre.partials.js')
@include('clinic.partials.points_js')
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    @if (! $b)
    $('#theatre_patient_id').select2({
        ajax: { url: '{{ route('patients.search') }}', dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } },
        minimumInputLength: 1, placeholder: @json(__('lang_v1.search_patient')), width: '100%',
    });
    @else
    var was = $('.th-at').map(function () { return this.value; }).get().join(' ');
    $('.th-at').on('change', function () { $('#th_moved').toggle($('.th-at').map(function () { return this.value; }).get().join(' ') !== was); });
    @endif
    // something changed after a question was asked: it is asked again
    $('#theatre_form').on('change', '.th-at, [name=room], [name=surgeon_id], [name=anaesthetist_id], [name=contact_id], [name=est_minutes]', function () { var f = document.getElementById('theatre_form'); if (f.dataset.sure) { delete f.dataset.sure; $(f).find('.th-askbox').last().hide(); $('#th_save').text(@json($b ? __('messages.save') : __('theatre.book'))); } });
});
</script>
@endsection
