{{-- The anaesthetist's visit before an operation. $on (the booking, or the request without a day yet), $b (the booking or null), $v (the visit before), $facts, $known --}}
@extends('layouts.app')
@section('title', __('oppre.visit') . ' · ' . optional($on->patient)->name)

@section('content')
@include('theatre.partials.style')
@php
    $S = \App\Utils\TheatreSafety::class;
    $P = \App\Utils\SurgeryPlan::class;
    $pd = optional($on->patient)->patientDetails;
    $a = $v ? $v->answers : [];
    $was = fn ($k, $else = '') => $a[$k] ?? $else;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
    $n1 = fn ($x) => $x === null || $x === '' ? '' : (string) ((float) $x + 0);
    $woman = optional($pd)->sex === 'F' && (! optional($pd)->date_of_birth || (($y = \Carbon\Carbon::parse($pd->date_of_birth)->age) >= 11 && $y <= 55));
    $an = $v ? $v->anaesthesia : $on->anaesthesia;
    $food = $v && $v->no_food !== null ? $v->no_food : (int) \App\Utils\ClinicSettings::get($on->business_id, 'anv_food');
    $water = $v && $v->no_water !== null ? $v->no_water : (int) \App\Utils\ClinicSettings::get($on->business_id, 'anv_water');
@endphp
<style>
    .an-ch label { padding: 8px 14px; } .an-asa label { flex: 1 1 100%; border-radius: 10px !important; font-weight: 400; } .an-asa label b { margin-right: 8px; white-space: nowrap; }
    .an-until { background: #ecfeff; border: 1px solid #a5f3fc; border-radius: 9px; padding: 9px 12px; font-weight: 600; color: #155e75; } .an-dec label { flex: 1 1 220px; border-radius: 10px !important; }
    #an_form .th-card h3 { margin-bottom: 12px; } #an_form .th-q .err { margin-top: 5px; }
    #an_form:has([name=ill_none]:checked) .an-ill label:not(.none) { opacity: .5; }
</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('oppre.visit')</h1></section>
<section class="content th-page" id="an_page">
    <div class="th-card">
        <div class="th-bar" style="margin-bottom:6px"><a href="{{ $back }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('messages.back')</a>
            @can('patient.view')<a href="{{ url('patients/' . $on->contact_id) }}" target="_blank" class="btn btn-default btn-sm"><i class="fas fa-folder-open" aria-hidden="true"></i> @lang('oppre.file')</a>@endcan</div>
        <div class="th-big">{{ optional($on->patient)->name }} <span class="th-sub">{{ collect([optional($pd)->file_number, optional($pd)->sex, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null])->filter()->implode(' · ') }}</span></div>
        <div class="th-op" style="margin-top:4px">{{ $on->procedure_name }} @if ($on->side && $on->side !== 'none')<span class="th-tag side">{{ mb_strtoupper(__('theatre.side_' . $on->side)) }}</span>@endif @if ($on->urgency !== 'planned')<span class="th-tag {{ $on->urgency }}">{{ __('theatre.urg_' . $on->urgency) }}</span>@endif</div>
        <p class="mc-mute" style="font-size:15px">{{ $b ? $P::at($b->scheduled_at) : __('oppre.no_day') }}{{ $on->diagnosis ? ' · ' . $on->diagnosis : '' }}</p>
        @include('clinic.partials.allergies_of', ['contact' => $on->patient])
    </div>

    <div class="row">
        <div class="col-md-4 col-md-push-8">
            <div class="th-card" id="an_facts">
                <h3>@lang('oppre.known')</h3>
                <dl class="th-facts" style="margin:10px 0 0">
                    <dt>@lang('theatre.last_results')</dt><dd>@forelse ($facts['labs'] as $l)<div>{{ $l->test_name }}: <b class="{{ in_array($l->result_flag, ['critical', 'high', 'low'], true) ? 'mc-red' : '' }}">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', strip_tags((string) $l->result_value)), 60) }} {{ $l->unit }}</b> <span class="th-sub">{{ \Carbon\Carbon::parse($l->resulted_at)->format('d/m') }}</span></div>@empty<span class="mc-amber">@lang('theatre.no_results')</span>@endforelse</dd>
                    <dt>@lang('theatre.blood_group')</dt><dd><b class="{{ $facts['blood_group'] ? '' : 'mc-amber' }}">{{ $facts['blood_group'] ?: __('theatre.bg_unknown') }}</b></dd>
                    @if ($known['signs'])<dt>@lang('oppre.last_signs')</dt><dd>{{ \App\Utils\WardCare::vitalsLine($known['signs']) ?: '—' }} <span class="th-sub">{{ \Carbon\Carbon::parse($known['signs']->observed_at)->format('d/m H:i') }}</span></dd>@endif
                    @if ($known['medicines'])<dt>@lang('oppre.prescribed')</dt><dd>{{ implode(', ', $known['medicines']) }}</dd>@endif
                    @if ($facts['earlier']->isNotEmpty())<dt>@lang('theatre.earlier')</dt><dd>@foreach ($facts['earlier'] as $o)<div>{{ $o->done_name ?: $o->procedure_name }} <span class="th-sub">{{ ($o->started_at ?: $o->scheduled_at)->format('d/m/Y') }}{{ $o->anaesthesia ? ' · ' . __('theatre.an_' . $o->anaesthesia) : '' }}</span>@if ($o->complications)<div class="mc-amber">{{ \Illuminate\Support\Str::limit($o->complications, 120) }}</div>@endif</div>@endforeach</dd>@endif
                    @if ($b ? $b->preop_notes : $on->note)<dt>@lang('theatre.notes_before')</dt><dd style="white-space:pre-line">{{ $b ? $b->preop_notes : $on->note }}</dd>@endif
                    @if ($v)<dt>@lang('oppre.visit_before')</dt><dd>{{ __('oppre.d_' . $v->decision) }}, ASA {{ $v->asa }} <span class="th-sub">({{ __('theatre.by_at', ['name' => $name($v->by), 'time' => $v->done_at->format('d/m/Y H:i')]) }})</span>@if ($v->decision_note)<div>{{ $v->decision_note }}</div>@endif</dd>@endif
                </dl>
            </div>
        </div>
        <div class="col-md-8 col-md-pull-4">
            <form class="th-form" id="an_form" autocomplete="off" data-url="{{ $url }}" @if ($b) data-at="{{ $b->scheduled_at->format('Y-m-d\TH:i:s') }}" @endif>
                @if ($v)<div class="th-card mc-mute">@lang('oppre.again_h')</div>@endif
                <div class="th-card">
                    <h3><span class="th-dot">1</span> @lang('oppre.history')</h3>
                    <div class="th-q" data-f="ill"><div class="q">@lang('oppre.ill') *</div>
                        <div class="mc-ch an-ch an-ill">@foreach ($P::ILL as $k)<label><input type="checkbox" name="ill[]" value="{{ $k }}" {{ in_array($k, (array) $was('ill', []), true) ? 'checked' : '' }}>{{ __('oppre.ill_' . $k) }}</label>@endforeach<label class="none"><input type="checkbox" name="ill_none" value="1" {{ $was('ill_none') ? 'checked' : '' }}>@lang('oppre.ill_none')</label></div>
                        <input type="text" name="ill_words" class="form-control" maxlength="480" value="{{ $was('ill_words') }}" placeholder="@lang('oppre.ill_words')" aria-label="@lang('oppre.ill_words')"><div class="err" role="alert"></div></div>
                    <div class="th-q" data-f="before"><div class="q">@lang('oppre.before') *</div>
                        <div class="mc-ch an-ch">@foreach (['never', 'well', 'problem'] as $k)<label class="{{ $k === 'problem' ? 'b' : '' }}"><input type="radio" name="before" value="{{ $k }}" {{ $was('before') === $k ? 'checked' : '' }}>{{ __('oppre.before_' . $k) }}</label>@endforeach</div>
                        <input type="text" name="before_words" id="an_bw" class="form-control" maxlength="480" value="{{ $was('before_words') }}" placeholder="@lang('oppre.before_words')" aria-label="@lang('oppre.before_words')" style="display:none"><div class="err" role="alert"></div></div>
                    <div class="row">
                        <div class="col-sm-6"><div class="th-q"><div class="q">@lang('oppre.family')</div><div class="mc-ch an-ch">@foreach (['yes', 'no'] as $k)<label class="{{ $k === 'yes' ? 'b' : '' }}"><input type="radio" name="family" value="{{ $k }}" {{ $was('family') === $k ? 'checked' : '' }}>{{ __('theatre.a_' . $k) }}</label>@endforeach</div></div></div>
                        @if ($woman)<div class="col-sm-6"><div class="th-q"><div class="q">@lang('oppre.pregnant')</div><div class="mc-ch an-ch">@foreach (['no', 'yes', 'maybe'] as $k)<label><input type="radio" name="pregnant" value="{{ $k }}" {{ $was('pregnant') === $k ? 'checked' : '' }}>{{ __($k === 'maybe' ? 'oppre.maybe' : 'theatre.a_' . $k) }}</label>@endforeach</div></div></div>@endif
                        @foreach (['smoke', 'alcohol'] as $q)<div class="col-sm-6 col-xs-6"><div class="th-q"><div class="q">{{ __('oppre.' . $q) }}</div><div class="mc-ch an-ch">@foreach (['yes', 'no'] as $k)<label><input type="radio" name="{{ $q }}" value="{{ $k }}" {{ $was($q) === $k ? 'checked' : '' }}>{{ __('theatre.a_' . $k) }}</label>@endforeach</div></div></div>@endforeach
                    </div>
                    <div class="form-group" style="margin:0"><label for="an_med">@lang('oppre.medicines')</label><textarea name="medicines" id="an_med" class="form-control" rows="2" maxlength="1000" placeholder="@lang('oppre.medicines_ph')">{{ $was('medicines') }}</textarea></div>
                </div>

                <div class="th-card">
                    <h3><span class="th-dot">2</span> @lang('oppre.exam')</h3>
                    <div class="row">
                        <div class="col-xs-6 col-sm-4"><div class="form-group" data-f="weight"><label for="an_w">@lang('oppre.weight')</label><input type="text" inputmode="decimal" name="weight" id="an_w" class="form-control" maxlength="6" value="{{ $n1($was('weight', $known['weight'])) }}"><div class="err" role="alert"></div></div></div>
                        <div class="col-xs-6 col-sm-4"><div class="form-group" data-f="height"><label for="an_h">@lang('oppre.height')</label><input type="text" inputmode="decimal" name="height" id="an_h" class="form-control" maxlength="6" value="{{ $n1($was('height', $known['height'])) }}"><div class="err" role="alert"></div></div></div>
                    </div>
                    @include('theatre.partials.vitals', ['pre' => 'an'])
                    <div class="th-q"><div class="q">@lang('oppre.chest')</div><div class="mc-ch an-ch">@foreach (['ok', 'not'] as $k)<label class="{{ $k === 'not' ? 'b' : 'g' }}"><input type="radio" name="chest" value="{{ $k }}" {{ $was('chest') === $k ? 'checked' : '' }}>{{ __('oppre.chest_' . $k) }}</label>@endforeach</div><input type="text" name="chest_words" class="form-control" maxlength="480" value="{{ $was('chest_words') }}" placeholder="@lang('oppre.chest_words')" aria-label="@lang('oppre.chest_words')"></div>
                    <div class="th-q"><div class="q">@lang('oppre.mallampati')</div><div class="mc-ch an-ch">@foreach (['1', '2', '3', '4'] as $k)<label><input type="radio" name="mallampati" value="{{ $k }}" {{ $was('mallampati') === $k ? 'checked' : '' }}><span><b>{{ $k }}</b> {{ __('oppre.mal_' . $k) }}</span></label>@endforeach</div></div>
                    <div class="row">
                        @foreach (['mouth' => ['ok', 'little'], 'neck' => ['ok', 'little'], 'teeth' => ['ok', 'loose', 'false']] as $q => $l)<div class="col-sm-4"><div class="th-q"><div class="q">{{ __('oppre.' . $q) }}</div><div class="mc-ch an-ch">@foreach ($l as $k)<label><input type="radio" name="{{ $q }}" value="{{ $k }}" {{ $was($q) === $k ? 'checked' : '' }}>{{ __('oppre.' . $q . '_' . $k) }}</label>@endforeach</div></div></div>@endforeach
                    </div>
                    <div class="mc-ch" style="margin:0 0 12px"><label class="b"><input type="checkbox" name="difficult" value="1" {{ $v && $v->difficult ? 'checked' : '' }}>@lang('oppre.difficult')</label></div>
                    <div class="form-group" style="margin:0"><label for="an_t">@lang('oppre.tests')</label><input type="text" name="tests" id="an_t" class="form-control" maxlength="480" value="{{ $was('tests') }}" placeholder="@lang('oppre.tests_ph')"></div>
                </div>

                <div class="th-card">
                    <h3><span class="th-dot">3</span> @lang('oppre.plan')</h3>
                    <div class="th-q" data-f="asa"><div class="q">@lang('oppre.asa') *</div><div class="mc-ch an-asa">@foreach ([1, 2, 3, 4, 5] as $k)<label class="{{ $k > 3 ? 'b' : '' }}"><input type="radio" name="asa" value="{{ $k }}" {{ $v && (int) $v->asa === $k ? 'checked' : '' }}><b>ASA {{ $k }}</b> <span>{{ __('oppre.asa_' . $k) }}</span></label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="th-q" data-f="anaesthesia"><div class="q">@lang('theatre.anaesthesia') *</div><div class="mc-ch an-ch">@foreach ($S::ANAESTHESIA as $k)<label><input type="radio" name="anaesthesia" value="{{ $k }}" {{ $an === $k ? 'checked' : '' }}>{{ __('theatre.an_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="row an-hours">
                        <div class="col-xs-6 col-sm-4"><div class="form-group" data-f="no_food"><label for="an_nf">@lang('oppre.no_food')</label><input type="text" inputmode="numeric" name="no_food" id="an_nf" class="form-control" maxlength="2" value="{{ $food }}"><div class="err" role="alert"></div></div></div>
                        <div class="col-xs-6 col-sm-4"><div class="form-group" data-f="no_water"><label for="an_nw">@lang('oppre.no_water')</label><input type="text" inputmode="numeric" name="no_water" id="an_nw" class="form-control" maxlength="2" value="{{ $water }}"><div class="err" role="alert"></div></div></div>
                        @if ($b)<div class="col-xs-12"><div class="an-until form-group" id="an_until" aria-live="polite" data-food="@lang('oppre.until_food')" data-water="@lang('oppre.until_water')"></div></div>@endif
                    </div>
                    <div class="row">
                        <div class="col-sm-4"><div class="form-group"><label for="an_bl">@lang('theatre.blood_units')</label><select name="blood_units" id="an_bl" class="form-control"><option value="0">@lang('theatre.blood_0')</option>@for ($i = 1; $i <= 10; $i++)<option {{ (int) ($v ? $v->blood_units : $on->blood_units) === $i ? 'selected' : '' }}>{{ $i }}</option>@endfor</select></div></div>
                    </div>
                    <div class="form-group"><label for="an_mn">@lang('oppre.medicines_note')</label><textarea name="medicines_note" id="an_mn" class="form-control" rows="2" maxlength="1000" placeholder="@lang('oppre.medicines_note_ph')">{{ optional($v)->medicines_note }}</textarea><p class="help-block">@lang('oppre.medicines_note_h')</p></div>
                    <div class="form-group" style="margin:0"><label for="an_o">@lang('oppre.orders')</label><textarea name="orders" id="an_o" class="form-control" rows="2" maxlength="1000" placeholder="@lang('oppre.orders_ph')">{{ optional($v)->orders }}</textarea></div>
                </div>

                <div class="th-card now">
                    <h3><span class="th-dot on">4</span> @lang('oppre.decision')</h3>
                    <div class="th-q" data-f="decision"><div class="mc-ch an-dec" style="margin-top:0">@foreach ($P::DECISIONS as $k)<label class="{{ ['fit' => 'g', 'later' => 'b', 'no' => 'b'][$k] ?? '' }}"><input type="radio" name="decision" value="{{ $k }}">{{ __('oppre.d_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="decision_note" id="an_note" style="display:none"><label for="an_dn" data-fit_if="@lang('oppre.l_fit_if')" data-later="@lang('oppre.l_later')" data-no="@lang('oppre.l_no')"></label><textarea name="decision_note" id="an_dn" class="form-control" rows="2" maxlength="480">{{ optional($v)->decision_note }}</textarea><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="again_on" id="an_again" style="display:none"><label for="an_ag">@lang('oppre.again_on')</label><input type="date" name="again_on" id="an_ag" class="form-control" style="max-width:220px" min="{{ today()->toDateString() }}"><div class="err" role="alert"></div></div>
                    @if ($fee > 0 && ! $charged)<div class="mc-ch" style="margin:0 0 12px"><label><input type="checkbox" name="charge" value="1" checked>{{ __('oppre.charge', ['amount' => \App\Utils\TheatreCosts::money($fee)]) }}</label></div>@elseif ($charged)<p class="mc-green" style="font-weight:600">@lang('oppre.charged')</p>@endif
                    @include('theatre.partials.ask')
                    <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                    <div class="th-bar" style="margin:12px 0 0"><button type="submit" class="btn btn-success btn-lg th-save" id="an_save">@lang('messages.save')</button><a href="{{ $back }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
                </div>
            </form>
        </div>
    </div>
</section>
@include('theatre.partials.js')
<script>
(function () {
    var f = document.getElementById('an_form'), q = function (s) { return f.querySelector(s); }, val = function (n) { var c = q('[name=' + n + ']:checked'); return c ? c.value : ''; };
    function until() {
        var u = document.getElementById('an_until'); if (!u) { return; }
        var at = new Date(f.dataset.at), out = [];
        [['no_food', 'food'], ['no_water', 'water']].forEach(function (k) { var h = parseInt(q('[name=' + k[0] + ']').value, 10); if (isNaN(h)) { return; } var d = new Date(at.getTime() - h * 3600000);
            out.push(u.dataset[k[1]] + ' ' + d.toLocaleDateString(document.documentElement.lang || 'en', { weekday: 'long', day: 'numeric', month: 'long' }) + ', ' + ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2)); });
        u.innerHTML = ''; out.forEach(function (t) { var e = document.createElement('div'); e.textContent = t; u.appendChild(e); });
    }
    function draw() {
        q('#an_bw').style.display = val('before') === 'problem' ? '' : 'none';
        q('.an-hours').style.display = val('anaesthesia') === 'local' ? 'none' : '';
        var d = val('decision'), l = q('#an_note label'); q('#an_note').style.display = d && d !== 'fit' ? '' : 'none'; if (d && d !== 'fit') { l.textContent = l.dataset[d] || l.getAttribute('data-' + d); } q('#an_again').style.display = d === 'later' ? '' : 'none';
        until();
    }
    f.addEventListener('change', function (e) {
        if (e.target.name === 'ill_none' && e.target.checked) { [].forEach.call(f.querySelectorAll('[name="ill[]"]'), function (i) { i.checked = false; }); }
        if (e.target.name === 'ill[]' && e.target.checked) { q('[name=ill_none]').checked = false; }
        // something changed after a question: it is asked again
        if (f.dataset.sure && !e.target.closest('.th-askbox')) { delete f.dataset.sure; q('.th-askbox').style.display = 'none'; document.getElementById('an_save').textContent = @json(__('messages.save')); }
        draw();
    });
    f.addEventListener('input', function (e) { if (e.target.name === 'no_food' || e.target.name === 'no_water') { until(); } });
    var dirty = false; f.addEventListener('input', function () { if (!dirty) { dirty = true; window.onbeforeunload = function () { return ''; }; } });
    draw();
})();
</script>
@endsection
