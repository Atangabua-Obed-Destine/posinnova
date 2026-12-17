@extends('layouts.app')
@section('title', __('medchart.title'))

@section('content')
@include('medicine_chart.partials.style')
@php
    $may = \App\Utils\MedicineChart::mayGive();
    $C = \App\Utils\MedicineChart::class;
    $x = fn ($p, $d) => json_encode($C::sheet($p['adm'], $d), JSON_UNESCAPED_UNICODE);
    $now = collect($board)->filter(fn ($p) => $p['now'] || $p['unset'])->values();
    $rest = collect($board)->filter(fn ($p) => ! $p['now'] && ! $p['unset'])->values();
    $next = collect($board)->flatMap(fn ($p) => collect($p['next'])->map(fn ($d) => $d + ['p' => $p]))->sortBy(fn ($d) => $d['due']->timestamp);
    $without = $in_bed - count($board);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('medchart.title') <small>@lang('medchart.sub')</small></h1></section>
<section class="content" id="mc_round">
    @include('medicine_chart.partials.tabs', ['on' => $tab])

    @if ($tab === 'now')
        <div class="mc-figs">
            <div><small>@lang('medchart.n_late')</small><b class="{{ $n['late'] ? 'mc-red' : '' }}">{{ $n['late'] }}</b></div>
            <div><small>@lang('medchart.n_now')</small><b>{{ $n['now'] - $n['late'] }}</b></div>
            <div><small>@lang('medchart.n_patients')</small><b>{{ $n['patients'] }}</b></div>
        </div>
        @if (! $in_bed)
            <div class="mc-p quiet text-center" style="padding:30px">@lang('medchart.nobody')</div>
        @elseif ($now->isEmpty())
            <div class="mc-p quiet text-center" style="padding:30px"><i class="fas fa-check-circle mc-green" style="font-size:28px" aria-hidden="true"></i><br><b>@lang('medchart.all_done')</b>
                @if ($next->isNotEmpty())<br>{{ __('medchart.next_is', ['time' => $next->first()['due']->format('H:i')]) }}@endif</div>
        @endif
        @foreach ($now as $p)@include('medicine_chart.partials.patient')@endforeach
        @if ($rest->isNotEmpty())
            <details class="mc-more"><summary>{{ trans_choice('medchart.nothing_now', $rest->count(), ['n' => $rest->count()]) }}</summary>
                @foreach ($rest as $p)@include('medicine_chart.partials.patient')@endforeach
            </details>
        @endif
        @if ($without > 0)<p class="mc-mute">{{ trans_choice('medchart.no_chart', $without, ['n' => $without]) }}</p>@endif
    @else
        @forelse ($next->groupBy(fn ($d) => $d['due']->format('Y-m-d H:i')) as $at => $list)
            <div class="mc-hd"><span class="mc-h grey">{{ $list->first()['due']->format('H:i') }}@if (! $list->first()['due']->isToday())<small>@lang('medchart.tomorrow')</small>@endif</span> {{ trans_choice('medchart.doses_n', $list->count(), ['n' => $list->count()]) }}</div>
            <div class="mc-p quiet" style="padding:2px 14px">
                @foreach ($list->sortBy(fn ($d) => optional($d['p']['adm']->ward)->name . sprintf('%012s', optional($d['p']['adm']->bed)->bed_number)) as $d)
                    @php $a = $d['p']['adm']; @endphp
                    <div class="mc-d" style="margin-top:0;{{ $loop->first ? 'border-top:0' : '' }}"><div class="mc-w"><strong>{{ $d['m']->drug_name }}</strong> {{ collect([$d['m']->dose, $d['m']->route])->filter()->implode(' · ') }}
                        <small>{{ $a->bed ? __('medchart.bed', ['bed' => $a->bed->bed_number]) . ' · ' : '' }}{{ optional($a->patient)->name }}@if (! $ward_id) · {{ optional($a->ward)->name }}@endif
                        @if ($s = $C::supply($d['m'])) · <span class="mc-amber">{{ $s }}</span>@endif</small></div></div>
                @endforeach
            </div>
        @empty
            <div class="mc-p quiet text-center" style="padding:30px">@lang('medchart.nothing_next')</div>
        @endforelse
    @endif
    <p class="mc-mute"><small>{{ __('medchart.updated', ['time' => now()->format('H:i')]) }}</small></p>
</section>
@if ($tab === 'now')@include('medicine_chart.partials.windows')@endif
@endsection

@section('javascript')
<script>
// up to date without losing what is being written
setInterval(function () { if (! document.hidden && ! document.querySelector('.modal.in')) { location.reload(); } }, 150000);
</script>
@endsection
