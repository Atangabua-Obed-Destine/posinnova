@extends('layouts.app')
@section('title', $g->number)

@section('content')
@include('theatre.partials.style')
@php
    $B = \App\Utils\BloodBank::class;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
    $t = fn ($d) => $d ? $d->format('d/m/Y H:i') : '';
    $testable = $B::testable($g);
    $donor = optional($g->donation)->donor;
@endphp
<section class="content th-page" style="max-width:900px" id="bl_bag">
    <div class="th-card">
        <div class="th-bar" style="margin-bottom:6px"><a href="{{ url('blood-bank') }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('blood.menu')</a><a class="btn btn-default btn-sm push" target="_blank" href="{{ url('blood-bank/bags/' . $g->id . '/label') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('blood.label')</a></div>
        <div><span class="th-big">{{ $g->number }}</span> @if ($g->blood_group)<span class="bl-g" style="font-size:20px">{{ $g->blood_group }}</span>@else<span class="bl-g none">@lang('blood.no_group')</span>@endif <span class="th-tag {{ ['free' => 'ok', 'out' => 'run', 'thrown' => 'r'][$g->status] ?? '' }}">{{ __('blood.st_' . $g->status) }}</span></div>
        <div>{{ __('blood.p_' . $g->product) }}{{ $g->volume ? ', ' . $g->volume . ' ml' : '' }} · <span class="{{ $g->past ? 'mc-red' : '' }}">{{ __($g->past ? 'blood.was_until' : 'blood.until', ['date' => $g->expires_on->format('d/m/Y')]) }}</span></div>
        <div class="mc-mute">
            @if ($donor){{ __('blood.given_by') }} <a href="{{ url('blood-bank/donors/' . $donor->id) }}">{{ $donor->name }}</a>, {{ $t($g->donation->came_at) }}@if ($g->donation->patient) · {{ __('blood.for_name', ['name' => $g->donation->patient->name]) }}@endif
            @else{{ __('blood.from_place', ['place' => $g->facility]) }}, {{ $t($g->created_at) }}, {{ $name($g->by) }}@if ($g->patient) · {{ __('blood.for_name', ['name' => $g->patient->name]) }}@endif @endif
            @if ($g->parent) · <a href="{{ url('blood-bank/bags/' . $g->parent_id) }}">{{ __('blood.made_from', ['n' => $g->parent->number]) }}</a>@endif
            @if ($g->parts->isNotEmpty()) · @lang('blood.separated_in') @foreach ($g->parts as $p)<a href="{{ url('blood-bank/bags/' . $p->id) }}">{{ $p->number }}</a>{{ $loop->last ? '' : ', ' }}@endforeach @endif
        </div>
        @if ($g->status === 'thrown')<div class="th-warn" style="margin:10px 0 0">{{ __('blood.th_' . $g->thrown_why) }} {{ $g->thrown_note }} · {{ $name($g->thrower) }}, {{ $t($g->thrown_at) }}</div>@elseif ($g->status === 'sent')<p>{{ __('blood.sent_to', ['place' => $g->thrown_note]) }} · {{ $name($g->thrower) }}, {{ $t($g->thrown_at) }}</p>@endif
    </div>
    @if ($g->status !== 'split')
    <div class="th-card {{ $g->status === 'to_test' ? 'now' : '' }}"><h3>@lang('blood.tests') @if ($testable)<span class="go"><button type="button" class="btn {{ $g->status === 'to_test' ? 'btn-primary' : 'btn-default' }}" data-th-open="w_test">{{ __($g->tested_at ? ($g->status === 'to_test' ? 'blood.go_on_tests' : 'blood.correct') : 'blood.write_tests') }}</button></span>@endif</h3>
        @if ($g->tested_elsewhere)<p><i class="fas fa-check-circle mc-green" aria-hidden="true"></i> {{ __('blood.tested_there', ['place' => $g->facility]) }}</p>
        @else<ul class="th-ans">@foreach ($B::TESTS as $k)<li><span>{{ __('blood.' . $k) }}</span><b class="{{ $g->{'t_' . $k} === 'pos' ? 'bad' : ($g->{'t_' . $k} ? 'mc-green' : 'mc-amber') }}">{{ __('blood.r_' . ($g->{'t_' . $k} ?: 'wait')) }}</b></li>@endforeach<li><span>@lang('lang_v1.blood_group')</span><b class="{{ $g->blood_group ? '' : 'mc-amber' }}">{{ $g->blood_group ?: __('blood.r_wait') }}</b></li></ul>
            @if ($g->tested_at)<p class="mc-mute">{{ $name($g->tester) }}, {{ $t($g->tested_at) }}{{ $g->status !== 'thrown' && $g->thrown_note ? ' · ' . __('blood.corrected', ['why' => $g->thrown_note]) : '' }}</p>@endif @endif
    </div>
    @endif
    @if ($g->issues->isNotEmpty())<div class="th-card"><h3>@lang('blood.its_patients')</h3>@foreach ($g->issues as $i)<div class="bl-line"><div class="m"><a href="{{ url('blood-bank/requests/' . $i->request_id) }}"><b>{{ optional($i->patient)->name }}</b></a> <span class="mc-mute">{{ $t($i->matched_at) }}</span></div><div><span class="th-tag">{{ __('blood.is_' . $i->status) }}</span>@if ($i->reaction_at) <span class="th-tag r">@lang('blood.reaction')</span>@endif</div></div>@endforeach</div>@endif
    @if (in_array($g->status, $B::HERE, true))
        <div class="th-bar">
            @if ($g->product === 'whole' && in_array($g->status, ['to_test', 'free'], true) && ! $g->past)<button type="button" class="btn btn-default" data-th-open="w_split">@lang('blood.split')</button>@endif
            @if ($g->status === 'free' && ! $g->past)<button type="button" class="btn btn-default" data-th-open="w_send">@lang('blood.send')</button>@endif
            <button type="button" class="btn btn-default" data-th-open="w_throw"><i class="fas fa-trash mc-red" aria-hidden="true"></i> @lang('blood.throw')</button>
        </div>
    @endif
</section>
@if ($testable)
    @component('blood.partials.win', ['id' => 'w_test', 'title' => __('blood.tests') . ' · ' . $g->number, 'url' => url('blood-bank/bags/' . $g->id . '/test'), 'save' => __('messages.save')])
        <p class="mc-mute" style="margin-top:0">@lang('blood.tests_h')</p>
        @foreach ($B::TESTS as $k)<div class="th-q"><div class="q">{{ __('blood.' . $k) }}</div><div class="mc-ch"><label class="g"><input type="radio" name="t[{{ $k }}]" value="neg" {{ $g->{'t_' . $k} === 'neg' ? 'checked' : '' }}>@lang('blood.r_neg')</label><label class="b"><input type="radio" name="t[{{ $k }}]" value="pos" {{ $g->{'t_' . $k} === 'pos' ? 'checked' : '' }}>@lang('blood.r_pos')</label><label><input type="radio" name="t[{{ $k }}]" value="" {{ $g->{'t_' . $k} ? '' : 'checked' }}>@lang('blood.r_wait')</label></div></div>@endforeach
        <div class="th-q"><div class="q">@lang('blood.bag_group')</div>@include('blood.partials.groups', ['name' => 'blood_group', 'value' => $g->blood_group, 'unknown' => __('blood.r_wait')])@if ($donor && $donor->blood_group && ! $g->blood_group)<div class="mc-mute" style="margin-top:6px">{{ __('blood.donor_was', ['g' => $donor->blood_group]) }}</div>@endif</div>
    @endcomponent
@endif
@if (in_array($g->status, $B::HERE, true))
    @component('blood.partials.win', ['id' => 'w_throw', 'title' => __('blood.throw') . ' · ' . $g->number, 'url' => url('blood-bank/bags/' . $g->id . '/throw'), 'save' => __('blood.throw'), 'cls' => 'btn-danger'])
        <label>@lang('blood.why_throw')</label><div class="mc-ch" style="margin-top:2px">@foreach ($B::THROWN as $k)@if ($k !== 'tests')<label><input type="radio" name="reason" value="{{ $k }}">{{ __('blood.th_' . $k) }}</label>@endif @endforeach</div>
        <label for="tw_n" style="margin-top:10px">@lang('blood.details')</label><input type="text" name="note" id="tw_n" class="form-control" maxlength="240">
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_send', 'title' => __('blood.send') . ' · ' . $g->number, 'url' => url('blood-bank/bags/' . $g->id . '/send'), 'save' => __('blood.send')])
        <label for="se_f">@lang('blood.which_place')</label><input type="text" name="facility" id="se_f" class="form-control" maxlength="140">
    @endcomponent
    @if ($g->product === 'whole')
    @component('blood.partials.win', ['id' => 'w_split', 'title' => __('blood.split') . ' · ' . $g->number, 'url' => url('blood-bank/bags/' . $g->id . '/split'), 'save' => __('blood.split')])
        <p class="mc-mute" style="margin-top:0">@lang('blood.split_h')</p><div class="mc-ch">@foreach (['red', 'plasma', 'platelets'] as $k)<label><input type="checkbox" name="parts[]" value="{{ $k }}" {{ $k !== 'platelets' ? 'checked' : '' }}>{{ __('blood.p_' . $k) }}</label>@endforeach</div>
    @endcomponent
    @endif
@endif
@include('blood.partials.js')
@endsection
