{{-- One patient on the medicine round. $p (App\Utils\MedicineChart::board), $may, $x, $C, $same_names, $ward_id --}}
@php
    $a = $p['adm']; $pd = optional($a->patient)->patientDetails;
    $alg = \App\Utils\ClinicAllergies::parse(optional($pd)->known_allergies);
    $age = optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : null;
@endphp
<div class="mc-p {{ $p['late'] ? 'late' : ($p['now'] || $p['unset'] ? '' : 'quiet') }}" data-adm="{{ $a->id }}">
    <div class="mc-top">
        <b class="n">{{ $a->bed ? __('medchart.bed', ['bed' => $a->bed->bed_number]) . ' · ' : '' }}{{ optional($a->patient)->name }}</b>
        <span class="mc-mute">{{ collect([optional($pd)->sex, $age !== null ? $age : null, optional($pd)->file_number, $ward_id ? null : optional($a->ward)->name])->filter(fn ($v) => (string) $v !== '')->implode(' · ') }}</span>
        @can('admission.view')<a class="go" href="{{ url('admissions/' . $a->id) }}#adm_mar">@lang('medchart.open_stay')</a>@endcan
    </div>
    @if ($alg)<span class="mc-tag r"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> @lang('phealth.alg_title'): {{ implode(', ', $alg) }}</span>@endif
    @if (in_array($a->id, $same_names))<span class="mc-tag a">@lang('medchart.same_name')</span>@endif

    @foreach ($p['unset'] as $m)
        <div class="mc-d"><div class="mc-h grey"><i class="fas fa-clock" aria-hidden="true"></i><small>?</small></div>
            <div class="mc-w"><strong>{{ $m->drug_name }}</strong> {{ $m->dose }}<small class="mc-amber">@lang('medchart.to_complete'): {{ $m->frequency ? __('medchart.doctor_wrote', ['text' => $m->frequency]) : __('medchart.no_frequency') }}</small></div>
            @if ($may)<div class="mc-act">
                <button type="button" class="btn btn-warning" data-mc="hours" data-x="{{ json_encode(['adm' => $a->id, 'm' => $m->id, 'name' => $m->drug_name, 'place' => trim($m->dose . ' · ' . optional($a->patient)->name, ' ·')]) }}">@lang('medchart.set_hours')</button>
                <button type="button" class="btn btn-default" data-mc="stop" data-x="{{ json_encode(['adm' => $a->id, 'm' => $m->id, 'reason' => 'not_ward', 'name' => $m->drug_name, 'place' => optional($a->patient)->name]) }}">@lang('medchart.stop')</button>
            </div>@endif
        </div>
    @endforeach

    @foreach ($p['now'] as $d)
        @php $m = $d['m']; $late = $d['state'] === 'late'; @endphp
        <div class="mc-d" data-dose="{{ $m->id }}|{{ $d['due']->format('YmdHi') }}">
            <div class="mc-h {{ $late ? 'late' : '' }}">{{ $d['due']->format('H:i') }}<small>{{ $late ? __('medchart.late_by', ['ago' => $C::ago($d['late_min'])]) : ($m->kind === 'once' ? __('medchart.at_once') : '') }}</small></div>
            <div class="mc-w"><strong>{{ $m->drug_name }}</strong> {{ \App\Utils\MedicineChart::doseLine($m) }}
                @if ($m->instructions)<small>{{ \App\Utils\ClinicOptions::readAs('rx_instruction', $m->instructions) }}</small>@endif
                @if ($s = $C::supply($m))<small class="mc-amber">{{ $s }}</small>@endif
                @if ($m->allergy)<small class="mc-red" style="font-weight:700">{{ $m->allergy['message'] }}</small>@endif
                @if ($C::dangerous($m->drug_name))<span class="mc-danger"><i class="fas fa-user-friends" aria-hidden="true"></i> {{ __('medchart.danger_short') }}</span>@endif</div>
            @if ($may)<div class="mc-act">
                <button type="button" class="btn btn-success" data-mc="give" data-pre="1" data-x="{{ $x($p, [$d]) }}">@lang('medchart.given')</button>
                <button type="button" class="btn btn-default" data-mc="give" data-pre="0" data-x="{{ $x($p, [$d]) }}">@lang('medchart.not_given')</button>
            </div>@endif
        </div>
    @endforeach
    @if ($may && count($p['now']) > 1)<button type="button" class="btn btn-success mc-all" data-mc="give" data-pre="1" data-x="{{ $x($p, $p['now']) }}"><i class="fas fa-check-double" aria-hidden="true"></i> {{ __('medchart.give_all', ['n' => count($p['now'])]) }}</button>@endif

    @foreach ($p['prn'] as $m)
        <div class="mc-d"><div class="mc-h grey"><small>@lang('medchart.when_needed')</small></div>
            <div class="mc-w"><strong>{{ $m->drug_name }}</strong> {{ \App\Utils\MedicineChart::doseLine($m) }}
                <small>{{ $m->last_at ? __('medchart.last_given', ['time' => $m->last_at->format($m->last_at->isToday() ? 'H:i' : 'd/m H:i')]) : __('medchart.never_given') }} · {{ $C::scheduleText($m) }}</small>
                @if ($m->allergy)<small class="mc-red" style="font-weight:700">{{ $m->allergy['message'] }}</small>@endif</div>
            @if ($may)<div class="mc-act"><button type="button" class="btn btn-default" data-mc="give" data-pre="1" data-x="{{ $x($p, [['m' => $m]]) }}">@lang('medchart.give')</button></div>@endif
        </div>
    @endforeach
    @if (! $p['now'] && $p['next'])<p class="mc-mute" style="margin:8px 0 0">{{ __('medchart.next_is', ['time' => $p['next'][0]['due']->format('H:i')]) }} · {{ $p['next'][0]['m']->drug_name }}</p>@endif
</div>
