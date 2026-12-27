@extends('layouts.app')
@section('title', $s->name)

@section('content')
@include('theatre.partials.style')
@include('theatre.instruments.style')
@php $C = \App\Utils\SterileCare::class; $who = fn ($u) => trim((string) optional($u)->user_full_name); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $s->name }}</h1></section>
<section class="content th-page" id="st_history" style="max-width:900px">
    <p><a href="{{ url('theatre/instruments') }}" class="btn btn-default" style="min-height:42px"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('sterile.title')</a></p>
    <div class="th-card"><p style="font-weight:600">{{ $C::line($s) }}</p>@if ($s->pieces)<p>{{ trans_choice('sterile.n_pieces', $s->pieces, ['n' => $s->pieces]) }}</p>@endif @if ($s->content)<p style="white-space:pre-line">{{ $s->content }}</p>@endif</div>
    @foreach ($packs as $p)
        @php $l = $p->batch; @endphp
        @continue(! $l)
        <div class="th-row st-row {{ $l->failed_at ? 'emergency' : 'ok' }}"><div class="th-op">{{ $l->started_at->format('d/m/Y H:i') }} <span class="th-sub">{{ $l->ref_no }} · {{ optional($l->machine)->name }}{{ $l->starter ? ' · ' . $who($l->starter) : '' }}</span></div>
            <div class="{{ $l->failed_at ? 'mc-red' : '' }}">{{ $l->failed_at ? __('sterile.failed', ['why' => __('sterile.f_' . $l->fail_reason)]) : ($l->done_at ? __($l->strip === 'none' ? 'sterile.no_proof' : 'sterile.proved') : __('sterile.l_in', ['machine' => optional($l->machine)->name])) }}</div>
            @if ($p->found !== null)<div class="{{ $p->found_note ? 'mc-amber' : 'mc-mute' }}">{{ trans_choice('sterile.n_pieces', $p->found, ['n' => $p->found]) }}{{ $p->found_note ? ': ' . $p->found_note : '' }}</div>@endif
            @if ($p->used_at)<div>{{ __('sterile.l_used', ['for' => $C::usedFor($p), 'date' => $p->used_at->format('d/m/Y')]) }}{{ $p->user ? ' · ' . $who($p->user) : '' }}{{ $p->why_anyway ? ' · ' . $p->why_anyway : '' }}</div>@elseif ($p->spoiled_at)<div>{{ __('sterile.sp_' . $p->spoiled) }} ({{ $p->spoiled_at->format('d/m/Y') }})</div>@endif
            @if ($p->checked_at)<div class="mc-green">{{ __('sterile.checked_by', ['name' => $who($p->checker), 'date' => $p->checked_at->format('d/m/Y')]) }}: {{ $p->checked_words }}</div>@endif</div>
    @endforeach
    {{ $packs->links() }}
</section>
@endsection
