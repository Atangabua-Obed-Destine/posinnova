@extends('layouts.app')
@section('title', $p->name)

@section('content')
@include('theatre.partials.style')
@php $V = \App\Utils\VisitingDays::class; $K = \App\Utils\SpecialistGuides::class; $dates = $V::split($l->dates); $back = url('specialist-guides/' . $g->id) . '#p' . $p->id; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $p->name }} <small>{{ __($l->id ? 'sguide.edit_line' : 'sguide.add_line') }}</small></h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ $back }}">&larr; {{ $g->name }}</a></p>
    <form class="th-form" id="sg_line" data-url="{{ url('specialist-guides/' . $g->id . '/places/' . $p->id . '/line' . ($l->id ? '/' . $l->id : '')) }}" autocomplete="off">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card">
            <div class="row"><div class="col-sm-6"><div class="form-group" data-f="service"><label for="sg_service">@lang('sguide.f_service') *</label><select name="service" id="sg_service" class="form-control"><option value="">@lang('blood.choose')</option>@foreach ($services as $k => $nm)<option value="{{ $k }}" {{ $l->service === $k ? 'selected' : '' }}>{{ $nm }}</option>@endforeach<option value="own" {{ $l->service === 'own' ? 'selected' : '' }}>@lang('sguide.s_other')</option></select><div class="err" role="alert"></div></div></div>
                <div class="col-sm-6" data-if="service=own" style="display:none">@include('registers.partials.f', ['k' => 'own_name', 'label' => __('sguide.f_own'), 'v' => $l->own_name, 'need' => 1, 'max' => 100])</div></div>
            @include('registers.partials.chips', ['k' => 'kind', 'q' => __('sguide.f_kind'), 'opts' => collect($K::KINDS)->mapWithKeys(fn ($k) => [$k => __('sguide.kq_' . $k)])->all(), 'v' => $l->kind, 'need' => 1])
            <div data-if="kind=week|month">@include('registers.partials.chips', ['k' => 'days[]', 'err_on' => 'days', 'q' => __('sguide.f_days'), 'opts' => collect(range(1, 7))->mapWithKeys(fn ($d) => [$d => __('clinic.weekday_' . $d)])->all(), 'v' => $V::split($l->days), 'many' => 1, 'plain' => 1])</div>
            <div data-if="kind=month" style="display:none">@include('registers.partials.chips', ['k' => 'weeks[]', 'err_on' => 'weeks', 'q' => __('visiting.which_weeks'), 'opts' => collect(['1', '2', '3', '4', 'L'])->mapWithKeys(fn ($w) => [$w => __('visiting.nth_' . $w)])->all(), 'v' => $V::split($l->weeks), 'many' => 1, 'plain' => 1])</div>
            <div data-if="kind=month|months" style="display:none">@include('registers.partials.chips', ['k' => 'months[]', 'err_on' => 'months', 'q' => __('visiting.which_months'), 'opts' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => $V::month($m)])->all(), 'v' => $V::split($l->months), 'many' => 1, 'plain' => 1])</div>
            <div data-if="kind=date" style="display:none"><div class="form-group" data-f="dates"><label>@lang('visiting.which_dates') *</label><div style="display:flex;flex-wrap:wrap;gap:8px">@for ($i = 0; $i < max(4, count($dates) + 2); $i++)<input type="date" name="dates[]" class="form-control" style="width:165px" aria-label="@lang('visiting.which_dates')" value="{{ $dates[$i] ?? '' }}">@endfor</div><div class="err" role="alert"></div></div></div>
            <div data-if="kind=week|month|months|date"><div class="form-group" data-f="from_time"><label for="sg_from">@lang('sguide.f_times')</label><div style="display:flex;gap:8px;align-items:center"><input type="time" name="from_time" id="sg_from" class="form-control" style="width:130px" value="{{ $l->from_time }}"><span>–</span><input type="time" name="to_time" class="form-control" style="width:130px" aria-label="@lang('sguide.f_to')" value="{{ $l->to_time }}"></div><div class="err" role="alert"></div></div></div>
            <div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('sguide.f_line_phone'), 'v' => $l->phone, 'max' => 40, 'help' => $p->phone ? __('sguide.f_line_phone_h', ['no' => $p->phone]) : ''])</div><div class="col-sm-7">@include('registers.partials.f', ['k' => 'note', 'label' => __('sguide.f_note'), 'v' => $l->note, 'max' => 200, 'hint' => __('sguide.f_note_x')])</div></div>
            @if (! $l->id)<label style="font-weight:600"><input type="checkbox" name="again" value="1" checked style="width:20px;height:20px;vertical-align:-5px"> @lang('sguide.again')</label>@endif
        </div>
        <div class="th-bar"><button type="submit" class="btn btn-success th-save">@lang('messages.save')</button><a class="btn btn-default" href="{{ $back }}">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('registers.partials.js')
@endsection
