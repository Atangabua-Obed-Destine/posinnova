@php
    $R = \App\Utils\HospitalReferrals::class; $other = app()->getLocale() === 'fr' ? 'en' : 'fr'; $u = url('ref/' . $r->token); $loc = \App\BusinessLocation::where('business_id', $r->business_id)->orderBy('id')->first(); $when = $R::whenWords($r); $open = ! in_array($st, ['cancelled', 'answered'], true); $had = $R::came($r);
    $ini = collect(preg_split('/\s+/', trim(optional($r->patient)->name)))->filter()->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)) . '.')->implode(' '); $flash = session('status');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer">
    <title>{{ __('refer.p_title') }} · {{ $r->from->name }}</title>
    <style>
        * { box-sizing: border-box; } body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f1f5f9; color: #0f172a; font-size: 16px; line-height: 1.5; } .wrap { max-width: 720px; margin: 0 auto; padding: 0 14px 50px; } header { background: #0e7490; color: #fff; padding: 16px 0; margin-bottom: 14px; } header .wrap { padding-bottom: 0; display: flex; gap: 12px; align-items: flex-start; } header p { margin: 2px 0 0; } h1 { margin: 0; font-size: 21px; line-height: 1.25; } .lang { margin-left: auto; color: #fff; border: 1px solid #fff; border-radius: 10px; padding: 8px 12px; min-height: 44px; font-weight: 700; text-decoration: none; }
        .th-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 15px; padding: 16px; margin-bottom: 12px; } h2, h3 { font-size: 18px; margin: 0 0 8px; } p { margin: 0 0 8px; } .mc-mute { color: #475569; font-size: 14.5px; } .th-tag { display: inline-block; border-radius: 8px; padding: 2px 9px; font-size: 14px; font-weight: 700; background: #f1f5f9; border: 1px solid #cbd5e1; } .th-tag.emergency, .th-tag.r { background: #b42318; border-color: #b42318; color: #fff; } .th-tag.urgent { background: #fffaeb; color: #7a2e0e; border-color: #fedf89; } .th-tag.ok { background: #ecfdf3; color: #05603a; border-color: #abefc6; } .th-tag.run { background: #0e7490; color: #fff; border-color: #0e7490; }
        label { font-weight: 600; display: block; margin-bottom: 4px; } .form-control { width: 100%; font: inherit; min-height: 48px; border: 1.5px solid #94a3b8; border-radius: 11px; padding: 9px 12px; background: #fff; color: inherit; } textarea.form-control { min-height: 130px; } .form-control:focus { outline: 3px solid #67e8f9; } .form-group { margin-bottom: 12px; } .err { color: #b42318; font-weight: 600; } .th-msg { background: #fef3f2; border: 1px solid #fecdca; color: #912018; border-radius: 10px; padding: 10px 12px; margin-bottom: 10px; }
        .btn { font: inherit; font-weight: 700; min-height: 48px; border-radius: 11px; padding: 10px 18px; border: 1.5px solid #0e7490; background: #0e7490; color: #fff; cursor: pointer; } .btn.no { background: #fff; color: #912018; border-color: #b42318; } .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; } .ok { background: #ecfdf3; border: 1px solid #abefc6; color: #05603a; border-radius: 11px; padding: 11px 14px; margin-bottom: 12px; font-weight: 600; } .th-warn { background: #fffaeb; border: 1px solid #fedf89; border-radius: 10px; padding: 9px 12px; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; } th, td { display: block; text-align: left; } th { color: #475569; font-size: 14.5px; padding-top: 9px; } td { white-space: pre-line; overflow-wrap: anywhere; } details summary { cursor: pointer; font-weight: 700; min-height: 44px; display: flex; align-items: center; color: #0e7490; }
    </style>
</head>
<body>
<header><div class="wrap"><div><h1>{{ __('refer.p_title') }}</h1><p>{{ __('refer.from_x', ['place' => $r->from->name]) }}{{ $loc && $loc->mobile ? ' · ' . $loc->mobile : '' }}</p></div><a class="lang" href="?lang={{ $other }}" aria-label="{{ $other === 'fr' ? 'Français' : 'English' }}">{{ strtoupper($other) }}</a></div></header>
<main class="wrap">
    @if ($flash)<div class="ok" role="status">{{ $flash['msg'] }}</div>@endif
    <div class="th-card"><p>@include('referrals.tag', ['here' => true])</p><h2>{{ $R::serviceName($r) ?: $r->to_name }}</h2><p>{{ $opened ? $r->patient->name : __('refer.p_initials', ['x' => $ini]) }}{{ $R::who($r) ? ' · ' . $R::who($r) : '' }}</p>
        @if ($when && $open)<p style="font-size:19px;font-weight:700">{{ $when }}</p>@endif @if ($opened && $r->patient_phone)<p><a href="tel:{{ \App\Utils\SpecialistGuides::dial($r->patient_phone) }}">{{ $r->patient_phone }}</a></p>@endif
        @if (in_array($st, ['cancelled', 'declined'], true))<p>{{ $R::why($r) }}</p>@endif <p class="mc-mute">{{ __('refer.sent_on', ['date' => $r->created_at->format('d/m/Y H:i')]) }}</p></div>
    @if ($st !== 'cancelled')
        @if ($opened)
            <div class="th-card" id="rf_letter"><h3>@lang('hdocs.t_referral')</h3>@include('referrals.letter', ['doc' => $r->document])</div>
            @if ($open && ! $had)<form class="th-card th-form" data-url="{{ $u }}/came"><div class="th-msg" role="alert" style="display:none"></div><h3>@lang('refer.p_came')</h3><button type="submit" class="btn th-save">@lang('refer.p_came_do')</button></form>@endif
            @if ($open)<form class="th-card th-form" id="p_answer" data-url="{{ $u }}/answer"><div class="th-msg" role="alert" style="display:none"></div><h3>{{ __('refer.p_answer', ['place' => $r->from->name]) }}</h3><p class="mc-mute">@lang('refer.p_answer_h')</p>
                <div class="form-group" data-f="answer"><label for="pa">@lang('refer.f_answer') *</label><textarea name="answer" id="pa" class="form-control" maxlength="4000"></textarea><div class="err" role="alert"></div></div><div class="form-group" data-f="name"><label for="pn">@lang('refer.f_name') *</label><input name="name" id="pn" class="form-control" maxlength="150"><div class="err" role="alert"></div></div><button type="submit" class="btn th-save">@lang('refer.p_send')</button></form>
            @elseif ($r->answer)<div class="th-card"><h3>@lang('refer.f_answer')</h3><p style="white-space:pre-line">{{ $r->answer }}</p><p class="mc-mute">{{ $r->answer_by }}</p></div>@endif
        @else
            <form class="th-card th-form" id="p_open" data-url="{{ $u }}/open"><div class="th-msg" role="alert" style="display:none"></div><h3>@lang('refer.p_open')</h3><p class="mc-mute">@lang('refer.p_open_h')</p><div class="form-group" data-f="code"><label for="pc">@lang('refer.f_code')</label><input name="code" id="pc" class="form-control" maxlength="10" autocapitalize="characters" autocomplete="off" style="max-width:220px;letter-spacing:.15em"><div class="err" role="alert"></div></div><button type="submit" class="btn th-save">@lang('refer.p_open_do')</button></form>
        @endif
        @if ($open && ! $had)
            <form class="th-card th-form" id="p_time" data-url="{{ $u }}/time"><div class="th-msg" role="alert" style="display:none"></div><h3>{{ __($when ? 'refer.p_time_other' : 'refer.p_time') }}</h3><div class="two"><div class="form-group" data-f="date"><label for="pd">@lang('refer.f_date') *</label><input type="date" name="date" id="pd" class="form-control" min="{{ today()->toDateString() }}"><div class="err" role="alert"></div></div><div class="form-group" data-f="time"><label for="pt">@lang('refer.f_time') *</label><input type="time" name="time" id="pt" class="form-control"><div class="err" role="alert"></div></div></div>
                <div class="form-group"><label for="po">@lang('refer.f_note')</label><input name="note" id="po" class="form-control" maxlength="300" placeholder="@lang('refer.f_note_x')"></div><button type="submit" class="btn th-save">@lang('refer.p_send')</button></form>
            <details class="th-card"><summary>@lang('refer.say_no')</summary><form class="th-form" data-url="{{ $u }}/decline"><div class="th-msg" role="alert" style="display:none"></div><div class="form-group" data-f="reason"><label for="pr">@lang('refer.f_why') *</label><input name="reason" id="pr" class="form-control" maxlength="300"><div class="err" role="alert"></div></div><button type="submit" class="btn no th-save">@lang('refer.say_no')</button></form></details>
        @endif
    @endif
    <p class="mc-mute" style="text-align:center">@lang('refer.p_private')</p>
</main>
<script>
(function () {
    var CSRF = @json(csrf_token()), WRONG = @json(__('messages.something_went_wrong'));
    [].forEach.call(document.querySelectorAll('.th-form'), function (f) {
        f.addEventListener('submit', function (e) {
            e.preventDefault(); var b = f.querySelector('.th-save'), m = f.querySelector('.th-msg'); if (b.disabled) { return; } b.disabled = true; m.style.display = 'none'; [].forEach.call(f.querySelectorAll('.err'), function (x) { x.textContent = ''; });
            var d = new FormData(f); d.append('_token', CSRF);
            fetch(f.dataset.url, { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (a) {
                if (a.success) { location.reload(); return; } b.disabled = false; var n = 0; Object.keys(a.errors || {}).forEach(function (k) { var q = f.querySelector('[data-f="' + k + '"] .err'); if (q) { q.textContent = a.errors[k]; n++; } }); if (!n) { m.textContent = a.msg || a.message || WRONG; m.style.display = ''; }
            }).catch(function () { b.disabled = false; m.textContent = WRONG; m.style.display = ''; });
        });
    });
})();
</script>
</body>
</html>
