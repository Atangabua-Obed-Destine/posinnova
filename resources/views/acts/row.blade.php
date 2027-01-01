{{-- a patient in a list of the dentist or the physiotherapist: $p (Contact), $url, $sub, $tag [class, words], $wa (link) --}}
<div class="bl-line"><div class="m"><a href="{{ $url }}"><b>{{ optional($p)->name }}</b></a> <span class="mc-mute">{{ optional(optional($p)->patientDetails)->file_number }}</span>@if (! empty($tag)) <span class="th-tag {{ $tag[0] }}">{{ $tag[1] }}</span>@endif<div>{{ $sub }}</div></div>
    <div class="go">@if (! empty($wa))<a class="btn btn-default" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" style="color:#15803d" aria-hidden="true"></i> @lang('dental.remind')</a>@endif
        @if (! empty($call) && ($t = \App\Utils\SpecialistGuides::dial(optional($p)->mobile)))<a class="btn btn-default" href="tel:{{ $t }}"><i class="fas fa-phone" aria-hidden="true"></i> @lang('dental.call')</a>@endif
        <a class="btn btn-primary" href="{{ $url }}">@lang('wardcare.al_open')</a></div></div>
