{{-- PosInnova: Hotel setup › Website (App\Utils\HotelSite). $site: HotelSiteSetupController::data() --}}
@php
    use App\Utils\HotelSite;
    use App\HotelSitePhoto;
    $s = $site['s'];
    $act = $types->where('is_active', true)->values();
    $has_mod = fn ($m) => in_array($m, $site['modules'], true);
@endphp
<style>
.hs { max-width: 1040px; }
.hs-top { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between; }
.hs-top strong { font-size: 16px; display: block; } .hs-top .addr { font-weight: 600; word-break: break-all; }
.hs-sec { border-top: 1px solid #eaecf0; padding-top: 16px; margin-top: 18px; } .hs-sec:first-of-type { border-top: 0; padding-top: 0; margin-top: 0; }
.hs-ticks { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 4px 14px; margin: 6px 0 4px; }
.hs-ticks label { display: flex; gap: 10px; align-items: center; min-height: 40px; font-weight: 500; margin: 0; cursor: pointer; } .hs-ticks input { width: 19px; height: 19px; margin: 0; flex: none; }
.hs-pics { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 14px; margin: 10px 0 4px; }
.hs-pic { border: 1px solid #eaecf0; border-radius: 10px; overflow: hidden; background: #fff; } .hs-pic img { display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: cover; }
.hs-pic > div { padding: 8px 10px 10px; } .hs-pic .acts { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; } .hs-pic form { margin: 0; } .hs-pic .ht-btn.sm { min-height: 38px; }
.hs-pic .warn { font-size: 12.5px; color: #93370d; line-height: 1.35; margin-top: 4px; }
.hs-part { border-top: 1px solid #eaecf0; padding: 14px 0; } .hs-part-h { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; } .hs-part-h h3 { margin: 0; }
.hs-up input[type=file] { position: absolute; width: 1px; height: 1px; opacity: 0; } .hs-up label { margin: 0; cursor: pointer; } .hs-up input:focus-visible + label { outline: 2px solid #84adff; outline-offset: 2px; }
.hs-room { border: 1px solid #eaecf0; border-radius: 12px; padding: 14px; margin-top: 12px; } .hs-room h4 { margin: 0 0 10px; font-size: 15px; font-weight: 700; }
.hs-save { position: sticky; bottom: 0; background: #fff; padding: 12px 0; border-top: 1px solid #eaecf0; margin-top: 18px; z-index: 5; }
@media (max-width: 600px) { .hs-pics { grid-template-columns: 1fr 1fr; gap: 10px; } }
</style>
<div class="hs">
    {{-- open or closed, and its address --}}
    <div class="ht-card hs-top" id="hs_state">
        <div>
            <strong>{{ $site['open'] ? __('hsite.set_open') : __('hsite.set_is_closed') }}</strong>
            @if ($site['address'])
                <a class="ht-link addr" href="{{ $site['address'] }}" target="_blank" rel="noopener" id="hs_addr">{{ $site['address'] }}</a>
                @if (empty($site['b']->custom_domain))<span class="ht-hint" style="display:block;">{{ __('hsite.set_domain') }}</span>@endif
            @endif
            @if (! $site['ready'])<span class="ht-hint" style="display:block;">{{ $site['address'] ? __('hsite.set_not_ready') : __('hsite.set_no_slug') }}</span>
            @elseif (! $site['open'])<span class="ht-hint" style="display:block;">{{ __('hsite.set_open_hint') }}</span>@endif
        </div>
        <div class="ht-actions">
            @if ($site['address'])
                <a class="ht-btn" href="{{ $site['address'] }}" target="_blank" rel="noopener" id="hs_look">{{ __('hsite.set_look') }}</a>
                <button type="button" class="ht-btn" data-hs-copy="{{ $site['address'] }}" data-done="{{ __('hsite.set_copied') }}">{{ __('hsite.set_copy') }}</button>
            @endif
            @if ($site['ready'])
                <form method="POST" action="{{ url('hotel/setup/website/open') }}" style="margin:0;">@csrf<input type="hidden" name="on" value="{{ $s['on'] ? 0 : 1 }}">
                    <button class="ht-btn {{ $s['on'] ? '' : 'ok' }}" id="hs_open">{{ $s['on'] ? __('hsite.set_b_close') : __('hsite.set_b_open') }}</button></form>
            @endif
        </div>
    </div>

    {{-- the photos --}}
    <div class="ht-card" id="hs_photos">
        <h2>{{ __('hsite.set_photos') }}</h2>
        <p class="ht-muted" style="margin:-6px 0 12px;">{{ __('hsite.set_photos_hint') }}</p>
        @php
            $parts = [];
            foreach (HotelSitePhoto::SECTIONS as $k) {
                if ($k === 'room') {
                    foreach ($act as $t) {
                        $parts[] = [$k, $t->id, __('hsite.p_room') . ': ' . $t->name];
                    }
                } elseif (! in_array($k, ['gym', 'pressing'], true) || $has_mod($k)) {
                    $parts[] = [$k, null, __('hsite.p_' . $k)];
                }
            }
        @endphp
        @foreach ($parts as [$k, $tid, $label])
            @php
                $list = ($site['photos'][$k] ?? collect())->where('room_type_id', $tid)->values();
                $pid = 'hs_up_' . $k . $tid;
            @endphp
            <div class="hs-part" data-part="{{ $k }}{{ $tid }}">
                <div class="hs-part-h"><h3>{{ $label }}</h3>
                    <form method="POST" action="{{ url('hotel/setup/website/photos') }}" enctype="multipart/form-data" class="hs-up">@csrf
                        <input type="hidden" name="section" value="{{ $k }}"><input type="hidden" name="room_type_id" value="{{ $tid }}">
                        <input type="file" name="photos[]" id="{{ $pid }}" accept="image/jpeg,image/png,image/webp" multiple data-hs-up>
                        <label class="ht-btn sm" for="{{ $pid }}" style="min-height:42px;" data-wait="{{ __('hsite.set_adding') }}"><i class="fas fa-camera"></i> {{ __('hsite.set_add') }}</label>
                    </form></div>
                @if ($list->isEmpty())
                    <div class="ht-hint" style="margin-top:4px;">{{ __('hsite.set_none_yet') }}</div>
                @else
                    <div class="hs-pics">
                        @foreach ($list as $p)
                            <div class="hs-pic" data-photo="{{ $p->id }}">
                                <img src="{{ $p->url(480) }}" alt="{{ $p->says() }}" loading="lazy">
                                <div>
                                    @if ($p->w < 900)<div class="warn">{{ __('hsite.set_small_photo', ['w' => $p->w]) }}</div>@endif
                                    <details class="ht-more"><summary class="ht-link" style="padding:8px 0;">{{ $p->says() ?: __('hsite.set_says') }}</summary>
                                        <form method="POST" action="{{ url('hotel/setup/website/photos/' . $p->id) }}">@csrf
                                            <input class="ht-in" name="says_en" maxlength="160" value="{{ $p->says_en }}" aria-label="{{ __('hsite.set_says') }}, {{ __('hsite.set_en') }}" placeholder="{{ __('hsite.set_en') }}" style="margin-bottom:6px;">
                                            <input class="ht-in" name="says_fr" maxlength="160" value="{{ $p->says_fr }}" aria-label="{{ __('hsite.set_says') }}, {{ __('hsite.set_fr') }}" placeholder="{{ __('hsite.set_fr') }}" style="margin-bottom:6px;">
                                            <button class="ht-btn sm">{{ __('hsite.set_save') }}</button></form></details>
                                    <div class="acts">
                                        @if (! $loop->first)
                                            <form method="POST" action="{{ url('hotel/setup/website/photos/' . $p->id) }}">@csrf<input type="hidden" name="do" value="first"><button class="ht-btn sm">{{ __('hsite.set_first') }}</button></form>
                                        @endif
                                        <form method="POST" action="{{ url('hotel/setup/website/photos/' . $p->id) }}" data-hs-sure="{{ __('hsite.set_photo_q') }}">@csrf<input type="hidden" name="do" value="remove"><button class="ht-btn sm danger">{{ __('hsite.set_photo_del') }}</button></form>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- the words, how people reach the hotel, what the page shows --}}
    <form method="POST" action="{{ url('hotel/setup/website') }}" class="ht-card" id="hs_form">
        @csrf
        <div class="hs-sec">
            <h2>{{ __('hsite.set_words') }}</h2>
            <p class="ht-muted" style="margin:-6px 0 12px;">{{ __('hsite.set_words_hint') }}</p>
            <div class="ht-fields" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr));">
                @foreach (['en', 'fr'] as $l)
                    <div>
                        <div class="ht-f"><label for="hs_h_{{ $l }}">{{ __('hsite.set_headline') }} ({{ __('hsite.set_' . $l) }})</label><input class="ht-in" name="headline_{{ $l }}" id="hs_h_{{ $l }}" maxlength="90" value="{{ $s['headline_' . $l] }}" placeholder="{{ __('hsite.h1', ['city' => optional($site['loc'])->city ?: '…'], $l) }}"></div>
                        <div class="ht-f"><label for="hs_l_{{ $l }}">{{ __('hsite.set_lead') }} ({{ __('hsite.set_' . $l) }})</label><textarea class="ht-in" name="lead_{{ $l }}" id="hs_l_{{ $l }}" rows="2" maxlength="240" placeholder="{{ __('hsite.lead', [], $l) }}">{{ $s['lead_' . $l] }}</textarea></div>
                        <div class="ht-f"><label for="hs_a_{{ $l }}">{{ __('hsite.set_about') }} ({{ __('hsite.set_' . $l) }})</label><textarea class="ht-in" name="about_{{ $l }}" id="hs_a_{{ $l }}" rows="4" maxlength="900">{{ $s['about_' . $l] }}</textarea></div>
                    </div>
                @endforeach
            </div>
            <div class="ht-f" style="max-width:240px;"><label for="hs_accent">{{ __('hsite.set_colour') }}</label><input class="ht-in" type="color" name="accent" id="hs_accent" value="{{ $s['accent'] }}" style="height:46px;padding:4px;"></div>
        </div>

        <div class="hs-sec">
            <h2>{{ __('hsite.set_reach') }}</h2>
            <div class="ht-fields">
                <div class="ht-f"><label for="hs_phone">{{ __('hsite.set_phone') }}</label><input class="ht-in" type="tel" name="phone" id="hs_phone" maxlength="40" value="{{ $s['phone'] }}" placeholder="{{ optional($site['loc'])->mobile }}"></div>
                <div class="ht-f"><label for="hs_wa">{{ __('hsite.set_wa') }}</label><input class="ht-in" type="tel" name="whatsapp" id="hs_wa" maxlength="40" value="{{ $s['whatsapp'] }}"></div>
                <div class="ht-f"><label for="hs_mail">{{ __('hsite.set_email') }}</label><input class="ht-in" type="email" name="email" id="hs_mail" maxlength="120" value="{{ $s['email'] }}" placeholder="{{ optional($site['loc'])->email }}"></div>
            </div>
            <div class="ht-fields" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr));">
                <div class="ht-f"><label for="hs_addr_in">{{ __('hsite.set_address') }}</label><input class="ht-in" name="address" id="hs_addr_in" maxlength="200" value="{{ $s['address'] }}"></div>
                <div class="ht-f"><label for="hs_map">{{ __('hsite.set_map') }}</label><input class="ht-in" name="map" id="hs_map" maxlength="300" value="{{ $s['map'] }}" placeholder="https://maps.app.goo.gl/…"><span class="ht-hint">{{ __('hsite.set_map_hint') }}</span></div>
            </div>
            <div class="ht-fields">
                <div class="ht-f"><label for="hs_lat">{{ __('hsite.set_lat') }}</label><input class="ht-in" name="lat" id="hs_lat" inputmode="decimal" maxlength="20" value="{{ $s['lat'] }}" placeholder="5.9631"></div>
                <div class="ht-f"><label for="hs_lng">{{ __('hsite.set_lng') }}</label><input class="ht-in" name="lng" id="hs_lng" inputmode="decimal" maxlength="20" value="{{ $s['lng'] }}" placeholder="10.1591"></div>
                <div class="ht-f"><label for="hs_fb">{{ __('hsite.set_fb') }}</label><input class="ht-in" name="facebook" id="hs_fb" maxlength="300" value="{{ $s['facebook'] }}"></div>
                <div class="ht-f"><label for="hs_ig">{{ __('hsite.set_ig') }}</label><input class="ht-in" name="instagram" id="hs_ig" maxlength="300" value="{{ $s['instagram'] }}"></div>
            </div>
        </div>

        <div class="hs-sec">
            <h2>{{ __('hsite.set_has') }}</h2>
            <p class="ht-muted" style="margin:-6px 0 6px;">{{ __('hsite.set_has_hint') }}</p>
            <div class="hs-ticks">@foreach (HotelSite::HAS as $k => $i)<label><input type="checkbox" name="has[]" value="{{ $k }}" @checked(in_array($k, (array) $s['has'], true))> {{ __('hsite.has_' . $k) }}</label>@endforeach</div>
        </div>

        <div class="hs-sec">
            <h2>{{ __('hsite.set_rooms') }}</h2>
            @foreach ($act as $t)
                @php $x = (array) $t->site; @endphp
                <div class="hs-room"><h4>{{ $t->name }}</h4>
                    <input type="hidden" name="room[{{ $t->id }}][x]" value="1">
                    <div class="ht-fields" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr));">
                        @foreach (['en', 'fr'] as $l)
                            <div>
                                <div class="ht-f"><label for="hs_r{{ $t->id }}a{{ $l }}">{{ __('hsite.set_room_about') }} ({{ __('hsite.set_' . $l) }})</label><textarea class="ht-in" rows="2" maxlength="400" name="room[{{ $t->id }}][about_{{ $l }}]" id="hs_r{{ $t->id }}a{{ $l }}">{{ $x['about_' . $l] ?? '' }}</textarea></div>
                                <div class="ht-f"><label for="hs_r{{ $t->id }}b{{ $l }}">{{ __('hsite.set_beds') }} ({{ __('hsite.set_' . $l) }})</label><input class="ht-in" maxlength="60" name="room[{{ $t->id }}][beds_{{ $l }}]" id="hs_r{{ $t->id }}b{{ $l }}" value="{{ $x['beds_' . $l] ?? '' }}" placeholder="{{ __('hsite.set_beds_ph', [], $l) }}"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="ht-f" style="max-width:160px;"><label for="hs_r{{ $t->id }}s">{{ __('hsite.set_size') }}</label><input class="ht-in" type="number" min="0" max="500" name="room[{{ $t->id }}][size]" id="hs_r{{ $t->id }}s" value="{{ $x['size'] ?? '' }}"></div>
                    <div class="hs-ticks">@foreach (HotelSite::ROOM_HAS as $k => $i)<label><input type="checkbox" name="room[{{ $t->id }}][has][]" value="{{ $k }}" @checked(in_array($k, (array) ($x['has'] ?? []), true))> {{ __('hsite.has_' . $k) }}</label>@endforeach</div>
                    <div class="hs-ticks" style="border-top:1px solid #f2f4f7;"><label><input type="checkbox" name="room[{{ $t->id }}][hide]" value="1" @checked(! empty($x['hide']))> {{ __('hsite.set_hide') }}</label></div>
                </div>
            @endforeach
        </div>

        <div class="hs-sec">
            <h2>{{ __('hsite.set_parts') }}</h2>
            <p class="ht-muted" style="margin:-6px 0 6px;">{{ __('hsite.set_cats_hint') }}</p>
            @foreach (['food', 'bar'] as $k)
                <h3 style="margin:14px 0 0;">{{ __('hsite.set_' . $k) }}</h3>
                @if ($site['categories']->isEmpty())<div class="ht-hint">{{ __('hsite.set_no_cats') }}</div>
                @else<div class="hs-ticks">@foreach ($site['categories']->sortBy(fn ($n, $id) => ($at = array_search((int) $id, array_map('intval', (array) $s[$k . '_categories']), true)) === false ? 1000 + $id : $at) as $id => $n)<label><input type="checkbox" name="{{ $k }}_categories[]" value="{{ $id }}" @checked(in_array((int) $id, array_map('intval', (array) $s[$k . '_categories']), true))> {{ $n }}</label>@endforeach</div>@endif
            @endforeach
            <div class="hs-ticks" style="margin-top:14px;">
                @foreach (['gym', 'pressing'] as $k)
                    @if ($has_mod($k))<label><input type="checkbox" name="show_{{ $k }}" value="1" @checked($s['show_' . $k])> {{ __('hsite.set_' . $k) }}</label>@else<input type="hidden" name="show_{{ $k }}" value="{{ $s['show_' . $k] ? 1 : 0 }}">@endif
                @endforeach
                <label><input type="checkbox" name="show_free" value="1" @checked($s['show_free'])> {{ __('hsite.set_free') }}</label>
            </div>
            <h3 style="margin:16px 0 8px;">{{ __('hsite.set_hours') }}</h3>
            <div class="ht-fields">
                @foreach (['food', 'bar', 'gym', 'pressing'] as $k)
                    @if (in_array($k, ['food', 'bar'], true) || $has_mod($k))<div class="ht-f"><label for="hs_o_{{ $k }}">{{ __('hsite.t_' . $k) }}</label><input class="ht-in" name="{{ $k }}_hours" id="hs_o_{{ $k }}" maxlength="80" value="{{ $s[$k . '_hours'] }}"></div>@endif
                @endforeach
            </div>
        </div>

        <div class="hs-sec">
            <h2>{{ __('hsite.set_book_h') }}</h2>
            <div class="ht-fields">
                <div class="ht-f"><label for="hs_hold">{{ __('hsite.set_hold') }}</label><input class="ht-in" type="number" min="0" max="168" name="hold_hours" id="hs_hold" value="{{ (int) $s['hold_hours'] }}" style="max-width:140px;"><span class="ht-hint">{{ __('hsite.set_hold_hint') }}</span></div>
                <div class="ht-f" style="grid-column:1 / -1;"><label for="hs_pay">{{ __('hotelwa.set_pay') }}</label><textarea class="ht-in" name="wa_pay_info" id="hs_pay" rows="3" maxlength="400" placeholder="{{ __('hotelwa.set_pay_ph') }}">{{ $site['pay'] }}</textarea>
                    <span class="ht-hint">{{ __('hotelwa.set_pay_hint', ['rule' => __('hotel.dep_' . ($settings['deposit_rule'] ?? 'first_night'))]) }}</span></div>
            </div>
        </div>
        <div class="hs-save"><button class="ht-btn pri" id="hs_save" style="min-height:46px;">{{ __('hsite.set_save') }}</button></div>
    </form>
</div>
<script>
(function () {
    document.querySelectorAll('[data-hs-up]').forEach(function (i) {
        i.addEventListener('change', function () { if (i.files.length) { var l = i.parentNode.querySelector('label'); l.textContent = l.dataset.wait; i.form.submit(); } });
    });
    document.querySelectorAll('[data-hs-sure]').forEach(function (f) { f.addEventListener('submit', function (e) { if (!confirm(f.dataset.hsSure)) { e.preventDefault(); } }); });
    document.querySelectorAll('[data-hs-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            var t = document.createElement('textarea'), was = b.textContent; t.value = b.dataset.hsCopy; document.body.appendChild(t); t.select();
            try { document.execCommand('copy'); } catch (e) {} t.remove(); b.textContent = b.dataset.done; setTimeout(function () { b.textContent = was; }, 1600);
        });
    });
})();
</script>
