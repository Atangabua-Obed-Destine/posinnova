@extends('layouts.app')
@section('title', __('halls.menu_new'))

@section('content')
@include('halls.partials.styles')
@php
    $H = \App\Http\Controllers\HallController::class;
    $was = fn ($k, $d = '') => old($k, $d);
    $qty = $same ? $same->lines->where('kind', 'extra')->pluck('quantity', 'extra_id')->map(fn ($n) => $n + 0)->all() : [];
    $slot0 = $was('slot', optional($same)->slot ?: 'evening');
    $hall0 = (int) $was('hall_id', $hall_id ?: ($halls->count() === 1 ? $halls->first()->id : 0));
@endphp
<section class="content ht" id="hl_create">
    <div class="ht-head"><div><h1>{{ __('halls.menu_new') }}</h1><p>{{ __('halls.new_lead') }}</p></div>
        <div class="ht-actions"><a class="ht-btn" href="{{ action([$H, 'index']) }}">{{ __('halls.menu_calendar') }}</a></div></div>
    @if ($halls->isEmpty())<a class="ht-note amber" href="{{ url('halls/setup') }}">{{ __('halls.needs_setup') }}</a>@endif

    <form method="post" action="{{ action([$H, 'store']) }}" id="hl_form" autocomplete="off">@csrf
        <input type="hidden" name="contact_id" id="hl_contact" value="{{ $was('contact_id', optional($same)->contact_id) }}">
        <div class="hl-cols">
            <div>
                <div class="ht-card"><h2 class="pr-h"><span class="pr-step">1</span>{{ __('halls.s_when') }}</h2>
                    <div class="ht-fields">
                        <div class="ht-f"><label for="hl_date">{{ __('halls.date') }} *</label><input id="hl_date" name="date" type="date" class="ht-in" min="{{ now()->format('Y-m-d') }}" value="{{ $was('date', $date) }}" required></div>
                        <div class="ht-f"><label for="hl_days">{{ __('halls.days') }}</label><input id="hl_days" name="days" type="number" min="1" max="31" class="ht-in" value="{{ $was('days', optional($same)->days ?: 1) }}"></div>
                    </div>
                    <div class="ht-f"><label id="hl_part">{{ __('halls.part') }} *</label>
                        <div class="hl-seg" role="radiogroup" aria-labelledby="hl_part">
                            @foreach ($slots as $k => $t)
                                <label><input type="radio" name="slot" value="{{ $k }}" {{ $slot0 === $k ? 'checked' : '' }}><span>{{ __('halls.slot_' . $k) }}<small>{{ $k === 'hours' ? '…' : $t[0] . ' - ' . $t[1] }}</small></span></label>
                            @endforeach
                        </div></div>
                    <div class="ht-fields" id="hl_hours" {{ $slot0 === 'hours' ? '' : 'hidden' }}>
                        <div class="ht-f"><label for="hl_from">{{ __('halls.hour_from') }}</label><input id="hl_from" name="from" type="time" class="ht-in" value="{{ $was('from', $same && $same->slot === 'hours' ? $same->starts_at->format('H:i') : '14:00') }}"></div>
                        <div class="ht-f"><label for="hl_to">{{ __('halls.hour_to') }}</label><input id="hl_to" name="to" type="time" class="ht-in" value="{{ $was('to', $same && $same->slot === 'hours' ? $same->ends_at->format('H:i') : '18:00') }}"></div>
                    </div>
                    <div class="ht-f" style="margin-bottom:0"><label id="hl_which">{{ __('halls.hall') }} *</label>
                        <div class="hl-pick" id="hl_halls" role="radiogroup" aria-labelledby="hl_which">
                            @foreach ($halls as $h)
                                <label><input type="radio" name="hall_id" value="{{ $h->id }}" data-caution="{{ (float) $h->caution }}" data-cap="{{ $h->capacity }}" {{ $hall0 === (int) $h->id ? 'checked' : '' }}>
                                    <span class="in" data-hall="{{ $h->id }}"><span class="bd"><span class="nm">{{ $h->name }}</span>@if ($h->capacity)<span class="sb">{{ __('halls.seats', ['n' => $h->capacity]) }}</span>@endif<span class="pr"></span><span class="sb by"></span></span><span class="ft">{{ __('halls.pick_date') }}</span></span></label>
                            @endforeach
                        </div></div>
                    <p class="ht-note red" id="hl_msg" role="alert" style="margin-top:12px" hidden></p>
                </div>

                <div class="ht-card"><h2 class="pr-h"><span class="pr-step">2</span>{{ __('halls.s_who') }}</h2>
                    <div class="ht-fields">
                        <div class="ht-f" style="position:relative"><label for="hl_name">{{ __('halls.name') }} *</label><input id="hl_name" name="name" class="ht-in" maxlength="150" value="{{ $was('name', optional(optional($same)->contact)->name) }}" required>
                            <div id="hl_found" class="ht-card" style="position:absolute;top:100%;left:0;right:0;z-index:20;padding:6px;margin:2px 0 0;box-shadow:0 8px 24px rgba(16,24,40,.18)" hidden></div></div>
                        <div class="ht-f"><label for="hl_mobile">{{ __('halls.mobile') }} *</label><input id="hl_mobile" name="mobile" type="tel" class="ht-in" value="{{ $was('mobile', optional($same)->phone) }}" required></div>
                    </div>
                    <p class="ht-note green" id="hl_known" {{ $was('contact_id', optional($same)->contact_id) ? '' : 'hidden' }}>✓ {{ __('halls.known') }} · <a href="#" id="hl_other" style="color:inherit;text-decoration:underline">{{ __('halls.other_person') }}</a></p>
                    <div class="ht-fields">
                        <div class="ht-f"><label for="hl_event">{{ __('halls.event') }}</label><select id="hl_event" name="event" class="ht-in">@foreach (\App\HallBooking::EVENTS as $e)<option value="{{ $e }}" {{ $was('event', optional($same)->event) === $e ? 'selected' : '' }}>{{ __('halls.ev_' . $e) }}</option>@endforeach</select></div>
                        <div class="ht-f"><label for="hl_title">{{ __('halls.title') }}</label><input id="hl_title" name="title" class="ht-in" maxlength="150" value="{{ $was('title', optional($same)->title) }}" placeholder="{{ __('halls.title_ph') }}"></div>
                        <div class="ht-f"><label for="hl_guests">{{ __('halls.guests') }}</label><input id="hl_guests" name="guests" type="number" min="0" class="ht-in" value="{{ $was('guests', optional($same)->guests ?: '') }}"></div>
                        <div class="ht-f"><label for="hl_lang">{{ __('halls.lang') }}</label><select id="hl_lang" name="lang" class="ht-in"><option value="fr" {{ $was('lang', optional($same)->lang ?: app()->getLocale()) === 'fr' ? 'selected' : '' }}>Français</option><option value="en" {{ $was('lang', optional($same)->lang ?: app()->getLocale()) === 'en' ? 'selected' : '' }}>English</option></select></div>
                        <div class="ht-f"><label for="hl_source">{{ __('halls.source') }}</label><select id="hl_source" name="source" class="ht-in">@foreach (['desk', 'phone', 'whatsapp'] as $k)<option value="{{ $k }}" {{ $was('source') === $k ? 'selected' : '' }}>{{ __('halls.src_' . $k) }}</option>@endforeach</select></div>
                    </div>
                </div>

                <div class="ht-card"><h2 class="pr-h"><span class="pr-step">3</span>{{ __('halls.s_extras') }}</h2>
                    @forelse ($extras as $x)
                        <div class="hl-x" data-x="{{ $x->id }}" data-price="{{ (float) $x->price }}" data-per="{{ $x->per }}">
                            <span><span class="nm">{{ $x->name }}</span><br><span class="ht-muted ht-small">{{ \App\Utils\HotelSite::money($x->business_id, $x->price) }} {{ __('halls.per_' . $x->per) }}{{ $x->quantity !== null ? ' · ' . __('halls.have_n', ['n' => $x->quantity]) : '' }}</span></span>
                            <input name="extras[{{ $x->id }}]" type="number" min="0" step="any" class="ht-in" value="{{ $was('extras.' . $x->id, $qty[$x->id] ?? '') }}" placeholder="0" aria-label="{{ __('halls.how_many') }}: {{ $x->name }}"><span class="am"></span></div>
                    @empty<p class="ht-muted">{{ __('halls.no_extras') }}</p>@endforelse
                    <div class="ht-fields" style="margin-top:12px">
                        <div class="ht-f"><label for="hl_note">{{ __('halls.note') }}</label><textarea id="hl_note" name="note" class="ht-in" rows="2">{{ $was('note', optional($same)->note) }}</textarea></div>
                        <div class="ht-f"><label for="hl_team">{{ __('halls.team_note') }}</label><textarea id="hl_team" name="team_note" class="ht-in" rows="2" placeholder="{{ __('halls.team_note_ph') }}">{{ $was('team_note', optional($same)->team_note) }}</textarea></div>
                    </div>
                </div>
            </div>

            <div class="ht-card hl-sum" style="position:sticky;top:12px"><h2 class="pr-h"><span class="pr-step">4</span>{{ __('halls.s_end') }}</h2>
                <div class="ht-row"><span>{{ __('halls.hall_price') }}</span><strong id="s_hall">-</strong></div>
                <div class="ht-row"><span>{{ __('halls.extras') }}</span><strong id="s_extras">-</strong></div>
                <div class="ht-row" id="s_disc_row" hidden><span>{{ __('halls.discount') }}</span><strong id="s_disc"></strong></div>
                <div class="ht-row tot"><span>{{ __('halls.total') }}</span><strong id="s_total">-</strong></div>
                @if ($manage)
                <details class="ht-more" style="margin:6px 0 12px" {{ $was('price') || $was('discount') ? 'open' : '' }}><summary class="ht-link" style="color:#1849a9;font-weight:600">{{ __('halls.b_change') }}</summary>
                    <div class="ht-f" style="margin-top:8px"><label for="hl_price">{{ __('halls.price_own') }}</label><input id="hl_price" name="price" class="ht-in" inputmode="decimal" value="{{ $was('price') }}"></div>
                    <div class="ht-f"><label for="hl_discount">{{ __('halls.discount') }}</label><input id="hl_discount" name="discount" class="ht-in" inputmode="decimal" value="{{ $was('discount') }}"></div>
                    <div class="ht-f"><label for="hl_discount_why">{{ __('halls.disc_why') }}</label><input id="hl_discount_why" name="discount_why" class="ht-in" maxlength="190" value="{{ $was('discount_why') }}"></div></details>
                @endif
                <div class="ht-f"><label for="hl_caution">{{ __('halls.caution') }}</label><input id="hl_caution" name="caution" class="ht-in" inputmode="decimal" value="{{ $was('caution', $same ? (float) $same->caution : '') }}"><span class="ht-muted ht-small">{{ __('halls.caution_hint') }}</span></div>

                <h3 style="margin-top:16px">{{ __('halls.answer') }}</h3>
                <label class="hl-radio"><input type="radio" name="as" value="quote" {{ $was('as', 'quote') === 'quote' ? 'checked' : '' }}><span><strong>{{ __('halls.as_quote') }}</strong><br><span class="ht-muted ht-small">{{ __('halls.as_quote_d') }}</span></span></label>
                <label class="hl-radio"><input type="radio" name="as" value="hold" {{ $was('as') === 'hold' ? 'checked' : '' }}><span style="flex:1"><strong>{{ __('halls.as_hold') }}</strong><br><span class="ht-muted ht-small">{{ __('halls.as_hold_d') }}</span>
                    <input name="hold_until" type="date" class="ht-in" style="margin-top:6px" aria-label="{{ __('halls.hold_b') }}" min="{{ now()->format('Y-m-d') }}" value="{{ $was('hold_until', now()->addDays((int) $s['hold_days'])->format('Y-m-d')) }}"></span></label>
                <label class="hl-radio"><input type="radio" name="as" value="pay" {{ $was('as') === 'pay' ? 'checked' : '' }}><span style="flex:1"><strong>{{ __('halls.as_pay') }}</strong><br><span class="ht-muted ht-small" id="s_need">&nbsp;</span></span></label>
                <div class="ht-fields" id="hl_pay" {{ $was('as') === 'pay' ? '' : 'hidden' }}>
                    <div class="ht-f"><label for="hl_now">{{ __('halls.pay_now') }}</label><input id="hl_now" name="pay_now" class="ht-in" inputmode="decimal" value="{{ $was('pay_now') }}" {{ $was('as') === 'pay' ? '' : 'disabled' }}></div>
                    <div class="ht-f"><label for="hl_method">{{ __('halls.method') }}</label><select id="hl_method" name="method" class="ht-in">@foreach ($methods as $k => $n)<option value="{{ $k }}" {{ $was('method', 'cash') === $k ? 'selected' : '' }}>{{ $n }}</option>@endforeach</select></div>
                </div>
                <button class="ht-btn pri" type="submit" id="hl_save" style="width:100%;min-height:48px;margin-top:6px">{{ __('halls.save') }}</button>
            </div>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
(function () {
    var f = document.getElementById('hl_form'); if (! f) { return; }
    var T = {!! json_encode(['free' => __('halls.is_free'), 'taken' => __('halls.is_taken'), 'none' => __('halls.no_price'), 'pick' => __('halls.pick_date'), 'by' => __('halls.taken_by', ['who' => '%s']), 'need' => __('halls.as_pay_d', ['n' => '%s'])], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
    var URL_CHECK = {!! json_encode(url('halls/check')) !!}, URL_PEOPLE = {!! json_encode(url('halls/people')) !!}, PCT = {{ (float) $s['advance_pct'] }}, CUR = {!! json_encode(mb_substr(\App\Utils\HotelSite::money(session('user.business_id'), 0), 1)) !!}, FR = {{ app()->getLocale() === 'fr' ? 'true' : 'false' }};
    var $ = function (id) { return document.getElementById(id); }, state = null, seq = 0;
    function money(n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, FR ? '\u202F' : ',') + CUR; }
    function num(el) { if (! el || ! el.value) { return 0; } return typeof __read_number === 'function' && window.jQuery ? (__read_number(jQuery(el)) || 0) : (parseFloat(el.value.replace(/[\s,]/g, '')) || 0); }
    function val(n) { var r = f.querySelector('input[name="' + n + '"]:checked'); return r ? r.value : ''; }
    function paint() {
        var hall = val('hall_id'), h = state && state.halls ? state.halls[hall] : null, days = state && state.days || Math.max(1, parseInt($('hl_days').value, 10) || 1), guests = parseInt($('hl_guests').value, 10) || 0, ex = 0;
        f.querySelectorAll('.hl-x').forEach(function (r) {
            var n = parseFloat(r.querySelector('input').value) || 0, p = parseFloat(r.dataset.price) * n * (r.dataset.per === 'event' ? 1 : days); ex += p; r.querySelector('.am').textContent = n ? money(p) : '';
        });
        var own = $('hl_price') && $('hl_price').value !== '' ? num($('hl_price')) : null, price = own !== null ? own : (h ? h.price : null), disc = num($('hl_discount'));
        $('s_hall').textContent = price === null ? '-' : money(price); $('s_extras').textContent = ex ? money(ex) : '-'; $('s_disc_row').hidden = ! disc; $('s_disc').textContent = '- ' + money(disc);
        var total = price === null ? null : Math.max(0, price + ex - disc); $('s_total').textContent = total === null ? '-' : money(total);
        $('s_need').textContent = total ? T.need.replace('%s', money(Math.round(total * PCT / 100))) : ' ';
        if (total !== null && ! $('hl_now').dataset.typed && val('as') === 'pay') { $('hl_now').value = Math.round(total * PCT / 100); }
    }
    function halls() {
        document.querySelectorAll('#hl_halls .in').forEach(function (c) {
            var h = state && state.halls ? state.halls[c.dataset.hall] : null, ft = c.querySelector('.ft'), pr = c.querySelector('.pr'), by = c.querySelector('.by');
            ft.className = 'ft' + (h ? (h.free && h.price !== null ? ' yes' : ' no') : ''); ft.textContent = h ? (! h.free ? T.taken : (h.price === null ? T.none : T.free)) : T.pick;
            pr.textContent = h && h.price !== null ? money(h.price) : ''; by.textContent = h && h.by ? T.by.replace('%s', h.by) : '';
        });
    }
    function check() {
        var hours = val('slot') === 'hours'; $('hl_hours').hidden = ! hours;
        if (! $('hl_date').value) { state = null; halls(); paint(); return; }
        var n = ++seq, q = new URLSearchParams({ date: $('hl_date').value, slot: val('slot'), days: $('hl_days').value || 1, from: $('hl_from').value, to: $('hl_to').value });
        fetch(URL_CHECK + '?' + q, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
            if (n !== seq) { return; }
            $('hl_msg').hidden = !! d.ok; $('hl_msg').textContent = d.ok ? '' : d.msg; state = d.ok ? d : null; halls(); paint();
        }).catch(function () {});
    }
    function caution() { var r = f.querySelector('input[name="hall_id"]:checked'); if (r && ! $('hl_caution').dataset.typed) { $('hl_caution').value = parseFloat(r.dataset.caution) || ''; } }
    ['hl_date', 'hl_days', 'hl_from', 'hl_to'].forEach(function (id) { $(id).addEventListener('change', check); });
    f.querySelectorAll('input[name="slot"]').forEach(function (r) { r.addEventListener('change', check); });
    f.querySelectorAll('input[name="hall_id"]').forEach(function (r) { r.addEventListener('change', function () { caution(); paint(); }); });
    f.addEventListener('input', function (e) { if (e.target.id === 'hl_now') { e.target.dataset.typed = 1; } if (e.target.id === 'hl_caution') { e.target.dataset.typed = 1; } paint(); });
    f.querySelectorAll('input[name="as"]').forEach(function (r) { r.addEventListener('change', function () { var p = val('as') === 'pay'; $('hl_pay').hidden = ! p; $('hl_now').disabled = ! p; paint(); }); });
    // a meal for each guest: as many as the guests
    var g0 = $('hl_guests').value; $('hl_guests').addEventListener('change', function () { f.querySelectorAll('.hl-x[data-per="guest"] input').forEach(function (i) { if (i.value && i.value === g0) { i.value = $('hl_guests').value; } }); g0 = $('hl_guests').value; paint(); });
    f.querySelectorAll('.hl-x[data-per="guest"] input').forEach(function (i) { i.addEventListener('focus', function () { if (! i.value && $('hl_guests').value) { i.value = $('hl_guests').value; i.select(); paint(); } }); });
    // somebody already known
    var wait; function clear() { $('hl_contact').value = ''; $('hl_known').hidden = true; }
    function look() {
        clearTimeout(wait); if ($('hl_contact').value) { return; }
        var q = this.value.trim(); if (q.length < 3) { $('hl_found').hidden = true; return; }
        wait = setTimeout(function () {
            fetch(URL_PEOPLE + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (l) {
                var box = $('hl_found'); box.innerHTML = ''; box.hidden = ! l.length;
                l.forEach(function (c) { var b = document.createElement('button'); b.type = 'button'; b.className = 'ht-btn'; b.style.cssText = 'width:100%;justify-content:space-between;margin-bottom:4px;border:0'; b.textContent = c.name + (c.mobile ? ' · ' + c.mobile : '');
                    b.addEventListener('click', function () { $('hl_contact').value = c.id; $('hl_name').value = c.name; if (c.mobile) { $('hl_mobile').value = c.mobile; } box.hidden = true; $('hl_known').hidden = false; }); box.appendChild(b); });
            }).catch(function () {});
        }, 300);
    }
    $('hl_name').addEventListener('input', look); $('hl_mobile').addEventListener('input', look);
    $('hl_other').addEventListener('click', function (e) { e.preventDefault(); clear(); $('hl_name').value = ''; $('hl_mobile').value = ''; $('hl_name').focus(); });
    document.addEventListener('click', function (e) { if (! $('hl_found').contains(e.target)) { $('hl_found').hidden = true; } });
    if ({{ $was('caution') !== '' || $same ? 'true' : 'false' }}) { $('hl_caution').dataset.typed = 1; } else { caution(); }
    check(); paint();
})();
</script>
@endsection
