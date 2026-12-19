@extends('layouts.app')
@section('title', $c->name)

@section('content')
@include('theatre.partials.style')
@php
    $V = \App\Utils\Vaccines::class; $R = \App\Utils\Registers::class; $u = url('registers/vaccines/card/' . $c->id); $dead = $R::dead($c); $closed = (bool) $file->closed_on; $open = ! $dead;
    $now = $V::now($plan); $others = array_filter($plan, fn ($x) => in_array($x['state'], ['soon', 'later', 'past'], true)); $groups = collect($plan)->groupBy('v'); $age = $R::age($c); $girl = $R::sex($c) === 'F' && ($age === null || ($age >= 12 && $age <= 55));
    $begun = array_filter($V::series($file), fn ($k) => ! $given->contains('vaccine', $k)); $can = array_diff(array_merge(($age === null || $age >= 12) ? ['td'] : [], array_keys($V::COURSES)), $groups->keys()->all()); $paid = collect($now)->merge($others)->contains(fn ($x) => $V::fee($c->business_id, $x['v']) > 0);
    $t = today()->toDateString(); $copy = array_filter($plan, fn ($x) => $x['state'] !== 'done');
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $c->name }} <small>@lang('reg.card')</small></h1></section>
<section class="content th-page" id="vac_card">
    <div class="th-bar no-print"><a href="{{ url('registers/vaccines') }}" class="btn btn-default"><i class="fa fa-arrow-left" aria-hidden="true"></i> @lang('reg.back_list')</a>
        @if ($open)<button type="button" class="btn btn-default" data-th-open="w_copy" id="vac_copy">@lang('reg.copy_card')</button>@if ($can)<button type="button" class="btn btn-default" data-th-open="w_course" id="vac_course">@lang('reg.course_new')</button>@endif @endif
        <span class="push"></span>@if (\App\Utils\ChildGrowth::on($c->business_id) && \App\Utils\ChildGrowth::mayView(auth()->user()) && ($bn = $R::born($c)) && $bn->gt(today()->subDays(\App\Utils\ChildGrowth::MAX_DAYS)))<a class="btn btn-default" id="vac_growth" href="{{ url('child-growth/child/' . $c->id) }}"><i class="fas fa-chart-line" aria-hidden="true"></i> @lang('cgrowth.title')</a> @endif<a class="btn btn-default" href="{{ $u }}/print" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('reg.print_card')</a></div>
    <p>{{ $R::line($c, false) }}{{ $file->guardian ? ' · ' . __('reg.f_guardian') . ': ' . $file->guardian : '' }}{{ $phone ? ' · ' . $phone : '' }}{{ $file->card_no ? ' · ' . __('reg.f_card_no') . ': ' . $file->card_no : '' }}@if ($pregnant) <span class="th-tag run">@lang('reg.st_pregnant')</span>@endif</p>
    @if ($dead)<div class="th-warn">@lang('reg.e_dead')</div>@elseif ($closed)<div class="th-card warn"><h3>{{ __('reg.cl_' . $file->closed_why) }} <span class="th-sub">{{ $file->closed_on->format('d/m/Y') }}</span><span class="go"><button type="button" class="btn btn-default" data-th-post="{{ $u }}/close" data-q="@lang('reg.q_back_here')">@lang('reg.back_here')</button></span></h3></div>@endif
    @if (! $R::born($c))<div class="th-warn">@lang('reg.no_birth') <a href="{{ url('patients/' . $c->id . '/edit') }}">@lang('messages.edit')</a></div>@endif
    @if ($open)<form class="th-form th-card {{ $now ? 'now' : '' }}" id="vac_give" autocomplete="off" data-url="{{ $u }}/give">
        <h3>{{ __($now ? 'reg.to_give' : 'reg.none_to_give') }} @if (! $now && $file->next_on)<span class="th-sub">{{ __('reg.next_is', ['date' => $file->next_on->format('d/m/Y')]) }}</span>@endif @if (count($now) > 1)<span class="go"><button type="button" class="btn btn-default btn-sm" id="vac_all">@lang('reg.tick_all')</button></span>@endif</h3>
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div data-f="v"><div class="err" role="alert"></div></div>
        <div id="vac_now">@foreach ($now as $x)@include('registers.vaccine.pick', ['x' => $x])@endforeach</div>
        @if ($others)<details style="margin:8px 0" {{ $now ? '' : 'id=vac_early' }}><summary style="cursor:pointer;padding:8px 0;font-weight:600">@lang('reg.give_other')</summary><p class="mc-mute">@lang('reg.give_other_h')</p>@foreach ($others as $x)@include('registers.vaccine.pick', ['x' => $x])@endforeach @if ($now)</details>@endif @endif
        @if ($now || $others)<div class="row" style="margin-top:10px"><div class="col-sm-4">@include('registers.partials.f', ['k' => 'given_on', 'type' => 'date', 'label' => __('reg.f_given_on'), 'v' => $t, 'upto' => $t, 'pre' => 'gi'])</div><div class="col-sm-3">@include('registers.partials.f', ['k' => 'weight', 'type' => 'number', 'label' => __('reg.f_weight'), 'unit' => 'kg', 'max' => 5, 'pre' => 'gi'])</div><div class="col-sm-5">@include('registers.partials.f', ['k' => 'why', 'label' => __('reg.f_note'), 'max' => 190, 'pre' => 'gi'])</div></div>
        @if ($girl && ! $pregnant)<p><label style="font-weight:600"><input type="checkbox" name="pregnant" value="1" style="width:20px;height:20px;vertical-align:-5px"> @lang('reg.is_pregnant')</label></p>@endif
        @if ($paid)<p><label style="font-weight:600"><input type="checkbox" name="free" value="1" style="width:20px;height:20px;vertical-align:-5px"> @lang('reg.no_charge')</label></p>@endif
        @include('theatre.partials.ask')
        <button type="submit" class="btn btn-success btn-lg th-save">@lang('reg.write_given')</button>@endif
        @if ($others && ! $now)</details>@endif
    </form>@endif
    <div class="th-card" id="vac_plan"><h3>@lang('reg.calendar')</h3>
        @forelse ($groups as $k => $l)<div style="padding:8px 0;border-top:{{ $loop->first ? '0' : '1px solid #eef1f4' }}"><b>{{ __('reg.v_' . $k) }}</b> <span class="mc-mute">{{ $V::against($k) }}</span>@if (in_array($k, $begun, true)) <button type="button" class="btn btn-default btn-xs" data-th-post="{{ $u }}/course?undo={{ $k }}" data-q="@lang('reg.q_unbegin')">@lang('reg.unbegin')</button>@endif
            <div class="rg-dose">@foreach ($l as $x)<span class="{{ ['done' => 'done', 'due' => 'due', 'late' => 'late', 'past' => 'past'][$x['state']] ?? '' }}">{{ $x['n'] ? __('reg.dose_n', ['n' => $x['n']]) : __('reg.dose_0') }}<b>@if ($x['state'] === 'done')<i class="fas fa-check" aria-hidden="true"></i> {{ $x['row']->given_on->format('d/m/Y') }}@elseif ($x['state'] === 'past')@lang('reg.not_given')@elseif ($x['state'] === 'wait')@lang('reg.after_before')@elseif (in_array($x['state'], ['due', 'late']))@lang('reg.now')@else{{ $x['on']->format('d/m/Y') }}@endif</b></span>@endforeach</div></div>
        @empty<p class="mc-mute">@lang('reg.no_calendar')</p>@endforelse</div>
    @if ($given->isNotEmpty())<div class="th-card" id="vac_given"><h3>@lang('reg.given_list')</h3>
        @foreach ($given->reverse() as $g)<div class="bl-line"><div class="m"><b>{{ $V::name($g->vaccine, $g->dose) }}</b> · {{ $g->given_on->format('d/m/Y') }}<div class="mc-mute">{{ collect([$g->here ? null : __('reg.elsewhere'), $g->batch_no ? __('reg.f_batch') . ' ' . $g->batch_no : null, $g->weight ? (float) $g->weight . ' kg' : null, trim((string) optional($g->by)->user_full_name), $g->why])->filter()->implode(' · ') }}</div>@if ($g->after)<div class="{{ $g->after_serious ? 'mc-red' : '' }}">{{ __('reg.after_it') }}: {{ $g->after }}</div>@endif</div>
            <div class="go"><button type="button" class="btn btn-default btn-sm" data-th-open="w_after{{ $g->id }}">@lang('reg.after_write')</button><button type="button" class="btn btn-default btn-sm" data-th-open="w_vv{{ $g->id }}">@lang('reg.cancel_line')</button></div></div>@endforeach</div>@endif
    @if ($open && ! $closed && $file->exists)<p class="no-print"><button type="button" class="btn btn-default" data-th-open="w_close">@lang('reg.no_more')</button></p>@endif
</section>
@foreach ($given as $g)
    @component('blood.partials.win', ['id' => 'w_after' . $g->id, 'title' => $V::name($g->vaccine, $g->dose) . ' · ' . $g->given_on->format('d/m/Y'), 'url' => url('registers/vaccines/doses/' . $g->id . '/after'), 'save' => __('messages.save')])
        @include('registers.partials.f', ['k' => 'after', 'type' => 'area', 'rows' => 2, 'label' => __('reg.f_after'), 'v' => $g->after, 'need' => 1, 'max' => 250, 'hint' => __('reg.ph_after'), 'pre' => 'af' . $g->id])@include('registers.partials.chips', ['k' => 'serious', 'q' => __('reg.q_serious'), 'help' => __('reg.q_serious_h'), 'opts' => ['no' => __('reg.yn_no'), 'yes' => __('reg.yn_yes')], 'v' => $g->after ? ($g->after_serious ? 'yes' : 'no') : null, 'good' => ['no'], 'bad' => ['yes'], 'need' => 1])
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_vv' . $g->id, 'title' => __('reg.cancel_line') . ': ' . $V::name($g->vaccine, $g->dose), 'url' => url('registers/vaccines/doses/' . $g->id . '/void'), 'save' => __('reg.cancel_line'), 'cls' => 'btn-danger'])<p class="mc-mute" style="margin-top:0">@lang('reg.void_h')</p>@include('registers.partials.f', ['k' => 'void_reason', 'label' => __('reg.why'), 'need' => 1, 'pre' => 'vv' . $g->id])@endcomponent
@endforeach
@if ($open)
    @component('blood.partials.win', ['id' => 'w_copy', 'title' => __('reg.copy_card'), 'url' => $u . '/elsewhere', 'save' => __('messages.save')])
        <p class="mc-mute" style="margin-top:0">@lang('reg.copy_card_h')</p><div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'card_no', 'label' => __('reg.f_card_no'), 'v' => $file->card_no, 'max' => 40, 'pre' => 'co'])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'guardian', 'label' => __('reg.f_guardian'), 'v' => $file->guardian, 'max' => 150, 'pre' => 'co'])</div></div>
        <div data-f="day"><div class="err" role="alert"></div></div><div class="rg-days">@foreach ($copy as $x)@include('registers.partials.f', ['k' => 'day[' . $x['key'] . ']', 'err_on' => 'day_' . $x['key'], 'type' => 'date', 'label' => $V::name($x['v'], $x['n']), 'upto' => $t, 'pre' => 'co'])@endforeach</div>
    @endcomponent
    @if ($can)@component('blood.partials.win', ['id' => 'w_course', 'title' => __('reg.course_new'), 'url' => $u . '/course', 'save' => __('reg.begin')])
        <p class="mc-mute" style="margin-top:0">@lang('reg.course_h')</p>@include('registers.partials.chips', ['k' => 'course', 'q' => __('reg.q_course'), 'opts' => collect($can)->mapWithKeys(fn ($k) => [$k => __('reg.v_' . $k) . (($fe = $V::fee($c->business_id, $k)) > 0 ? ' · ' . app(\App\Utils\Util::class)->num_f($fe, true) : '')])->all(), 'v' => null, 'need' => 1])
    @endcomponent @endif
    @component('blood.partials.win', ['id' => 'w_close', 'title' => __('reg.no_more'), 'url' => $u . '/close', 'save' => __('messages.save')])@include('registers.partials.chips', ['k' => 'closed_why', 'q' => __('reg.q_closed'), 'opts' => collect($V::CLOSED)->mapWithKeys(fn ($k) => [$k => __('reg.cl_' . $k)])->all(), 'v' => null, 'need' => 1])@endcomponent
@endif
@include('registers.partials.js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var f = document.getElementById('vac_give'); if (! f) { return; }
    var all = document.getElementById('vac_all');
    if (all) { all.addEventListener('click', function () { f.querySelectorAll('#vac_now input[type=checkbox]').forEach(function (b) { b.checked = true; }); }); }
    f.querySelectorAll('.rg-pick select').forEach(function (s) { s.addEventListener('change', function () { var n = s.parentNode.querySelector('.rg-no'); n.style.display = s.value === 'other' ? '' : 'none'; if (s.value === 'other') { n.focus(); } else { n.value = ''; } }); });
});
</script>
@endsection
