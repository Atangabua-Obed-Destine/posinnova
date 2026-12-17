@include('medicine_chart.print_head', ['title' => __('theatre.p_check'), 'sub' => optional($b->patient)->name . ' · ' . $b->ref_no, 'back' => url('theatre/' . $b->id), 'land' => false])
@php
    $S = \App\Utils\TheatreSafety::class;
    $pd = optional($b->patient)->patientDetails;
    $alg = \App\Utils\ClinicAllergies::summary($pd)['list'];
    $who = fn ($u) => trim((string) optional($u)->user_full_name);
@endphp
<style>.ck td { font-size: 11.5px; padding: 3px 6px; } .ck .an { white-space: nowrap; } .ck .bx { display: inline-block; width: 12px; height: 12px; border: 1.3px solid #111827; vertical-align: -2px; margin: 0 4px 0 10px; text-align: center; line-height: 11px; font-size: 11px; font-weight: bold; } .ck th.s { font-size: 13px; background: #e5e7eb; }</style>
@if ($alg)<div class="alg">{{ __('theatre.p_allergy', ['list' => implode(', ', $alg)]) }}</div>@endif
<table style="margin-bottom:8px"><tbody><tr>
    <td><b>{{ optional($b->patient)->name }}</b><br>{{ collect([optional($pd)->file_number, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null, $facts['blood_group']])->filter()->implode(' · ') }}</td>
    <td><b>{{ $b->procedure_name }}{{ $b->side && $b->side !== 'none' ? ' · ' . mb_strtoupper(__('theatre.side_' . $b->side)) : '' }}</b><br>{{ collect([$b->scheduled_at->format('d/m/Y H:i'), $b->room, $b->diagnosis])->filter()->implode(' · ') }}</td>
    <td>@lang('theatre.surgeon'): {{ $who($b->surgeon) ?: '................' }}<br>@lang('theatre.anaesthetist'): {{ $who($b->anaesthetist) ?: '................' }}</td>
</tr></tbody></table>
<p style="margin:6px 0"><b>@lang('theatre.consent'):</b> {{ $b->consent_by ? __('theatre.c_' . $b->consent_by) . ($b->consent_name ? ', ' . $b->consent_name : '') . ' · ' . optional($b->consent_at)->format('d/m/Y H:i') : '........................................................' }}</p>
<table class="ck">
    @foreach ($S::STEPS as $s)
        @php $c = $checks[$s] ?? null; @endphp
        <tbody style="break-inside:avoid">
            <tr><th class="s" colspan="2">{{ __('theatre.s_' . $s) }} <span style="font-weight:normal;float:right">{{ $c ? ($c->skipped ? __('theatre.not_filled') . ' · ' : '') . $who($c->by) . ' · ' . $c->done_at->format('d/m H:i') : __('theatre.p_name') . ' ....................  ' . __('theatre.time') . ' ..........' }}</span></th></tr>
            @if ($c && $c->skipped)
                <tr><td colspan="2"><b>@lang('theatre.why_was')</b> {{ $c->why_anyway }}</td></tr>
            @else
                @foreach ($S::items($b, $s) as $item => [$choices, $critical])
                    @php $v = $c ? ($c->answers[$item] ?? null) : null; @endphp
                    <tr><td>{{ __('theatre.i_' . $s . '_' . $item, ['n' => $b->blood_units]) }}{{ $c && ! empty($c->notes[$item]) ? ' · ' . $c->notes[$item] : '' }}</td><td class="an" style="width:34%">@foreach ($choices as $a)<span class="bx">{{ $v === $a ? 'x' : '' }}</span>{{ __('theatre.a_' . $a) }}@endforeach</td></tr>
                @endforeach
                @if ($c && $c->why_anyway)<tr><td colspan="2"><b>@lang('theatre.why_was')</b> {{ $c->why_anyway }}</td></tr>@endif
            @endif
        </tbody>
    @endforeach
</table>
@if ($checks->isEmpty())<p class="mute">@lang('theatre.p_check_note')</p>@endif
</body></html>
