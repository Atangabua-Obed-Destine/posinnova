@extends('layouts.app')
@section('title', __('hotelwa.req_title'))

@section('content')
@include('hotel.partials.styles')
@php
    $Q = \App\Http\Controllers\HotelGuestRequestController::class;
    $age = function ($at) {
        $m = (int) max(0, $at->diffInMinutes(now()));
        return $m < 1 ? __('hotelwa.just_now') : ($m < 60 ? __('hotelwa.min_ago', ['n' => $m]) : ($m < 1440 ? __('hotelwa.h_ago', ['n' => intdiv($m, 60)]) : $at->format('d/m H:i')));
    };
@endphp
<style>
.ht-rq { border: 1px solid #eaecf0; border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; background: #fff; scroll-margin-top: 80px; }
.ht-rq:target { box-shadow: 0 0 0 2px #1849a9; }
.ht-rq-h { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.ht-rq-h .ic { width: 34px; height: 34px; border-radius: 50%; background: #e0f2fe; color: #0e7490; display: flex; align-items: center; justify-content: center; flex: none; }
.ht-rq-h .what { font-weight: 700; font-size: 15px; }
.ht-rq-h .when { margin-left: auto; font-size: 12.5px; color: #667085; }
.ht-rq-d { margin: 8px 0 0; white-space: pre-wrap; background: #f9fafb; border-radius: 8px; padding: 8px 10px; }
.ht-rq-f { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 10px; }
.ht-rq-f .ht-in { flex: 1; min-width: 200px; }
.ht-rq-hint { font-size: 12.5px; color: #667085; margin-top: 6px; }
.ht-rq-late { color: #b42318; font-weight: 600; }
.ht-stars { color: #f59e0b; letter-spacing: 1px; }
@media (max-width: 640px) { .ht-rq-h .when { margin-left: 0; width: 100%; } .ht-rq-f .ht-btn { flex: 1; } .ht-rq-hint .ht-link { display: inline-block; padding: 12px 0; } }
</style>
<section class="content ht" id="ht_requests">
    <div class="ht-head"><div><h1><i class="fab fa-whatsapp" style="color:#16a34a;"></i> {{ __('hotelwa.req_title') }}</h1><p>{{ __('hotelwa.req_lead') }}</p></div></div>
    @if (! $ready)
        <div class="ht-note amber">{{ __('hotelwa.req_not_ready') }}</div>
    @endif

    <nav class="ht-tabs" style="margin-bottom:12px;">
        <a href="{{ action([$Q, 'index']) }}" class="{{ $tab === 'open' ? 'on' : '' }}" id="ht_rq_tab_open">{{ __('hotelwa.req_tab_open', ['n' => $open->count()]) }}</a>
        <a href="{{ action([$Q, 'index'], ['tab' => 'done']) }}" class="{{ $tab === 'done' ? 'on' : '' }}" id="ht_rq_tab_done">{{ __('hotelwa.req_tab_done') }}</a>
        @if ($is_manager)<a href="{{ action([$Q, 'index'], ['tab' => 'ratings']) }}" class="{{ $tab === 'ratings' ? 'on' : '' }}" id="ht_rq_tab_ratings">{{ __('hotelwa.req_tab_ratings') }}</a>@endif
    </nav>

    @if ($tab === 'open')
        @forelse ($open as $r)
            @php
                $res = $r->reservation;
                $d = (array) $r->data;
                $can_tell = $r->wa_number && ($window[$r->wa_number] ?? false);
                $late = $r->created_at->lt(now()->subMinutes(30));
            @endphp
            <div class="ht-rq" id="hr{{ $r->id }}" data-kind="{{ $r->kind }}">
                <div class="ht-rq-h">
                    <span class="ic"><i class="fas {{ \App\Utils\HotelWhatsApp::icon($r->kind) }}"></i></span>
                    <span class="what">@if ($r->room){{ __('hotelwa.bub_room', ['room' => $r->room->number]) }} · @endif{{ \App\Utils\HotelWhatsApp::kindLabel($r->kind) }}</span>
                    <span>{{ optional($r->contact)->name ?: ($res ? $res->sleeperName() : '') }}@if ($r->wa_number) <span class="ht-muted ht-small">+{{ $r->wa_number }}</span>@endif</span>
                    <span class="when {{ $late ? 'ht-rq-late' : '' }}">{{ $age($r->created_at) }}</span>
                </div>
                @if ($r->details)<div class="ht-rq-d">{{ $r->details }}</div>@endif
                @if ($r->kind === 'late_checkout')
                    <div class="ht-rq-d">{{ __('hotelwa.req_late_line', ['until' => $d['until'] ?? '-', 'date' => $res ? $res->departure->format('d/m') : '-', 'fee' => ! empty($d['fee']) ? \App\Utils\HotelWhatsApp::money($r->business_id, $d['fee']) : __('hotelwa.no_fee')]) }}</div>
                @elseif ($r->kind === 'extend')
                    <div class="ht-rq-d">{{ __('hotelwa.req_extend_line', ['n' => $d['nights'] ?? 1, 'from' => isset($d['departure_was']) ? \Carbon\Carbon::parse($d['departure_was'])->format('d/m') : '-', 'to' => isset($d['new_departure']) ? \Carbon\Carbon::parse($d['new_departure'])->format('d/m') : '-', 'price' => \App\Utils\HotelWhatsApp::money($r->business_id, $d['price'] ?? 0)]) }}</div>
                @endif
                @if (! empty($d['media']))<div class="ht-rq-hint"><a class="ht-link" href="{{ action([$Q, 'media'], [$r->id]) }}" target="_blank" rel="noopener"><i class="fas fa-image"></i> {{ __('hotelwa.req_see_photo') }}</a></div>@endif
                @if ($r->answer)<div class="ht-rq-hint">{{ __('hotelwa.req_last_said', ['text' => $r->answer]) }}</div>@endif
                @if ($r->kind === 'extend' && $res)
                    <div class="ht-rq-hint">{{ __('hotelwa.req_extend_hint') }} <a class="ht-link" href="{{ url('hotel/reservations/' . $res->id) }}">{{ __('hotelwa.req_open_stay') }}</a></div>
                @elseif ($r->kind === 'food')
                    <div class="ht-rq-hint">{{ __('hotelwa.req_food_hint') }}</div>
                @elseif ($r->kind === 'cancel' && $res)
                    <div class="ht-rq-hint"><a class="ht-link" href="{{ url('hotel/reservations/' . $res->id) }}">{{ __('hotelwa.req_open_stay') }} ({{ $res->ref_no }})</a></div>
                @elseif ($res && $can_desk)
                    <div class="ht-rq-hint"><a class="ht-link" href="{{ url('hotel/reservations/' . $res->id) }}">{{ __('hotelwa.req_open_stay') }} ({{ $res->ref_no }})</a></div>
                @endif
                @if ($r->kind === 'cancel')
                    <form method="POST" action="{{ action([$Q, 'finish'], [$r->id]) }}" class="ht-rq-f">@csrf
                        <input type="hidden" name="status" value="done"><button class="ht-btn ok" name="go" value="seen">{{ __('hotelwa.req_seen') }}</button></form>
                @else
                    <form method="POST" action="{{ action([$Q, 'finish'], [$r->id]) }}" class="ht-rq-f">@csrf
                        <input class="ht-in" type="text" name="answer" maxlength="480" placeholder="{{ __('hotelwa.req_answer_ph') }}" aria-label="{{ __('hotelwa.req_answer_ph') }}">
                        <button class="ht-btn ok" name="status" value="done">{{ __('hotelwa.req_done') }}</button>
                        <button class="ht-btn danger" name="status" value="refused">{{ __('hotelwa.req_refuse') }}</button>
                    </form>
                    @if (in_array($r->kind, ['other', 'message', 'food', 'late_checkout'], true) && $can_tell)
                        <form method="POST" action="{{ action([$Q, 'reply'], [$r->id]) }}" class="ht-rq-f">@csrf
                            <input class="ht-in" type="text" name="text" maxlength="1000" required placeholder="{{ __('hotelwa.req_reply_ph') }}" aria-label="{{ __('hotelwa.req_reply_ph') }}">
                            <button class="ht-btn">{{ __('hotelwa.req_reply') }}</button>
                        </form>
                    @endif
                    @if (! $can_tell && $r->wa_number)
                        <div class="ht-rq-hint">{{ __('hotelwa.req_window_closed', ['number' => '+' . $r->wa_number]) }}</div>
                    @endif
                @endif
            </div>
        @empty
            <div class="ht-empty" id="ht_rq_empty">{{ __('hotelwa.req_none') }}</div>
        @endforelse
    @elseif ($tab === 'done')
        <div class="ht-card ht-scroll" style="padding:0;">
            <table class="ht-t">
                <thead><tr><th>{{ __('hotelwa.req_col_when') }}</th><th>{{ __('hotelwa.req_col_what') }}</th><th>{{ __('hotelwa.req_col_guest') }}</th><th>{{ __('hotelwa.req_col_answer') }}</th><th>{{ __('hotelwa.req_col_by') }}</th></tr></thead>
                <tbody>
                    @forelse ($done as $r)
                        <tr id="hd{{ $r->id }}">
                            <td style="white-space:nowrap;">{{ $r->created_at->format('d/m H:i') }}<br><span class="ht-muted ht-small">{{ optional($r->done_at)->format('d/m H:i') }}</span></td>
                            <td>@if ($r->room){{ __('hotelwa.bub_room', ['room' => $r->room->number]) }} · @endif{{ \App\Utils\HotelWhatsApp::kindLabel($r->kind) }}
                                <br><span class="ht-pill {{ $r->status === 'refused' ? 'ht-p-bad' : 'ht-p-free' }}">{{ __('hotelwa.rst_' . $r->status) }}</span></td>
                            <td>{{ optional($r->contact)->name ?: ($r->wa_number ? '+' . $r->wa_number : '') }}@if ($r->details)<br><span class="ht-muted ht-small">{{ \Illuminate\Support\Str::limit($r->details, 80) }}</span>@endif</td>
                            <td>{{ \Illuminate\Support\Str::limit($r->answer, 120) }}@if ($r->kind !== 'cancel')<br><span class="ht-small {{ $r->answer_sent ? '' : 'ht-rq-late' }}">{{ $r->answer_sent ? __('hotelwa.req_told') : __('hotelwa.req_not_told') }}</span>@endif</td>
                            <td>{{ optional($users->get($r->done_by))->user_full_name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ht-empty">{{ __('hotelwa.req_none_done') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        @if ($avg && $avg->n)
            <div class="ht-kpis" style="margin-bottom:12px;"><div class="ht-kpi"><div class="l">{{ __('hotelwa.rt_avg') }}</div><div class="v" id="ht_rt_avg">{{ number_format((float) $avg->a, 1) }} / 5</div><div class="s">{{ trans_choice('hotelwa.rt_count', (int) $avg->n, ['n' => (int) $avg->n]) }}</div></div></div>
        @endif
        @forelse ($ratings as $res)
            <div class="ht-rq" id="rt{{ $res->id }}">
                <div class="ht-rq-h">
                    <span class="ht-stars" aria-label="{{ $res->wa_rating }}/5">{{ str_repeat('★', (int) $res->wa_rating) }}{{ str_repeat('☆', 5 - (int) $res->wa_rating) }}</span>
                    <span class="what">{{ optional($res->contact)->name }}</span>
                    <a class="ht-link ht-small" href="{{ url('hotel/reservations/' . $res->id) }}">{{ $res->ref_no }}</a>
                    <span class="when">{{ optional($res->wa_rated_at)->format('d/m/Y H:i') }}</span>
                </div>
                @if ($res->wa_comment)<div class="ht-rq-d">{{ $res->wa_comment }}</div>@endif
                @if (! $res->wa_rating_seen_at && $res->wa_rating <= 3)
                    <form method="POST" action="{{ action([$Q, 'ratingSeen'], [$res->id]) }}" class="ht-rq-f">@csrf<button class="ht-btn sm">{{ __('hotelwa.rt_seen') }}</button></form>
                @endif
            </div>
        @empty
            <div class="ht-empty">{{ __('hotelwa.rt_none') }}</div>
        @endforelse
    @endif
</section>
@endsection
