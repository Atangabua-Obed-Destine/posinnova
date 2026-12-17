@extends('layouts.app')
@section('title', __('blood.ask'))

@section('content')
@include('theatre.partials.style')
@php
    $B = \App\Utils\BloodBank::class;
    $C = \App\Utils\BloodCare::class;
    $at = $op ? $op->scheduled_at->copy() : now()->addHours(2);
    $at = $at->lt(now()) ? now() : $at;
    $days = collect(range(0, 30))->map(fn ($i) => today()->addDays($i));
    $urg = $op ? ($op->urgency === 'emergency' ? 'now' : ($op->scheduled_at->lt(now()->addHours(6)) ? 'urgent' : 'planned')) : null;
    $group = $facts['group'] ?? null;
    $age = $patient && optional($patient->patientDetails)->date_of_birth ? \Carbon\Carbon::parse($patient->patientDetails->date_of_birth)->age : null;
    $have = fn ($p) => $group ? collect($B::groupsFor($p, $group))->sum(fn ($g) => $stock[$p][$g] ?? 0) : array_sum($stock[$p] ?? []);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.ask')</h1></section>
<section class="content th-page" style="max-width:860px">
    <form class="th-form" id="bl_ask_form" autocomplete="off" data-url="{{ url('blood-bank/ask') }}">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @if ($op)<input type="hidden" name="theatre_booking_id" value="{{ $op->id }}">@endif
        <div class="th-card">
            <h3>@lang('blood.for_whom')</h3>
            <div class="form-group" data-f="contact_id" style="margin-top:10px;margin-bottom:0">
                @if ($patient)<input type="hidden" name="contact_id" value="{{ $patient->id }}"><div class="th-op">{{ $patient->name }} <span class="th-sub">{{ collect([optional($patient->patientDetails)->file_number, $age !== null ? __('theatre.p_age', ['n' => $age]) : null])->filter()->implode(' · ') }}</span></div>
                    <div style="margin-top:6px">@if ($group)<span class="bl-g">{{ $group }}</span> <span class="mc-mute">@lang('blood.group_on_file')</span>@else<span class="bl-g none">@lang('blood.no_group')</span> <span class="mc-mute">@lang('blood.lab_will_find')</span>@endif</div>
                    @if ($facts['reacted']->isNotEmpty())<div class="mc-red" style="font-weight:700;margin-top:6px"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('blood.reacted_before', ['date' => $facts['reacted']->first()->reaction_at->format('d/m/Y')]) }}</div>@endif
                    @if ($op)<div class="mc-mute" style="margin-top:4px"><i class="fas fa-cut" aria-hidden="true"></i> {{ $op->procedure_name }} · {{ $op->scheduled_at->format('d/m H:i') }}</div>@endif
                @else<label for="bl_patient">@lang('theatre.patient') *</label><select name="contact_id" id="bl_patient" class="form-control" style="width:100%"></select>@endif
                <div class="err" role="alert"></div></div>
        </div>
        <div class="th-card">
            <h3>@lang('blood.what')</h3>
            <div class="form-group" data-f="product" style="margin-top:10px"><label>@lang('blood.which') *</label>
                <div class="mc-ch" style="margin-top:2px">@foreach (array_keys($B::PRODUCTS) as $p)<label><input type="radio" name="product" value="{{ $p }}" {{ $p === 'whole' && empty($stock['red']) ? 'checked' : '' }}><span>{{ __('blood.p_' . $p) }}<small style="display:block;font-weight:400">{{ trans_choice($group ? 'blood.n_fit' : 'blood.n_stock', $have($p), ['n' => $have($p)]) }}</small></span></label>@endforeach</div><div class="err" role="alert"></div></div>
            <div class="row">
                <div class="col-sm-4"><div class="form-group" data-f="units"><label for="bl_units">@lang('blood.how_many') *</label><select name="units" id="bl_units" class="form-control">@for ($i = 1; $i <= 10; $i++)<option {{ (int) optional($op)->blood_units === $i ? 'selected' : '' }}>{{ $i }}</option>@endfor</select><div class="err" role="alert"></div></div></div>
                <div class="col-sm-4"><div class="form-group" data-f="ml"><label for="bl_ml">@lang('blood.ml')</label><input type="text" inputmode="numeric" name="ml" id="bl_ml" class="form-control" maxlength="5"><div class="err" role="alert"></div><p class="help-block">@lang('blood.ml_h')</p></div></div>
                <div class="col-sm-4"><div class="form-group" data-f="hb"><label for="bl_hb">@lang('blood.f_hb') (g/dl)</label><input type="text" inputmode="decimal" name="hb" id="bl_hb" class="form-control" maxlength="5" value="{{ $facts['hb'] ?? '' }}"><div class="err" role="alert"></div>@if (! empty($facts['hb']))<p class="help-block">{{ __('blood.hb_lab', ['date' => $facts['hb_at']->format('d/m')]) }}</p>@endif</div></div>
            </div>
            <div class="form-group" data-f="urgency"><label>@lang('blood.how_soon') *</label>
                <div class="mc-ch" style="margin-top:2px">@foreach ($C::URGENCY as $k)<label class="{{ $k === 'now' ? 'b' : '' }}"><input type="radio" name="urgency" value="{{ $k }}" {{ $urg === $k ? 'checked' : '' }}><span>{{ __('blood.urg_' . $k) }}<small style="display:block;font-weight:400">{{ __('blood.urg_' . $k . '_h') }}</small></span></label>@endforeach</div><div class="err" role="alert"></div></div>
            <div data-if="urgency=planned" style="display:none"><div class="form-group" data-f="day"><label for="bl_day">@lang('blood.when')</label><div class="mc-at" style="margin-top:0"><select name="day" id="bl_day" class="form-control">@foreach ($days as $d)<option value="{{ $d->toDateString() }}" {{ $d->isSameDay($at) ? 'selected' : '' }}>{{ $d->isToday() ? __('theatre.today') : $d->copy()->locale(app()->getLocale())->isoFormat('ddd D MMM') }}</option>@endforeach</select><select name="hour" class="form-control" aria-label="@lang('theatre.hour')">@for ($i = 0; $i < 24; $i++)<option {{ $i === $at->hour ? 'selected' : '' }}>{{ sprintf('%02d', $i) }}</option>@endfor</select><b>h</b></div><div class="err" role="alert"></div></div></div>
        </div>
        <div class="th-card">
            <div class="form-group" data-f="reason"><label>@lang('blood.why') *</label>
                <div class="mc-ch" style="margin-top:2px">@foreach ($C::REASONS as $k)<label><input type="radio" name="reason" value="{{ $k }}" {{ $op && $k === 'operation' ? 'checked' : '' }}>{{ __('blood.re_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
            <div class="form-group" data-f="reason_note"><label for="bl_note">@lang('blood.details')</label><input type="text" name="reason_note" id="bl_note" class="form-control" maxlength="240"><div class="err" role="alert"></div></div>
            <div class="form-group" style="margin-bottom:0"><label>@lang('blood.before')</label>
                <div class="mc-ch" style="margin-top:2px">@foreach (['no', 'yes', 'reacted', 'unknown'] as $k)<label class="{{ $k === 'reacted' ? 'b' : '' }}"><input type="radio" name="before" value="{{ $k }}" {{ $facts && (($k === 'reacted' && $facts['reacted']->isNotEmpty()) || ($k === 'yes' && $facts['reacted']->isEmpty() && $facts['past']->isNotEmpty())) ? 'checked' : '' }}>{{ __('blood.bf_' . $k) }}</label>@endforeach</div></div>
        </div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save">@lang('blood.ask_send')</button><a href="{{ $op ? url('theatre/' . $op->id) : url()->previous() }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('blood.partials.js')
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    $('#bl_patient').select2({ ajax: { url: @json(url('blood-bank/find-patient')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } }, minimumInputLength: 1, placeholder: @json(__('lang_v1.search_patient')), width: '100%' })
        .on('select2:select', function (e) { location.href = @json(url('blood-bank/ask')) + '?contact_id=' + e.params.data.id; });
});
</script>
@endsection
