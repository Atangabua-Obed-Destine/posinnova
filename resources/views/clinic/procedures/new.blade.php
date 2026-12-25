@extends('layouts.app')
@section('title', __('procedures.n_title'))

{{--
    PosInnova: a procedure for a patient who came straight to the doctor (VisitProcedureController::create): the patient, what
    was done, when. A visit is opened and finished at once, without a consultation fee. Checked in today: that visit instead.
--}}
@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('procedures.n_title') <small>@lang('procedures.n_sub')</small></h1>
</section>
<section class="content" id="np_page">
    <form method="POST" action="{{ url('clinic/procedures/new') }}" id="np_form">
        @csrf
        <input type="hidden" name="vp_token" value="{{ old('vp_token') ?: \Illuminate\Support\Str::random(40) }}">
        @component('components.widget', ['class' => 'box-solid'])
            <div class="row">
                <div class="col-sm-6">
                    <label for="np_patient">@lang('lang_v1.patient') *</label>
                    <select name="contact_id" id="np_patient" class="form-control" required style="width:100%">
                        @if ($patient)<option value="{{ $patient->id }}" selected>{{ $patient->name }}@if (optional($patient->patientDetails)->file_number) ({{ $patient->patientDetails->file_number }})@endif</option>@endif
                    </select>
                    <div id="np_state" aria-live="polite"></div>
                    {{-- what the file still lacks: sex, birth date or age --}}
                    @php $pf_age = old('pf_dob_mode') === 'age'; @endphp
                    <div id="np_profile" class="vp-note" hidden style="margin-top:8px">
                        <strong>@lang('lang_v1.pf_complete_title')</strong>
                        <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:6px">
                            <div id="np_sex_wrap" hidden>
                                <label for="np_sex">@lang('lang_v1.sex') *</label>
                                <select name="pf_sex" id="np_sex" class="form-control">
                                    <option value="">@lang('messages.please_select')</option>
                                    <option value="F" @selected(old('pf_sex') === 'F')>@lang('lang_v1.female')</option>
                                    <option value="M" @selected(old('pf_sex') === 'M')>@lang('lang_v1.male')</option>
                                </select>
                            </div>
                            <div id="np_dob_wrap" hidden>
                                <input type="hidden" name="pf_dob_mode" id="np_dob_mode" value="{{ $pf_age ? 'age' : 'date' }}">
                                <div id="np_date" @if ($pf_age) hidden @endif>
                                    <label for="np_dob">@lang('lang_v1.dob') *</label>
                                    <input type="date" name="pf_date_of_birth" id="np_dob" class="form-control" max="{{ date('Y-m-d') }}" value="{{ old('pf_date_of_birth') }}">
                                    <a href="#" id="np_to_age" class="small">@lang('lang_v1.pf_dob_unknown')</a>
                                </div>
                                <div id="np_age" @unless ($pf_age) hidden @endunless>
                                    <label for="np_age_value">@lang('lang_v1.pf_age') *</label>
                                    <div style="display:flex;gap:6px">
                                        <input type="number" min="0" max="120" name="pf_age_value" id="np_age_value" class="form-control" style="max-width:90px" value="{{ old('pf_age_value') }}">
                                        <select name="pf_age_unit" class="form-control" style="max-width:120px" aria-label="{{ __('lang_v1.pf_age') }}">
                                            <option value="years" @selected(old('pf_age_unit', 'years') === 'years')>@lang('lang_v1.pf_years')</option>
                                            <option value="months" @selected(old('pf_age_unit') === 'months')>@lang('lang_v1.pf_months')</option>
                                        </select>
                                    </div>
                                    <a href="#" id="np_to_date" class="small">@lang('lang_v1.pf_dob_known')</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-sm-3">
                    <label for="np_when">@lang('procedures.n_when')</label>
                    <input type="datetime-local" name="seen_at" id="np_when" class="form-control" value="{{ old('seen_at') }}" min="{{ now()->subDays(30)->format('Y-m-d') }}T00:00" max="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}">
                    <p class="help-block">@lang('procedures.n_when_help')</p>
                </div>
                @if (count($locations) > 1)
                    <div class="col-sm-3">
                        <label for="np_loc">@lang('purchase.business_location')</label>
                        <select name="location_id" id="np_loc" class="form-control">
                            @foreach ($locations as $lid => $lname)<option value="{{ $lid }}" @selected((int) old('location_id') === (int) $lid)>{{ $lname }}</option>@endforeach
                        </select>
                    </div>
                @endif
            </div>
        @endcomponent
        <div id="np_what">
            @include('clinic.procedures.partials.box', ['pb_consultation' => null, 'pb_mode' => 'add', 'pb_title' => __('procedures.v_more')])
            @include('clinic.partials.patient_price')
            <div class="vp-acts">
                <button type="submit" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold" id="np_save"><i class="fas fa-check"></i> @lang('procedures.save_bill')</button>
                <a href="{{ url('clinic/procedures/done') }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
            </div>
        </div>
    </form>
</section>
@include('clinic.procedures.partials.page_css')
<style>
    #np_page [hidden] { display:none !important; }
    #np_state .vp-note { margin:8px 0 0; }
    #np_state .np-bad { background:#fef3f2; border-color:#fda29b; color:#b42318; }
</style>
@endsection

@section('javascript')
@include('clinic.partials.points_js')
<script>
$(function () {
    var by = function (id) { return document.getElementById(id); }, $p = $('#np_patient'), seq = 0, T = {!! json_encode(['open' => __('procedures.n_open_it')]) !!};
    $p.select2({
        ajax: { url: {!! json_encode(route('patients.search')) !!}, dataType: 'json', delay: 250, data: function (x) { return { q: x.term }; }, processResults: function (d) { return { results: d.results }; } },
        minimumInputLength: 1, placeholder: {!! json_encode(__('lang_v1.search_patient')) !!}, width: '100%'
    });
    function dob(need) {
        var age = by('np_dob_mode').value === 'age';
        by('np_dob').required = need && ! age; by('np_age_value').required = need && age;
        by('np_date').hidden = age; by('np_age').hidden = ! age;
    }
    function note(text, cls, url) {
        var d = document.createElement('div'); d.className = 'vp-note ' + (cls || ''); d.appendChild(document.createTextNode(text));
        if (url) { var a = document.createElement('a'); a.href = url; a.className = 'btn btn-primary btn-sm'; a.id = 'np_open_visit'; a.style.marginLeft = '10px'; a.textContent = T.open; d.appendChild(a); }
        by('np_state').appendChild(d);
    }
    // what must be known about the patient before anything is written: checked in already, in a bed, an allergy, a gap in the file
    function look() {
        var mine = ++seq, id = $p.val();
        by('np_state').textContent = ''; by('np_profile').hidden = true; by('np_sex').required = false; by('np_what').hidden = false; dob(false);
        if (! id) { return; }
        $.getJSON('{{ url('clinic/procedures/patient') }}/' + encodeURIComponent(id), function (r) {
            if (mine !== seq) { return; }
            if (r.refused) { note(r.refused, 'np-bad'); by('np_what').hidden = true; return; }
            if (r.allergy) { note(r.allergy, 'np-bad'); }
            if (r.paid) { note(r.paid, 'is-off'); }
            if (r.stay) { note(r.stay); }
            else if (r.checked_in) { note(r.checked_in.text, '', r.checked_in.url); }
            var sex = r.missing.indexOf('sex') >= 0, d = r.missing.indexOf('dob') >= 0;
            by('np_profile').hidden = ! sex && ! d; by('np_sex_wrap').hidden = ! sex; by('np_dob_wrap').hidden = ! d;
            by('np_sex').required = sex; dob(d);
        });
    }
    $p.on('change', look); look();
    by('np_to_age').addEventListener('click', function (e) { e.preventDefault(); by('np_dob_mode').value = 'age'; dob(true); by('np_age_value').focus(); });
    by('np_to_date').addEventListener('click', function (e) { e.preventDefault(); by('np_dob_mode').value = 'date'; dob(true); by('np_dob').focus(); });
    var f = by('np_form'), b = by('np_save');
    f.addEventListener('submit', function () { setTimeout(function () { b.disabled = true; }, 0); });
    window.addEventListener('pageshow', function () { b.disabled = false; });
});
</script>
@endsection
