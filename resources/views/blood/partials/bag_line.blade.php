{{-- one bag: $g; $right (words) --}}
<div class="bl-line">
    <div class="m"><a href="{{ url('blood-bank/bags/' . $g->id) }}"><b>{{ $g->number }}</b></a> @if ($g->blood_group)<span class="bl-g">{{ $g->blood_group }}</span>@else<span class="bl-g none">@lang('blood.no_group')</span>@endif {{ __('blood.p_' . $g->product) }}{{ $g->volume ? ', ' . $g->volume . ' ml' : '' }}
        <div class="mc-mute {{ $g->past ? 'mc-red' : '' }}">{{ __($g->past ? 'blood.was_until' : 'blood.until', ['date' => $g->expires_on->format('d/m/Y')]) }}{{ $g->source === 'other' && $g->facility ? ' · ' . $g->facility : '' }}</div></div>
    <div class="go">{!! $right ?? '' !!}</div>
</div>
