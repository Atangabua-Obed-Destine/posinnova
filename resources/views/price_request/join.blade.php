@php
    $logo = $business->logo ? asset('uploads/business_logos/'.$business->logo) : null;
    $location = $pr->location_id ? \App\BusinessLocation::find($pr->location_id) : null;
    $errors_list = session('rfq_errors', []);
    $known = session('rfq_known');
    $open = $pr->takesAnswers();
    $lang = app()->getLocale();
    $other = $lang === 'fr' ? 'en' : 'fr';
    $q = \App\Utils\PriceRequests::class;
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>{{ __('rfq.p_title') }} · {{ $business->name }}</title>
<style>
* { box-sizing: border-box; }
body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: #f4f6f8; color: #101828; font-size: 15px; line-height: 1.45; }
.wrap { max-width: 560px; margin: 0 auto; padding: 14px 12px 40px; }
.top { display: flex; gap: 12px; align-items: center; margin-bottom: 12px; }
.top img { width: 52px; height: 52px; border-radius: 12px; object-fit: contain; background: #fff; border: 1px solid #eaecf0; }
.top .b { font-weight: 700; font-size: 17px; }
.top .s { color: #667085; font-size: 13px; }
.top .lg { margin-left: auto; color: #175cd3; text-decoration: none; font-weight: 600; padding: 10px; }
.card { background: #fff; border: 1px solid #eaecf0; border-radius: 14px; padding: 14px; margin-bottom: 12px; }
h1 { font-size: 19px; margin: 0 0 4px; }
h2 { font-size: 16px; margin: 0 0 8px; }
.muted { color: #667085; }
.small { font-size: 13px; }
.note { border-radius: 12px; padding: 12px; margin-bottom: 12px; }
.note.blue { background: #eff8ff; color: #1849a9; }
.note.red { background: #fef3f2; color: #912018; border: 1px solid #fecdca; }
.note.amber { background: #fffaeb; color: #93370d; }
ul.items { margin: 6px 0 0; padding-left: 18px; }
ul.items li { margin: 2px 0; }
label.l { display: block; font-size: 14px; font-weight: 600; color: #344054; margin: 12px 0 4px; }
.in { width: 100%; border: 1px solid #d0d5dd; border-radius: 10px; padding: 11px 12px; font-size: 16px; background: #fff; min-height: 48px; font-family: inherit; }
.in:focus { outline: none; border-color: #84adff; box-shadow: 0 0 0 3px #d1e0ff; }
.hint { font-size: 12px; color: #667085; margin-top: 3px; }
.btn { display: flex; width: 100%; align-items: center; justify-content: center; gap: 6px; border: 1px solid #1570ef; background: #1570ef; color: #fff; border-radius: 12px; padding: 13px 16px; font-weight: 700; font-size: 17px; cursor: pointer; min-height: 52px; margin-top: 16px; }
.trap { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
.foot { text-align: center; color: #98a2b3; font-size: 12px; margin-top: 20px; }
</style>
</head>
<body>
    @include('layouts.partials.page_wait')
<div class="wrap" id="rq_join">
    <div class="top">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div><div class="b">{{ $business->name }}</div>
            <div class="s">@if ($location){{ trim(implode(', ', array_filter([$location->city, $location->landmark]))) }}@if ($location->mobile) · {{ $location->mobile }}@endif @endif</div></div>
        <a class="lg" href="?lang={{ $other }}" id="rq_lang">{{ $other === 'fr' ? 'Français' : 'English' }}</a>
    </div>

    <div class="card">
        <h1>{{ __('rfq.p_title') }} {{ $pr->ref_no }}</h1>
        <div>{{ __('rfq.j_lead', ['business' => $business->name, 'n' => $lines->count()]) }}</div>
        @if ($pr->title)<div style="margin-top:4px;"><b>{{ $pr->title }}</b></div>@endif
        <div class="small muted" style="margin-top:6px;">{{ __('rfq.p_deadline', ['date' => $pr->deadline ? $pr->deadline->format('d/m/Y H:i') : '-']) }}</div>
        <ul class="items small" id="rq_join_items">
            @foreach ($lines->take(6) as $l)<li>{{ $l->name }} — {{ $q::qty($l->quantity) }}@if ($l->unit_name) {{ $l->unit_name }}@endif</li>@endforeach
            @if ($lines->count() > 6)<li class="muted">{{ __('rfq.j_more', ['n' => $lines->count() - 6]) }}</li>@endif
        </ul>
    </div>

    @if (! $open)
        <div class="note amber" id="rq_join_closed">{{ __('rfq.j_closed') }}</div>
    @else
        @if ($errors_list)
            <div class="note red" id="rq_join_errors">@foreach ($errors_list as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif
        <form method="POST" action="{{ url('q/o/'.$pr->open_token) }}" class="card" id="rq_join_form" autocomplete="on">
            @csrf
            <h2>{{ __('rfq.j_who') }}</h2>
            <div class="small muted">{{ __('rfq.j_who_sub', ['business' => $business->name]) }}</div>
            <label class="l" for="j_name">{{ __('rfq.j_name') }}</label>
            <input class="in" id="j_name" name="name" value="{{ old('name') }}" maxlength="185" required autocomplete="organization" placeholder="{{ __('rfq.j_name_ph') }}">
            <label class="l" for="j_phone">{{ __('rfq.j_phone') }}</label>
            <input class="in" id="j_phone" name="phone" value="{{ old('phone') }}" maxlength="38" required inputmode="tel" autocomplete="tel" placeholder="6XX XX XX XX">
            <div class="hint">{{ __('rfq.j_phone_hint') }}</div>
            <label class="l" for="j_email">{{ __('rfq.j_email') }}</label>
            <input class="in" id="j_email" name="email" value="{{ old('email') }}" maxlength="185" type="email" autocomplete="email">
            <div class="trap" aria-hidden="true"><label for="j_website">Website</label><input id="j_website" name="website" tabindex="-1" autocomplete="off"></div>
            <button class="btn" id="rq_join_go">{{ __('rfq.j_go') }} →</button>
        </form>
        <div class="small muted" style="text-align:center;">{{ __('rfq.j_private') }}</div>
    @endif
    <div class="foot">PosInnova</div>
</div>
</body>
</html>
