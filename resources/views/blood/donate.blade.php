@extends('layouts.app')
@section('title', __('blood.donor_comes'))

@section('content')
@include('theatre.partials.style')
@php $B = \App\Utils\BloodBank::class; $f = fn ($k, $mode = 'decimal', $unit = '') => '<div class="col-xs-6 col-sm-4"><div class="form-group" data-f="' . $k . '"><label for="dn_' . $k . '">' . e(__('blood.f_' . $k)) . ($unit ? ' (' . $unit . ')' : '') . '</label><input type="text" inputmode="' . $mode . '" class="form-control" name="' . $k . '" id="dn_' . $k . '" maxlength="6"><div class="err" role="alert"></div></div></div>'; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.donor_comes')</h1></section>
<section class="content th-page" style="max-width:860px">
    <form class="th-form" id="bl_donate_form" autocomplete="off" data-url="{{ url('blood-bank/donate') }}">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card"><h3><span class="th-dot on">1</span> @lang('blood.who_gives')</h3>
            @if ($donor)<input type="hidden" name="donor_id" value="{{ $donor->id }}"><div class="th-op" style="margin-top:8px">{{ $donor->name }} @if ($donor->blood_group)<span class="bl-g">{{ $donor->blood_group }}</span>@endif <span class="th-sub">{{ collect([$donor->phone, $donor->age !== null ? __('theatre.p_age', ['n' => $donor->age]) : null])->filter()->implode(' · ') }}</span> <a class="btn btn-default btn-sm" href="{{ url('blood-bank/donate' . ($patient ? '?for=' . $patient->id : '')) }}">@lang('blood.someone_else')</a></div>
                @php [$can, $from, $why] = $B::canGive($donor); @endphp
                @if ($can !== 'ok')<div class="th-warn" style="margin:10px 0 0">{{ $can === 'never' ? __('blood.fit_never') : __('blood.from_day', ['date' => $from->format('d/m/Y')]) }}. {{ $why }}</div>@endif
            @else
                <div class="form-group" style="margin-top:10px"><label for="dn_find">@lang('blood.came_before')</label><select id="dn_find" class="form-control" style="width:100%"></select></div>
                <div class="row">
                    <div class="col-sm-8"><div class="form-group" data-f="name"><label for="dn_name">@lang('blood.f_name') *</label><input type="text" class="form-control" name="name" id="dn_name" maxlength="140"><div class="err" role="alert"></div></div></div>
                    <div class="col-sm-4"><div class="form-group"><label for="dn_phone">@lang('blood.f_phone')</label><input type="tel" class="form-control" name="phone" id="dn_phone" maxlength="30"></div></div>
                </div>
            @endif
            <div class="row">
                @if (! $donor || ! $donor->sex)<div class="col-sm-4 col-xs-7"><div class="form-group" data-f="sex"><label>@lang('blood.f_sex') *</label><div class="mc-ch" style="margin-top:2px"><label><input type="radio" name="sex" value="M">@lang('blood.man')</label><label><input type="radio" name="sex" value="F">@lang('blood.woman')</label></div><div class="err" role="alert"></div></div></div>@else<input type="hidden" name="sex" value="{{ $donor->sex }}">@endif
                @if (! $donor || $donor->age === null)<div class="col-sm-3 col-xs-5"><div class="form-group" data-f="age"><label for="dn_age">@lang('blood.f_age') *</label><input type="text" inputmode="numeric" class="form-control" name="age" id="dn_age" maxlength="2"><div class="err" role="alert"></div></div></div>@endif
                @if (! $donor)
                    <div class="col-sm-5"><div class="form-group"><label for="dn_addr">@lang('blood.f_address')</label><input type="text" class="form-control" name="address" id="dn_addr" maxlength="180"></div></div>
                @endif
            </div>
            <div class="form-group" data-f="kind"><label>@lang('blood.q_kind') *</label><div class="mc-ch" style="margin-top:2px"><label><input type="radio" name="kind" value="family" {{ $patient ? 'checked' : '' }}>@lang('blood.kind_family')</label><label><input type="radio" name="kind" value="free">@lang('blood.kind_free')</label></div><div class="err" role="alert"></div></div>
            <div data-if="kind=family" style="{{ $patient ? '' : 'display:none' }}"><div class="form-group" data-f="for_contact_id" style="margin-bottom:0"><label for="dn_for">@lang('blood.for_patient') *</label><select name="for_contact_id" id="dn_for" class="form-control" style="width:100%">@if ($patient)<option value="{{ $patient->id }}" selected>{{ $patient->name }}</option>@endif</select><div class="err" role="alert"></div></div></div>
        </div>
        <div class="th-card"><h3><span class="th-dot on">2</span> @lang('blood.questions')</h3><p class="mc-mute">@lang('blood.questions_h')</p>
            @foreach (array_keys($B::QUESTIONS) as $k)
                @if ($k === 'pregnant')<div data-if="sex=F" style="display:none">@endif
                @include('blood.partials.yesno', ['name' => 'q[' . $k . ']', 'f' => 'q_' . $k, 'q' => __('blood.q_' . $k), 'good' => 'no'])
                @if ($k === 'pregnant')</div>@endif
            @endforeach
        </div>
        <div class="th-card"><h3><span class="th-dot on">3</span> @lang('blood.measures')</h3><p class="mc-mute">@lang('blood.measures_h')</p>
            <div class="row">{!! $f('weight', 'decimal', 'kg') . $f('hb', 'decimal', 'g/dl') . $f('temperature', 'decimal', '°C') . $f('bp_systolic', 'numeric') . $f('bp_diastolic', 'numeric') . $f('pulse', 'numeric') !!}</div>
        </div>
        <div class="th-card"><h3><span class="th-dot on">4</span> @lang('blood.decision')</h3>
            <div class="form-group" data-f="decision"><div class="mc-ch"><label class="g"><input type="radio" name="decision" value="give">@lang('blood.gives')</label><label class="b"><input type="radio" name="decision" value="later">@lang('blood.not_today')</label></div><div class="err" role="alert"></div></div>
            <div data-if="decision=give" style="display:none"><div class="row">
                <div class="col-sm-5"><div class="form-group" data-f="number"><label for="dn_no">@lang('blood.bag_number')</label><input type="text" class="form-control" name="number" id="dn_no" maxlength="40" placeholder="@lang('blood.number_auto')"><div class="err" role="alert"></div><p class="help-block">@lang('blood.number_h')</p></div></div>
                <div class="col-sm-3"><div class="form-group" data-f="volume"><label for="dn_vol">@lang('blood.f_volume') (ml)</label><input type="text" inputmode="numeric" class="form-control" name="volume" id="dn_vol" maxlength="4" value="450"><div class="err" role="alert"></div></div></div>
                <div class="col-sm-12"><div class="form-group" style="margin-bottom:0"><label for="dn_un">@lang('blood.unwell')</label><input type="text" class="form-control" name="donor_unwell" id="dn_un" maxlength="240" placeholder="@lang('blood.unwell_ph')"></div></div>
            </div></div>
            <div data-if="decision=later" style="display:none"><div class="row">
                <div class="col-sm-7"><div class="form-group" data-f="later_why"><label for="dn_lw">@lang('blood.why_not')</label><input type="text" class="form-control" name="later_why" id="dn_lw" maxlength="180"><div class="err" role="alert"></div></div></div>
                <div class="col-sm-5"><div class="form-group"><label for="dn_ld">@lang('blood.come_back')</label><select class="form-control" name="later_days" id="dn_ld"><option value="">@lang('blood.any_day')</option>@foreach (['14', '30', '90', '180', '365', 'never'] as $k)<option value="{{ $k }}">{{ __('blood.d_' . $k) }}</option>@endforeach</select></div></div>
            </div></div>
        </div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save">@lang('messages.save')</button><a href="{{ url('blood-bank') }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('blood.partials.js')
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    var look = function (url) { return { url: url, dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } }; };
    $('#dn_for').select2({ ajax: look(@json(url('blood-bank/find-patient'))), minimumInputLength: 1, placeholder: @json(__('lang_v1.search_patient')), width: '100%' });
    $('#dn_find').select2({ ajax: look(@json(url('blood-bank/find-donor'))), minimumInputLength: 2, placeholder: @json(__('blood.find_donor')), width: '100%', templateResult: function (d) { return d.say ? $('<span></span>').text(d.text).append($('<b style="color:#b42318"></b>').text(' · ' + d.say)) : d.text; } })
        .on('select2:select', function (e) { location.href = @json(url('blood-bank/donate')) + '?donor_id=' + e.params.data.id + ($('#dn_for').val() ? '&for=' + $('#dn_for').val() : ''); });
});
</script>
@endsection
