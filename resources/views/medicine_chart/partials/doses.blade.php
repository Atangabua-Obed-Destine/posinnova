{{-- The doses of one medicine on the day shown. $m, $x, $chart, $C --}}
<div class="mc-s">
    @forelse ($m->doses as $d)
        @php
            $st = $d['state'];
            $r = $d['rec'];
            $sub = match ($st) {
                'given' => $r->administered_at->format('H:i') . ' ' . trim(optional($r->administeredBy)->first_name),
                'not_given' => $r->reason ? __('medchart.r_' . $r->reason) : __('lang_v1.mar_' . $r->status),
                'none' => __('medchart.nothing_recorded'),
                'next' => __('medchart.state_next'),
                'off' => __('medchart.state_off'),
                'late' => __('medchart.late_by', ['ago' => $C::ago($d['late_min'])]),
                default => __('medchart.n_now'),
            };
            // one whose time is over can still be written down, also after the medicine was stopped
            $open = $chart['may_give'] && ! $r && $d['due']->lte(now()->addHours(6)) && ($m->status === 'active' || in_array($st, ['none', 'off'], true));
            $other = $st === 'given' && $r->dose && $m->dose && $r->dose !== mb_substr($m->dose, 0, 100) ? $r->dose : '';
        @endphp
        @if ($open)
            <button type="button" class="mc-x {{ $st }}" data-mc="give" data-pre="1" data-x="{{ $x([['m' => $m] + $d]) }}"><b>{{ $d['due']->format('H:i') }}</b>{{ $sub }}</button>
        @else
            <span class="mc-x {{ $st }}"><b>{{ $d['due']->format('H:i') }} @if ($st === 'given')<i class="fas fa-check" role="img" aria-label="@lang('medchart.given')"></i>@elseif ($st === 'not_given')<i class="fas fa-times" role="img" aria-label="@lang('medchart.not_given')"></i>@endif</b>{{ $sub }}@if ($other)<br>{{ $other }}@endif</span>
        @endif
    @empty
        <small class="mc-mute">@lang('medchart.no_dose_day')</small>
    @endforelse
</div>
