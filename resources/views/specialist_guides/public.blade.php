@php $n = collect($services)->sum(fn ($s) => count($s['rows'])); $hosp = collect($services)->pluck('rows')->flatten(1)->pluck('pid')->unique()->count(); $url = route('guide.show', $g->slug); $desc = \Illuminate\Support\Str::limit($g->about ?: __('sguide.meta', ['name' => $g->name]), 160); @endphp
@php
    [$r, $gr, $b] = sscanf($g->colour, '#%02x%02x%02x'); $lum = (0.299 * $r + 0.587 * $gr + 0.114 * $b) / 255; $on = $lum > 0.6 ? '#111827' : '#ffffff'; $word = $lum > 0.45 ? '#1f2937' : $g->colour;
    $logo = $g->logo ? asset('uploads/business_logos/' . $g->logo) : null; $other = app()->getLocale() === 'fr' ? 'en' : 'fr'; $K = \App\Utils\SpecialistGuides::class;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $g->name }}{{ $g->subtitle ? ' · ' . $g->subtitle : '' }}</title>
    <meta name="description" content="{{ $desc }}">
    <meta property="og:title" content="{{ $g->name }}"><meta property="og:description" content="{{ $desc }}"><meta property="og:url" content="{{ $url }}">@if ($logo)<meta property="og:image" content="{{ $logo }}">@endif
    @if (! $g->is_public)<meta name="robots" content="noindex">@endif
    <meta name="theme-color" content="{{ $g->colour }}">
    <style>
        :root { --c: {{ $g->colour }}; --on: {{ $on }}; --w: {{ $word }}; } * { box-sizing: border-box; } [hidden] { display: none !important; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0f172a; background: #f1f5f9; line-height: 1.5; font-size: 16px; -webkit-text-size-adjust: 100%; }
        .wrap { max-width: 1080px; margin: 0 auto; padding: 0 16px; } a { color: var(--w); }
        header { background: var(--c); color: var(--on); padding: 20px 0 62px; } .top { display: flex; align-items: flex-start; gap: 14px; } .top img { width: 64px; height: 64px; object-fit: contain; background: #fff; border-radius: 14px; padding: 5px; flex: none; }
        h1 { margin: 0; font-size: 25px; line-height: 1.2; } .top p { margin: 4px 0 0; opacity: .95; } .lang { margin-left: auto; color: var(--on); border: 1px solid currentColor; border-radius: 10px; padding: 8px 12px; min-height: 44px; text-decoration: none; font-weight: 700; flex: none; } .about { margin: 14px 0 0; max-width: 760px; white-space: pre-line; }
        .find { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 14px; margin-top: -44px; box-shadow: 0 6px 20px rgba(15,23,42,.08); display: grid; grid-template-columns: 1fr; gap: 10px; }
        .find input[type=search], .find select { width: 100%; min-height: 48px; border: 1.5px solid #cbd5e1; border-radius: 11px; padding: 8px 12px; font: inherit; background: #fff; color: inherit; } .find input:focus, .find select:focus { outline: 3px solid var(--c); outline-offset: 1px; }
        .find label.t { display: flex; align-items: center; gap: 9px; min-height: 48px; font-weight: 600; cursor: pointer; } .find label.t input { width: 22px; height: 22px; margin: 0; accent-color: var(--w); } @media (min-width: 760px) { .find { grid-template-columns: 1.5fr 1fr auto; } }
        .chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0 4px; } .chips a { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 7px 14px; border-radius: 22px; background: #fff; border: 1.5px solid #cbd5e1; color: #0f172a; text-decoration: none; font-weight: 600; font-size: 15px; } .chips a small { color: #64748b; } .chips a.on { background: var(--c); border-color: var(--c); color: var(--on); } .chips a.on small { color: inherit; }
        section.s { margin: 22px 0 0; scroll-margin-top: 12px; } section.s h2 { font-size: 20px; margin: 0 0 10px; color: var(--w); } .rows { display: grid; grid-template-columns: 1fr; gap: 12px; } @media (min-width: 700px) { .rows { grid-template-columns: 1fr 1fr; } } @media (min-width: 1000px) { .rows { grid-template-columns: 1fr 1fr 1fr; } }
        .r { background: #fff; border: 1px solid #e2e8f0; border-radius: 15px; padding: 15px; display: flex; flex-direction: column; } .r h3 { margin: 0; font-size: 17px; line-height: 1.3; } .r .town, .r .mute { color: #475569; font-size: 14.5px; } .r .dr { margin-top: 6px; font-weight: 600; } .r .days { margin: 8px 0 0; font-weight: 600; } .r .days span { font-weight: 400; white-space: nowrap; } .r .note { margin-top: 5px; }
        .tag { display: inline-block; background: #ecfdf3; color: #05603a; border: 1px solid #abefc6; border-radius: 8px; padding: 1px 8px; font-size: 13.5px; font-weight: 700; } .go { margin-top: auto; padding-top: 13px; display: flex; flex-wrap: wrap; gap: 8px; } .go a { flex: 1 1 96px; text-align: center; min-height: 46px; display: inline-flex; align-items: center; justify-content: center; border-radius: 11px; padding: 8px 10px; font-weight: 700; text-decoration: none; border: 1.5px solid #cbd5e1; color: #0f172a; background: #fff; } .go a.b { background: var(--c); border-color: var(--c); color: var(--on); } .go a.w { border-color: #15803d; color: #166534; }
        .none { background: #fff; border: 1px dashed #94a3b8; border-radius: 15px; padding: 26px 16px; text-align: center; margin-top: 20px; } footer { margin: 34px 0 40px; color: #475569; font-size: 14.5px; text-align: center; } footer a { font-weight: 600; } a:focus-visible, button:focus-visible { outline: 3px solid var(--w); outline-offset: 2px; } .prev { background: #fffaeb; color: #7a2e0e; text-align: center; padding: 9px 14px; font-weight: 600; }
    </style>
</head>
<body>
@if (! $g->is_public)<div class="prev">@lang('sguide.preview')</div>@endif
<header><div class="wrap"><div class="top">@if ($logo)<img src="{{ $logo }}" alt="">@endif<div><h1>{{ $g->name }}</h1>@if ($g->subtitle)<p>{{ $g->subtitle }}</p>@endif</div><a class="lang" href="?lang={{ $other }}" lang="{{ $other }}" aria-label="{{ $other === 'fr' ? 'Français' : 'English' }}">{{ strtoupper($other) }}</a></div>
    @if ($g->about)<p class="about">{{ $g->about }}</p>@endif</div></header>
<main class="wrap">
    @if ($n)
    <div class="find" role="search"><input type="search" id="q" placeholder="@lang('sguide.search')" aria-label="@lang('sguide.search')">
        <select id="town" aria-label="@lang('sguide.town')"><option value="">@lang('sguide.all_towns')</option>@foreach ($towns as $t)<option value="{{ $K::plain($t) }}">{{ $t }}</option>@endforeach</select>
        <label class="t"><input type="checkbox" id="today"> @lang('sguide.today_only')</label></div>
    <nav class="chips" aria-label="@lang('sguide.services')"><a href="#" data-s="" class="on">@lang('sguide.all')</a>@foreach ($services as $s)<a href="#{{ $s['key'] }}" data-s="{{ $s['key'] }}">{{ $s['name'] }} <small>{{ count($s['rows']) }}</small></a>@endforeach</nav>
    @foreach ($services as $s)<section class="s" data-key="{{ $s['key'] }}"><h2>{{ $s['name'] }}</h2><div class="rows">
        @foreach ($s['rows'] as $r)@php $tel = $K::dial($r['phone']); $wa = $r['wa'] ? $K::whatsapp($r['wa'], __('sguide.wa_text', ['service' => $s['name'], 'place' => $r['place']])) : null; @endphp
            <article class="r" data-town="{{ $K::plain($r['town']) }}" data-today="{{ $r['today'] ? 1 : 0 }}" data-w="{{ $K::plain($s['name'] . ' ' . $r['place'] . ' ' . $r['town'] . ' ' . $r['doctor'] . ' ' . $r['note']) }}"><h3>{{ $r['place'] }}</h3>@if ($r['town'])<div class="town">{{ $r['town'] }}@if ($r['map']) · <a href="{{ $r['map'] }}" target="_blank" rel="noopener">@lang('sguide.map')</a>@endif</div>@elseif ($r['map'])<div class="town"><a href="{{ $r['map'] }}" target="_blank" rel="noopener">@lang('sguide.map')</a></div>@endif
                @if ($r['doctor'])<div class="dr">{{ $r['doctor'] }}</div>@endif
                @foreach ($r['says'] as $w)<div class="days">{{ $w['days'] }}@if ($w['times']) <span>{{ $w['times'] }}</span>@endif</div>@endforeach
                @if ($r['today'] && ($r['kind'] ?? '') !== 'always')<div style="margin-top:6px"><span class="tag">@lang('sguide.today')</span></div>@elseif ($r['next_words'])<div class="mute">{{ __(($r['kind'] ?? '') === 'months' ? 'sguide.next_month' : ($r['live'] ? 'sguide.next_free' : 'sguide.next'), ['date' => $r['next_words']]) }}</div>@endif
                @if ($r['note'])<div class="mute note">{{ $r['note'] }}</div>@endif
                <div class="go">@if ($r['book'])<a class="b" href="{{ $r['book'] }}">@lang('sguide.book')</a>@endif @if ($tel)<a class="{{ $r['book'] ? '' : 'b' }}" href="tel:{{ $tel }}" aria-label="{{ __('sguide.call_x', ['place' => $r['place'], 'no' => $r['phone']]) }}">@lang('sguide.call') {{ $r['phone'] }}</a>@endif @if ($wa)<a class="w" href="{{ $wa }}" target="_blank" rel="noopener">WhatsApp</a>@endif</div></article>@endforeach
        </div></section>@endforeach
    <div class="none" id="none" hidden role="status">@lang('sguide.nothing')</div>
    @else<div class="none" style="margin-top:-30px">@lang('sguide.empty')</div>@endif
    <footer>@if ($g->phone && $K::dial($g->phone))<p>{{ __('sguide.questions') }} <a href="tel:{{ $K::dial($g->phone) }}">{{ $g->phone }}</a></p>@endif<p>@lang('sguide.confirm')</p>@if ($n)<p><a href="{{ route('guide.poster', $g->slug) }}">@lang('sguide.poster')</a></p>@endif</footer>
</main>
<script>
(function () {
    var q = document.getElementById('q'); if (!q) { return; }
    var town = document.getElementById('town'), today = document.getElementById('today'), chips = [].slice.call(document.querySelectorAll('.chips a')), only = '';
    function plain(s) { return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim(); }
    function show() {
        var words = plain(q.value).split(/\s+/).filter(Boolean), any = false;
        document.querySelectorAll('section.s').forEach(function (s) {
            var n = 0; s.querySelectorAll('.r').forEach(function (r) {
                var ok = (!town.value || r.dataset.town === town.value) && (!today.checked || r.dataset.today === '1') && words.every(function (w) { return r.dataset.w.indexOf(w) >= 0; });
                r.hidden = !ok; if (ok) { n++; }
            });
            var c = document.querySelector('.chips a[data-s="' + s.dataset.key + '"]'); c.querySelector('small').textContent = n; c.hidden = !n && only !== s.dataset.key;
            s.hidden = !n || (only !== '' && only !== s.dataset.key); if (!s.hidden) { any = true; }
        });
        document.getElementById('none').hidden = any;
    }
    function pick(k, keep) {
        only = chips.some(function (c) { return c.dataset.s === k; }) ? k : '';
        chips.forEach(function (c) { var on = c.dataset.s === only; c.classList.toggle('on', on); if (on) { c.setAttribute('aria-current', 'true'); } else { c.removeAttribute('aria-current'); } });
        if (!keep) { history.replaceState(null, '', only ? '#' + only : location.pathname + location.search); } show();
    }
    chips.forEach(function (c) { c.addEventListener('click', function (e) { e.preventDefault(); pick(c.dataset.s); var x = only && document.querySelector('section.s[data-key="' + only + '"]'); if (x && !x.hidden && x.getBoundingClientRect().top > innerHeight * .6) { x.scrollIntoView({ behavior: 'smooth' }); } }); });
    q.addEventListener('input', show); town.addEventListener('change', show); today.addEventListener('change', show);
    window.addEventListener('hashchange', function () { pick(decodeURIComponent(location.hash.slice(1)), true); });
    pick(decodeURIComponent(location.hash.slice(1)), true);
})();
</script>
</body>
</html>
