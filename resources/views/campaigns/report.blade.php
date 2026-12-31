@extends('layouts.app')
@section('title', __('campaign.report'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
<style>#cam_report h3 { margin: 18px 0 6px; font-size: 16.5px; font-weight: 700; } #cam_report h3:first-child { margin-top: 0; } #cam_report .th-tbl { min-width: 0; } #cam_report .cam-ages { min-width: 460px; } #cam_report td:first-child, #cam_report .cam-num td { overflow-wrap: anywhere; } .cam-ages td { white-space: nowrap; }</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('campaign.report') <small>{{ $c->name }}</small></h1></section>
<section class="content th-page">
    <p class="cam-sub"><a href="{{ url('campaigns/' . $c->id) }}">&larr; {{ $c->name }}</a></p>
    <div class="th-bar no-print"><a class="btn btn-primary" href="{{ url('campaigns/' . $c->id . '/report/print') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('campaign.report_print')</a>@if (\App\Utils\Campaigns::mayManage())<a class="btn btn-default" href="{{ url('campaigns/' . $c->id . '/lines') }}">@lang('campaign.excel')</a>@endif</div>
    <div class="mc-figs"><div><small>@lang('campaign.people')</small><b>{{ $x['people'] }}{{ $c->target ? ' / ' . $c->target : '' }}</b></div><div><small>@lang('campaign.fg_need')</small><b>{{ $x['need'] }}</b></div><div><small>@lang('campaign.fg_came')</small><b>{{ $x['came'] }}</b></div></div>
    <div class="th-card" id="cam_report">@include('campaigns.numbers', ['tb' => 'th-tbl cam-num'])</div>
</section>
@include('registers.partials.js')
@endsection
