@extends('layouts.app')
@section('title', __('lang_v1.new_admission'))

@php
    // Build a ward -> available beds map for the cascading bed selector.
    $ward_beds = [];
    $ward_money = [];
    $adm_l = ['rate' => __('inpatient.rate_note', ['amount' => '__A__']), 'fee' => __('inpatient.admission_fee_note', ['amount' => '__A__'])];
    foreach ($wards as $w) {
        $ward_beds[$w->id] = $w->beds->map(fn($b) => ['id' => $b->id, 'number' => $b->bed_number, 'rate' => $b->daily_rate !== null ? (float) $b->daily_rate : null])->values();
        $ward_money[$w->id] = ['rate' => (float) $w->daily_rate, 'fee' => (float) $w->admission_fee];
    }
@endphp

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.new_admission')</h1>
    </section>

    <section class="content">
        {!! Form::open(['url' => action([\App\Http\Controllers\AdmissionController::class, 'store']), 'method' => 'post', 'id' => 'admission_form']) !!}
        @if(!empty($visit_id)) {!! Form::hidden('visit_id', $visit_id) !!} @endif

        @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.admission_details')])
            <div class="row">
                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('contact_id', __('lang_v1.patient') . ':*') !!}
                        <select name="contact_id" id="admission_patient_id" class="form-control" required style="width:100%;">
                            @if($preselected_patient)
                                <option value="{{ $preselected_patient->id }}" selected>
                                    {{ $preselected_patient->name }}
                                    @if(optional($preselected_patient->patientDetails)->file_number)({{ $preselected_patient->patientDetails->file_number }})@endif
                                </option>
                            @endif
                        </select>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('admission_date', __('lang_v1.admission_date') . ':*') !!}
                        {!! Form::text('admission_date', \Carbon::now()->format('Y-m-d H:i'), ['class' => 'form-control', 'required', 'id' => 'admission_date']) !!}
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('admitting_doctor_id', __('lang_v1.admitting_doctor') . ':') !!}
                        {!! Form::select('admitting_doctor_id', $doctors, $prefill['doctor'], ['class' => 'form-control select2', 'placeholder' => __('messages.please_select')]) !!}
                    </div>
                </div>

                <div class="clearfix"></div>

                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('ward_id', __('lang_v1.ward') . ':*') !!}
                        <select name="ward_id" id="admission_ward_id" class="form-control select2" required>
                            <option value="">{{ __('messages.please_select') }}</option>
                            @foreach($wards as $w)
                                <option value="{{ $w->id }}">{{ $w->name }} ({{ $w->beds->count() }} {{ __('lang_v1.available') }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('bed_id', __('lang_v1.bed') . ':') !!}
                        <select name="bed_id" id="admission_bed_id" class="form-control select2">
                            <option value="">{{ __('messages.please_select') }}</option>
                        </select>
                    </div>
                </div>
                {{-- PosInnova: said before it is saved: the ward of the other sex, no bed --}}
                <div class="col-sm-12">
                    <p id="adm_sex_warn" role="alert" style="display:none;background:#fef0c7;border-left:5px solid #dc6803;border-radius:8px;padding:8px 12px;font-weight:600"></p>
                    <p id="adm_bed_warn" style="display:none;color:#93370d;font-weight:600"><i class="fas fa-bed" aria-hidden="true"></i> @lang('wardcare.no_bed_warning')</p>
                </div>
                {{-- PosInnova inpatient billing: the deposit is money received now (into the register, held for the stay) --}}
                <div class="col-sm-12" id="adm_money_note" style="display:none">
                    <p class="tw-text-sm tw-font-semibold tw-text-gray-700 tw-mb-2"><span id="adm_rate_note"></span> <span id="adm_fee_note"></span></p>
                </div>
                @can('sell.payments')
                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('deposit_amount', __('inpatient.deposit_at_admission') . ':') !!}
                        {!! Form::text('deposit_amount', 0, ['class' => 'form-control input_number', 'inputmode' => 'decimal']) !!}
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('deposit_method', __('inpatient.method') . ':') !!}
                        {!! Form::select('deposit_method', $pay_methods, 'cash', ['class' => 'form-control', 'id' => 'deposit_method']) !!}
                    </div>
                </div>
                <div class="col-sm-4"><p class="help-block" style="margin-top:6px">@lang('inpatient.deposit_help')</p></div>
                @else
                {{-- PosInnova: whoever admits without taking money is told who takes the deposit --}}
                <div class="col-sm-12"><p class="help-block" id="adm_deposit_elsewhere"><i class="fas fa-info-circle"></i> @lang('inpatient.deposit_by_cashier')</p></div>
                @endcan
                <div class="col-sm-12">
                    <div class="form-group">
                        {!! Form::label('reason_for_admission', __('lang_v1.reason_for_admission') . ':') !!}
                        {!! Form::textarea('reason_for_admission', $prefill['reason'] ?: null, ['class' => 'form-control pi-points', 'rows' => 2]) !!}
                    </div>
                </div>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.primary_caretaker')])
            <div class="row">
                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('caretaker_name', __('lang_v1.caretaker_name') . ':') !!}
                        {!! Form::text('caretaker_name', null, ['class' => 'form-control']) !!}
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('caretaker_phone', __('lang_v1.caretaker_phone') . ':') !!}
                        {!! Form::text('caretaker_phone', null, ['class' => 'form-control']) !!}
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        {!! Form::label('caretaker_relationship', __('lang_v1.relationship') . ':') !!}
                        {!! Form::text('caretaker_relationship', null, ['class' => 'form-control']) !!}
                    </div>
                </div>
            </div>
        @endcomponent

        <div class="row">
            <div class="col-md-12 text-center" style="margin-bottom:20px;">
                <button type="submit" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold">@lang('lang_v1.admit_patient')</button>
                <a href="{{ action([\App\Http\Controllers\AdmissionController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
            </div>
        </div>

        {!! Form::close() !!}
    </section>
@include('clinic.partials.points_js')
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    var wardBeds = @json($ward_beds);
    var wardMoney = @json($ward_money);
    var admL = @json($adm_l);

    @if(!$preselected_patient)
    $('#admission_patient_id').select2({
        ajax: {
            url: '{{ route('patients.search') }}', dataType: 'json', delay: 250,
            data: function (params) { return { q: params.term }; },
            processResults: function (data) { return { results: data.results }; },
        },
        minimumInputLength: 1,
        placeholder: '{{ __('lang_v1.search_patient') }}',
        width: '100%',
    });
    @endif

    $('#admission_ward_id').on('change', function () {
        var wid = $(this).val();
        var $bed = $('#admission_bed_id');
        $bed.empty().append('<option value="">{{ __('messages.please_select') }}</option>');
        if (wid && wardBeds[wid]) {
            $.each(wardBeds[wid], function (i, b) {
                $bed.append(new Option(b.number, b.id));
            });
        }
        $bed.trigger('change');
        // PosInnova: what this ward costs (a day, and once on admission)
        var m = wardMoney[wid];
        $('#adm_rate_note').text(m && m.rate > 0 ? admL.rate.replace('__A__', __currency_trans_from_en(m.rate, true)) : '');
        $('#adm_fee_note').text(m && m.fee > 0 ? '· ' + admL.fee.replace('__A__', __currency_trans_from_en(m.fee, true)) : '');
        $('#adm_money_note').toggle(!!(m && (m.rate > 0 || m.fee > 0)));
    });
    // PosInnova: the ward of the other sex, a ward without a bed chosen: said at once (neither is refused)
    var wardSex = @json($ward_sex), patientSex = @json($prefill['sex']), sexL = {F: @json(__('wardcare.ward_for_f')), M: @json(__('wardcare.ward_for_m'))};
    var admWarn = function () {
        var wid = $('#admission_ward_id').val(), w = wardSex[wid];
        var bad = w && (patientSex === 'M' || patientSex === 'F') && w !== patientSex;
        $('#adm_sex_warn').text(bad ? sexL[w] : '').toggle(!!bad);
        $('#adm_bed_warn').toggle(!!(wid && !$('#admission_bed_id').val()));
    };
    $('#admission_ward_id, #admission_bed_id').on('change', function () { setTimeout(admWarn, 0); });
    $('#admission_patient_id').on('select2:select', function (e) { patientSex = (e.params.data || {}).sex || null; admWarn(); });
    $('#admission_bed_id').on('change', function () {
        var wid = $('#admission_ward_id').val(), bid = $(this).val(), m = wardMoney[wid];
        if (!m || !wardBeds[wid]) { return; }
        var bed = $.grep(wardBeds[wid], function (b) { return String(b.id) === String(bid); })[0];
        var rate = bed && bed.rate !== null ? bed.rate : m.rate;
        $('#adm_rate_note').text(rate > 0 ? admL.rate.replace('__A__', __currency_trans_from_en(rate, true)) : '');
    });
});
</script>
@endsection
