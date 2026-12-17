@extends('layouts.app')
@section('title', __($c ? 'reg.inj_change' : 'reg.inj_new'))

@section('content')
@include('theatre.partials.style')
@php $I = \App\Utils\InjuryCases::class; $w = fn ($pre, $l) => collect($l)->mapWithKeys(fn ($k) => [$k => __('reg.' . $pre . $k)])->all(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __($c ? 'reg.inj_change' : 'reg.inj_new') }} @if ($c)<small>{{ $c->number }}</small>@endif</h1></section>
<section class="content th-page rg-page">
    <form class="th-form" id="inj_form" autocomplete="off" data-url="{{ url('registers/accidents' . ($c ? '/' . $c->id : '')) }}">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @foreach ($ids as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="th-card"><h3><span class="th-dot on">1</span> @lang('reg.who_hurt')</h3><div style="margin-top:8px">
            @if ($c || $p)@if (! $c)<input type="hidden" name="contact_id" value="{{ $p->id }}">@endif @include('registers.partials.who', ['p' => $p])
            @else @include('registers.partials.find', ['k' => 'contact_id', 'label' => __('reg.patient'), 'p' => null, 'help' => __('reg.no_file_yet')]) @endif</div></div>
        <div class="th-card"><h3><span class="th-dot on">2</span> @lang('reg.what_happened')</h3><div style="margin-top:8px">
            @include('registers.partials.chips', ['k' => 'cause', 'q' => __('reg.cause'), 'opts' => $w('ca_', $I::CAUSES), 'v' => optional($c)->cause, 'need' => 1])
            <div data-if="cause=sexual|partner" style="display:none"><div class="th-warn">@lang('reg.discreet')</div></div>
            <div data-if="cause=road" style="display:none">
                @include('registers.partials.chips', ['k' => 'road_role', 'q' => __('reg.q_road_role'), 'opts' => $w('ro_', $I::ROLES), 'v' => optional($c)->road_role])
                @include('registers.partials.f', ['k' => 'road_with', 'label' => __('reg.f_road_with'), 'v' => optional($c)->road_with, 'hint' => __('reg.ph_road_with')])
                @include('registers.partials.chips', ['k' => 'protected', 'q' => __('reg.q_protected'), 'opts' => $w('yn_', ['yes', 'no', 'unknown']), 'v' => optional($c)->protected])
            </div>
            <div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'happened_on', 'type' => 'date', 'label' => __('reg.f_happened_on'), 'v' => optional(optional($c)->happened_on)->toDateString(), 'upto' => today()->toDateString()])
                    @if (! $c)<label style="font-weight:400;margin-top:-6px"><input type="checkbox" name="day_unknown" value="1" style="width:18px;height:18px;vertical-align:-4px"> @lang('reg.day_unknown')</label>@endif</div>
                <div class="col-sm-3">@include('registers.partials.f', ['k' => 'happened_time', 'type' => 'time', 'label' => __('reg.f_happened_time'), 'v' => optional($c)->happened_time])</div>
                <div class="col-sm-12">@include('registers.partials.f', ['k' => 'happened_where', 'label' => __('reg.f_happened_where'), 'v' => optional($c)->happened_where, 'hint' => __('reg.ph_where')])</div></div>
            @include('registers.partials.f', ['k' => 'how', 'type' => 'area', 'label' => __('reg.f_how'), 'v' => optional($c)->how, 'max' => 3000, 'help' => __('reg.how_h')])
        </div></div>
        <div class="th-card"><h3><span class="th-dot on">3</span> @lang('reg.police_part')</h3><div style="margin-top:8px">
            @include('registers.partials.chips', ['k' => 'police', 'q' => __('reg.q_police'), 'opts' => $w('yn_', ['yes', 'no', 'unknown']), 'v' => optional($c)->police])
            <p class="mc-mute" style="margin-bottom:8px">@lang('reg.requisition_h')</p>
            <div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'police_unit', 'label' => __('reg.f_police_unit'), 'v' => optional($c)->police_unit, 'hint' => __('reg.ph_unit')])</div>
                <div class="col-sm-4">@include('registers.partials.f', ['k' => 'requisition_no', 'label' => __('reg.f_requisition_no'), 'v' => optional($c)->requisition_no, 'max' => 80])</div>
                <div class="col-sm-3">@include('registers.partials.f', ['k' => 'requisition_on', 'type' => 'date', 'label' => __('reg.f_requisition_on'), 'v' => optional(optional($c)->requisition_on)->toDateString(), 'upto' => today()->toDateString()])</div></div>
        </div></div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save">@lang('messages.save')</button><a href="{{ $c ? url('registers/accidents/' . $c->id) : url('registers/accidents') }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('registers.partials.js')
@endsection
