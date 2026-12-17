@php
    $p = $a->patient;
    $pd = optional($p)->patientDetails;
    $days = [];
    for ($d = $from->copy()->startOfDay(); $d->lte($until); $d->addDay()) {
        $days[] = $d->copy();
    }
    $who = [];
    $ini = function ($u) use (&$who) {
        if (! $u) {
            return '';
        }
        $n = trim($u->user_full_name);
        $words = array_slice(array_values(array_filter(preg_split('/\s+/', $u->first_name . ' ' . $u->last_name))), 0, 3);
        $i = mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), $words)));
        while (isset($who[$i]) && $who[$i] !== $n) {
            $i .= "'"; // two people with the same initials
        }
        $who[$i] = $n;

        return $i;
    };
    $head_sub = __('medchart.paper_period', ['from' => $from->format('d/m/Y'), 'to' => $until->format('d/m/Y')]);
@endphp
@include('medicine_chart.print_head', ['title' => __('medchart.paper_chart'), 'land' => true, 'back' => url('admissions/' . $a->id) . '#adm_mar', 'sub' => $head_sub])
    <p style="margin:4px 0"><b style="font-size:14px">{{ optional($p)->name }}</b> · @lang('medchart.paper_file') {{ optional($pd)->file_number ?: '—' }} · {{ collect([optional($pd)->sex, optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->format('d/m/Y') : null, $a->ref_no, optional($a->ward)->name, $a->bed ? __('medchart.bed', ['bed' => $a->bed->bed_number]) : null])->filter()->implode(' · ') }}</p>
    @if ($allergy['list'])
        <div class="alg">{{ __('medchart.paper_allergy', ['list' => implode(', ', $allergy['list'])]) }}</div>
    @elseif ($allergy['status'] === 'none')
        <p class="mute">@lang('phealth.alg_none')</p>
    @endif
    <table>
        <thead><tr><th style="width:24%">@lang('medchart.drug')</th>@foreach ($days as $d)<th class="c">{{ $d->format('d/m') }}<br>{{ __('wardcare.day_n', ['n' => $first->diffInDays($d) + 1]) }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($meds as $m)
            @php
                $by = collect($doses[$m->id])->groupBy(fn ($x) => $x['due']->toDateString());
                $lo = $loose->where('ward_medicine_id', $m->id)->groupBy(fn ($r) => $r->administered_at->toDateString());
            @endphp
            <tr><td><b>{{ $m->drug_name }}</b> {{ collect([$m->dose, $m->route])->filter()->implode(' · ') }}
                    <div class="mute">{{ \App\Utils\MedicineChart::scheduleText($m) }}</div>
                    @if ($m->orderedBy)<div class="mute">{{ trim($m->orderedBy->user_full_name) }}</div>@endif
                    @if ($m->status === 'stopped')<div class="mute">{{ __('medchart.st_' . ($m->stop_reason ?: 'finished')) }} {{ optional($m->stopped_at)->format('d/m H:i') }}</div>@endif</td>
                @foreach ($days as $d)
                    <td class="c">
                        @foreach ($by[$d->toDateString()] ?? [] as $s)
                            @if ($s['state'] === 'given')
                                <div style="white-space:nowrap"><b>{{ $s['rec']->administered_at->format('H:i') }}</b> {{ $ini($s['rec']->administeredBy) }}</div>
                            @elseif ($s['state'] === 'not_given')
                                <div style="white-space:nowrap">{{ $s['due']->format('H:i') }} <b>✗</b> {{ $ini($s['rec']->administeredBy) }}</div>
                                <div class="mute" style="font-size:10px">{{ $s['rec']->reason ? __('medchart.r_' . $s['rec']->reason) : __('lang_v1.mar_' . $s['rec']->status) }}</div>
                            @else
                                <div class="mute">{{ $s['due']->format('H:i') }} {{ $s['state'] === 'none' ? '?' : '……' }}</div>
                            @endif
                        @endforeach
                        @foreach ($lo[$d->toDateString()] ?? [] as $r)
                            <div style="white-space:nowrap"><b>{{ $r->administered_at->format('H:i') }}</b> {{ $r->status === 'given' ? '' : '✗' }} {{ $ini($r->administeredBy) }}</div>
                        @endforeach
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($days) + 1 }}" class="c" style="padding:20px">@lang('medchart.none_yet')</td></tr>
        @endforelse
        {{-- recorded before the chart had hours --}}
        @foreach ($loose->whereNull('ward_medicine_id')->groupBy('drug_name') as $name => $rs)
            <tr><td><b>{{ $name }}</b> {{ $rs->first()->dose }}</td>
                @foreach ($days as $d)
                    <td class="c">@foreach ($rs->filter(fn ($r) => $r->administered_at->isSameDay($d)) as $r)<div><b>{{ $r->administered_at->format('H:i') }}</b> {{ $r->status === 'given' ? '' : '✗' }} {{ $ini($r->administeredBy) }}</div>@endforeach</td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
    <p class="mute" style="margin-top:8px">@if ($who)<b>@lang('medchart.paper_legend'):</b> {{ collect($who)->map(fn ($n, $i) => $i . ' = ' . $n)->implode(' · ') }} · @endif ✗ = @lang('medchart.not_given') · ? = @lang('medchart.nothing_recorded')</p>
    <table style="margin-top:14px"><tr><td style="width:50%;height:56px">@lang('medchart.paper_doctor')</td><td>@lang('medchart.paper_nurse')</td></tr></table>
</body>
</html>
