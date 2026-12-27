@extends('layouts.app')
@section('title', __('halls.module'))

@section('content')
@include('halls.partials.styles')
@php
    $H = \App\Http\Controllers\HallController::class;
    $l = app()->getLocale() === 'fr' ? 'fr' : 'en';
    $go = fn ($month) => action([$H, 'index'], array_filter(['m' => $month->format('Y-m'), 'hall' => optional($hall)->id]));
    $money = fn ($n) => \App\Utils\HotelSite::money(session('user.business_id'), $n);
@endphp
<section class="content ht" id="hl_index">
    <div class="ht-head">
        <div><h1>{{ __('halls.module') }}</h1><p>{{ __('halls.cal_lead') }}</p></div>
        <div class="ht-actions"><a class="ht-btn" href="{{ action([$H, 'bookings']) }}">{{ __('halls.menu_bookings') }}</a>
            @if ($book)<a class="ht-btn pri" id="hl_new" href="{{ action([$H, 'create']) }}">{{ __('halls.menu_new') }}</a>@endif</div>
    </div>
    @if (! $ready)
        <a class="ht-note amber" href="{{ url('halls/setup') }}">{{ __('halls.needs_setup') }}</a>
    @endif

    <div class="hl-cols">
        <div>
            <div class="ht-card">
                <div class="hl-bar"><h2>{{ $m->copy()->locale($l)->isoFormat('MMMM YYYY') }}</h2>
                    <div class="hl-nav"><a class="ht-btn" href="{{ $go($m->copy()->subMonth()) }}" aria-label="{{ __('halls.prev') }}">‹</a>
                        @if (! $m->isSameMonth(now()))<a class="ht-btn" href="{{ $go(now()) }}">{{ __('halls.this_month') }}</a>@endif
                        <a class="ht-btn" href="{{ $go($m->copy()->addMonth()) }}" aria-label="{{ __('halls.next') }}">›</a></div></div>
                @if ($halls->count() > 1)
                <div class="hl-chips">
                    <a class="ht-chip {{ $hall ? '' : 'on' }}" href="{{ action([$H, 'index'], ['m' => $m->format('Y-m')]) }}">{{ __('halls.all_halls') }}</a>
                    @foreach ($halls as $h)
                        <a class="ht-chip {{ optional($hall)->id === $h->id ? 'on' : '' }}" href="{{ action([$H, 'index'], ['m' => $m->format('Y-m'), 'hall' => $h->id]) }}"><span class="dot" style="background:{{ $colors[$h->id] }}"></span>{{ $h->name }}</a>
                    @endforeach
                </div>
                @endif
                <div class="hl-cal" id="hl_cal">
                    @for ($i = 0; $i < 7; $i++)<div class="wd">{{ $from->copy()->addDays($i)->locale($l)->isoFormat('ddd') }}</div>@endfor
                    @for ($d = $from->copy(); $d->lte($to); $d->addDay())
                        @php $on = $days[$d->format('Y-m-d')] ?? []; @endphp
                        <div class="hl-day {{ $d->month === $m->month ? '' : 'off' }} {{ $d->isToday() ? 'today' : '' }} {{ $on ? '' : 'none' }}" data-day="{{ $d->format('Y-m-d') }}">
                            <div class="top"><span class="nb"><span class="w">{{ $d->copy()->locale($l)->isoFormat('dddd') }} </span>{{ $d->day }}</span>
                                @if ($book && $d->gte(today()))<a class="hl-add" href="{{ action([$H, 'create'], array_filter(['date' => $d->format('Y-m-d'), 'hall' => optional($hall)->id])) }}" title="{{ __('halls.add_day', ['date' => $d->format('d/m')]) }}" aria-label="{{ __('halls.add_day', ['date' => $d->format('d/m')]) }}">+</a>@endif</div>
                            @foreach (array_slice($on, 0, 4) as $b)
                                <a class="hl-ev {{ $b->status }}" style="--c:{{ $colors[$b->hall_id] ?? '#475467' }}" href="{{ action([$H, 'show'], [$b->id]) }}" title="{{ $b->hall->name }}"><strong>{{ $b->status === 'closed' ? ($b->title ?: __('halls.st_closed')) : $b->name() }}</strong>
                                    {{ $b->status === 'closed' ? '' : $b->starts_at->format('H:i') . ' · ' }}{{ $b->hall->name }}</a>
                            @endforeach
                            @if (count($on) > 4)<span class="ht-muted ht-small">{{ __('halls.more_n', ['n' => count($on) - 4]) }}</span>@endif
                        </div>
                    @endfor
                </div>
                <div class="hl-leg"><span><i style="border:2px dashed #475467"></i>{{ __('halls.legend_held') }}</span><span><i style="background:#475467"></i>{{ __('halls.legend_closed') }}</span></div>
            </div>
        </div>
        <div>
            <div class="ht-card" id="hl_waiting"><h2>{{ __('halls.wait_h') }}</h2>
                @forelse ($waiting as ['b' => $b, 'f' => $f])
                    <a class="hl-item" href="{{ action([$H, 'show'], [$b->id]) }}"><span class="r1"><strong>{{ $b->name() }}</strong><span class="hl-st hl-st-{{ $b->status }}">{{ __('halls.st_' . $b->status) }}</span></span>
                        <span class="r2">{{ $b->hall->name }} · {{ \App\Utils\Halls::when($b) }}@if ($b->status === 'held') · {{ $b->hold_until ? __('halls.until', ['t' => $b->hold_until->format('d/m')]) : __('halls.kept') }}@endif</span></a>
                @empty<p class="ht-muted">{{ __('halls.wait_none') }}</p>@endforelse
            </div>
            <div class="ht-card" id="hl_next"><h2>{{ __('halls.next_h') }}</h2>
                @forelse ($next as ['b' => $b, 'f' => $f])
                    <a class="hl-item" href="{{ action([$H, 'show'], [$b->id]) }}"><span class="r1"><strong>{{ $b->name() }}</strong></span>
                        <span class="r2">{{ $b->hall->name }} · {{ \App\Utils\Halls::when($b) }}</span>
                        <span class="r3 {{ $f['left'] > 0 ? '' : 'ok' }}" style="display:block">{{ $f['left'] > 0 ? __('halls.to_pay', ['n' => $money($f['left'])]) : __('halls.all_paid') }}</span></a>
                @empty<p class="ht-muted">{{ __('halls.next_none') }}</p>@endforelse
            </div>
            @if ($manage && $halls->isNotEmpty())
            <details class="ht-card ht-more" id="hl_close"><summary><strong>{{ __('halls.close_h') }}</strong></summary>
                <p class="ht-muted ht-small" style="margin:8px 0">{{ __('halls.close_i') }}</p>
                <form method="post" action="{{ action([$H, 'close']) }}">@csrf
                    <div class="ht-f"><label for="cl_hall">{{ __('halls.hall') }}</label><select id="cl_hall" name="hall_id" class="ht-in">@foreach ($halls as $h)<option value="{{ $h->id }}">{{ $h->name }}</option>@endforeach</select></div>
                    <div class="ht-fields"><div class="ht-f"><label for="cl_from">{{ __('halls.from') }}</label><input id="cl_from" name="from" type="date" class="ht-in" min="{{ now()->format('Y-m-d') }}" required></div>
                        <div class="ht-f"><label for="cl_to">{{ __('halls.to') }}</label><input id="cl_to" name="to" type="date" class="ht-in" min="{{ now()->format('Y-m-d') }}"></div></div>
                    <div class="ht-f"><label for="cl_why">{{ __('halls.why') }}</label><input id="cl_why" name="why" class="ht-in" maxlength="150"></div>
                    <button class="ht-btn" type="submit">{{ __('halls.close_b') }}</button>
                </form></details>
            @endif
        </div>
    </div>
</section>
@endsection
