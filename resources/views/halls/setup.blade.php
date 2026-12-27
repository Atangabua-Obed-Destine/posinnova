@extends('layouts.app')
@section('title', __('halls.menu_setup'))

@section('content')
@include('halls.partials.styles')
@php
    $l = app()->getLocale() === 'fr' ? 'fr' : 'en';
    $bid = session('user.business_id');
    $m = fn ($n) => \App\Utils\HotelSite::money($bid, $n);
    $hrs = fn ($min) => $min ? rtrim(rtrim(number_format($min / 60, 2, '.', ''), '0'), '.') : '';
    $n = fn ($v) => (float) $v > 0 ? number_format((float) $v, 0, '.', '') : '';
@endphp
<section class="content ht" id="hl_setup">
    <div class="ht-head"><div><h1>{{ __('halls.menu_setup') }}</h1><p>{{ __('halls.set_lead') }}</p></div>
        <div class="ht-actions"><a class="ht-btn" href="{{ url('halls') }}">{{ __('halls.menu_calendar') }}</a></div></div>

    <div class="ht-card" id="hl_halls"><h2 class="pr-h"><span class="pr-step {{ $halls->contains(fn ($h) => $h->from()) ? 'done' : '' }}">{{ $halls->contains(fn ($h) => $h->from()) ? '✓' : '1' }}</span>{{ __('halls.set_halls') }}</h2>
        <p class="ht-muted">{{ __('halls.set_halls_i') }}</p>
        <div class="hl-do">
        @foreach ($halls->concat([null]) as $h)
            <details {{ $h === null && $halls->isEmpty() ? 'open' : '' }} class="{{ $h === null ? 'main' : '' }}" data-hall="{{ optional($h)->id }}">
                <summary><span>{{ $h ? $h->name : __('halls.set_new') }}@if ($h)<span class="ht-muted ht-small" style="font-weight:500;display:block">{{ $h->is_active ? implode(' · ', array_filter([$h->capacity ? __('halls.seats', ['n' => $h->capacity]) : null, $h->from() ? __('halls.set_from', ['n' => $m($h->from())]) : __('halls.set_no_price')])) : __('halls.set_off') }}</span>@endif</span></summary>
                <div><form method="post" action="{{ url('halls/setup/hall') }}">@csrf
                    @if ($h)<input type="hidden" name="id" value="{{ $h->id }}">@endif
                    <div class="ht-fields">
                        <div class="ht-f"><label>{{ __('halls.set_name') }} *<input name="name" class="ht-in" style="margin-top:5px" maxlength="120" value="{{ optional($h)->name }}" placeholder="{{ __('halls.set_name_ph') }}" required></label></div>
                        <div class="ht-f"><label>{{ __('halls.set_cap') }}<input name="capacity" type="number" min="0" class="ht-in" style="margin-top:5px" value="{{ optional($h)->capacity ?: '' }}"></label></div>
                        <div class="ht-f"><label>{{ __('halls.caution') }}<input name="caution" class="ht-in" style="margin-top:5px" inputmode="decimal" value="{{ $n(optional($h)->caution) }}"></label></div>
                    </div>
                    <div class="ht-scroll"><table class="ht-t hl-price" style="margin-bottom:12px"><thead><tr><th>{{ __('halls.part') }}</th><th>{{ __('halls.set_price') }}</th><th>{{ __('halls.set_weekend') }}</th></tr></thead><tbody>
                        @foreach ($slots as $k => $t)
                            <tr><td><strong>{{ __('halls.slot_' . $k) }}</strong>@if ($k !== 'hours')<br><span class="ht-muted ht-small">{{ $t[0] }} - {{ $t[1] }}</span>@endif</td>
                                <td><input name="price[{{ $k }}]" class="ht-in" inputmode="decimal" value="{{ $n($h->prices[$k]['p'] ?? 0) }}" aria-label="{{ __('halls.set_price') }}: {{ __('halls.slot_' . $k) }}"></td>
                                <td><input name="weekend[{{ $k }}]" class="ht-in" inputmode="decimal" value="{{ $n($h->prices[$k]['w'] ?? 0) }}" placeholder="{{ __('halls.set_same') }}" aria-label="{{ __('halls.set_weekend') }}: {{ __('halls.slot_' . $k) }}"></td></tr>
                        @endforeach
                    </tbody></table></div>
                    <div class="ht-fields">
                        <div class="ht-f"><label>{{ __('halls.set_before') }}<input name="before" class="ht-in" style="margin-top:5px" inputmode="decimal" value="{{ $hrs(optional($h)->before_minutes) }}" placeholder="0"></label></div>
                        <div class="ht-f"><label>{{ __('halls.set_after') }}<input name="after" class="ht-in" style="margin-top:5px" inputmode="decimal" value="{{ $hrs(optional($h)->after_minutes) }}" placeholder="0"></label><span class="ht-muted ht-small">{{ __('halls.set_clean_i') }}</span></div>
                    </div>
                    <div class="ht-f"><label>{{ __('halls.set_about') }}<textarea name="about" class="ht-in" style="margin-top:5px" rows="2" placeholder="{{ __('halls.set_about_ph') }}">{{ optional($h)->about }}</textarea></label></div>
                    @if ($h)<label class="hl-tl"><input type="checkbox" name="is_active" value="1" {{ $h->is_active ? 'checked' : '' }}> {{ __('halls.set_on') }}</label>@endif
                    <label class="hl-tl"><input type="checkbox" name="on_site" value="1" {{ ! $h || $h->on_site ? 'checked' : '' }}> {{ __('halls.set_site') }}</label>
                    <div class="ht-actions" style="margin-top:10px"><button class="ht-btn pri" type="submit">{{ $h ? __('halls.b_save') : __('halls.set_new') }}</button>
                        @if ($h)<button class="ht-btn danger" type="submit" formaction="{{ url('halls/setup/hall/' . $h->id . '/remove') }}" formnovalidate onclick="return confirm({{ json_encode(__('halls.set_remove_q')) }})">{{ __('halls.set_remove') }}</button>@endif</div>
                </form></div></details>
        @endforeach
        </div>
    </div>

    <div class="ht-card" id="hl_extras"><h2 class="pr-h"><span class="pr-step {{ $extras->contains('is_active', true) ? 'done' : '' }}">{{ $extras->contains('is_active', true) ? '✓' : '2' }}</span>{{ __('halls.set_extras') }}</h2>
        <p class="ht-muted">{{ __('halls.set_extras_i') }}</p>
        @if ($extras->isEmpty())<form method="post" action="{{ url('halls/setup/usual') }}" style="margin-bottom:12px">@csrf<button class="ht-btn" type="submit" id="hl_usual">{{ __('halls.set_usual') }}</button></form>@endif
        <form method="post" action="{{ url('halls/setup/extras') }}" id="hl_x_form">@csrf
            <div class="ht-scroll"><table class="ht-t hl-stack" style="min-width:0"><thead><tr><th>{{ __('halls.set_x_name') }}</th><th>{{ __('halls.set_price') }}</th><th>{{ __('halls.set_x_per') }}</th><th>{{ __('halls.set_x_have') }}</th><th>{{ __('halls.set_x_on') }}</th><th>{{ __('halls.set_remove') }}</th></tr></thead><tbody>
                @foreach ($extras->concat([null]) as $x)
                @php $p = $x ? "extras[{$x->id}]" : 'new'; $who = $x ? $x->name : __('halls.set_x_new'); @endphp
                <tr><td data-l="{{ $x ? '' : __('halls.set_x_new') }}"><input name="{{ $p }}[name]" class="ht-in" maxlength="120" value="{{ optional($x)->name }}" placeholder="{{ $x ? '' : __('halls.set_x_new_ph') }}" aria-label="{{ __('halls.set_x_name') }}: {{ $who }}"></td>
                    <td data-l="{{ __('halls.set_price') }}"><input name="{{ $p }}[price]" class="ht-in" inputmode="decimal" value="{{ $n(optional($x)->price) }}" aria-label="{{ __('halls.set_price') }}: {{ $who }}"></td>
                    <td data-l="{{ __('halls.set_x_per') }}"><select name="{{ $p }}[per]" class="ht-in" aria-label="{{ __('halls.set_x_per') }}: {{ $who }}">@foreach (\App\HallExtra::PER as $per)<option value="{{ $per }}" {{ optional($x)->per === $per ? 'selected' : '' }}>{{ __('halls.per_' . ($per === 'guest' ? 'guest_day' : $per)) }}</option>@endforeach</select></td>
                    <td data-l="{{ __('halls.set_x_have') }}"><input name="{{ $p }}[quantity]" type="number" min="0" class="ht-in" value="{{ optional($x)->quantity }}" placeholder="{{ __('halls.set_x_have_ph') }}" aria-label="{{ __('halls.set_x_have') }}: {{ $who }}"></td>
                    @if ($x)<td data-l="{{ __('halls.set_x_on') }}"><label class="hl-tl"><input type="checkbox" name="{{ $p }}[on]" value="1" {{ $x->is_active || (float) $x->price <= 0 ? 'checked' : '' }} aria-label="{{ __('halls.set_x_on') }}: {{ $who }}"></label></td><td data-l="{{ __('halls.set_remove') }}"><label class="hl-tl"><input type="checkbox" name="{{ $p }}[gone]" value="1" aria-label="{{ __('halls.set_remove') }}: {{ $who }}"></label></td>
                    @else<td colspan="2"></td>@endif</tr>
                @endforeach
            </tbody></table></div>
            <button class="ht-btn pri" type="submit" style="margin-top:12px">{{ __('halls.b_save') }}</button></form>
    </div>

    <form method="post" action="{{ url('halls/setup/settings') }}" id="hl_settings">@csrf
        <div class="ht-card"><h2 class="pr-h"><span class="pr-step">3</span>{{ __('halls.set_rules') }}</h2>
            <div class="ht-fields" style="grid-template-columns:repeat(auto-fit,minmax(250px,1fr))">
                @foreach (['advance_pct' => 'adv', 'hold_days' => 'hold', 'balance_days' => 'bal', 'free_days' => 'free', 'keep_pct' => 'keep'] as $k => $w)
                    <div class="ht-f"><label for="s_{{ $k }}">{{ __('halls.set_' . $w) }}</label><input id="s_{{ $k }}" name="{{ $k }}" type="number" min="0" class="ht-in" style="max-width:140px;margin-top:auto" value="{{ $s[$k] }}"></div>
                @endforeach
            </div>
            <h3>{{ __('halls.set_hours') }}</h3><p class="ht-muted ht-small">{{ __('halls.set_hours_i') }}</p>
            <div class="ht-fields" style="grid-template-columns:repeat(auto-fit,minmax(250px,1fr))">
                @foreach ($slots as $k => $t)
                    @if ($k !== 'hours')<div class="ht-f"><label>{{ __('halls.slot_' . $k) }}</label><span style="display:flex;gap:8px;align-items:center"><input name="slot[{{ $k }}][0]" type="time" class="ht-in" value="{{ $t[0] }}" aria-label="{{ __('halls.slot_' . $k) }}: {{ __('halls.hour_from') }}"><span>-</span><input name="slot[{{ $k }}][1]" type="time" class="ht-in" value="{{ $t[1] }}" aria-label="{{ __('halls.slot_' . $k) }}: {{ __('halls.hour_to') }}"></span></div>@endif
                @endforeach
            </div>
            <h3>{{ __('halls.set_we') }}</h3>
            <div class="hl-seg">@for ($i = 1; $i <= 7; $i++)<label style="flex:0 0 auto"><input type="checkbox" name="weekend[]" value="{{ $i }}" {{ in_array($i, array_map('intval', (array) $s['weekend']), true) ? 'checked' : '' }}><span>{{ \Carbon\Carbon::now()->startOfWeek(\Carbon\Carbon::MONDAY)->addDays($i - 1)->locale($l)->isoFormat('ddd') }}</span></label>@endfor</div>
        </div>
        <div class="ht-card"><h2 class="pr-h"><span class="pr-step">4</span>{{ __('halls.set_papers') }}</h2>
            <div class="ht-f"><label for="s_pay">{{ __('halls.set_pay') }}</label><textarea id="s_pay" name="pay_how" class="ht-in" rows="2" placeholder="{{ __('halls.set_pay_ph') }}">{{ $s['pay_how'] }}</textarea></div>
            <div class="ht-grid ht-g3">@foreach (['fr' => 'Français', 'en' => 'English'] as $k => $w)<div class="ht-f"><label for="s_t_{{ $k }}">{{ __('halls.set_terms', ['lang' => $w]) }}</label><textarea id="s_t_{{ $k }}" name="terms_{{ $k }}" class="ht-in" rows="4" placeholder="{{ __('halls.set_terms_ph', [], $k) }}">{{ $s['terms_' . $k] }}</textarea></div>@endforeach</div>
            <div class="ht-fields"><div class="ht-f"><label for="s_prefix">{{ __('halls.set_prefix') }}</label><input id="s_prefix" name="prefix" class="ht-in" maxlength="8" value="{{ $s['prefix'] }}"></div>
                <div class="ht-f"><label for="s_loc">{{ __('halls.set_loc') }}</label><select id="s_loc" name="location_id" class="ht-in">@foreach ($locations as $id => $w)<option value="{{ $id }}" {{ (int) $s['location_id'] === (int) $id ? 'selected' : '' }}>{{ $w }}</option>@endforeach</select></div></div>
        </div>
        <div class="ht-card"><h2 class="pr-h"><span class="pr-step">5</span>{{ __('halls.set_wa') }}</h2>
            <div class="ht-note {{ $waReady ? 'green' : 'amber' }}">{{ __($waReady ? 'halls.set_wa_on' : 'halls.set_wa_off') }}</div>
            <div class="ht-grid ht-g3">
                @foreach (['confirmed', 'reminder'] as $k)
                <div style="border:1px solid #eaecf0;border-radius:10px;padding:12px"><label class="hl-tl"><input type="checkbox" name="send_{{ $k }}" value="1" {{ ! empty($s['send_' . $k]) ? 'checked' : '' }}> {{ __('halls.set_wa_' . $k) }}</label>
                    <div class="ht-f" style="margin-top:6px"><label for="s_tpl_{{ $k }}">{{ __('halls.set_tpl') }}</label><input id="s_tpl_{{ $k }}" name="tpl_{{ $k }}" class="ht-in" value="{{ $s['tpl_' . $k] }}"></div>
                    <div class="ht-small" style="background:#f9fafb;border-radius:8px;padding:8px;margin-bottom:6px"><strong>FR</strong> {{ __('halls.wa_' . $k, [], 'fr') }}</div><div class="ht-small" style="background:#f9fafb;border-radius:8px;padding:8px"><strong>EN</strong> {{ __('halls.wa_' . $k, [], 'en') }}</div></div>
                @endforeach
            </div>
        </div>
        <div class="ht-card"><h2 class="pr-h"><span class="pr-step">6</span>{{ __('halls.set_web') }}</h2><p class="ht-muted">{{ __('halls.set_web_i') }}</p>
            @if (! $biz->slug)<div class="ht-note amber">{{ __('hsite.set_no_slug') }}</div>@endif
            <label class="hl-tl"><input type="checkbox" name="web" value="1" id="s_web" {{ $s['web'] ? 'checked' : '' }}> {{ __('halls.set_web_on') }}</label>
            @if ($biz->slug && $halls->contains(fn ($h) => $h->is_active && $h->on_site && $h->from()))<p style="margin:8px 0 0"><a class="ht-link" target="_blank" rel="noopener" href="{{ url('hall/book/' . $biz->slug) }}">{{ __($s['web'] ? 'halls.set_web_see' : 'halls.set_web_try') }}</a>@if ($s['web'])<br><span class="ht-muted ht-small" style="overflow-wrap:anywhere">{{ \App\Utils\HallWeb::url($biz) }}</span>@endif</p>@endif
        </div>
        <button class="ht-btn pri" type="submit" style="min-height:46px">{{ __('halls.b_save') }}</button>
    </form>
    @if ($halls->isNotEmpty())
    <div class="ht-card" id="hl_online" style="margin-top:16px"><h2>{{ __('halls.set_photos') }}</h2>
        @foreach ($halls as $h)
        <div style="border-top:1px solid #f2f4f7;padding:12px 0"><h3 style="margin-top:0">{{ $h->name }}</h3>
            <div style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:10px">@foreach ($photos[$h->id] ?? [] as $p)
                <form method="post" action="{{ url('halls/setup/photos/' . $p->id . '/remove') }}" style="width:150px">@csrf<img src="{{ $p->url(480) }}" alt="{{ $h->name }}" style="width:150px;height:100px;object-fit:cover;border-radius:9px;display:block;margin-bottom:5px"><button class="ht-btn sm" type="submit" style="width:100%">{{ __('halls.set_remove') }}</button></form>@endforeach</div>
            <form method="post" action="{{ url('halls/setup/photos') }}" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">@csrf<input type="hidden" name="hall_id" value="{{ $h->id }}"><input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="ht-in" style="max-width:330px" aria-label="{{ __('halls.set_photos') }}: {{ $h->name }}" required><button class="ht-btn" type="submit">{{ __('halls.set_photo_add') }}</button></form></div>
        @endforeach
    </div>
    @endif
</section>
@endsection
