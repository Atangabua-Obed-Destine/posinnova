{{-- what was given, line by line, and what is on the bill. $c --}}
@php $O = \App\Utils\OxygenCare::class; @endphp
<ul class="th-ans">@foreach ($c->flows as $x)<li><span>{{ $x->from_at->format('d/m H:i') }} → {{ $x->to_at ? $x->to_at->format($x->to_at->isSameDay($x->from_at) ? 'H:i' : 'd/m H:i') : __('oxygen.now') }} · {{ $O::label($x->source) }}</span><b>{{ $O::n($x->lpm) }} L/min · {{ __('oxygen.d_' . $x->device) }}</b></li>@endforeach</ul>
@if ($c->bill !== 'none' && auth()->user()->can('patient.view_bill'))
    @php $ox_on = $c->charges->sum('units'); $ox_new = $c->end_why === 'mistake' ? 0 : max(0, round($O::due($c) - $ox_on, 2)); $ox_m = fn ($n) => \App\Utils\TheatreCosts::money($n); @endphp
    <p class="mc-mute">{{ __('oxygen.price_is', ['price' => $ox_m($c->price), 'per' => __('oxygen.per_' . $c->bill)]) }}
        @if ($ox_on > 0)· {{ __('oxygen.on_bill', ['what' => $O::units($c->bill, $ox_on), 'amount' => $ox_m($c->charges->sum(fn ($x) => $x->units * $x->price))]) }}@endif
        @if (! $c->ended_at && $ox_new > 0)· {{ __('oxygen.not_yet', ['what' => $O::units($c->bill, $ox_new), 'amount' => $ox_m($ox_new * $c->price)]) }}@endif</p>
@endif
