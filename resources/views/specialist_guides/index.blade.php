@extends('layouts.app')
@section('title', __('sguide.menu'))

@section('content')
@include('theatre.partials.style')
<style>.th-page .go a.btn { display: inline-flex; align-items: center; justify-content: center; }</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('sguide.menu') <small>@lang('sguide.sub')</small></h1></section>
<section class="content th-page rg-page">
    @if ($super)<div class="th-bar"><button type="button" class="btn btn-primary" data-th-open="w_new">@lang('sguide.new')</button></div>@endif
    @if ($super || $kept->isNotEmpty())<div class="th-card" id="sg_kept"><h3>@lang('sguide.kept')</h3>
        @forelse ($kept as $g)<div class="bl-line"><div class="m"><a href="{{ url('specialist-guides/' . $g->id) }}"><b>{{ $g->name }}</b></a> <span class="th-tag {{ $g->is_public ? 'ok' : '' }}">{{ __($g->is_public ? 'sguide.public' : 'sguide.hidden') }}</span><div class="mc-mute">{{ __('sguide.counts', ['h' => $g->places_count, 's' => $g->lines_count]) }}</div></div>
            <div class="go"><a class="btn btn-default" href="{{ route('guide.show', $g->slug) }}" target="_blank" rel="noopener">@lang('sguide.see')</a><a class="btn btn-primary" href="{{ url('specialist-guides/' . $g->id) }}">@lang('sguide.open')</a></div></div>
        @empty<p class="mc-mute">@lang('sguide.none')</p>@endforelse</div>@endif
    @if ($join)
        <div class="th-card" id="sg_mine"><h3>@lang('sguide.mine')</h3><p class="mc-mute">@lang('sguide.mine_h')</p>
            @if (! $shows)<div class="th-warn">@lang('sguide.page_off') <a href="{{ url('clinic/settings') }}">@lang('sguide.page_off_go')</a></div>@endif
            @foreach ($in as $p)<div class="bl-line"><div class="m"><b>{{ $p->guide->name }}</b><div class="mc-mute">{{ __('sguide.joined_as', ['name' => $p->name, 'date' => $p->joined_at->format('d/m/Y')]) }}</div></div>
                <div class="go">@if ($p->guide->is_public)<a class="btn btn-default" href="{{ route('guide.show', $p->guide->slug) }}" target="_blank" rel="noopener">@lang('sguide.see')</a>@endif<button type="button" class="btn btn-default" data-th-post="{{ url('specialist-guides/leave/' . $p->id) }}" data-q="@lang('sguide.q_leave')">@lang('sguide.leave')</button></div></div>@endforeach
            <form class="th-form" id="sg_join" data-url="{{ url('specialist-guides/join') }}" autocomplete="off" style="margin-top:10px"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                <div style="max-width:320px">@include('registers.partials.f', ['k' => 'code', 'label' => __('sguide.f_code'), 'max' => 12, 'need' => 1, 'help' => __('sguide.f_code_h')])</div><button type="submit" class="btn btn-success th-save">@lang('sguide.join')</button></form></div>
    @endif
</section>
@if ($super)@component('blood.partials.win', ['id' => 'w_new', 'title' => __('sguide.new'), 'url' => url('specialist-guides'), 'save' => __('messages.save')])@include('specialist_guides.settings', ['g' => null, 'super' => true, 'names' => ''])@endcomponent @endif
@include('registers.partials.js')
@endsection
