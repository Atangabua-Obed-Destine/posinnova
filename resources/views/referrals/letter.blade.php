{{-- a letter between hospitals: $doc (ClinicDocument), $skip --}}
@php $L = \App\Utils\ClinicDocuments::class; $d = $doc->fields; @endphp
@if ($doc->voided_at)<div class="th-warn">@lang('hdocs.voided'): {{ $doc->void_reason }}</div>@endif
<table class="th-tbl rf-ltr">@foreach ($L::spec($doc->type) as $k => $f)@php $w = in_array($k, $skip ?? [], true) ? '' : $L::show($doc->type, $k, $d[$k] ?? null); @endphp @if ($w !== '')<tr><th>{{ __('hdocs.f_' . $k) }}</th><td>{{ $w }}</td></tr>@endif @endforeach</table>
<p class="mc-mute" style="margin-top:6px">{{ $doc->number }} · {{ optional($doc->issued_at)->format('d/m/Y H:i') }} · {{ trim(optional($doc->issuer)->user_full_name) }}</p>
