{{-- PosInnova online shop: the QR poster for the door, the shelves and the counter (prints on A4; A5 fits too). --}}
@php
    $logo = $business->logo ? asset('uploads/business_logos/'.$business->logo) : null;
    $langs = $lang === 'both' ? ['fr', 'en'] : [$lang];
    $short = preg_replace('#^https?://#', '', $s->link());
@endphp
<!DOCTYPE html>
<html lang="{{ $langs[0] }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ __('shop.print_poster') }} · {{ $business->name }}</title>
<style>
@page{size:A4;margin:12mm}
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#101828;background:#f2f4f7}
.tools{max-width:190mm;margin:12px auto;display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.tools a,.tools button{border:1px solid #d0d5dd;background:#fff;border-radius:8px;padding:8px 12px;font:inherit;cursor:pointer;color:#344054;text-decoration:none}
.tools a.on{background:#0e7490;color:#fff;border-color:#0e7490}
.poster{background:#fff;max-width:190mm;margin:0 auto 20px;border:3px solid #0e7490;border-radius:16px;padding:14mm 12mm;text-align:center}
.logo{height:22mm;margin-bottom:4mm}
.biz{font-size:26pt;font-weight:900;margin:0}
.loc{font-size:13pt;color:#475467;margin:1mm 0 6mm}
.big{font-size:30pt;font-weight:900;color:#0e7490;margin:0 0 2mm;line-height:1.1}
.big.en{font-size:20pt;color:#155e75}
.qr{width:105mm;height:105mm;margin:6mm auto;display:block;image-rendering:pixelated}
.steps{display:flex;justify-content:center;gap:6mm;margin:4mm 0;flex-wrap:wrap}
.step{flex:1 1 0;min-width:30mm;max-width:46mm;background:#ecfeff;border-radius:10px;padding:4mm 3mm;font-size:12pt;font-weight:700}
.step i{display:block;font-style:normal;font-size:22pt}
.step small{display:block;font-weight:400;color:#475467;font-size:10pt}
.url{font-family:monospace;font-size:14pt;margin-top:4mm;word-break:break-all}
.pick{font-size:12pt;margin-top:3mm;color:#344054}
@media print{body{background:#fff}.tools{display:none}.poster{margin:0;border-width:2px}}
</style>
</head>
<body>
<div class="tools">
    <button type="button" onclick="window.print()">🖨️ {{ __('shop.print') }}</button>
    @foreach (['both' => 'FR + EN', 'fr' => 'Français', 'en' => 'English'] as $k => $lbl)
        <a href="?lang={{ $k }}" class="{{ $lang === $k ? 'on' : '' }}">{{ $lbl }}</a>
    @endforeach
</div>
<div class="poster">
    @if ($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
    <p class="biz">{{ $business->name }}</p>
    <p class="loc">{{ optional($s->location)->name }}</p>
    @foreach ($langs as $i => $l)
        <p class="big {{ $i > 0 ? 'en' : '' }}" lang="{{ $l }}">{{ __('shop.poster_title', [], $l) }}</p>
    @endforeach
    <img class="qr" alt="QR" src="data:image/png;base64,{{ DNS2D::getBarcodePNG($s->link(), 'QRCODE', 10, 10) }}">
    <div class="steps">
        @foreach ([['📷', 'scan'], ['🔍', 'find'], ['🧺', 'order'], ['🛍️', 'collect']] as [$ic, $k])
            <div class="step"><i aria-hidden="true">{{ $ic }}</i>{{ __('shop.poster_'.$k, [], $langs[0]) }}@if (count($langs) > 1)<small lang="en">{{ __('shop.poster_'.$k, [], 'en') }}</small>@endif</div>
        @endforeach
    </div>
    <div class="url">{{ $short }}</div>
    @if ($s->pickup_note)<div class="pick">{{ $s->pickup_note }}</div>@endif
</div>
</body>
</html>
