<div class="mc-who"><b>{{ optional($b->patient)->name }}</b> <span class="mc-mute">{{ optional(optional($b->patient)->patientDetails)->file_number }}</span>
    <div><b style="font-size:15px">{{ $b->procedure_name }}</b> @if ($b->side && $b->side !== 'none')<span class="th-tag side">{{ mb_strtoupper(__('theatre.side_' . $b->side)) }}</span>@endif</div>
    @php $al = \App\Utils\ClinicAllergies::summary(optional($b->patient)->patientDetails); @endphp
    @if ($al['list'])<div class="mc-red" style="font-weight:700"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('phealth.alg_title') }}: {{ implode(', ', $al['list']) }}</div>@endif
</div>
