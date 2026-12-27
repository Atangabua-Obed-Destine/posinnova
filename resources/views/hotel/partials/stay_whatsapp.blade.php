{{-- PosInnova: the stay page's WhatsApp box (App\Utils\HotelWhatsApp): the guest's number and consent, the messages
     sent, the deposit proof of a WhatsApp booking, open requests, the rating. $res, $can. --}}
@php
    $wa_acc = \App\Utils\ClinicWhatsApp::account($res->business_id);
    $wa_to = \App\Utils\HotelWhatsApp::number($res);
    $wa_reqs = \App\HotelGuestRequest::forBusiness($res->business_id)->where('reservation_id', $res->id)->orderByDesc('id')->limit(10)->get();
    $wa_log = \Illuminate\Support\Facades\Schema::hasColumn('clinic_whatsapp_messages', 'reservation_id')
        ? \App\ClinicWhatsappMessage::forBusiness($res->business_id)->where('reservation_id', $res->id)->where('direction', 'out')
            ->where('kind', 'like', 'hotel_%')->where('kind', '!=', 'hotel_bot')->orderByDesc('id')->limit(12)->get() : collect();
    $wa_show = ($wa_acc && $wa_acc->hasCredentials()) || $res->wa_number || $wa_reqs->isNotEmpty() || $res->wa_rating;
    $wa_stopped = $wa_to && \App\Utils\HotelWhatsApp::stopped($res->business_id, $wa_to);
@endphp
@if ($wa_show)
    @if (in_array($res->source, ['whatsapp', 'website'], true) && $res->status === 'tentative')
        <div class="ht-note green" id="ht_wa_booking">
            <strong><i class="{{ $res->source === 'website' ? 'fas fa-globe' : 'fab fa-whatsapp' }}"></i> {{ __($res->source === 'website' ? 'hsite.stay_booking' : 'hotelwa.stay_wa_booking', ['number' => '+' . $res->wa_number]) }}</strong>
            <br>{{ __($res->source === 'website' ? 'hsite.stay_booking_d' : 'hotelwa.stay_wa_booking_d') }}
            @if ($res->hold_until)<br>{{ __('hotelwa.stay_hold_until', ['date' => $res->hold_until->format('d/m H:i')]) }}@endif
            @if ($res->wa_pay_at)
                <div style="margin-top:6px;" id="ht_wa_proof"><strong>{{ __($res->source === 'website' && ! $res->wa_pay_media ? 'hsite.stay_proof' : 'hotelwa.stay_proof', ['date' => $res->wa_pay_at->format('d/m H:i')]) }}</strong>
                    @if ($res->wa_pay_ref) {{ $res->wa_pay_ref }}@endif
                    @if ($res->wa_pay_media) · <a class="ht-link" href="{{ url('hotel/reservations/' . $res->id . '/proof') }}" target="_blank" rel="noopener" style="display:inline-block;padding:12px 0;">{{ __('hotelwa.stay_see_proof') }}</a>@endif
                    <span class="ht-hint" style="display:block;">{{ __('hotelwa.stay_proof_hint') }}</span></div>
            @endif
        </div>
    @endif
    <div class="ht-card" id="ht_wa_box" style="padding:12px 14px;">
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;">
            <div><i class="fab fa-whatsapp" style="color:#16a34a;"></i> <strong>WhatsApp</strong>
                · {{ $wa_to ? '+' . $wa_to : __('hotelwa.stay_no_number') }}
                · <span id="ht_wa_state">@if ($wa_stopped){{ __('hotelwa.stay_stopped') }}@elseif ($res->wa_opt_in){{ __('hotelwa.stay_on') }}@else{{ __('hotelwa.stay_off') }}@endif</span>
                @if ($res->group_id)<span class="ht-hint"> · {{ __('hotelwa.stay_group_none') }}</span>@endif</div>
            @if (($can['desk'] || $can['res']) && $wa_to && in_array($res->status, ['tentative', 'confirmed', 'checked_in'], true))
                <form method="POST" action="{{ url('hotel/reservations/' . $res->id . '/whatsapp') }}">@csrf
                    <input type="hidden" name="on" value="{{ $res->wa_opt_in && ! $wa_stopped ? 0 : 1 }}">
                    <button class="ht-btn sm" id="ht_wa_toggle">{{ $res->wa_opt_in && ! $wa_stopped ? __('hotelwa.stay_turn_off') : __('hotelwa.stay_turn_on') }}</button>
                </form>
            @endif
        </div>
        @if (! $res->wa_opt_in && ! $wa_stopped && $wa_to && in_array($res->status, ['tentative', 'confirmed', 'checked_in'], true))
            <div class="ht-hint" style="margin-top:4px;">{{ __('hotelwa.stay_ask_first') }}</div>
        @endif
        @if ($wa_log->isNotEmpty())
            <div class="ht-small" style="margin-top:8px;" id="ht_wa_log">
                @foreach ($wa_log as $m)
                    <span class="ht-pill {{ $m->status === 'failed' ? 'ht-p-bad' : (in_array($m->status, ['delivered', 'read'], true) ? 'ht-p-free' : '') }}" title="{{ $m->status === 'failed' ? $m->error_message : \Illuminate\Support\Str::limit($m->body, 200) }}">{{ __('clinic.wa_kind_' . $m->kind) }} · {{ $m->created_at->format('d/m H:i') }} · {{ __('clinic.wa_status_' . $m->status) }}</span>
                @endforeach
            </div>
        @endif
        @if ($wa_reqs->isNotEmpty())
            <div style="margin-top:8px;" id="ht_wa_reqs"><span class="ht-small ht-muted">{{ __('hotelwa.stay_requests') }}</span>
                @foreach ($wa_reqs as $q)
                    <span class="ht-pill {{ $q->status === 'open' ? 'ht-p-tentative' : '' }}">{{ \App\Utils\HotelWhatsApp::kindLabel($q->kind) }} · {{ $q->created_at->format('d/m H:i') }} · {{ __('hotelwa.rst_' . $q->status) }}</span>
                @endforeach
                <a class="ht-link ht-small" href="{{ url('hotel/requests') }}">{{ __('hotelwa.stay_open_requests') }}</a></div>
        @endif
        @if ($res->wa_rating)
            <div style="margin-top:8px;" id="ht_wa_rating">{{ __('hotelwa.stay_rating', ['n' => $res->wa_rating]) }} {{ str_repeat('★', (int) $res->wa_rating) }}@if ($res->wa_comment) — “{{ $res->wa_comment }}”@endif</div>
        @endif
    </div>
@endif
