@extends('layouts.app')
@section('title', $p->name . ' · ' . __('icu.write'))

@section('content')
@include('icu.style')
@php
    $I = \App\Utils\IntensiveCare::class; $R = \App\Utils\Registers::class;
    $f = fn ($k, $unit = null, $hint = '', $help = null) => ['k' => $k, 'label' => __('icu.f_' . $k), 'type' => 'number', 'max' => 6, 'need' => 0, 'help' => $help, 'hint' => $hint, 'unit' => $unit, 'pre' => 'ih_', 'v' => null];
    $from = $last && $last->mode && $last->at->gt(now()->subHours(12)) ? $last : ($order ?: null);
    $unit = session('icu_sugar', 'mgdl');
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $p->name }} <small>{{ collect([$R::line($p, false), optional($s->admission->bed)->bed_number])->filter()->implode(' · ') }}</small></h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url('icu/' . $s->id) }}">&larr; @lang('icu.the_sheet')</a>{{ $last ? ' · ' . __('icu.last_at', ['time' => $last->at->format($last->at->isToday() ? 'H:i' : 'd/m H:i')]) : '' }}</p>
    <form class="th-form" id="ic_hour" data-url="{{ url('icu/' . $s->id . '/hour') }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <input type="hidden" name="token" value="{{ \Illuminate\Support\Str::random(30) }}">
        <div class="th-card"><div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'time', 'label' => __('icu.f_time'), 'type' => 'text', 'max' => 5, 'need' => 1, 'help' => null, 'hint' => '14:00', 'unit' => null, 'pre' => 'ih_', 'v' => now()->format('H:i')])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'on', 'label' => __('icu.f_on'), 'type' => 'date', 'max' => 10, 'need' => 1, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'ih_', 'v' => today()->toDateString(), 'upto' => today()->toDateString()])</div></div></div>
        <div class="th-card"><h3>@lang('icu.g_signs')</h3><div class="ic-3" style="margin-top:8px"><div>@include('registers.partials.f', $f('bp_systolic', 'mmHg', '120'))</div><div>@include('registers.partials.f', $f('bp_diastolic', 'mmHg', '80'))</div><div>@include('registers.partials.f', $f('map', 'mmHg', '', __('icu.map_h')))</div>
                <div>@include('registers.partials.f', $f('pulse', __('icu.n_rate')))</div><div>@include('registers.partials.f', $f('respiratory_rate', __('icu.n_rate')))</div><div>@include('registers.partials.f', $f('spo2', '%'))</div><div>@include('registers.partials.f', $f('temperature', '°C', '37,5'))</div>
                <div>@include('registers.partials.f', $f('urine_ml', 'ml', '', __('icu.urine_h')))</div><div><div class="form-group" data-f="sugar"><label for="ih_sugar">@lang('icu.f_sugar')</label><div style="display:flex;gap:6px"><input type="text" inputmode="decimal" name="sugar" id="ih_sugar" class="form-control" maxlength="6"><select name="sugar_unit" class="form-control" style="width:auto;padding:6px 4px" aria-label="@lang('icu.f_unit')">@foreach (['mgdl' => 'mg/dl', 'gl' => 'g/l', 'mmol' => 'mmol/l'] as $k => $w)<option value="{{ $k }}" {{ $unit === $k ? 'selected' : '' }}>{{ $w }}</option>@endforeach</select></div><div class="err" role="alert"></div></div></div></div>
            <div class="ac-pain">@include('registers.partials.chips', ['k' => 'pain_score', 'q' => __('icu.f_pain_score'), 'opts' => array_combine(range(0, 10), range(0, 10)), 'v' => null, 'many' => 0, 'plain' => 1, 'need' => 0, 'err_on' => null, 'bad' => [], 'good' => [], 'help' => null])</div>
            <div class="form-group" data-f="rass"><label for="ih_rass">@lang('icu.f_rass')</label><select name="rass" id="ih_rass" class="form-control"><option value="">@lang('icu.not_looked')</option>@foreach (range(4, -5) as $n)<option value="{{ $n }}">{{ $I::plus($n) }} {{ __('icu.rass_' . ($n < 0 ? 'm' . abs($n) : $n)) }}</option>@endforeach</select>@if ($s->rass_min !== null || $s->rass_max !== null)<p class="help-block" style="margin-bottom:0">{{ __('icu.rass_goal', ['a' => $s->rass_min !== null ? $I::plus($s->rass_min) : '…', 'b' => $s->rass_max !== null ? $I::plus($s->rass_max) : '…']) }}</p>@endif<div class="err" role="alert"></div></div>
            <div data-f="gcs"><div class="err" role="alert"></div>@include('clinic.partials.coma_picker', ['id' => 'ic_coma', 'dob' => optional($p->patientDetails)->date_of_birth, 'fresh' => 1, 'values' => []])</div></div>
        <div class="th-card"><h3>@lang('icu.g_air')</h3>@if ($order)<p class="th-tag ok" style="white-space:normal">{{ __('icu.asked_is', ['what' => collect([__('icu.m_' . $order->mode), $I::sets($order)])->filter()->implode(' · ')]) }}</p>@endif
            @if ($from)<p class="mc-mute">{{ $from === $last ? __('icu.copied', ['time' => $last->at->format('H:i')]) : __('icu.copied_order') }}</p>@endif
            @include('icu.set', ['o' => $from, 'pre' => 'ih_', 'need' => 0])
            <div class="ic-3" data-if="mode={{ implode('|', $I::MODES) }}">@foreach (['plateau' => null, 'peak' => null, 'cuff' => __('icu.cuff_h'), 'etco2' => null] as $k => $h)<div>@include('registers.partials.f', $f($k, $k === 'etco2' ? 'mmHg' : 'cmH2O', '', $h))</div>@endforeach</div></div>
        <div class="th-card">@include('registers.partials.chips', ['k' => 'care[]', 'q' => __('icu.f_care'), 'opts' => collect($I::CARE)->mapWithKeys(fn ($k) => [$k => __('icu.c_' . $k)])->all(), 'v' => null, 'many' => 1, 'plain' => 1, 'need' => 0, 'err_on' => 'care', 'bad' => [], 'good' => [], 'help' => null])
            @include('registers.partials.f', ['k' => 'note', 'label' => __('icu.f_note'), 'type' => 'area', 'max' => 500, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'ih_', 'v' => null, 'rows' => 2])
            @include('theatre.partials.ask')
            <button type="submit" class="btn btn-success th-save" style="min-height:48px;min-width:180px">@lang('messages.save')</button></div>
    </form>
</section>
@include('acts.js')
@endsection
