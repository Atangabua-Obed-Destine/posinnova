@extends('layouts.app')
@section('title', __('clinic.check_in_patient'))

@php
    $fmt = function ($n) { return app(\App\Utils\Util::class)->num_f((float) $n); };
    $old_doctor = old('doctor_id', ! empty($appointment) ? $appointment->doctor_id : (count($doctors) == 1 ? array_key_first($doctors) : null));
    $old_package = old('package_id', optional($packages->first())->id);
@endphp

@section('css')
<style>
    .ci-cards { display: flex; flex-wrap: wrap; gap: 10px; }
    .ci-card { position: relative; flex: 1 1 200px; max-width: 320px; border: 2px solid #e2e8f0; border-radius: 10px;
        padding: 12px 14px; cursor: pointer; background: #fff; margin: 0; font-weight: normal; }
    .ci-card:hover { border-color: #93c5fd; }
    .ci-card input { position: absolute; opacity: 0; pointer-events: none; }
    .ci-card.is-on { border-color: #2563eb; background: #eff6ff; }
    .ci-card .ci-title { font-weight: 700; font-size: 15px; color: #0f172a; }
    .ci-card .ci-sub { color: #64748b; font-size: 12px; margin-top: 2px; }
    .ci-card .ci-spec { display: inline-block; margin-top: 4px; padding: 1px 9px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #f1f5f9; color: #475569; }
    .ci-card .ci-spec.is-sp { background: #ede9fe; color: #5b21b6; }
    .ci-card.ci-hide { display: none; }
    .ci-find { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; margin-bottom: 10px; }
    .ci-search { position: relative; flex: 1 1 240px; max-width: 360px; }
    .ci-search i { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #94a3b8; }
    .ci-search input { width: 100%; min-height: 38px; padding: 6px 10px 6px 32px; border: 1px solid #cbd5e1; border-radius: 10px; }
    .ci-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .ci-chip { min-height: 32px; padding: 4px 12px; border-radius: 999px; border: 1px solid #cbd5e1; background: #fff; font-size: 13px; font-weight: 600; color: #334155; }
    .ci-chip.on { background: #2563eb; border-color: #2563eb; color: #fff; }
    .ci-none { color: #64748b; margin: 4px 0 10px; }
    .ci-none[hidden] { display: none; }
    .ci-card .ci-price { font-weight: 700; font-size: 18px; color: #1d4ed8; margin-top: 6px; }
    .ci-card .ci-covers { color: #334155; font-size: 12px; white-space: pre-line; margin-top: 6px; }
    .ci-step { font-weight: 700; color: #334155; margin: 4px 0 10px; }
</style>
@endsection

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('clinic.check_in_patient')
            <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('clinic.check_in_sub')</small>
        </h1>
    </section>

    <section class="content">
        {!! Form::open(['url' => action([\App\Http\Controllers\VisitController::class, 'store']), 'method' => 'post', 'id' => 'visit_form']) !!}
        {!! Form::hidden('type', 'opd', ['id' => 'visit_type_hidden']) !!}
        @if (! empty($appointment))
            {!! Form::hidden('appointment_id', $appointment->id) !!}
            <div class="callout callout-info" style="margin-bottom:12px;">
                <i class="fas fa-calendar-check"></i> {{ __('clinic.appt_checkin_from', ['time' => $appointment->start, 'doctor' => trim(optional($appointment->doctor)->user_full_name)]) }}
            </div>
        @endif

        @component('components.widget', ['class' => 'box-solid'])
            <div class="ci-step">1. @lang('lang_v1.patient')</div>
            <div class="row">
                <div class="col-sm-6">
                    <div class="form-group">
                        <div class="input-group">
                            <span class="input-group-addon"><i class="fas fa-user-injured"></i></span>
                            <select name="contact_id" id="visit_patient_id" class="form-control" required style="width:100%;" aria-label="{{ __('lang_v1.patient') }}">
                                @if(!empty($preselected_patient))
                                    <option value="{{ $preselected_patient->id }}" selected>
                                        {{ $preselected_patient->name }}
                                        @if(optional($preselected_patient->patientDetails)->file_number)
                                            ({{ $preselected_patient->patientDetails->file_number }})
                                        @endif
                                    </option>
                                @endif
                            </select>
                        </div>
                        @can('patient.create')
                        <p class="help-block">
                            @lang('lang_v1.patient_not_found_hint')
                            {{-- PosInnova: register right here, in a dialog; the new patient is then picked for check-in --}}
                            <a href="#" class="pos-tap-link" id="quick_patient_open" data-toggle="modal" data-target="#quick_patient_modal">@lang('lang_v1.add_patient')</a>
                        </p>
                        @endcan
                        @if (empty($preselected_patient) && \App\Utils\Campaigns::on(session('user.business_id')) && \App\Campaign::forBusiness(session('user.business_id'))->where('ends_on', '>=', today()->subYear()->toDateString())->exists()){{-- PosInnova: health campaigns (App\Utils\Campaigns) --}}
                            <p class="help-block"><a href="{{ url('campaigns/slip') }}" class="pos-tap-link" id="ci_slip">@lang('campaign.slip_link')</a></p>
                        @endif
                        <div id="quick_patient_done" class="alert alert-success" style="display:none; margin:6px 0 0; padding:8px 12px;"></div>
                        {{-- PosInnova: what the file still lacks (booked online, registered in a hurry), completed before check-in --}}
                        @php $pf_age = old('pf_dob_mode') === 'age'; @endphp
                        <div id="ci_profile" class="alert alert-warning" style="display:none; margin:8px 0 0; padding:10px 12px;">
                            <strong>@lang('lang_v1.pf_complete_title')</strong>
                            <div class="row" style="margin-top:6px;">
                                <div class="col-sm-5" id="ci_pf_sex_wrap" style="display:none;">
                                    <label for="pf_sex">@lang('lang_v1.sex') *</label>
                                    <select name="pf_sex" id="pf_sex" class="form-control">
                                        <option value="">@lang('messages.please_select')</option>
                                        <option value="F" @selected(old('pf_sex') === 'F')>@lang('lang_v1.female')</option>
                                        <option value="M" @selected(old('pf_sex') === 'M')>@lang('lang_v1.male')</option>
                                    </select>
                                </div>
                                <div class="col-sm-7" id="ci_pf_dob_wrap" style="display:none;">
                                    <input type="hidden" name="pf_dob_mode" id="pf_dob_mode" value="{{ $pf_age ? 'age' : 'date' }}">
                                    <div id="ci_pf_date" @if($pf_age) style="display:none;" @endif>
                                        <label for="pf_date_of_birth">@lang('lang_v1.dob') *</label>
                                        <input type="date" name="pf_date_of_birth" id="pf_date_of_birth" class="form-control" max="{{ date('Y-m-d') }}" value="{{ old('pf_date_of_birth') }}">
                                        <a href="#" id="ci_pf_to_age" style="font-size:12px;">@lang('lang_v1.pf_dob_unknown')</a>
                                    </div>
                                    <div id="ci_pf_age" @unless($pf_age) style="display:none;" @endunless>
                                        <label for="pf_age_value">@lang('lang_v1.pf_age') *</label>
                                        <div style="display:flex;gap:6px;">
                                            <input type="number" min="0" max="120" name="pf_age_value" id="pf_age_value" class="form-control" value="{{ old('pf_age_value') }}">
                                            <select name="pf_age_unit" class="form-control" style="max-width:120px;">
                                                <option value="years" @selected(old('pf_age_unit', 'years') === 'years')>@lang('lang_v1.pf_years')</option>
                                                <option value="months" @selected(old('pf_age_unit') === 'months')>@lang('lang_v1.pf_months')</option>
                                            </select>
                                        </div>
                                        <a href="#" id="ci_pf_to_date" style="font-size:12px;">@lang('lang_v1.pf_dob_known')</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                @if ($wards_on)
                    <div class="col-sm-3">
                        <div class="form-group">
                            {!! Form::select('type_select', ['opd' => __('lang_v1.visit_type_opd'), 'inpatient' => __('lang_v1.visit_type_inpatient')], old('type', 'opd'), ['class' => 'form-control', 'id' => 'visit_type_select']) !!}
                        </div>
                    </div>
                @endif
            </div>

            <div class="opd-only">
                @if (! empty($doctors))
                    <div class="ci-step">2. @lang('clinic.doctor')</div>
                    @php
                        $specialties = $specialties ?? [];
                        $sp_used = collect($specialties)->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
                    @endphp
                    @if (count($doctors) > 1)
                        <div class="ci-find" id="ci_find">
                            <div class="ci-search"><i class="fas fa-search"></i>
                                <input type="search" id="ci_doc_search" placeholder="{{ __('clinic.sp_search') }}" aria-label="{{ __('clinic.sp_search') }}" autocomplete="off"></div>
                            @if (count($sp_used))
                                <div class="ci-chips" role="group" aria-label="{{ __('clinic.sp_specialists') }}">
                                    <button type="button" class="ci-chip on" data-f="all">{{ __('clinic.sp_all') }}</button>
                                    <button type="button" class="ci-chip" data-f="general">{{ __('clinic.sp_generals') }}</button>
                                    <button type="button" class="ci-chip" data-f="specialist">{{ __('clinic.sp_specialists') }}</button>
                                    @foreach ($sp_used as $sp)
                                        <button type="button" class="ci-chip" data-f="sp:{{ $sp }}">{{ $sp }}</button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                    <div class="ci-cards" id="ci_doctors" style="margin-bottom:6px;">
                        @foreach ($doctors as $doc_id => $doc_name)
                            @php $sp = $specialties[$doc_id] ?? null; @endphp
                            <label class="ci-card {{ $old_doctor == $doc_id ? 'is-on' : '' }}" data-name="{{ $doc_name }}" data-spec="{{ $sp }}">
                                <input type="radio" name="doctor_id" value="{{ $doc_id }}" {{ $old_doctor == $doc_id ? 'checked' : '' }}>
                                <div class="ci-title"><i class="fas fa-user-md"></i> {{ $doc_name }}</div>
                                <div class="ci-spec {{ $sp ? 'is-sp' : '' }}">{{ $sp ?: __('clinic.sp_general') }}</div>
                                <div class="ci-sub">{{ __('clinic.n_waiting', ['n' => $waiting[$doc_id] ?? 0]) }}</div>
                            </label>
                        @endforeach
                    </div>
                    <p class="ci-none" id="ci_doc_none" hidden>{{ __('clinic.sp_none_match') }} <a href="#" id="ci_doc_all">{{ __('clinic.sp_show_all') }}</a></p>
                    <div style="margin-bottom:10px;"></div>
                @endif

                {{-- PosInnova: here for a consultation, or for a procedure only (no consultation fee) --}}
                @include('clinic.procedures.partials.checkin')

                @if ($has_plans)
                    {{-- monthly plan of the chosen patient, filled in by the script below --}}
                    <div id="plan_box" style="margin-bottom:10px;"></div>
                @endif
                @if ($has_cover)
                    {{-- a return visit covered by a consultation already paid for, filled in by the script below --}}
                    <div id="cover_box" style="margin-bottom:10px;"></div>
                @endif

                <div id="ci_consult">
                @if ($packages->isNotEmpty())
                    <div class="ci-step">{{ (empty($doctors) ? 2 : 3) + ($procedures->isNotEmpty() ? 1 : 0) }}. @lang('clinic.package')</div>
                    <div class="ci-cards" style="margin-bottom:8px;">
                        @foreach ($packages as $p)
                            <label class="ci-card {{ $old_package == $p->id ? 'is-on' : '' }}">
                                <input type="radio" name="package_id" value="{{ $p->id }}" {{ $old_package == $p->id ? 'checked' : '' }}>
                                <div class="ci-title">{{ $p->name }}</div>
                                <div class="ci-price js-fee-price" data-key="{{ $p->id }}" data-clinic="{{ $fmt($p->price) }}">{{ $fmt($p->price) }}</div>
                                <div class="ci-sub js-fee-own" style="display:none;"><i class="fas fa-user-md"></i> @lang('clinic.fee_doctor_price')</div>
                                @if ($p->description)<div class="ci-covers">{{ $p->description }}</div>@endif
                            </label>
                        @endforeach
                    </div>
                @elseif ($default_fee > 0 || collect($fee_overrides)->contains(fn ($r) => isset($r[0])))
                    {{-- no packages: one consultation fee, the chosen doctor's own when they have one --}}
                    <p class="text-muted" id="fee_line"><i class="fas fa-info-circle"></i>
                        @lang('clinic.fee_checkin_label') <strong class="js-fee-price" data-key="0" data-clinic="{{ $fmt($default_fee) }}" style="color:#1d4ed8; font-size:16px;">{{ $fmt($default_fee) }}</strong>
                        <span class="js-fee-own" style="display:none;">· <i class="fas fa-user-md"></i> @lang('clinic.fee_doctor_price')</span>
                        <br><small>@lang('clinic.fee_checkin_help')</small></p>
                @endif
                </div>

                <p class="help-block">
                    <i class="fas fa-cash-register"></i>
                    {{ $pay_first ? __('clinic.checkin_pay_first_note') : __('clinic.checkin_pay_after_note') }}
                </p>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid'])
            <div class="row">
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('visit_date', __('lang_v1.date') . ':*') !!}
                        {!! Form::date('visit_date', old('visit_date', \Carbon::today()->format('Y-m-d')), ['class' => 'form-control', 'required']) !!}
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('location_id', __('purchase.business_location') . ':') !!}
                        {!! Form::select('location_id', $business_locations, old('location_id', $business_locations->keys()->first()), ['class' => 'form-control select2']) !!}
                    </div>
                </div>
                <div class="col-sm-5">
                    <div class="form-group">
                        {!! Form::label('notes', __('lang_v1.additional_notes') . ':') !!}
                        {!! Form::text('notes', old('notes'), ['class' => 'form-control', 'placeholder' => __('clinic.checkin_notes_placeholder')]) !!}
                    </div>
                </div>
            </div>
        @endcomponent

        <div class="row">
            <div class="col-md-12 text-center" style="margin-bottom:20px;">
                <button type="submit" class="tw-dw-btn tw-dw-btn-lg tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold" id="checkin_submit">
                    <i class="fas fa-sign-in-alt"></i> @lang('clinic.check_in')
                </button>
                <a href="{{ action([\App\Http\Controllers\VisitController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
            </div>
        </div>

        {!! Form::close() !!}
    </section>

    {{-- PosInnova: register a new patient without leaving check-in --}}
    @can('patient.create')
    <div class="modal fade" id="quick_patient_modal" tabindex="-1" role="dialog" aria-labelledby="quick_patient_title">
        <div class="modal-dialog modal-lg" role="document" style="max-width:1100px; width:auto; margin-left:auto; margin-right:auto;">
            <div class="modal-content" style="border-radius:10px; overflow:hidden;">
                <form id="quick_patient_form" action="{{ action([\App\Http\Controllers\PatientController::class, 'store']) }}" method="post" autocomplete="off">
                    @csrf
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('messages.close') }}"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="quick_patient_title"><i class="fas fa-user-plus"></i> @lang('clinic.pf_quick_title')</h4>
                    </div>
                    <div class="modal-body" style="background:#f3f4f6; max-height:calc(100vh - 190px); overflow-y:auto;">
                        @include('patient.partials.form_fields', ['pf_quick' => true])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="tw-dw-btn tw-dw-btn-outline" data-dismiss="modal">@lang('messages.cancel')</button>
                        <button type="submit" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold" id="quick_patient_save">
                            <i class="fas fa-save"></i> <span>@lang('messages.save')</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endcan
@endsection

@section('javascript')
    <script>
        // find a doctor by name or specialty; the chosen doctor never disappears
        (function () {
            var box = document.getElementById('ci_doctors');
            if (! box || ! document.getElementById('ci_find')) { return; }
            var q = document.getElementById('ci_doc_search'), none = document.getElementById('ci_doc_none'), filter = 'all';
            var fold = function (s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); };
            function apply() {
                var words = fold(q.value).split(/\s+/).filter(Boolean), shown = 0;
                box.querySelectorAll('.ci-card').forEach(function (c) {
                    var sp = c.getAttribute('data-spec') || '', hay = fold(c.getAttribute('data-name') + ' ' + (sp || @json(__('clinic.sp_general'))));
                    var ok = words.every(function (w) { return hay.indexOf(w) >= 0; });
                    if (filter === 'general') { ok = ok && ! sp; }
                    else if (filter === 'specialist') { ok = ok && !! sp; }
                    else if (filter.indexOf('sp:') === 0) { ok = ok && sp === filter.slice(3); }
                    if (c.querySelector('input').checked) { ok = true; }
                    c.classList.toggle('ci-hide', ! ok);
                    if (ok) { shown++; }
                });
                none.hidden = shown > 0;
            }
            q.addEventListener('input', apply);
            document.querySelectorAll('#ci_find .ci-chip').forEach(function (b) {
                b.addEventListener('click', function () {
                    document.querySelectorAll('#ci_find .ci-chip').forEach(function (x) { x.classList.toggle('on', x === b); });
                    filter = b.getAttribute('data-f'); apply();
                });
            });
            document.getElementById('ci_doc_all').addEventListener('click', function (e) {
                e.preventDefault(); q.value = ''; filter = 'all';
                document.querySelectorAll('#ci_find .ci-chip').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-f') === 'all'); });
                apply(); q.focus();
            });
        })();

        $(document).ready(function () {
            $('#visit_patient_id').select2({
                ajax: {
                    url: '{{ route('patients.search') }}',
                    dataType: 'json',
                    delay: 250,
                    data: function (params) {
                        return { q: params.term };
                    },
                    processResults: function (data) {
                        return { results: data.results };
                    },
                },
                minimumInputLength: 1,
                placeholder: '{{ __('lang_v1.search_patient') }}',
                width: '100%',
            });

            // selectable cards
            $(document).on('change', '.ci-card input[type=radio]', function () {
                $('input[name="' + this.name + '"]').closest('.ci-card').removeClass('is-on');
                $(this).closest('.ci-card').addClass('is-on');
            });

            // in-patient visits go to the ward, not the consulting-room queue
            $('#visit_type_select').on('change', function () {
                var v = $(this).val();
                $('#visit_type_hidden').val(v);
                $('.opd-only').toggle(v === 'opd');
            }).trigger('change');

            @if ($has_plans)
            // What the patient's monthly plan covers on the visit date.
            var planBlocks = false, planSeq = 0; // only the latest answer counts (the patient field can fire twice)
            function loadPlan() {
                var mine = ++planSeq;
                var cid = $('#visit_patient_id').val();
                var $box = $('#plan_box').empty();
                planBlocks = false;
                $('#checkin_submit').prop('disabled', false);
                $('input[name=package_id][value=plan]').closest('.ci-card').remove();
                if (! cid) { return; }
                $.getJSON('{{ action([\App\Http\Controllers\ClinicPlanController::class, 'coverage']) }}', { contact_id: cid, date: $('input[name=visit_date]').val() }, function (c) {
                    if (mine !== planSeq) { return; }
                    $box.empty();
                    $('input[name=package_id][value=plan]').closest('.ci-card').remove();
                    if (! c || c.state === 'none') { return; }
                    if (c.covers) {
                        var $card = $('<label class="ci-card is-on" style="max-width:420px;"></label>')
                            .append($('<input type="radio" name="package_id" value="plan" checked>'))
                            .append($('<div class="ci-title"></div>').append('<i class="fas fa-id-card"></i> ').append(document.createTextNode(@json(__('clinic.plan_card_title')) + ': ' + c.plan)))
                            .append($('<div class="ci-price"></div>').text(@json(__('clinic.plan_card_price'))))
                            .append($('<div class="ci-covers"></div>').text(c.message));
                        $('input[name=package_id]').closest('.ci-card').removeClass('is-on');
                        $('input[name=package_id]').prop('checked', false);
                        $box.append($('<div class="ci-cards"></div>').append($card));
                    } else {
                        var cls = c.blocks ? 'callout-danger' : 'callout-warning';
                        $box.append($('<div class="callout ' + cls + '" style="margin-bottom:0;"></div>').text(c.message));
                        if (c.blocks) { planBlocks = true; $('#checkin_submit').prop('disabled', true); }
                    }
                });
            }
            $('#visit_patient_id').on('change', loadPlan);
            $('input[name=visit_date]').on('change', loadPlan);
            loadPlan();
            @endif

            @if ($has_cover)
            // Is this a return visit covered by a consultation the patient already paid for?
            // Asked again when the patient, the doctor or the date changes; only the latest answer counts.
            var coverSeq = 0;
            function loadCover() {
                var mine = ++coverSeq, cid = $('#visit_patient_id').val();
                var $box = $('#cover_box');
                if (! cid) { $box.empty(); $('input[name=package_id][value=cover]').closest('.ci-card').remove(); return; }
                $.getJSON('{{ action([\App\Http\Controllers\VisitController::class, 'cover']) }}', {
                    contact_id: cid, date: $('input[name=visit_date]').val(), doctor_id: $('input[name=doctor_id]:checked').val() || ''
                }, function (c) {
                    if (mine !== coverSeq) { return; }
                    var wasOn = $('input[name=package_id][value=cover]').is(':checked');
                    $box.empty();
                    if (! c || c.state === 'none') { if (wasOn) { $('input[name=package_id]').first().prop('checked', true).trigger('change'); } return; }
                    if (c.covers) {
                        var $card = $('<label class="ci-card is-on" style="max-width:460px;"></label>')
                            .append($('<input type="radio" name="package_id" value="cover" checked>'))
                            .append($('<div class="ci-title"></div>').append('<i class="fas fa-redo"></i> ').append(document.createTextNode(@json(__('clinic.cover_card_title')))))
                            .append($('<div class="ci-price"></div>').text(@json(__('clinic.cover_card_price'))))
                            .append($('<div class="ci-covers"></div>').text(c.message));
                        $('input[name=package_id]').not('[value=cover]').closest('.ci-card').removeClass('is-on');
                        $('input[name=package_id]').not('[value=cover]').prop('checked', false);
                        $box.append($('<div class="ci-cards"></div>').append($card))
                            .append($('<p class="help-block" style="margin:6px 0 0;"></p>').text(@json(__('clinic.cover_card_help'))));
                    } else {
                        // used up, or only with another doctor: the visit is paid as usual
                        $box.append($('<div class="callout callout-info" style="margin-bottom:0;"></div>').text(c.message));
                        if (wasOn) { $('input[name=package_id]').first().prop('checked', true).trigger('change'); }
                    }
                });
            }
            $('#visit_patient_id').on('change', loadCover);
            $('input[name=visit_date]').on('change', loadCover);
            $(document).on('change', 'input[name=doctor_id]', loadCover);
            loadCover();
            @endif

            // the chosen doctor's own prices (a doctor without one: the clinic's)
            @php $fee_own_fmt = collect($fee_overrides)->map(fn ($row) => collect($row)->map(fn ($p) => $fmt($p))->all())->all(); @endphp
            var feeOwn = @json((object) $fee_own_fmt);
            function showFees() {
                var d = $('input[name=doctor_id]:checked').val();
                $('.js-fee-price').each(function () {
                    var k = String($(this).data('key')), row = d ? feeOwn[d] : null;
                    var own = row && row[k] !== undefined ? row[k] : null;
                    $(this).text(own !== null ? own : $(this).data('clinic'));
                    $(this).siblings('.js-fee-own').toggle(own !== null);
                });
            }
            $(document).on('change', 'input[name=doctor_id]', showFees);
            showFees();

            $('#visit_form').on('submit', function (e) {
                if ($('#visit_type_hidden').val() !== 'opd') { return true; }
                if ($('input[name=doctor_id]').length && ! $('input[name=doctor_id]:checked').length) {
                    e.preventDefault(); toastr.error('{{ __('clinic.choose_doctor') }}'); return false;
                }
                var procOnly = $('input[name=purpose]:checked').val() === 'procedure';   // PosInnova: no consultation, no package
                if (! procOnly && $('input[name=package_id]').length && ! $('input[name=package_id]:checked').length) {
                    e.preventDefault(); toastr.error('{{ __('clinic.choose_package') }}'); return false;
                }
                // "check before recording": the fee goes on the patient's account (a covered or plan visit costs nothing: no question)
                var vform = this;
                if (window.PosConfirm && PosConfirm.enabled('checkin') && vform.getAttribute('data-rc-ok') !== '1') {
                    var $pk = $('input[name=package_id]:checked'), fee = 0, pkg = '';
                    if (procOnly) {
                        fee = PkPick.sum(); pkg = PkPick.names().join(', ');
                    } else if ($pk.length) {
                        var $card = $pk.closest('.ci-card');
                        if ($pk.val() !== 'plan' && $pk.val() !== 'cover') { fee = __number_uf($card.find('.js-fee-price').text()); }
                        pkg = $.trim($card.find('.ci-title').first().text());
                    } else if ($('#fee_line .js-fee-price').length) {
                        fee = __number_uf($('#fee_line .js-fee-price').text());
                    }
                    if (fee > 0) {
                        e.preventDefault();
                        var rows = [[@json(__('lang_v1.patient')), $.trim($('#visit_patient_id option:selected').text())]];
                        var doc = $.trim($('input[name=doctor_id]:checked').closest('.ci-card').find('.ci-title').text());
                        if (doc) { rows.push([@json(__('clinic.doctor')), doc]); }
                        if (pkg) { rows.push([procOnly ? @json(__('procedures.procedure')) : @json(__('clinic.package')), pkg]); }
                        PosConfirm.ask({ kind: 'checkin', amount: fee, rows: rows }, function () {
                            vform.setAttribute('data-rc-ok', '1');
                            $(vform).trigger('submit');
                        });
                        return false;
                    }
                }
                vform.removeAttribute('data-rc-ok');
                $('#checkin_submit').prop('disabled', true);
            });
        });
    </script>
    @can('patient.create')
    <script>
        // PosInnova: quick registration at check-in. The patient form opens in a dialog, is saved in the
        // background, and the new patient is picked in the search box (plans, cover and fees follow).
        $(function () {
            var $m = $('#quick_patient_modal'), $f = $('#quick_patient_form');
            $m.on('shown.bs.modal', function () {
                // the dropdowns inside the dialog open inside it (they are on top of the dialog and can be typed in)
                $m.find('select.select2').each(function () {
                    var $s = $(this);
                    if ($s.data('select2')) { $s.select2('destroy'); }
                    $s.select2({ dropdownParent: $m, width: '100%' });
                });
                $f.find('input[name=first_name]').trigger('focus');
            });
            $f.on('submit', function (e) {
                e.preventDefault();
                if (this.checkValidity && !this.checkValidity()) {
                    if (this.reportValidity) { this.reportValidity(); }
                    return;
                }
                var $btn = $('#quick_patient_save').prop('disabled', true);
                var label = $btn.find('span').text();
                $btn.find('span').text(@json(__('clinic.pf_quick_saving')));
                $.ajax({ url: this.action, method: 'POST', data: $f.serialize(), dataType: 'json' })
                    .done(function (r) {
                        if (r && r.success && r.id) {
                            var opt = new Option(r.text || r.name, r.id, true, true);
                            $('#visit_patient_id').append(opt).trigger('change');
                            $('#quick_patient_done').text(@json(__('clinic.pf_quick_done'))
                                .replace(':name', r.name).replace(':file', r.file_number).replace(':pin', r.pin)).show();
                            toastr.success(r.msg);
                            $m.modal('hide');
                            $f[0].reset();
                            $f.find('select.select2').val('').trigger('change.select2');
                            // back to "birth date" for the next one
                            $f.find('.pf-dob-mode').val('date');
                            $f.find('.pf-dob-date').show();
                            $f.find('.pf-dob-age').hide();
                        } else {
                            toastr.error(r && r.msg ? r.msg : @json(__('clinic.pf_quick_error')));
                        }
                    })
                    .fail(function (x) {
                        var msg = @json(__('clinic.pf_quick_error'));
                        if (x.responseJSON) {
                            msg = x.responseJSON.msg || x.responseJSON.message || msg;
                            if (x.responseJSON.errors) { msg = Object.values(x.responseJSON.errors).map(function (v) { return v[0]; }).join(' '); }
                        }
                        toastr.error(msg);
                    })
                    .always(function () {
                        $btn.prop('disabled', false).find('span').text(label);
                    });
            });
        });
    </script>
    @endcan
    <script>
    // PosInnova: the chosen patient's file lacks the sex or the birth date (booked online...): asked here first
    $(function () {
        var seq = 0;
        function gaps() {
            var mine = ++seq, cid = $('#visit_patient_id').val();
            var box = $('#ci_profile'), sexW = $('#ci_pf_sex_wrap'), dobW = $('#ci_pf_dob_wrap');
            if (!cid) { box.hide(); sexW.hide(); dobW.hide(); $('#pf_sex').prop('required', false); return; }
            $.getJSON('/visits/profile-gaps/' + encodeURIComponent(cid), function (r) {
                if (mine !== seq) { return; }
                var m = r.missing || [], sex = m.indexOf('sex') >= 0, dob = m.indexOf('dob') >= 0;
                sexW.toggle(sex); dobW.toggle(dob); box.toggle(sex || dob);
                $('#pf_sex').prop('required', sex);
                syncDob(dob);
            });
        }
        function syncDob(needed) {
            var age = $('#pf_dob_mode').val() === 'age';
            $('#pf_date_of_birth').prop('required', needed && !age);
            $('#pf_age_value').prop('required', needed && age);
        }
        $('#ci_pf_to_age').on('click', function (e) { e.preventDefault(); $('#pf_dob_mode').val('age'); $('#ci_pf_date').hide(); $('#ci_pf_age').show(); syncDob(true); $('#pf_age_value').focus(); });
        $('#ci_pf_to_date').on('click', function (e) { e.preventDefault(); $('#pf_dob_mode').val('date'); $('#ci_pf_age').hide(); $('#ci_pf_date').show(); syncDob(true); $('#pf_date_of_birth').focus(); });
        $('#visit_patient_id').on('change', gaps);
        gaps();
    });
    </script>
@endsection
