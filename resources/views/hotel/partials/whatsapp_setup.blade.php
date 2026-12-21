{{-- PosInnova: Hotel setup › WhatsApp (App\Utils\HotelWhatsApp). $wa: acc, cfg, ready, can_connect; $settings: the hotel's settings. --}}
@php
    $S = \App\Http\Controllers\HotelSetupController::class;
    $acc = $wa['acc'];
    $cfg = $wa['cfg'];
    $bid = session('user.business_id');
    $tpl_cls = ['APPROVED' => 'ht-p-free', 'PENDING' => 'ht-p-tentative', 'IN_APPEAL' => 'ht-p-tentative', 'REJECTED' => 'ht-p-bad', 'PAUSED' => 'ht-p-bad', 'DISABLED' => 'ht-p-bad'];
@endphp
<style>
.ht-wa-sec { border-top: 1px solid #eaecf0; padding-top: 14px; margin-top: 16px; }
.ht-wa-sec:first-of-type { border-top: 0; padding-top: 0; margin-top: 0; }
.ht-wa-sw { display: flex; gap: 10px; align-items: flex-start; font-weight: 600; cursor: pointer; margin: 0 0 8px; }
.ht-wa-sw input { margin-top: 4px; width: 18px; height: 18px; flex: none; }
.ht-wa-sw .ht-hint { display: block; font-weight: 400; }
.ht-wa-msgs { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 8px; }
.ht-wa-msgs label { display: flex; gap: 10px; align-items: flex-start; border: 1px solid #eaecf0; border-radius: 10px; padding: 10px 12px; font-weight: 600; cursor: pointer; margin: 0; }
.ht-wa-msgs label .ht-hint { display: block; font-weight: 400; }
.ht-wa-tpl { border: 1px solid #eaecf0; border-radius: 10px; margin-bottom: 8px; }
.ht-wa-tpl > summary { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 12px; cursor: pointer; list-style: none; }
.ht-wa-tpl > summary::-webkit-details-marker { display: none; }
.ht-wa-tpl > summary .nm { font-weight: 700; flex: 1; min-width: 180px; }
.ht-wa-tpl .body { padding: 0 12px 12px; }
.ht-wa-copy { display: flex; gap: 6px; align-items: flex-start; margin: 4px 0 10px; }
.ht-wa-copy pre { flex: 1; min-width: 0; margin: 0; white-space: pre-wrap; word-break: break-word; background: #f9fafb; border: 1px solid #eaecf0; border-radius: 8px; padding: 8px 10px; font: 13px/1.45 inherit; font-family: inherit; }
.ht-wa-lab { font-size: 12px; font-weight: 700; color: #475467; text-transform: uppercase; letter-spacing: .03em; }
</style>

{{-- the WhatsApp number itself --}}
@if (! $acc || ! $acc->hasCredentials())
    <div class="ht-note amber" id="ht_wa_connect" style="max-width:980px;">
        <strong>{{ __('hotelwa.set_connect_t') }}</strong><br>{{ __('hotelwa.set_connect_d') }}
        @if ($wa['can_connect'])
            <div style="margin-top:8px;"><a class="ht-btn pri" href="{{ url('clinic/whatsapp?tab=guide') }}"><i class="fab fa-whatsapp"></i> {{ __('hotelwa.set_connect_b') }}</a></div>
        @endif
    </div>
@elseif (! $acc->enabled)
    <div class="ht-note amber" id="ht_wa_connect" style="max-width:980px;">
        <strong>{{ __('hotelwa.set_off_t') }}</strong><br>{{ __('hotelwa.set_off_d') }}
        <div style="margin-top:8px;"><a class="ht-btn" href="{{ url('clinic/whatsapp') }}">{{ __('hotelwa.set_open_connection') }}</a></div>
    </div>
@else
    <div class="ht-note green" id="ht_wa_connect" style="max-width:980px;">
        <i class="fab fa-whatsapp"></i> {{ __('hotelwa.set_connected', ['number' => $acc->display_phone ?: '—', 'name' => $acc->verified_name ?: '—']) }}
        · <a href="{{ url('clinic/whatsapp') }}" style="display:inline-block;padding:12px 0;">{{ __('hotelwa.set_open_connection') }}</a> · <a href="{{ url('clinic/whatsapp?tab=log') }}" style="display:inline-block;padding:12px 0;">{{ __('hotelwa.set_open_log') }}</a>
    </div>
@endif

<form method="POST" action="{{ action([$S, 'saveWhatsapp']) }}" class="ht-card" style="max-width:980px;" id="ht_wa_form">
    @csrf
    <h2>{{ __('hotelwa.set_title') }}</h2>
    <p class="ht-muted" style="margin:-6px 0 14px;">{{ __('hotelwa.set_intro') }}</p>

    <div class="ht-wa-sec">
        <h3>{{ __('hotelwa.set_book_h') }}</h3>
        <label class="ht-wa-sw"><input type="checkbox" name="wa_bot" value="1" id="ht_wa_bot" @checked($cfg['wa_bot'])>
            <span>{{ __('hotelwa.set_bot') }}<span class="ht-hint">{{ __('hotelwa.set_bot_hint') }}</span></span></label>
        <div class="ht-fields">
            <div class="ht-f"><label for="ht_wa_hold">{{ __('hotelwa.set_hold') }}</label>
                <input class="ht-in" type="number" min="0" max="168" name="wa_hold_hours" id="ht_wa_hold" value="{{ (int) $cfg['wa_hold_hours'] }}" style="max-width:120px;">
                <span class="ht-hint">{{ __('hotelwa.set_hold_hint') }}</span></div>
            <div class="ht-f" style="grid-column:1 / -1;"><label for="ht_wa_pay">{{ __('hotelwa.set_pay') }}</label>
                <textarea class="ht-in" name="wa_pay_info" id="ht_wa_pay" rows="3" maxlength="400" placeholder="{{ __('hotelwa.set_pay_ph') }}">{{ $cfg['wa_pay_info'] }}</textarea>
                <span class="ht-hint">{{ __('hotelwa.set_pay_hint', ['rule' => __('hotel.dep_' . ($settings['deposit_rule'] ?? 'first_night'))]) }}</span></div>
        </div>
    </div>

    <div class="ht-wa-sec">
        <h3>{{ __('hotelwa.set_stay_h') }}</h3>
        <label class="ht-wa-sw"><input type="checkbox" name="wa_requests" value="1" id="ht_wa_req" @checked($cfg['wa_requests'])>
            <span>{{ __('hotelwa.set_requests') }}<span class="ht-hint">{{ __('hotelwa.set_requests_hint') }}</span></span></label>
        <div class="ht-fields">
            <div class="ht-f"><label for="ht_wa_wifi">{{ __('hotelwa.set_wifi') }}</label>
                <input class="ht-in" type="text" name="wa_wifi" id="ht_wa_wifi" maxlength="120" value="{{ $cfg['wa_wifi'] }}" placeholder="{{ __('hotelwa.set_wifi_ph') }}">
                <span class="ht-hint">{{ __('hotelwa.set_wifi_hint') }}</span></div>
            <div class="ht-f"><label for="ht_wa_map">{{ __('hotelwa.set_map') }}</label>
                <input class="ht-in" type="text" name="wa_map" id="ht_wa_map" maxlength="300" value="{{ $cfg['wa_map'] }}" placeholder="https://maps.app.goo.gl/…">
                <span class="ht-hint">{{ __('hotelwa.set_map_hint') }}</span></div>
        </div>
    </div>

    <div class="ht-wa-sec">
        <h3>{{ __('hotelwa.set_msgs_h') }}</h3>
        <p class="ht-hint" style="margin-top:-4px;">{{ __('hotelwa.set_msgs_hint') }}</p>
        <div class="ht-wa-msgs">
            @foreach (\App\Utils\HotelWhatsApp::KINDS as $k)
                <label><input type="checkbox" name="send_{{ $k }}" value="1" id="ht_wa_send_{{ $k }}" @checked(! empty($cfg['wa_send'][$k])) style="margin-top:4px;">
                    <span>{{ __('hotelwa.msg_' . $k) }}<span class="ht-hint">{{ __('hotelwa.msg_' . $k . '_d') }}</span>
                        @if ($k === 'reminder')
                            <span class="ht-hint" style="margin-top:4px;">{{ __('hotelwa.set_from') }} <input class="ht-in" type="time" name="wa_reminder_time" value="{{ $cfg['wa_reminder_time'] }}" style="display:inline-block;width:auto;min-height:30px;padding:2px 6px;" aria-label="{{ __('hotelwa.msg_reminder') }}"></span>
                        @elseif ($k === 'checkout')
                            <span class="ht-hint" style="margin-top:4px;">{{ __('hotelwa.set_from') }} <input class="ht-in" type="time" name="wa_checkout_msg_time" value="{{ $cfg['wa_checkout_msg_time'] }}" style="display:inline-block;width:auto;min-height:30px;padding:2px 6px;" aria-label="{{ __('hotelwa.msg_checkout') }}"></span>
                        @endif
                    </span></label>
            @endforeach
        </div>
        <details style="margin-top:12px;">
            <summary style="cursor:pointer;font-weight:600;">{{ __('hotelwa.set_tpl_names') }}</summary>
            <div class="ht-fields" style="margin-top:10px;">
                @foreach (\App\Utils\HotelWhatsApp::KINDS as $k)
                    <div class="ht-f"><label for="ht_wa_tpl_{{ $k }}">{{ __('hotelwa.msg_' . $k) }}</label>
                        <input class="ht-in" type="text" name="tpl_{{ $k }}" id="ht_wa_tpl_{{ $k }}" value="{{ \App\Utils\HotelWhatsApp::templateName($bid, $k) }}" pattern="[a-z0-9_]{1,100}"></div>
                @endforeach
            </div>
            <span class="ht-hint">{{ __('hotelwa.set_tpl_names_hint') }}</span>
        </details>
    </div>
    <div style="margin-top:16px;"><button class="ht-btn pri" id="ht_wa_save">{{ __('hotel.save') }}</button></div>
</form>

{{-- the texts to create once in Meta (WhatsApp Manager › Message templates) --}}
<div class="ht-card" style="max-width:980px;" id="ht_wa_tpls">
    <h2>{{ __('hotelwa.set_tpl_h') }}</h2>
    <p class="ht-muted" style="margin:-6px 0 12px;">{{ __('hotelwa.set_tpl_intro') }}</p>
    @foreach (\App\Utils\HotelWhatsApp::KINDS as $k)
        @php $tn = \App\Utils\HotelWhatsApp::templateName($bid, $k); @endphp
        <details class="ht-wa-tpl" id="ht_wa_tpl_box_{{ $k }}">
            <summary>
                <span class="nm">{{ __('hotelwa.msg_' . $k) }} <code style="font-weight:400;">{{ $tn }}</code>@if (empty($cfg['wa_send'][$k])) <span class="ht-muted ht-small">({{ __('hotelwa.set_off') }})</span>@endif</span>
                @foreach (['fr' => 'FR', 'en' => 'EN'] as $lg => $lab)
                    @php $ts = $acc ? $acc->templateStatus($tn, $lg) : null; @endphp
                    <span class="ht-pill {{ $tpl_cls[$ts] ?? '' }}" title="{{ $lab }}">{{ $lab }} · {{ $ts ? (\Illuminate\Support\Facades\Lang::has('clinic.wa_tpl_state_' . strtolower($ts)) ? __('clinic.wa_tpl_state_' . strtolower($ts)) : $ts) : __('hotelwa.set_tpl_missing') }}</span>
                @endforeach
            </summary>
            <div class="body">
                <div class="ht-wa-lab">{{ __('hotelwa.set_tpl_name') }}</div>
                <div class="ht-wa-copy"><pre>{{ $tn }}</pre><button type="button" class="ht-btn sm ht-copy" data-copy="{{ $tn }}">{{ __('hotelwa.copy') }}</button></div>
                <div class="ht-wa-lab">{{ __('hotelwa.set_tpl_category') }}</div>
                <p style="margin:2px 0 10px;">Utility</p>
                @foreach (['fr' => 'Français (fr)', 'en' => 'English (en)'] as $lg => $lab)
                    <div class="ht-wa-lab">{{ __('hotelwa.set_tpl_body', ['lang' => $lab]) }}</div>
                    @php $body = __('hotelwa.tpl_' . $k, [], $lg); @endphp
                    <div class="ht-wa-copy"><pre>{{ $body }}</pre><button type="button" class="ht-btn sm ht-copy" data-copy="{{ $body }}">{{ __('hotelwa.copy') }}</button></div>
                    <div class="ht-hint" style="margin:-4px 0 10px;">{{ __('hotelwa.set_tpl_samples') }}
                        @foreach (\App\Utils\HotelWhatsApp::sampleParams($bid, $k, $lg) as $i => $v) <code>&#123;&#123;{{ $i + 1 }}&#125;&#125;</code> {{ $v }}@if (! $loop->last) · @endif @endforeach</div>
                @endforeach
            </div>
        </details>
    @endforeach
    <form method="POST" action="{{ action([$S, 'checkWhatsappTemplates']) }}" style="margin-top:12px;">@csrf
        <button class="ht-btn" id="ht_wa_check" @disabled(! $acc || ! $acc->hasCredentials() || empty($acc->waba_id))><i class="fas fa-sync"></i> {{ __('hotelwa.set_tpl_check') }}</button>
        @if ($acc && $acc->templates_checked_at)<span class="ht-hint">{{ __('hotelwa.set_tpl_checked', ['date' => @format_datetime($acc->templates_checked_at)]) }}</span>@endif
    </form>
</div>
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('.ht-copy');
    if (!b) { return; }
    var text = b.getAttribute('data-copy'), old = b.textContent;
    var done = function () { b.textContent = @json(__('hotelwa.copied')); setTimeout(function () { b.textContent = old; }, 1500); };
    var fallback = function () { var t = document.createElement('textarea'); t.value = text; t.style.position = 'fixed'; t.style.top = '-1000px'; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); } catch (x) {} t.remove(); done(); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, fallback); } else { fallback(); }
});
</script>
