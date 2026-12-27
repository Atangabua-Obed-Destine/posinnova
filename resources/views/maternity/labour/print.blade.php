{{--
    PosInnova labour ward: the partograph on paper (A4 landscape): the mother, the chart, every check with crossed-out
    ones struck through, the signatures. $w, $checks, $live, $business
--}}
@php
    $m = $w->mother;
    $pd = optional($m)->patientDetails;
    $age = optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : null;
    $alg = \App\Utils\ClinicAllergies::summary($pd);
@endphp
@include('medicine_chart.print_head', ['title' => __('labour.paper_title'), 'land' => false, 'back' => url('labour/' . $w->id),
    'sub' => $w->ref_no . ' · ' . __('labour.f_started_at') . ' ' . $w->started_at->format('d/m/Y H:i')])
    <style>
        .lb-bad { font-weight: bold; } tr.lb-struck td:not(.why) { text-decoration: line-through; color: #6b7280; }
        .lb-graph svg { width: 100%; height: auto; display: block; } .lb-strike { display: none; }
        .lb-graph { break-inside: avoid; margin: 6px 0 10px; }
        @@media screen and (max-width: 700px) { .lb-graph, .lb-scroll { overflow-x: auto; } .lb-graph svg { min-width: 760px; } .lb-scroll table { min-width: 700px; } }
    </style>
    <p style="margin:4px 0"><b style="font-size:14px">{{ optional($m)->name }}</b>
        {{ collect([optional($pd)->file_number, $age !== null ? __('vchecks.paper_age', ['n' => $age]) : null,
            $w->gravida || $w->para !== null ? __('labour.g_p', ['g' => $w->gravida ?? '?', 'p' => $w->para ?? '?']) : null,
            $w->gest_weeks ? __('labour.weeks', ['n' => $w->gest_weeks]) : null,
            $w->membranes_at ? __('labour.waters_broken', ['time' => $w->membranes_at->format('d/m H:i')]) : __('labour.waters_intact'),
            __('labour.doctor', ['name' => $w->doctor ? trim($w->doctor->user_full_name) : '—'])])->filter()->map(fn ($s) => ' · ' . $s)->implode('') }}</p>
    @if ($w->risks)<p style="margin:4px 0"><b>{{ __('labour.risks', ['what' => $w->risks]) }}</b></p>@endif
    @if ($cs_was = \App\Utils\CaesareanCare::previousWords($w->business_id, $w->contact_id, $w->started_at))<p style="margin:4px 0"><b>{{ $cs_was }}</b></p>@endif
    @if (\App\Utils\CaesareanCare::ready() && ($cs_c = \App\Caesarean::forBusiness($w->business_id)->where('labour_watch_id', $w->id)->whereNull('cancelled_at')->latest('id')->first()))<p style="margin:4px 0"><b>{{ __('caesar.name') }}</b> · {{ __('caesar.decided') }} {{ $cs_c->decided_at->format('d/m H:i') }} · {{ \App\Utils\CaesareanCare::why($cs_c) }}</p>@endif
    @if ($alg['list'])<div class="alg">{{ __('medchart.paper_allergy', ['list' => implode(', ', $alg['list'])]) }}</div>@endif
    @if ($w->status !== 'open')
        <p style="margin:4px 0"><b>@lang('labour.status_' . $w->status)</b> {{ optional($w->ended_at)->format('d/m/Y H:i') }} @if ($w->end_reason)— {{ $w->end_reason }}@endif</p>
    @endif
    <div class="lb-graph">@include('maternity.labour.partials.graph', ['paper' => true])</div>
    <p class="mute" style="margin:2px 0 8px">@lang('labour.chart_help') @lang('labour.ctx_key')</p>
    <div class="lb-scroll">@include('maternity.labour.partials.table', ['checks' => $checks, 'newest' => false, 'strike' => false, 'paper' => true])</div>
    <p class="mute" style="margin-top:8px">{{ __('labour.paper_printed', ['time' => now()->format('d/m/Y H:i'), 'name' => trim(auth()->user()->user_full_name)]) }}</p>
    <table style="margin-top:14px"><tr><td style="width:50%;height:56px">@lang('labour.paper_midwife')</td><td>@lang('labour.paper_doctor')</td></tr></table>
</body>
</html>
