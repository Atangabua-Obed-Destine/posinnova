{{-- PosInnova hospital: the coma scores of a stay or a visit, newest first, with the trend ($comas, oldest first; $id) --}}
@php
    $C = \App\Utils\ComaScore::class;
    $last = $comas->last();
    $scale = optional($last)->scale;
    $trend = $comas->where('scale', $scale)->whereNotNull('total')->map(fn ($r) => ['t' => $r->observed_at->format('d/m H:i'), 'y' => (int) $r->total])->values();
@endphp
@if ($last)
<div class="pi-coma-hist" id="{{ $id }}">
    <div class="pi-coma-hist-head">
        <strong><i class="fas fa-brain" aria-hidden="true"></i> @lang('coma.readings')</strong>
        <span class="pi-coma-hist-now" style="background:{{ $C::colour($last) }}">{{ $C::short($last) ?: '—' }}</span>
        @if ($b = $C::band($last))<span style="color:{{ $C::colour($last) }};font-weight:700">{{ __('coma.band_' . $b) }}</span>@endif
    </div>
    @if ($trend->count() >= 2)
        <div style="max-width:300px">@include('nursing.partials.sparkline', ['series' => $trend, 'label' => __('coma.scale_' . $scale), 'unit' => '/' . $C::MAX[$scale], 'color' => '#4338ca', 'lo' => $scale === 'blantyre' ? 3 : 13, 'hi' => $C::MAX[$scale]])</div>
    @endif
    <ul class="pi-coma-hist-list">
        @foreach ($comas->reverse()->take(12) as $r)
            <li><span class="pi-coma-hist-t">{{ $r->observed_at->format('d/m H:i') }}</span>
                <span style="color:{{ $C::colour($r) }};font-weight:700">{{ $C::short($r) ? __('coma.scale_' . $r->scale) . ' ' . $C::short($r) : '' }}</span>
                <span>{{ trim(implode(' · ', array_filter([$C::pupilsLine($r), $r->limbs && $r->limbs !== 'normal' ? __('coma.limbs_' . $r->limbs) : null]))) }}</span>
                <small class="text-muted">{{ trim(optional($r->recordedBy)->user_full_name) }}</small></li>
        @endforeach
    </ul>
</div>
@once
<style>
    .pi-coma-hist { border: 1px solid #c7d2fe; background: #f5f7ff; border-radius: 12px; padding: 10px 12px; margin-bottom: 14px; }
    .pi-coma-hist-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 6px; }
    .pi-coma-hist-now { color: #fff; border-radius: 999px; padding: 2px 10px; font-weight: 700; }
    .pi-coma-hist-list { list-style: none; padding: 0; margin: 6px 0 0; font-size: 13px; }
    .pi-coma-hist-list li { display: flex; flex-wrap: wrap; gap: 4px 10px; padding: 4px 0; border-top: 1px solid #e0e7ff; }
    .pi-coma-hist-t { color: #475467; min-width: 80px; }
</style>
@endonce
@endif
