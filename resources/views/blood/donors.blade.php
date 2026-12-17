@extends('layouts.app')
@section('title', __('blood.tab_donors'))

@section('content')
@include('theatre.partials.style')
@php $B = \App\Utils\BloodBank::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.menu') <small>@lang('blood.tab_donors')</small></h1></section>
<section class="content th-page">
    @include('blood.partials.tabs', ['on' => 'donors'])
    <form method="GET" class="th-bar">
        @if (! $ready)<input type="search" name="q" value="{{ $q }}" class="form-control" style="width:260px;max-width:100%;min-height:42px" placeholder="@lang('blood.find_donor')" aria-label="@lang('blood.find_donor')">@endif
        <select name="group" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('lang_v1.blood_group')"><option value="">@lang('blood.all_groups')</option>@if (count($groups) > 1)<option value="{{ implode(',', $groups) }}" selected>{{ implode(', ', $groups) }}</option>@endif @foreach ($B::GROUPS as $g)<option {{ $groups === [$g] ? 'selected' : '' }}>{{ $g }}</option>@endforeach</select>
        <label style="margin:0;font-weight:600"><input type="checkbox" name="ready" value="1" {{ $ready ? 'checked' : '' }} style="width:18px;height:18px;vertical-align:-4px"> @lang('blood.only_ready')</label>
        <button class="btn btn-default">@lang('blood.search')</button>
    </form>
    @if ($ready)<p class="mc-mute">@lang('blood.ready_help')</p>@endif
    <div class="th-card">
        @forelse ($list as $d)
            @php [$can, $from] = $B::canGive($d); @endphp
            <div class="bl-line"><div class="m"><a href="{{ url('blood-bank/donors/' . $d->id) }}"><b>{{ $d->name }}</b></a> @if ($d->blood_group)<span class="bl-g">{{ $d->blood_group }}</span>@endif<div class="mc-mute">{{ collect([$d->age !== null ? __('theatre.p_age', ['n' => $d->age]) : null, $d->address])->filter()->implode(' · ') }}</div></div>
                <div>@if ($can === 'ok')<span class="th-tag ok">@lang('blood.can_give')</span>@elseif ($can === 'later')<span class="th-tag">{{ __('blood.from_day', ['date' => $from->format('d/m/Y')]) }}</span>@else<span class="th-tag r">@lang('blood.fit_never')</span>@endif</div>
                <div class="go">@if ($d->phone)<a class="btn btn-default" href="tel:{{ preg_replace('/[^\d+]/', '', $d->phone) }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ $d->phone }}</a>@endif @if ($can === 'ok')<a class="btn btn-default" href="{{ url('blood-bank/donate?donor_id=' . $d->id) }}">@lang('blood.gives_today')</a>@endif</div></div>
        @empty<p class="text-center" style="padding:24px;margin:0"><b>{{ __($ready ? 'blood.none_ready' : 'blood.nothing') }}</b></p>@endforelse
    </div>
    @if (! $ready){{ $list->links() }}@endif
</section>
@include('blood.partials.js')
@endsection
