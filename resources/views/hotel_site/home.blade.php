{{-- PosInnova: the front page of a hotel's website. What it lists comes from the hotel's own screens. --}}
@php
    use App\Utils\HotelSite;
    $fr = HotelSite::lang() === 'fr';
    $bid = $b->id;
    $m = fn ($n) => HotelSite::money($bid, $n);
    $pic = fn ($k, $i = 0) => ($photos[$k] ?? collect())->values()->get($i);
    $day = $pic('day') ?: $pic('place') ?: $pic('food') ?: $pic('bar');
    $night = $pic('night');
    $clock = (int) now($b->time_zone ?: config('app.timezone'))->format('Hi');
    $dark = $night && ($clock >= 1830 || $clock < 600);
    $hour = fn ($t) => HotelSite::hour($t);
    $has_food = $food->isNotEmpty();
    $has_bar = $bar->isNotEmpty();
    $has_gym = $gym->isNotEmpty();
    $has_press = $pressing['items']->isNotEmpty();
    $show_gym = $has_gym || ($s['show_gym'] && $pic('gym'));
    $show_press = $has_press || ($s['show_pressing'] && $pic('pressing'));

    // a day at the hotel: only the moments the hotel has a photo of
    $cheap = fn ($list) => $list->flatten(1)->min('price');
    $moments = collect([
        ['07:00', 'morning', $s['show_food'] ? $pic('food') : null, null],
        ['09:00', 'gym', $s['show_gym'] ? $pic('gym') : null, $has_gym ? $gym->min('price') : null],
        ['13:00', 'lunch', $s['show_food'] ? $pic('food', 1) : null, null],
        ['17:00', 'pressing', $s['show_pressing'] ? $pic('pressing') : null, null],
        ['20:00', 'evening', $s['show_bar'] ? $pic('bar') : null, $has_bar ? $cheap($bar) : null],
        ['23:00', 'night', $pic('night', 1) ?: $night, null],
    ])->filter(fn ($x) => $x[2])->values();

    $links = array_filter(['rooms' => __('hsite.nav_rooms'), 'menu' => $has_food || $has_bar ? __('hsite.nav_menu') : null, 'gym' => $show_gym ? __('hsite.nav_gym') : null, 'pressing' => $show_press ? __('hsite.nav_pressing') : null, 'halls' => $halls->isNotEmpty() ? __('hsite.nav_halls') : null, 'contact' => __('hsite.nav_contact')]);
    $tabs = array_keys(array_filter(['food' => $has_food, 'bar' => $has_bar, 'gym' => $show_gym, 'pressing' => $show_press]));
    $tab_icon = ['food' => 'fork', 'bar' => 'glass', 'gym' => 'gym', 'pressing' => 'iron'];
    $title = HotelSite::say($s, 'headline') ?: ($city ? __('hsite.h1', ['city' => $city]) : __('hsite.h1_no'));
    $lead = HotelSite::say($s, 'lead') ?: __('hsite.lead');
    $about = HotelSite::say($s, 'about');
    $most = max(1, (int) $rooms->max('capacity'));
    $has = array_values(array_intersect(array_keys(HotelSite::HAS), (array) $s['has']));
    $place = collect(['place', 'day', 'night', 'bar', 'food', 'gym', 'pressing'])->flatMap(fn ($k) => in_array($k, ['day', 'night'], true) ? ($photos[$k] ?? collect())->slice(1) : ($photos[$k] ?? collect()))->take(12)->values();
    $go = $s['lat'] !== '' && $s['lng'] !== '' ? 'https://www.google.com/maps/dir/?api=1&destination=' . $s['lat'] . ',' . $s['lng'] : ($s['map'] ?: 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($b->name . ', ' . $address));
    $dep = $hs['deposit_rule'] ?? 'first_night';
    $from_price = $rooms->min(fn ($t) => (float) $t->rate_room_only + (float) $t->tourist_tax);
    $ld = array_filter(['@context' => 'https://schema.org', '@type' => 'Hotel', 'name' => $b->name, 'url' => HotelSite::url($b), 'telephone' => $phone, 'email' => $email, 'image' => $day ? $day->url(1920) : null, 'logo' => $logo,
        'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $address, 'addressLocality' => $city, 'addressCountry' => optional($loc)->country]), 'priceRange' => $from_price ? $m($from_price) . '+' : null,
        'checkinTime' => $hs['checkin_time'], 'checkoutTime' => $hs['checkout_time'], 'numberOfRooms' => (int) $rooms->sum('rooms_count'),
        'geo' => $s['lat'] !== '' && $s['lng'] !== '' ? ['@type' => 'GeoCoordinates', 'latitude' => $s['lat'], 'longitude' => $s['lng']] : null]);
    $in_town = $city ?: optional($loc)->name;
@endphp
@extends('hotel_site.layout')
@section('title', __('hsite.title', ['name' => $b->name, 'city' => $in_town]))
@section('desc', __('hsite.desc', ['name' => $b->name, 'city' => $in_town]))
@section('head')
@if ($day)
<meta property="og:image" content="{{ $day->url(960) }}">
@endif
<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endsection

@section('content')
<section class="hero {{ $day ? '' : 'hero--bare' }} {{ $dark ? 'is-night' : '' }}" id="top">
    @if ($day)
    <div class="hero__pics" aria-hidden="true">
        <img class="pic-day" src="{{ $day->url(960) }}" srcset="{{ $day->srcset() }}" sizes="100vw" alt="" fetchpriority="{{ $dark ? 'low' : 'high' }}">
        @if ($night)<img class="pic-night" src="{{ $night->url(960) }}" srcset="{{ $night->srcset() }}" sizes="100vw" alt="" fetchpriority="{{ $dark ? 'high' : 'low' }}">@endif
    </div>
    @endif
    <div class="wrap hero__in">
        @if ($day && $night)
        <div class="sky" role="group">
            <button type="button" data-sky="day" aria-pressed="{{ $dark ? 'false' : 'true' }}"><svg class="ic"><use href="#i-sun"/></svg>@lang('hsite.by_day')</button>
            <button type="button" data-sky="night" aria-pressed="{{ $dark ? 'true' : 'false' }}"><svg class="ic"><use href="#i-moon"/></svg>@lang('hsite.by_night')</button>
        </div>
        @endif
        <h1 class="h1 words" data-in>@foreach (explode(' ', $title) as $i => $w)<span style="--w:{{ $i }}">{{ $w }}</span> @endforeach</h1>
        <p class="hero__lead">{{ $lead }}</p>
    </div>
</section>

<div class="wrap">
    <form class="ask" id="ask" action="#rooms" novalidate>
        <label class="ask__f"><span>@lang('hsite.arrive')</span><input type="date" name="from" value="{{ $today->toDateString() }}" min="{{ $today->toDateString() }}" required></label>
        <label class="ask__f"><span>@lang('hsite.leave')</span><input type="date" name="to" value="{{ $today->copy()->addDay()->toDateString() }}" min="{{ $today->copy()->addDay()->toDateString() }}" required></label>
        <label class="ask__f ask__p"><span>@lang('hsite.people')</span><select name="people">@for ($i = 1; $i <= $most; $i++)<option value="{{ $i }}">{{ $i }} {{ __($i > 1 ? 'hsite.persons' : 'hsite.person') }}</option>@endfor</select></label>
        <button class="btn btn--main" type="submit">@lang('hsite.see_free')</button>
        <p class="ask__msg" role="alert" hidden></p>
    </form>
</div>

@if ($moments->count() >= 3)
<section class="day wrap" id="day" data-day>
    <div class="head"><h2 class="h2">{{ __('hsite.day_h', ['name' => $b->name]) }}</h2><p class="lead">@lang('hsite.day_s')</p></div>
    <div class="day__stage">
        @foreach ($moments as $i => $x)
        <figure class="day__pane {{ $i ? '' : 'on' }}">
            <img src="{{ $x[2]->url(960) }}" srcset="{{ $x[2]->srcset() }}" sizes="(min-width: 1240px) 1200px, 100vw" alt="{{ $x[2]->says() ?: __('hsite.m_' . $x[1] . '_t') }}" loading="{{ $i ? 'lazy' : 'eager' }}" width="{{ $x[2]->w }}" height="{{ $x[2]->h }}">
            <figcaption><strong>{{ __('hsite.m_' . $x[1] . '_t') }}</strong><span>{{ __('hsite.m_' . $x[1] . '_s') }}@if ($x[3]) {{ ucfirst(__('hsite.from', ['price' => $m($x[3])])) }}.@endif</span></figcaption>
        </figure>
        @endforeach
        <button type="button" class="day__stop" aria-pressed="false" data-pause="@lang('hsite.pause')" data-play="@lang('hsite.play')" aria-label="@lang('hsite.pause')"><svg class="p1"><use href="#i-pause"/></svg><svg class="p2"><use href="#i-play"/></svg></button>
    </div>
    <div class="day__line" role="group" aria-label="{{ __('hsite.day_h', ['name' => $b->name]) }}">
        @foreach ($moments as $i => $x)<button type="button" @if (! $i) aria-current="step" @endif><i></i><b>{{ $hour($x[0]) }}</b><span>{{ __('hsite.m_' . $x[1] . '_t') }}</span></button>@endforeach
    </div>
</section>
@endif

@if ($has)
<section class="has" aria-label="{{ $b->name }}">
    <div class="has__run {{ count($has) > 5 ? 'has__run--go' : '' }}">
        @foreach (count($has) > 5 ? [0, 1] : [0] as $copy)
        <ul @if ($copy) aria-hidden="true" @endif>@foreach ($has as $k)<li><svg class="ic"><use href="#i-{{ HotelSite::HAS[$k] }}"/></svg>{{ __('hsite.has_' . $k) }}</li>@endforeach</ul>
        @endforeach
    </div>
</section>
@endif

<section class="rooms wrap" id="rooms" data-free="{{ $base }}/free" data-one="@lang('hsite.night_1')" data-many="{{ __('hsite.night_n', ['n' => '%d']) }}">
    <div class="head"><h2 class="h2">@lang('hsite.rooms_h')</h2>
        <p class="lead" id="rooms-when" data-say="{{ __('hsite.rooms_for', ['when' => '%w', 'nights' => '%n']) }}">@lang('hsite.rooms_s')</p>
        <button type="button" class="link" id="rooms-change" hidden>@lang('hsite.change')</button></div>
    <p class="none" id="rooms-none" role="status" hidden>@lang('hsite.none_free') @if ($wa)<a href="https://wa.me/{{ $wa }}" rel="noopener">WhatsApp</a>@endif</p>
    @foreach ($rooms as $t)
    @php
        $shots = ($photos['room'] ?? collect())->where('room_type_id', $t->id)->values();
        $x = (array) $t->site;
        $of = fn ($k) => trim((string) ($x[$k . ($fr ? '_fr' : '_en')] ?? '')) ?: trim((string) ($x[$k . ($fr ? '_en' : '_fr')] ?? ''));
        $say = $of('about') ?: $t->description;
        $beds = $of('beds');
        $night_price = (float) $t->rate_room_only + (float) $t->tourist_tax;
        $bb_price = $t->rate_bb !== null ? (float) $t->rate_bb + (float) $t->tourist_tax : null;
    @endphp
    <article class="room rise" data-in data-room="{{ $t->id }}" data-name="{{ $t->name }}" data-cap="{{ $t->capacity }}" data-bb="{{ $bb_price !== null ? 1 : 0 }}">
        <div class="shots" data-shots>
            @if ($shots->isEmpty())
            <div class="shots__no"><svg class="ic"><use href="#i-bed"/></svg></div>
            @else
            <div class="shots__run" tabindex="0" aria-label="{{ $t->name }}">@foreach ($shots as $i => $p)<img src="{{ $p->url(480) }}" srcset="{{ $p->srcset() }}" sizes="(min-width: 1000px) 400px, 100vw" alt="{{ $p->says() ?: $t->name . ', ' . __('hsite.photo_n', ['n' => $i + 1, 'of' => $shots->count()]) }}" loading="lazy" width="{{ $p->w }}" height="{{ $p->h }}">@endforeach</div>
            @if ($shots->count() > 1)<button type="button" class="shots__b shots__b--l" aria-label="@lang('hsite.prev')"><svg class="ic"><use href="#i-left"/></svg></button><button type="button" class="shots__b shots__b--r" aria-label="@lang('hsite.next')"><svg class="ic"><use href="#i-right"/></svg></button><span class="shots__n"><b>1</b>/{{ $shots->count() }}</span>@endif
            @endif
        </div>
        <div class="room__b">
            <h3 class="h3">{{ $t->name }}</h3>
            @if ($say)<p>{{ $say }}</p>@endif
            <ul class="facts">
                <li><svg class="ic"><use href="#i-users"/></svg>{{ $t->capacity > 1 ? __('hsite.sleeps', ['n' => $t->capacity]) : __('hsite.sleeps_1') }}</li>
                @if ($beds)<li><svg class="ic"><use href="#i-bed"/></svg>{{ $beds }}</li>@endif
                @if (! empty($x['size']))<li><svg class="ic"><use href="#i-box"/></svg>{{ $x['size'] }} m²</li>@endif
                @foreach (array_intersect(array_keys(HotelSite::ROOM_HAS), (array) ($x['has'] ?? [])) as $k)<li><svg class="ic"><use href="#i-{{ HotelSite::ROOM_HAS[$k] }}"/></svg>{{ __('hsite.has_' . $k) }}</li>@endforeach
            </ul>
        </div>
        <div class="room__p">
            <p class="price"><b>{{ $m($night_price) }}</b><span>@lang('hsite.per_night')</span></p>
            @if ($bb_price !== null)<p class="small">{{ __('hsite.with_bb', ['price' => $m($bb_price)]) }}</p>@endif
            <p class="room__s" data-state hidden data-ok="@lang('hsite.is_free')" data-full="@lang('hsite.full')" data-left="{{ __('hsite.left', ['n' => '%d']) }}" data-small="{{ __('hsite.small', ['n' => '%d']) }}" data-total="{{ __('hsite.total_for', ['total' => '%t', 'nights' => '%n']) }}"></p>
            <button type="button" class="btn btn--main" data-book>@lang('hsite.book_this')</button>
        </div>
    </article>
    @endforeach
</section>

@if ($tabs)
<section class="more" id="menu">
    <div class="wrap">
    <div class="head"><h2 class="h2">@lang('hsite.more_h')</h2><p class="lead">@lang('hsite.more_s')</p></div>
    @if (count($tabs) > 1)
    <div class="tabs" role="tablist" aria-label="@lang('hsite.more_h')">@foreach ($tabs as $i => $k)<button type="button" role="tab" id="tab-{{ $k }}" aria-controls="pane-{{ $k }}" aria-selected="{{ $i ? 'false' : 'true' }}" @if ($i) tabindex="-1" @endif><svg class="ic"><use href="#i-{{ $tab_icon[$k] }}"/></svg>{{ __('hsite.t_' . $k) }}</button>@endforeach</div>
    @endif
    @foreach ($tabs as $i => $k)
    @php
        $p = $k === 'food' ? ($pic('food', 1) ?: $pic('food')) : ($k === 'bar' ? ($pic('bar', 1) ?: $pic('bar')) : $pic($k));
        $hours = HotelSite::hoursSaid($s[$k . '_hours'] ?? '');
    @endphp
    <div class="pane {{ $p ? '' : 'pane--full' }}" role="tabpanel" id="pane-{{ $k }}" aria-labelledby="tab-{{ $k }}" @if ($i) hidden @endif>
        @if ($p)<div class="pane__pic"><img src="{{ $p->url(960) }}" srcset="{{ $p->srcset() }}" sizes="(min-width: 1000px) 480px, 100vw" alt="{{ $p->says() ?: __('hsite.t_' . $k) }}" loading="lazy" width="{{ $p->w }}" height="{{ $p->h }}"></div>@endif
        <div class="pane__b">
            <h3 class="h3">{{ __('hsite.' . $k . '_s') }}</h3>
            @if ($hours)<p class="small hours"><svg class="ic"><use href="#i-clock"/></svg>{{ __('hsite.open_hours', ['h' => $hours]) }}</p>@endif
            @if ($k === 'food' || $k === 'bar')
                <div class="lists">
                @foreach ($k === 'food' ? $food : $bar as $cat => $rows)
                    <div class="list"><h4>{{ $cat }}</h4><ul>@foreach ($rows->values() as $j => $r)<li @if ($j >= 8) class="over" @endif><span>{{ $r->name }}@if (! in_array($r->variation, ['DUMMY', ''], true)), {{ $r->variation }}@endif</span><b>{{ $m($r->price) }}</b></li>@endforeach</ul>
                    @if ($rows->count() > 8)<button type="button" class="link" data-all="@lang('hsite.all_menu')" data-less="@lang('hsite.less')">@lang('hsite.all_menu')</button>@endif</div>
                @endforeach
                </div>
            @elseif ($k === 'gym' && $has_gym)
                <ul class="passes">@foreach ($gym as $g)<li><span><strong>{{ HotelSite::word($g->name) }}</strong><small>{{ $g->kind === 'visits' ? __('hsite.gym_visits', ['n' => $g->visits]) : ($g->kind === 'months' ? ($g->months > 1 ? __('hsite.gym_months', ['n' => $g->months]) : __('hsite.gym_month')) : __('hsite.gym_day')) }}</small></span><b>{{ $m($g->price) }}</b></li>@endforeach</ul>
                @if (\App\Utils\Gym::settings($bid)['guest_rule'] === 'free')<p class="small" style="margin-top:14px">@lang('hsite.gym_guest')</p>@endif
            @elseif ($k === 'pressing' && $has_press)
                <div class="scroll" tabindex="0"><table><thead><tr><th>@lang('hsite.piece')</th>@foreach ($pressing['services'] as $sv)<th class="num">{{ HotelSite::word($sv->name) }}</th>@endforeach</tr></thead><tbody>
                    @foreach ($pressing['items'] as $it)
                    <tr><th scope="row">{{ HotelSite::word($it->name) }}@if ($it->ready_days)<small>{{ $it->ready_days > 1 ? __('hsite.ready_in', ['n' => $it->ready_days]) : __('hsite.ready_1') }}</small>@endif</th>@foreach ($pressing['services'] as $sv)<td class="num">{{ ($pp = $it->prices->firstWhere('service_id', $sv->id)) && $pp->price > 0 ? $m($pp->price) : '-' }}</td>@endforeach</tr>
                    @endforeach
                </tbody></table></div>
            @else
                <p class="ask-us">@lang('hsite.ask_price') @if ($wa)<a href="https://wa.me/{{ $wa }}" rel="noopener">WhatsApp</a>@endif</p>
            @endif
        </div>
    </div>
    @endforeach
    </div>
</section>
@endif

@if ($halls->isNotEmpty())
<section class="rooms wrap" id="halls">
    <div class="head"><h2 class="h2">@lang('hsite.halls_h')</h2><p class="lead">@lang('hsite.halls_s')</p></div>
    @foreach ($halls as $h)
    @php $shots = ($hall_photos[$h->id] ?? collect())->values(); @endphp
    <article class="room rise" data-in>
        <div class="shots" data-shots>
            @if ($shots->isEmpty())
            <div class="shots__no"><svg class="ic"><use href="#i-users"/></svg></div>
            @else
            <div class="shots__run" tabindex="0" aria-label="{{ $h->name }}">@foreach ($shots as $i => $p)<img src="{{ $p->url(480) }}" srcset="{{ $p->srcset() }}" sizes="(min-width: 1000px) 400px, 100vw" alt="{{ $h->name }}, {{ __('hsite.photo_n', ['n' => $i + 1, 'of' => $shots->count()]) }}" loading="lazy" width="{{ $p->w }}" height="{{ $p->h }}">@endforeach</div>
            @if ($shots->count() > 1)<button type="button" class="shots__b shots__b--l" aria-label="@lang('hsite.prev')"><svg class="ic"><use href="#i-left"/></svg></button><button type="button" class="shots__b shots__b--r" aria-label="@lang('hsite.next')"><svg class="ic"><use href="#i-right"/></svg></button><span class="shots__n"><b>1</b>/{{ $shots->count() }}</span>@endif
            @endif
        </div>
        <div class="room__b"><h3 class="h3">{{ $h->name }}</h3>@if ($h->about)<p>{{ $h->about }}</p>@endif
            @if ($h->capacity)<ul class="facts"><li><svg class="ic"><use href="#i-users"/></svg>{{ __('hsite.halls_n', ['n' => $h->capacity]) }}</li></ul>@endif</div>
        <div class="room__p"><p class="price"><b>{{ $m($h->from()) }}</b><span>@lang('hsite.halls_from')</span></p><a class="btn btn--main" href="{{ url('hall/book/' . $b->slug) }}">@lang('hsite.halls_ask')</a></div>
    </article>
    @endforeach
</section>
@endif

<section class="wrap good" id="good">
    <div class="head head--l"><h2 class="h2">@lang('hsite.good_h')</h2>@if ($about)<p class="lead">{!! nl2br(e($about)) !!}</p>@endif</div>
    <dl class="cells">
        <div><dt><svg class="ic"><use href="#i-clock"/></svg>@lang('hsite.g_in_t')</dt><dd>{{ __('hsite.g_in_s', ['in' => $hour($hs['checkin_time']), 'out' => $hour($hs['checkout_time'])]) }} @if (($hs['late_checkout'] ?? '') === 'half')@lang('hsite.g_late')@endif</dd></div>
        <div><dt><svg class="ic"><use href="#i-wallet"/></svg>@lang('hsite.g_dep_t')</dt><dd>{{ __('hsite.g_dep_' . (in_array($dep, ['none', 'full'], true) ? $dep : 'first_night')) }}</dd></div>
        <div><dt><svg class="ic"><use href="#i-id"/></svg>@lang('hsite.g_id_t')</dt><dd>@lang('hsite.g_id_s')</dd></div>
        @if (! empty($hs['charge_to_room']) && ($has_food || $has_bar))<div><dt><svg class="ic"><use href="#i-fork"/></svg>@lang('hsite.g_room_t')</dt><dd>@lang('hsite.g_room_s')</dd></div>@endif
        @if ($wa)<div><dt><svg class="ic"><use href="#i-chat"/></svg>@lang('hsite.g_wa_t')</dt><dd>@lang('hsite.g_wa_s') <a href="{{ 'https://wa.me/' . $wa }}" rel="noopener">+{{ $wa }}</a></dd></div>@endif
        <div><dt><svg class="ic"><use href="#i-globe"/></svg>@lang('hsite.g_lang_t')</dt><dd>@lang('hsite.g_lang_s')</dd></div>
    </dl>
</section>

<section class="way">
    <div class="wrap">
        <h2 class="h2">@lang('hsite.way_h')</h2>
        <ol>@foreach ([1, 2, 3, 4] as $i)<li><strong>{{ __('hsite.w' . $i . '_t') }}</strong><p>{{ __('hsite.w' . $i . '_s') }}</p></li>@endforeach</ol>
    </div>
</section>

@if ($place->count() >= 3)
<section class="look" id="look">
    <div class="wrap head head--l"><h2 class="h2">@lang('hsite.look_h')</h2></div>
    <div class="look__run" tabindex="0" aria-label="@lang('hsite.look_h')">@foreach ($place as $p)<button type="button" data-big="{{ $p->url(1920) }}" data-says="{{ $p->says() }}"><img src="{{ $p->url(480) }}" srcset="{{ $p->srcset() }}" sizes="(min-width: 700px) 520px, 82vw" alt="{{ $p->says() ?: __('hsite.p_' . $p->section) }}" loading="lazy" width="{{ $p->w }}" height="{{ $p->h }}">@if ($p->says())<span>{{ $p->says() }}</span>@endif</button>@endforeach</div>
</section>
@endif

<section class="wrap find" id="contact">
    <div class="find__b">
        <h2 class="h2">@lang('hsite.find_h')</h2>
        <address>{{ $b->name }}@if ($address)<br>{{ $address }}@endif</address>
        <div class="btns"><a class="btn btn--main" href="{{ $go }}" target="_blank" rel="noopener"><svg class="ic"><use href="#i-pin"/></svg>@lang('hsite.directions')</a>
            @if ($phone)<a class="btn btn--soft" href="tel:{{ preg_replace('/[^\d+]+/', '', $phone) }}"><svg class="ic"><use href="#i-phone"/></svg>{{ $phone }}</a>@endif
            @if ($wa)<a class="btn btn--soft" href="https://wa.me/{{ $wa }}?text={{ rawurlencode(__('hsite.wa_text', ['name' => $b->name])) }}" rel="noopener"><svg class="ic"><use href="#i-chat"/></svg>@lang('hsite.write')</a>@endif</div>
        @if ($email)<p class="small"><a href="mailto:{{ $email }}">{{ $email }}</a></p>@endif
    </div>
    @if ($front = ($pic('day', 1) ?: $day))
    <div class="find__pic"><img src="{{ $front->url(960) }}" srcset="{{ $front->srcset() }}" sizes="(min-width: 1000px) 560px, 100vw" alt="{{ $front->says() ?: $b->name }}" loading="lazy" width="{{ $front->w }}" height="{{ $front->h }}"></div>
    @endif
</section>

<section class="last {{ $day ? '' : 'last--bare' }}">
    @if ($end = ($night ?: $day))
    <img src="{{ $end->url(960) }}" srcset="{{ $end->srcset() }}" sizes="100vw" alt="" loading="lazy">
    @endif
    <div class="wrap"><h2 class="h1">@lang('hsite.last_h')</h2><p>@lang('hsite.last_s')</p><a class="btn btn--main" href="#rooms">@lang('hsite.book')</a></div>
</section>

<dialog class="dlg" id="book" aria-labelledby="book-t">
    <form method="post" action="{{ $base }}/book" novalidate>
        @csrf
        <input type="hidden" name="room_type_id">
        <div class="dlg__h"><h2 class="h3" id="book-t" data-say="{{ __('hsite.d_title', ['room' => '%r']) }}"></h2><button type="button" class="dlg__x" data-shut aria-label="@lang('hsite.close')"><svg class="ic"><use href="#i-x"/></svg></button></div>
        <div class="dlg__b">
            <div class="two"><label class="f"><span>@lang('hsite.arrive')</span><input type="date" name="arrival" min="{{ $today->toDateString() }}" required></label><label class="f"><span>@lang('hsite.leave')</span><input type="date" name="departure" required></label></div>
            <label class="f"><span>@lang('hsite.people')</span><select name="people">@for ($i = 1; $i <= $most; $i++)<option value="{{ $i }}">{{ $i }} {{ __($i > 1 ? 'hsite.persons' : 'hsite.person') }}</option>@endfor</select></label>
            <fieldset class="pick" data-plan hidden><label><input type="radio" name="plan" value="room_only" checked><span>@lang('hsite.d_ro')</span><b data-ro></b></label><label><input type="radio" name="plan" value="bb"><span>@lang('hsite.d_bb')</span><b data-bbp></b></label></fieldset>
            <label class="f"><span>@lang('hsite.d_name')</span><input type="text" name="name" autocomplete="name" maxlength="150" required></label>
            <label class="f"><span>@lang('hsite.d_phone')</span><input type="tel" name="phone" autocomplete="tel" inputmode="tel" maxlength="30" required></label>
            <label class="f"><span>@lang('hsite.d_time')</span><select name="time"><option value="">@lang('hsite.d_time_0')</option>@foreach (range(8, 23) as $h)<option>{{ $hour(sprintf('%02d:00', $h)) }}</option>@endforeach</select></label>
            <label class="f"><span>@lang('hsite.d_note') <small>(@lang('hsite.d_opt'))</small></span><textarea name="note" rows="2" maxlength="300"></textarea></label>
            <label class="trap" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>
        </div>
        <div class="dlg__f">
            <p class="dlg__msg" role="alert" hidden></p>
            <p class="sum"><span>@lang('hsite.d_total')</span><b data-total>…</b></p>
            @if ($dep !== 'none')<p class="sum sum--s"><span>@lang('hsite.d_dep')</span><b data-dep>…</b></p>@endif
            <button class="btn btn--main btn--wide" type="submit" data-sending="@lang('hsite.d_sending')" data-net="@lang('hsite.e_net')" data-full="@lang('hsite.full')">@lang('hsite.d_send')</button>
            <p class="small">@lang('hsite.d_small')</p>
        </div>
    </form>
</dialog>
<dialog class="big" id="big"><img alt=""><p></p><button type="button" data-shut aria-label="@lang('hsite.close')"><svg class="ic"><use href="#i-x"/></svg></button></dialog>
@endsection
