@php $head_sub = (optional($ward)->name ?: __('medchart.all_wards')) . ' · ' . now()->format('d/m/Y H:i') . ' → ' . now()->addHours(12)->format('d/m H:i'); @endphp
@include('medicine_chart.print_head', ['title' => __('medchart.paper_round'), 'sub' => $head_sub, 'back' => url('medicine-round')])
    <p class="mute">@lang('medchart.paper_note')</p>
    <table>
        <thead><tr><th style="width:42px">@lang('medchart.col_due')</th><th>@lang('medchart.drug')</th><th style="width:70px">@lang('medchart.paper_time')</th><th style="width:100px">@lang('medchart.paper_sign')</th><th style="width:150px">@lang('medchart.paper_why')</th></tr></thead>
        @forelse ($board as $p)
            @php
                $a = $p['adm'];
                $pd = optional($a->patient)->patientDetails;
                $alg = \App\Utils\ClinicAllergies::parse(optional($pd)->known_allergies);
                $say = fn ($m) => \App\Utils\MedicineChart::doseLine($m);
            @endphp
            @continue (! $p['now'] && ! $p['next'] && ! $p['prn'] && ! $p['unset'])
            <tbody>
                <tr><td colspan="5" style="background:#f9fafb"><b>{{ $a->bed ? __('medchart.bed', ['bed' => $a->bed->bed_number]) . ' · ' : '' }}{{ optional($a->patient)->name }}</b> {{ optional($pd)->file_number }} {{ $ward ? '' : '· ' . optional($a->ward)->name }}
                    @if ($alg)<b style="color:#b42318">· {{ __('medchart.paper_allergy', ['list' => implode(', ', $alg)]) }}</b>@endif</td></tr>
                @foreach (array_merge($p['now'], $p['next']) as $d)
                    <tr><td class="c"><b>{{ $d['due']->format('H:i') }}</b></td><td><b>{{ $d['m']->drug_name }}</b> {{ $say($d['m']) }}@if ($d['m']->instructions)<br><span class="mute">{{ \App\Utils\ClinicOptions::readAs('rx_instruction', $d['m']->instructions) }}</span>@endif</td><td class="box"></td><td></td><td></td></tr>
                @endforeach
                @foreach ($p['prn'] as $m)
                    <tr><td class="c mute">…</td><td><b>{{ $m->drug_name }}</b> {{ $say($m) }}<br><span class="mute">{{ \App\Utils\MedicineChart::scheduleText($m) }} · {{ $m->last_at ? __('medchart.last_given', ['time' => $m->last_at->format('d/m H:i')]) : __('medchart.never_given') }}</span></td><td class="box"></td><td></td><td></td></tr>
                @endforeach
                @foreach ($p['unset'] as $m)
                    <tr><td class="c">?</td><td><b>{{ $m->drug_name }}</b> {{ $m->dose }}<br><span class="mute">@lang('medchart.to_complete'): {{ $m->frequency ?: __('medchart.no_frequency') }}</span></td><td class="box"></td><td></td><td></td></tr>
                @endforeach
            </tbody>
        @empty
            <tbody><tr><td colspan="5" class="c" style="padding:20px">@lang('medchart.nothing_next')</td></tr></tbody>
        @endforelse
    </table>
</body>
</html>
