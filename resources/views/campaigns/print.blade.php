@extends('layouts.app')
@section('title', __('campaign.print'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php $next = $c->printed_to + 1; $many = min(300, max(50, $c->target && $c->target > $c->printed_to ? $c->target - $c->printed_to : 50)); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('campaign.print') <small>{{ $c->name }}</small></h1></section>
<section class="content th-page rg-page">
    <p class="cam-sub"><a href="{{ url('campaigns/' . $c->id) }}">&larr; {{ $c->name }}</a></p>
    <form class="th-form" id="cam_print" data-url="{{ url('campaigns/' . $c->id . '/do/print') }}" autocomplete="off">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card">
            @include('registers.partials.chips', ['k' => 'what', 'q' => __('campaign.pr_what'), 'opts' => ['form' => __('campaign.pr_form'), 'list' => __('campaign.pr_list'), 'slips' => __('campaign.pr_slips')], 'v' => 'form', 'plain' => 1])
            <p class="mc-mute" data-if="what=form">@lang('campaign.pr_form_h')</p><p class="mc-mute" data-if="what=list" style="display:none">@lang('campaign.pr_list_h')</p><p class="mc-mute" data-if="what=slips" style="display:none">@lang('campaign.pr_slips_h')</p>
            <div class="row" style="margin-top:12px"><div class="col-xs-6 col-sm-3">@include('registers.partials.f', ['k' => 'from', 'type' => 'number', 'label' => __('campaign.f_from'), 'v' => $next, 'need' => 1, 'max' => 5])</div><div class="col-xs-6 col-sm-3">@include('registers.partials.f', ['k' => 'to', 'type' => 'number', 'label' => __('campaign.f_to'), 'v' => $next + $many - 1, 'need' => 1, 'max' => 5])</div></div>
            @if ($c->printed_to)<p class="mc-mute">{{ __('campaign.pr_done', ['n' => $c->printed_to]) }}</p>@endif
            <div data-if="what=form">@include('registers.partials.chips', ['k' => 'per', 'q' => __('campaign.pr_per'), 'opts' => [2 => __('campaign.pr_per2'), 1 => __('campaign.pr_per1')], 'v' => count($c->tests) + count((array) $c->questions) > 9 ? 1 : 2, 'plain' => 1])</div>
            @include('registers.partials.chips', ['k' => 'lang', 'q' => __('campaign.pr_lang'), 'opts' => ['en' => 'English', 'fr' => 'Français'], 'v' => app()->getLocale() === 'fr' ? 'fr' : 'en', 'plain' => 1])
            @include('theatre.partials.ask')<button type="submit" class="btn btn-success btn-lg th-save">@lang('campaign.pr_go')</button></div>
    </form>
</section>
@include('registers.partials.js')
@endsection
