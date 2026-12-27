{{--
    A business's own staff sign-in page (/b/{slug}, or /login on a computer that remembers it: App\Utils\LoginBusiness),
    with an administrative, "staff workspace" feel: a dark panel in the deep colour of the business's kind
    (App\Utils\BusinessTypes: teal clinic, green pharmacy, blue supermarket, orange restaurant, navy and gold hotel,
    purple shop, slate other) with its logo, name, the time and date, what its workspace holds and "secure access";
    beside it a compact, plain sign-in form. Only this business's staff sign in here. Self-contained styles (no build
    step, no web font): on a computer the panel and the form side by side, on a phone the form under a dark header.
--}}
@php
    $b = $biz;
    $L = $b['look'];
    $name = $b['name'];
    $locale = app()->getLocale();
    $status = session('status');
    $status_msg = is_array($status) ? ($status['msg'] ?? null) : $status;
    $status_ok = is_array($status) ? ! empty($status['success']) : ! empty($status);
    $err = $errors->first('username') ?: ($errors->first('password') ?: $errors->first('g-recaptcha-response'));
    $mods = [];
    foreach ([1, 2, 3] as $i) {
        $mods[] = [$L['feats'][$i - 1], __('bizlogin.feat_'.$b['type'].'_'.$i)];
    }
    $logo = function ($size) use ($b) {
        $box = 'width:'.$size.'px;height:'.$size.'px;';
        if ($b['logo']) {
            return '<span class="bl-logo" style="'.$box.'"><img src="'.e($b['logo']).'" alt=""></span>';
        }

        return '<span class="bl-logo bl-ini" style="'.$box.'font-size:'.round($size * .36).'px;">'.e($b['initials']).'</span>';
    };
    $langs = '<nav class="bl-lang" aria-label="Language">';
    foreach (['en' => 'EN', 'fr' => 'FR'] as $code => $label) {
        $langs .= '<a href="'.e(url()->current().'?lang='.$code).'" class="'.($locale === $code ? 'on' : '').'" lang="'.$code.'">'.$label.'</a>';
    }
    $langs .= '</nav>';
    $sub = $b['tagline'] ?: $b['city'];
    $type_label = __('bizlogin.type_'.$b['type']);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1, viewport-fit=cover" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('bizlogin.title_for', ['business' => $name]) }}</title>
    @if ($b['logo'])<link rel="icon" href="{{ $b['logo'] }}">@endif
    {{-- installable as this business's own app (its name, colour and logo icon) --}}
    @include('layouts.partials.pwa_head', ['pwa_slug' => $b['slug'], 'pwa_color' => $L['deep'], 'pwa_title' => $name])
    <link rel="stylesheet" href="{{ asset('css/vendor.css?v=' . $vendor_v) }}">
    <style>
        :root { --ink:#101828; --soft:#5d6779; --line:#d9dee7; --bg:#f4f6f9; --brand:{{ $L['brand'] }}; --brand-d:{{ $L['dark'] }}; --brand-l:{{ $L['light'] }};
                --deep:{{ $L['deep'] }}; --accent:{{ $L['accent'] }}; --err:#b42318; --err-l:#fef3f2; --ok:#067647; --ok-l:#ecfdf3; }
        * { box-sizing:border-box; }
        html, body { margin:0; }
        body.bl { min-height:100vh; min-height:100dvh; background:var(--bg); color:var(--ink); font:15px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; -webkit-tap-highlight-color:transparent; -webkit-font-smoothing:antialiased; }
        .bl h1, .bl h2, .bl h3, .bl b, .bl label { font-family:inherit; }
        a { color:var(--brand); }
        .bl-wrap { min-height:calc(100vh - var(--posinnova-ticker-h, 0px)); min-height:calc(100dvh - var(--posinnova-ticker-h, 0px)); display:flex; }
        body.posinnova-ticker-hidden .bl-wrap { min-height:100vh; min-height:100dvh; }

        /* the workspace panel (computer) */
        .bl-side { flex:0 0 44%; max-width:620px; position:relative; overflow:hidden; color:#fff; display:flex; flex-direction:column; padding:40px 48px 32px;
                   background:var(--deep); }
        /* a browser from before 2023 does not know color-mix and would leave the panel white, with white words on it */
        @supports (color:color-mix(in srgb, red, blue)) { .bl-side { background:radial-gradient(900px 500px at 110% -10%, color-mix(in srgb, var(--brand) 55%, transparent), transparent 60%), linear-gradient(160deg, var(--deep) 0%, color-mix(in srgb, var(--deep) 72%, var(--brand)) 100%); } }
        .bl-side::before { content:''; position:absolute; inset:0; pointer-events:none; opacity:.5;
                   background-image:linear-gradient(rgba(255,255,255,.05) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.05) 1px, transparent 1px); background-size:44px 44px;
                   -webkit-mask-image:linear-gradient(180deg, #000 0%, transparent 85%); mask-image:linear-gradient(180deg, #000 0%, transparent 85%); }
        .bl-side > * { position:relative; z-index:1; }
        .bl-side > .bl-mark, .bl-head > .bl-mark { position:absolute; z-index:0; right:-40px; bottom:-30px; font-size:300px; line-height:1; color:#fff; opacity:.045; pointer-events:none; }
        .bl-brand { display:flex; align-items:center; gap:14px; min-width:0; }
        .bl-brand > span:last-child { min-width:0; }
        .bl-brand b { display:block; font-size:18px; line-height:1.25; font-weight:700; overflow-wrap:anywhere; }
        .bl-brand small { display:block; font-size:13.5px; opacity:.72; }
        .bl-side .bl-brand b { color:#fff; }
        .bl-logo { display:inline-flex; align-items:center; justify-content:center; flex:none; border-radius:12px; background:#fff; overflow:hidden; padding:5px; box-shadow:0 4px 14px rgba(0,0,0,.25); }
        .bl-logo img { max-width:100%; max-height:100%; object-fit:contain; }
        .bl-ini { background:linear-gradient(135deg,var(--brand),var(--brand-d)); color:#fff; font-weight:800; letter-spacing:.02em; padding:0; border:1px solid rgba(255,255,255,.25); }
        .bl-mid { flex:1; display:flex; flex-direction:column; justify-content:center; padding:36px 0 28px; }
        .bl-tag { display:inline-flex; align-items:center; gap:8px; align-self:flex-start; padding:5px 11px; border-radius:999px; border:1px solid color-mix(in srgb, var(--accent) 45%, transparent);
                  background:color-mix(in srgb, var(--accent) 12%, transparent); color:var(--accent); font-size:11.5px; font-weight:700; letter-spacing:.09em; text-transform:uppercase; }
        .bl-tag i { font-size:12px; }
        .bl-clock { margin:18px 0 2px; font-size:64px; line-height:1; font-weight:700; letter-spacing:-.02em; font-variant-numeric:tabular-nums; color:#fff; }
        .bl-date { font-size:16px; opacity:.78; }
        .bl-date::first-letter { text-transform:uppercase; }
        .bl-mods-h { margin:34px 0 10px; font-size:11.5px; font-weight:700; letter-spacing:.09em; text-transform:uppercase; color:rgba(255,255,255,.55); }
        .bl-mods { list-style:none; margin:0; padding:0; display:grid; gap:8px; max-width:440px; }
        .bl-mods li { display:flex; align-items:center; gap:12px; padding:11px 13px; border-radius:12px; background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.1); }
        .bl-mods i { width:34px; height:34px; flex:none; border-radius:9px; display:flex; align-items:center; justify-content:center; background:color-mix(in srgb, var(--accent) 16%, transparent); color:var(--accent); font-size:15px; }
        .bl-mods b { color:#fff; font-size:14.5px; font-weight:600; }
        .bl-facts { display:flex; flex-wrap:wrap; gap:8px 20px; padding-top:18px; border-top:1px solid rgba(255,255,255,.12); font-size:13px; color:rgba(255,255,255,.72); }
        .bl-facts span { display:inline-flex; align-items:center; gap:7px; }
        .bl-facts i { color:var(--accent); }

        /* the form */
        .bl-main { flex:1 1 auto; display:flex; flex-direction:column; padding:20px 28px 22px; min-width:0; }
        .bl-top { display:flex; align-items:center; justify-content:flex-end; gap:12px; min-height:40px; }
        .bl-lang { display:inline-flex; padding:3px; border-radius:9px; background:#e7ebf1; flex:none; }
        .bl-lang a { min-width:42px; min-height:34px; display:inline-flex; align-items:center; justify-content:center; padding:0 10px; border-radius:7px; font-size:13px; font-weight:700; color:var(--soft); text-decoration:none; }
        .bl-lang a.on { background:#fff; color:var(--ink); box-shadow:0 1px 3px rgba(16,24,40,.12); }
        .bl-center { flex:1; display:flex; align-items:center; justify-content:center; padding:16px 0; }
        .bl-box { width:100%; max-width:410px; }
        .bl-kicker { margin:0 0 6px; display:flex; align-items:center; gap:8px; color:var(--brand); font-size:12px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
        .bl-box h1 { margin:0 0 6px; font-size:26px; line-height:1.2; font-weight:700; letter-spacing:-.01em; color:var(--ink); }
        .bl-box .sub { margin:0 0 22px; color:var(--soft); font-size:14.5px; }
        .bl-card { background:#fff; border-radius:14px; padding:24px; border:1px solid #e3e7ee; box-shadow:0 1px 2px rgba(16,24,40,.05), 0 8px 24px rgba(16,24,40,.06); }
        .bl-msg { display:flex; gap:10px; align-items:flex-start; padding:11px 13px; margin:0 0 16px; border-radius:10px; font-weight:600; font-size:14px; }
        .bl-msg.err { background:var(--err-l); color:var(--err); border:1px solid #fecdca; }
        .bl-msg.ok { background:var(--ok-l); color:var(--ok); border:1px solid #abefc6; }
        .bl-msg i { margin-top:3px; }
        .bl-field { margin-bottom:16px; }
        .bl-field label { display:block; font-weight:600; font-size:13.5px; margin:0 0 6px; color:#344054; }
        .bl-in { position:relative; }
        .bl-in > i { position:absolute; left:14px; top:50%; transform:translateY(-50%); color:#98a2b3; pointer-events:none; font-size:14px; }
        .bl-in input { width:100%; min-height:48px; padding:10px 14px 10px 40px; border:1px solid #cfd5df; border-radius:10px; background:#fff; color:var(--ink); font:inherit; font-size:16px; transition:border-color .15s, box-shadow .15s; }
        .bl-in input::placeholder { color:#a0a9b8; }
        .bl-in input:focus { outline:none; border-color:var(--brand); box-shadow:0 0 0 3px color-mix(in srgb, var(--brand) 16%, transparent); }
        .bl-in input[aria-invalid=true] { border-color:#f04438; }
        .bl-in input.pwd { padding-right:92px; }
        .bl-eye { position:absolute; right:5px; top:50%; transform:translateY(-50%); min-height:38px; min-width:80px; border:0; border-radius:8px; background:transparent; color:var(--brand); font:inherit; font-size:13.5px; font-weight:700; cursor:pointer; }
        .bl-eye:hover { background:var(--brand-l); }
        .bl-row { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px 14px; margin:-2px 0 18px; font-size:14px; }
        .bl-check { display:inline-flex; align-items:center; gap:8px; min-height:40px; cursor:pointer; color:#344054; font-weight:500; }
        .bl-check input { width:18px; height:18px; accent-color:var(--brand); margin:0; }
        .bl-row a { font-weight:600; text-decoration:none; min-height:40px; display:inline-flex; align-items:center; }
        .bl-btn { width:100%; min-height:48px; border:0; border-radius:10px; background:var(--brand); color:#fff; font:inherit; font-size:15.5px; font-weight:700; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:10px; transition:background .15s, transform .1s; }
        .bl-btn:hover { background:var(--brand-d); }
        .bl-btn:active { transform:scale(.99); }
        .bl-btn[disabled] { opacity:.75; cursor:wait; }
        .bl-btn:focus-visible, .bl-eye:focus-visible, .bl-lang a:focus-visible, .bl-link:focus-visible, .bl-row a:focus-visible, .bl-check input:focus-visible, .bl-other a:focus-visible { outline:3px solid #f59e0b; outline-offset:2px; }
        .bl-help { margin:18px 0 0; padding-top:16px; border-top:1px solid #eef0f4; display:flex; flex-wrap:wrap; gap:8px; }
        .bl-link { display:inline-flex; align-items:center; gap:7px; min-height:40px; padding:0 12px; border-radius:9px; border:1px solid #d9dee7; background:#fff; color:#344054; font-weight:600; font-size:13.5px; text-decoration:none; white-space:nowrap; }
        .bl-link i { color:var(--brand); }
        .bl-link:hover { border-color:var(--brand); }
        .bl-staff { display:flex; align-items:center; gap:9px; margin:16px 2px 0; color:var(--soft); font-size:13px; }
        .bl-staff i { color:var(--brand); }
        .bl-other { margin:6px 2px 0; color:var(--soft); font-size:13px; }
        .bl-other a { font-weight:700; text-decoration:none; display:inline-flex; align-items:center; min-height:40px; }
        .bl-app { margin:14px 2px 0; }
        html.pi-install-ask .bl-app .bl-link { border-color:var(--brand); background:var(--brand); color:#fff; box-shadow:0 0 0 4px color-mix(in srgb, var(--brand) 22%, transparent); }
        html.pi-install-ask .bl-app .bl-link i { color:#fff; }
        .bl-app .bl-link { cursor:pointer; font:inherit; font-size:13.5px; font-weight:600; }
        .bl-foot { text-align:center; color:#98a2b3; font-size:12px; margin:0; }
        .bl-phone-only, .bl-phone-title { display:none; }
        .bl-phone-title { margin:0 0 16px; }
        .bl-phone-title h2 { margin:0 0 4px; font-size:21px; font-weight:700; color:var(--ink); }
        .bl-phone-title p { margin:0; color:var(--soft); font-size:14px; }

        /* a phone or a narrow window: the form under a dark header with the business and the time */
        @media (max-width: 900px) {
            .bl-wrap { flex-direction:column; }
            .bl-side { display:none; }
            .bl-phone-only { display:block; }
            .bl-main { padding:0 0 20px; }
            .bl-head { position:relative; overflow:hidden; color:#fff; padding:14px 18px 58px;
                       background:var(--deep); }
            @supports (color:color-mix(in srgb, red, blue)) { .bl-head { background:radial-gradient(500px 260px at 110% -20%, color-mix(in srgb, var(--brand) 55%, transparent), transparent 60%), linear-gradient(160deg, var(--deep) 0%, color-mix(in srgb, var(--deep) 72%, var(--brand)) 100%); } }
            .bl-head > * { position:relative; z-index:1; }
            .bl-head > .bl-mark { font-size:170px; right:-24px; bottom:-30px; }
            .bl-head .bl-top { justify-content:space-between; }
            .bl-head .bl-brand b { color:#fff; font-size:16px; }
            .bl-head .bl-lang { background:rgba(255,255,255,.12); }
            .bl-head .bl-lang a { color:rgba(255,255,255,.8); }
            .bl-head .bl-lang a.on { background:#fff; color:var(--ink); }
            .bl-head .bl-tag { margin-top:16px; }
            .bl-now { margin-top:8px; display:flex; align-items:baseline; gap:10px; flex-wrap:wrap; }
            .bl-now .bl-clock { margin:0; font-size:34px; }
            .bl-now .bl-date { font-size:14px; }
            .bl-top-desk { display:none; }
            .bl-center { padding:0 14px; margin-top:-38px; align-items:flex-start; position:relative; z-index:2; }
            .bl-card { padding:20px 16px; }
            .bl-box > .bl-kicker, .bl-box > h1, .bl-box > .sub { display:none; }
            .bl-phone-title { display:block; }
            .bl-foot { margin-top:16px; padding:0 16px; }
        }
    </style>
    @if (config('constants.enable_recaptcha'))<script src="https://www.google.com/recaptcha/api.js" async defer></script>@endif
</head>
<body class="bl bl-{{ $b['type'] }}">
    @include('layouts.partials.page_wait')
<div class="bl-wrap">

    {{-- the workspace panel: the business, the time, what its workspace holds (computer) --}}
    <aside class="bl-side">
        <i class="fas {{ $L['icon'] }} bl-mark" aria-hidden="true"></i>
        <div class="bl-brand">{!! $logo(52) !!}<span><b>{{ $name }}</b>@if ($sub)<small>{{ $sub }}</small>@endif</span></div>
        <div class="bl-mid">
            <span class="bl-tag"><i class="fas {{ $L['icon'] }}" aria-hidden="true"></i> {{ __('bizlogin.ws_label') }} · {{ $type_label }}</span>
            <div class="bl-clock" data-clock aria-hidden="true">--:--</div>
            <div class="bl-date" data-date></div>
            <div class="bl-mods-h">@lang('bizlogin.ws_modules')</div>
            <ul class="bl-mods">
                @foreach ($mods as [$icon, $t])
                    <li><i class="fas {{ $icon }}" aria-hidden="true"></i><b>{{ $t }}</b></li>
                @endforeach
            </ul>
        </div>
        <div class="bl-facts">
            @if ($b['city'])<span><i class="fas fa-map-marker-alt" aria-hidden="true"></i> {{ $b['city'] }}</span>@endif
            @if ($b['phone'])<span><i class="fas fa-phone" aria-hidden="true"></i> {{ $b['phone'] }}</span>@endif
            <span><i class="fas fa-shield-alt" aria-hidden="true"></i> @lang('bizlogin.ws_secure')</span>
        </div>
    </aside>

    <main class="bl-main">
        {{-- phone: the business and the time in a dark header --}}
        <div class="bl-head bl-phone-only">
            <i class="fas {{ $L['icon'] }} bl-mark" aria-hidden="true"></i>
            <div class="bl-top">
                <div class="bl-brand">{!! $logo(42) !!}<span><b>{{ $name }}</b>@if ($sub)<small>{{ $sub }}</small>@endif</span></div>
                {!! $langs !!}
            </div>
            <span class="bl-tag"><i class="fas {{ $L['icon'] }}" aria-hidden="true"></i> {{ __('bizlogin.ws_label') }}</span>
            <div class="bl-now"><span class="bl-clock" data-clock aria-hidden="true">--:--</span><span class="bl-date" data-date></span></div>
        </div>
        <div class="bl-top bl-top-desk">{!! $langs !!}</div>

        <div class="bl-center">
            <div class="bl-box">
                <p class="bl-kicker"><i class="fas fa-user-shield" aria-hidden="true"></i> {{ __('bizlogin.ws_kicker') }}</p>
                <h1>@lang('bizlogin.ws_title')</h1>
                <p class="sub">@lang('bizlogin.ws_sub')</p>

                <div class="bl-card">
                    <div class="bl-phone-title"><h2>@lang('bizlogin.ws_title')</h2><p>@lang('bizlogin.ws_sub')</p></div>
                    @if ($err)
                        <div class="bl-msg err" role="alert" id="bl_err"><i class="fas fa-exclamation-circle"></i><span>{{ $err }}</span></div>
                    @elseif ($status_msg)
                        <div class="bl-msg {{ $status_ok ? 'ok' : 'err' }}" role="status" id="bl_status"><i class="fas {{ $status_ok ? 'fa-check-circle' : 'fa-exclamation-circle' }}"></i><span>{{ $status_msg }}</span></div>
                    @endif
                    <form method="POST" action="{{ route('login') }}" id="login-form" novalidate>
                        @csrf
                        <input type="hidden" name="b" value="{{ $b['slug'] }}">
                        <div class="bl-field">
                            <label for="username">@lang('bizlogin.username')</label>
                            <div class="bl-in">
                                <i class="fas fa-user" aria-hidden="true"></i>
                                <input type="text" id="username" name="username" value="{{ old('username') }}" required autocomplete="username" autocapitalize="none" spellcheck="false"
                                       placeholder="{{ __('bizlogin.username_ph') }}" @if ($err) aria-invalid="true" @endif @unless (old('username')) autofocus @endunless>
                            </div>
                        </div>
                        <div class="bl-field">
                            <label for="password">@lang('bizlogin.password')</label>
                            <div class="bl-in">
                                <i class="fas fa-lock" aria-hidden="true"></i>
                                <input type="password" id="password" name="password" class="pwd" required autocomplete="current-password" placeholder="••••••••" @if (old('username')) autofocus @endif>
                                <button type="button" class="bl-eye" id="bl_eye" aria-pressed="false" aria-controls="password" data-show="{{ __('bizlogin.show') }}" data-hide="{{ __('bizlogin.hide') }}">{{ __('bizlogin.show') }}</button>
                            </div>
                        </div>
                        <div class="bl-row">
                            <label class="bl-check"><input type="checkbox" name="remember" {{ old('remember') || (old('username') === null && \App\Utils\PhoneShop::staySignedIn($biz['id'])) ? 'checked' : '' }}> @lang('bizlogin.remember')</label>
                            <a href="{{ route('password.request') }}" id="bl_forgot">@lang('bizlogin.forgot')</a>
                        </div>
                        @if (config('constants.enable_recaptcha'))
                            <div style="margin-bottom:16px;"><div class="g-recaptcha" data-sitekey="{{ config('constants.google_recaptcha_key') }}"></div></div>
                        @endif
                        <button type="submit" class="bl-btn" id="bl_submit" data-busy="{{ __('bizlogin.signing') }}"><span>@lang('bizlogin.sign_in')</span> <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                    </form>
                    @if ($b['tel'] || $b['portal_url'] || $b['book_url'])
                        <div class="bl-help">
                            @if ($b['portal_url'])<a class="bl-link" href="{{ $b['portal_url'] }}" id="bl_portal"><i class="fas fa-user-circle" aria-hidden="true"></i> @lang('bizlogin.patient_portal')</a>@endif
                            @if ($b['book_url'])<a class="bl-link" href="{{ $b['book_url'] }}" id="bl_book"><i class="fas fa-calendar-plus" aria-hidden="true"></i> @lang('bizlogin.book')</a>@endif
                            @if ($b['tel'])<a class="bl-link" href="{{ $b['tel'] }}" id="bl_call"><i class="fas fa-phone" aria-hidden="true"></i> {{ __('bizlogin.call', ['phone' => $b['phone']]) }}</a>@endif
                        </div>
                    @endif
                </div>
                <p class="bl-staff"><i class="fas fa-lock" aria-hidden="true"></i> <span>{{ __('bizlogin.staff_only', ['business' => $name]) }}</span></p>
                <p class="bl-app" data-pi-install style="display:none;"><button type="button" class="bl-link" data-pi-install-btn id="bl_install"><i class="fas fa-download" aria-hidden="true"></i> @lang('bizlogin.app_install')</button></p>
                <p class="bl-other">@lang('bizlogin.other_business') <a href="{{ url('/login') }}?b=-" id="bl_other">@lang('bizlogin.other_business_link')</a></p>
            </div>
        </div>

        <p class="bl-foot">© {{ date('Y') }} {{ $name }} · @lang('bizlogin.powered')</p>
    </main>
</div>
<script>
(function () {
    // the time and date, in the page's language, on this computer's clock
    var lang = document.documentElement.lang === 'fr' ? 'fr-FR' : 'en-GB';
    function tick() {
        var d = new Date(), t = d.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' }),
            day = d.toLocaleDateString(lang, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        [].forEach.call(document.querySelectorAll('[data-clock]'), function (e) { e.textContent = t; });
        [].forEach.call(document.querySelectorAll('[data-date]'), function (e) { e.textContent = day; });
    }
    tick(); setInterval(tick, 15000);
    // show / hide the password
    var eye = document.getElementById('bl_eye'), pwd = document.getElementById('password');
    eye.addEventListener('click', function () {
        var show = pwd.type === 'password';
        pwd.type = show ? 'text' : 'password';
        eye.textContent = eye.getAttribute(show ? 'data-hide' : 'data-show');
        eye.setAttribute('aria-pressed', show ? 'true' : 'false');
        pwd.focus();
    });
    // an empty field gets the focus; one press: the button says it is working
    var f = document.getElementById('login-form'), btn = document.getElementById('bl_submit'), user = document.getElementById('username');
    f.addEventListener('submit', function (e) {
        if (!user.value.trim()) { e.preventDefault(); user.focus(); return; }
        if (!pwd.value) { e.preventDefault(); pwd.focus(); return; }
        btn.disabled = true; btn.querySelector('span').textContent = btn.getAttribute('data-busy');
    });
})();
</script>
@include('layouts.partials.pwa_install')
{{-- I-NNOVA support bar (fixed at the bottom), as on every other page --}}
@include('layouts.partials.support_ticker')
</body>
</html>
