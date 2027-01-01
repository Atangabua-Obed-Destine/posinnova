{{-- one tooth as dentists draw it: $t (number), $l (its marks). Red: needs care; blue: treated; crossed: not there --}}
@php
    $tq = intdiv($t, 10); $upper = in_array($tq, [1, 2, 5, 6], true); $left = in_array($tq, [1, 4, 5, 8], true); $st = $l->pluck('state')->all(); $has = fn ($s) => in_array($s, $st, true);
    $face = ['T' => $upper ? 'V' : 'L', 'B' => $upper ? 'L' : 'V', 'R' => $left ? 'M' : 'D', 'L' => $left ? 'D' : 'M', 'C' => 'O'];
    $fill = [];
    foreach ($l as $m) { if (in_array($m->state, \App\Utils\DentalCare::ON_SURFACE, true)) { $red = $m->state !== 'filled'; foreach ($face as $f => $s) { if (! $m->surfaces) { $fill[$f] = $red ? '#fecaca' : ($fill[$f] ?? '#bfdbfe'); } elseif (str_contains($m->surfaces, $s)) { $fill[$f] = $red ? '#dc2626' : ($fill[$f] ?? '#2563eb'); } } } }
    $line = $has('abscess') || $has('caries') || $has('broken') || $has('loose') ? '#dc2626' : ($has('watch') ? '#d97706' : '#64748b'); $gone = $has('missing') && ! $has('implant') && ! $has('bridge');
@endphp
<svg viewBox="0 0 40 40" aria-hidden="true"><g fill="#fff" stroke="{{ $gone ? '#cbd5e1' : $line }}" stroke-width="1.4" {!! $has('unerupted') ? 'stroke-dasharray="3 3"' : '' !!}>@foreach (['T' => '4,4 36,4 27,13 13,13', 'R' => '36,4 36,36 27,27 27,13', 'B' => '36,36 4,36 13,27 27,27', 'L' => '4,36 4,4 13,13 13,27', 'C' => '13,13 27,13 27,27 13,27'] as $f => $pts)<polygon points="{{ $pts }}" @if (isset($fill[$f])) fill="{{ $fill[$f] }}" @endif/>@endforeach</g>
    @if ($has('root'))<path d="M20 3V37" stroke="#1d4ed8" stroke-width="3"/>@endif @if ($has('crown'))<circle cx="20" cy="20" r="17.5" fill="none" stroke="#1d4ed8" stroke-width="3"/>@endif @if ($has('bridge'))<path d="M0 20H40" stroke="#1d4ed8" stroke-width="4"/>@endif
    @if ($has('implant'))<path d="M20 6V34M14 10H26M15 17H25M16 24H24" stroke="#1d4ed8" stroke-width="3"/>@endif @if ($has('abscess'))<circle cx="20" cy="{{ $upper ? 5 : 35 }}" r="4.5" fill="#dc2626"/>@endif @if ($has('loose'))<path d="M6 20q7 -8 14 0t14 0" fill="none" stroke="#dc2626" stroke-width="2.6"/>@endif
    @if ($gone)<path d="M5 5L35 35M35 5L5 35" stroke="#64748b" stroke-width="3"/>@endif</svg>
