@extends('layouts.app')
@section('title', __('cgrowth.weigh_title', ['name' => $c->name]))
@php
    $G = \App\Utils\ChildGrowth::class;
    $R = \App\Utils\Registers::class;
    $born = $R::born($c);
    $sex = $R::sex($c);
    $days = $born ? $G::age($born, now()) : 0;
    $young = $days < $G::LYING_UNTIL;
    $when = old('when', 'now');
    $feeds = $days < 183 ? $G::FEEDING_YOUNG : ($days < 731 ? $G::FEEDING_OLDER : []);
    $chip = fn ($name, $value, $text, $bad = false, $def = null) => '<label class="lb-chip' . ($bad ? ' bad' : '') . '"><input type="radio" name="' . $name . '" value="' . e($value) . '"' . ((string) old($name, $def) === (string) $value ? ' checked' : '') . '><span>' . e($text) . '</span></label>';
    $tickbox = fn ($name, $text, $value = '1') => '<label class="lb-tick"><input type="checkbox" name="' . $name . '" value="' . e($value) . '"' . (in_array($value, (array) old(rtrim($name, '[]')), true) || old($name) ? ' checked' : '') . '> ' . e($text) . '</label>';
    // the WHO numbers of this child's age and sex, so the form says the scores while the nurse types
    $js = $sex && $born ? ['days' => $days, 'wfa' => $G::byAge('wfa', $sex, $days), 'len' => $G::byAge($young ? 'lhfa' : 'hfa', $sex, $days), 'hc' => $G::byAge('hcfa', $sex, $days),
        'wfl' => json_decode(file_get_contents(database_path('data/who_growth_2006.json')), true)['tables'][$young ? 'wfl' : 'wfh'][$sex],
        'st' => ['sam_c' => __('cgrowth.st_sam_c'), 'sam' => __('cgrowth.st_sam'), 'mam' => __('cgrowth.st_mam'), 'ok' => __('cgrowth.st_ok')],
        'zw' => [__('cgrowth.z_waz'), __('cgrowth.z_haz'), __('cgrowth.z_whz'), __('cgrowth.z_hcz')], 'flag' => __('cgrowth.live_flag'),
        'plan' => ['sam_c' => 'admit', 'sam' => 'otp', 'mam' => 'tsfp', 'ok' => 'counsel'], 'pw' => collect($G::PLANS)->mapWithKeys(fn ($p) => [$p => __('cgrowth.p_' . $p)])->all()] : null;
@endphp

@section('content')
@include('maternity.labour.partials.style')
@include('child_growth.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('cgrowth.weigh_title', ['name' => $c->name]) }}</h1>
    <p class="text-muted" style="margin:4px 0 0">{{ $R::line($c, false) }}
        @if ($last) · {{ __('cgrowth.last_short', ['date' => $last->measured_at->format('d/m/Y'), 'what' => collect([$last->weight_kg ? $G::kg($last->weight_kg) : null, $last->height_cm ? (float) $last->height_cm . ' cm' : null, $last->muac_mm ? $last->muac_mm . ' mm' : null])->filter()->implode(', ')]) }}@endif</p>
</section>
<section class="content">
    @if (! $born || ! $sex)
        <div class="alert alert-warning">@lang('cgrowth.err_profile') <a href="{{ url('patients/' . $c->id . '/edit') }}">@lang('messages.edit')</a></div>
    @endif
    <form method="POST" action="{{ url('child-growth/child/' . $c->id . '/weigh') }}" id="gr_weigh_form" autocomplete="off">
        @csrf
        <div class="lb-sec">
            <div class="lb-chips" role="radiogroup">
                <label class="lb-chip"><input type="radio" name="when" value="now" @if ($when !== 'other') checked @endif><span>@lang('cgrowth.when_now')</span></label>
                <label class="lb-chip"><input type="radio" name="when" value="other" @if ($when === 'other') checked @endif><span>@lang('cgrowth.when_other')</span></label>
            </div>
            <div id="gr_when_at" style="margin-top:8px;@if ($when !== 'other') display:none @endif">
                <input type="datetime-local" class="form-control" style="max-width:260px" name="measured_at" value="{{ old('measured_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(2)->format('Y-m-d\TH:i') }}" aria-label="@lang('cgrowth.when_other')">
            </div>
        </div>

        <div class="lb-sec" id="gr_sec_measure">
            <h4><i class="fa fa-weight"></i> @lang('cgrowth.sec_measure')</h4>
            <div class="row">
                <div class="col-xs-6 col-sm-3 form-group">
                    <label for="gr_kg">@lang('cgrowth.f_weight_kg')</label>
                    <input type="text" inputmode="decimal" class="form-control lb-num" id="gr_kg" name="weight_kg" value="{{ old('weight_kg') }}" placeholder="kg">
                    <p class="help-block">@lang('cgrowth.f_weight_h')</p>
                </div>
                <div class="col-xs-6 col-sm-3 form-group">
                    <label for="gr_cm">{{ __($young ? 'cgrowth.f_length' : 'cgrowth.f_height') }}</label>
                    <input type="text" inputmode="decimal" class="form-control lb-num" id="gr_cm" name="height_cm" value="{{ old('height_cm') }}" placeholder="cm">
                    <div class="lb-chips" style="margin-top:6px" role="radiogroup">{!! $chip('lying', '1', __('cgrowth.lying'), false, $young ? '1' : '0') !!}{!! $chip('lying', '0', __('cgrowth.standing'), false, $young ? '1' : '0') !!}</div>
                </div>
                @if ($days >= 183)
                    <div class="col-xs-6 col-sm-3 form-group">
                        <label for="gr_muac">@lang('cgrowth.f_muac_mm')</label>
                        <input type="text" inputmode="numeric" class="form-control lb-num" id="gr_muac" name="muac_mm" value="{{ old('muac_mm') }}" placeholder="mm">
                        <p class="help-block"><span class="gr-tape" id="gr_tape" style="display:none"></span> @lang('cgrowth.f_muac_h')</p>
                    </div>
                @endif
                <div class="col-xs-6 col-sm-3 form-group">
                    <label for="gr_head">@lang('cgrowth.f_head_cm')</label>
                    <input type="text" inputmode="decimal" class="form-control lb-num" id="gr_head" name="head_cm" value="{{ old('head_cm') }}" placeholder="cm">
                    <p class="help-block">@lang('cgrowth.f_head_h')</p>
                </div>
            </div>
            <div class="form-group">
                <label>@lang('cgrowth.f_oedema')</label>
                <div class="lb-chips" role="radiogroup">
                    {!! $chip('oedema', '0', __('cgrowth.oed_none')) !!}{!! $chip('oedema', '+', __('cgrowth.oed_1'), true) !!}{!! $chip('oedema', '++', __('cgrowth.oed_2'), true) !!}{!! $chip('oedema', '+++', __('cgrowth.oed_3'), true) !!}
                </div>
                <p class="help-block">@lang('cgrowth.f_oedema_h')</p>
            </div>
            <div class="gr-live" id="gr_live" aria-live="polite"></div>
        </div>

        <div class="lb-sec" id="gr_sec_sick">
            <h4><i class="fa fa-exclamation-triangle"></i> @lang('cgrowth.sec_danger')</h4>
            <p class="text-muted" style="margin-top:-6px">@lang('cgrowth.sec_danger_help')</p>
            @foreach ($G::DANGER as $d){!! $tickbox('danger[]', __('cgrowth.d_' . $d), $d) !!}@endforeach
            <div class="form-group" id="gr_appetite" style="margin-top:10px">
                <label>@lang('cgrowth.f_appetite')</label>
                <div class="lb-chips" role="radiogroup">{!! $chip('appetite', 'pass', __('cgrowth.ap_pass')) !!}{!! $chip('appetite', 'fail', __('cgrowth.ap_fail'), true) !!}</div>
                <p class="help-block">@lang('cgrowth.f_appetite_h')</p>
            </div>
        </div>

        @if ($feeds || $vitA || $worm)
            <div class="lb-sec" id="gr_sec_feed">
                <h4><i class="fa fa-utensils"></i> @lang('cgrowth.sec_feed')</h4>
                @if ($feeds)
                    <div class="form-group"><label>{{ __($days < 183 ? 'cgrowth.f_feeding_young' : 'cgrowth.f_feeding_older') }}</label>
                        <div class="lb-chips" role="radiogroup">@foreach ($feeds as $f){!! $chip('feeding', $f, __('cgrowth.fd_' . $f), in_array($f, ['no_breast'], true)) !!}@endforeach</div></div>
                @endif
                @if ($vitA)
                    {!! $tickbox('vit_a', __('cgrowth.give_vita', ['dose' => $vitA['dose']])) !!}
                    <p class="help-block" style="margin:-4px 0 8px 32px">{{ $vitA['due'] ? __('cgrowth.sup_due') : __('cgrowth.sup_given', ['date' => $vitA['last']->format('d/m/Y')]) }}</p>
                @endif
                @if ($worm)
                    {!! $tickbox('deworm', __('cgrowth.give_worm', ['dose' => $worm['dose']])) !!}
                    <p class="help-block" style="margin:-4px 0 8px 32px">{{ $worm['due'] ? __('cgrowth.sup_due') : __('cgrowth.sup_given', ['date' => $worm['last']->format('d/m/Y')]) }}</p>
                @endif
            </div>
        @endif

        <div class="lb-sec" id="gr_sec_plan">
            <h4><i class="fa fa-route"></i> @lang('cgrowth.sec_plan')</h4>
            <p class="text-muted" style="margin-top:-6px">@lang('cgrowth.sec_plan_help')</p>
            <div class="lb-chips" role="radiogroup" id="gr_plan">@foreach ($G::PLANS as $p){!! $chip('plan', $p, __('cgrowth.p_' . $p)) !!}@endforeach</div>
            <div class="row" style="margin-top:10px">
                <div class="col-xs-6 col-sm-3 form-group" id="gr_rutf_box">
                    <label for="gr_rutf">@lang('cgrowth.f_rutf')</label>
                    <input type="text" inputmode="numeric" class="form-control lb-num" id="gr_rutf" name="rutf" value="{{ old('rutf') }}">
                    <p class="help-block">@lang('cgrowth.f_rutf_h')</p>
                </div>
                <div class="col-xs-6 col-sm-4 form-group">
                    <label for="gr_next">@lang('cgrowth.f_next')</label>
                    <input type="date" class="form-control" id="gr_next" name="next_due" value="{{ old('next_due') }}" min="{{ today()->toDateString() }}">
                    <p class="help-block">@lang('cgrowth.f_next_h')</p>
                </div>
                <div class="col-xs-12 col-sm-5 form-group">
                    <label for="gr_note">@lang('cgrowth.f_note')</label>
                    <input type="text" class="form-control" id="gr_note" name="note" maxlength="255" value="{{ old('note') }}">
                </div>
            </div>
        </div>

        <div class="lb-save"><button type="submit" class="btn btn-success" id="gr_save"><i class="fa fa-check"></i> @lang('cgrowth.save')</button>
            <a class="btn btn-default" href="{{ url('child-growth/child/' . $c->id) }}" style="min-height:46px;line-height:32px">@lang('messages.cancel')</a></div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    var W = {!! json_encode($js) !!};
    var num = function (id) { var v = ($('#' + id).val() || '').replace(',', '.').trim(); return v === '' || isNaN(v) ? null : parseFloat(v); };
    var val = function (n) { var e = document.querySelector('input[name=' + n + ']:checked'); return e ? e.value : ''; };
    function at(t, z) { var l = t[0], m = t[1], s = t[2]; return Math.abs(l) < 1e-9 ? m * Math.exp(s * z) : m * Math.pow(1 + l * s * z, 1 / l); }
    function z(t, y, weight) {
        if (!t || !y) { return null; }
        var l = t[0], m = t[1], s = t[2], r = Math.abs(l) < 1e-9 ? Math.log(y / m) / s : (Math.pow(y / m, l) - 1) / (l * s);
        if (weight && r > 3) { var p3 = at(t, 3); r = 3 + (y - p3) / (p3 - at(t, 2)); }
        else if (weight && r < -3) { var n3 = at(t, -3); r = -3 + (y - n3) / (at(t, -2) - n3); }
        return r;
    }
    function byLen(cm) {
        var t = W.wfl, i = (cm - t.from) / t.step, n = t.lms.length;
        if (i < 0 || i > n - 1) { return null; }
        var lo = Math.floor(i), hi = Math.min(n - 1, lo + 1), f = i - lo, a = t.lms[lo], b = t.lms[hi];
        return [a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f, a[2] + (b[2] - a[2]) * f];
    }
    function f1(x) { return x === null ? '–' : (x > 0 ? '+' : '') + x.toFixed(1); }
    function live() {
        var muac = num('gr_muac');
        if (muac !== null && muac < 30) { muac = muac * 10; }
        var tape = muac === null ? null : (muac < 115 ? 'red' : (muac < 125 ? 'yellow' : 'green'));
        $('#gr_tape').toggle(!!tape).attr('class', 'gr-tape ' + (tape || '')).text(muac ? Math.round(muac) + ' mm' : '');
        if (!W) { return; }
        var kg = num('gr_kg'); if (kg !== null && kg >= 100) { kg = kg / 1000; }
        var cm = num('gr_cm'), head = num('gr_head'), oed = val('oedema'), swollen = oed && oed !== '0';
        var lying = val('lying') === '1', len = cm;
        if (cm !== null) { if (W.days < 731 && !lying) { len = cm + 0.7; } else if (W.days >= 731 && lying) { len = cm - 0.7; } }
        var waz = swollen ? null : z(W.wfa, kg, true), haz = z(W.len, len, false), whz = swollen || len === null ? null : z(byLen(len), kg, true), hcz = z(W.hc, head, false);
        var danger = $('input[name="danger[]"]:checked').length > 0, ap = val('appetite');
        var m = W.days >= 183 ? muac : null, wasted = (m !== null && m < 115) || (whz !== null && whz < -3), st = null;
        if (swollen || wasted) { st = (oed === '+++' || (swollen && wasted) || danger || ap === 'fail' || W.days < 183) ? 'sam_c' : 'sam'; }
        else if ((m !== null && m < 125) || (whz !== null && whz < -2)) { st = 'mam'; }
        else if (m !== null || whz !== null || oed === '0') { st = 'ok'; }
        var parts = [];
        [waz, haz, whz, hcz].forEach(function (v, i) { if (v !== null) { parts.push(W.zw[i] + ' ' + f1(v)); } });
        var flag = (waz !== null && (waz < -6 || waz > 5)) || (haz !== null && (haz < -6 || haz > 6)) || (whz !== null && (whz < -5 || whz > 5));
        var h = parts.length ? parts.join(' · ') : '';
        if (st) { h += (h ? '<br>' : '') + '<b style="color:' + (st === 'ok' ? '#067647' : (st === 'mam' ? '#b54708' : '#b42318')) + '">' + W.st[st] + '</b> → ' + W.pw[W.plan[st]]; }
        if (flag) { h += '<br><b style="color:#b42318">' + W.flag + '</b>'; }
        $('#gr_live').toggle(!!h).html(h);
        // the appetite test and the therapeutic food: for a severe child
        $('#gr_appetite').toggle(st === 'sam' || st === 'sam_c' || !!ap);
        var plan = val('plan') || (st ? W.plan[st] : '');
        $('#gr_rutf_box').toggle(plan === 'otp' || plan === 'tsfp' || !!$('#gr_rutf').val());
    }
    $('#gr_weigh_form').on('input change', 'input', function () { setTimeout(live, 0); });
    $('input[name=when]').on('change', function () { $('#gr_when_at').toggle(this.value === 'other' && this.checked); });
    live();
    @include('maternity.labour.partials.chips_js')
});
</script>
@endsection
