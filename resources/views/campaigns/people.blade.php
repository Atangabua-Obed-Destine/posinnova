@extends('layouts.app')
@section('title', __('campaign.forms'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php $K = \App\Utils\Campaigns::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('campaign.forms') <small>{{ $c->name }}</small></h1></section>
<section class="content th-page" id="cam_people">
    <p class="cam-sub"><a href="{{ url('campaigns/' . $c->id) }}">&larr; {{ $c->name }}</a></p>
    <form method="GET" class="th-bar no-print"><input type="search" name="q" value="{{ $q }}" class="form-control" style="width:270px;max-width:100%;min-height:42px" placeholder="@lang('campaign.find')" aria-label="@lang('campaign.find')"><button class="btn btn-default">@lang('blood.search')</button>@if (! $c->closed_at)<span class="push"></span><a class="btn btn-success" href="{{ url('campaigns/' . $c->id . '/type') }}">@lang('campaign.type')</a>@endif</form>
    <div class="th-card">@forelse ($list as $p)
        <div class="bl-line"><div class="m"><b>{{ $K::slip($c, $p->form_no) }}</b> {{ $p->name }} <span class="mc-mute">{{ collect([$p->sex ? __('reg.sex_' . $p->sex) : null, $K::age($p->age_months), $p->seen_on->format('d/m/Y')])->filter()->implode(' · ') }}</span>
            <div>@foreach ((array) $p->results as $k => $r)@if ($t = $c->test($k))<span class="{{ in_array($k, (array) $p->flags, true) ? 'mc-red' : '' }}" style="margin-right:12px">{{ $K::testName($t) }}: <b>{{ $K::words($t, $r) }}</b></span>@endif @endforeach @if ($keeper && $p->hiv)<span class="{{ $p->hiv->result === 'neg' ? '' : 'mc-red' }}"><i class="fas fa-lock" aria-hidden="true"></i> @lang('campaign.t_hiv'): <b>{{ __('reg.r_' . $p->hiv->result) }}</b></span>@endif</div>
            <div class="mc-mute">{{ collect([! $p->typed_at ? __('campaign.not_typed_yet') : null, $p->contact_id ? __('campaign.came_on', ['date' => optional($p->arrived_at)->format('d/m/Y'), 'name' => optional($p->patient)->name]) : null, $p->outcome ? __('campaign.o_' . $p->outcome) : null, $p->note])->filter()->implode(' · ') }}</div></div>
            <div class="go">@if ($p->contact_id)<button type="button" class="btn btn-default" data-th-post="{{ url('campaigns/' . $c->id . '/people/' . $p->id . '/undo') }}" data-q="@lang('campaign.q_undo')">@lang('campaign.undo')</button>@endif @if (! $c->closed_at)<a class="btn btn-default" href="{{ url('campaigns/' . $c->id . '/people/' . $p->id) }}">@lang('messages.edit')</a>@endif</div></div>
    @empty<p class="text-center" style="padding:24px;margin:0"><b>@lang('reg.nothing')</b></p>@endforelse</div>{{ $list->links() }}
</section>
@include('registers.partials.js')
@endsection
