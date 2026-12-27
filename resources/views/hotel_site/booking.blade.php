{{-- PosInnova: the guest's own page of a booking made on the hotel's website --}}
@php
    use App\Utils\HotelSite;
    $m = fn ($n) => HotelSite::money($b->id, $n);
    $st = in_array($res->status, ['tentative', 'confirmed', 'checked_in', 'checked_out'], true) ? $res->status : 'no';
    $who = explode(' ', trim((string) ($res->occupant ?: optional($res->contact)->name)))[0];
    $k = ['tentative' => 'wait', 'confirmed' => 'ok', 'checked_in' => 'in', 'checked_out' => 'out', 'no' => 'no'][$st];
    $msg = session('hs');
    $n = $res->nights();
    $no = $res->ref_no ?: $res->id;
@endphp
@extends('hotel_site.layout')
@section('bare', '1')
@section('title', __('hsite.r_title') . ' · ' . $b->name)
@section('content')
<section class="wrap slip" data-slip="{{ $res->status }}">
    @if ($msg)
    <p class="say {{ isset($msg['bad']) ? 'say--bad' : '' }}" role="status">{{ $msg['bad'] ?? $msg['good'] }}</p>
    @endif
    <div class="slip__h slip--{{ $k }}">
        <svg class="ic"><use href="#i-{{ ['wait' => 'clock', 'ok' => 'check', 'in' => 'bed', 'out' => 'check', 'no' => 'x'][$k] }}"/></svg>
        <div><h1 class="h2">{{ __('hsite.r_' . $k . '_t', ['name' => $who]) }}</h1>
        <p class="lead">{{ str_replace('..', '.', __('hsite.r_' . $k . '_s', ['d' => HotelSite::day($res->arrival), 'room' => optional($res->room)->number ?: ''])) }}
            @if ($k === 'wait' && $res->hold_until){{ __('hsite.r_until', ['t' => $res->hold_until->copy()->locale(HotelSite::lang())->isoFormat('ddd D MMM, HH:mm')]) }}@endif</p></div>
    </div>
    <dl class="slip__l">
        <div><dt>@lang('hsite.r_ref')</dt><dd>{{ $no }}</dd></div>
        <div><dt>@lang('hsite.r_room')</dt><dd>{{ optional($res->roomType)->name }}</dd></div>
        <div><dt>@lang('hsite.r_dates')</dt><dd>{{ HotelSite::day($res->arrival) }} → {{ HotelSite::day($res->departure) }}, {{ $n > 1 ? __('hsite.night_n', ['n' => $n]) : __('hsite.night_1') }}</dd></div>
        <div><dt>@lang('hsite.r_people')</dt><dd>{{ $res->adults }}</dd></div>
        <div><dt>@lang('hsite.r_total')</dt><dd>{{ $m($total) }}@if ($res->rate_plan === 'bb')<small>@lang('hsite.d_bb')</small>@endif</dd></div>
        @if ($paid > 0)<div><dt>@lang('hsite.r_got')</dt><dd>{{ $m($paid) }}</dd></div>@endif
    </dl>
    @if ($deposit > 0 && $paid + 0.01 < $deposit && in_array($st, ['tentative', 'confirmed'], true))
    <div class="slip__pay">
        <h2 class="h3">{{ __($st === 'confirmed' ? 'hsite.r_pay_h2' : 'hsite.r_pay_h', ['amount' => $m($deposit - $paid)]) }}</h2>
        <p>{!! $how !== '' ? nl2br(e($how)) : e(__('hsite.r_pay_no')) !!}</p>
        @if ($res->wa_pay_at && $res->wa_pay_ref)
        <p class="say">{{ __('hsite.r_ref_got', ['ref' => $res->wa_pay_ref]) }}</p>
        @elseif ($how !== '')
        <form method="post" action="{{ $base }}/r/{{ $res->web_token }}/paid" class="slip__ref" data-once>@csrf
            <label class="f"><span>@lang('hsite.r_ref_l')</span><input type="text" name="ref" maxlength="100" required minlength="4" autocomplete="off" placeholder="@lang('hsite.r_ref_ph')"></label>
            <button class="btn btn--main">@lang('hsite.r_ref_b')</button></form>
        @endif
    </div>
    @endif
    <p class="small">@lang('hsite.r_keep')</p>
    <div class="btns slip__b">
        @if ($wa)<a class="btn btn--soft" href="https://wa.me/{{ $wa }}?text={{ rawurlencode(__('hsite.r_ref') . ' ' . $no) }}" rel="noopener"><svg class="ic"><use href="#i-chat"/></svg>@lang('hsite.write')</a>@endif
        <a class="btn btn--soft" href="{{ $base }}">{{ __('hsite.r_back', ['name' => $b->name]) }}</a>
        @if ($st === 'tentative')<form method="post" action="{{ $base }}/r/{{ $res->web_token }}/cancel" data-sure="@lang('hsite.r_cancel_q')">@csrf<button class="btn btn--no">@lang('hsite.r_cancel')</button></form>@endif
    </div>
</section>
@endsection
