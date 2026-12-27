{{-- PosInnova: on the page of a birth: the caesarean it came from. $d --}}
@if ($d->theatre_booking_id && \App\Utils\CaesareanCare::ready() && ($cs_b = \App\TheatreBooking::forBusiness($d->business_id)->find($d->theatre_booking_id)))
    @php $cs_c = \App\Utils\CaesareanCare::of($cs_b); $cs_m = \App\Utils\CaesareanCare::minutes($cs_c, $d->delivery_date); @endphp
    <tr id="del_cs_row"><th>@lang('caesar.operation')</th><td>
        @if (\App\Utils\TheatreSafety::maySee())<a href="{{ url('theatre/' . $cs_b->id) }}">{{ $cs_b->procedure_name }} · {{ $cs_b->ref_no }}</a>@else{{ $cs_b->procedure_name }} · {{ $cs_b->ref_no }}@endif
        @if ($cs_c)<div>{{ \App\Utils\CaesareanCare::why($cs_c) }}</div>@endif
        @if ($cs_m !== null)<div class="text-muted">{{ __('caesar.to_birth', ['min' => \App\Utils\TheatreSafety::minutes($cs_m)]) }}</div>@endif
        @if (\App\Utils\CaesareanCare::mayWriteBirth() && $d->delivery_date->gt(now()->subDays(3)))<div><a href="{{ url('deliveries/create?another=1&theatre_booking_id=' . $cs_b->id) }}">@lang('caesar.another')</a></div>@endif
    </td></tr>
@endif
