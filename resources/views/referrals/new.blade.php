@extends('layouts.app')
@section('title', __('refer.send'))

@section('content')
@include('theatre.partials.style')
@include('referrals.style')
@php $pd = \App\PatientDetail::where('contact_id', $p->id)->first(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('refer.send') <small>{{ $p->name }}{{ $pd && $pd->file_number ? ' · ' . $pd->file_number : '' }}</small></h1></section>
<section class="content th-page rg-page">
    <form class="th-form" id="rf_form" data-url="{{ url('referrals') }}" autocomplete="off">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        @foreach ($ids as $k => $x)<input type="hidden" name="{{ $k }}" value="{{ $x }}">@endforeach
        <div class="th-card">@include('registers.partials.chips', ['k' => 'f[urgency]', 'err_on' => 'urgency', 'q' => __('refer.q_urgency'), 'opts' => collect(\App\Utils\HospitalReferrals::URGENCY)->mapWithKeys(fn ($u) => [$u => __('refer.u_' . $u)])->all(), 'v' => $v['urgency'] ?? 'routine', 'bad' => ['emergency'], 'need' => 1, 'plain' => 1])</div>
        <div class="th-card" data-f="to"><h3>@lang('refer.h_where')</h3><div class="err" role="alert"></div>
            @if ($targets)<div class="form-group"><label for="rf_service">@lang('refer.f_service')</label><select id="rf_service" class="form-control"><option value="">@lang('blood.choose')</option>@foreach ($services as $k => $nm)<option value="{{ $k }}">{{ $nm }}</option>@endforeach</select></div>@endif
            <div id="rf_places">@foreach ($targets as $t)<label class="rf-to" data-s="{{ $t['skey'] }}" style="display:none"><input type="radio" name="to" value="{{ $t['key'] }}" data-doc="{{ $t['doctor_id'] ? 1 : 0 }}"><b>{{ $t['place'] }}</b>{{ $t['town'] ? ', ' . $t['town'] : '' }}@if ($t['doctor'])<br>{{ $t['doctor'] }}@endif<br><small>{{ implode(' · ', $t['says']) }}{{ $t['next'] ? ' · ' . __('sguide.next', ['date' => $t['next']]) : '' }}{{ $t['phone'] ? ' · ☎ ' . $t['phone'] : '' }}{{ $t['note'] ? ' · ' . $t['note'] : '' }}</small>
                    <br><span class="th-tag {{ $t['bid'] ? 'ok' : '' }}">{{ __($t['doctor_id'] ? 'refer.can_book' : ($t['bid'] ? 'refer.can_ask' : 'refer.can_link')) }}</span></label>@endforeach
                <label class="rf-to" data-s="*"><input type="radio" name="to" value="other" {{ $targets ? '' : 'checked' }}><b>@lang('refer.other')</b><br><small>@lang('refer.other_h')</small></label></div>
            <div data-if="to=other" style="display:none"><div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'to_name', 'label' => __('sguide.f_place'), 'need' => 1, 'max' => 150])</div><div class="col-sm-3">@include('registers.partials.f', ['k' => 'own_service', 'label' => __('sguide.f_service'), 'max' => 100])</div><div class="col-sm-4">@include('registers.partials.f', ['k' => 'to_phone', 'type' => 'tel', 'label' => __('sguide.f_phone'), 'max' => 40])</div></div></div>
        </div>
        <div class="th-card" id="rf_when" data-f="start" style="display:none"><h3>@lang('refer.h_when')</h3>
            @if ($gaps)<div class="th-warn">@lang('refer.e_file') <a href="{{ url('patients/' . $p->id . '/edit') }}" target="_blank">@lang('refer.go_file')</a></div>@endif
            <div class="form-group"><label for="rf_date">@lang('refer.f_date')</label><select name="date" id="rf_date" class="form-control" style="max-width:340px"></select></div><div class="rf-slots" id="rf_slots" role="group" aria-label="@lang('refer.h_when')"></div><div class="err" role="alert"></div>
            <p class="mc-mute" style="margin-top:8px">@lang('refer.when_h')</p></div>
        <div class="th-card"><h3>@lang('refer.h_letter')</h3><p class="mc-mute" style="margin-bottom:8px">@lang('refer.letter_h')</p>
            @foreach ($spec as $k => $f)@include('registers.partials.f', ['k' => 'f[' . $k . ']', 'err_on' => $k, 'label' => __('hdocs.f_' . $k), 'type' => $f[0] === 'textarea' ? 'area' : 'text', 'v' => $v[$k] ?? '', 'need' => $f[1], 'max' => $f[0] === 'textarea' ? 4000 : 250, 'rows' => in_array($k, ['ref_reason', 'investigations'], true) ? 4 : 3])@endforeach</div>
        <div class="th-card"><div style="max-width:320px">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('refer.f_phone'), 'v' => $p->mobile, 'max' => 40])</div>
            <div data-f="agree"><label style="font-weight:600"><input type="checkbox" name="agree" value="1" style="width:20px;height:20px;vertical-align:-5px"> @lang('refer.agree')</label><div class="err" role="alert"></div></div></div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success th-save">@lang('refer.do_send')</button><a class="btn btn-default" href="javascript:history.back()">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('registers.partials.js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var f = document.getElementById('rf_form'), s = document.getElementById('rf_service'), when = document.getElementById('rf_when'), date = document.getElementById('rf_date'), slots = document.getElementById('rf_slots'), n = 0;
    var T = { none: @json(__('refer.no_time')), pick: @json(__('refer.later')), full: @json(__('refer.no_slot')) }, U = @json(url('referrals/times'));
    function to() { return f.querySelector('[name=to]:checked'); }
    function get(q, cb) { var me = ++n; fetch(U + '?' + q, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) { if (me === n) { cb(d); } }).catch(function () {}); }
    function opt(v, t) { var o = document.createElement('option'); o.value = v; o.textContent = t; date.appendChild(o); }
    function place() {
        var t = to(), u = f.querySelector('[name="f[urgency]"]:checked'), on = t && t.dataset.doc === '1' && u && u.value !== 'emergency';
        when.style.display = on ? '' : 'none'; date.innerHTML = ''; slots.innerHTML = ''; if (!on) { return; }
        get('to=' + encodeURIComponent(t.value), function (d) { opt('', d.days.length ? T.pick : T.none); d.days.forEach(function (x) { opt(x.date, x.label); }); });
    }
    function day() {
        slots.innerHTML = ''; if (!date.value) { return; }
        get('to=' + encodeURIComponent(to().value) + '&date=' + date.value, function (d) {
            slots.innerHTML = ''; if (!d.slots.length) { slots.textContent = T.full; }
            d.slots.forEach(function (x) { var l = document.createElement('label'), i = document.createElement('input'); i.type = 'radio'; i.name = 'start'; i.value = x; l.appendChild(i); l.appendChild(document.createTextNode(x)); slots.appendChild(l); });
        });
    }
    function show() { f.querySelectorAll('.rf-to').forEach(function (l) { var on = l.dataset.s === '*' || (s && l.dataset.s === s.value); l.style.display = on ? '' : 'none'; var i = l.querySelector('input'); if (!on && i.checked) { i.checked = false; jQuery(i).trigger('change'); } }); }
    if (s) { s.addEventListener('change', show); }
    jQuery(f).on('change', '[name=to],[name="f[urgency]"]', place); date.addEventListener('change', day); show();
});
</script>
@endsection
