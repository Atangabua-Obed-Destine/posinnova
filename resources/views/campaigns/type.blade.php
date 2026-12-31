@extends('layouts.app')
@section('title', __('campaign.type'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php
    $K = \App\Utils\Campaigns::class; $v = fn ($k) => $p ? ($p->results[$k] ?? null) : null; $a = fn ($k) => $p ? ($p->answers[$k] ?? null) : null; $yn = ['yes' => __('reg.yn_yes'), 'no' => __('reg.yn_no')]; $num = fn ($x) => $x === null ? '' : (string) (float) $x;
    $inp = fn ($k, $label, $val, $w = 110) => '<label>' . e($label) . '<input name="' . $k . '" inputmode="decimal" maxlength="7" class="form-control" style="width:' . $w . 'px" value="' . e($val) . '"></label>';
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $p ? __('campaign.form_n', ['no' => $K::slip($c, $p->form_no)]) : __('campaign.type') }} <small>{{ $c->name }}</small></h1></section>
<section class="content th-page">
    <p class="cam-sub"><a href="{{ url('campaigns/' . $c->id) }}">&larr; {{ $c->name }}</a>@if (! $p) · {{ trans_choice('campaign.n_typed', $n, ['n' => $n]) }}@if ($missing && $missing['n']) · {{ trans_choice('campaign.n_missing', $missing['n'], ['n' => $missing['n']]) }}@endif @endif</p>
    <form class="th-form" id="cam_type_form" data-url="{{ url('campaigns/' . $c->id . ($p ? '/people/' . $p->id : '/type')) }}" autocomplete="off">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card now">@include('campaigns.who')
            @if ($c->names !== 'none')<div class="row"><div class="col-sm-4">@include('registers.partials.f', ['k' => 'name', 'label' => __('campaign.person_name'), 'v' => optional($p)->name, 'max' => 150, 'need' => $c->names === 'required'])</div><div class="col-sm-3">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('campaign.phone'), 'v' => optional($p)->phone, 'max' => 40])</div>
                <div class="col-sm-5">@include('registers.partials.chips', ['k' => 'may_call', 'q' => __('campaign.may_call'), 'opts' => $yn, 'v' => $p && $p->may_call !== null ? ($p->may_call ? 'yes' : 'no') : null, 'plain' => 1])</div></div>@endif</div>
        @if (collect($c->tests)->where('k', '!=', 'hiv')->isNotEmpty())<div class="th-card"><h3>@lang('campaign.h_tests') <span class="th-sub">@lang('campaign.leave_empty')</span></h3><div class="cam-tests" style="margin-top:10px">
            @foreach ($c->tests as $t)@php $k = $t['k']; $r = $v($k); @endphp
                @if (in_array($t['kind'], ['sign', 'look'], true))@include('registers.partials.chips', ['k' => 'r_' . $k, 'q' => $K::testName($t), 'opts' => $t['kind'] === 'sign' ? ['neg' => __('campaign.r_neg'), 'pos' => __('campaign.r_pos')] : ['ok' => __('campaign.r_ok'), 'see' => __('campaign.r_see')], 'v' => $r, 'bad' => ['pos', 'see']])
                @elseif ($t['kind'] === 'bp')<div class="cam-t"><b>@lang('campaign.t_bp')</b><div class="in"><div data-f="r_bp_sys">{!! $inp('r_bp_sys', __('campaign.sys'), $r[0] ?? '') !!}<div class="err"></div></div><div data-f="r_bp_dia">{!! $inp('r_bp_dia', __('campaign.dia'), $r[1] ?? '') !!}<div class="err"></div></div></div></div>
                @elseif ($t['kind'] === 'sugar')<div class="cam-t"><b>@lang('campaign.t_sugar')</b><div class="in"><div data-f="r_sugar">{!! $inp('r_sugar', $K::UNITS[$t['unit']][0], $r ? $num($r[0]) : '') !!}<div class="err"></div></div><div data-f="r_fasting"><label id="cam_fast">@lang('campaign.ate')</label><div class="mc-ch" style="margin:0" role="group" aria-labelledby="cam_fast"><label><input type="radio" name="r_fasting" value="yes" {{ $r && $r[1] ? 'checked' : '' }}>@lang('campaign.ate_no')</label><label><input type="radio" name="r_fasting" value="no" {{ $r && ! $r[1] ? 'checked' : '' }}>@lang('campaign.ate_yes')</label></div><div class="err"></div></div></div></div>
                @elseif ($t['kind'] === 'bmi')<div class="cam-t"><b>@lang('campaign.t_bmi')</b><div class="in"><div data-f="r_weight">{!! $inp('r_weight', __('campaign.weight') . ' (kg)', $num($r[0] ?? null)) !!}<div class="err"></div></div><div data-f="r_height">{!! $inp('r_height', __('campaign.height') . ' (cm)', $num($r[1] ?? null)) !!}<div class="err"></div></div></div></div>
                @elseif ($t['kind'] === 'muac')<div class="cam-t"><b>@lang('campaign.t_muac')</b><div class="in"><div data-f="r_muac">{!! $inp('r_muac', 'cm', $num($r)) !!}<div class="err"></div></div></div></div>
                @elseif ($t['kind'] === 'num')<div class="cam-t"><b>{{ $K::testName($t) }}</b><div class="in"><div data-f="r_{{ $k }}">{!! $inp('r_' . $k, $t['unit'] ?: __('campaign.result'), $num($r)) !!}<div class="err"></div></div></div></div>@endif
            @endforeach</div></div>@endif
        @if ($hiv)<div class="cam-apart" id="cam_hiv"><h3 style="margin:0 0 8px;font-size:16.5px;font-weight:700"><i class="fas fa-lock" aria-hidden="true"></i> @lang('campaign.apart') <span class="th-sub">@lang('campaign.apart_h')</span></h3>@include('campaigns.hiv_part', ['h' => $p ? $p->hiv : null])</div>
        @elseif ($c->has('hiv'))<div class="cam-apart mc-mute"><i class="fas fa-lock" aria-hidden="true"></i> @lang('campaign.apart_other')</div>@endif
        @if ($c->questions)<div class="th-card"><h3>@lang('campaign.h_questions')</h3><div class="cam-tests" style="margin-top:10px">@foreach ($c->questions as $q)@php $f = 'a[' . $q['k'] . ']'; @endphp
            @if ($q['kind'] === 'text')<div>@include('registers.partials.f', ['k' => $f, 'err_on' => 'a.' . $q['k'], 'label' => $K::questionName($q), 'v' => $a($q['k']), 'max' => 150])</div>
            @else @include('registers.partials.chips', ['k' => $f, 'err_on' => 'a.' . $q['k'], 'q' => $K::questionName($q), 'opts' => $q['kind'] === 'yes_no' ? $yn : array_combine($q['opts'], $q['opts']), 'v' => $a($q['k'])])@endif @endforeach</div></div>@endif
        <div class="th-card"><div class="row"><div class="col-sm-5">@include('registers.partials.chips', ['k' => 'refer', 'q' => __('campaign.refer'), 'opts' => $yn, 'v' => $p && $p->refer !== null ? ($p->refer ? 'yes' : 'no') : null, 'plain' => 1, 'help' => __($c->has('hiv') ? 'campaign.refer_apart' : 'campaign.refer_h')])</div><div class="col-sm-7">@include('registers.partials.f', ['k' => 'note', 'label' => __('reg.f_note'), 'v' => optional($p)->note, 'max' => 300])</div></div></div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save">{{ __($p ? 'messages.save' : 'campaign.save_next') }}</button>@if ($p && ! $p->contact_id)<button type="button" class="btn btn-default push" data-th-open="w_rm">@lang('campaign.remove')</button>@endif</div>
    </form>
    @if ($last->isNotEmpty())<p class="mc-mute" id="cam_last">@lang('campaign.last_typed') @foreach ($last as $l)<a href="{{ url('campaigns/' . $c->id . '/people/' . $l->id) }}" style="font-weight:600">{{ $K::slip($c, $l->form_no) }}</a>{{ $loop->last ? '' : ' · ' }}@endforeach</p>@endif
</section>
@if ($p)@component('blood.partials.win', ['id' => 'w_rm', 'title' => __('campaign.remove'), 'url' => url('campaigns/' . $c->id . '/people/' . $p->id . '/remove'), 'save' => __('campaign.remove'), 'cls' => 'btn-danger'])<p style="margin-top:0">@lang('campaign.remove_h')</p>@endcomponent @endif
@include('registers.partials.js')
<script>
// an answer pressed again goes away
(function () {
    var was = null, f = document.getElementById('cam_type_form');
    function look(e) { var l = e.target.closest('.mc-ch label'), i = l && l.querySelector('input[type=radio]'); if (i) { was = i.checked ? i : null; } }
    f.addEventListener('pointerdown', look);
    f.addEventListener('click', function (e) { if (e.target.type === 'radio' && was === e.target) { e.target.checked = false; was = null; jQuery(e.target).trigger('change'); } });
})();
</script>
@if (! $p)<script>document.addEventListener('DOMContentLoaded', function () { if (window.innerWidth > 767) { var n = document.getElementById('cam_no'); n.focus(); n.select(); } });</script>@endif
@endsection
