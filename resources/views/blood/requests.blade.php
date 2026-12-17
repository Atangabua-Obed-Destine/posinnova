@extends('layouts.app')
@section('title', __('blood.tab_requests'))

@section('content')
@include('theatre.partials.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.menu') <small>@lang('blood.tab_requests')</small></h1></section>
<section class="content th-page">
    @include('blood.partials.tabs', ['on' => 'requests'])
    <form method="GET" class="th-bar">
        <select name="status" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('blood.state')" onchange="this.form.submit()"><option value="">@lang('blood.all')</option>@foreach (['open', 'done', 'cancelled'] as $k)<option value="{{ $k }}" {{ $status === $k ? 'selected' : '' }}>{{ __('blood.rs_' . $k) }}</option>@endforeach</select>
        <input type="search" name="q" value="{{ $q }}" class="form-control" style="width:240px;max-width:100%;min-height:42px" placeholder="@lang('blood.search_request')" aria-label="@lang('blood.search_request')"><button class="btn btn-default">@lang('blood.search')</button>
    </form>
    @forelse ($list as $r)@include('blood.partials.request_row')@empty<div class="th-card text-center" style="padding:34px"><b>@lang('blood.nothing')</b></div>@endforelse
    {{ $list->links() }}
</section>
@include('blood.partials.js')
@endsection
