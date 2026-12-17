{{-- one person: $c, $say (words under the name), $hot, $call (show the phone) --}}
@php $R = \App\Utils\Registers::class; $ph = $R::phone($c->patient) ?: $c->d('helper_phone'); $may = $c->d('may_call') !== 'no'; @endphp
<div class="bl-line"><div class="m"><a href="{{ url('registers/' . $c->program . '/' . $c->id) }}"><b>{{ optional($c->patient)->name }}</b></a> <span class="mc-mute">{{ $c->number }} · {{ $R::line($c->patient, false) }}</span>
        <div class="{{ ! empty($hot) ? 'mc-red' : '' }}" style="{{ ! empty($hot) ? 'font-weight:600' : '' }}">{{ $say }}</div></div>
    <div class="go">@if (! empty($call) && $ph && $may)<a class="btn btn-default" href="tel:{{ preg_replace('/[^\d+]/', '', $ph) }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ $ph }}</a>@elseif (! empty($call) && ! $may)<span class="th-tag urgent">@lang('reg.no_call')</span>@endif<a class="btn btn-default" href="{{ url('registers/' . $c->program . '/' . $c->id) }}">@lang('theatre.adm_open')</a></div></div>
