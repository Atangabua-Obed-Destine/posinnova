{{-- PosInnova: whose procedure this is: name, file, sex, age, the visit and its number, vital signs, allergies. $visit --}}
@php
    $wh_p = $visit->patient;
    $wh_d = optional($wh_p)->patientDetails;
@endphp
<div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 tw-mb-4" id="vp_who">
    <div style="display:flex;flex-wrap:wrap;gap:4px 16px;align-items:center">
        @if ($visit->queue_no)<span style="font-size:28px;font-weight:800;color:#1d4ed8;line-height:1">{{ $visit->queue_no }}</span>@endif
        <strong style="font-size:18px">@if ($wh_p && auth()->user()->can('patient.view'))<a href="{{ action([\App\Http\Controllers\PatientController::class, 'show'], [$visit->contact_id]) }}" style="color:inherit">{{ $wh_p->name }}</a>@else{{ optional($wh_p)->name }}@endif</strong>
        @if (optional($wh_d)->file_number)<span class="text-muted">{{ $wh_d->file_number }}</span>@endif
        @if (optional($wh_d)->sex)<span>{{ $wh_d->sex === 'F' ? __('lang_v1.female') : __('lang_v1.male') }}</span>@endif
        @if (optional($wh_d)->age !== null)<span>@lang('lang_v1.age'): {{ $wh_d->age }}</span>@endif
        <span class="label label-info">{{ $visit->ref_no }}</span>
        @if ($visit->doctor)<span class="text-muted"><i class="fas fa-user-md" aria-hidden="true"></i> {{ trim($visit->doctor->user_full_name) }}</span>@endif
    </div>
    @if ($visit->hasVitals() || $visit->notes)
        <div style="margin-top:6px">
            @if ($visit->hasVitals())<i class="fas fa-heartbeat" style="color:#dc2626" aria-hidden="true"></i> {{ $visit->vitalsSummary() }}@endif
            @if ($visit->notes)<em style="margin-left:6px">{{ $visit->notes }}</em>@endif
        </div>
    @endif
    @if ($wh_p)<div style="margin-top:8px">@include('clinic.partials.allergies_of', ['contact' => $wh_p])</div>@endif
</div>
