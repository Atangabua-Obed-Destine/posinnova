@php
    use App\Utils\PriceRequests as PR;
    $logo = $business->logo ? asset('uploads/business_logos/'.$business->logo) : null;
    $cur = optional($business->currency)->symbol ?: 'FCFA';
    $open = $pr->takesAnswers();
    $errors_list = session('rfq_errors', []);
    $done = session('rfq_done');
    $byLine = $answers->whereNotNull('price_request_line_id')->keyBy('price_request_line_id');
    $extras = $answers->whereNull('price_request_line_id')->values();
    $oldLines = old('lines', []);
    $oldExtras = old('extras');
    $extraRows = is_array($oldExtras) ? array_values($oldExtras) : $extras->map(fn ($a) => ['name' => $a->offered_name, 'unit' => $a->offered_unit, 'quantity' => PR::qty($a->quantity), 'price' => PR::qty($a->unit_price), 'brand' => $a->brand, 'expiry' => $a->expiry ? $a->expiry->format('m/Y') : '', 'note' => $a->note])->all();
    $v = function ($line, $k) use ($oldLines, $byLine) {
        if (isset($oldLines[$line->id])) {
            return $oldLines[$line->id][$k] ?? '';
        }
        $a = $byLine[$line->id] ?? null;
        if (! $a) {
            return '';
        }
        return match ($k) {
            'available' => $a->available ? 'yes' : 'no',
            'price' => $a->unit_price !== null ? PR::qty($a->unit_price) : '',
            'quantity' => $a->quantity !== null ? PR::qty($a->quantity) : '',
            'brand' => $a->brand, 'note' => $a->note,
            'expiry' => $a->expiry ? $a->expiry->format('m/Y') : '',
            'sub_on' => $a->is_substitute ? '1' : '', 'sub_name' => $a->offered_name,
            default => '',
        };
    };
    $hdr = fn ($k, $def = '') => old($k, $def);
    $lang = app()->getLocale();
    $other = $lang === 'fr' ? 'en' : 'fr';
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
.wrap { max-width: 760px; margin: 0 auto; padding: 14px 12px 120px; }
.top { display: flex; gap: 12px; align-items: center; margin-bottom: 12px; }
.top img { width: 52px; height: 52px; border-radius: 12px; object-fit: contain; background: #fff; border: 1px solid #eaecf0; }
.top .b { font-weight: 700; font-size: 17px; }
.top .s { color: #667085; font-size: 13px; }
.top .lg { margin-left: auto; color: #175cd3; text-decoration: none; font-weight: 600; padding: 10px; }
.card { background: #fff; border: 1px solid #eaecf0; border-radius: 14px; padding: 14px; margin-bottom: 12px; }
h1 { font-size: 19px; margin: 0 0 4px; }
.muted { color: #667085; }
.small { font-size: 13px; }
.note { border-radius: 12px; padding: 12px; margin-bottom: 12px; }
.note.blue { background: #eff8ff; color: #1849a9; }
.note.green { background: #ecfdf3; color: #05603a; border: 1px solid #abefc6; }
.note.red { background: #fef3f2; color: #912018; border: 1px solid #fecdca; }
.note.amber { background: #fffaeb; color: #93370d; }
.item { border: 1px solid #eaecf0; border-radius: 14px; padding: 12px; margin-bottom: 10px; background: #fff; }
.item.no { background: #fafafa; }
.item .nm { font-weight: 700; font-size: 16px; }
.item .ask { color: #475467; font-size: 14px; }
.yn { display: flex; gap: 8px; margin: 10px 0 6px; }
.yn label { flex: 1; text-align: center; border: 1.5px solid #d0d5dd; border-radius: 10px; padding: 11px 6px; font-weight: 600; cursor: pointer; user-select: none; }
.yn input { position: absolute; opacity: 0; pointer-events: none; }
.yn input:checked + span { color: inherit; }
.yn label.on-yes { border-color: #079455; background: #ecfdf3; color: #067647; }
.yn label.on-no { border-color: #d92d20; background: #fef3f2; color: #b42318; }
.fields { display: none; }
.item.yes .fields { display: block; }
.row { display: flex; gap: 8px; flex-wrap: wrap; }
.row > div { flex: 1; min-width: 140px; }
label.l { display: block; font-size: 13px; font-weight: 600; color: #344054; margin: 8px 0 3px; }
.in { width: 100%; border: 1px solid #d0d5dd; border-radius: 10px; padding: 11px 12px; font-size: 16px; background: #fff; min-height: 46px; font-family: inherit; }
.in:focus { outline: none; border-color: #84adff; box-shadow: 0 0 0 3px #d1e0ff; }
.tot { font-size: 13px; color: #067647; margin-top: 6px; font-weight: 600; min-height: 18px; }
.chk { display: flex; gap: 8px; align-items: flex-start; margin-top: 10px; cursor: pointer; font-size: 14px; }
.chk input { width: 22px; height: 22px; flex: none; }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid #d0d5dd; background: #fff; color: #344054; border-radius: 12px; padding: 12px 16px; font-weight: 700; font-size: 16px; cursor: pointer; min-height: 48px; text-decoration: none; }
.btn.pri { background: #1570ef; border-color: #1570ef; color: #fff; }
.btn.bad { color: #b42318; border-color: #fda29b; font-size: 14px; }
.bar { position: fixed; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,.97); border-top: 1px solid #eaecf0; padding: 10px 12px; z-index: 10; }
.bar .in2 { max-width: 760px; margin: 0 auto; display: flex; gap: 10px; align-items: center; }
.bar .sum { flex: 1; font-size: 13px; color: #475467; }
.bar .sum b { display: block; font-size: 17px; color: #101828; }
.x { border: 0; background: none; color: #98a2b3; font-size: 22px; width: 44px; height: 44px; cursor: pointer; }
.ro .in, .ro .yn label { pointer-events: none; }
.foot { text-align: center; color: #98a2b3; font-size: 12px; margin-top: 20px; }
</style>
</head>
<body>
    @include('layouts.partials.page_wait')
<div class="wrap" id="rq_public">
    <div class="top">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div><div class="b">{{ $business->name }}</div>
            <div class="s">@if ($location){{ trim(implode(', ', array_filter([$location->city, $location->landmark]))) }}@if ($location->mobile) · {{ $location->mobile }}@endif @endif</div></div>
        <a class="lg" href="?lang={{ $other }}" id="rq_lang">{{ $other === 'fr' ? 'Français' : 'English' }}</a>
    </div>

    <div class="card">
        <h1>{{ __('rfq.p_title') }} {{ $pr->ref_no }}</h1>
        <div>{{ __('rfq.p_hello', ['name' => $s->name, 'business' => $business->name]) }}</div>
        @if ($pr->title)<div style="margin-top:4px;"><b>{{ $pr->title }}</b></div>@endif
        <div class="small muted" style="margin-top:6px;">{{ __('rfq.p_deadline', ['date' => $pr->deadline ? $pr->deadline->format('d/m/Y H:i') : '-']) }}</div>
        @if ($pr->notes)<div class="note blue small" style="margin:10px 0 0;white-space:pre-wrap;">{{ $pr->notes }}</div>@endif
    </div>

    @if ($done)
        <div class="note green" id="done"><b>{{ $done === 'declined' ? __('rfq.p_done_declined') : __('rfq.p_done') }}</b><br>{{ $open ? __('rfq.p_done_edit', ['date' => $pr->deadline->format('d/m/Y H:i')]) : '' }}</div>
    @elseif ($s->answered_at && $open)
        <div class="note green small" id="rq_already">{{ __('rfq.p_already', ['at' => $s->answered_at->format('d/m/Y H:i')]) }}</div>
    @endif
    @if ($s->source === 'link' && $open)
        {{-- joined through the open link: this page is theirs; the link brings them back to change their prices --}}
        @php $selfWa = \App\Utils\ClinicWhatsApp::waNumber($pr->business_id, $s->phone); @endphp
        <div class="note blue small" id="rq_keep_link">
            @if (request()->boolean('welcome'))<b>{{ __('rfq.j_welcome', ['name' => $s->name]) }}</b><br>@endif
            {{ __('rfq.j_keep') }}
            <div style="margin-top:6px;word-break:break-all;"><b id="rq_my_link">{{ $s->link() }}</b></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
                <button type="button" class="btn" style="font-size:14px;min-height:44px;padding:8px 12px;" id="rq_copy_mine"
                    onclick="navigator.clipboard && navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($s->link()) }}).then(function(){document.getElementById('rq_copy_mine').textContent={{ \Illuminate\Support\Js::from(__('rfq.j_copied')) }};})">{{ __('rfq.j_copy') }}</button>
                @if ($selfWa)<a class="btn" style="font-size:14px;min-height:44px;padding:8px 12px;" id="rq_wa_mine" target="_blank" rel="noopener"
                    href="https://wa.me/{{ $selfWa }}?text={{ rawurlencode(__('rfq.j_self_msg', ['business' => $business->name, 'ref' => $pr->ref_no, 'link' => $s->link()])) }}">{{ __('rfq.j_to_my_wa') }}</a>@endif
            </div>
        </div>
    @endif
    @if (! $open)
        <div class="note amber" id="rq_closed">{{ $pr->status === 'cancelled' ? __('rfq.p_cancelled') : __('rfq.p_closed') }}</div>
    @endif
    @if ($errors_list)
        <div class="note red" id="rq_errors"><b>{{ __('rfq.p_fix') }}</b><ul style="margin:6px 0 0;padding-left:18px;">@foreach ($errors_list as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    @if ($open || $s->answered_at)
    <form method="POST" action="{{ url('q/'.$s->token) }}" enctype="multipart/form-data" id="rq_answer" class="{{ $open ? '' : 'ro' }}" autocomplete="off">
        @csrf
        <div class="small muted" style="margin:0 2px 8px;">{{ __('rfq.p_how', ['cur' => $cur]) }}</div>
        @foreach ($lines as $i => $line)
            @php $av = $v($line, 'available'); @endphp
            <div class="item {{ $av === 'yes' ? 'yes' : ($av === 'no' ? 'no' : '') }}" data-line="{{ $line->id }}" data-qty="{{ (float) $line->quantity }}">
                <div class="nm">{{ $i + 1 }}. {{ $line->name }}</div>
                <div class="ask">{{ __('rfq.p_wanted', ['qty' => PR::qty($line->quantity), 'unit' => $line->unit_name ?: __('rfq.p_units')]) }}</div>
                @if ($line->description)<div class="small muted">{{ $line->description }}</div>@endif
                <div class="yn">
                    <label class="{{ $av === 'yes' ? 'on-yes' : '' }}"><input type="radio" name="lines[{{ $line->id }}][available]" value="yes" @checked($av === 'yes') @disabled(! $open)><span>✔ {{ __('rfq.p_have') }}</span></label>
                    <label class="{{ $av === 'no' ? 'on-no' : '' }}"><input type="radio" name="lines[{{ $line->id }}][available]" value="no" @checked($av === 'no') @disabled(! $open)><span>✘ {{ __('rfq.p_dont') }}</span></label>
                </div>
                <div class="fields">
                    <div class="row">
                        <div><label class="l" for="p{{ $line->id }}">{{ __('rfq.p_price', ['unit' => $line->unit_name ?: __('rfq.p_unit'), 'cur' => $cur]) }}</label>
                            <input class="in rq-price" id="p{{ $line->id }}" name="lines[{{ $line->id }}][price]" value="{{ $v($line, 'price') }}" inputmode="decimal" @disabled(! $open)></div>
                        <div><label class="l" for="q{{ $line->id }}">{{ __('rfq.p_qty') }}</label>
                            <input class="in rq-qty" id="q{{ $line->id }}" name="lines[{{ $line->id }}][quantity]" value="{{ $v($line, 'quantity') }}" placeholder="{{ PR::qty($line->quantity) }}" inputmode="decimal" @disabled(! $open)></div>
                    </div>
                    <div class="tot"></div>
                    <div class="row">
                        <div><label class="l" for="b{{ $line->id }}">{{ __('rfq.p_brand') }}</label>
                            <input class="in" id="b{{ $line->id }}" name="lines[{{ $line->id }}][brand]" value="{{ $v($line, 'brand') }}" maxlength="118" @disabled(! $open)></div>
                        <div><label class="l" for="e{{ $line->id }}">{{ __('rfq.p_expiry') }}</label>
                            <input class="in" id="e{{ $line->id }}" name="lines[{{ $line->id }}][expiry]" value="{{ $v($line, 'expiry') }}" placeholder="{{ __('rfq.p_expiry_ph') }}" maxlength="10" @disabled(! $open)></div>
                    </div>
                    @if ($pr->allow_offers)
                        <label class="chk"><input type="checkbox" name="lines[{{ $line->id }}][sub_on]" value="1" class="rq-sub" @checked($v($line, 'sub_on')) @disabled(! $open)><span>{{ __('rfq.p_sub') }}</span></label>
                        <div class="rq-subname" style="{{ $v($line, 'sub_on') ? '' : 'display:none;' }}"><label class="l" for="sn{{ $line->id }}">{{ __('rfq.p_sub_name') }}</label>
                            <input class="in" id="sn{{ $line->id }}" name="lines[{{ $line->id }}][sub_name]" value="{{ $v($line, 'sub_name') }}" maxlength="185" @disabled(! $open)></div>
                    @endif
                    <label class="l" for="n{{ $line->id }}">{{ __('rfq.p_note') }}</label>
                    <input class="in" id="n{{ $line->id }}" name="lines[{{ $line->id }}][note]" value="{{ $v($line, 'note') }}" maxlength="495" @disabled(! $open)>
                </div>
            </div>
        @endforeach

        @if ($pr->allow_offers)
            <div class="card" id="rq_extras_card">
                <b>{{ __('rfq.p_extras') }}</b>
                <div class="small muted">{{ __('rfq.p_extras_hint') }}</div>
                <div id="rq_extras"></div>
                @if ($open)<button type="button" class="btn" id="rq_add_extra" style="margin-top:8px;">+ {{ __('rfq.p_add_extra') }}</button>@endif
            </div>
        @endif

        <div class="card">
            <b>{{ __('rfq.p_terms') }}</b>
            <div class="row">
                <div><label class="l" for="rq_days">{{ __('rfq.p_days') }}</label>
                    <input class="in" id="rq_days" name="delivery_days" value="{{ $hdr('delivery_days', $s->delivery_days) }}" inputmode="numeric" maxlength="3" @disabled(! $open)></div>
                <div><label class="l" for="rq_valid">{{ __('rfq.p_valid') }}</label>
                    <input class="in" id="rq_valid" type="date" name="valid_until" value="{{ $hdr('valid_until', $s->valid_until ? $s->valid_until->format('Y-m-d') : '') }}" @disabled(! $open)></div>
            </div>
            @php $tax = (string) $hdr('prices_include_tax', $s->prices_include_tax === null ? '' : (int) $s->prices_include_tax); @endphp
            <label class="l">{{ __('rfq.p_tax') }}</label>
            <div class="yn" style="margin-top:0;">
                <label class="{{ $tax === '1' ? 'on-yes' : '' }}"><input type="radio" name="prices_include_tax" value="1" @checked($tax === '1') @disabled(! $open)><span>{{ __('rfq.p_tax_yes') }}</span></label>
                <label class="{{ $tax === '0' ? 'on-yes' : '' }}"><input type="radio" name="prices_include_tax" value="0" @checked($tax === '0') @disabled(! $open)><span>{{ __('rfq.p_tax_no') }}</span></label>
            </div>
            <label class="l" for="rq_note">{{ __('rfq.p_note_all', ['business' => $business->name]) }}</label>
            <textarea class="in" id="rq_note" name="note" rows="3" maxlength="990" @disabled(! $open)>{{ $hdr('note', $s->note) }}</textarea>
            @if ($open)
                <label class="l" for="rq_file">{{ __('rfq.p_file') }}</label>
                <input class="in" id="rq_file" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.docx,.doc,image/*">
                <div class="small muted">{{ $s->attachment ? __('rfq.p_file_have') : __('rfq.p_file_hint') }}</div>
            @endif
        </div>

        @if ($open)
            <div style="text-align:center;margin-top:6px;">
                <button type="submit" name="decline" value="1" class="btn bad" id="rq_decline" formnovalidate onclick="return confirm({{ json_encode(__('rfq.p_decline_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }});">{{ __('rfq.p_decline') }}</button>
            </div>
            <div class="bar"><div class="in2">
                <div class="sum">{{ __('rfq.p_total') }}<b id="rq_total">0 {{ $cur }}</b><span id="rq_count"></span></div>
                <button type="submit" class="btn pri" id="rq_submit">{{ $s->answered_at ? __('rfq.p_update') : __('rfq.p_send') }}</button>
            </div></div>
        @endif
    </form>
    @endif
    <div class="foot">{{ __('rfq.p_private') }}<br>PosInnova</div>
</div>
<script>
(function () {
    var form = document.getElementById('rq_answer');
    if (!form) { return; }
    var open = {{ $open ? 'true' : 'false' }}, cur = {!! json_encode($cur) !!};
    var T = {!! json_encode(['name' => __('rfq.p_x_name'), 'unit' => __('rfq.p_x_unit'), 'qty' => __('rfq.p_x_qty'), 'price' => __('rfq.p_x_price', ['cur' => $cur]), 'brand' => __('rfq.p_brand'), 'expiry' => __('rfq.p_expiry'), 'exp_ph' => __('rfq.p_expiry_ph'), 'note' => __('rfq.p_note'), 'remove' => __('rfq.f_remove'), 'line_total' => __('rfq.p_line_total'), 'count' => __('rfq.p_count')], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
    var extras = {!! json_encode($extraRows, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
    function num(s) {
        s = String(s || '').replace(/[^\d.,]/g, '');
        if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) { s = s.replace(/,/g, ''); }
        else if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) { s = s.replace(/\./g, '').replace(',', '.'); }
        else { s = s.replace(',', '.'); }
        var n = parseFloat(s); return isNaN(n) ? null : n;
    }
    function fmt(n) { return Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' '); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function sum() {
        var t = 0, k = 0, all = 0;
        form.querySelectorAll('.item[data-line]').forEach(function (it) {   // the list's items (not the other products offered)
            all++;
            var p = num(it.querySelector('.rq-price').value), q = num(it.querySelector('.rq-qty').value);
            if (q === null || q > +it.dataset.qty) { q = +it.dataset.qty; }   // what they can supply, up to what is wanted
            var box = it.querySelector('.tot');
            if (it.classList.contains('yes') && p) { t += p * q; k++; box.textContent = T.line_total + ' ' + fmt(p * q) + ' ' + cur; } else { box.textContent = ''; }
        });
        var tot = document.getElementById('rq_total'); if (tot) { tot.textContent = fmt(t) + ' ' + cur; }
        var c = document.getElementById('rq_count'); if (c) { c.textContent = T.count.replace(':n', k).replace(':of', all); }
    }
    form.querySelectorAll('.item').forEach(function (it) {
        it.querySelectorAll('.yn input').forEach(function (r) {
            r.addEventListener('change', function () {
                var yes = it.querySelector('input[value="yes"]').checked, no = it.querySelector('input[value="no"]').checked;
                it.classList.toggle('yes', yes); it.classList.toggle('no', no);
                it.querySelector('input[value="yes"]').parentNode.className = yes ? 'on-yes' : '';
                it.querySelector('input[value="no"]').parentNode.className = no ? 'on-no' : '';
                if (yes) { var p = it.querySelector('.rq-price'); if (!p.value) { p.focus(); } }
                sum();
            });
        });
        var sb = it.querySelector('.rq-sub');
        sb && sb.addEventListener('change', function () { it.querySelector('.rq-subname').style.display = sb.checked ? '' : 'none'; if (sb.checked) { it.querySelector('.rq-subname input').focus(); } });
        // typing a price means "I have it"
        it.querySelector('.rq-price').addEventListener('input', function () {
            var y = it.querySelector('input[value="yes"]');
            if (!y.checked && this.value.trim() !== '') { y.checked = true; y.dispatchEvent(new Event('change')); }
            sum();
        });
        it.querySelector('.rq-qty').addEventListener('input', sum);
    });
    form.querySelectorAll('input[name="prices_include_tax"]').forEach(function (r) {
        r.addEventListener('change', function () { form.querySelectorAll('input[name="prices_include_tax"]').forEach(function (x) { x.parentNode.className = x.checked ? 'on-yes' : ''; }); });
    });
    var xbox = document.getElementById('rq_extras'), xn = 0;
    function addExtra(x, focus) {
        if (!xbox) { return; }
        var i = xn++, d = document.createElement('div'), dis = open ? '' : ' disabled';
        d.className = 'item yes'; d.style.marginTop = '10px';
        d.innerHTML = '<div style="display:flex;gap:6px;align-items:flex-start;"><div style="flex:1;"><label class="l">' + esc(T.name) + '</label><input class="in xname" name="extras[' + i + '][name]" value="' + esc(x.name) + '" maxlength="185"' + dis + '></div>' +
            (open ? '<button type="button" class="x" aria-label="' + esc(T.remove) + '">&times;</button>' : '') + '</div>' +
            '<div class="row"><div><label class="l">' + esc(T.price) + '</label><input class="in" name="extras[' + i + '][price]" value="' + esc(x.price) + '" inputmode="decimal"' + dis + '></div>' +
            '<div><label class="l">' + esc(T.unit) + '</label><input class="in" name="extras[' + i + '][unit]" value="' + esc(x.unit) + '" maxlength="58"' + dis + '></div></div>' +
            '<div class="row"><div><label class="l">' + esc(T.qty) + '</label><input class="in" name="extras[' + i + '][quantity]" value="' + esc(x.quantity) + '" inputmode="decimal"' + dis + '></div>' +
            '<div><label class="l">' + esc(T.brand) + '</label><input class="in" name="extras[' + i + '][brand]" value="' + esc(x.brand) + '" maxlength="118"' + dis + '></div>' +
            '<div><label class="l">' + esc(T.expiry) + '</label><input class="in" name="extras[' + i + '][expiry]" value="' + esc(x.expiry) + '" placeholder="' + esc(T.exp_ph) + '" maxlength="10"' + dis + '></div></div>' +
            '<label class="l">' + esc(T.note) + '</label><input class="in" name="extras[' + i + '][note]" value="' + esc(x.note) + '" maxlength="495"' + dis + '>';
        var xb = d.querySelector('.x'); xb && (xb.onclick = function () { d.remove(); });
        xbox.appendChild(d);
        if (focus) { d.querySelector('.xname').focus(); }
    }
    extras.forEach(function (x) { addExtra(x); });
    var ab = document.getElementById('rq_add_extra'); ab && (ab.onclick = function () { addExtra({}, true); });
    sum();
    var sub = document.getElementById('rq_submit');
    form.addEventListener('submit', function () { if (sub) { setTimeout(function () { sub.disabled = true; }, 0); } });
})();
</script>
</body>
</html>
