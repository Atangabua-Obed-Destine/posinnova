@extends('layouts.app')
@section('title', __('wound.title'))

@section('content')
@include('theatre.partials.style')
@php
    $icon = ['judge' => 'fa-user-md', 'treat' => 'fa-band-aid', 'due' => 'fa-phone', 'stitches' => 'fa-cut', 'tried' => 'fa-phone-slash'];
    $wd_c = fn ($k) => \App\Utils\ClinicSettings::get($bid, $k);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('wound.title') <small>@lang('wound.sub')</small></h1></section>
<section class="content th-page" id="wd_board">
    @if (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'wounds'])@endif
    @if ($on)
        <div class="th-bar"><a class="btn btn-default" href="{{ url('theatre/wounds/figures') }}" id="wd_figs"><i class="fas fa-chart-bar" aria-hidden="true"></i> @lang('wound.figures')</a></div>
        @if ($groups->isEmpty())<div class="th-card mc-mute" id="wd_none">@lang('wound.nothing')</div>@endif
        @foreach ($icon as $g => $i)
            @continue(empty($groups[$g]))
            <div class="mc-hd" id="wdg_{{ $g }}"><i class="fas {{ $i }}" aria-hidden="true"></i> {{ __('wound.g_' . $g) }} ({{ $groups[$g]->count() }})</div>
            @foreach ($groups[$g] as $x)@include('theatre.wounds.row', ['where' => 'board', 'b' => $x['b'], 's' => $x['s'], 'bed' => $beds[$x['b']->contact_id] ?? null])@endforeach
        @endforeach
    @else<div class="th-card mc-mute">@lang('wound.is_off')</div>@endif

    @if (\App\Utils\TheatreCosts::mayManage())
        <div class="th-card" style="margin-top:18px"><h3><i class="fas fa-cog" aria-hidden="true"></i> @lang('oppre.habits') <span class="go"><button type="button" class="btn btn-default btn-sm" data-th-show="wd_set">@lang('messages.edit')</button></span></h3>
            @if ($on)<p class="mc-mute">{{ __($wd_c('wound_14') ? 'wound.set_is_14' : 'wound.set_is') }}</p>@endif
            <form class="th-form" id="wd_set" data-url="{{ url('theatre/wounds/settings') }}" style="display:none;margin-top:12px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                <div class="form-group mc-ch"><label><input type="checkbox" name="wound_on" value="1" {{ $on ? 'checked' : '' }}>@lang('wound.set_on')</label> <label><input type="checkbox" name="wound_14" value="1" {{ $wd_c('wound_14') ? 'checked' : '' }}>@lang('wound.set_14')</label></div>
                <div class="form-group"><label for="wound_words">@lang('wound.set_words')</label><textarea name="wound_words" id="wound_words" class="form-control" rows="3" maxlength="800">{{ $wd_c('wound_words') }}</textarea><p class="help-block">@lang('wound.set_words_h')</p></div>
                <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button></form></div>
    @endif
</section>
@if ($on)@include('theatre.wounds.windows')@endif
@include('theatre.partials.js')
@endsection
