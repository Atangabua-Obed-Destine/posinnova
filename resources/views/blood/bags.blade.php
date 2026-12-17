@extends('layouts.app')
@section('title', __('blood.tab_bags'))

@section('content')
@include('theatre.partials.style')
@php $B = \App\Utils\BloodBank::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.menu') <small>@lang('blood.tab_bags')</small></h1></section>
<section class="content th-page">
    @include('blood.partials.tabs', ['on' => 'bags'])
    <div class="th-bar">@foreach (['to_test', 'free', 'held', 'out', 'used', 'thrown', 'sent', 'all'] as $k)<a class="btn {{ $status === $k ? 'btn-primary' : 'btn-default' }}" href="{{ url('blood-bank/bags?status=' . $k) }}">{{ __('blood.st_' . $k) }}@if ($k !== 'all' && in_array($k, ['to_test', 'free', 'held', 'out']) && ! empty($n[$k])) ({{ $n[$k] }})@endif</a>@endforeach</div>
    <form method="GET" class="th-bar"><input type="search" name="q" value="{{ $q }}" class="form-control" style="width:240px;max-width:100%;min-height:42px" placeholder="@lang('blood.search_bag')" aria-label="@lang('blood.search_bag')"><button class="btn btn-default">@lang('blood.search')</button>@if ($group)<span class="th-tag">{{ $group }}</span> <a href="{{ url('blood-bank/bags?status=' . $status) }}">@lang('blood.all_groups')</a>@endif</form>
    <div class="th-card">
        @forelse ($list as $g)
            @php $r = '<span class="th-tag ' . (['free' => 'ok', 'out' => 'run', 'thrown' => 'r'][$g->status] ?? '') . '">' . e(__('blood.st_' . $g->status)) . '</span>' . ($g->status === 'to_test' ? ' <a class="btn btn-primary" href="' . url('blood-bank/bags/' . $g->id) . '#w_test">' . e(__('blood.write_tests')) . '</a>' : '') . (in_array($g->status, ['held', 'out', 'used'], true) && $g->issue ? ' <a href="' . url('blood-bank/requests/' . $g->issue->request_id) . '">' . e(optional($g->issue->patient)->name) . '</a>' : '') . ($g->status === 'thrown' && $g->thrown_why ? ' ' . e(__('blood.th_' . $g->thrown_why)) : ''); @endphp
            @include('blood.partials.bag_line', ['right' => $r])
        @empty<p class="text-center" style="padding:24px;margin:0"><b>@lang('blood.nothing')</b></p>@endforelse
    </div>
    {{ $list->links() }}
</section>
@include('blood.partials.js')
@endsection
