@extends('layouts.app')
@section('title', __('campaign.type_apart'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('campaign.type_apart') <small>{{ $c->name }}</small></h1></section>
<section class="content th-page rg-page">
    <p class="cam-sub"><a href="{{ url('campaigns/' . $c->id) }}">&larr; {{ $c->name }}</a> · {{ trans_choice('campaign.n_typed', $n, ['n' => $n]) }}</p>
    <form class="th-form" id="cam_apart_form" data-url="{{ url('campaigns/' . $c->id . '/apart') }}" autocomplete="off">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div><p class="mc-mute">@lang('campaign.type_apart_h')</p>
        <div class="th-card now">@include('campaigns.who', ['p' => null])</div>
        <div class="cam-apart">@include('campaigns.hiv_part', ['h' => null, 'need' => 1])</div>
        @include('theatre.partials.ask')<button type="submit" class="btn btn-success btn-lg th-save">@lang('campaign.save_next')</button>
    </form>
</section>
@include('registers.partials.js')
@endsection
