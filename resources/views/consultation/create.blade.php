@extends('layouts.app')
@section('title', __('lang_v1.new_consultation'))

@php
    $patient = $visit->patient;
    $pd = optional($patient)->patientDetails;
    $age = optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : null;
    $has_allergies = ! empty(optional($pd)->known_allergies);
    $can_prescribe = auth()->user()->can('consultation.prescribe');
    // PosInnova: the same form continues a consultation saved as a draft ($consultation set)
    $c_edit = $consultation ?? null;
    // PosInnova: the same form corrects a FINISHED consultation ($correcting): a reason is asked, the fee and the tests stay
    $correcting = ! empty($correcting) && $c_edit;
    $fv = function ($field, $default = null) use ($c_edit) {
        if (old($field) !== null) {
            return old($field);
        }

        return $c_edit ? $c_edit->{$field} : $default;
    };
    $num = fn ($v) => $v === null ? null : (str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v);
    // texts for the prescription search (built here: @json takes no multi-line array)
    $rx_js_text = ['_location' => optional($visit->location)->name ?: ''];
    foreach (['rx_avail_in_stock', 'rx_avail_low', 'rx_avail_out', 'rx_avail_expired_only', 'rx_avail_not_tracked', 'rx_avail_not_here',
        'rx_avail_other_loc', 'rx_avail_expiry', 'rx_avail_expires_soon', 'rx_avail_expired_qty', 'rx_buys_outside', 'rx_buys_outside_help',
        'rx_qty_over_stock', 'rx_free_text_option', 'rx_not_in_stock_tag'] as $k) {
        // placeholders stay as :qty / :location... for the script to fill in
        $rx_js_text[$k] = trans('clinic.'.$k);
    }
    $rx_js_text += ['_label_dosage' => __('lang_v1.dosage'), '_label_frequency' => __('lang_v1.frequency'), '_label_duration' => __('lang_v1.duration'), '_label_notes' => __('lang_v1.notes'),
        '_label_strength' => __('clinic.rx_strength'), '_label_route' => __('clinic.rx_route'), '_ph_strength' => __('clinic.rx_strength_ph'), '_ph_route' => __('clinic.rx_route_ph')];
    // PosInnova: examination forms (ENT, eye...) - picked by the specialty, or by hand
    $exam_now = old('exam.template_id', optional($exam ?? null)->template_id);
    // PosInnova: an injured emergency (its line in the accident register): the trauma form opens by itself
    if (! $exam_now && empty($exam) && ($visit->type ?? null) === 'emergency' && \Illuminate\Support\Facades\Schema::hasTable('injury_cases')
        && \App\InjuryCase::where('business_id', $visit->business_id)->where('visit_id', $visit->id)->whereNull('voided_at')->exists()) {
        $exam_now = optional(\App\Utils\ClinicExamTemplates::forEmergency($visit->business_id))->id;
    }
    $exam_js = ['templates' => $exam_templates, 'form_url' => action([\App\Http\Controllers\ConsultationExamController::class, 'form']),
        'switch_confirm' => __('clinic.ex_switch_confirm'), 'error' => __('messages.something_went_wrong')];
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">
        @if ($correcting)
            @lang('clinic.corr_title') <small class="tw-text-gray-600">{{ $c_edit->ref_no }} · {{ (new \App\Utils\Util())->format_date($c_edit->created_at, true) }}</small>
        @elseif ($c_edit)
            @lang('clinic.cons_continue_title') <small class="tw-text-gray-600">{{ $c_edit->ref_no }} · {{ __('clinic.cons_started_at', ['time' => (new \App\Utils\Util())->format_date($c_edit->created_at, true)]) }}</small>
        @else
            {{ ! empty($stay) ? __('wardcare.round') : __('lang_v1.new_consultation') }}
        @endif
    </h1>
</section>

<section class="content">

    {{-- Patient context bar --}}
    <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 tw-mb-4">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-gap-x-6 tw-gap-y-1">
            <span class="tw-text-lg tw-font-semibold tw-text-gray-900">@if (auth()->user()->can('patient.view'))<a href="{{ action([\App\Http\Controllers\PatientController::class, 'show'], [$visit->contact_id]) }}" target="_blank" class="tw-text-gray-900 hover:tw-underline">{{ $patient->name }}</a>@else{{ $patient->name }}@endif</span>
            <span class="tw-text-sm tw-text-gray-600"><strong>@lang('lang_v1.file_number'):</strong> {{ optional($pd)->file_number ?: '-' }}</span>
            <span class="tw-text-sm tw-text-gray-600"><strong>@lang('lang_v1.sex'):</strong> {{ optional($pd)->sex ?: '-' }}</span>
            <span class="tw-text-sm tw-text-gray-600"><strong>@lang('lang_v1.age'):</strong> {{ !is_null($age) ? $age : '-' }}</span>
            <span class="tw-text-sm tw-text-gray-600"><strong>@lang('lang_v1.blood_group'):</strong> {{ optional($pd)->blood_group ?: '-' }}</span>
            <span class="tw-text-sm tw-text-gray-600"><span class="label label-info">{{ $visit->ref_no }}</span></span>
            @if ($cp_line = \App\Utils\ClinicFamily::contactLine($patient))
                {{-- who speaks for the patient: a parent for a child, a carer --}}
                <span class="tw-text-sm" id="cf_contact_person" style="background:#ede9fe; color:#4c1d95; padding:2px 10px; border-radius:999px; font-weight:600;"><i class="fas fa-user-friends"></i> @lang('clinic.cp_rv_contact'): {{ $cp_line }}@if ($patient->mobile) · {{ $patient->mobile }}@endif</span>
            @endif
        </div>
        {{-- PosInnova: what the nurse wrote at the door, and where the patient lies --}}
        @if ($visit->type === 'emergency' || ! empty($stay))
            @php $eml = (int) ($visit->triage_level ?: 4); @endphp
            <div id="cf_emergency" style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;padding:8px 12px;border-radius:10px;border-left:6px solid {{ $visit->type === 'emergency' ? \App\Utils\ClinicEmergency::COLOURS[$eml] : '#4f46e5' }};background:{{ $visit->type === 'emergency' ? \App\Utils\ClinicEmergency::BG[$eml] : '#eef2ff' }};">
                @if ($visit->type === 'emergency')
                    <span class="label" style="background:{{ \App\Utils\ClinicEmergency::COLOURS[$eml] }};font-size:13px">{{ __('emergency.tag', ['colour' => mb_strtoupper(\App\Utils\ClinicEmergency::label($eml))]) }}</span>
                    @if ($visit->chief_complaint)<strong>{{ $visit->chief_complaint }}</strong>@endif
                    @if ($visit->arrival_mode)<span>{{ __('emergency.arrival') }}: {{ __('emergency.arrival_' . $visit->arrival_mode) }}</span>@endif
                @endif
                @if (! empty($stay))
                    <span><i class="fas fa-procedures" aria-hidden="true"></i> {{ optional($stay->ward)->name }}@if ($stay->bed) · {{ __('lang_v1.bed') }} {{ $stay->bed->bed_number }}@endif · {{ __('wardcare.day_n', ['n' => \Carbon::parse($stay->admission_date)->startOfDay()->diffInDays(now()->startOfDay()) + 1]) }}</span>
                    @can('admission.view')<a href="{{ url('admissions/' . $stay->id) }}" target="_blank">@lang('wardcare.open_stay')</a>@endcan
                @endif
            </div>
        @endif
        {{-- PosInnova hospital step 3: allergies asked, recorded, and checked against the prescription --}}
        @include('consultation.partials.allergy_box')
        @include('oxygen.strip', ['bid' => $visit->business_id, 'contact_id' => $visit->contact_id])
        {{-- the teeth and physiotherapy (App\Utils\DentalCare, PhysioCare) --}}
        @include('acts.strip', ['bid' => $visit->business_id, 'contact_id' => $visit->contact_id])
        {{-- operated lately: how is the wound (App\Utils\WoundCare) --}}
        @include('theatre.wounds.strip', ['bid' => $visit->business_id, 'contact_id' => $visit->contact_id, 'sheet' => 0])
    </div>

    {{-- PosInnova: the page explains itself. Open on a doctor's first visit, then one tap away. --}}
    <style>
        .cf-guide { background:#eef2ff; border:1px solid #c7d2fe; border-radius:12px; padding:12px 16px; margin-bottom:16px; }
        .cf-guide > summary { cursor:pointer; font-weight:700; font-size:15px; color:#312e81; list-style:none; display:flex; align-items:center; gap:8px; min-height:32px; }
        .cf-guide > summary::-webkit-details-marker { display:none; }
        .cf-guide > summary .cf-guide-more { margin-left:auto; font-weight:600; font-size:13px; color:#4338ca; white-space:nowrap; }
        .cf-guide[open] > summary .cf-guide-open, .cf-guide:not([open]) > summary .cf-guide-close { display:none; }
        .cf-guide ol { margin:12px 0 4px; padding:0; list-style:none; display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:10px 18px; counter-reset:cfg; }
        .cf-guide li { display:flex; gap:10px; align-items:flex-start; color:#1e1b4b; line-height:1.45; }
        .cf-guide li > i { flex:none; width:30px; height:30px; border-radius:8px; background:#fff; color:#4338ca; display:flex; align-items:center; justify-content:center; }
        .cf-guide li strong { display:block; }
        .cf-steps { display:flex; gap:6px; overflow-x:auto; padding:8px 2px; margin:0 0 12px; background:#f1f5f9; border-bottom:1px solid #e2e8f0; scrollbar-width:none; }
        .cf-steps::-webkit-scrollbar { display:none; }
        /* kept on screen by the script (position:sticky cannot work here: the page scrolls, not the layout's own container) */
        .cf-steps.cf-stuck { position:fixed; top:0; z-index:900; margin:0; padding-left:8px; padding-right:8px; box-shadow:0 2px 8px rgba(15,23,42,.16); }
        .cf-steps button { flex:none; display:inline-flex; align-items:center; gap:6px; min-height:38px; padding:5px 12px 5px 6px; border-radius:999px; border:1px solid #cbd5e1; background:#fff; color:#334155; font-weight:600; font-size:13px; white-space:nowrap; }
        .cf-steps button .n { display:inline-flex; align-items:center; justify-content:center; width:24px; height:24px; border-radius:50%; background:#e2e8f0; color:#334155; font-size:12px; font-weight:700; }
        .cf-steps button.has .n { background:#067647; color:#fff; }
        .cf-steps button.on { border-color:#4f46e5; background:#eef2ff; color:#312e81; box-shadow:inset 0 0 0 1px #4f46e5; }
        #consultation_form { counter-reset:cf; }
        .cf-sec { counter-increment:cf; scroll-margin-top:76px; }
        .cf-sec .box-title::before { content:counter(cf); display:inline-flex; align-items:center; justify-content:center; width:24px; height:24px; margin-right:8px; border-radius:50%; background:#4f46e5; color:#fff; font-size:12px; font-weight:700; vertical-align:2px; }
        .cf-hint { margin:0 0 12px; padding:8px 12px; border-radius:8px; background:#f8fafc; border-left:3px solid #a5b4fc; color:#475569; font-size:13px; line-height:1.45; }
    </style>
    <details class="cf-guide" id="cf_guide">
        <summary><i class="fas fa-question-circle" aria-hidden="true"></i> @lang('clinic.cf_guide_title')
            <span class="cf-guide-more"><span class="cf-guide-open">@lang('clinic.cf_guide_open')</span><span class="cf-guide-close">@lang('clinic.cf_guide_close')</span></span></summary>
        <ol>
            <li><i class="fas fa-arrow-down" aria-hidden="true"></i><span><strong>@lang('clinic.cf_g_order_t')</strong> @lang('clinic.cf_g_order')</span></li>
            <li><i class="fas fa-list-ol" aria-hidden="true"></i><span><strong>@lang('clinic.cf_g_steps_t')</strong> @lang('clinic.cf_g_steps')</span></li>
            <li><i class="fas fa-hand-pointer" aria-hidden="true"></i><span><strong>@lang('clinic.cf_g_pick_t')</strong> @lang('clinic.cf_g_pick')</span></li>
            <li><i class="fas fa-pencil-alt" aria-hidden="true"></i><span><strong>@lang('clinic.cf_g_draw_t')</strong> @lang('clinic.cf_g_draw')</span></li>
            <li><i class="fas fa-flask" aria-hidden="true"></i><span><strong>@lang('clinic.cf_g_tests_t')</strong> @lang('clinic.cf_g_tests')</span></li>
            <li><i class="fas fa-undo" aria-hidden="true"></i><span><strong>@lang('clinic.cf_g_back_t')</strong> @lang('clinic.cf_g_back')</span></li>
            <li><i class="fas fa-save" aria-hidden="true"></i><span><strong>@lang('clinic.cf_g_save_t')</strong> @lang('clinic.cf_g_save') @can('consultation.finalize')@lang('clinic.cf_final_help')@endcan</span></li>
        </ol>
    </details>

    {{-- PosInnova: what was typed and not saved last time is back (filled in by consultation.partials.autosave_js) --}}
    <div class="cf-restored" id="cf_restored" role="status" hidden
        style="display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin-bottom:16px;padding:12px 16px;border-radius:12px;background:#ecfdf3;border:1px solid #6ce9a6;color:#054f31;">
        <div style="flex:1 1 240px;min-width:0;line-height:1.45;"><i class="fas fa-undo" aria-hidden="true"></i>
            <strong>@lang('clinic.rs_restored_t')</strong> {!! __('clinic.rs_restored', ['time' => '<span data-when></span>']) !!}</div>
        <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="cf_restored_drop" data-confirm="{{ __('clinic.rs_drop_confirm') }}">@lang('clinic.rs_drop')</button>
    </div>
    <style>.cf-restored[hidden] { display: none !important; }</style>

    {{-- PosInnova: the patient's history while consulting --}}
    <details class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 tw-mb-4" id="consult_history" {{ $history->isNotEmpty() ? 'open' : '' }}>
        <summary style="cursor:pointer;font-weight:700;font-size:15px;"><i class="fas fa-history"></i> {{ ! empty($stay) ? __('wardcare.hist_title') : __('clinic.hist_title') }}
            <span class="text-muted" style="font-weight:400;font-size:13px;">({{ $history->count() }})</span></summary>
        @if ($history->isEmpty() && $history_labs->isEmpty())
            <p class="text-muted" style="margin:10px 0 0;">@lang('clinic.hist_none')</p>
        @endif
        @foreach ($history as $h)
            <div style="border-top:1px solid #f2f4f7;padding:10px 0 4px;margin-top:8px;">
                <div style="display:flex;flex-wrap:wrap;gap:4px 12px;align-items:baseline;">
                    <strong>{{ @format_date($h->created_at) }}@if ($h->visit_id == $visit->id) {{ $h->created_at->format('H:i') }}@endif</strong>
                    <span class="text-muted">{{ trim(optional($h->consultedBy)->user_full_name) }}</span>
                    <a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'show'], [$h->id]) }}" target="_blank" style="margin-left:auto;">@lang('clinic.hist_view') <i class="fas fa-external-link-alt"></i></a>
                </div>
                @if ($h->chief_complaint)<div><span class="text-muted">@lang('lang_v1.chief_complaint'):</span> {{ $h->chief_complaint }}</div>@endif
                <div><span class="text-muted">@lang('lang_v1.diagnosis'):</span> <strong>{{ $h->diagnosis ?: '-' }}</strong></div>
                @if ($h->management_plan && $h->visit_id == $visit->id)<div><span class="text-muted">@lang('clinic.cons_management_plan'):</span> {{ $h->management_plan }}</div>@endif
                @if ($h->exam && $h->exam->hasContent())
                    <div style="margin-top:4px;"><span class="text-muted"><i class="fas fa-clipboard-list"></i> {{ $h->exam->template_name }}</span>
                        @include('consultation.exam.view', ['exam' => $h->exam, 'mini' => true])</div>
                @endif
                @if ($h->prescriptions->isNotEmpty())
                    <div><span class="text-muted">@lang('lang_v1.prescriptions'):</span>
                        {{ $h->prescriptions->map(fn ($rx) => trim($rx->displayName() . ' ' . collect([$rx->dosage, $rx->frequency, $rx->duration])->filter()->implode(' '))) ->implode('; ') }}</div>
                @endif
            </div>
        @endforeach
        @if ($history_labs->isNotEmpty())
            <div style="border-top:1px solid #f2f4f7;padding-top:10px;margin-top:8px;">
                <strong>@lang('clinic.hist_labs')</strong>
                @foreach ($history_labs as $lr)
                    <div style="margin-top:4px;">
                        <span class="text-muted">{{ @format_date($lr->requested_at) }}:</span>
                        @foreach ($lr->lines as $line)
                            <span style="white-space:nowrap;">{{ $line->test_name }} <strong>{{ trim(preg_replace('/\s*\n\s*/', '; ', (string) $line->result_value) . ' ' . $line->unit) ?: '-' }}</strong>@if (in_array($line->result_flag, ['high', 'low', 'critical'])) <span class="label {{ $line->result_flag == 'critical' ? 'label-danger' : 'label-warning' }}">@lang('lang_v1.lab_flag_' . $line->result_flag)</span>@endif</span>{{ $loop->last ? '' : ' · ' }}
                        @endforeach
                        <a href="{{ action([\App\Http\Controllers\LabRequestController::class, 'show'], [$lr->id]) }}" target="_blank">@lang('clinic.hist_view')</a>
                    </div>
                @endforeach
            </div>
        @endif
        {{-- PosInnova: the procedures done before, in a consultation or without one --}}
        @include('clinic.procedures.partials.history')
    </details>

    @if ($correcting)
        <div id="corr_banner" role="note" style="display:flex;gap:12px;align-items:flex-start;margin-bottom:16px;padding:14px 16px;border-radius:12px;background:#fffaeb;border:1px solid #fec84b;border-left:5px solid #dc6803;color:#7a2e0e;line-height:1.5;">
            <i class="fas fa-pen-square" aria-hidden="true" style="font-size:22px;margin-top:2px;"></i>
            <div>
                <strong style="font-size:15px;">@lang('clinic.corr_banner_t')</strong><br>
                @lang('clinic.corr_banner')<br>
                <span style="font-size:13px;">@lang('clinic.corr_banner_limits')</span>
            </div>
        </div>
        {!! Form::open(['url' => action([\App\Http\Controllers\ConsultationController::class, 'saveCorrection'], [$c_edit->id]), 'method' => 'post', 'id' => 'consultation_form']) !!}
    @elseif ($c_edit)
        {!! Form::open(['url' => action([\App\Http\Controllers\ConsultationController::class, 'update'], [$c_edit->id]), 'method' => 'post', 'id' => 'consultation_form']) !!}
    @else
        {!! Form::open(['url' => action([\App\Http\Controllers\ConsultationController::class, 'store']), 'method' => 'post', 'id' => 'consultation_form']) !!}
    @endif
    {!! Form::hidden('visit_id', $visit->id) !!}
    {{-- PosInnova: only a procedure today: the short page, without a consultation fee --}}
    @if (! $correcting) @include('clinic.procedures.partials.consult_top') @endif
    {{-- PosInnova: recording a consultation done on an earlier day (seen without the system) --}}
    @if (! empty($late))
        @php $lateDay = \Carbon\Carbon::parse($late['day'])->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY'); @endphp
        <div class="cf-late" id="cf_late" role="region" aria-label="{{ __('clinic.late_title') }}">
            <div class="cf-late-head"><i class="fas fa-history" aria-hidden="true"></i> <strong>@lang('clinic.late_title')</strong></div>
            <p style="margin:4px 0 8px;">@lang('clinic.late_text', ['day' => $lateDay])</p>
            <div class="cf-late-row">
                <label for="seen_at" style="margin:0;font-weight:600;">@lang('clinic.late_seen_at')</label>
                <input type="datetime-local" name="seen_at" id="seen_at" class="form-control input-sm" style="max-width:15em;"
                       value="{{ old('seen_at', $late['at']->format('Y-m-d\TH:i')) }}" min="{{ $late['min'] }}" max="{{ $late['max'] }}" required>
                <span class="text-muted" style="font-size:12px;">@lang('clinic.late_counts_on')</span>
            </div>
            @if ($late['confirmed'])
                <div class="text-warning" style="margin-top:6px;font-size:12px;" id="cf_late_confirmed"><i class="fas fa-exclamation-triangle"></i> @lang('clinic.late_month_confirmed', ['month' => $late['month']])</div>
            @endif
        </div>
        <style>
            .cf-late { background: #fffaeb; border: 1px solid #fedf89; border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; color: #7a2e0e; }
            .cf-late-head { font-size: 15px; }
            .cf-late-row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        </style>
    @endif
    @if (! empty($attach_token))
        {!! Form::hidden('attach_token', $attach_token) !!}
    @endif

    {{-- PosInnova: continuing: what the lab / imaging sent back since the consultation was saved --}}
    @if ($c_edit && ($lab_requests->isNotEmpty() || $imaging_requests->isNotEmpty()))
        <div class="box box-solid" id="consult_results_box" style="border-top:3px solid #4f46e5;">
            <div class="box-header with-border" style="display:flex;align-items:center;gap:8px;">
                <h3 class="box-title"><i class="fas fa-flask"></i> @lang('clinic.cr_title')</h3>
                <button type="button" class="btn btn-xs btn-default" id="consult_results_refresh" style="margin-left:auto;"
                    data-url="{{ action([\App\Http\Controllers\ConsultationController::class, 'results'], [$c_edit->id]) }}">
                    <i class="fas fa-sync-alt"></i> @lang('clinic.cr_refresh')</button>
            </div>
            <div class="box-body" id="consult_results_body">
                @include('consultation.partials.results')
            </div>
        </div>
    @endif

    {{-- PosInnova: the parts of the form, to jump to (built by the script from the .cf-sec blocks) --}}
    <div id="cf_steps_wrap"><nav class="cf-steps" id="cf_steps" aria-label="{{ __('clinic.cf_steps_label') }}"></nav></div>

    {{-- Consultation type --}}
    @php
        $spec_now = $fv('specialty', $default_specialty ?? null);
        $spec_opts = collect($doctor_lists['specialty'] ?? [])->mapWithKeys(fn ($v) => [$v => $v])->all();
        if ($spec_now && ! isset($spec_opts[$spec_now])) {
            $spec_opts = [$spec_now => $spec_now] + $spec_opts;
        }
    @endphp
    <div class="cf-sec" id="cf_sec_reason" data-step="{{ __('clinic.cf_step_reason') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.consultation_details')])
        <p class="cf-hint">@lang('clinic.cf_hint_reason')</p>
        <div class="row">
            <div class="col-sm-3">
                <div class="form-group">
                    {!! Form::label('consultation_type', __('lang_v1.consultation_type') . ':*') !!}
                    {!! Form::select('consultation_type', ['general' => __('lang_v1.consultation_type_general'), 'specialist' => __('lang_v1.consultation_type_specialist')], $fv('consultation_type', $default_type ?? 'general'), ['class' => 'form-control select2', 'id' => 'consultation_type', 'required']) !!}
                </div>
            </div>
            <div class="col-sm-3 specialty_field" style="display:none;">
                <div class="form-group">
                    {!! Form::label('specialty', __('lang_v1.specialty') . ':') !!}
                    <div class="input-group">
                        {!! Form::select('specialty', $spec_opts, $spec_now, ['class' => 'form-control select2', 'id' => 'specialty', 'placeholder' => __('clinic.dl_choose'), 'style' => 'width:100%;']) !!}
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-default dl-add-btn" data-list="specialty" data-target="#specialty" title="{{ __('clinic.dl_add_title', ['list' => __('clinic.dl_specialty')]) }}" aria-label="{{ __('clinic.dl_add_title', ['list' => __('clinic.dl_specialty')]) }}"><i class="fas fa-plus"></i></button>
                        </span>
                    </div>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-group">
                    {!! Form::label('chief_complaint', __('lang_v1.chief_complaint') . ':') !!}
                    {!! Form::text('chief_complaint', $fv('chief_complaint', empty($stay) ? $visit->chief_complaint : null), ['class' => 'form-control pi-caps', 'id' => 'chief_complaint', 'placeholder' => __('lang_v1.chief_complaint_placeholder')]) !!}
                    @include('consultation.partials.picker', ['list' => 'complaint', 'target' => '#chief_complaint', 'sep' => ', '])
                </div>
            </div>
            <div class="col-sm-12">
                <div class="form-group" style="margin-bottom:0;">
                    {!! Form::label('history_of_complaint', __('clinic.cons_history_of_complaint') . ':') !!}
                    {!! Form::textarea('history_of_complaint', $fv('history_of_complaint'), ['class' => 'form-control pi-points', 'rows' => 3, 'id' => 'history_of_complaint', 'placeholder' => __('clinic.cons_history_of_complaint_ph')]) !!}
                </div>
            </div>
        </div>
    @endcomponent
    </div>

    {{-- Vitals (filled in from the front desk when they were taken there; the saved ones when continuing) --}}
    @php
        $front_vitals = $c_edit
            ? collect(\App\Visit::VITALS)->mapWithKeys(fn ($f) => [$f => $num($c_edit->{$f})])->all()
            : (! empty($ward_vital) ? collect(['temperature' => 'temperature', 'pulse' => 'pulse', 'bp_systolic' => 'bp_systolic', 'bp_diastolic' => 'bp_diastolic', 'spo2' => 'spo2', 'weight' => 'weight', 'resp_rate' => 'respiratory_rate'])->mapWithKeys(fn ($f, $k) => ['vitals_' . $k => $num($ward_vital->{$f})])->all()
            : ($visit->hasVitals() ? collect(\App\Visit::VITALS)->mapWithKeys(fn ($f) => [$f => $num($visit->{$f})])->all() : []));
    @endphp
    <div class="cf-sec" id="cf_sec_vitals" data-step="{{ __('clinic.cf_step_vitals') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.vitals')])
        <p class="cf-hint">@lang('clinic.cf_hint_vitals')</p>
        @if (! empty($ward_vital) && ! $c_edit)
            <p class="text-muted" id="front_vitals_note" style="margin-top:0;"><i class="fas fa-heartbeat"></i>
                {{ __('wardcare.vitals_of_ward', ['time' => $ward_vital->observed_at->format('d/m H:i'), 'name' => trim(optional($ward_vital->recordedBy)->user_full_name)]) }}</p>
        @elseif ($visit->hasVitals() && ! $c_edit)
            <p class="text-muted" id="front_vitals_note" style="margin-top:0;"><i class="fas fa-heartbeat"></i>
                {{ __('clinic.vit_from_front_desk', ['time' => $visit->vitals_taken_at->format('H:i'), 'name' => trim(optional($visit->vitalsTakenBy)->user_full_name)]) }}
                @if ($visit->vitals_note) · <em>{{ $visit->vitals_note }}</em>@endif</p>
        @endif
        {{-- PosInnova: the checks since arrival, when the nurse checked more than once (App\Utils\VisitChecks) --}}
        @php $cf_checks = \App\Utils\VisitChecks::forVisit($visit->id); @endphp
        @if ($cf_checks->whereNull('struck_at')->count() > 1)
            @include('visit.partials.checks', ['visit' => $visit, 'checks' => $cf_checks, 'strike' => false, 'id' => 'cf_checks', 'title' => __('vchecks.since_arrival')])
        @endif
        @if (! empty($fluid_sum) && ! $c_edit)
                {{-- PosInnova: what went in and came out (App\Utils\FluidBalance) --}}
                @php $FB = \App\Utils\FluidBalance::class; $fs = $fluid_sum['t']; @endphp
                <div id="cf_fluids" style="background:#f0fdff;border:1px solid #a5f3fc;border-radius:10px;padding:8px 12px;margin-bottom:10px;color:#164e63">
                    <strong><i class="fas fa-water" aria-hidden="true"></i> @lang('fluid.sum_title')</strong>:
                    {{ __('fluid.sum_line', ['in' => $FB::ml($fs['total_in']), 'out' => $FB::ml($fs['total_out']), 'bal' => ($fs['balance'] > 0 ? '+' : '') . $FB::ml($fs['balance'])]) }}
                    @if ($fluid_sum['urine'] && $fluid_sum['order'] && $fluid_sum['order']->measure_urine) · <span style="{{ $fluid_sum['urine']['low'] ? 'color:#b42318;font-weight:700' : '' }}">{{ __('fluid.sum_urine', ['ml' => $fluid_sum['urine']['ml'], 'h' => $FB::hours($fluid_sum['urine']['hours'])]) }}{{ $fluid_sum['urine']['ml_kg_h'] !== null ? ' (' . ($fluid_sum['urine']['ml_kg_h'] + 0) . ' ml/kg/h)' : '' }}</span>@endif
                    @if ($fs['not_measured'])<br><small>{{ __('fluid.incomplete', ['what' => collect($fs['not_measured'])->map(fn ($n, $k) => trans_choice('fluid.times_' . $k, $n, ['n' => $n]))->implode(', ')]) }}</small>@endif
                    @foreach ($fluid_sum['running'] as $fr)<br><small>{{ $fr['d']->fluid }} {{ $fr['d']->volume_ml }} ml · {{ $fr['ml_h'] > 0 ? ($fr['ml_h'] + 0) . ' ml/h' : __('fluid.state_paused') }} · {{ __('fluid.run_in', ['in' => $fr['in'], 'left' => $fr['left']]) }}</small>@endforeach
                    <br><a href="{{ url('admissions/' . $stay->id) }}#adm_fluid" target="_blank">@lang('fluid.sum_open')</a>
                </div>
        @endif
        <div class="row">
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('vitals_weight', __('lang_v1.weight_kg') . ':') !!}
                    {!! Form::number('vitals_weight', $front_vitals['vitals_weight'] ?? null, ['class' => 'form-control vitals-bmi', 'id' => 'vitals_weight', 'step' => '0.01', 'min' => 0]) !!}
                </div>
            </div>
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('vitals_height', __('lang_v1.height_cm') . ':') !!}
                    {!! Form::number('vitals_height', $front_vitals['vitals_height'] ?? null, ['class' => 'form-control vitals-bmi', 'id' => 'vitals_height', 'step' => '0.01', 'min' => 0]) !!}
                </div>
            </div>
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('bmi_display', __('lang_v1.bmi') . ':') !!}
                    {!! Form::text('bmi_display', null, ['class' => 'form-control', 'id' => 'bmi_display', 'readonly']) !!}
                </div>
            </div>
            <div class="col-sm-3 col-xs-12">
                <div class="form-group">
                    {!! Form::label('vitals_bp', __('lang_v1.blood_pressure') . ' (mmHg):') !!}
                    <div class="tw-flex tw-items-center tw-gap-1">
                        {!! Form::number('vitals_bp_systolic', $front_vitals['vitals_bp_systolic'] ?? null, ['class' => 'form-control', 'placeholder' => __('lang_v1.systolic'), 'min' => 0]) !!}
                        <span>/</span>
                        {!! Form::number('vitals_bp_diastolic', $front_vitals['vitals_bp_diastolic'] ?? null, ['class' => 'form-control', 'placeholder' => __('lang_v1.diastolic'), 'min' => 0]) !!}
                    </div>
                </div>
            </div>
            <div class="clearfix"></div>
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('vitals_temperature', __('lang_v1.temperature_c') . ':') !!}
                    {!! Form::number('vitals_temperature', $front_vitals['vitals_temperature'] ?? null, ['class' => 'form-control', 'step' => '0.1', 'min' => 0]) !!}
                </div>
            </div>
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('vitals_pulse', __('lang_v1.pulse_bpm') . ':') !!}
                    {!! Form::number('vitals_pulse', $front_vitals['vitals_pulse'] ?? null, ['class' => 'form-control', 'min' => 0]) !!}
                </div>
            </div>
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('vitals_resp_rate', __('clinic.cons_resp_rate') . ':') !!}
                    {!! Form::number('vitals_resp_rate', $front_vitals['vitals_resp_rate'] ?? null, ['class' => 'form-control', 'min' => 0, 'max' => 200, 'id' => 'vitals_resp_rate']) !!}
                </div>
            </div>
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('vitals_spo2', __('lang_v1.spo2') . ':') !!}
                    {!! Form::number('vitals_spo2', $front_vitals['vitals_spo2'] ?? null, ['class' => 'form-control', 'min' => 0, 'max' => 100]) !!}
                </div>
            </div>
            {{-- PosInnova: the Ministry's report counts pregnant women apart (malaria...): asked of women of child-bearing age --}}
            @php
                $preg_ask = optional($pd)->sex !== 'M' && ($age === null || ($age >= 10 && $age <= 55));
                $preg_val = $c_edit && $c_edit->pregnant !== null ? (string) (int) $c_edit->pregnant : (string) old('pregnant', '');
                if ($preg_val === '' && ! $c_edit && $preg_ask && $patient && \Illuminate\Support\Facades\Schema::hasTable('antenatal_records')
                    && \App\AntenatalRecord::where('contact_id', $patient->id)->where('status', 'active')->whereNull('deleted_at')->exists()) {
                    $preg_val = '1'; // followed in antenatal care here
                }
            @endphp
            @if ($preg_ask)
            <div class="col-sm-2 col-xs-6">
                <div class="form-group">
                    {!! Form::label('pregnant', __('lang_v1.pregnant_q')) !!}
                    {!! Form::select('pregnant', ['' => __('lang_v1.pregnant_unknown'), '1' => __('lang_v1.pregnant_yes'), '0' => __('lang_v1.pregnant_no')], $preg_val, ['class' => 'form-control', 'id' => 'pregnant']) !!}
                </div>
            </div>
            @endif
        </div>
        {{-- PosInnova: the doctor's coma score (App\Utils\ComaScore); the nurse's last one is said above it --}}
        @php
            $coma_mine = $c_edit && \App\Utils\ComaScore::ready() ? \App\ComaScore::where('business_id', $visit->business_id)->where('consultation_id', $c_edit->id)->first() : null;
            $coma_seen = ! $c_edit ? \App\Utils\ComaScore::latestFor($visit->business_id, $visit->contact_id, 12) : null;
        @endphp
        <input type="hidden" name="gcs_present" value="1">
        @if ($coma_seen)
            <p class="text-muted" id="cf_coma_seen" style="margin:0 0 4px;"><i class="fas fa-brain" aria-hidden="true"></i>
                <span style="color:{{ \App\Utils\ComaScore::colour($coma_seen) }};font-weight:700">{{ __('coma.of_door', ['time' => $coma_seen->observed_at->format('d/m H:i'), 'name' => trim(optional($coma_seen->recordedBy)->user_full_name), 'line' => \App\Utils\ComaScore::line($coma_seen)]) }}</span></p>
        @endif
        @include('clinic.partials.coma_picker', ['id' => 'cf_coma', 'values' => \App\Utils\ComaScore::values($coma_mine), 'open' => $visit->type === 'emergency' || $coma_seen || $coma_mine, 'dob' => optional($pd)->date_of_birth])
    @endcomponent
    </div>

    {{-- PosInnova: the specialty's examination form (drawings, one-click findings) --}}
    <div class="cf-sec" id="cf_sec_exam" data-step="{{ __('clinic.cf_step_exam') }}">
    <div class="box box-solid" id="exam_box" style="border-top:3px solid #6366f1;">
        <div class="box-header with-border" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
            <h3 class="box-title" style="flex:0 0 auto;white-space:nowrap;overflow:visible;"><i class="fas fa-clipboard-list"></i> @lang('clinic.ex_box_title')</h3>
            <div style="display:flex;align-items:center;gap:6px;margin-left:auto;">
                <select name="exam[template_id]" id="exam_template" class="form-control input-sm" style="min-width:220px;" aria-label="{{ __('clinic.ex_box_title') }}">
                    <option value="">{{ __('clinic.ex_none') }}</option>
                    @foreach ($exam_templates as $et)
                        <option value="{{ $et['id'] }}" {{ (string) $exam_now === (string) $et['id'] ? 'selected' : '' }}>{{ $et['name'] }}</option>
                    @endforeach
                    @if ($exam && ! collect($exam_templates)->contains('id', $exam->template_id))
                        <option value="{{ $exam->template_id }}" selected>{{ $exam->template_name }}</option>
                    @endif
                </select>
                <a href="{{ action([\App\Http\Controllers\ClinicExamTemplateController::class, 'guide']) }}#gd_doctor" target="_blank" class="btn btn-default btn-sm" title="{{ __('clinic.ex_guide_btn') }}" aria-label="{{ __('clinic.ex_guide_btn') }}" id="exam_guide_link"><i class="fas fa-question-circle"></i></a>
                @can('clinic_settings.manage')
                    <a href="{{ action([\App\Http\Controllers\ClinicExamTemplateController::class, 'index']) }}" target="_blank" class="btn btn-default btn-sm" title="{{ __('clinic.ex_manage') }}" aria-label="{{ __('clinic.ex_manage') }}"><i class="fas fa-cog"></i></a>
                @endcan
            </div>
        </div>
        <div class="box-body">
            <input type="hidden" name="exam[present]" value="1">
            <p class="cf-hint">@lang('clinic.cf_hint_exam')</p>
            <p class="text-muted ex-box-empty" style="margin:0 0 6px;{{ $exam_now ? 'display:none;' : '' }}"><i class="fas fa-info-circle"></i> @lang('clinic.ex_box_help')</p>
            <div id="exam_form_body">
                @if ($exam_now && $exam && (string) $exam->template_id === (string) $exam_now)
                    @include('consultation.exam.form', ['blocks' => $exam->blocks ?: [], 'values' => $exam->answers(), 'exam' => $exam])
                @elseif ($exam_now && ($tpl_now = \App\ClinicExamTemplate::where('business_id', $visit->business_id)->find($exam_now)))
                    @include('consultation.exam.form', ['blocks' => \App\Utils\ClinicExamTemplates::localBlocks($tpl_now), 'values' => [], 'exam' => null])
                @endif
            </div>
            <div style="border-top:1px solid #eef2f7;margin-top:6px;padding-top:10px;">
                <div class="ex-label"><i class="fas fa-camera"></i> @lang('clinic.ex_photos_title') <span class="text-muted" style="font-weight:normal;font-size:12px;">@lang('clinic.ex_photos_help')</span></div>
                @if ($c_edit)
                    @include('clinic.partials.attachments', ['type' => 'consultation', 'owner' => $c_edit])
                @else
                    @include('clinic.partials.attachments', ['type' => 'consultation', 'owner' => null, 'draft_token' => $attach_token, 'visit_id' => $visit->id])
                @endif
            </div>
        </div>
    </div>

    </div>

    {{-- Examination + diagnosis --}}
    <div class="cf-sec" id="cf_sec_diag" data-step="{{ __('clinic.cf_step_diag') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.examination_and_diagnosis')])
        <p class="cf-hint">@lang('clinic.cf_hint_diag')</p>
        @include('consultation.partials.dx_codes')
        <div class="row">
            <div class="col-sm-6">
                <div class="form-group">
                    {!! Form::label('examination_notes', __('lang_v1.examination_notes') . ':') !!}
                    {!! Form::textarea('examination_notes', $fv('examination_notes'), ['class' => 'form-control pi-caps', 'rows' => 4, 'id' => 'examination_notes']) !!}
                    @include('consultation.partials.picker', ['list' => 'exam_finding', 'target' => '#examination_notes', 'sep' => ', '])
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-group">
                    {!! Form::label('diagnosis', __('clinic.cons_provisional_diagnosis') . ':') !!}
                    {!! Form::textarea('diagnosis', $fv('diagnosis'), ['class' => 'form-control pi-caps', 'rows' => 4, 'id' => 'diagnosis', 'placeholder' => __('lang_v1.diagnosis_placeholder')]) !!}
                    @include('consultation.partials.picker', ['list' => 'diagnosis', 'target' => '#diagnosis', 'sep' => "\n"])
                </div>
            </div>
            <div class="col-sm-6 col-sm-offset-6">
                <div class="form-group" style="margin-bottom:0;">
                    {!! Form::label('differential_diagnosis', __('clinic.cons_differential_diagnosis') . ':') !!}
                    {!! Form::textarea('differential_diagnosis', $fv('differential_diagnosis'), ['class' => 'form-control pi-caps', 'rows' => 2, 'id' => 'differential_diagnosis', 'placeholder' => __('clinic.cons_differential_diagnosis_ph')]) !!}
                    @include('consultation.partials.picker', ['list' => 'diagnosis', 'target' => '#differential_diagnosis', 'sep' => "\n"])
                </div>
            </div>
        </div>
    @endcomponent
    </div>

    {{-- Prescription --}}
    @if($can_prescribe)
    <div class="cf-sec" id="cf_sec_rx" data-step="{{ __('clinic.cf_step_rx') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.prescription')])
        {{-- PosInnova: a patient in a bed: what is on the medicine chart now --}}
        @if (! empty($on_chart) && $on_chart->isNotEmpty())
            <div id="rx_on_chart" style="background:#ecfeff;border:1px solid #a5f3fc;border-radius:10px;padding:10px 14px;margin-bottom:12px;color:#164e63">
                <strong>@lang('medchart.on_chart_now')</strong>
                <ul style="margin:6px 0;padding-left:18px">@foreach ($on_chart as $oc)<li>{{ $oc->drug_name }} {{ $oc->dose }} · {{ \App\Utils\MedicineChart::scheduleText($oc) }}{{ $oc->ends_at ? ' · ' . __('medchart.until', ['date' => $oc->ends_at->format('d/m')]) : '' }}</li>@endforeach</ul>
                @lang('medchart.on_chart_help') <a href="{{ url('admissions/' . $stay->id) }}#adm_mar" target="_blank">@lang('medchart.stop_on_chart')</a>
            </div>
        @endif
        <input type="hidden" name="rx_present" value="1">
        <p class="cf-hint">@lang('clinic.cf_hint_rx')</p>
        <div class="row">
            <div class="col-sm-8 col-sm-offset-2">
                <div class="form-group">
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fa fa-search"></i></span>
                        {!! Form::text('search_prescription_product', null, ['class' => 'form-control', 'id' => 'search_prescription_product', 'placeholder' => __('lang_v1.search_medicine'), 'autocomplete' => 'off']) !!}
                    </div>
                    <p class="help-block" style="margin-bottom:0;"><i class="fas fa-info-circle"></i> @lang('clinic.rx_search_hint', ['location' => optional($visit->location)->name ?: '-'])</p>
                </div>
            </div>
        </div>
        <style>
            .rx-avail { margin-top:3px; display:flex; flex-wrap:wrap; gap:3px 6px; align-items:center; font-size:11px; line-height:1.5; }
            .rx-avail .label { font-size:10.5px; font-weight:600; }
            .rx-ac-item { display:flex; flex-direction:column; gap:1px; padding:2px 0; }
            .rx-ac-free { font-style:italic; color:#92400e; }
            .rx-outside-lbl { font-weight:normal; font-size:12px; margin:4px 0 0; cursor:pointer; display:inline-flex; align-items:center; gap:4px; }
            .rx-over { font-size:11.5px; margin-top:3px; }
            #prescription_rows tr.rx-is-outside > td:first-child strong { text-decoration: none; color:#92400e; }
        </style>
        <div class="table-responsive">
            <table class="table table-bordered table-condensed" id="prescription_table">
                <thead>
                    <tr>
                        <th style="width:24%;">@lang('lang_v1.medicine')</th>
                        <th style="width:8%;">@lang('clinic.rx_strength')</th>
                        <th style="width:9%;">@lang('clinic.rx_route')</th>
                        <th style="width:11%;">@lang('lang_v1.dosage')</th>
                        <th style="width:13%;">@lang('lang_v1.frequency')</th>
                        <th style="width:11%;">@lang('lang_v1.duration')</th>
                        <th style="width:9%;">@lang('sale.qty')</th>
                        <th style="width:11%;">@lang('lang_v1.notes')</th>
                        <th style="width:4%;"><i class="fa fa-trash"></i></th>
                    </tr>
                </thead>
                <tbody id="prescription_rows"></tbody>
            </table>
        </div>
    @endcomponent
    </div>
    @endif

    {{-- Lab requests --}}
    @php
        // continuing: tests / studies already asked for in this consultation are marked
        $asked_tests = $lab_requests->flatMap->lines->pluck('lab_test_id')->filter()->flip()->all();
        $asked_studies = $imaging_requests->pluck('imaging_catalogue_id')->filter()->flip()->all();
        // PosInnova: tests and scans done in another facility (App\Utils\OutsideTests)
        $out_on = \App\Utils\OutsideTests::available() && \App\Utils\OutsideTests::canRequest();
        $out_lab_old = array_map('intval', (array) old('lab_outside_ids', []));
        $out_img_old = array_map('intval', (array) old('imaging_outside_ids', []));
    @endphp
    @php
        // PosInnova: the shared list of tests and scans (App\Utils\SharedTests): what is not set up here can be found
        $stp_on = \App\Utils\SharedTests::available();
        $lab_old = array_map('intval', (array) old('lab_test_ids', []));
        $img_old = array_map('intval', (array) old('imaging_catalogue_ids', []));
        $lab_groups = $lab_tests->count() > 12 ? $lab_tests->sortBy(fn ($t) => mb_strtolower(($t->category ?: 'zzz').' '.$t->name))->groupBy(fn ($t) => $t->category ?: '') : collect(['' => $lab_tests]);
        $img_groups = $imaging_catalogue->count() > 12 ? $imaging_catalogue->sortBy(fn ($t) => mb_strtolower(($t->modality ?: 'zzz').' '.$t->name))->groupBy(fn ($t) => $t->modality ?: '') : collect(['' => $imaging_catalogue]);
    @endphp
    {{-- (a correction asks for no new test: the box would be ignored - see the notice below) --}}
    @if(! $correcting && auth()->user()->can('lab_request.create') && ($lab_tests->isNotEmpty() || $stp_on))
    <div class="cf-sec" id="cf_sec_lab" data-step="{{ __('clinic.cf_step_lab') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.request_lab_tests')])
        <p class="cf-hint">@lang('clinic.cf_hint_lab')</p>
        @if(\App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::canRecord() && \App\Utils\ClinicProcedures::offered((int) session('user.business_id'))->isNotEmpty())
            <p class="cf-hint" id="lab_proc_hint"><i class="fas fa-user-md text-primary" aria-hidden="true"></i> @lang('procedures.lab_hint') <a href="#cf_sec_proc" onclick="var s=document.getElementById('cf_sec_proc'); if (s) { s.scrollIntoView({behavior:'smooth', block:'start'}); return false; }">@lang('procedures.box_title') ↓</a></p>
        @endif
        @if($lab_tests->isEmpty())
            <p class="alert alert-warning small" id="stp_none_lab" style="padding:6px 10px">@lang('shared_tests.none_set_up_lab')</p>
        @endif
        @foreach($lab_groups as $grp => $tests_in)
        @if($grp !== '' && $lab_groups->count() > 1)<h5 class="stp-cat-h">{{ $grp }}</h5>@endif
        <div class="row">
            @foreach($tests_in as $test)
                <div class="col-sm-4">
                    <div class="checkbox" data-find="{{ \App\Utils\SharedTests::findText($test, 'lab') }}">
                        <label>
                            <input type="checkbox" name="lab_test_ids[]" value="{{ $test->id }}" @checked(in_array($test->id, $lab_old, true)) @if(empty($test->price_pending)) data-pp-fee="{{ (float) $test->fee }}" @endif>
                            {{ $test->name }}
                            @if($test->code) <small class="text-muted">({{ $test->code }})</small> @endif
                            @if(! empty($test->price_pending)) <span class="label label-warning" title="{{ __('shared_tests.badge_pending_help') }}">@lang('shared_tests.badge_pending')</span> @endif
                            @if (isset($asked_tests[$test->id])) <span class="label label-info" title="{{ __('clinic.cr_already_asked_help') }}">@lang('clinic.cr_already_asked')</span> @endif
                        </label>
                        @if($out_on)
                            <label class="out-tick" title="{{ __('outside.tick_help') }}"><input type="checkbox" name="lab_outside_ids[]" value="{{ $test->id }}" class="out-tick-box" @checked(in_array($test->id, $out_lab_old, true))> @lang('outside.tick')</label>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @endforeach
        @if($stp_on)
            @include('clinic.shared_tests.partials.finder', ['stp_kind' => 'lab'])
        @endif
        <div class="row">
            <div class="col-sm-12">
                <div class="form-group">
                    {!! Form::label('lab_clinical_notes', __('lang_v1.clinical_notes') . ':') !!}
                    {!! Form::textarea('lab_clinical_notes', null, ['class' => 'form-control pi-points pi-quiet', 'rows' => 1, 'maxlength' => 2000, 'placeholder' => __('lang_v1.clinical_notes_placeholder')]) !!}
                </div>
            </div>
        </div>
    @endcomponent
    </div>
    @endif

    {{-- Imaging requests --}}
    @if(! $correcting && \App\Utils\ClinicSettings::sectionOn(session('user.business_id'), 'imaging') && auth()->user()->can('imaging_request.create') && ($imaging_catalogue->isNotEmpty() || $stp_on))
    <div class="cf-sec" id="cf_sec_img" data-step="{{ __('clinic.cf_step_img') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.request_imaging')])
        <p class="cf-hint">@lang('clinic.cf_hint_img')</p>
        @if($imaging_catalogue->isEmpty())
            <p class="alert alert-warning small" id="stp_none_imaging" style="padding:6px 10px">@lang('shared_tests.none_set_up_img')</p>
        @endif
        @foreach($img_groups as $grp => $studies_in)
        @if($grp !== '' && $img_groups->count() > 1)<h5 class="stp-cat-h">{{ $grp }}</h5>@endif
        <div class="row">
            @foreach($studies_in as $study)
                <div class="col-sm-4">
                    <div class="checkbox" data-find="{{ \App\Utils\SharedTests::findText($study, 'imaging') }}">
                        <label>
                            <input type="checkbox" name="imaging_catalogue_ids[]" value="{{ $study->id }}" @checked(in_array($study->id, $img_old, true)) @if(empty($study->price_pending)) data-pp-fee="{{ (float) $study->fee }}" @endif>
                            {{ $study->name }}
                            @if($study->modality) <small class="text-muted">({{ $study->modality }})</small> @endif
                            @if(! empty($study->price_pending)) <span class="label label-warning" title="{{ __('shared_tests.badge_pending_help') }}">@lang('shared_tests.badge_pending')</span> @endif
                            @if (isset($asked_studies[$study->id])) <span class="label label-info" title="{{ __('clinic.cr_already_asked_help') }}">@lang('clinic.cr_already_asked')</span> @endif
                        </label>
                        @if($out_on)
                            <label class="out-tick" title="{{ __('outside.tick_help') }}"><input type="checkbox" name="imaging_outside_ids[]" value="{{ $study->id }}" class="out-tick-box" @checked(in_array($study->id, $out_img_old, true))> @lang('outside.tick')</label>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @endforeach
        @if($stp_on)
            @include('clinic.shared_tests.partials.finder', ['stp_kind' => 'imaging'])
        @endif
    @endcomponent
    </div>
    @endif

    {{-- PosInnova: procedures done in the room (an endoscopy, a hearing test, stitches): billed, never sent to the lab --}}
    @if (! $correcting)
        @include('clinic.procedures.partials.box', ['pb_consultation' => $consultation ?? null])
        {{-- PosInnova: another price for this patient on a ticked procedure, lab test or scan (PatientPrice) --}}
        @include('clinic.partials.patient_price')
    @endif

    {{-- PosInnova: tests and scans done in another facility --}}
    @if($out_on && ! $correcting)
        @include('clinic.outside.partials.consult_box', ['out_contact_id' => $visit->contact_id, 'out_consultation' => $consultation ?? null])
    @endif

    {{-- PosInnova: correcting a finished consultation: no test is asked from here (the correction keeps the tests as
         they were); what was asked is listed, and new tests are asked on their own page, opened in a new tab --}}
    @if ($correcting && (auth()->user()->can('lab_request.create') || auth()->user()->can('imaging_request.create')))
    @php
        $corr_asked = $lab_requests->flatMap->lines->pluck('test_name')
            ->merge($imaging_requests->pluck('study_name'))->filter()->unique()->values();
        $corr_q = '?visit_id='.$visit->id.'&consultation_id='.$consultation->id;
    @endphp
    <div class="cf-sec" id="cf_sec_corr_tests" data-step="{{ __('clinic.cf_step_lab') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.corr_tests_title')])
        <p id="corr_tests_text" style="margin-bottom:8px">@lang('clinic.corr_tests_text') @if (\App\Utils\ClinicProcedures::available()) @lang('clinic.corr_tests_proc') @endif</p>
        @if ($corr_asked->isNotEmpty())
            <p style="margin-bottom:8px"><strong>@lang('clinic.corr_tests_asked')</strong> {{ $corr_asked->implode(', ') }}</p>
        @else
            <p class="text-muted" style="margin-bottom:8px">@lang('clinic.corr_tests_none')</p>
        @endif
        <div style="display:flex;flex-wrap:wrap;gap:8px">
            @can('lab_request.create')
                <a href="{{ action([\App\Http\Controllers\LabRequestController::class, 'create']).$corr_q }}" target="_blank" rel="noopener"
                   class="btn btn-primary" id="corr_lab_btn"><i class="fas fa-vial"></i> @lang('lang_v1.request_lab_tests')</a>
            @endcan
            @if (\App\Utils\ClinicSettings::sectionOn(session('user.business_id'), 'imaging'))
            @can('imaging_request.create')
                <a href="{{ action([\App\Http\Controllers\ImagingController::class, 'create']).$corr_q }}" target="_blank" rel="noopener"
                   class="btn btn-default" id="corr_img_btn"><i class="fas fa-x-ray"></i> @lang('lang_v1.request_imaging')</a>
            @endcan
            @endif
            @if (\App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::canRecord())
                <a href="{{ url('consultations/'.$consultation->id.'/procedures') }}" target="_blank" rel="noopener"
                   class="btn btn-default" id="corr_proc_btn"><i class="fas fa-user-md"></i> @lang('procedures.corr_add')</a>
            @endif
        </div>
    @endcomponent
    </div>
    @endif

    {{-- PosInnova: management plan and the review (when to come back) --}}
    <div class="cf-sec" id="cf_sec_plan" data-step="{{ __('clinic.cf_step_plan') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.cons_plan_and_review')])
        <p class="cf-hint">@lang('clinic.cf_hint_plan')</p>
        <div class="row">
            <div class="col-sm-7">
                <div class="form-group" style="margin-bottom:0;">
                    {!! Form::label('management_plan', __('clinic.cons_management_plan') . ':') !!}
                    {!! Form::textarea('management_plan', $fv('management_plan'), ['class' => 'form-control pi-points', 'rows' => 3, 'id' => 'management_plan', 'placeholder' => __('clinic.cons_management_plan_ph')]) !!}
                </div>
            </div>
            <div class="col-sm-5">
                <div class="form-group">
                    {!! Form::label('review_date', __('clinic.cons_review_date') . ':') !!}
                    <input type="date" name="review_date" id="review_date" class="form-control" @if (! $correcting) min="{{ date('Y-m-d') }}" @endif
                        value="{{ old('review_date', $c_edit && $c_edit->review_date ? $c_edit->review_date->format('Y-m-d') : '') }}">
                    <div class="review-quick" style="margin-top:6px;display:flex;flex-wrap:wrap;gap:5px;" id="review_quick">
                        @foreach ([3 => __('clinic.cons_review_in_days', ['n' => 3]), 7 => __('clinic.cons_review_in_week'), 14 => __('clinic.cons_review_in_weeks', ['n' => 2]), 30 => __('clinic.cons_review_in_month'), 90 => __('clinic.cons_review_in_months', ['n' => 3])] as $days => $lbl)
                            <button type="button" class="dl-chip review-in" data-days="{{ $days }}">{{ $lbl }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    {!! Form::label('review_notes', __('clinic.cons_review_notes') . ':') !!}
                    {!! Form::text('review_notes', $fv('review_notes'), ['class' => 'form-control pi-caps', 'maxlength' => 191, 'id' => 'review_notes', 'placeholder' => __('clinic.cons_review_notes_ph')]) !!}
                </div>
            </div>
        </div>
    @endcomponent
    </div>

    {{-- Actions --}}
    <div class="cf-sec" id="cf_sec_end" data-step="{{ __('clinic.cf_step_end') }}">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.referral_and_actions')])
        <p class="cf-hint">@lang($correcting ? 'clinic.corr_hint_end' : 'clinic.cf_hint_end')</p>
        <div class="row">
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('referral_to', __('lang_v1.refer_to_department') . ':') !!}
                    {!! Form::select('referral_to', $departments, $fv('referral_to'), ['class' => 'form-control select2']) !!}
                </div>
            </div>
            <div class="col-sm-4">
                <div class="form-group">
                    {!! Form::label('consultation_fee', __('lang_v1.consultation_fee') . ':') !!}
                    @if ($correcting)
                        <p class="form-control-static" id="corr_fee"><strong>{{ $num($c_edit->consultation_fee) }}</strong><br><small class="text-muted"><i class="fas fa-lock"></i> @lang('clinic.corr_fee_fixed')</small></p>
                    @elseif ($visit->fee_waived_at)
                        @include('clinic.procedures.partials.consult_fee')
                    @elseif (! empty($fee_billed))
                        {{-- PosInnova clinic: billed at check-in, never twice --}}
                        <p class="form-control-static"><i class="fas fa-check-circle text-success"></i>
                            @if (! empty($visit->subscription_period_id))
                                {{ __('clinic.covered_by_plan', ['plan' => optional($visit->package)->name]) }}</p>
                            @else
                                {{ __('clinic.billed_at_checkin', ['package' => optional($visit->package)->name ?: __('lang_v1.consultation_fee')]) }}</p>
                            @endif
                        {{-- PosInnova: free, or another price for this patient (App\Utils\VisitFee) --}}
                        @include('clinic.procedures.partials.consult_fee')
                    @else
                        {!! Form::text('consultation_fee', $c_edit ? $num($c_edit->consultation_fee) : $default_fee, ['class' => 'form-control input_number']) !!}
                    @endif
                </div>
            </div>
            {{-- admission only makes sense when the clinic uses wards --}}
            @if (\App\Utils\ClinicSettings::sectionOn(session('user.business_id'), 'wards') && empty($stay))
            <div class="col-sm-4">
                <div class="form-group">
                    <br>
                    <label class="checkbox-inline">
                        {!! Form::checkbox('admission_requested', 1, (bool) $fv('admission_requested', false)) !!}
                        @lang('lang_v1.request_admission')
                    </label>
                </div>
            </div>
            @endif
        </div>
        {{-- PosInnova: this patient needs an operation (App\Utils\SurgeryPlan) --}}
        @if (! $correcting) @include('theatre.asks.consult_box') @endif
    @endcomponent

    @if ($correcting)
    <div id="corr_end" style="max-width:760px;margin:0 auto 20px;padding:16px;border-radius:12px;background:#fffaeb;border:1px solid #fec84b;">
        <label for="correction_reason" style="font-size:15px;color:#7a2e0e;"><i class="fas fa-question-circle"></i> @lang('clinic.corr_reason') <span style="color:#b42318;">*</span></label>
        <textarea name="correction_reason" id="correction_reason" class="form-control pi-caps" rows="2" maxlength="2000" aria-describedby="correction_reason_err correction_reason_help"
            placeholder="{{ __('clinic.corr_reason_ph') }}">{{ old('correction_reason') }}</textarea>
        <div id="correction_reason_err" role="alert" hidden style="margin-top:6px;padding:8px 10px;border-radius:8px;background:#fef3f2;border:1px solid #fda29b;color:#b42318;font-weight:600;"><i class="fas fa-exclamation-circle"></i> @lang('clinic.corr_reason_required')</div>
        <p class="help-block" id="correction_reason_help" style="margin-bottom:12px;">@lang('clinic.corr_reason_help')</p>
        <div class="text-center">
            <button type="submit" name="action" value="correct" id="corr_save" class="tw-dw-btn tw-text-white tw-border-none tw-font-bold" style="background:#dc6803;">
                <i class="fas fa-check"></i> @lang('clinic.corr_save')
            </button>
            <a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'show'], [$c_edit->id]) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
        </div>
    </div>
    @else
    <div class="row">
        <div class="col-md-12 text-center" style="margin-bottom:20px;">
            <button type="submit" name="action" value="draft" class="tw-dw-btn tw-dw-btn-outline tw-font-bold" title="{{ __('clinic.cons_save_later_help') }}">
                <i class="fas fa-save"></i> @lang('clinic.cons_save_later')
            </button>
            @can('consultation.finalize')
                <button type="submit" name="action" value="final" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold">
                    <i class="fas fa-check"></i> @lang('lang_v1.finalize_consultation')
                </button>
            @endcan
            <a href="{{ action([\App\Http\Controllers\VisitController::class, 'show'], [$visit->id]) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
            <p class="help-block" style="margin-top:8px;"><i class="fas fa-info-circle"></i> <strong>@lang('clinic.cons_save_later'):</strong> @lang('clinic.cons_save_later_help')</p>
            @can('consultation.finalize')
                <p class="help-block" id="cf_final_help"><i class="fas fa-lock"></i> <strong>@lang('lang_v1.finalize_consultation'):</strong> @lang('clinic.cf_final_help')</p>
            @endcan
        </div>
    </div>
    @endif

    </div>

    {!! Form::close() !!}
</section>
@endsection

@section('javascript')
@include('consultation.partials.doctor_lists_js')
@include('consultation.exam.assets')
@include('clinic.partials.points_js')
<script>
/* PosInnova: the consultation form explains itself: the guide card (open the first time), the numbered parts */
(function () {
    var guide = document.getElementById('cf_guide'), KEY = 'pi_consult_guide_seen';
    var seen = false;
    try { seen = !!window.localStorage.getItem(KEY); } catch (e) { /* private mode */ }
    if (guide) {
        if (!seen) { guide.open = true; }
        guide.addEventListener('toggle', function () { if (!guide.open) { try { window.localStorage.setItem(KEY, '1'); } catch (e) { /* ignore */ } } });
    }

    var nav = document.getElementById('cf_steps');
    var secs = [].slice.call(document.querySelectorAll('#consultation_form .cf-sec'));
    if (!nav || !secs.length) { return; }
    secs.forEach(function (sec, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('data-sec', sec.id);
        b.innerHTML = '<span class="n">' + (i + 1) + '</span>';
        b.appendChild(document.createTextNode(sec.getAttribute('data-step')));
        b.addEventListener('click', function () { sec.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
        nav.appendChild(b);
    });
    function chip(sec) { return nav.querySelector('[data-sec="' + sec.id + '"]'); }

    // a tick on the parts that have something in them
    function filled(sec) {
        if (sec.id === 'cf_sec_end') { return false; } // the fee is filled in from the start: no tick for the last part
        var f = sec.querySelectorAll('input[type=text]:not([readonly]):not(#search_prescription_product), input[type=number], input[type=date], textarea');
        for (var i = 0; i < f.length; i++) { if (f[i].value && f[i].value.trim() !== '') { return true; } }
        return !!sec.querySelector('input[type=checkbox]:checked, input[type=radio]:checked, #prescription_rows tr, .ex-draw.ex-drawn, .cla-item, .attachment-item');
    }
    var t = null;
    function ticks() { secs.forEach(function (sec) { chip(sec).classList.toggle('has', filled(sec)); }); }
    function soon() { clearTimeout(t); t = setTimeout(ticks, 250); }
    var form = document.getElementById('consultation_form');
    form.addEventListener('input', soon);
    form.addEventListener('change', soon);
    if (window.MutationObserver) { new MutationObserver(soon).observe(form, { childList: true, subtree: true }); }
    ticks();

    // the step buttons stay at the top of the screen while the form is being scrolled
    var wrap = document.getElementById('cf_steps_wrap');
    function stick() {
        var w = wrap.getBoundingClientRect(), on = w.top < 0 && form.getBoundingClientRect().bottom > 160;
        if (on && !nav.classList.contains('cf-stuck')) { wrap.style.height = wrap.offsetHeight + 'px'; }
        nav.classList.toggle('cf-stuck', on);
        nav.style.left = on ? w.left + 'px' : '';
        nav.style.width = on ? w.width + 'px' : '';
        if (!on) { wrap.style.height = ''; }
    }
    window.addEventListener('scroll', stick, { passive: true, capture: true });
    window.addEventListener('resize', stick);
    stick();

    // the part being looked at
    if (window.IntersectionObserver) {
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) {
                if (!e.isIntersecting) { return; }
                secs.forEach(function (sec) { chip(sec).classList.toggle('on', sec === e.target); });
                var c = chip(e.target);
                if (nav.scrollWidth > nav.clientWidth) { nav.scrollTo({ left: c.offsetLeft - nav.clientWidth / 2 + c.offsetWidth / 2, behavior: 'smooth' }); }
            });
        }, { rootMargin: '-25% 0px -65% 0px' });
        secs.forEach(function (sec) { io.observe(sec); });
    }
})();
</script>
<script>
$(document).ready(function () {
    /* ---- the examination form: opens by itself for the specialty, or picked in the list ---- */
    var EX = @json($exam_js);
    var $exSel = $('#exam_template'), $exBody = $('#exam_form_body');
    var exPicked = !!$exSel.val(); // a form already there (continuing) or picked by hand stays
    function exLoad(id, cb) {
        $('.ex-box-empty').toggle(!id);
        if (!id) { $exBody.empty(); if (cb) { cb(true); } return; }
        $exBody.html('<p class="text-muted"><i class="fas fa-spinner fa-spin"></i></p>');
        $.get(EX.form_url, { template_id: id }).done(function (html) {
            $exBody.html(html);
            window.ExamForm.init($exBody[0]);
            if (window.PiPoints) { window.PiPoints.init($exBody[0]); }
            if (cb) { cb(true); }
        }).fail(function () { $exBody.empty(); toastr.error(EX.error); if (cb) { cb(false); } });
    }
    // for the script that brings back what was typed and not saved (consultation.partials.autosave_js)
    // extended, not replaced: the ICD-10 codes (consultation.partials.dx_codes) put readDx / setDx / dxText on it first
    window.ConsultForm = Object.assign(window.ConsultForm || {}, { addRx: null, loadExam: function (id, cb) { exPicked = true; $exSel.val(id).data('cur', id); exLoad(id, cb); } });
    function exSwitch(id, byHand) {
        var cur = $exSel.data('cur') || '';
        if (String(id) === String(cur)) { return; }
        if (cur && window.ExamForm.touched($exBody[0]) && !window.confirm(EX.switch_confirm)) {
            $exSel.val(cur);
            return;
        }
        $exSel.val(id).data('cur', id);
        if (byHand) { exPicked = true; }
        exLoad(id);
    }
    $exSel.data('cur', $exSel.val() || '');
    $exSel.on('change', function () { exSwitch($(this).val() || '', true); });
    function exForSpecialty() {
        if (exPicked) { return; }
        var sp = $('#consultation_type').val() === 'specialist' ? $.trim(($('#specialty').val() || '')).toLowerCase() : '';
        var t = sp ? (EX.templates || []).filter(function (x) { return x.specialties.indexOf(sp) >= 0; })[0] : null;
        var want = t ? String(t.id) : '';
        if (want !== String($exSel.val() || '')) {
            if (!want && window.ExamForm.touched($exBody[0])) { return; } // never drop a form being filled in
            exSwitch(want, false);
        }
    }
    $('#specialty, #consultation_type').on('change', exForSpecialty);

    // review: "in 1 week" fills the date
    $(document).on('click', '.review-in', function () {
        var d = new Date(); d.setDate(d.getDate() + parseInt($(this).data('days'), 10));
        var p = function (n) { return (n < 10 ? '0' : '') + n; };
        $('#review_date').val(d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate())).trigger('change');
        $('.review-in').removeClass('dl-on'); $(this).addClass('dl-on');
    });

    // Toggle specialty field
    $('#consultation_type').on('change', function () {
        if ($(this).val() === 'specialist') {
            $('.specialty_field').show();
        } else {
            $('.specialty_field').hide();
        }
    }).trigger('change');

    // BMI auto-calc
    function recalcBmi() {
        var w = parseFloat($('#vitals_weight').val());
        var h = parseFloat($('#vitals_height').val());
        if (w > 0 && h > 0) {
            var hm = h / 100;
            $('#bmi_display').val((w / (hm * hm)).toFixed(1));
        } else {
            $('#bmi_display').val('');
        }
    }
    $('.vitals-bmi').on('input', recalcBmi);
    recalcBmi();

    // continuing: refresh the lab / imaging results without leaving the form (and every minute)
    function refreshResults() {
        var $b = $('#consult_results_refresh');
        if (!$b.length) { return; }
        $b.find('i').addClass('fa-spin');
        $.get($b.data('url')).done(function (html) { $('#consult_results_body').html(html); })
            .always(function () { $b.find('i').removeClass('fa-spin'); });
    }
    $('#consult_results_refresh').on('click', refreshResults);
    if ($('#consult_results_refresh').length) { setInterval(refreshResults, 60000); }

    @if($can_prescribe)
    var rxIndex = 0;
    var RX_T = @json($rx_js_text);
    function rxEsc(s) {
        return $('<div>').text(s == null ? '' : String(s)).html();
    }
    function rxT(key, rep) {
        var s = RX_T[key] || key;
        $.each(rep || {}, function (k, v) { s = s.split(':' + k).join(v); });
        return s;
    }
    function rxNum(n) {
        n = parseFloat(n) || 0;
        return (Math.round(n * 100) / 100).toLocaleString();
    }
    // availability of one medicine at the visit's location, as small labels
    function rxAvailHtml(d) {
        var unit = d.unit ? ' ' + rxEsc(d.unit) : '';
        var cls = {in_stock: 'success', low: 'warning', out: 'danger', expired_only: 'danger', not_tracked: 'success', not_here: 'default'}[d.status] || 'default';
        var txt = {
            in_stock: rxT('rx_avail_in_stock', {qty: rxNum(d.here) + unit}),
            low: rxT('rx_avail_low', {qty: rxNum(d.here) + unit}),
            out: rxT('rx_avail_out'),
            expired_only: rxT('rx_avail_expired_only', {qty: rxNum(d.expired_here)}),
            not_tracked: rxT('rx_avail_not_tracked'),
            not_here: rxT('rx_avail_not_here', {location: rxEsc(RX_T._location)}),
        }[d.status];
        var h = '<span class="label label-' + cls + ' rx-avail-status" data-status="' + d.status + '">' + txt + '</span>';
        if (d.next_expiry && (d.status == 'in_stock' || d.status == 'low')) {
            h += d.expires_soon
                ? '<span class="text-warning rx-avail-expiry"><i class="fas fa-hourglass-half"></i> ' + rxT('rx_avail_expires_soon', {date: rxEsc(d.next_expiry_formatted)}) + '</span>'
                : '<span class="text-muted rx-avail-expiry">' + rxT('rx_avail_expiry', {date: rxEsc(d.next_expiry_formatted)}) + '</span>';
        }
        if (d.expired_here > 0 && d.status != 'expired_only') {
            h += '<span class="text-danger rx-avail-expired"><i class="fas fa-exclamation-triangle"></i> ' + rxT('rx_avail_expired_qty', {qty: rxNum(d.expired_here)}) + '</span>';
        }
        $.each(d.elsewhere || [], function (_, e) {
            h += '<span class="text-muted rx-avail-other"><i class="fas fa-warehouse"></i> ' + rxT('rx_avail_other_loc', {qty: rxNum(e.qty), location: rxEsc(e.location)}) + '</span>';
        });
        return '<div class="rx-avail">' + h + '</div>';
    }
    // PosInnova: a medicine the patient is allergic to (window.PiAllergy, from the allergy box): say so, ask why
    function rxAllergy($tr) {
        if (!window.PiAllergy || $tr.data('locked')) { return; }
        var name = $tr.data('free') == 1 ? ($tr.find('.rx_drug_name').val() || '') : ($tr.attr('data-name') || '');
        var hit = PiAllergy.match(name);
        var $box = $tr.find('.rx-alg');
        $tr.toggleClass('rx-has-alg', !!hit);
        if (!hit) { $box.remove(); return; }
        var m = ($tr.find('input[name$="[strength]"]').attr('name') || '').match(/^prescriptions\[(\d+)\]/);
        if (!m) { return; }
        var msg = hit.kind === 'same'
            ? @json(__('phealth.alg_hit_same')).replace(':allergy', hit.allergy).replace(':family', hit.label)
            : @json(__('phealth.alg_hit_related')).replace(':allergy', hit.allergy).replace(':family', hit.label);
        if (!$box.length) {
            var kept = $tr.data('reason') || '';
            $box = $('<div class="rx-alg" role="alert"><strong></strong><label class="sr-only"></label>' +
                '<input type="text" class="form-control input-sm rx-alg-reason" maxlength="191" minlength="3" required></div>');
            $box.find('label').text(PiAllergy.t.reason_label);
            $box.find('input').attr({ name: 'prescriptions[' + m[1] + '][allergy_reason]', placeholder: PiAllergy.t.reason_ph, 'aria-label': PiAllergy.t.reason_label }).val(kept);
            $tr.find('td:first').append($box);
        }
        $box.find('strong').html('<i class="fas fa-exclamation-triangle"></i> ' + rxEsc(msg));
    }
    if (window.PiAllergy) {
        PiAllergy.onChange.push(function () { $('#prescription_rows tr').each(function () { rxAllergy($(this)); }); });
    }
    $(document).on('input change', '#prescription_rows .rx_drug_name', function () { rxAllergy($(this).closest('tr')); });

    // "only N in stock here" under a line the clinic is to give, when the quantity is above it
    function rxCheckRow($tr) {
        var here = $tr.data('here');
        var outside = $tr.find('.rx_outside').is(':checked') || $tr.data('free') == 1;
        $tr.toggleClass('rx-is-outside', outside);
        var $w = $tr.find('.rx-over');
        var qty = parseFloat($tr.find('.rx_qty').val()) || 0;
        if (! outside && here !== undefined && here !== '' && here !== null && qty > parseFloat(here)) {
            $w.html('<i class="fas fa-exclamation-triangle"></i> ' + rxT('rx_qty_over_stock', {qty: rxNum(here)})).show();
        } else {
            $w.hide().empty();
        }
    }
    /*
     * Quantity from dosage x times a day x days, e.g. "1 tablet" x "3 times daily" x "5 days" = 15.
     * Only for counted forms (tablets, capsules, sachets...) and only until the doctor types a quantity.
     */
    function rxDose(s) {
        s = String(s || '').trim().toLowerCase();
        var m = s.match(/^(½|¼|¾|\d+(?:[.,]\d+)?(?:\s*\/\s*\d+)?)\s*(.*)$/);
        if (!m || !/(tab|comp|cp\b|cap|g[eé]l|sachet|amp|supp|vial|flacon|pessar|ovule|pill|pi[eè]ce|pc|unit)/.test(m[2])) { return null; }
        var n = m[1];
        if (n === '½') { return 0.5; } if (n === '¼') { return 0.25; } if (n === '¾') { return 0.75; }
        if (n.indexOf('/') > 0) { var f = n.split('/'); return parseFloat(f[0]) / parseFloat(f[1]); }
        return parseFloat(n.replace(',', '.'));
    }
    function rxPerDay(s) {
        s = String(s || '').toLowerCase();
        var m;
        if (/(prn|when needed|si besoin|as needed)/.test(s)) { return null; }
        if (/(stat|single dose|dose unique|immediately)/.test(s)) { return 'once'; }
        if ((m = s.match(/(?:every|toutes les)\s*(\d+)\s*(?:h|hours|heures)/))) { return 24 / parseInt(m[1], 10); }
        if (/(once a week|1 fois par semaine|weekly|hebdo)/.test(s)) { return 1 / 7; }
        if (/\bqds\b|\bqid\b/.test(s)) { return 4; }
        if (/\btds\b|\btid\b/.test(s)) { return 3; }
        if (/\bbd\b|\bbid\b|twice/.test(s)) { return 2; }
        if ((m = s.match(/(\d+)\s*(?:x|fois|times)/))) { return parseInt(m[1], 10); }
        if (/\bod\b|once|morning|night|matin|soir|nocte|mane|coucher/.test(s)) { return 1; }
        return null;
    }
    function rxDays(s) {
        s = String(s || '').toLowerCase();
        var m;
        if (/(single dose|dose unique)/.test(s)) { return 'once'; }
        if ((m = s.match(/(\d+)\s*(?:days?|jours?|j\b|d\b)/))) { return parseInt(m[1], 10); }
        if ((m = s.match(/(\d+)\s*(?:weeks?|semaines?|sem\b|wk)/))) { return 7 * parseInt(m[1], 10); }
        if ((m = s.match(/(\d+)\s*(?:months?|mois)/))) { return 30 * parseInt(m[1], 10); }
        return null;
    }
    function rxAutoQty($tr) {
        var $q = $tr.find('.rx_qty'), $hint = $tr.find('.rx-qty-hint');
        if ($q.data('manual')) { $hint.text(''); return; }
        var dose = rxDose($tr.find('input[name$="[dosage]"]').val());
        var per = rxPerDay($tr.find('input[name$="[frequency]"]').val());
        var days = rxDays($tr.find('input[name$="[duration]"]').val());
        var qty = null, how = '';
        if (dose && (per === 'once' || days === 'once')) {
            qty = dose; how = rxNum(dose);
        } else if (dose && per && days) {
            qty = dose * per * days; how = rxNum(dose) + ' × ' + rxNum(per) + ' × ' + days;
        }
        if (qty) {
            qty = Math.ceil(qty - 1e-9);
            $q.val(qty);
            $hint.text('= ' + how);
            rxCheckRow($tr);
        } else {
            $hint.text('');
        }
    }

    function addPrescriptionRow(item, existing) {
        var i = rxIndex++;
        var cell, attrs;
        var idField = item.id ? '<input type="hidden" name="prescriptions[' + i + '][id]" value="' + parseInt(item.id, 10) + '">' : '';
        if (item.locked) {
            // already given, or closed by the dispensary: shown as it is, kept on the prescription
            var $locked = $('<tr class="rx-locked" data-locked="1">' +
                '<td><strong>' + rxEsc(item.name) + '</strong>' + idField +
                    '<div class="rx-avail"><span class="label label-default"><i class="fas fa-lock"></i> ' + rxEsc(item.state_label || '') + '</span></div></td>' +
                '<td>' + rxEsc(item.strength || '-') + '</td><td>' + rxEsc(item.route || '-') + '</td>' +
                '<td>' + rxEsc(item.dosage || '-') + '</td><td>' + rxEsc(item.frequency || '-') + '</td><td>' + rxEsc(item.duration || '-') + '</td>' +
                '<td>' + rxNum(item.quantity) + '</td><td>' + rxEsc(item.notes || '') + '</td><td></td></tr>');
            $locked.appendTo('#prescription_rows');
            return;
        }
        if (item.free_text) {
            // not in the system: the typed name, always "to buy elsewhere"
            attrs = ' data-free="1"';
            cell = '<input type="text" name="prescriptions[' + i + '][drug_name]" class="form-control input-sm rx_drug_name" maxlength="191" required value="' + rxEsc(item.name) + '" aria-label="{{ __('lang_v1.medicine') }}">' + idField +
                '<div class="rx-avail"><span class="label label-warning"><i class="fas fa-store-slash"></i> ' + rxT('rx_not_in_stock_tag') + '</span></div>';
        } else {
            var outside = existing ? !!item.outside : !item.can_give;
            attrs = ' data-variation="' + parseInt(item.variation_id, 10) + '" data-status="' + rxEsc(item.status) + '"' + (item.here !== null && item.here !== undefined ? ' data-here="' + parseFloat(item.here) + '"' : '');
            cell = '<strong>' + rxEsc(item.name) + '</strong>' + (item.status ? rxAvailHtml(item) : '') + idField +
                '<input type="hidden" name="prescriptions[' + i + '][variation_id]" value="' + parseInt(item.variation_id, 10) + '">' +
                '<label class="rx-outside-lbl" title="' + rxEsc(rxT('rx_buys_outside_help')) + '"><input type="checkbox" class="rx_outside" name="prescriptions[' + i + '][outside]" value="1"' + (outside ? ' checked' : '') + '> ' + rxT('rx_buys_outside') + '</label>' +
                '<div class="rx-over text-warning" style="display:none;"></div>';
        }
        var field = function (name, list, ph) {
            return '<td><input type="text" name="prescriptions[' + i + '][' + name + ']" aria-label="' + rxEsc(RX_T['_label_' + name]) + '" class="form-control input-sm dl-ac" data-list="' + list + '" placeholder="' + rxEsc(ph) + '" value="' + rxEsc(existing ? item[name] : '') + '"></td>';
        };
        var row = '<tr' + attrs + '>' +
            '<td>' + cell + '</td>' +
            '<td><input type="text" name="prescriptions[' + i + '][strength]" aria-label="' + rxEsc(RX_T._label_strength) + '" class="form-control input-sm" maxlength="60" placeholder="' + rxEsc(RX_T._ph_strength) + '" value="' + rxEsc(existing ? item.strength : '') + '"></td>' +
            field('route', 'rx_route', RX_T._ph_route) +
            field('dosage', 'rx_dosage', '{{ __('lang_v1.dosage_eg') }}') +
            field('frequency', 'rx_frequency', '{{ __('lang_v1.frequency_eg') }}') +
            field('duration', 'rx_duration', '{{ __('lang_v1.duration_eg') }}') +
            '<td><input type="number" step="0.01" min="0" name="prescriptions[' + i + '][quantity]" aria-label="{{ __('sale.qty') }}" class="form-control input-sm rx_qty" value="' + (existing ? rxEsc(item.quantity) : '1') + '">' +
                '<small class="text-muted rx-qty-hint"></small></td>' +
            field('notes', 'rx_instruction', '') +
            '<td class="text-center"><a href="#" class="text-danger remove_rx_row" title="{{ __('messages.delete') }}"><i class="fa fa-trash"></i></a></td>' +
        '</tr>';
        var $tr = $(row).appendTo('#prescription_rows');
        if (existing) {
            $tr.find('.rx_qty').data('manual', 1); // what the doctor saved stays as it is
        }
        $tr.attr('data-name', item.name || '').data('reason', item.allergy_reason || '');
        rxCheckRow($tr);
        rxAllergy($tr);
        if (!existing) {
            $tr.find(item.free_text ? '.rx_drug_name' : 'input[name$="[strength]"]').trigger('focus');
        }
    }

    $('#search_prescription_product').autocomplete({
        source: function (request, response) {
            var term = $.trim(request.term);
            $.getJSON('{{ action([\App\Http\Controllers\ConsultationController::class, 'drugSearch']) }}', {
                term: term,
                visit_id: {{ (int) $visit->id }},
            }).done(function (data) {
                // last choice: a medicine the clinic does not have, typed as it is
                (data = data || []).push({free_text: true, name: term});
                response(data);
            }).fail(function () {
                response([{free_text: true, name: term}]);
            });
        },
        minLength: 2,
        delay: 250,
        autoFocus: true,
        focus: function () {
            return false; // keep what the doctor typed in the box
        },
        select: function (event, ui) {
            if (ui.item.free_text || ui.item.variation_id) {
                addPrescriptionRow(ui.item);
            }
            $(this).val('');
            return false;
        },
    }).on('keydown', function (e) {
        if (e.which == 13) {
            e.preventDefault(); // Enter picks the highlighted medicine; never submits the consultation
        }
    }).autocomplete('instance')._renderItem = function (ul, item) {
        var html = item.free_text
            ? '<div class="rx-ac-item rx-ac-free"><span><i class="fas fa-pen"></i> ' + rxT('rx_free_text_option', {name: rxEsc(item.name)}) + '</span></div>'
            : '<div class="rx-ac-item"><span>' + rxEsc(item.name) + (window.PiAllergy && PiAllergy.match(item.name) ? ' <span class="rx-alg-tag"><i class="fas fa-exclamation-triangle"></i> ' + rxEsc(PiAllergy.t.hit_tag) + '</span>' : '') + '</span>' + rxAvailHtml(item) + '</div>';
        return $('<li>').append(html).appendTo(ul);
    };

    $(document).on('input change', '#prescription_rows .rx_qty, #prescription_rows .rx_outside', function () {
        rxCheckRow($(this).closest('tr'));
    });
    // a quantity typed by the doctor is theirs; dosage / frequency / duration fill it in until then
    $(document).on('input', '#prescription_rows .rx_qty', function (e) {
        if (e.originalEvent) { $(this).data('manual', 1); $(this).closest('tr').find('.rx-qty-hint').text(''); }
    });
    $(document).on('input change', '#prescription_rows input[name$="[dosage]"], #prescription_rows input[name$="[frequency]"], #prescription_rows input[name$="[duration]"]', function () {
        rxAutoQty($(this).closest('tr'));
    });

    window.ConsultForm.addRx = addPrescriptionRow;
    // continuing a consultation: its prescription as saved
    $.each(@json($rx_rows), function (_, item) { addPrescriptionRow(item, true); });
    $(document).on('click', '.remove_rx_row', function (e) {
        e.preventDefault();
        $(this).closest('tr').remove();
    });
    @endif

    __page_leave_confirmation('#consultation_form');
});
</script>
@if ($correcting)
<script>
// a correction is not saved without its reason: said under the field at once, not in a browser bubble
(function () {
    var form = document.getElementById('consultation_form'), r = document.getElementById('correction_reason'), err = document.getElementById('correction_reason_err');
    if (!form || !r) { return; }
    function bad() { return r.value.replace(/\s+/g, ' ').trim().length < 3; }
    form.addEventListener('submit', function (e) {
        if (!bad()) { return; }
        e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation(); // (common.js would lock the Save button)
        err.hidden = false;
        r.style.borderColor = '#f04438';
        r.scrollIntoView({ block: 'center', behavior: 'smooth' });
        r.focus({ preventScroll: true });
    }, true);
    r.addEventListener('input', function () { if (!bad()) { err.hidden = true; r.style.borderColor = ''; } });
})();
</script>
@endif
@if (! $correcting)
<script>
// "Finalize Consultation": first the whole consultation on one page, to read again (the app's check window).
// "Save for later" goes straight through.
(function () {
    var form = document.getElementById('consultation_form');
    if (!form) { return; }
    var K = {!! json_encode([
        'title' => __('clinic.cfin_title'), 'intro' => __('clinic.cfin_intro'), 'check' => __('clinic.cfin_check'), 'yes' => __('clinic.cfin_yes'),
        'patient' => __('clinic.cfin_patient'), 'patient_v' => trim($patient->name . (optional($pd)->file_number ? ' · ' . $pd->file_number : '')),
        'type' => __('lang_v1.consultation_type'), 'complaint' => __('lang_v1.chief_complaint'), 'vitals' => __('clinic.cfin_vitals'),
        'exam' => __('clinic.cfin_exam'), 'exam_notes' => __('lang_v1.examination_notes'), 'diagnosis' => __('lang_v1.diagnosis'),
        'differential' => __('clinic.cons_differential_diagnosis'), 'rx' => __('clinic.cfin_rx'), 'lab' => __('clinic.cfin_lab'), 'img' => __('clinic.cfin_img'),
        'plan' => __('clinic.cons_management_plan'), 'review' => __('clinic.cfin_review'), 'referral' => __('clinic.cfin_referral'),
        'none' => __('clinic.cfin_none'), 'outside' => __('clinic.cfin_outside'), 'no_diag' => __('clinic.cfin_no_diag'),
        'fee' => __('clinic.cfin_fee'), 'covered' => __('clinic.cfin_covered'),
        'codes' => __('phealth.dx_label'), 'no_codes' => __('phealth.dx_none_yet'),
    ]) !!};
    var go = false;
    var val = function (n) { var f = form.querySelector('[name="' + n + '"]'); if (!f) { return ''; } if (f.tagName === 'SELECT') { var o = f.selectedOptions[0]; return f.value !== '' && o ? o.textContent.trim() : ''; } return (f.value || '').trim(); };
    var names = function (sel) { return [].map.call(form.querySelectorAll(sel + ':checked'), function (c) { var l = c.closest('label'); return l ? l.textContent.replace(/\s+/g, ' ').trim() : ''; }).filter(Boolean); };
    function vitals() {
        var v = [], bp = val('vitals_bp_systolic') && val('vitals_bp_diastolic') ? val('vitals_bp_systolic') + '/' + val('vitals_bp_diastolic') : '';
        if (bp) { v.push('BP ' + bp); }
        if (val('vitals_temperature')) { v.push(val('vitals_temperature') + ' °C'); }
        if (val('vitals_pulse')) { v.push('Pulse ' + val('vitals_pulse')); }
        if (val('vitals_resp_rate')) { v.push('RR ' + val('vitals_resp_rate')); }
        if (val('vitals_spo2')) { v.push('SpO2 ' + val('vitals_spo2') + '%'); }
        if (val('vitals_weight')) { v.push(val('vitals_weight') + ' kg'); }
        if (val('vitals_height')) { v.push(val('vitals_height') + ' cm'); }
        return v.join(' · ');
    }
    // PosInnova: the fee billed at check-in: as it is, free, or the price typed for this patient, and why
    function feeSays() {
        var on = document.querySelector('#cf_fee input[name=vf_mode]:checked'), free = document.getElementById('cf_fee_waived');
        if (!on) { return free ? free.textContent.trim() : ''; }
        return on.closest('label').textContent.trim() + (on.value === 'other' ? ': ' + val('vf_amount') : '') + (on.value === 'keep' ? '' : ' · ' + val('vf_reason'));
    }
    function rx() {
        return [].map.call(document.querySelectorAll('#prescription_rows tr'), function (tr) {
            var f = function (n) { var e = tr.querySelector('[name$="[' + n + ']"]'); return e ? e.value.trim() : ''; };
            var name = tr.querySelector('.rx_drug_name') ? tr.querySelector('.rx_drug_name').value.trim() : ((tr.querySelector('td strong') || {}).textContent || '').trim();
            if (tr.getAttribute('data-locked')) { var tds = tr.querySelectorAll('td'); return name + ' · ' + [tds[3], tds[4], tds[5]].map(function (t) { return t ? t.textContent.trim() : ''; }).filter(function (x) { return x && x !== '-'; }).join(', '); }
            var how = [f('strength'), f('dosage'), f('frequency'), f('duration')].filter(Boolean).join(', ');
            var out = tr.querySelector('.rx_outside') && tr.querySelector('.rx_outside').checked;
            return '• ' + name + (how ? ' · ' + how : '') + (f('quantity') ? ' · ×' + f('quantity') : '') + (out ? ' (' + K.outside + ')' : '');
        }).filter(function (x) { return x.replace(/[•\s·]/g, ''); }).join('\n');
    }
    form.addEventListener('submit', function (e) {
        var by = e.submitter;
        if (!by || by.value !== 'final' || !window.PosConfirm || !PosConfirm.enabled('consultation_final')) { return; } // (record-confirm.js loads after this page's scripts)
        if (go) { go = false; return; }
        e.preventDefault(); e.stopImmediatePropagation(); e.stopPropagation(); // (common.js would lock the buttons)
        setTimeout(function () { form.querySelectorAll('button[type=submit]').forEach(function (b) { b.disabled = false; }); }, 0);
        var tpl = document.getElementById('exam_template'), fee = form.querySelector('[name="consultation_fee"]');
        var feeV = fee ? (window.__number_uf ? __number_uf(fee.value) : parseFloat(fee.value)) || 0 : null;
        var exam = tpl && tpl.value ? tpl.selectedOptions[0].textContent.trim() : '';
        var d = {
            kind: 'consultation_final', title: K.title, intro: K.intro, check: K.check, yes: K.yes,
            rows: [
                [K.patient, K.patient_v],
                [K.type, [val('consultation_type'), val('specialty')].filter(Boolean).join(' · ')],
                [K.complaint, val('chief_complaint')],
                [K.vitals, vitals()],
                [K.exam, exam],
                [K.exam_notes, val('examination_notes')],
                [K.diagnosis, val('diagnosis') || K.no_diag, val('diagnosis') ? 'strong' : 'warn'],
                [K.codes, (window.ConsultForm && ConsultForm.dxText ? ConsultForm.dxText() : '') || K.no_codes, (window.ConsultForm && ConsultForm.dxText && ConsultForm.dxText()) ? 'strong' : 'warn'],
                [K.differential, val('differential_diagnosis')],
                [K.rx, rx() || K.none],
                [K.lab, names('input[name="lab_test_ids[]"]').concat(window.StpPicks ? StpPicks.text('lab') : []).join('\n')],
                [K.img, names('input[name="imaging_catalogue_ids[]"]').concat(window.StpPicks ? StpPicks.text('imaging') : []).join('\n')],
                [K.plan, val('management_plan')],
                [K.review, val('review_date') ? val('review_date').split('-').reverse().join('/') + (val('review_notes') ? ' · ' + val('review_notes') : '') : ''],
                [K.referral, val('referral_to')],
                fee ? null : [K.fee, feeSays() || K.covered],
            ].filter(function (r) { return r && r[1] != null && String(r[1]).trim() !== ''; }),
        };
        if (fee) { d.amount = feeV; d.amountLabel = K.fee; }
        PosConfirm.ask(d, function () {
            go = true;
            form.requestSubmit ? form.requestSubmit(by) : $(by).trigger('click');
        });
    }, true);
})();
</script>
@endif
@include('consultation.partials.autosave_js')
@endsection
