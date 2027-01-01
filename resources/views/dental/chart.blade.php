{{-- the chart: $sets (adult | milk), $marks, $tap (the teeth are buttons) --}}
@php $D = \App\Utils\DentalCare::class; $by = $marks->groupBy('tooth'); @endphp
@foreach ($sets as $set)
<div class="tt-wrap {{ $set === 'milk' ? 'milk' : '' }}">
    @foreach ($D::rows($set === 'milk') as $i => $row)<div class="tt-q {{ $i % 2 ? '' : 'r' }}"><h4>{{ __('dental.q_' . [1, 2, 4, 3][$i]) }}</h4>
        @foreach ($row as $t)@php $l = $by->get($t, collect()); $kinds = $l->map(fn ($m) => $D::kind($m->state)); $k = $kinds->contains('need') ? 'need' : ($kinds->contains('fixed') ? 'fixed' : ($kinds->contains('gone') ? 'gone' : '')); $say = $t . ' · ' . $D::toothWords($t) . ($l->isNotEmpty() ? ': ' . $l->map(fn ($m) => $D::markWords($m))->implode(', ') : ''); @endphp
        @if (! empty($tap))<button type="button" class="tt {{ $k }}" data-tooth="{{ $t }}" data-th-open="w_mark" data-set="{{ json_encode(['teeth' => $t, 'tooth_words' => $t . ' · ' . $D::toothWords($t)]) }}" title="{{ $say }}" aria-label="{{ $say }}">@include('dental.tooth'){{ $t }}</button>@else<div class="tt {{ $k }}" title="{{ $say }}">@include('dental.tooth'){{ $t }}</div>@endif
        @endforeach</div>@endforeach
</div>
@endforeach
