{{-- what there is. $stock, $n: patients on oxygen (or null) --}}
@php $O = \App\Utils\OxygenCare::class; $far = fn ($t) => $t->gt(now()->addDays(14)) ? $O::span(now()->diffInMinutes($t)) : $O::clock($t); @endphp
<div class="mc-figs" id="ox_left">
    @if ($n !== null)<div><small>@lang('oxygen.f_on')</small><b>{{ $n }}</b></div>@endif
    <div><small>@lang('oxygen.f_full')</small><b class="{{ $stock['low'] ? 'mc-red' : '' }}">{{ $stock['full'] }}</b>@if ($stock['part'])<small>{{ __('oxygen.f_part', ['n' => $stock['part']]) }}</small>@endif</div>
    <div><small>@lang('oxygen.f_until')</small><b class="{{ $stock['until'] && $stock['until']->lt(now()->addDay()) ? 'mc-red' : '' }}">{{ $stock['until'] ? $far($stock['until']) : '—' }}</b><small>{{ $stock['until'] ? __('oxygen.f_until_h', ['lpm' => $O::n($stock['lpm'])]) : __('oxygen.f_nobody') }}</small></div>
    @if ($stock['cut'])<div><small>@lang('oxygen.f_cut')</small><b class="{{ $stock['cut']->lt(now()->addHours(12)) ? 'mc-red' : '' }}">{{ $stock['litres'] <= 0 ? __('oxygen.at_once') : $far($stock['cut']) }}</b><small>@lang('oxygen.f_cut_h')</small></div>@endif
    @if ($stock['days'] !== null)<div><small>@lang('oxygen.f_pace')</small><b>{{ $stock['days'] >= 60 ? '60+' : $O::n(round($stock['days'], $stock['days'] < 10 ? 1 : 0)) }}</b><small>@lang('oxygen.f_pace_h')</small></div>@endif
</div>
@if ($stock['low'])<div class="ox-al {{ $stock['full'] ? 'a' : 'r' }}" style="margin:0 0 12px" id="ox_low"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span>{{ trans_choice('oxygen.low', $stock['full'], ['n' => $stock['full']]) }}{{ $stock['empty'] ? ' ' . trans_choice('oxygen.low_empty', $stock['empty'], ['n' => $stock['empty']]) : '' }}</span></div>@endif
