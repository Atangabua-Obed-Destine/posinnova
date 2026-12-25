{{-- PosInnova: in the patient's history (consultation form): the last procedures done, with what was found. $visit --}}
@php
    $ph_rows = \App\Utils\ClinicProcedures::available() ? \App\PatientProcedure::forBusiness($visit->business_id)->where('contact_id', $visit->contact_id)
        ->whereNotNull('done_at')->whereNull('struck_at')->with('doneBy')->orderByDesc('done_at')->limit(10)->get() : collect();
@endphp
@if ($ph_rows->isNotEmpty())
    <div style="border-top:1px solid #f2f4f7;padding-top:10px;margin-top:8px" id="hist_procedures">
        <strong>@lang('procedures.done_title')</strong>
        @foreach ($ph_rows as $p)
            <div style="margin-top:4px"><span class="text-muted">{{ @format_date($p->done_at) }}:</span> <strong>{{ \App\Utils\ClinicProcedures::displayName($p) }}</strong>
                <span class="text-muted">{{ trim((string) optional($p->doneBy)->user_full_name) }}</span>
                @if ($p->findings)<div style="white-space:pre-line">{{ $p->findings }}</div>@endif</div>
        @endforeach
    </div>
@endif
