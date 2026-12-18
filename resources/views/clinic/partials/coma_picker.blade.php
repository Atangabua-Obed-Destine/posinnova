{{--
    PosInnova hospital: the coma score picker (App\Utils\ComaScore). One tap per row, the total and its colour at once.
    $id (unique on the page), $values (ComaScore::values() of a reading to start from), $open (shown opened), $dob (the
    patient's birth date: Blantyre first under 5), $fresh (ignore what another form sent back). Fields: gcs_scale, gcs_g_eyes|words|moves, gcs_b_..., gcs_pupil_r,
    gcs_pupil_l, gcs_pupil_size, gcs_limbs. Read with ComaScore::read($request->all(), $err).
--}}
@php
    $C = \App\Utils\ComaScore::class;
    $old = session()->getOldInput();
    $vals = [];
    if ($old && empty($fresh)) { // $fresh: a window on every page (the quick emergency) never takes another form's typing
        foreach ($old as $k => $v) {
            if (str_starts_with((string) $k, 'gcs_')) { $vals[substr($k, 4)] = $v; }
        }
    } else {
        $vals = $values ?? [];
    }
    $dob = $dob ?? null;
    $child = $dob && \Carbon\Carbon::parse($dob)->age < 5;
    $scale = in_array($vals['scale'] ?? '', $C::SCALES, true) ? $vals['scale'] : $C::scaleFor($dob);
    $has = collect($vals)->except('scale')->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $is = fn ($k, $v) => isset($vals[$k]) && $vals[$k] !== '' && $vals[$k] !== null && (string) $vals[$k] === (string) $v;
    $words = ['band_severe', 'band_moderate', 'band_mild', 'band_coma', 'band_drowsy', 'band_normal', 'not_tested_total', 'pick_all', 'deep_hint', 'scale_glasgow', 'scale_blantyre'];
    $js = collect($words)->mapWithKeys(fn ($w) => [$w => __('coma.' . $w)])->all();
@endphp
<details class="pi-coma" id="{{ $id }}" @if (($open ?? false) || $has) open @endif data-words="{{ json_encode($js) }}">
    <summary><i class="fas fa-brain" aria-hidden="true"></i> @lang('coma.add') <span class="pi-coma-badge" data-badge></span></summary>
    <div class="pi-coma-body">
        <p class="pi-coma-hint">@lang('coma.add_hint')</p>
        <div class="pi-coma-row">
            <div class="pi-coma-q">@lang('coma.scale_q')</div>
            <div class="pi-coma-opts">
                @foreach ($C::SCALES as $sc)
                    <label class="pi-coma-o"><input type="radio" name="gcs_scale" value="{{ $sc }}" @if ($scale === $sc) checked @endif><span>{{ __('coma.scale_' . $sc . '_long') }}</span></label>
                @endforeach
            </div>
            @if ($child)<p class="pi-coma-hint" style="margin:4px 0 0;">@lang('coma.child_hint')</p>@endif
        </div>
        @foreach (['glasgow' => 'g', 'blantyre' => 'b'] as $sc => $k)
            <div class="pi-coma-set" data-scale="{{ $sc }}" @if ($scale !== $sc) hidden @endif>
                @foreach ($C::PARTS[$sc] as $part => $scores)
                    <div class="pi-coma-row">
                        <div class="pi-coma-q">{{ __('coma.' . ($sc === 'blantyre' && $part === 'words' ? 'cry' : $part)) }}</div>
                        <div class="pi-coma-opts">
                            @foreach ($scores as $s)
                                <label class="pi-coma-o{{ $sc === 'glasgow' && $s === 0 ? ' pi-coma-nt' : '' }}"><input type="radio" name="gcs_{{ $k }}_{{ $part }}" value="{{ $s }}" data-part="{{ $part }}" @if ($is($k . '_' . $part, $s)) checked @endif @if ($scale !== $sc) disabled @endif><span><b>{{ $sc === 'glasgow' && $s === 0 ? '–' : $s }}</b> {{ __('coma.' . $k . '_' . $part . '_' . $s) }}</span></label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
        <div class="pi-coma-total" data-total aria-live="polite"></div>
        <div class="pi-coma-row">
            <div class="pi-coma-q">@lang('coma.pupils')</div>
            @foreach (['r' => 'right', 'l' => 'left'] as $sd => $word)
                <div class="pi-coma-opts pi-coma-pupil"><span class="pi-coma-side">@lang('coma.' . $word)</span>
                    @foreach ($C::PUPILS as $p)
                        <label class="pi-coma-o{{ $p === 'fixed' ? ' pi-coma-bad' : '' }}"><input type="radio" name="gcs_pupil_{{ $sd }}" value="{{ $p }}" @if ($is('pupil_' . $sd, $p)) checked @endif><span>{{ __('coma.pupil_' . $p) }}</span></label>
                    @endforeach
                </div>
            @endforeach
            <div class="pi-coma-opts pi-coma-pupil"><span class="pi-coma-side">@lang('coma.size')</span>
                @foreach ($C::SIZES as $p)
                    <label class="pi-coma-o{{ $p !== 'equal' ? ' pi-coma-bad' : '' }}"><input type="radio" name="gcs_pupil_size" value="{{ $p }}" @if ($is('pupil_size', $p)) checked @endif><span>{{ __('coma.size_' . $p) }}</span></label>
                @endforeach
            </div>
        </div>
        <div class="pi-coma-row">
            <div class="pi-coma-q">@lang('coma.limbs')</div>
            <div class="pi-coma-opts">
                @foreach ($C::LIMBS as $p)
                    <label class="pi-coma-o{{ $p !== 'normal' ? ' pi-coma-bad' : '' }}"><input type="radio" name="gcs_limbs" value="{{ $p }}" @if ($is('limbs', $p)) checked @endif><span>{{ __('coma.limbs_' . $p) }}</span></label>
                @endforeach
            </div>
        </div>
        <button type="button" class="btn btn-default btn-xs pi-coma-clear"><i class="fas fa-eraser" aria-hidden="true"></i> @lang('coma.clear')</button>
    </div>
</details>
@once
<style>
    .pi-coma { border: 1px solid #c7d7fe; border-radius: 10px; background: #f8faff; margin: 6px 0 12px; }
    .pi-coma > summary { cursor: pointer; padding: 10px 12px; font-weight: 700; color: #1e3a8a; list-style: none; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; min-height: 44px; }
    .pi-coma > summary::-webkit-details-marker { display: none; }
    .pi-coma > summary::after { content: '\25BE'; margin-left: auto; color: #64748b; }
    .pi-coma[open] > summary::after { content: '\25B4'; }
    .pi-coma-badge:empty { display: none; }
    .pi-coma-badge { color: #fff; border-radius: 999px; padding: 2px 10px; font-size: 13px; }
    .pi-coma-body { padding: 0 12px 12px; }
    .pi-coma-hint { color: #475467; font-size: 13px; margin: 0 0 8px; }
    .pi-coma-row { margin-bottom: 10px; }
    .pi-coma-q { font-weight: 700; font-size: 13px; margin-bottom: 4px; color: #101828; }
    .pi-coma-opts { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .pi-coma-pupil { margin-bottom: 6px; }
    .pi-coma-side { min-width: 64px; font-size: 13px; color: #475467; }
    .pi-coma-o { position: relative; margin: 0; font-weight: 400; cursor: pointer; }
    .pi-coma-o input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .pi-coma-o span { display: inline-block; border: 1px solid #d0d5dd; background: #fff; border-radius: 8px; padding: 8px 10px; font-size: 13px; line-height: 1.25; min-height: 38px; }
    .pi-coma-o b { color: #1d4ed8; margin-right: 2px; }
    .pi-coma-o input:checked + span { border-color: #1d4ed8; background: #1d4ed8; color: #fff; }
    .pi-coma-o input:checked + span b { color: #fff; }
    .pi-coma-o.pi-coma-bad input:checked + span { border-color: #b42318; background: #b42318; }
    .pi-coma-nt span { border-style: dashed; color: #475467; }
    .pi-coma-o input:focus-visible + span { outline: 2px solid #1d4ed8; outline-offset: 2px; }
    .pi-coma-total { font-size: 15px; font-weight: 700; margin: 2px 0 12px; }
    .pi-coma-total:empty { display: none; }
    .pi-coma-total small { display: block; font-weight: 600; font-size: 13px; }
    @media (max-width: 600px) { .pi-coma-o span { padding: 9px 10px; } .pi-coma-side { min-width: 100%; } }
</style>
<script>
(function () {
    if (window.PiComa) { return; }
    var MAX = { glasgow: 15, blantyre: 5 };
    function read(el) {
        var sc = (el.querySelector('input[name="gcs_scale"]:checked') || {}).value || 'glasgow';
        var set = el.querySelector('.pi-coma-set[data-scale="' + sc + '"]');
        var v = {};
        ['eyes', 'words', 'moves'].forEach(function (p) {
            var c = set && set.querySelector('input[data-part="' + p + '"]:checked');
            v[p] = c ? parseInt(c.value, 10) : null;
        });
        return { scale: sc, e: v.eyes, v: v.words, m: v.moves };
    }
    function update(el) {
        var W = JSON.parse(el.getAttribute('data-words') || '{}');
        var r = read(el), box = el.querySelector('[data-total]'), badge = el.querySelector('[data-badge]');
        el.querySelectorAll('.pi-coma-set').forEach(function (s) {
            var on = s.getAttribute('data-scale') === r.scale;
            s.hidden = !on;
            s.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
        });
        var n = [r.e, r.v, r.m].filter(function (x) { return x !== null; }).length;
        var text = '', short = '', col = '#475467', deep = false;
        if (n === 3) {
            var g = r.scale === 'glasgow';
            if (g && (r.e === 0 || r.v === 0)) {
                short = 'E' + (r.e === 0 ? '–' : r.e) + ' V' + (r.v === 0 ? '–' : r.v) + ' M' + r.m;
                deep = r.m <= 3;
                text = W['scale_' + r.scale] + ' ' + short + ' (' + W.not_tested_total + ')';
            } else {
                var t = r.e + r.v + r.m, band;
                if (g) { band = t <= 8 ? 'severe' : (t <= 12 ? 'moderate' : 'mild'); deep = t <= 8; }
                else { band = t <= 2 ? 'coma' : (t <= 4 ? 'drowsy' : 'normal'); deep = t <= 2; }
                short = t + '/' + MAX[r.scale];
                text = W['scale_' + r.scale] + ' ' + short + ' (E' + r.e + ' V' + r.v + ' M' + r.m + ') · ' + W['band_' + band];
                col = (band === 'severe' || band === 'coma') ? '#b42318' : ((band === 'moderate' || band === 'drowsy') ? '#b54708' : '#067647');
            }
            if (deep) { col = '#b42318'; text += '<small>' + W.deep_hint + '</small>'; }
        } else if (n > 0) {
            text = '<small style="color:#b54708">' + W.pick_all + '</small>';
        }
        box.innerHTML = text;
        box.style.color = col;
        badge.textContent = short;
        badge.style.background = col;
        el.setAttribute('data-deep', deep ? '1' : '0');
        el.dispatchEvent(new CustomEvent('pi-coma', { bubbles: true, detail: { deep: deep, complete: n === 3 } }));
    }
    function init(root) {
        (root || document).querySelectorAll('.pi-coma').forEach(function (el) {
            if (el.getAttribute('data-ready')) { return; }
            el.setAttribute('data-ready', '1');
            el.addEventListener('change', function () { update(el); });
            el.querySelector('.pi-coma-clear').addEventListener('click', function () {
                el.querySelectorAll('input[type="radio"]').forEach(function (i) { if (i.name !== 'gcs_scale') { i.checked = false; } });
                update(el);
            });
            update(el);
        });
    }
    window.PiComa = { init: init, update: update };
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { init(); }); } else { init(); }
})();
</script>
@endonce
<script>window.PiComa && window.PiComa.init();</script>
