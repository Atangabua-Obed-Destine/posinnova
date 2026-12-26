{{--
    Patient portal sign-in, "calm and caring": the patient's own clinic (logo or initials, name, town, phone)
    when the page knows it (its own link /c/{slug}/portal, remembered on the phone: App\Utils\PortalClinic),
    otherwise a neutral "Patient portal". Soft teal, a warm greeting by the time of day, large fields for
    every age, the PIN can be shown, help to call reception. Self-contained styles (no build step, no web
    font): on a computer two halves side by side, on a phone the form first.
--}}
@php
    $c = $clinic ?? null;
    $name = $c['name'] ?? __('clinic.pl_portal');
    $err = session('login_error') ?: ($errors->any() ? $errors->first() : null);
    $locale = app()->getLocale();
    $features = [
        ['fa-notes-medical', __('clinic.pl_f1'), __('clinic.pl_f1_sub')],
        ['fa-receipt', __('clinic.pl_f2'), __('clinic.pl_f2_sub')],
        ['fa-calendar-check', __('clinic.pl_f3'), __('clinic.pl_f3_sub')],
    ];
    $brand = function ($size) use ($c, $name) {
        $box = 'width:'.$size.'px;height:'.$size.'px;';
        if ($c && $c['logo']) {
            return '<span class="pl-logo" style="'.$box.'"><img src="'.e($c['logo']).'" alt=""></span>';
        }
        if ($c) {
            return '<span class="pl-logo pl-ini" style="'.$box.'font-size:'.round($size * .38).'px;">'.e($c['initials']).'</span>';
        }

        return '<span class="pl-logo pl-ini" style="'.$box.'font-size:'.round($size * .42).'px;"><i class="fas fa-heart"></i></span>';
    };
    // drawn twice (computer, phone): each copy its own gradient id, or the hidden copy's would be used
    $art = fn ($id) => '<svg class="pl-art" viewBox="0 0 320 260" role="img" aria-hidden="true">'
        .'<defs><linearGradient id="'.$id.'" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2dd4bf"/><stop offset="1" stop-color="#0f766e"/></linearGradient></defs>'
        .'<circle cx="160" cy="132" r="118" fill="#ccfbf1"/><circle cx="160" cy="132" r="86" fill="#99f6e4" opacity=".5"/>'
        .'<g class="pl-beat"><path d="M160 210C96 166 70 130 84 98c14-31 54-34 76-4 22-30 62-27 76 4 14 32-12 68-76 112z" fill="url(#'.$id.')"/>'
        .'<polyline class="pl-ecg" points="94,136 128,136 140,114 154,162 168,120 178,136 226,136" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/></g>'
        .'<circle cx="252" cy="64" r="21" fill="#fff"/><path d="M252 54v20M242 64h20" stroke="#f97316" stroke-width="5" stroke-linecap="round"/>'
        .'<circle cx="66" cy="74" r="8" fill="#fde68a"/><circle cx="266" cy="196" r="6" fill="#fde68a"/>'
        .'<path d="M58 186v14M51 193h14" stroke="#5eead4" stroke-width="4" stroke-linecap="round"/></svg>';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1, viewport-fit=cover" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $c ? __('clinic.pl_title_for', ['clinic' => $name]) : __('clinic.pl_portal') }}</title>
    <link rel="manifest" href="{{ route('portal.manifest') }}">
    <meta name="theme-color" content="#0f766e">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="apple-touch-icon" href="{{ $c['logo'] ?? asset('img/pwa-icon-192.png') }}">
    @if ($c && $c['logo'])<link rel="icon" href="{{ $c['logo'] }}">@endif
    <link rel="stylesheet" href="{{ asset('css/vendor.css?v=' . $vendor_v) }}">
    <style>
        :root { --ink:#0f2f2c; --soft:#52706c; --line:#d5e6e3; --brand:#0f766e; --brand-d:#115e59; --brand-l:#f0fdfa; --bg:#f5fbfa; --warm:#f97316; --err:#b42318; --err-l:#fef3f2; }
        * { box-sizing:border-box; }
        html, body { margin:0; }
        body.pl { min-height:100vh; min-height:100dvh; background:var(--bg); color:var(--ink); font:16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; -webkit-tap-highlight-color:transparent; -webkit-font-smoothing:antialiased; }
        a { color:var(--brand); }
        .pl-wrap { min-height:100vh; min-height:100dvh; display:flex; }

        /* the caring half (computer) */
        .pl-side { flex:1 1 50%; display:flex; align-items:center; justify-content:center; padding:48px 56px; background:linear-gradient(160deg,#f0fdfa 0%,#ccfbf1 55%,#a7f3d0 100%); position:relative; overflow:hidden; }
        .pl-side::before, .pl-side::after { content:''; position:absolute; border-radius:50%; background:rgba(255,255,255,.45); }
        .pl-side::before { width:420px; height:420px; top:-160px; right:-140px; }
        .pl-side::after { width:260px; height:260px; bottom:-110px; left:-90px; }
        .pl-side-in { position:relative; z-index:1; width:100%; max-width:460px; }
        .pl-brand { display:flex; align-items:center; gap:14px; }
        .pl-brand b { display:block; font-size:19px; line-height:1.25; color:var(--ink); }
        .pl-brand small { display:block; color:var(--soft); font-size:14px; }
        .pl-logo { display:inline-flex; align-items:center; justify-content:center; flex:none; border-radius:18px; background:#fff; box-shadow:0 6px 18px rgba(15,118,110,.15); overflow:hidden; padding:6px; }
        .pl-logo img { max-width:100%; max-height:100%; object-fit:contain; }
        .pl-ini { background:linear-gradient(135deg,#14b8a6,#0f766e); color:#fff; font-weight:800; letter-spacing:.02em; padding:0; }
        .pl-art { display:block; width:100%; max-width:340px; margin:34px auto 18px; }
        .pl h1, .pl h2, .pl b { font-family:inherit; color:var(--ink); }
        .pl-side h2 { margin:0 0 8px; font-size:34px; line-height:1.15; font-weight:800; letter-spacing:-.01em; color:var(--ink); }
        .pl-side p.lead { margin:0 0 24px; color:var(--soft); font-size:17px; }
        .pl-feats { list-style:none; margin:0; padding:0; display:grid; gap:12px; }
        .pl-feats li { display:flex; align-items:center; gap:14px; padding:12px 14px; border-radius:16px; background:rgba(255,255,255,.72); box-shadow:0 1px 0 rgba(15,118,110,.06); }
        .pl-feats i { width:40px; height:40px; flex:none; border-radius:12px; display:flex; align-items:center; justify-content:center; background:#fff; color:var(--brand); font-size:17px; box-shadow:0 2px 8px rgba(15,118,110,.12); }
        .pl-feats b { display:block; font-size:15.5px; }
        .pl-feats small { display:block; color:var(--soft); font-size:13.5px; }

        /* the form half */
        .pl-main { flex:1 1 50%; display:flex; flex-direction:column; padding:22px 28px 26px; }
        .pl-top { display:flex; align-items:center; justify-content:flex-end; gap:12px; min-height:44px; }
        .pl-top .pl-brand { margin-right:auto; display:none; }
        .pl-lang { display:inline-flex; padding:3px; border-radius:999px; background:#e6f2f0; }
        .pl-lang a { min-width:44px; min-height:36px; display:inline-flex; align-items:center; justify-content:center; padding:0 12px; border-radius:999px; font-size:13.5px; font-weight:700; color:var(--soft); text-decoration:none; }
        .pl-lang a.on { background:#fff; color:var(--brand); box-shadow:0 1px 4px rgba(15,47,44,.12); }
        .pl-center { flex:1; display:flex; align-items:center; justify-content:center; padding:18px 0; }
        .pl-box { width:100%; max-width:430px; animation:plIn .45s ease both; }
        @keyframes plIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:none; } }
        .pl-greet { margin:0; color:var(--brand); font-weight:700; font-size:15px; display:flex; align-items:center; gap:8px; }
        .pl-box h1 { margin:4px 0 6px; font-size:32px; line-height:1.15; font-weight:800; letter-spacing:-.01em; }
        .pl-box .sub { margin:0 0 22px; color:var(--soft); }
        .pl-card { background:#fff; border-radius:22px; padding:26px; box-shadow:0 18px 48px rgba(15,47,44,.08), 0 1px 0 rgba(15,47,44,.04); border:1px solid #e3efed; }
        .pl-err { display:flex; gap:10px; align-items:flex-start; padding:12px 14px; margin:0 0 18px; border-radius:14px; background:var(--err-l); color:var(--err); border:1px solid #fecdca; font-weight:600; font-size:14.5px; }
        .pl-field { margin-bottom:18px; }
        .pl-field label { display:block; font-weight:700; font-size:15px; margin:0 0 7px; }
        .pl-in { position:relative; }
        .pl-in > i { position:absolute; left:16px; top:50%; transform:translateY(-50%); color:#7fa19c; pointer-events:none; }
        .pl-in input { width:100%; min-height:54px; padding:12px 16px 12px 46px; border:1.5px solid var(--line); border-radius:14px; background:#fbfefd; color:var(--ink); font:inherit; font-size:17px; transition:border-color .15s, box-shadow .15s, background .15s; }
        .pl-in input::placeholder { color:#9db8b4; }
        .pl-in input:focus { outline:none; border-color:var(--brand); background:#fff; box-shadow:0 0 0 4px rgba(15,118,110,.15); }
        .pl-in input.pin { letter-spacing:.35em; padding-right:92px; font-variant-numeric:tabular-nums; }
        .pl-eye { position:absolute; right:6px; top:50%; transform:translateY(-50%); min-height:42px; min-width:78px; border:0; border-radius:10px; background:transparent; color:var(--brand); font:inherit; font-size:14px; font-weight:700; cursor:pointer; }
        .pl-eye:hover { background:var(--brand-l); }
        .pl-hint { margin:6px 2px 0; color:var(--soft); font-size:13.5px; }
        .pl-btn { width:100%; min-height:56px; border:0; border-radius:16px; background:linear-gradient(135deg,#14b8a6,#0f766e); color:#fff; font:inherit; font-size:17px; font-weight:800; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:10px; box-shadow:0 10px 24px rgba(15,118,110,.28); transition:transform .12s ease, box-shadow .15s ease, filter .15s; }
        .pl-btn:hover { filter:brightness(1.05); box-shadow:0 12px 28px rgba(15,118,110,.34); }
        .pl-btn:active { transform:scale(.985); }
        .pl-btn[disabled] { opacity:.75; cursor:wait; }
        .pl-btn:focus-visible, .pl-eye:focus-visible, .pl-lang a:focus-visible, .pl-call:focus-visible, .pl-new a:focus-visible { outline:3px solid #f59e0b; outline-offset:2px; }
        .pl-help { margin:18px 0 0; padding-top:16px; border-top:1px dashed var(--line); display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; color:var(--soft); font-size:14px; }
        .pl-call { display:inline-flex; align-items:center; gap:8px; min-height:42px; padding:0 14px; border-radius:12px; background:var(--brand-l); color:var(--brand); font-weight:700; text-decoration:none; white-space:nowrap; }
        .pl-safe { display:flex; align-items:center; gap:10px; margin:16px 4px 0; color:var(--soft); font-size:13.5px; }
        .pl-safe i { color:var(--brand); }
        .pl-new { margin:18px 0 0; text-align:center; color:var(--soft); font-size:15px; }
        .pl-new a { font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:6px; min-height:40px; }
        .pl-closed { padding:16px; border-radius:16px; background:#fffaeb; border:1px solid #fedf89; color:#93370d; font-weight:600; }
        .pl-foot { text-align:center; color:#8aa7a2; font-size:12.5px; }
        .pl-phone-only { display:none; }

        /* the heart beats, gently */
        .pl-beat { transform-origin:160px 140px; animation:plBeat 2.6s ease-in-out infinite; }
        @keyframes plBeat { 0%, 100% { transform:scale(1); } 12% { transform:scale(1.04); } 24% { transform:scale(1); } 36% { transform:scale(1.03); } 48% { transform:scale(1); } }
        .pl-ecg { stroke-dasharray:260; stroke-dashoffset:260; animation:plEcg 2.6s ease-in-out infinite; }
        @keyframes plEcg { 0% { stroke-dashoffset:260; } 45%, 100% { stroke-dashoffset:0; } }
        @media (prefers-reduced-motion: reduce) { .pl-beat, .pl-ecg, .pl-box { animation:none; } .pl-ecg { stroke-dashoffset:0; } }

        /* a phone or a narrow window: the form first, under a soft header with the clinic */
        @media (max-width: 900px) {
            .pl-wrap { flex-direction:column; }
            .pl-side { display:none; }
            .pl-phone-only { display:block; }
            .pl-main { padding:0 0 22px; }
            .pl-head { background:linear-gradient(160deg,#f0fdfa 0%,#ccfbf1 70%,#a7f3d0 100%); padding:14px 18px 54px; border-radius:0 0 30px 30px; position:relative; overflow:hidden; }
            .pl-head .pl-top { justify-content:space-between; }
            .pl-head .pl-top .pl-brand { display:flex; }
            .pl-head .pl-brand b { font-size:16.5px; }
            .pl-head .pl-art { max-width:170px; margin:8px auto -6px; }
            .pl-top-desk { display:none; }
            .pl-center { padding:0 16px; margin-top:-40px; align-items:flex-start; }
            .pl-card { padding:22px 18px; border-radius:22px; }
            .pl-box h1 { font-size:27px; }
            .pl-box .pl-greet, .pl-box h1, .pl-box .sub { text-align:center; justify-content:center; }
            .pl-box .sub { margin-bottom:18px; }
            .pl-feats.pl-phone-only { display:grid; margin:22px 16px 0; }
            .pl-feats li { background:#fff; border:1px solid #e3efed; }
            .pl-foot { margin-top:18px; }
        }
        @media (max-width: 360px) { .pl-help { justify-content:center; text-align:center; } }
    </style>
</head>
<body class="pl">
    @include('layouts.partials.page_wait')
<div class="pl-wrap">

    {{-- the caring half: the clinic, a beating heart, what the portal gives (computer) --}}
    <aside class="pl-side" aria-hidden="false">
        <div class="pl-side-in">
            <div class="pl-brand">{!! $brand(58) !!}<span><b>{{ $name }}</b>@if ($c && ($c['city'] || $c['tagline']))<small>{{ $c['tagline'] ?: $c['city'] }}</small>@endif</span></div>
            {!! $art('plh_d') !!}
            <h2>@lang('clinic.pl_tagline')</h2>
            <p class="lead">{{ $c ? __('clinic.pl_side_sub', ['clinic' => $name]) : __('clinic.pl_side_sub_any') }}</p>
            <ul class="pl-feats">
                @foreach ($features as [$icon, $t, $sub])
                    <li><i class="fas {{ $icon }}" aria-hidden="true"></i><span><b>{{ $t }}</b><small>{{ $sub }}</small></span></li>
                @endforeach
            </ul>
        </div>
    </aside>

    <main class="pl-main">
        {{-- phone: the clinic in a soft header --}}
        <div class="pl-head pl-phone-only">
            <div class="pl-top">
                <div class="pl-brand">{!! $brand(44) !!}<span><b>{{ $name }}</b>@if ($c && $c['city'])<small>{{ $c['city'] }}</small>@endif</span></div>
                <nav class="pl-lang" aria-label="Language">@foreach (['en' => 'EN', 'fr' => 'FR'] as $code => $label)<a href="{{ route('portal.lang', $code) }}" class="{{ $locale === $code ? 'on' : '' }}" lang="{{ $code }}">{{ $label }}</a>@endforeach</nav>
            </div>
            {!! $art('plh_m') !!}
        </div>
        <div class="pl-top pl-top-desk">
            <nav class="pl-lang" aria-label="Language">@foreach (['en' => 'EN', 'fr' => 'FR'] as $code => $label)<a href="{{ route('portal.lang', $code) }}" class="{{ $locale === $code ? 'on' : '' }}" lang="{{ $code }}">{{ $label }}</a>@endforeach</nav>
        </div>

        <div class="pl-center">
            <div class="pl-box">
                <p class="pl-greet" id="pl_greet" data-morning="{{ __('clinic.pl_morning') }}" data-afternoon="{{ __('clinic.pl_afternoon') }}" data-evening="{{ __('clinic.pl_evening') }}"><i class="fas fa-sun" aria-hidden="true"></i> <span>{{ __('clinic.pl_morning') }}</span></p>
                <h1>@lang('clinic.pl_welcome')</h1>
                <p class="sub">@lang('clinic.pl_sub')</p>

                <div class="pl-card">
                    @if ($c && ! $c['portal_on'])
                        <div class="pl-closed" role="status"><i class="fas fa-info-circle"></i> @lang('clinic.pl_closed')</div>
                    @else
                        @if ($err)
                            <div class="pl-err" role="alert" id="pl_err"><i class="fas fa-exclamation-circle" style="margin-top:3px;"></i><span>{{ $err }}</span></div>
                        @endif
                        <form method="POST" action="{{ route('portal.login.submit') }}" id="pl_form" novalidate>
                            @csrf
                            @if ($c)<input type="hidden" name="c" value="{{ $c['slug'] }}">@endif
                            <div class="pl-field">
                                <label for="pl_file">@lang('clinic.pl_file')</label>
                                <div class="pl-in">
                                    <i class="fas fa-id-card" aria-hidden="true"></i>
                                    <input type="text" id="pl_file" name="file_number" value="{{ old('file_number') }}" required autocomplete="username" autocapitalize="characters" spellcheck="false"
                                           placeholder="{{ __('clinic.pl_file_ph', ['example' => ($c['prefix'] ?? 'PMI').'-0042']) }}" aria-describedby="pl_file_hint" @unless (old('file_number')) autofocus @endunless>
                                </div>
                                <p class="pl-hint" id="pl_file_hint">@lang('clinic.pl_file_help')</p>
                            </div>
                            <div class="pl-field">
                                <label for="portal_pin">@lang('clinic.your_pin')</label>
                                <div class="pl-in">
                                    <i class="fas fa-lock" aria-hidden="true"></i>
                                    <input type="password" id="portal_pin" name="pin" class="pin" required inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="current-password" placeholder="••••" aria-describedby="pl_pin_hint" @if (old('file_number')) autofocus @endif>
                                    <button type="button" class="pl-eye" id="pl_eye" aria-pressed="false" aria-controls="portal_pin" data-show="{{ __('clinic.pl_show') }}" data-hide="{{ __('clinic.pl_hide') }}">{{ __('clinic.pl_show') }}</button>
                                </div>
                                <p class="pl-hint" id="pl_pin_hint">@lang('clinic.pl_pin_help')</p>
                            </div>
                            <button type="submit" class="pl-btn" id="pl_submit" data-busy="{{ __('clinic.pl_signing') }}"><span>@lang('clinic.pl_sign_in')</span> <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                        </form>
                    @endif
                    <div class="pl-help">
                        <span>@lang('clinic.pl_forgot')</span>
                        @if ($c && $c['tel'])<a class="pl-call" href="{{ $c['tel'] }}" id="pl_call"><i class="fas fa-phone" aria-hidden="true"></i> {{ __('clinic.pl_call', ['phone' => $c['phone']]) }}</a>@endif
                    </div>
                </div>
                <p class="pl-safe"><i class="fas fa-shield-alt" aria-hidden="true"></i> <span>@lang('clinic.pl_private')</span></p>
                @if ($c && $c['book_url'])
                    <p class="pl-new">@lang('clinic.pl_new') <a href="{{ $c['book_url'] }}" id="pl_book">@lang('clinic.pl_book') <i class="fas fa-arrow-right" aria-hidden="true"></i></a></p>
                @endif
            </div>
        </div>

        <ul class="pl-feats pl-phone-only">
            @foreach ($features as [$icon, $t, $sub])
                <li><i class="fas {{ $icon }}" aria-hidden="true"></i><span><b>{{ $t }}</b><small>{{ $sub }}</small></span></li>
            @endforeach
        </ul>
        <p class="pl-foot">© {{ date('Y') }} {{ $name }}</p>
    </main>
</div>
<script>
(function () {
    // the greeting follows the patient's own clock
    var g = document.getElementById('pl_greet');
    if (g) {
        var h = new Date().getHours(), k = h < 12 ? 'morning' : (h < 18 ? 'afternoon' : 'evening');
        g.querySelector('span').textContent = g.getAttribute('data-' + k);
        g.querySelector('i').className = 'fas ' + (k === 'evening' ? 'fa-moon' : (k === 'afternoon' ? 'fa-cloud-sun' : 'fa-sun'));
    }
    // show / hide the PIN
    var eye = document.getElementById('pl_eye'), pin = document.getElementById('portal_pin');
    if (eye && pin) {
        eye.addEventListener('click', function () {
            var show = pin.type === 'password';
            pin.type = show ? 'text' : 'password';
            eye.textContent = eye.getAttribute(show ? 'data-hide' : 'data-show');
            eye.setAttribute('aria-pressed', show ? 'true' : 'false');
            pin.focus();
        });
        pin.addEventListener('input', function () { var v = pin.value.replace(/\D+/g, '').slice(0, 6); if (v !== pin.value) { pin.value = v; } });
    }
    // one press: the button says it is working
    var f = document.getElementById('pl_form'), b = document.getElementById('pl_submit');
    if (f && b) {
        f.addEventListener('submit', function (e) {
            var file = document.getElementById('pl_file');
            if (!file.value.trim()) { e.preventDefault(); file.focus(); return; }
            if (!pin.value.trim()) { e.preventDefault(); pin.focus(); return; }
            b.disabled = true; b.querySelector('span').textContent = b.getAttribute('data-busy');
        });
    }
})();
</script>
</body>
</html>
