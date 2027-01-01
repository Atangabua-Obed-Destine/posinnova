@extends('layouts.app')
@section('title', __('physio.menu'))

@section('content')
@include('acts.style')
@php $F = \App\Utils\PhysioCare::class; $w = fn ($l, $pre) => collect($l)->mapWithKeys(fn ($k) => [$k => __($pre . $k)])->all(); $title = $ask ? __('physio.ask') : ($c ? __($c->status === 'asked' ? 'physio.begin' : 'physio.change') : __('physio.new')); $ms = collect($F::offered())->map(fn ($m) => $F::measureName($m) . ($m['u'] ? ' (' . $m['u'] . ')' : ''))->all() + collect($c ? $c->measures : [])->filter(fn ($m) => ! empty($m['n']))->map(fn ($m) => $m['n'])->all(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $title }}@if ($p) <small>{{ $p->name }}</small>@endif</h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url($c ? 'physio/' . $c->id : 'physio') }}">&larr; @lang('physio.menu')</a></p>
    <form class="th-form th-card" id="ph_form" data-url="{{ url($c ? 'physio/' . $c->id : 'physio') }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @if ($ask)<input type="hidden" name="ask" value="1">@endif
        @if (! $c)@if ($p)<input type="hidden" name="contact_id" value="{{ $p->id }}">@else<div class="form-group" data-f="contact_id"><label for="ph_p">@lang('lang_v1.patient') *</label><select name="contact_id" id="ph_p" class="form-control ac-find" style="width:100%" data-url="{{ url('physio/find') }}"></select><div class="err" role="alert"></div></div>@endif @endif
        @if ($c && $c->asked_by)<p class="mc-mute">{{ __('physio.asked_by', ['who' => $F::askedBy($c), 'date' => optional($c->asked_at)->format('d/m/Y')]) }}</p>@endif
        @include('registers.partials.chips', ['k' => 'parts[]', 'err_on' => 'parts', 'q' => __('physio.f_parts'), 'opts' => $w($F::PARTS, 'physio.p_'), 'many' => 1, 'need' => 1, 'plain' => 1, 'v' => $c ? explode(',', $c->parts) : []])
        @include('registers.partials.chips', ['k' => 'side', 'q' => __('physio.f_side'), 'opts' => $w($F::SIDES, 'physio.side_'), 'plain' => 1, 'v' => optional($c)->side, 'many' => 0, 'need' => 0, 'err_on' => null])
        @include('registers.partials.chips', ['k' => 'cause', 'q' => __('physio.f_cause'), 'opts' => $w($F::CAUSES, 'physio.c_'), 'plain' => 1, 'v' => optional($c)->cause, 'many' => 0, 'need' => 0, 'err_on' => null])
        @include('registers.partials.f', ['k' => 'problem', 'label' => __('physio.f_problem'), 'type' => 'area', 'rows' => 2, 'max' => 500, 'need' => 1, 'v' => optional($c)->problem, 'hint' => __('physio.f_problem_x')])
        @include('registers.partials.f', ['k' => 'careful', 'label' => __('physio.f_careful'), 'type' => 'area', 'rows' => 2, 'max' => 500, 'need' => 0, 'v' => optional($c)->careful, 'hint' => __('physio.f_careful_x')])
        @if (! $ask)
            @if (! $c || ! $c->asked_by)@include('registers.partials.f', ['k' => 'asked_name', 'label' => __('physio.f_asked_name'), 'type' => 'text', 'max' => 150, 'need' => 0, 'v' => optional($c)->asked_name, 'hint' => ''])@endif
            @include('registers.partials.f', ['k' => 'goal', 'label' => __('physio.f_goal'), 'type' => 'area', 'rows' => 2, 'max' => 500, 'need' => 1, 'v' => optional($c)->goal, 'hint' => __('physio.f_goal_x')])
            <div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'planned', 'label' => __('physio.f_planned'), 'type' => 'number', 'max' => 3, 'need' => 1, 'v' => optional($c)->planned, 'hint' => '10'])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'per_week', 'label' => __('physio.f_per_week'), 'type' => 'number', 'max' => 1, 'need' => 0, 'v' => optional($c)->per_week, 'hint' => '3'])</div></div>
            @include('registers.partials.chips', ['k' => 'm[]', 'err_on' => 'm', 'q' => __('physio.f_measures'), 'help' => __('physio.f_measures_h'), 'opts' => $ms, 'many' => 1, 'need' => 0, 'plain' => 1, 'v' => array_keys((array) optional($c)->measures)])
            <details style="margin-bottom:14px"><summary style="cursor:pointer;color:#0e7490;font-weight:600">@lang('physio.own_measure')</summary><div class="row" style="margin-top:8px"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'own_n', 'label' => __('physio.f_own_n'), 'type' => 'text', 'max' => 60, 'need' => 0, 'v' => null, 'hint' => '', 'help' => null])</div><div class="col-sm-3">@include('registers.partials.f', ['k' => 'own_u', 'label' => __('physio.f_own_u'), 'type' => 'text', 'max' => 12, 'need' => 0, 'v' => null, 'hint' => 'cm'])</div><div class="col-sm-4">@include('registers.partials.chips', ['k' => 'own_up', 'q' => __('physio.f_own_up'), 'help' => null, 'err_on' => null, 'opts' => ['yes' => __('physio.up_yes'), 'no' => __('physio.up_no')], 'v' => 'yes', 'many' => 0, 'plain' => 1])</div></div></details>
            @include('registers.partials.f', ['k' => 'home', 'label' => __('physio.f_home'), 'type' => 'area', 'rows' => 3, 'max' => 3000, 'need' => 0, 'v' => optional($c)->home, 'hint' => __('physio.f_home_x')])
            @include('registers.partials.f', ['k' => 'next_on', 'label' => __('physio.f_next'), 'type' => 'date', 'max' => 10, 'need' => 0, 'v' => $c && $c->next_on && $c->next_on->gte(today()) ? $c->next_on->toDateString() : null, 'hint' => ''])
        @endif
        @include('theatre.partials.ask')
        <button type="submit" class="btn btn-success btn-lg th-save">{{ $ask ? __('physio.send') : __('messages.save') }}</button>
    </form>
</section>
@include('acts.js')
@endsection
