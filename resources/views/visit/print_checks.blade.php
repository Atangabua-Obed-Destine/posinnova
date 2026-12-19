{{--
    PosInnova hospital: the observation chart of a visit on paper (App\Utils\VisitChecks). Every check since arrival,
    oldest first, danger signs marked "!" (they stay readable on a black-and-white printer), crossed-out checks shown
    struck through with the reason, and empty rows to go on by hand. $visit, $checks, $blank, $allergy, $business
--}}
@php
    $VC = \App\Utils\VisitChecks::class;
    $p = $visit->patient;
    $pd = optional($p)->patientDetails;
    $age = $VC::age(optional($pd)->date_of_birth);
    $lim = $VC::limits($age);
    $em = $visit->type === 'emergency';
    $n = fn ($v) => $v === null ? null : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    $who = [];
    $ini = function ($u) use (&$who) {
        if (! $u) {
            return '';
        }
        $nm = trim($u->user_full_name);
        $i = mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice(array_values(array_filter(preg_split('/\s+/', $u->first_name . ' ' . $u->last_name))), 0, 3))));
        while (isset($who[$i]) && $who[$i] !== $nm) {
            $i .= "'"; // two people with the same initials
        }
        $who[$i] = $nm;

        return $i;
    };
    $live = $checks->whereNull('struck_at')->values();
    $prev = [];
    foreach ($live as $i => $c) {
        $prev[spl_object_id($c)] = $i > 0 ? $live[$i - 1] : null;
    }
    $start = $visit->checked_in_at ?: optional($checks->first())->observed_at ?: $visit->created_at;
    $oneDay = $checks->every(fn ($c) => $c->observed_at && $start && $c->observed_at->isSameDay($start));
    $every = $visit->check_every_min ? $VC::everyLabel((int) $visit->check_every_min) : null;
    $mark = fn ($bad, $k) => isset($bad[$k]) ? ' class="c bad"' : ' class="c"';
    $sub = collect([
        $start ? __('vchecks.paper_arrived', ['time' => $start->format('d/m/Y H:i')]) : null,
        $visit->ref_no,
    ])->filter()->implode(' · ');
@endphp
@include('medicine_chart.print_head', ['title' => $em ? __('vchecks.paper_title_em') : __('vchecks.paper_title'), 'land' => false,
    'back' => action([\App\Http\Controllers\VisitController::class, 'show'], [$visit->id]), 'sub' => $sub])
    <style>
        td.bad { font-weight: 800; background: #fde8e7; } .bad-mark { color: #b42318; }
        tr.struck td:not(.why) { text-decoration: line-through; color: #6b7280; } tr.struck td.bad { background: none; font-weight: normal; } tr.struck td.why { color: #374151; }
        @@media screen and (max-width: 700px) { .vp-scroll { overflow-x: auto; -webkit-overflow-scrolling: touch; } .vp-scroll > table { min-width: 660px; } }
        tr.day th { text-align: left; background: #e5e7eb; } .worry { color: #b42318; font-weight: bold; } .hand td { height: 26px; }
    </style>
    <p style="margin:4px 0"><b style="font-size:14px">{{ optional($p)->name }}</b> · @lang('medchart.paper_file') {{ optional($pd)->file_number ?: '—' }}
        · {{ collect([in_array(optional($pd)->sex, ['M', 'F'], true) ? __('vchecks.paper_sex_' . $pd->sex) : optional($pd)->sex, optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->format('d/m/Y') . ($age !== null ? ' (' . __('vchecks.paper_age', ['n' => $age]) . ')' : '') : null])->filter()->implode(' · ') }}</p>
    @if ($em || $visit->chief_complaint || $visit->doctor)
        <p style="margin:4px 0">
            @if ($em && $visit->triage_level)<b>@lang('emergency.triage'):</b> {{ \App\Utils\ClinicEmergency::label($visit->triage_level) }} · @endif
            @if ($visit->chief_complaint)<b>@lang('emergency.col_complaint'):</b> {{ $visit->chief_complaint }} · @endif
            @if ($visit->arrival_mode){{ __('emergency.arrival_' . $visit->arrival_mode) }} · @endif
            <b>@lang('emergency.col_doctor'):</b> {{ trim(optional($visit->doctor)->user_full_name) ?: '—' }}
            @if ($every) · <b>{{ __('vchecks.every_set', ['every' => $every]) }}</b>@endif
        </p>
    @endif
    @if ($allergy['list'])
        <div class="alg">{{ __('medchart.paper_allergy', ['list' => implode(', ', $allergy['list'])]) }}</div>
    @elseif ($allergy['status'] === 'none')
        <p class="mute">@lang('phealth.alg_none')</p>
    @endif
    <div class="vp-scroll"><table>
        <thead><tr>
            <th class="c" style="width:58px">@lang('vchecks.col_time')</th><th class="c">@lang('vchecks.col_bp')</th><th class="c">@lang('vchecks.col_pulse')</th>
            <th class="c">SpO₂ %</th><th class="c">@lang('vchecks.col_rr')</th><th class="c">@lang('vchecks.col_temp') °C</th><th class="c">@lang('vchecks.col_coma')</th>
            <th>@lang('vchecks.col_note')</th><th class="c" style="width:40px">@lang('vchecks.col_by')</th>
        </tr></thead>
        <tbody>
        @php $day = null; @endphp
        @forelse ($checks as $c)
            @php
                $bad = $c->struck_at ? [] : $VC::signs($c, $age);
                $wor = $c->struck_at ? [] : $VC::worries($c, $prev[spl_object_id($c)] ?? null, $age);
                $cs = $c->coma ? \App\Utils\ComaScore::short($c->coma) : '';
                $note = collect([$c->weight ? $n($c->weight) . ' kg' : null, $c->height ? $n($c->height) . ' cm' : null, $c->note])->filter()->implode(' · ');
                $bang = fn ($k, $v) => $v . (isset($bad[$k]) ? ' <span class="bad-mark">!</span>' : '');
            @endphp
            @if (! $oneDay && $c->observed_at && $c->observed_at->toDateString() !== $day)
                @php $day = $c->observed_at->toDateString(); @endphp
                <tr class="day"><th colspan="9">{{ $c->observed_at->translatedFormat('l d/m/Y') }}</th></tr>
            @endif
            <tr class="{{ $c->struck_at ? 'struck' : '' }}">
                <td class="c"><b>{{ optional($c->observed_at)->format('H:i') }}</b></td>
                <td{!! $mark($bad, 'bp') !!}>{!! $c->bp_systolic ? $bang('bp', e($c->bp_systolic . '/' . $c->bp_diastolic)) : '' !!}</td>
                <td{!! $mark($bad, 'pulse') !!}>{!! $c->pulse ? $bang('pulse', e($c->pulse)) : '' !!}</td>
                <td{!! $mark($bad, 'spo2') !!}>{!! $c->spo2 ? $bang('spo2', e($c->spo2)) : '' !!}</td>
                <td{!! $mark($bad, 'rr') !!}>{!! $c->resp_rate ? $bang('rr', e($c->resp_rate)) : '' !!}</td>
                <td{!! $mark($bad, 'temp') !!}>{!! $c->temperature !== null ? $bang('temp', e($n($c->temperature))) : '' !!}</td>
                <td class="c">{{ $cs }}</td>
                <td style="font-size:11px" class="{{ $c->struck_at ? 'why' : '' }}">@if ($c->struck_at && $note)<s>{{ $note }}</s>@else{{ $note }}@endif
                    @if ($wor)<div class="worry">{{ __('vchecks.paper_warning', ['what' => implode(' · ', $wor)]) }}</div>@endif
                    @if ($c->struck_at)<div>{{ __('vchecks.struck', ['name' => trim(optional($c->struckBy)->user_full_name), 'time' => $c->struck_at->format('d/m H:i'), 'reason' => $c->struck_reason]) }}</div>@endif
                </td>
                <td class="c">{{ $ini($c->recordedBy) }}</td>
            </tr>
        @empty
            <tr><td colspan="9" class="mute">@lang('vchecks.paper_none')</td></tr>
        @endforelse
        @if ($blank)
            <tr class="day"><th colspan="9">@lang('vchecks.paper_by_hand')</th></tr>
            @for ($i = 0; $i < $blank; $i++)
                <tr class="hand"><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
            @endfor
        @endif
        </tbody>
    </table></div>
    <p class="mute" style="margin-top:8px"><b>!</b> = {{ __('vchecks.paper_danger', ['age' => $age !== null ? __('vchecks.paper_age', ['n' => $age]) : __('vchecks.paper_adult'),
        'p1' => $lim['pulse'][0], 'p2' => $lim['pulse'][1], 'r1' => $lim['rr'][0], 'r2' => $lim['rr'][1], 'sbp' => $lim['sbp']]) }}
        @if ($who)<br><b>@lang('medchart.paper_legend'):</b> {{ collect($who)->map(fn ($nm, $i) => $i . ' = ' . $nm)->implode(' · ') }}@endif
        <br>{{ __('vchecks.paper_printed', ['time' => now()->format('d/m/Y H:i'), 'name' => trim(auth()->user()->user_full_name)]) }}</p>
    <table style="margin-top:14px"><tr><td style="width:50%;height:56px">@lang('medchart.paper_doctor')</td><td>@lang('medchart.paper_nurse')</td></tr></table>
</body>
</html>
