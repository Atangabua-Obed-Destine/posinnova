@extends('layouts.app')
@section('title', __('eye.new') . ' · ' . $p->name)

@section('content')
@include('eye.style')
@php
    $E = \App\Utils\EyeCare::class; $R = \App\Utils\Registers::class; $up = today()->toDateString(); $age = $R::age($p); $lines = ['va', 'own', 'pin'];
    $sel = fn ($k, $opts, $label) => '<div class="form-group" data-f="' . $k . '"><label for="ey_' . $k . '">' . e($label) . '</label><select name="' . $k . '" id="ey_' . $k . '" class="form-control"><option value="">–</option>' . collect($opts)->map(fn ($w, $o) => '<option value="' . $o . '">' . e($w) . '</option>')->implode('') . '</select><div class="err" role="alert"></div></div>';
    $sight = collect($E::SIGHT)->map(fn ($x, $k) => $E::sight($k))->all(); $near = collect($E::NEAR)->mapWithKeys(fn ($k) => [$k => $E::near($k)])->all();
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('eye.new') <small>{{ $p->name }} {{ $R::line($p, false) }}</small></h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url('eyes/' . $p->id) }}">&larr; {{ $p->name }}</a></p>
    @if ($R::dead($p))<div class="ac-strip">@lang('reg.e_dead')</div>@endif
    <form class="th-form" id="ey_form" data-url="{{ url('eyes/' . $p->id . '/exams') }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div><input type="hidden" name="token" value="{{ \Illuminate\Support\Str::random(30) }}">
        <div class="th-card">@include('registers.partials.f', ['k' => 'seen_on', 'label' => __('eye.f_seen_on'), 'type' => 'date', 'max' => 10, 'need' => 1, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'ey_', 'v' => $up, 'upto' => $up])
            <h3>@lang('eye.h_sight')</h3><div class="ey-two">@foreach (['r', 'l'] as $e)<div><div class="ey-eye">{{ __('eye.eye_' . $e) }}</div>@foreach ($lines as $k){!! $sel($k . '_' . $e, $sight, __('eye.f_' . $k)) !!}@endforeach{!! $sel('near_' . $e, $near, __('eye.f_near')) !!}@include('registers.partials.f', ['k' => 'iop_' . $e, 'label' => __('eye.f_iop'), 'type' => 'number', 'max' => 5, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => 'mmHg', 'pre' => 'ey_', 'v' => null])</div>@endforeach</div></div>
        <div class="th-card"><div class="mc-ch"><label><input type="checkbox" name="glasses" value="1" id="ey_glasses">@lang('eye.do_glasses')</label></div>
            <div data-if="glasses=1" style="margin-top:12px">@if ($last)<p class="th-tag" style="white-space:normal">{{ __('eye.last_was', ['date' => $last->seen_on->format('d/m/Y'), 'r' => $E::lensWords($last, 'r'), 'l' => $E::lensWords($last, 'l')]) }}</p>@endif
                <div class="ey-two g">@foreach (['r', 'l'] as $e)<div><div class="ey-eye">{{ __('eye.eye_' . $e) }}</div><div class="ey-lens">
                    @foreach (['sph', 'cyl'] as $k)<div class="form-group" data-f="{{ $k }}_{{ $e }}"><label for="ey_{{ $k }}_{{ $e }}">{{ __('eye.f_' . $k) }}{{ $k === 'sph' ? ' *' : '' }}</label><div class="ey-s"><select name="{{ $k }}_{{ $e }}_s" class="form-control" aria-label="@lang('eye.sign')"><option value="">±</option><option value="plus">+</option><option value="minus">&minus;</option></select><input type="text" inputmode="decimal" name="{{ $k }}_{{ $e }}" id="ey_{{ $k }}_{{ $e }}" class="form-control" maxlength="6" placeholder="{{ $k === 'sph' ? '0' : '' }}"></div><div class="err" role="alert"></div></div>@endforeach
                    @include('registers.partials.f', ['k' => 'axis_' . $e, 'label' => __('eye.f_axis'), 'type' => 'number', 'max' => 3, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => '°', 'pre' => 'ey_', 'v' => null])@include('registers.partials.f', ['k' => 'add_' . $e, 'label' => __('eye.f_add'), 'type' => 'number', 'max' => 4, 'need' => 0, 'help' => null, 'hint' => $age >= 45 ? '2,00' : '', 'unit' => null, 'pre' => 'ey_', 'v' => null])</div>
                    <details style="margin-bottom:10px"><summary style="cursor:pointer;min-height:30px;color:#0e7490">@lang('eye.f_prism')</summary><div class="ey-lens">@include('registers.partials.f', ['k' => 'prism_' . $e, 'label' => __('eye.f_prism'), 'type' => 'number', 'max' => 5, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => 'Δ', 'pre' => 'ey_', 'v' => null]){!! $sel('base_' . $e, collect($E::BASES)->mapWithKeys(fn ($k) => [$k => __('eye.b_' . $k)])->all(), __('eye.f_base')) !!}</div></details>
                    {!! $sel('best_' . $e, $sight, __('eye.f_best')) !!}</div>@endforeach</div>
                @include('registers.partials.f', ['k' => 'pd', 'label' => __('eye.f_pd'), 'type' => 'number', 'max' => 5, 'need' => 0, 'help' => __('eye.pd_h'), 'hint' => '62', 'unit' => 'mm', 'pre' => 'ey_', 'v' => null])
                @include('registers.partials.chips', ['k' => 'for_what', 'q' => __('eye.f_use'), 'opts' => collect($E::USES)->mapWithKeys(fn ($k) => [$k => __('eye.u_' . $k)])->all(), 'v' => null, 'many' => 0, 'plain' => 1, 'need' => 1, 'err_on' => null, 'bad' => [], 'good' => [], 'help' => null])
                @include('registers.partials.chips', ['k' => 'lens[]', 'q' => __('eye.f_lens'), 'opts' => collect($E::LENSES)->mapWithKeys(fn ($k) => [$k => __('eye.l_' . $k)])->all(), 'v' => null, 'many' => 1, 'plain' => 1, 'need' => 0, 'err_on' => 'lens', 'bad' => [], 'good' => [], 'help' => null])</div></div>
        <div class="th-card">@include('registers.partials.f', ['k' => 'note', 'label' => __('eye.f_note'), 'type' => 'area', 'max' => 1000, 'need' => 0, 'help' => __('eye.note_h'), 'hint' => '', 'unit' => null, 'pre' => 'ey_', 'v' => null, 'rows' => 2])
            @include('registers.partials.f', ['k' => 'advice', 'label' => __('eye.f_advice'), 'type' => 'area', 'max' => 500, 'need' => 0, 'help' => __('eye.advice_h'), 'hint' => '', 'unit' => null, 'pre' => 'ey_', 'v' => null, 'rows' => 2])
            @include('registers.partials.f', ['k' => 'next_on', 'label' => __('eye.f_next'), 'type' => 'date', 'max' => 10, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'ey_', 'v' => null])
            @include('theatre.partials.ask')<button type="submit" class="btn btn-success th-save" style="min-height:48px;min-width:180px">@lang('messages.save')</button></div>
    </form>
</section>
@include('acts.js')
@endsection
