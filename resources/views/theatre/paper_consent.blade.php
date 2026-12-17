@include('medicine_chart.print_head', ['title' => __('theatre.p_consent'), 'sub' => optional($b->patient)->name . ' · ' . $b->ref_no, 'back' => url('theatre/' . $b->id), 'land' => false])
@php
    $pd = optional($b->patient)->patientDetails;
    $dots = str_repeat('.', 110);
@endphp
<div class="bar no-print"><a href="{{ url('theatre/' . $b->id . '/paper/consent?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pc p, .pc li { font-size: 13px; line-height: 1.55; margin: 6px 0; } .pc .bx { display: inline-block; width: 15px; height: 15px; border: 1.5px solid #111827; vertical-align: -3px; margin-right: 8px; } .pc td.s { height: 92px; }</style>
<div class="pc">
    <table style="margin:8px 0"><tbody>
        <tr><th style="width:24%">@lang('lang_v1.patient')</th><td><b>{{ optional($b->patient)->name }}</b> · {{ collect([optional($pd)->file_number, optional($pd)->sex ? __('emergency.sex_' . ($pd->sex === 'Other' ? 'U' : $pd->sex)) : null, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null])->filter()->implode(' · ') }}</td></tr>
        @if ($b->diagnosis)<tr><th>@lang('theatre.diagnosis')</th><td>{{ $b->diagnosis }}</td></tr>@endif
        <tr><th>@lang('theatre.operation')</th><td><b>{{ $b->procedure_name }}{{ $b->side && $b->side !== 'none' ? ' · ' . mb_strtoupper(__('theatre.side_' . $b->side)) : '' }}</b> · {{ $b->scheduled_at->format('d/m/Y') }}</td></tr>
        <tr><th>@lang('theatre.surgeon')</th><td>{{ trim((string) optional($b->surgeon)->user_full_name) ?: $dots }}</td></tr>
        <tr><th>@lang('theatre.anaesthesia')</th><td>{{ $b->anaesthesia ? __('theatre.an_' . $b->anaesthesia) : $dots }}</td></tr>
    </tbody></table>
    <p>@lang('theatre.p_consent_1') {{ str_repeat('.', 100) }}</p>
    <p>@lang('theatre.p_consent_2')</p>
    <p>@lang('theatre.p_consent_3')</p>
    <ol>
        <li>{{ __('theatre.p_consent_l1', ['op' => $b->procedure_name]) }}</li>
        <li>@lang('theatre.p_consent_l2')</li>
        <li>@lang('theatre.p_consent_l3')<br>{{ $dots }}<br>{{ $dots }}</li>
        <li>@lang('theatre.p_consent_l4')</li>
        <li>@lang('theatre.p_consent_l5')</li>
        <li>@lang('theatre.p_consent_l6')</li>
    </ol>
    <p>@lang('theatre.p_consent_4')</p>
    <p><span class="bx"></span><b>@lang('theatre.p_consent_yes')</b></p>
    <p style="padding-left:24px">@lang('theatre.p_consent_blood')</p>
    <p><span class="bx"></span><b>@lang('theatre.p_consent_no')</b></p>
    <p>@lang('theatre.p_place')</p>
    <table style="margin-top:10px"><thead><tr><th></th><th style="width:29%">@lang('theatre.p_sign_person')</th><th style="width:29%">@lang('theatre.p_sign_doctor')</th><th style="width:29%">@lang('theatre.p_sign_witness')</th></tr></thead><tbody>
        <tr><th>@lang('theatre.p_name')</th><td class="box"></td><td></td><td></td></tr>
        <tr><th>@lang('theatre.p_relation')</th><td class="box"></td><td></td><td></td></tr>
        <tr><th>@lang('theatre.p_sign')</th><td class="s"></td><td></td><td></td></tr>
        <tr><th>@lang('theatre.p_date')</th><td class="box"></td><td></td><td></td></tr>
    </tbody></table>
</div>
</body></html>
