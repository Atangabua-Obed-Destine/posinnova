@extends('layouts.app')
@section('title', __('emergency.title'))

@php
    use App\Utils\ClinicEmergency as Em;
    $who = old('who', $preselected ? 'known' : 'known');
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black"><i class="fas fa-ambulance" aria-hidden="true" style="color:#b42318"></i> @lang('emergency.title')</h1>
    <p class="tw-text-gray-600 tw-mt-1">@lang('emergency.help')</p>
</section>

<section class="content">
    <form method="POST" action="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'store']) }}" id="em_form">{{-- PosInnova: no "check before recording" here: seconds count, and an emergency is corrected afterwards (retriage, identify) --}}
        {{-- PosInnova: the same unknown person already brought in? (ClinicEmergency::possibleDuplicate) --}}
        @if (session('em_dup'))
            <div class="alert alert-warning" id="em_dup_box" style="font-size:15px;">
                <strong><i class="fas fa-user-friends"></i> {{ session('em_dup')['msg'] }}</strong>
                <a href="{{ session('em_dup')['url'] }}" style="margin-left:6px;font-weight:700;">@lang('emergency.dup_open')</a>
                <label style="display:block;margin-top:6px;"><input type="checkbox" name="not_duplicate" value="1"> @lang('emergency.dup_other')</label>
            </div>
        @endif
        @csrf
        @component('components.widget', ['class' => 'box-solid', 'title' => __('emergency.triage')])
            <div class="em-triage" role="radiogroup" aria-label="@lang('emergency.triage')">
                @foreach(Em::LEVELS as $l)
                    <label class="em-t" style="--c: {{ Em::COLOURS[$l] }}; --b: {{ Em::BG[$l] }};">
                        <input type="radio" name="triage_level" value="{{ $l }}" @if((int) old('triage_level') === $l) checked @endif required data-confirm-label="@lang('emergency.triage')">
                        <span>{{ __('emergency.triage_' . $l) }}</span>
                    </label>
                @endforeach
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid', 'title' => __('emergency.who')])
            <div class="em-who">
                <label class="em-check"><input type="radio" name="who" value="known" @if($who === 'known') checked @endif> <span>@lang('emergency.known')</span></label>
                <label class="em-check"><input type="radio" name="who" value="unknown" @if($who === 'unknown') checked @endif> <span>@lang('emergency.unknown')</span></label>
            </div>
            <div id="em_known" class="row" @if($who === 'unknown') style="display:none" @endif>
                <div class="col-sm-8">
                    <div class="form-group">
                        <label for="em_patient">@lang('emergency.find_patient')</label>
                        <select name="contact_id" id="em_patient" class="form-control" style="width:100%" data-confirm-label="@lang('emergency.who')">
                            @if($preselected)<option value="{{ $preselected->id }}" selected>{{ $preselected->name }} · {{ optional($preselected->patientDetails)->file_number }}</option>@endif
                        </select>
                    </div>
                </div>
            </div>
            <div id="em_unknown" class="row" @if($who !== 'unknown') style="display:none" @endif>
                <div class="col-sm-4">
                    <div class="form-group">
                        <label for="em_sex">@lang('emergency.sex')</label>
                        <select name="sex" id="em_sex" class="form-control">
                            <option value="">—</option>
                            @foreach(['M', 'F', 'U'] as $s)<option value="{{ $s }}" @if(old('sex') === $s) selected @endif>{{ __('emergency.sex_' . strtolower($s)) }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="col-sm-4">
                    <div class="form-group">
                        <label for="em_age">@lang('emergency.age')</label>
                        <input type="number" min="0" max="120" name="age" id="em_age" class="form-control" value="{{ old('age') }}">
                    </div>
                </div>
                <div class="col-sm-12">
                    <div class="form-group">
                        <label for="em_desc">@lang('emergency.description')</label>
                        <input type="text" name="description" id="em_desc" class="form-control" maxlength="250" value="{{ old('description') }}">
                    </div>
                </div>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid'])
            <div class="row">
                <div class="col-sm-12">
                    <div class="form-group">
                        <label for="em_complaint">@lang('emergency.complaint')</label>
                        <input type="text" name="complaint" id="em_complaint" class="form-control" maxlength="250" placeholder="@lang('emergency.complaint_ph')" value="{{ old('complaint') }}" data-confirm-label="@lang('emergency.complaint')">
                    </div>
                </div>
                @include('registers.partials.cause_select', ['id' => 'em_cause'])
                <div class="col-sm-6">
                    <div class="form-group">
                        <label for="em_arrival">@lang('emergency.arrival')</label>
                        <select name="arrival_mode" id="em_arrival" class="form-control">
                            @foreach(Em::ARRIVALS as $a)<option value="{{ $a }}" @if(old('arrival_mode', 'walk_in') === $a) selected @endif>{{ __('emergency.arrival_' . $a) }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="col-sm-6">
                    <div class="form-group">
                        <label for="em_doctor">@lang('emergency.doctor')</label>
                        <select name="doctor_id" id="em_doctor" class="form-control" data-confirm-label="@lang('emergency.doctor')">
                            <option value="">@lang('emergency.any_doctor')</option>
                            @foreach($doctors as $id => $name)<option value="{{ $id }}" @if((string) old('doctor_id') === (string) $id) selected @endif>{{ $name }}</option>@endforeach
                        </select>
                    </div>
                </div>
            </div>
            <h4 class="em-h">@lang('emergency.vitals')</h4>
            <div class="em-vitals">
                <label>TA / BP <span class="em-bp"><input type="number" name="vitals_bp_systolic" min="40" max="300" value="{{ old('vitals_bp_systolic') }}" aria-label="Systolic"> / <input type="number" name="vitals_bp_diastolic" min="20" max="200" value="{{ old('vitals_bp_diastolic') }}" aria-label="Diastolic"></span></label>
                <label>FC / Pulse <input type="number" name="vitals_pulse" min="20" max="250" value="{{ old('vitals_pulse') }}"></label>
                <label>T° <input type="text" inputmode="decimal" name="vitals_temperature" value="{{ old('vitals_temperature') }}"></label>
                <label>SpO2 % <input type="number" name="vitals_spo2" min="40" max="100" value="{{ old('vitals_spo2') }}"></label>
                <label>FR / RR <input type="number" name="vitals_resp_rate" min="4" max="80" value="{{ old('vitals_resp_rate') }}"></label>
                <label>@lang('lang_v1.weight') kg <input type="text" inputmode="decimal" name="vitals_weight" value="{{ old('vitals_weight') }}"></label>
            </div>
            {{-- PosInnova: the coma score at the door (App\Utils\ComaScore) --}}
            @include('clinic.partials.coma_picker', ['id' => 'em_coma', 'dob' => optional(optional($preselected ?? null)->patientDetails)->date_of_birth])
            <p class="alert alert-danger" id="em_coma_red" style="display:none;margin:0 0 8px;font-weight:700;"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> @lang('coma.suggest_red')</p>
            <p class="em-pay"><i class="fas fa-hand-holding-medical" aria-hidden="true"></i> @lang('emergency.pay_later')</p>
        @endcomponent

        <div class="text-center" style="margin-bottom:24px">
            <button type="submit" class="tw-dw-btn tw-border-none tw-text-white tw-font-bold" style="background:#b42318;min-height:52px;padding:0 28px;font-size:17px">
                <i class="fas fa-ambulance" aria-hidden="true"></i> @lang('emergency.save')
            </button>
            <a href="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
<style>
    .em-triage { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; }
    .em-t { display: flex; align-items: center; gap: 10px; margin: 0; min-height: 64px; padding: 10px 14px; border-radius: 14px; border: 2px solid var(--c); background: #fff; color: var(--c); font-size: 16px; font-weight: 800; cursor: pointer; }
    .em-t input { width: 22px; height: 22px; margin: 0; accent-color: var(--c); }
    .em-t:has(input:checked) { background: var(--b); box-shadow: 0 0 0 3px var(--c) inset; }
    .em-who { display: flex; flex-wrap: wrap; gap: 8px 22px; margin-bottom: 10px; }
    .em-check { display: flex; align-items: center; gap: 8px; font-weight: 700; margin: 0; min-height: 40px; }
    .em-check input { width: 20px; height: 20px; margin: 0; }
    .em-h { font-size: 15px; font-weight: 700; margin: 6px 0 8px; }
    .em-vitals { display: flex; flex-wrap: wrap; gap: 10px 16px; }
    .em-vitals label { display: flex; flex-direction: column; gap: 4px; font-weight: 700; font-size: 13px; margin: 0; }
    .em-vitals input { height: 40px; width: 110px; border: 1px solid #d0d5dd; border-radius: 8px; padding: 0 8px; font-size: 15px; }
    .em-bp { display: flex; align-items: center; gap: 4px; }
    .em-bp input { width: 70px; }
    .em-pay { margin: 14px 0 0; color: #067647; font-weight: 700; }
</style>
@endsection

@section('javascript')
<script>
    $(function () {
        $('#em_patient').select2({
            ajax: {
                url: '{{ route('patients.search') }}', dataType: 'json', delay: 250,
                data: function (params) { return { q: params.term }; },
                processResults: function (data) { return { results: data.results }; },
            },
            minimumInputLength: 1, width: '100%', placeholder: @json(__('emergency.find_patient')),
        });
        // PosInnova: a coma score this low is red: chosen for them when no colour was, said when another was
        document.getElementById('em_form').addEventListener('pi-coma', function (e) {
            var picked = $('input[name=triage_level]:checked').val();
            if (e.detail.deep && !picked) { $('input[name=triage_level][value=1]').prop('checked', true); }
            $('#em_coma_red').toggle(!!e.detail.deep);
        });
        $('input[name=who]').on('change', function () {
            var unknown = this.value === 'unknown';
            $('#em_unknown').toggle(unknown);
            $('#em_known').toggle(!unknown);
        });
    });
</script>
@endsection
