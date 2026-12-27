@extends('layouts.app')
@section('title', __('caesar.title'))

{{-- PosInnova: the caesareans of a month, those decided and not done, the births to write (App\Utils\CaesareanCare). $month, $m, $waiting, $missing --}}
@section('content')
@include('theatre.partials.style')
@php
    $Cs = \App\Utils\CaesareanCare::class;
    $see = \App\Utils\TheatreSafety::maySee();
    $lab = \App\Utils\Partograph::mayView(auth()->user());
    $wr = $Cs::mayWriteBirth();
    $dec = $Cs::mayDecide();
    $min = fn ($n) => \App\Utils\TheatreSafety::minutes($n);
    $t = fn ($d) => $d ? $d->format($d->isToday() ? 'H:i' : 'd/m H:i') : '';
    $mn = $month->copy()->locale(app()->getLocale())->isoFormat('MMMM YYYY');
@endphp
<style>
    .cs-k { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 12px; } .cs-k .th-card { margin: 0; } .cs-k b { display: block; font-size: 26px; line-height: 1.2; }
    .cs-bar { display: flex; align-items: center; gap: 10px; margin-top: 8px; } .cs-bar .n { flex: 0 0 46%; max-width: 330px; } .cs-bar .l { flex: 1 1 auto; background: #f1f5f9; border-radius: 6px; height: 12px; overflow: hidden; } .cs-bar .l i { display: block; height: 100%; background: #0e7490; border-radius: 6px; }
</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('caesar.title') <small>@lang('caesar.sub')</small></h1></section>
<section class="content th-page" id="cs_index">
    <div class="th-bar">
        @if ($lab && \App\Utils\Partograph::on(session('user.business_id')))<a class="btn btn-default" href="{{ url('labour') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('labour.title')</a>@endif
        @if ($dec)<a class="btn btn-danger" href="{{ url('caesareans/new') }}" id="cs_need"><i class="fas fa-procedures" aria-hidden="true"></i> @lang('caesar.need')</a>@endif
    </div>

    @if ($missing->isNotEmpty())
        <div class="mc-hd"><i class="fas fa-baby" aria-hidden="true"></i> @lang('caesar.to_write') ({{ $missing->count() }})</div>
        @foreach ($missing as $b)
            <div class="th-row emergency" id="miss{{ $b->id }}"><div class="m"><div class="th-op">{{ optional($b->patient)->name }}</div><div class="mc-mute">{{ $b->procedure_name }} · {{ $b->ended_at->format('d/m H:i') }}</div></div>
                <div class="x">@if ($wr)<a class="btn btn-success" href="{{ url('deliveries/create?theatre_booking_id=' . $b->id) }}">@lang('caesar.record')</a>@else<span class="mc-mute">@lang('caesar.no_birth_who')</span>@endif</div></div>
        @endforeach
    @endif

    @if ($waiting->isNotEmpty())
        <div class="mc-hd"><i class="fas fa-clock" aria-hidden="true"></i> @lang('caesar.waiting') ({{ $waiting->count() }})</div>
        @foreach ($waiting as $c)
            @php $born = $Cs::bornSince($c); $fid = 'cs_back' . $c->id; $off = $c->state_now !== 'running' && $dec; @endphp
            <div class="th-row {{ $c->state_now === 'running' ? 'run' : ($c->urgency === 'emergency' ? 'emergency' : '') }}" id="cs{{ $c->id }}" style="display:block">
                <div class="th-op">{{ optional($c->mother)->name }} @if ($c->urgency !== 'planned')<span class="th-tag {{ $c->urgency }}">{{ __('theatre.urg_' . $c->urgency) }}</span>@endif</div>
                <div>{{ __('caesar.s_' . $c->state_now, ['time' => $t($c->decided_at), 'at' => $c->booking ? $t($c->state_now === 'running' ? $c->booking->started_at : $c->booking->scheduled_at) : '']) }}</div>
                <div class="mc-mute">{{ $Cs::why($c) }}</div>
                @if ($born)<div class="mc-red" style="font-weight:600">{{ __('caesar.born_since', ['time' => $born->delivery_date->format('d/m H:i')]) }}</div>@endif
                <div class="th-bar" style="margin:10px 0 0">
                    @if ($c->booking && $see && $c->state_now !== 'asked')<a class="btn btn-default" href="{{ url('theatre/' . $c->booking->id) }}">@lang('caesar.see_op')</a>
                    @elseif ($c->state_now === 'asked' && $c->ask && $c->ask->procedure_id && \App\Utils\TheatreSafety::mayBook())<a class="btn btn-success" href="{{ url('theatre/create?ask=' . $c->ask->id) }}">@lang('oppre.choose_day')</a>@endif
                    @if ($c->watch && $c->watch->status === 'open' && $lab)<a class="btn btn-default" href="{{ url('labour/' . $c->labour_watch_id) }}">@lang('caesar.labour')</a>@endif
                    @if ($off)<button type="button" class="btn btn-default" data-th-show="{{ $fid }}">@lang('caesar.back')</button>@endif
                </div>
                @if ($off)@include('maternity.caesarean.back_form', ['cs_c' => $c, 'fid' => $fid])@endif
            </div>
        @endforeach
    @endif

    <div class="th-bar" style="margin-top:20px">
        <a class="btn btn-default" href="{{ url('caesareans?month=' . $month->copy()->subMonth()->format('Y-m')) }}" aria-label="@lang('caesar.prev')" id="cs_prev"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
        <b style="font-size:19px">{{ mb_strtoupper(mb_substr($mn, 0, 1)) . mb_substr($mn, 1) }}</b>
        @if ($month->copy()->addMonth()->lte(today()))<a class="btn btn-default" href="{{ url('caesareans?month=' . $month->copy()->addMonth()->format('Y-m')) }}" aria-label="@lang('caesar.next')"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>@endif
    </div>
    <div class="cs-k" id="cs_figures">
        <div class="th-card">@lang('caesar.births')<b>{{ $m['births'] }}</b></div>
        <div class="th-card">@lang('caesar.by_cs')<b>{{ $m['cs'] }}</b>@if ($m['rate'] !== null)<span class="mc-mute">{{ __('caesar.rate', ['n' => str_replace('.', app()->getLocale() === 'fr' ? ',' : '.', (string) $m['rate'])]) }}</span>@endif</div>
        <div class="th-card">@lang('caesar.unplanned')<b>{{ $m['fast'] }}</b><span class="mc-mute">{{ trans_choice('caesar.planned_n', $m['planned'], ['n' => $m['planned']]) }}</span></div>
        <div class="th-card">@lang('caesar.median')<b>{{ $m['median'] !== null ? $min($m['median']) : '—' }}</b><span class="mc-mute">{{ $m['timed'] ? __('caesar.median_h', ['n' => $m['timed']]) . ' · ' . __('caesar.in30', ['n' => $m['in30']]) : __('caesar.median_none') }}</span></div>
    </div>
    @if ($m['reasons']->isNotEmpty())
        <div class="th-card"><h3>@lang('caesar.reasons')</h3>
            @foreach ($m['reasons'] as $r => $n)<div class="cs-bar"><span class="n">{{ __('caesar.r_' . $r) }}</span><span class="l"><i style="width:{{ round($n * 100 / max(1, $m['reasons']->max())) }}%"></i></span><b>{{ $n }}</b></div>@endforeach
        </div>
    @endif

    <div class="mc-hd"><i class="fas fa-list" aria-hidden="true"></i> @lang('caesar.list') ({{ $m['rows']->count() }})</div>
    @forelse ($m['rows'] as $r)
        <div class="th-row {{ $r->b && $r->babies->isEmpty() ? '' : 'ok' }}">
            <div class="h" style="font-size:15px">{{ $r->at->format('d/m') }}<br><span class="mc-mute" style="font-weight:400">{{ $r->at->format('H:i') }}</span></div>
            <div class="m">
                <div class="th-op">@if ($r->b && $see)<a href="{{ url('theatre/' . $r->b->id) }}">{{ optional($r->mother)->name }}</a>@else{{ optional($r->mother)->name }}@endif @if ($r->b && $r->b->urgency && $r->b->urgency !== 'planned')<span class="th-tag {{ $r->b->urgency }}">{{ __('theatre.urg_' . $r->b->urgency) }}</span>@endif</div>
                <div><b>@lang('caesar.card_why'):</b> {{ $r->c ? $Cs::why($r->c) : __('caesar.no_why') }}</div>
                @foreach ($r->babies as $d)<div>@if ($wr || auth()->user()->can('antenatal.view'))<a href="{{ url('deliveries/' . $d->id) }}">{{ optional($d->baby)->name ?: $d->ref_no }}</a>@else{{ optional($d->baby)->name ?: $d->ref_no }}@endif, {{ __('caesar.born', ['time' => $d->delivery_date->format('H:i')]) }}</div>@endforeach
                @if (! $r->b)<div class="mc-mute">@lang('caesar.no_op_row')</div>@elseif ($r->babies->isEmpty() && $r->b->outcome !== 'stopped')<div class="mc-red" style="font-weight:600">{{ __('caesar.s_over', ['at' => optional($r->b->ended_at)->format('H:i')]) }}</div>@endif
            </div>
            @if ($r->min !== null)<div class="x"><b>{{ $min($r->min) }}</b><div class="mc-mute">@lang('caesar.median')</div></div>@endif
        </div>
    @empty
        <div class="th-card mc-mute">@lang('caesar.none')</div>
    @endforelse
</section>
@include('theatre.partials.js')
@endsection
