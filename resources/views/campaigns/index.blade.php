@extends('layouts.app')
@section('title', __('campaign.menu'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php $K = \App\Utils\Campaigns::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('campaign.menu')</h1></section>
<section class="content th-page" id="cam_list">
    @include('campaigns.tabs', ['on' => 'list'])
    @if ($wait)<div class="th-card now"><h3>{{ trans_choice('campaign.n_wait', $wait, ['n' => $wait]) }}<span class="go"><a class="btn btn-primary" href="{{ url('campaigns/follow') }}">@lang('campaign.see_them')</a></span></h3></div>@endif
    @forelse ($list as $c)
        @php $st = $K::state($c); @endphp
        <a class="th-row {{ ['now' => 'run', 'after' => 'emergency', 'closed' => 'ok off'][$st] ?? '' }}" href="{{ url('campaigns/' . $c->id) }}">
            <div class="m"><div><b style="font-size:16.5px">{{ $c->name }}</b> <span class="th-tag {{ $st === 'now' ? 'run' : ($st === 'closed' ? 'ok' : ($st === 'after' ? 'urgent' : '')) }}">{{ __('campaign.st_' . $st) }}</span></div>
                <div>{{ $c->starts_on->format('d/m/Y') }}{{ $c->ends_on->eq($c->starts_on) ? '' : ' – ' . $c->ends_on->format('d/m/Y') }}{{ $c->place ? ' · ' . $c->place : '' }}</div>
                <div class="mc-mute">{{ $c->number }} · {{ collect($c->tests)->map(fn ($t) => $K::testName($t))->implode(', ') }}</div></div>
            <div class="x"><b style="font-size:19px">{{ $c->people_count }}</b>{{ $c->target ? ' / ' . $c->target : '' }}<div class="mc-mute">@lang('campaign.people')</div></div>
        </a>
    @empty
        <div class="th-card text-center" style="padding:34px"><b>@lang('campaign.empty')</b><p class="mc-mute">@lang('campaign.empty_h')</p>@if ($K::mayManage())<p><a href="{{ url('campaigns/new') }}" class="btn btn-success">@lang('campaign.new')</a></p>@endif</div>
    @endforelse
    {{ $list->links() }}
</section>
@endsection
