{{-- PosInnova halls: a visitor looks at the halls, their prices, what is free, and asks for a date (App\Utils\HallWeb). No library. --}}
@php
    use App\Utils\HotelSite;
    $m = fn ($n) => HotelSite::money($b->id, $n);
    $hour = fn ($t) => HotelSite::hour($t);
    $old = fn ($k, $d = '') => old($k, $d);
    $ways = array_keys(array_filter($slots, fn ($t, $k) => $halls->contains(fn ($h) => $h->price($k) !== null), ARRAY_FILTER_USE_BOTH));
    $first = in_array('evening', $ways, true) ? 'evening' : $ways[0];
@endphp
<!doctype html>
<html lang="{{ $lang }}" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('halls.w_title', ['name' => $b->name]) }}</title>
@if ($open)<meta name="description" content="{{ __('halls.w_desc', ['name' => $b->name, 'city' => optional($loc)->city]) }}"><link rel="canonical" href="{{ $url }}">@else<meta name="robots" content="noindex">@endif
@if ($logo)<link rel="icon" href="{{ $logo }}">@endif
<style>
  @@font-face { font-family: "Mona Sans"; src: url({{ asset('css/mona/mona-sans.woff2') }}) format('woff2'); font-weight: 200 900; font-display: swap; }
  :root { --a: {{ $accent }}; --on: {{ $on }}; --ink: #101828; --mut: #475467; --line: #d0d5dd; }
  [hidden] { display: none !important; } * { box-sizing: border-box; } body { margin: 0; background: #f4f5f7; color: var(--ink); font: 16px/1.5 "Mona Sans", "Segoe UI", Roboto, Arial, sans-serif; }
  .w { max-width: 1080px; margin: 0 auto; padding: 0 18px; } a { color: inherit; }
  header { background: #fff; border-bottom: 1px solid #eaecf0; } header .w { display: flex; align-items: center; justify-content: space-between; gap: 14px; min-height: 68px; }
  header img { max-height: 46px; max-width: 170px; display: block; } header .b { font-weight: 700; font-size: 18px; text-decoration: none; } header .l { font-weight: 700; padding: 10px 6px; }
  .pre { background: #fef0c7; color: #7a2e0e; text-align: center; padding: 9px 16px; font-weight: 600; font-size: 14.5px; }
  h1 { font-size: clamp(27px, 5vw, 42px); line-height: 1.12; margin: 34px 0 6px; letter-spacing: -.02em; } .lead { color: var(--mut); margin: 0 0 24px; font-size: 17px; max-width: 60ch; }
  h2 { font-size: 20px; margin: 0 0 14px; } .c { background: #fff; border-radius: 14px; padding: 22px; margin-bottom: 18px; box-shadow: 0 1px 2px rgba(16,24,40,.08); }
  .g { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; } label.f { display: block; font-weight: 600; font-size: 14.5px; }
  input, select, textarea { width: 100%; font: inherit; padding: 11px 12px; border: 1px solid #98a2b3; border-radius: 10px; background: #fff; color: var(--ink); min-height: 48px; margin-top: 5px; } textarea { min-height: 76px; }
  input:focus-visible, select:focus-visible, textarea:focus-visible, button:focus-visible, a:focus-visible { outline: 3px solid #84adff; outline-offset: 2px; }
  .halls { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; } .hall { position: relative; display: flex; flex-direction: column; border: 2px solid var(--line); border-radius: 14px; overflow: hidden; background: #fff; cursor: pointer; }
  .hall input { position: absolute; opacity: 0; width: 1px; min-height: 0; height: 1px; } .hall:has(input:checked) { border-color: var(--a); box-shadow: 0 0 0 2px var(--a); } .hall:has(input:focus-visible) { outline: 3px solid #84adff; outline-offset: 3px; }
  .hall .ph { height: 178px; background: #e4e7ec; display: flex; overflow-x: auto; scroll-snap-type: x mandatory; } .hall .ph img { width: 100%; height: 100%; object-fit: cover; flex: none; scroll-snap-align: start; }
  .hall .t { padding: 15px 16px; flex: 1; display: flex; flex-direction: column; gap: 4px; } .hall strong { font-size: 18px; } .hall .s { color: var(--mut); font-size: 14.5px; } .hall .p { font-weight: 700; font-size: 17px; margin-top: auto; padding-top: 6px; }
  .st { display: inline-block; font-weight: 700; font-size: 14px; padding: 7px 16px; } .st.y { background: #e5f4e4; color: #05603a; } .st.n { background: #fee4e2; color: #912018; } .hall.no { opacity: .72; }
  .x { display: grid; grid-template-columns: 1fr 104px; gap: 12px; align-items: center; padding: 8px 0; border-bottom: 1px solid #eaecf0; } .x:last-child { border: 0; } .x small { display: block; color: var(--mut); font-weight: 400; } .x input { margin: 0; }
  details { border: 1px solid var(--line); border-radius: 10px; padding: 2px 14px; margin-top: 14px; } details summary { cursor: pointer; font-weight: 700; min-height: 46px; display: flex; align-items: center; justify-content: space-between; list-style: none; } details summary::-webkit-details-marker { display: none; } details summary::after { content: '+'; font-size: 21px; color: var(--mut); padding-left: 12px; } details[open] summary::after { content: '–'; } .err { background: #fee4e2; color: #912018; font-weight: 600; border-radius: 10px; padding: 12px 15px; margin-bottom: 16px; }
  .go { background: var(--a); color: var(--on); border: 0; border-radius: 11px; font: inherit; font-weight: 700; font-size: 17px; padding: 14px 26px; min-height: 54px; cursor: pointer; width: 100%; } .go:disabled { opacity: .6; } .n { color: var(--mut); font-size: 14.5px; margin: 10px 0 0; }
  .trap { position: absolute; left: -9999px; } .two { display: grid; grid-template-columns: 1fr; gap: 0 20px; } footer { color: var(--mut); padding: 10px 0 40px; font-size: 14.5px; }
  @media (max-width: 560px) { .c { padding: 18px 15px; } }
</style>
</head>
<body>
@if (! $open)<div class="pre">{{ __('halls.w_closed') }}</div>@endif
<header><div class="w"><a class="b" href="{{ $home }}">@if ($logo)<img src="{{ $logo }}" alt="{{ $b->name }}">@else{{ $b->name }}@endif</a><a class="l" href="{{ request()->fullUrlWithQuery(['lang' => $lang === 'fr' ? 'en' : 'fr']) }}">{{ $lang === 'fr' ? 'English' : 'Français' }}</a></div></header>
<main class="w">
    <h1>{{ __('halls.w_h') }}</h1><p class="lead">{{ __('halls.w_lead') }}</p>
    @if (session('hall_error'))<div class="err" role="alert" id="err">{{ session('hall_error') }}</div>@endif
    <form method="post" action="{{ url('hall/book/' . $b->slug) }}" id="ask">@csrf
        <section class="c"><h2>{{ __('halls.w_1') }}</h2><div class="g">
            <label class="f">{{ __('halls.date') }}<input type="date" name="date" min="{{ now()->format('Y-m-d') }}" value="{{ $old('date') }}" required></label>
            <label class="f">{{ __('halls.part') }}<select name="slot">@foreach ($ways as $k)<option value="{{ $k }}" @selected($old('slot', $first) === $k)>{{ __('halls.slot_' . $k) }}@if ($k !== 'hours') ({{ $hour($slots[$k][0]) }} - {{ $hour($slots[$k][1]) }})@endif</option>@endforeach</select></label>
            <label class="f" data-hours hidden>{{ __('halls.hour_from') }}<input type="time" name="from" value="{{ $old('from', '09:00') }}"></label>
            <label class="f" data-hours hidden>{{ __('halls.hour_to') }}<input type="time" name="to" value="{{ $old('to', '12:00') }}"></label>
            <label class="f">{{ __('halls.days') }}<input type="number" name="days" min="1" max="31" value="{{ $old('days', 1) }}"></label>
            <label class="f">{{ __('halls.guests') }}<input type="number" name="guests" min="0" inputmode="numeric" value="{{ $old('guests') }}"></label>
        </div></section>
        <section class="c"><h2>{{ __('halls.w_2') }}</h2><div class="halls" role="radiogroup" aria-label="{{ __('halls.w_2') }}">
            @foreach ($halls as $h)
            <label class="hall" data-hall="{{ $h->id }}"><input type="radio" name="hall_id" value="{{ $h->id }}" @checked((int) $old('hall_id', $halls->count() === 1 ? $h->id : 0) === (int) $h->id) required>
                @if ($pics = $photos[$h->id] ?? null)<span class="ph">@foreach ($pics as $i => $p)<img src="{{ $p->url(960) }}" srcset="{{ $p->srcset() }}" sizes="(min-width: 700px) 340px, 100vw" alt="{{ $h->name }}" loading="{{ $i ? 'lazy' : 'eager' }}">@endforeach</span>@endif
                <span class="t"><strong>{{ $h->name }}</strong>@if ($h->capacity)<span class="s">{{ __('halls.seats', ['n' => $h->capacity]) }}</span>@endif @if ($h->about)<span class="s">{{ $h->about }}</span>@endif<span class="p" data-from="{{ __('halls.set_from', ['n' => $m($h->from())]) }}">{{ __('halls.set_from', ['n' => $m($h->from())]) }}</span></span><span class="st" hidden></span></label>
            @endforeach
        </div></section>
        <section class="c"><h2>{{ __('halls.w_3') }}</h2><div class="g">
            <label class="f">{{ __('halls.w_your_name') }}<input name="name" autocomplete="name" maxlength="150" value="{{ $old('name') }}" required></label>
            <label class="f">{{ __('halls.w_your_phone') }}<input name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" value="{{ $old('phone') }}" required></label>
            <label class="f">{{ __('halls.event') }}<select name="event">@foreach (\App\HallBooking::EVENTS as $e)<option value="{{ $e }}" @selected($old('event') === $e)>{{ __('halls.ev_' . $e) }}</option>@endforeach</select></label></div>
            @if ($extras->isNotEmpty())<details @if (array_filter((array) $old('extras', []))) open @endif><summary>{{ __('halls.w_extras') }}</summary><div>@foreach ($extras as $x)<label class="x"><span>{{ $x->name }}<small>{{ $m($x->price) }} {{ __('halls.per_' . $x->per) }}</small></span><input type="number" min="0" name="extras[{{ $x->id }}]" inputmode="numeric" placeholder="0" value="{{ $old('extras.' . $x->id) }}"></label>@endforeach</div></details>@endif
            <label class="f" style="margin-top:12px">{{ __('halls.w_note') }}<textarea name="note" maxlength="500">{{ $old('note') }}</textarea></label>
            <label class="trap" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
            <button class="go" type="submit" style="margin-top:16px" @if (! $open) disabled @endif>{{ __('halls.w_send') }}</button>
            <p class="n">{{ __('halls.w_small', ['p' => (int) $s['advance_pct']]) }}</p></section>
    </form>
</main>
<footer class="w">{{ $b->name }}@if (optional($loc)->city), {{ $loc->city }}@endif @if (optional($loc)->mobile)· <a href="tel:{{ preg_replace('/[^\d+]/', '', $loc->mobile) }}">{{ $loc->mobile }}</a>@endif</footer>
<script>
(function () {
    var f = document.getElementById('ask'), turn = 0, YES = {!! json_encode(__('halls.w_free')) !!}, NO = {!! json_encode(__('halls.w_busy')) !!}, NOT = {!! json_encode(__('halls.w_no_way')) !!}, URL_ = {!! json_encode(url('hall/book/' . $b->slug . '/free')) !!};
    function look() {
        var by = f.slot.value === 'hours', mine = ++turn;
        document.querySelectorAll('[data-hours]').forEach(function (x) { x.hidden = !by; });
        if (!f.date.value || (by && !(f.from.value && f.to.value))) { return; }
        fetch(URL_ + '?' + new URLSearchParams({ date: f.date.value, slot: f.slot.value, days: f.days.value || 1, from: f.from.value, to: f.to.value }), { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json(); }).then(function (j) {
                if (mine !== turn) { return; }
                document.querySelectorAll('[data-hall]').forEach(function (h) {
                    var r = j.ok && j.halls[h.dataset.hall], s = h.querySelector('.st'), p = h.querySelector('.p');
                    s.hidden = !r; p.textContent = r && r.price ? r.price : p.dataset.from; h.classList.toggle('no', !!r && !r.free);
                    if (r) { s.textContent = r.free ? YES : (r.price ? NO : NOT); s.className = 'st ' + (r.free ? 'y' : 'n'); }
                });
            }).catch(function () {});
    }
    ['date', 'slot', 'days', 'from', 'to'].forEach(function (k) { f[k].addEventListener('change', look); });
    f.addEventListener('submit', function () { setTimeout(function () { f.querySelector('.go').disabled = true; }, 0); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } });
    look(); var e = document.getElementById('err'); if (e) { e.scrollIntoView({ block: 'center' }); }
})();
</script>
</body>
</html>
