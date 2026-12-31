@extends('layouts.app')
@section('title', __('refer.menu'))

@section('content')
@include('theatre.partials.style')
@include('referrals.style')
@php $R = \App\Utils\HospitalReferrals::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('refer.menu') <small>@lang('refer.sub')</small></h1></section>
<section class="content th-page rg-page">
    <nav class="rf-tabs"><a href="?tab=in" class="{{ $in ? 'on' : '' }}" {!! $in ? 'aria-current="page"' : '' !!}>@lang('refer.tab_in')</a><a href="?tab=out" class="{{ $in ? '' : 'on' }}" {!! $in ? '' : 'aria-current="page"' !!}>@lang('refer.tab_out')</a></nav>
    <div class="th-card" id="rf_list">
        @forelse ($list as $r)@php $st = $R::state($r); @endphp
            <div class="bl-line"><div class="m"><a href="{{ url('referrals/' . $r->id) }}"><b>{{ optional($r->patient)->name }}</b></a> @include('referrals.tag', ['here' => $in])
                    <div>{{ collect([$R::serviceName($r), $in ? __('refer.from_x', ['place' => optional($r->from)->name]) : __('refer.to_x', ['place' => $r->to_name])])->filter()->implode(' · ') }}</div>
                    <div class="mc-mute">{{ collect([__('refer.sent_on', ['date' => $r->created_at->format('d/m/Y H:i')]), in_array($st, ['asked', 'booked'], true) ? $R::whenWords($r) : null, in_array($st, ['declined', 'cancelled'], true) ? $R::why($r) : null, $in ? null : trim(optional($r->sender)->user_full_name)])->filter()->implode(' · ') }}</div>
                    @if (! $in && $R::late($r, $st))<div style="color:#b42318;font-weight:600">@lang('refer.late')</div>@endif</div>
                <div class="go"><a class="btn {{ $in && $st === 'sent' ? 'btn-primary' : 'btn-default' }}" href="{{ url('referrals/' . $r->id) }}">@lang('sguide.open')</a></div></div>
        @empty<p class="mc-mute">{{ __($in ? 'refer.none_in' : 'refer.none_out') }}</p>@endforelse
    </div>
    {{ $list->links() }}
</section>
@endsection
