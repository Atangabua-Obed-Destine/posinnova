@extends('layouts.app')
@section('title', __('hdocs.t_' . $type))

@section('content')
@include('theatre.partials.style')
@php
    $I = \App\Utils\InjuryCases::class; $R = \App\Utils\Registers::class; $one = $type === 'injury_certificate';
    $w = fn ($pre, $l) => collect($l)->mapWithKeys(fn ($k) => [$k => __('reg.' . $pre . $k)])->all();
    $rows = array_values((array) ($v['injuries'] ?? []));
    $opt = fn ($pre, $l, $sel) => '<option value="">' . e(__('reg.ih_' . rtrim($pre, '_'))) . '</option>' . collect($l)->map(fn ($k) => '<option value="' . $k . '"' . ($sel === $k ? ' selected' : '') . '>' . e(__('reg.' . $pre . $k)) . '</option>')->implode('');
    $line = fn ($i, $x) => '<div class="rg-inj"><select name="inj[' . $i . '][part]" class="form-control" aria-label="' . e(__('reg.ih_pt')) . '">' . $opt('pt_', $I::PARTS, $x['part'] ?? null) . '</select><select name="inj[' . $i . '][side]" class="form-control" aria-label="' . e(__('reg.ih_side')) . '">' . $opt('side_', $I::SIDES, $x['side'] ?? null) . '</select><select name="inj[' . $i . '][kind]" class="form-control" aria-label="' . e(__('reg.ih_in')) . '">' . $opt('in_', $I::KINDS, $x['kind'] ?? null) . '</select><input name="inj[' . $i . '][size]" class="form-control" maxlength="40" placeholder="' . e(__('reg.ih_size')) . '" aria-label="' . e(__('reg.ih_size')) . '" value="' . e($x['size'] ?? '') . '"><input name="inj[' . $i . '][note]" class="form-control n" maxlength="250" placeholder="' . e(__('reg.ih_note')) . '" aria-label="' . e(__('reg.ih_note')) . '" value="' . e($x['note'] ?? '') . '"><button type="button" class="btn btn-default rg-less" aria-label="' . e(__('reg.ih_less')) . '">&times;</button></div>';
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('hdocs.t_' . $type) }} <small>{{ $c->number }}</small></h1></section>
<section class="content th-page" style="max-width:980px">
    <form class="th-form" id="inj_paper" autocomplete="off" data-url="{{ url('registers/accidents/' . $c->id . '/certificate') }}">
        <input type="hidden" name="type" value="{{ $type }}"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card"><div class="mc-who" style="margin:0"><b>{{ optional($c->patient)->name }}</b> <span class="mc-mute">{{ $R::line($c->patient, false) }}</span><div style="margin-top:4px">{{ __('reg.ca_' . $c->cause) }}{{ $c->happened_on ? ' · ' . $c->happened_on->format('d/m/Y') . ($c->happened_time ? ' ' . $c->happened_time : '') : '' }}{{ $c->happened_where ? ' · ' . $c->happened_where : '' }}</div></div>
            @if (! empty(optional($c->patient->patientDetails)->is_unidentified))<p class="mc-red"><b>@lang('reg.unknown_person')</b></p>@endif</div>
        <div class="th-card"><h3><span class="th-dot on">1</span> @lang('reg.p_head')</h3><div class="row" style="margin-top:8px">
            <div class="col-sm-6">@include('registers.partials.f', ['k' => 'examined_at', 'type' => 'datetime-local', 'label' => __('reg.f_examined_at'), 'v' => str_replace(' ', 'T', (string) ($v['examined_at'] ?? '')), 'need' => 1])</div>
            <div class="col-sm-6">@include('registers.partials.f', ['k' => 'shown_id', 'label' => __('reg.f_shown_id'), 'v' => $v['shown_id'] ?? '', 'max' => 80, 'hint' => __('reg.ph_id'), 'help' => __('reg.shown_id_h')])</div>
            <div class="col-sm-12">@include('registers.partials.chips', ['k' => 'asked_by', 'q' => __('reg.q_asked_by'), 'opts' => $w('ha_', $I::ASKED), 'v' => $v['asked_by'] ?? 'patient', 'need' => 1])
                <div data-if="asked_by=police|court|insurer" style="display:none">@include('registers.partials.f', ['k' => 'requisition', 'label' => __('reg.f_requisition'), 'v' => $v['requisition'] ?? '', 'hint' => __('reg.ph_requisition')])</div></div>
            <div class="col-sm-7">@include('registers.partials.f', ['k' => 'doctor_title', 'label' => __('reg.f_doctor_title'), 'v' => $v['doctor_title'] ?? '', 'max' => 120, 'hint' => __('reg.ph_title')])</div>
            <div class="col-sm-5">@include('registers.partials.f', ['k' => 'doctor_no', 'label' => __('reg.f_doctor_no'), 'v' => $v['doctor_no'] ?? '', 'max' => 40, 'help' => __('reg.kept_next')])</div></div></div>
        @if ($one)
            <div class="th-card"><h3><span class="th-dot on">2</span> @lang('reg.p_said')</h3><div style="margin-top:8px">
                @include('registers.partials.f', ['k' => 'said', 'type' => 'area', 'label' => __('reg.f_said'), 'v' => $v['said'] ?? '', 'max' => 3000, 'need' => 1, 'help' => __('reg.said_h')])
                @include('registers.partials.f', ['k' => 'complaints', 'type' => 'area', 'rows' => 2, 'label' => __('reg.f_complaints'), 'v' => $v['complaints'] ?? '', 'hint' => __('reg.ph_complaints')])</div></div>
            <div class="th-card"><h3><span class="th-dot on">3</span> @lang('reg.p_seen')</h3><p class="mc-mute">@lang('reg.seen_h')</p>
                @include('registers.partials.f', ['k' => 'general', 'type' => 'area', 'rows' => 2, 'label' => __('reg.f_general'), 'v' => $v['general'] ?? '', 'hint' => __('reg.ph_general')])
                <label>@lang('reg.injuries')</label>
                <div data-f="inj"><div class="err" role="alert" style="margin-bottom:6px"></div><div id="inj_rows">@foreach ($rows ?: [[]] as $i => $x){!! $line($i, $x) !!}@endforeach</div></div>
                <p><button type="button" class="btn btn-default" id="inj_more"><i class="fas fa-plus" aria-hidden="true"></i> @lang('reg.one_more')</button> <label style="font-weight:400;margin-left:12px"><input type="checkbox" name="no_injury" value="1" style="width:18px;height:18px;vertical-align:-4px" {{ ! empty($v['no_injury']) ? 'checked' : '' }}> @lang('reg.no_injury')</label></p>
                <div class="row" style="margin-top:10px"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'tests', 'type' => 'area', 'label' => __('reg.f_tests'), 'v' => $v['tests'] ?? '', 'hint' => __('reg.ph_tests')])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'care', 'type' => 'area', 'label' => __('reg.f_care_given'), 'v' => $v['care'] ?? '', 'hint' => __('reg.ph_care')])</div></div></div>
            <div class="th-card"><h3><span class="th-dot on">4</span> @lang('reg.p_itt')</h3><p class="mc-mute">@lang('reg.itt_h')</p>
                @include('registers.partials.f', ['k' => 'cannot', 'type' => 'area', 'rows' => 2, 'label' => __('reg.f_cannot'), 'v' => $v['cannot'] ?? '', 'hint' => __('reg.ph_cannot')])
                @include('registers.partials.chips', ['k' => 'itt', 'q' => __('reg.q_itt'), 'opts' => ['days' => __('reg.itt_days'), 'none' => __('reg.itt_none'), 'later' => __('reg.itt_later')], 'v' => $v['itt'] ?? null, 'need' => 1])
                <div data-if="itt=days" style="display:none"><div class="row"><div class="col-sm-4">@include('registers.partials.f', ['k' => 'itt_days', 'type' => 'number', 'label' => __('reg.f_itt_days'), 'v' => $v['itt_days'] ?? '', 'max' => 3])</div><div class="col-sm-8">@if ($bed)<p class="th-tag run" style="margin-top:26px">{{ trans_choice('reg.bed_so_far', $bed, ['n' => $bed]) }}</p>@endif</div></div>
                    <details><summary>@lang('reg.itt_guide')</summary><p class="mc-mute">@lang('reg.itt_guide_h')</p><table class="th-tbl"><tbody>@foreach (array_chunk($I::ITT, 2, true) as $two)<tr>@foreach ($two as $k => $n)<td>{{ __('reg.g_' . $k) }}</td><td style="white-space:nowrap"><b>{{ $n }}</b></td>@endforeach</tr>@endforeach</tbody></table><p class="mc-mute">@lang('reg.itt_law')</p></details></div>
                <div data-if="itt=later" style="display:none">@include('registers.partials.f', ['k' => 'itt_again', 'type' => 'date', 'label' => __('reg.f_itt_again'), 'v' => $v['itt_again'] ?? ''])</div>
                <label style="font-weight:400"><input type="checkbox" name="reserve" value="1" style="width:18px;height:18px;vertical-align:-4px" {{ ! empty($v['reserve']) ? 'checked' : '' }}> @lang('reg.reserve')</label></div>
        @else
            <div class="th-card"><h3><span class="th-dot on">2</span> @lang('reg.p_healed')</h3><div class="row" style="margin-top:8px"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'first_no', 'label' => __('reg.f_first_no'), 'v' => $v['first_no'] ?? '', 'max' => 60])</div><div class="col-sm-4">@include('registers.partials.f', ['k' => 'first_on', 'type' => 'date', 'label' => __('reg.f_first_on'), 'v' => $v['first_on'] ?? ''])</div></div>
                @include('registers.partials.f', ['k' => 'state', 'type' => 'area', 'rows' => 4, 'label' => __('reg.f_state'), 'v' => $v['state'] ?? '', 'max' => 3000, 'need' => 1, 'hint' => __('reg.ph_state')])
                @include('registers.partials.chips', ['k' => 'healed', 'q' => __('reg.q_healed'), 'opts' => ['clean' => __('reg.he_clean'), 'marks' => __('reg.he_marks'), 'not_yet' => __('reg.he_not_yet')], 'v' => $v['healed'] ?? null, 'need' => 1])
                <div data-if="healed=clean|marks" style="display:none">@include('registers.partials.f', ['k' => 'healed_on', 'type' => 'date', 'label' => __('reg.f_healed_on'), 'v' => $v['healed_on'] ?? '', 'upto' => today()->toDateString()])</div>
                <div data-if="healed=marks" style="display:none">@include('registers.partials.f', ['k' => 'marks', 'type' => 'area', 'label' => __('reg.f_marks'), 'v' => $v['marks'] ?? '', 'hint' => __('reg.ph_marks')])@include('registers.partials.f', ['k' => 'loss', 'type' => 'number', 'label' => __('reg.f_loss'), 'v' => $v['loss'] ?? '', 'max' => 3, 'help' => __('reg.loss_h')])</div>
                @include('registers.partials.f', ['k' => 'itt_total', 'type' => 'number', 'label' => __('reg.f_itt_total'), 'v' => $v['itt_total'] ?? '', 'max' => 3])</div>
        @endif
        <div class="th-card"><p class="mc-mute" style="margin-top:0"><i class="fas fa-balance-scale" aria-hidden="true"></i> @lang('reg.law_note')</p>
            @if ($fee > 0)<p>{{ __('reg.fee_is') }} <b class="display_currency" data-currency_symbol="true">{{ $fee }}</b>. @lang('reg.fee_police') <label style="font-weight:400;margin-left:8px"><input type="checkbox" name="free" value="1" style="width:18px;height:18px;vertical-align:-4px"> @lang('reg.fee_free')</label></p>@endif</div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save">@lang('reg.issue')</button><a href="{{ url('registers/accidents/' . $c->id) }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
    </form>
    @if ($one)<template id="inj_tpl">{!! $line('__i', []) !!}</template>@endif
</section>
@include('registers.partials.js')
@if ($one)<script>
(function () {
    var n = {{ max(1, count($rows)) }}, box = document.getElementById('inj_rows');
    document.getElementById('inj_more').addEventListener('click', function () { var d = document.createElement('div'); d.innerHTML = document.getElementById('inj_tpl').innerHTML.split('__i').join(n++); box.appendChild(d.firstElementChild); box.lastElementChild.querySelector('select').focus(); });
    box.addEventListener('click', function (e) { var b = e.target.closest('.rg-less'); if (!b) { return; } if (box.children.length > 1) { b.parentNode.remove(); } else { [].forEach.call(box.querySelectorAll('select,input'), function (i) { i.value = ''; }); } });
})();
</script>@endif
@endsection
