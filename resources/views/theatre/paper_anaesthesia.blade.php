{{-- the anaesthetist's visit, for the file. $v, $on (the booking or the request) --}}
@include('medicine_chart.print_head', ['title' => __('oppre.visit'), 'sub' => $v->done_at->format('d/m/Y H:i'), 'back' => $v->theatre_booking_id ? url('theatre/' . $v->theatre_booking_id) : url('theatre/before'), 'land' => false])
@php
    $P = \App\Utils\SurgeryPlan::class;
    $a = $v->answers;
    $pd = optional($v->patient)->patientDetails;
    $yn = fn ($k) => isset($a[$k]) ? __('theatre.a_' . $a[$k]) : '—';
    $al = \App\Utils\ClinicAllergies::summary($pd);
    $signs = (object) ($a + array_fill_keys(array_keys(\App\Utils\TheatreSafety::VITALS), null));
    $rows = [
        [__('oppre.ill'), $P::illnesses($v)],
        [__('oppre.before'), __('oppre.before_' . $a['before']) . (! empty($a['before_words']) && $a['before'] === 'problem' ? ': ' . $a['before_words'] : '')],
        [__('oppre.family'), $yn('family')],
        [__('oppre.pregnant'), ! isset($a['pregnant']) ? null : ($a['pregnant'] === 'maybe' ? __('oppre.maybe') : $yn('pregnant'))],
        [__('oppre.smoke') . ' / ' . __('oppre.alcohol'), isset($a['smoke']) || isset($a['alcohol']) ? $yn('smoke') . ' / ' . $yn('alcohol') : null],
        [__('oppre.medicines'), $a['medicines'] ?? null],
        [__('oppre.weight') . ' / ' . __('oppre.height'), isset($a['weight']) || isset($a['height']) ? ($a['weight'] ?? '—') . ' / ' . ($a['height'] ?? '—') : null],
        [__('oppre.last_signs'), trim(\App\Utils\WardCare::vitalsLine($signs) . (! empty($a['temperature']) && ! str_contains(\App\Utils\WardCare::vitalsLine($signs), '°') ? ' · ' . $a['temperature'] . ' °C' : ''), ' ·') ?: null],
        [__('oppre.chest'), isset($a['chest']) ? __('oppre.chest_' . $a['chest']) . (! empty($a['chest_words']) ? ': ' . $a['chest_words'] : '') : ($a['chest_words'] ?? null)],
        [__('oppre.airway'), collect([isset($a['mallampati']) ? 'Mallampati ' . $a['mallampati'] : null, isset($a['mouth']) ? __('oppre.mouth') . ': ' . __('oppre.mouth_' . $a['mouth']) : null, isset($a['neck']) ? __('oppre.neck') . ': ' . __('oppre.neck_' . $a['neck']) : null, isset($a['teeth']) ? __('oppre.teeth') . ': ' . __('oppre.teeth_' . $a['teeth']) : null, $v->difficult ? __('oppre.w_difficult') : null])->filter()->implode(' · ') ?: null],
        [__('oppre.tests'), $a['tests'] ?? null],
        ['ASA', $v->asa . ' · ' . __('oppre.asa_' . $v->asa)],
        [__('theatre.anaesthesia'), __('theatre.an_' . $v->anaesthesia)],
        [__('oppre.fast'), $v->no_food === null ? null : __('oppre.fast_h', ['food' => $v->no_food, 'water' => $v->no_water])],
        [__('theatre.blood_units'), $v->blood_units ?: null],
        [__('oppre.medicines_note'), $v->medicines_note],
        [__('oppre.orders'), $v->orders],
        [__('oppre.decision'), __('oppre.d_' . $v->decision) . ($v->decision_note ? ': ' . $v->decision_note : '') . ($v->cond_done_at ? ' (' . __('oppre.cond_done', ['name' => trim((string) optional($v->condBy)->user_full_name), 'time' => $v->cond_done_at->format('d/m/Y H:i')]) . ')' : '')],
        [__('theatre.why_was'), $v->why_anyway],
    ];
@endphp
<div class="bar no-print"><a href="{{ url('theatre/anaesthesia/' . $v->id . '/paper?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pa td, .pa th { padding: 6px 9px; font-size: 13px; }</style>
@if ($al['list'])<div class="alg">{{ __('phealth.alg_title') }}: {{ implode(', ', $al['list']) }}</div>@endif
<table class="pa"><tbody>
    <tr><th style="width:30%">@lang('lang_v1.patient')</th><td><b>{{ optional($v->patient)->name }}</b> {{ collect([optional($pd)->file_number, optional($pd)->sex, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null])->filter()->implode(' · ') }}</td></tr>
    @if ($on)<tr><th>@lang('theatre.operation')</th><td><b>{{ $on->procedure_name }}</b>{{ $on->side && $on->side !== 'none' ? ' · ' . __('theatre.side_' . $on->side) : '' }}{{ $on->scheduled_at ? ' · ' . $on->scheduled_at->format('d/m/Y H:i') : '' }}</td></tr>@endif
    @foreach ($rows as [$k, $x])@if ($x !== null && $x !== '')<tr><th>{{ $k }}</th><td style="white-space:pre-line">{{ $x }}</td></tr>@endif @endforeach
    <tr><th>@lang('oppre.p_sign')</th><td style="height:60px">{{ trim((string) optional($v->by)->user_full_name) }}</td></tr>
</tbody></table>
</body></html>
