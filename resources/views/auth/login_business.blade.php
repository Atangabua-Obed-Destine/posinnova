{{--
    A business's own staff sign-in page (/b/{slug}, or /login on a computer that remembers it: App\Utils\LoginBusiness).
    Its logo (or initials), name, town and phone, in the colours of its kind of business (App\Utils\BusinessTypes):
    teal for a clinic, green for a pharmacy, blue for a supermarket, warm orange for a restaurant, navy and gold for
    a hotel, purple for a shop. Only this business's staff sign in here. Self-contained styles (no build step, no web
    font): on a computer two halves side by side, on a phone the form first under a coloured header.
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
    $feats = [];
    foreach ([1, 2, 3] as $i) {
        $feats[] = [$L['feats'][$i - 1], __('bizlogin.feat_'.$b['type'].'_'.$i)];
    }
    $brand = function ($size) use ($b) {
        $box = 'width:'.$size.'px;height:'.$size.'px;';
        if ($b['logo']) {
            return '<span class="bl-logo" style="'.$box.'"><img src="'.e($b['logo']).'" alt=""></span>';
        }

        return '<span class="bl-logo bl-ini" style="'.$box.'font-size:'.round($size * .38).'px;">'.e($b['initials']).'</span>';
    };
    $art = function () use ($L) {
        $h = '<div class="bl-art" aria-hidden="true"><span class="bl-ring"></span><span class="bl-ring bl-ring2"></span>'
            .'<span class="bl-medal"><i class="fas '.$L['icon'].'"></i></span>';
        foreach ($L['bubbles'] as $i => $ic) {
            $h .= '<span class="bl-bub bl-bub'.($i + 1).'"><i class="fas '.$ic.'"></i></span>';
        }

        return $h.'</div>';
    };
    $lang_url = fn ($code) => url()->current().'?lang='.$code;
    $langs = '<nav class="bl-lang" aria-label="Language">';
    foreach (['en' => 'EN', 'fr' => 'FR'] as $code => $label) {
        $langs .= '<a href="'.e($lang_url($code)).'" class="'.($locale === $code ? 'on' : '').'" lang="'.$code.'">'.$label.'</a>';
    }
    $langs .= '</nav>';
    $sub = $b['tagline'] ?: $b['city'];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta content="width=device-width, initial-scale=1, viewport-fit=cover" name="viewport">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('bizlogin.title_for', ['business' => $name]) }}</title>
    <meta name="theme-color" content="{{ $L['brand'] }}">
    @if ($b['logo'])<link rel="icon" href="{{ $b['logo'] }}"><link rel="apple-touch-icon" href="{{ $b['logo'] }}">@endif
    <link rel="stylesheet" href="{{ asset('css/vendor.css?v=' . $vendor_v) }}">
    <style>
        :root { --ink:#0f172a; --soft:#5b6576; --line:#dfe3ea; --brand:{{ $L['brand'] }}; --brand-d:{{ $L['dark'] }}; --brand-l:{{ $L['light'] }};
                --s1:{{ $L['side'][0] }}; --s2:{{ $L['side'][1] }}; --s3:{{ $L['side'][2] }}; --err:#b42318; --err-l:#fef3f2; --ok:#067647; --ok-l:#ecfdf3; }
        * { box-sizing:border-box; }
        html, body { margin:0; }
        body.bl { min-height:100vh; min-height:100dvh; background:#f7f8fa; color:var(--ink); font:16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; -webkit-tap-highlight-color:transparent; -webkit-font-smoothing:antialiased; }
        .bl h1, .bl h2, .bl b, .bl label { font-family:inherit; color:var(--ink); }
        a { color:var(--brand); }
        .bl-wrap { min-height:100vh; min-height:100dvh; display:flex; }

        /* the picture half (computer) */
        .bl-side { flex:1 1 50%; display:flex; align-items:center; justify-content:center; padding:48px 56px; background:linear-gradient(160deg,var(--s1) 0%,var(--s2) 55%,var(--s3) 100%); position:relative; overflow:hidden; }
        .bl-side::before, .bl-side::after { content:''; position:absolute; border-radius:50%; background:rgba(255,255,255,.45); }
        .bl-side::before { width:420px; height:420px; top:-160px; right:-140px; }
        .bl-side::after { width:260px; height:260px; bottom:-110px; left:-90px; }
        .bl-side-in { position:relative; z-index:1; width:100%; max-width:460px; }
        .bl-brand { display:flex; align-items:center; gap:14px; min-width:0; }
        .bl-brand > span:last-child { min-width:0; }
        .bl-brand b { display:block; font-size:19px; line-height:1.25; overflow-wrap:anywhere; }
        .bl-brand small { display:block; color:var(--soft); font-size:14px; }
        .bl-logo { display:inline-flex; align-items:center; justify-content:center; flex:none; border-radius:18px; background:#fff; box-shadow:0 6px 18px rgba(15,23,42,.12); overflow:hidden; padding:6px; }
        .bl-logo img { max-width:100%; max-height:100%; object-fit:contain; }
        .bl-ini { background:linear-gradient(135deg,var(--brand),var(--brand-d)); color:#fff; font-weight:800; letter-spacing:.02em; padding:0; }

        .bl-art { position:relative; width:260px; height:220px; margin:30px auto 22px; }
        .bl-ring { position:absolute; left:50%; top:50%; width:200px; height:200px; margin:-100px 0 0 -100px; border-radius:50%; background:rgba(255,255,255,.55); }
        .bl-ring2 { width:150px; height:150px; margin:-75px 0 0 -75px; background:rgba(255,255,255,.7); }
        .bl-medal { position:absolute; left:50%; top:50%; width:104px; height:104px; margin:-52px 0 0 -52px; border-radius:30px; background:linear-gradient(135deg,var(--brand),var(--brand-d)); color:#fff; display:flex; align-items:center; justify-content:center; font-size:46px; box-shadow:0 16px 34px rgba(15,23,42,.22); animation:blFloat 4.5s ease-in-out infinite; }
        .bl-bub { position:absolute; width:48px; height:48px; border-radius:16px; background:#fff; color:var(--brand); display:flex; align-items:center; justify-content:center; font-size:20px; box-shadow:0 8px 20px rgba(15,23,42,.12); animation:blFloat 5s ease-in-out infinite; }
        .bl-bub1 { left:6px; top:26px; animation-delay:-1.2s; }
        .bl-bub2 { right:4px; top:46px; animation-delay:-2.4s; }
        .bl-bub3 { left:44px; bottom:4px; animation-delay:-3.4s; }
        @keyframes blFloat { 0%, 100% { transform:translateY(0); } 50% { transform:translateY(-7px); } }

        .bl-side h2 { margin:0 0 18px; font-size:30px; line-height:1.18; font-weight:800; letter-spacing:-.01em; }
        .bl-feats { list-style:none; margin:0; padding:0; display:grid; gap:12px; }
        .bl-feats li { display:flex; align-items:center; gap:14px; padding:12px 14px; border-radius:16px; background:rgba(255,255,255,.72); }
        .bl-feats i { width:40px; height:40px; flex:none; border-radius:12px; display:flex; align-items:center; justify-content:center; background:#fff; color:var(--brand); font-size:17px; box-shadow:0 2px 8px rgba(15,23,42,.1); }
        .bl-feats b { font-size:15.5px; }

        /* the form half */
        .bl-main { flex:1 1 50%; display:flex; flex-direction:column; padding:22px 28px 26px; min-width:0; }
        .bl-top { display:flex; align-items:center; justify-content:flex-end; gap:12px; min-height:44px; }
        .bl-lang { display:inline-flex; padding:3px; border-radius:999px; background:#eceff4; flex:none; }
        .bl-lang a { min-width:44px; min-height:36px; display:inline-flex; align-items:center; justify-content:center; padding:0 12px; border-radius:999px; font-size:13.5px; font-weight:700; color:var(--soft); text-decoration:none; }
        .bl-lang a.on { background:#fff; color:var(--brand); box-shadow:0 1px 4px rgba(15,23,42,.12); }
        .bl-center { flex:1; display:flex; align-items:center; justify-content:center; padding:18px 0; }
        .bl-box { width:100%; max-width:430px; animation:blIn .45s ease both; }
        @keyframes blIn { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:none; } }
        .bl-greet { margin:0; color:var(--brand); font-weight:700; font-size:15px; display:flex; align-items:center; gap:8px; }
        .bl-box h1 { margin:4px 0 6px; font-size:32px; line-height:1.15; font-weight:800; letter-spacing:-.01em; }
        .bl-box .sub { margin:0 0 22px; color:var(--soft); }
        .bl-card { background:#fff; border-radius:22px; padding:26px; box-shadow:0 18px 48px rgba(15,23,42,.08), 0 1px 0 rgba(15,23,42,.04); border:1px solid #e6e9ef; }
        .bl-msg { display:flex; gap:10px; align-items:flex-start; padding:12px 14px; margin:0 0 18px; border-radius:14px; font-weight:600; font-size:14.5px; }
        .bl-msg.err { background:var(--err-l); color:var(--err); border:1px solid #fecdca; }
        .bl-msg.ok { background:var(--ok-l); color:var(--ok); border:1px solid #abefc6; }
        .bl-msg i { margin-top:3px; }
        .bl-field { margin-bottom:18px; }
        .bl-field label { display:block; font-weight:700; font-size:15px; margin:0 0 7px; }
        .bl-in { position:relative; }
        .bl-in > i { position:absolute; left:16px; top:50%; transform:translateY(-50%); color:#94a0b2; pointer-events:none; }
        .bl-in input { width:100%; min-height:54px; padding:12px 16px 12px 46px; border:1.5px solid var(--line); border-radius:14px; background:#fbfcfd; color:var(--ink); font:inherit; font-size:17px; transition:border-color .15s, box-shadow .15s, background .15s; }
        .bl-in input::placeholder { color:#a3adbd; }
        .bl-in input:focus { outline:none; border-color:var(--brand); background:#fff; box-shadow:0 0 0 4px color-mix(in srgb, var(--brand) 18%, transparent); }
        .bl-in input[aria-invalid=true] { border-color:#f04438; }
        .bl-in input.pwd { padding-right:96px; }
        .bl-eye { position:absolute; right:6px; top:50%; transform:translateY(-50%); min-height:42px; min-width:84px; border:0; border-radius:10px; background:transparent; color:var(--brand); font:inherit; font-size:14px; font-weight:700; cursor:pointer; }
        .bl-eye:hover { background:var(--brand-l); }
        .bl-row { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px 14px; margin:-4px 0 20px; font-size:14.5px; }
        .bl-check { display:inline-flex; align-items:center; gap:8px; min-height:40px; cursor:pointer; color:var(--ink); font-weight:600; }
        .bl-check input { width:20px; height:20px; accent-color:var(--brand); margin:0; }
        .bl-row a { font-weight:700; text-decoration:none; min-height:40px; display:inline-flex; align-items:center; }
        .bl-btn { width:100%; min-height:56px; border:0; border-radius:16px; background:linear-gradient(135deg,var(--brand),var(--brand-d)); color:#fff; font:inherit; font-size:17px; font-weight:800; cursor:pointer; display:flex; align-items:center; justify-content:center; gap:10px; box-shadow:0 10px 24px color-mix(in srgb, var(--brand) 30%, transparent); transition:transform .12s ease, filter .15s; }
        .bl-btn:hover { filter:brightness(1.07); }
        .bl-btn:active { transform:scale(.985); }
        .bl-btn[disabled] { opacity:.75; cursor:wait; }
        .bl-btn:focus-visible, .bl-eye:focus-visible, .bl-lang a:focus-visible, .bl-link:focus-visible, .bl-row a:focus-visible, .bl-check input:focus-visible { outline:3px solid #f59e0b; outline-offset:2px; }
        .bl-help { margin:18px 0 0; padding-top:16px; border-top:1px dashed var(--line); display:flex; flex-wrap:wrap; align-items:center; gap:10px; }
        .bl-link { display:inline-flex; align-items:center; gap:8px; min-height:42px; padding:0 14px; border-radius:12px; background:var(--brand-l); color:var(--brand); font-weight:700; font-size:14.5px; text-decoration:none; white-space:nowrap; }
        .bl-staff { display:flex; align-items:center; gap:10px; margin:16px 4px 0; color:var(--soft); font-size:13.5px; }
        .bl-staff i { color:var(--brand); }
        .bl-other { margin:12px 4px 0; color:var(--soft); font-size:13.5px; }
        .bl-other a { font-weight:700; text-decoration:none; display:inline-flex; align-items:center; min-height:40px; }
        .bl-foot { text-align:center; color:#98a2b3; font-size:12.5px; margin:0; }
        .bl-phone-only { display:none; }
        @media (prefers-reduced-motion: reduce) { .bl-medal, .bl-bub, .bl-box { animation:none; } }

        /* a phone or a narrow window: the form first, under a coloured header with the business */
        @media (max-width: 900px) {
            .bl-wrap { flex-direction:column; }
            .bl-side { display:none; }
            .bl-phone-only { display:block; }
            .bl-main { padding:0 0 22px; }
            .bl-head { background:linear-gradient(160deg,var(--s1) 0%,var(--s2) 70%,var(--s3) 100%); padding:14px 18px 54px; border-radius:0 0 30px 30px; }
            .bl-head .bl-top { justify-content:space-between; }
            .bl-head .bl-brand b { font-size:16.5px; }
            .bl-head .bl-art { transform:scale(.62); margin:-26px auto -40px; }
            .bl-top-desk { display:none; }
            .bl-center { padding:0 16px; margin-top:-40px; align-items:flex-start; }
            .bl-card { padding:22px 18px; }
            .bl-box h1 { font-size:27px; }
            .bl-box .bl-greet, .bl-box h1, .bl-box .sub { text-align:center; justify-content:center; }
            .bl-box .sub { margin-bottom:18px; }
            .bl-foot { margin-top:18px; padding:0 16px; }
        }
    </style>
    @if (config('constants.enable_recaptcha'))<script src="https://www.google.com/recaptcha/api.js" async defer></script>@endif
</head>
<body class="bl bl-{{ $b['type'] }}">
<div class="bl-wrap">

    {{-- the picture half: the business, its kind of work (computer) --}}
    <aside class="bl-side">
        <div class="bl-side-in">
            <div class="bl-brand">{!! $brand(58) !!}<span><b>{{ $name }}</b>@if ($sub)<small>{{ $sub }}</small>@endif</span></div>
            {!! $art() !!}
            <h2>{{ __('bizlogin.side_title', ['business' => $name]) }}</h2>
            <ul class="bl-feats">
                @foreach ($feats as [$icon, $t])
                    <li><i class="fas {{ $icon }}" aria-hidden="true"></i><b>{{ $t }}</b></li>
                @endforeach
            </ul>
        </div>
    </aside>

    <main class="bl-main">
        {{-- phone: the business in a coloured header --}}
        <div class="bl-head bl-phone-only">
            <div class="bl-top">
                <div class="bl-brand">{!! $brand(44) !!}<span><b>{{ $name }}</b>@if ($sub)<small>{{ $sub }}</small>@endif</span></div>
                {!! $langs !!}
            </div>
            {!! $art() !!}
        </div>
        <div class="bl-top bl-top-desk">{!! $langs !!}</div>

        <div class="bl-center">
            <div class="bl-box">
                <p class="bl-greet" id="bl_greet" data-morning="{{ __('bizlogin.morning') }}" data-afternoon="{{ __('bizlogin.afternoon') }}" data-evening="{{ __('bizlogin.evening') }}"><i class="fas fa-sun" aria-hidden="true"></i> <span>{{ __('bizlogin.morning') }}</span></p>
                <h1>@lang('bizlogin.welcome')</h1>
                <p class="sub">{{ __('bizlogin.sub', ['business' => $name]) }}</p>

                <div class="bl-card">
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
                            <label class="bl-check"><input type="checkbox" name="remember" {{ old('remember') ? 'checked' : '' }}> @lang('bizlogin.remember')</label>
                            <a href="{{ route('password.request') }}" id="bl_forgot">@lang('bizlogin.forgot')</a>
                        </div>
                        @if (config('constants.enable_recaptcha'))
                            <div style="margin-bottom:18px;"><div class="g-recaptcha" data-sitekey="{{ config('constants.google_recaptcha_key') }}"></div></div>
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
                <p class="bl-staff"><i class="fas fa-shield-alt" aria-hidden="true"></i> <span>{{ __('bizlogin.staff_only', ['business' => $name]) }}</span></p>
                <p class="bl-other">@lang('bizlogin.other_business') <a href="{{ url('/login') }}?b=-" id="bl_other">@lang('bizlogin.other_business_link')</a></p>
            </div>
        </div>

        <p class="bl-foot">© {{ date('Y') }} {{ $name }} · @lang('bizlogin.powered')</p>
    </main>
</div>
<script>
(function () {
    // the greeting follows this computer's clock
    var g = document.getElementById('bl_greet');
    if (g) {
        var h = new Date().getHours(), k = h < 12 ? 'morning' : (h < 18 ? 'afternoon' : 'evening');
        g.querySelector('span').textContent = g.getAttribute('data-' + k);
        g.querySelector('i').className = 'fas ' + (k === 'evening' ? 'fa-moon' : (k === 'afternoon' ? 'fa-cloud-sun' : 'fa-sun'));
    }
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
</body>
</html>
