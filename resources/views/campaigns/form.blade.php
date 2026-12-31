@extends('layouts.app')
@section('title', $c ? $c->name : __('campaign.new'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php
    $K = \App\Utils\Campaigns::class; $T = collect($s['tests'])->keyBy('k'); $own = collect($s['tests'])->filter(fn ($t) => ! empty($t['name']))->values(); $Q = collect($s['questions'])->keyBy('k'); $ownq = collect($s['questions'])->filter(fn ($t) => ! empty($t['name']))->values();
    $d = fn ($x) => $x ? \Carbon\Carbon::parse($x)->toDateString() : ''; $su = $T['sugar'] ?? null; $sunit = $su['unit'] ?? 'g'; $lock = in_array('sugar', $used, true);
    $kind = fn ($l, $v) => collect($l)->map(fn ($k) => '<option value="' . $k . '"' . ($v === $k ? ' selected' : '') . '>' . e(__('campaign.k_' . $k)) . '</option>')->implode('');
    $line = fn ($i, $x) => '<div class="cam-row"><input type="hidden" name="own[' . $i . '][k]" value="' . e($x['k'] ?? '') . '"><input name="own[' . $i . '][name]" class="form-control" maxlength="60" style="grid-column:1" placeholder="' . e(__('campaign.own_name')) . '" aria-label="' . e(__('campaign.own_name')) . '" value="' . e($x['name'] ?? '') . '"><select name="own[' . $i . '][kind]" class="form-control cam-kind" aria-label="' . e(__('campaign.own_kind')) . '">' . $kind($K::OWN, $x['kind'] ?? 'sign') . '</select>'
        . collect(['unit' => 12, 'low' => 9, 'high' => 9])->map(fn ($m, $f) => '<input name="own[' . $i . '][' . $f . ']" class="form-control cam-n" maxlength="' . $m . '" placeholder="' . e(__('campaign.own_' . $f)) . '" aria-label="' . e(__('campaign.own_' . $f)) . '" value="' . e($x[$f] ?? '') . '">')->implode('') . '<button type="button" class="btn btn-default cam-less" aria-label="' . e(__('campaign.less')) . '">&times;</button></div>';
    $lineq = fn ($i, $x) => '<div class="cam-row q"><input type="hidden" name="ownq[' . $i . '][k]" value="' . e($x['k'] ?? '') . '"><input name="ownq[' . $i . '][name]" class="form-control" maxlength="120" style="grid-column:1" placeholder="' . e(__('campaign.ownq_name')) . '" aria-label="' . e(__('campaign.ownq_name')) . '" value="' . e($x['name'] ?? '') . '"><select name="ownq[' . $i . '][kind]" class="form-control cam-kind" aria-label="' . e(__('campaign.own_kind')) . '">' . $kind($K::ASK, $x['kind'] ?? 'yes_no') . '</select>'
        . '<input name="ownq[' . $i . '][opts]" class="form-control cam-c" maxlength="450" placeholder="' . e(__('campaign.ownq_opts')) . '" aria-label="' . e(__('campaign.ownq_opts')) . '" value="' . e(implode(', ', $x['opts'] ?? [])) . '"><button type="button" class="btn btn-default cam-less" aria-label="' . e(__('campaign.less')) . '">&times;</button></div>';
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $c ? $c->name : __('campaign.new') }}@if ($c) <small>{{ $c->number }}</small>@endif</h1></section>
<section class="content th-page rg-page">
    <p class="cam-sub"><a href="{{ url($c ? 'campaigns/' . $c->id : 'campaigns') }}">&larr; {{ $c ? $c->name : __('campaign.menu') }}</a></p>
    <form class="th-form" id="cam_form" data-url="{{ url($c ? 'campaigns/' . $c->id : 'campaigns') }}" autocomplete="off">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card"><h3>@lang('campaign.h_what')</h3>
            @include('registers.partials.f', ['k' => 'name', 'label' => __('campaign.f_name'), 'v' => $s['name'], 'max' => 150, 'need' => 1, 'hint' => __('campaign.f_name_x')])
            <div class="row"><div class="col-sm-4">@include('registers.partials.f', ['k' => 'starts_on', 'type' => 'date', 'label' => __('campaign.f_starts_on'), 'v' => $c ? $d($c->starts_on) : '', 'need' => 1])</div><div class="col-sm-4">@include('registers.partials.f', ['k' => 'ends_on', 'type' => 'date', 'label' => __('campaign.f_ends_on'), 'v' => $c ? $d($c->ends_on) : '', 'help' => __('campaign.f_ends_on_h')])</div>
                <div class="col-sm-4">@include('registers.partials.f', ['k' => 'target', 'type' => 'number', 'label' => __('campaign.f_target'), 'v' => $s['target'], 'max' => 6])</div></div>
            <div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'place', 'label' => __('campaign.f_place'), 'v' => $s['place'], 'hint' => __('campaign.f_place_x')])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'partner', 'label' => __('campaign.f_partner'), 'v' => $s['partner'], 'hint' => __('campaign.f_partner_x')])</div></div>
            <div class="row"><div class="col-sm-6"><div class="form-group"><label for="cam_lead">@lang('campaign.f_lead')</label><select name="lead_id" id="cam_lead" class="form-control"><option value="">@lang('blood.choose')</option>@foreach ($users as $id => $nm)<option value="{{ $id }}" {{ (int) $s['lead_id'] === (int) $id ? 'selected' : '' }}>{{ $nm }}</option>@endforeach</select></div></div>
                <div class="col-sm-6">@include('registers.partials.f', ['k' => 'team', 'type' => 'area', 'rows' => 2, 'label' => __('campaign.f_team'), 'v' => $s['team'], 'max' => 1000])</div></div>
        </div>
        <div class="th-card" data-f="tests"><h3>@lang('campaign.h_tests')</h3><p class="mc-mute" style="margin-bottom:8px">@lang('campaign.h_tests_h')</p><div class="err" role="alert"></div>
            <div class="mc-ch" role="group" aria-label="@lang('campaign.h_tests')" style="margin-bottom:12px">@foreach ($K::TESTS as $k => $kd)<label><input type="checkbox" name="tests" value="{{ $k }}" {{ isset($T[$k]) ? 'checked' : '' }}>{{ __('campaign.t_' . $k) }}</label>@endforeach</div>
            <div class="cam-set" data-if="tests=hiv" style="display:none">@include('registers.partials.chips', ['k' => 'hiv_steps', 'q' => __('campaign.hiv_steps'), 'opts' => [1 => __('campaign.hiv_1'), 3 => __('campaign.hiv_3')], 'v' => $T['hiv']['steps'] ?? 1, 'plain' => 1, 'help' => __('campaign.hiv_steps_h')])
                @if (! $keepers)<p class="mc-red">@lang('campaign.a_no_keeper')</p>@endif</div>
            <div class="cam-set" data-if="tests=bp" style="display:none"><b>@lang('campaign.bp_from')</b><div class="row"><div class="col-xs-6 col-sm-4">@include('registers.partials.f', ['k' => 'bp_sys', 'type' => 'number', 'label' => __('campaign.sys'), 'v' => $T['bp']['sys'] ?? 140, 'max' => 3])</div><div class="col-xs-6 col-sm-4">@include('registers.partials.f', ['k' => 'bp_dia', 'type' => 'number', 'label' => __('campaign.dia'), 'v' => $T['bp']['dia'] ?? 90, 'max' => 3])</div></div></div>
            <div class="cam-set" data-if="tests=sugar" style="display:none"><b>@lang('campaign.sugar_from')</b><div class="row"><div class="col-xs-12 col-sm-3"><div class="form-group"><label for="cam_unit">@lang('campaign.sugar_unit')</label><select name="sugar_unit" id="cam_unit" class="form-control" {{ $lock ? 'disabled' : '' }}>@foreach ($K::UNITS as $k => $u)<option value="{{ $k }}" {{ $sunit === $k ? 'selected' : '' }}>{{ $u[0] }}</option>@endforeach</select></div></div>
                <div class="col-xs-6 col-sm-4">@include('registers.partials.f', ['k' => 'sugar_fast', 'type' => 'number', 'label' => __('campaign.sugar_fast'), 'v' => $su['fast'] ?? $K::sugarLimits($sunit)[0]])</div><div class="col-xs-6 col-sm-4">@include('registers.partials.f', ['k' => 'sugar_any', 'type' => 'number', 'label' => __('campaign.sugar_any'), 'v' => $su['any'] ?? $K::sugarLimits($sunit)[1]])</div></div></div>
            <div data-f="own"><b>@lang('campaign.own')</b><p class="mc-mute" style="margin:2px 0 8px">@lang('campaign.own_h')</p><div id="own_l">@foreach ($own as $i => $x){!! $line($i, $x) !!}@endforeach</div><div class="err" role="alert"></div><button type="button" class="btn btn-default cam-more" data-to="own_l" data-t="own_t"><i class="fas fa-plus" aria-hidden="true"></i> @lang('campaign.own_add')</button></div>
        </div>
        <div class="th-card"><h3>@lang('campaign.h_who')</h3>
            @include('registers.partials.chips', ['k' => 'names', 'q' => __('campaign.names_q'), 'opts' => collect($K::NAMES)->mapWithKeys(fn ($k) => [$k => __('campaign.names_' . $k)])->all(), 'v' => $s['names'], 'plain' => 1, 'help' => __('campaign.names_h')])
            @include('registers.partials.chips', ['k' => 'questions', 'q' => __('campaign.h_questions'), 'opts' => collect($K::QUESTIONS)->map(fn ($x, $k) => __('campaign.q_' . $k))->all(), 'v' => $Q->keys()->all(), 'plain' => 1, 'many' => 1, 'help' => __('campaign.h_questions_h')])
            <div data-f="ownq"><b>@lang('campaign.ownq')</b><div id="ownq_l" style="margin-top:6px">@foreach ($ownq as $i => $x){!! $lineq($i, $x) !!}@endforeach</div><div class="err" role="alert"></div><button type="button" class="btn btn-default cam-more" data-to="ownq_l" data-t="ownq_t"><i class="fas fa-plus" aria-hidden="true"></i> @lang('campaign.ownq_add')</button></div>
        </div>
        <div class="th-card"><h3>@lang('campaign.h_paper')</h3>
            @include('registers.partials.f', ['k' => 'slip_words', 'type' => 'area', 'rows' => 2, 'label' => __('campaign.f_slip_words'), 'v' => $s['slip_words'], 'max' => 300, 'help' => __('campaign.f_slip_words_h')])
            @include('registers.partials.f', ['k' => 'words', 'type' => 'area', 'rows' => 2, 'label' => __('campaign.f_words'), 'v' => $s['words'], 'max' => 600, 'help' => __('campaign.f_words_h')])
            @include('registers.partials.f', ['k' => 'ages', 'label' => __('campaign.f_ages'), 'v' => str_replace(',', ', ', $s['ages']), 'max' => 60, 'help' => __('campaign.f_ages_h')])
        </div>
        @include('theatre.partials.ask')
        <button type="submit" class="btn btn-success btn-lg th-save">{{ $c ? __('messages.save') : __('campaign.make') }}</button>
    </form>
    <template id="own_t">{!! $line('__i', []) !!}</template><template id="ownq_t">{!! $lineq('__i', []) !!}</template>
</section>
@include('registers.partials.js')
<script>
(function () {
    var n = 100, L = {!! json_encode(collect($K::UNITS)->map(fn ($u, $k) => $K::sugarLimits($k))) !!};
    // the ticks go as lists
    [].forEach.call(document.querySelectorAll('#cam_form input[name=questions]'), function (i) { i.name = 'questions[]'; });
    function rows() { [].forEach.call(document.querySelectorAll('.cam-row'), function (r) { var k = r.querySelector('.cam-kind').value; [].forEach.call(r.querySelectorAll('.cam-n'), function (i) { i.classList.toggle('cam-hide', k !== 'num'); }); [].forEach.call(r.querySelectorAll('.cam-c'), function (i) { i.classList.toggle('cam-hide', k !== 'choice'); }); }); }
    rows();
    document.addEventListener('click', function (e) {
        var m = e.target.closest('.cam-more'), l = e.target.closest('.cam-less');
        if (m) { var box = document.getElementById(m.dataset.to); box.insertAdjacentHTML('beforeend', document.getElementById(m.dataset.t).innerHTML.replace(/__i/g, ++n)); rows(); box.lastElementChild.querySelector('input:not([type=hidden])').focus(); }
        if (l) { l.closest('.cam-row').remove(); }
    });
    document.addEventListener('change', function (e) {
        if (e.target.matches('.cam-kind')) { rows(); }
        if (e.target.id === 'cam_unit') { document.querySelector('[name=sugar_fast]').value = L[e.target.value][0]; document.querySelector('[name=sugar_any]').value = L[e.target.value][1]; }
    });
    // "tests" is read by data-if under this name; sent as a list
    document.getElementById('cam_form').addEventListener('formdata', function (e) { var t = e.formData.getAll('tests'); e.formData.delete('tests'); t.forEach(function (v) { e.formData.append('tests[]', v); }); });
})();
</script>
@endsection
