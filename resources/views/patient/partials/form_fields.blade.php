@php
    $pd = isset($contact) ? $contact->patientDetails : null;
    // For create: name parts are not pre-split; for edit we only have the composed name,
    // so individual name parts are left to the user to re-enter via the dedicated fields.
    $blood_groups = ['' => __('messages.please_select'), 'A+' => 'A+', 'A-' => 'A-', 'B+' => 'B+', 'B-' => 'B-', 'AB+' => 'AB+', 'AB-' => 'AB-', 'O+' => 'O+', 'O-' => 'O-'];
    $sexes = ['' => __('messages.please_select'), 'M' => __('lang_v1.male'), 'F' => __('lang_v1.female'), 'Other' => __('lang_v1.other')];
@endphp

{{-- Identity --}}
@component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.patient_identity')])
    <div class="row">
        <div class="col-md-2">
            <div class="form-group">
                {!! Form::label('prefix', __('business.prefix') . ':') !!}
                {!! Form::text('prefix', $contact->prefix ?? null, ['class' => 'form-control', 'placeholder' => __('business.prefix_placeholder')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('first_name', __('business.first_name') . ':*') !!}
                {!! Form::text('first_name', $contact->first_name ?? null, ['class' => 'form-control', 'required', 'placeholder' => __('business.first_name')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('middle_name', __('lang_v1.middle_name') . ':') !!}
                {!! Form::text('middle_name', $contact->middle_name ?? null, ['class' => 'form-control', 'placeholder' => __('lang_v1.middle_name')]) !!}
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('last_name', __('business.last_name') . ':') !!}
                {!! Form::text('last_name', $contact->last_name ?? null, ['class' => 'form-control', 'placeholder' => __('business.last_name')]) !!}
            </div>
        </div>

        <div class="clearfix"></div>

        {{-- PosInnova: birth date, or the age when the patient does not know the date (the date is then
             estimated from it and marked as such). An estimated date is never shown as if it were real. --}}
        @php
            $dob_est = (bool) optional($pd)->dob_estimated && optional($pd)->date_of_birth;
            $dob_mode = old('dob_mode', $dob_est ? 'age' : 'date');
            $age_cur = null;
            $age_unit_cur = 'years';
            if ($dob_est) {
                $age_months = $pd->date_of_birth->diffInMonths(now());
                if ($age_months < 24) {
                    $age_unit_cur = 'months';
                    $age_cur = $age_months;
                } else {
                    $age_cur = $pd->date_of_birth->age;
                }
            }
            $age_unit_cur = old('age_unit', $age_unit_cur);
        @endphp
        <div class="col-md-3 pf-dob">
            <input type="hidden" name="dob_mode" class="pf-dob-mode" value="{{ $dob_mode }}">
            <div class="form-group pf-dob-date" @if ($dob_mode === 'age') style="display:none;" @endif>
                {!! Form::label('date_of_birth', __('lang_v1.date_of_birth') . ':') !!}
                {!! Form::date('date_of_birth', old('date_of_birth', ! $dob_est && optional($pd)->date_of_birth ? $pd->date_of_birth->format('Y-m-d') : null), ['class' => 'form-control', 'max' => date('Y-m-d')]) !!}
                <a href="#" class="pf-dob-switch" data-to="age" style="font-size:12px;"><i class="fas fa-question-circle"></i> @lang('clinic.pf_dob_unknown')</a>
            </div>
            <div class="form-group pf-dob-age" @if ($dob_mode !== 'age') style="display:none;" @endif>
                <label>@lang('clinic.pf_age'):</label>
                <div style="display:flex; gap:6px;">
                    <input type="number" name="age_value" class="form-control pf-age" min="0" max="150" step="1" inputmode="numeric" value="{{ old('age_value', $age_cur) }}" style="flex:1 1 auto; min-width:0;">
                    <select name="age_unit" class="form-control" style="width:auto; flex:0 0 auto;">
                        <option value="years" {{ $age_unit_cur !== 'months' ? 'selected' : '' }}>@lang('clinic.pf_age_years')</option>
                        <option value="months" {{ $age_unit_cur === 'months' ? 'selected' : '' }}>@lang('clinic.pf_age_months')</option>
                    </select>
                </div>
                <a href="#" class="pf-dob-switch" data-to="date" style="font-size:12px;"><i class="fas fa-calendar-alt"></i> @lang('clinic.pf_dob_known')</a>
                <p class="help-block" style="margin:2px 0 0; font-size:12px;">@lang('clinic.pf_age_help')</p>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('sex', __('lang_v1.sex') . ':') !!}
                {!! Form::select('sex', $sexes, optional($pd)->sex, ['class' => 'form-control select2']) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('blood_group', __('lang_v1.blood_group') . ':') !!}
                {!! Form::select('blood_group', $blood_groups, optional($pd)->blood_group, ['class' => 'form-control select2']) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('known_allergies', __('lang_v1.known_allergies') . ':') !!}
                {!! Form::text('known_allergies', optional($pd)->known_allergies, ['class' => 'form-control', 'id' => 'known_allergies', 'placeholder' => __('lang_v1.known_allergies_placeholder')]) !!}
                {{-- PosInnova step 3: asked and none, or the common ones in one tap (App\Utils\ClinicAllergies) --}}
                <input type="hidden" name="allergy_form" value="1">
                <label style="display:flex;align-items:center;gap:6px;margin:6px 0 0;font-weight:600">
                    <input type="checkbox" name="no_known_allergies" id="no_known_allergies" value="1" style="width:18px;height:18px;margin:0"
                        @if (optional($pd)->allergy_status === 'none') checked @endif> @lang('phealth.alg_none')
                </label>
                <div class="pf-alg-picks" style="display:flex;flex-wrap:wrap;gap:4px;margin-top:6px">
                    @foreach (\App\Utils\ClinicAllergies::COMMON as $k)
                        <button type="button" class="pf-alg-pick" data-v="{{ __('phealth.alg_' . $k) }}" style="border:1px solid #d0d5dd;background:#fff;border-radius:999px;padding:2px 10px;font-size:12px;min-height:28px">{{ __('phealth.alg_' . $k) }}</button>
                    @endforeach
                </div>
                <script>
                document.addEventListener('DOMContentLoaded', function () {
                    var t = document.getElementById('known_allergies'), none = document.getElementById('no_known_allergies');
                    if (!t) { return; }
                    document.querySelectorAll('.pf-alg-pick').forEach(function (b) {
                        b.addEventListener('click', function () {
                            var v = b.getAttribute('data-v'), have = t.value.split(/[;,]/).map(function (x) { return x.trim(); }).filter(Boolean);
                            if (have.indexOf(v) < 0) { have.push(v); }
                            t.value = have.join('; ');
                            if (none) { none.checked = false; }
                        });
                    });
                    t.addEventListener('input', function () { if (t.value.trim() && none) { none.checked = false; } });
                    if (none) { none.addEventListener('change', function () { if (none.checked) { t.value = ''; } }); }
                });
                </script>
            </div>
        </div>
        <div class="clearfix"></div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('occupation', __('clinic.pf_occupation') . ':') !!}
                {!! Form::text('occupation', old('occupation', optional($pd)->occupation), ['class' => 'form-control', 'maxlength' => 120, 'placeholder' => __('clinic.pf_occupation_ph')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('marital_status', __('clinic.pf_marital_status') . ':') !!}
                {!! Form::select('marital_status', ['' => __('messages.please_select')] + collect(\App\PatientDetail::MARITAL_STATUSES)->mapWithKeys(fn ($m) => [$m => __('clinic.ms_' . $m)])->all(), old('marital_status', optional($pd)->marital_status), ['class' => 'form-control select2']) !!}
            </div>
        </div>
    </div>
@endcomponent

{{-- Contact details --}}
@component('components.widget', ['class' => 'box-solid', 'title' => __('contact.contact_info', ['contact' => __('lang_v1.patient')])])
    <div class="row">
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('mobile', __('contact.mobile') . ':*') !!}
                <div class="input-group">
                    <span class="input-group-addon"><i class="fa fa-mobile"></i></span>
                    {!! Form::text('mobile', $contact->mobile ?? null, ['class' => 'form-control', 'required', 'placeholder' => __('contact.mobile')]) !!}
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('alternate_number', __('contact.alternate_contact_number') . ':') !!}
                {!! Form::text('alternate_number', $contact->alternate_number ?? null, ['class' => 'form-control', 'placeholder' => __('contact.alternate_contact_number')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('landline', __('contact.landline') . ':') !!}
                {!! Form::text('landline', $contact->landline ?? null, ['class' => 'form-control', 'placeholder' => __('contact.landline')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('email', __('business.email') . ':') !!}
                {!! Form::email('email', $contact->email ?? null, ['class' => 'form-control', 'placeholder' => __('business.email')]) !!}
            </div>
        </div>

        <div class="clearfix"></div>

        {{-- PosInnova: whose number is the mobile? A child, an elderly parent, a very sick or disabled
             patient is reached through someone else: that person gets the messages, named for the patient. --}}
        @php
            $cp_name = old('contact_person_name', optional($pd)->contact_person_name);
            $cp_rel = old('contact_person_relationship', optional($pd)->contact_person_relationship);
            $cp_on = old('phone_owner') ? old('phone_owner') === 'other' : trim((string) $cp_name) !== '';
            $cp_choices = \App\Utils\ClinicFamily::relationshipChoices();
            if ($cp_rel && ! isset($cp_choices[$cp_rel])) {
                $cp_choices = [$cp_rel => $cp_rel] + $cp_choices;   // a relationship typed before the list existed
            }
        @endphp
        <div class="col-md-12">
            <div class="pf-cp" style="background:#f5f3ff; border:1px solid #ddd6fe; border-radius:8px; padding:8px 12px; margin-bottom:14px;">
                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:4px 16px;">
                    <strong><i class="fas fa-user-friends" style="color:#6d28d9;"></i> @lang('clinic.cp_whose_number')</strong>
                    <label style="font-weight:normal; margin:0; min-height:32px; display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                        <input type="radio" name="phone_owner" value="self" class="pf-cp-owner" {{ $cp_on ? '' : 'checked' }}> @lang('clinic.cp_own_number')
                    </label>
                    <label style="font-weight:normal; margin:0; min-height:32px; display:inline-flex; align-items:center; gap:6px; cursor:pointer;">
                        <input type="radio" name="phone_owner" value="other" class="pf-cp-owner" {{ $cp_on ? 'checked' : '' }}> @lang('clinic.cp_someone_else')
                    </label>
                </div>
                <p class="pf-cp-child text-warning" style="display:none; margin:6px 0 0; font-weight:600;"><i class="fas fa-child"></i> @lang('clinic.cp_child_hint')</p>
                <div class="row pf-cp-fields" style="margin-top:8px; {{ $cp_on ? '' : 'display:none;' }}">
                    <div class="col-sm-6">
                        <div class="form-group" style="margin-bottom:6px;">
                            <label for="contact_person_name">@lang('clinic.cp_name'):*</label>
                            <input type="text" name="contact_person_name" id="contact_person_name" class="form-control pf-cp-name" maxlength="150" value="{{ $cp_name }}" placeholder="{{ __('clinic.cp_name_ph') }}">
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group" style="margin-bottom:6px;">
                            <label for="contact_person_relationship">@lang('clinic.cp_relationship'):</label>
                            <select name="contact_person_relationship" id="contact_person_relationship" class="form-control">
                                @if (! $cp_rel)<option value="" selected>{{ __('messages.please_select') }}</option>@endif
                                @foreach ($cp_choices as $rk => $rl)
                                    <option value="{{ $rk }}" {{ (string) $cp_rel === (string) $rk ? 'selected' : '' }}>{{ $rl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <p class="help-block" style="margin:4px 0 0;">@lang('clinic.cp_help')</p>
            </div>
        </div>

        {{-- PosInnova: every patient gets the automatic WhatsApp messages about appointments; only a
             patient who replied STOP is off, and reception turns them back on when the patient asks --}}
        @php
            $wa_stopped = ! empty($pd) && $pd->exists && $pd->whatsapp_opt_out_at && ! $pd->whatsapp_opt_in;
        @endphp
        <div class="col-md-12">
            <div style="background:{{ $wa_stopped ? '#fffbeb' : '#f0fdf4' }}; border:1px solid {{ $wa_stopped ? '#fde68a' : '#bbf7d0' }}; border-radius:8px; padding:8px 12px; margin-bottom:14px;" id="wa_consent_box">
                <div class="checkbox" style="margin:0;">
                    @if ($wa_stopped)
                        <label style="font-weight:600;">
                            <input type="checkbox" name="whatsapp_resume" value="1" id="whatsapp_resume" {{ old('whatsapp_resume') ? 'checked' : '' }}>
                            <i class="fab fa-whatsapp" style="color:#16a34a;"></i> @lang('clinic.wa_consent_resume')
                        </label>
                    @else
                        <span style="font-weight:600;"><i class="fab fa-whatsapp" style="color:#16a34a;"></i> @lang('clinic.wa_consent_on')</span>
                    @endif
                    <span style="display:inline-flex; gap:6px; align-items:center; margin-left:8px;">
                        <label for="whatsapp_language" style="margin:0; font-weight:normal;" class="text-muted">@lang('clinic.wa_consent_lang')</label>
                        <select name="whatsapp_language" id="whatsapp_language" class="form-control input-sm" style="width:auto;">
                            <option value="">@lang('clinic.wa_consent_lang_default')</option>
                            <option value="fr" {{ old('whatsapp_language', optional($pd)->whatsapp_language) == 'fr' ? 'selected' : '' }}>Français</option>
                            <option value="en" {{ old('whatsapp_language', optional($pd)->whatsapp_language) == 'en' ? 'selected' : '' }}>English</option>
                        </select>
                    </span>
                </div>
                <p class="help-block" style="margin:4px 0 0;">
                    @lang('clinic.wa_consent_help')
                    @if ($wa_stopped)
                        <br><span class="text-warning"><i class="fas fa-ban"></i> {{ __('clinic.wa_consent_stopped', ['date' => @format_date($pd->whatsapp_opt_out_at)]) }}</span>
                    @elseif (! empty($pd) && $pd->whatsapp_opt_in && $pd->whatsapp_opt_in_at)
                        <br><span class="text-success"><i class="fas fa-check"></i> {{ __('clinic.wa_consent_since', ['date' => @format_date($pd->whatsapp_opt_in_at)]) }}</span>
                    @endif
                </p>
            </div>
        </div>

        <div class="clearfix"></div>

        <div class="col-md-6">
            <div class="form-group">
                {!! Form::label('address_line_1', __('lang_v1.address_line_1') . ':') !!}
                {!! Form::text('address_line_1', $contact->address_line_1 ?? null, ['class' => 'form-control', 'placeholder' => __('lang_v1.address_line_1')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('city', __('business.city') . ':') !!}
                {!! Form::text('city', $contact->city ?? null, ['class' => 'form-control', 'placeholder' => __('business.city')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('state', __('business.state') . ':') !!}
                {!! Form::text('state', $contact->state ?? null, ['class' => 'form-control', 'placeholder' => __('business.state')]) !!}
            </div>
        </div>
    </div>
@endcomponent

{{-- PosInnova: Next of kin and Insurance are folded until opened (or when they already hold something) --}}
@php
    $pf_fold_header = function ($title, $key, $open) {
        return '<button type="button" class="pf-fold" data-fold="'.$key.'" aria-expanded="'.($open ? 'true' : 'false').'"'
            .' style="background:none;border:0;padding:0;width:100%;text-align:left;display:flex;align-items:center;gap:8px;cursor:pointer;">'
            .'<h3 class="box-title" style="margin:0;">'.e($title).'</h3>'
            .'<small class="text-muted pf-fold-hint" style="'.($open ? 'display:none;' : '').'">'.e(__('clinic.pf_fold_hint')).'</small>'
            .'<i class="fas fa-chevron-down pf-fold-icon" style="margin-left:auto;transition:transform .2s;'.($open ? 'transform:rotate(180deg);' : '').'"></i>'
            .'</button>';
    };
    $pf_filled = function (array $fields) use ($pd) {
        foreach ($fields as $f) {
            if (filled(old($f, optional($pd)->$f))) {
                return true;
            }
        }

        return false;
    };
    $kin_open = $pf_filled(['next_of_kin_name', 'next_of_kin_phone', 'next_of_kin_relationship']);
    $ins_open = $pf_filled(['insurer_id', 'insurance_number', 'insurance_coverage_pct', 'insurance_expiry_date']);
@endphp

{{-- Next of kin --}}
@component('components.widget', ['class' => 'box-solid', 'header' => $pf_fold_header(__('lang_v1.next_of_kin'), 'kin', $kin_open)])
    <div class="pf-fold-body" data-fold-body="kin" @unless ($kin_open) style="display:none;" @endunless>
    <div class="row">
        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('next_of_kin_name', __('lang_v1.next_of_kin_name') . ':') !!}
                {!! Form::text('next_of_kin_name', optional($pd)->next_of_kin_name, ['class' => 'form-control', 'placeholder' => __('lang_v1.next_of_kin_name')]) !!}
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('next_of_kin_phone', __('lang_v1.next_of_kin_phone') . ':') !!}
                {!! Form::text('next_of_kin_phone', optional($pd)->next_of_kin_phone, ['class' => 'form-control', 'placeholder' => __('lang_v1.next_of_kin_phone')]) !!}
            </div>
        </div>
        <div class="col-md-4">
            <div class="form-group">
                {!! Form::label('next_of_kin_relationship', __('lang_v1.next_of_kin_relationship') . ':') !!}
                {!! Form::text('next_of_kin_relationship', optional($pd)->next_of_kin_relationship, ['class' => 'form-control', 'placeholder' => __('lang_v1.next_of_kin_relationship_placeholder')]) !!}
            </div>
        </div>
    </div>
    </div>
@endcomponent

{{-- Insurance --}}
@component('components.widget', ['class' => 'box-solid', 'header' => $pf_fold_header(__('lang_v1.insurance'), 'ins', $ins_open)])
    <div class="pf-fold-body" data-fold-body="ins" @unless ($ins_open) style="display:none;" @endunless>
    <div class="row">
        <div class="col-md-3">
            {{-- PosInnova clinic phase 5: the insurer is chosen from the insurer list --}}
            @php
                $ins_list = \App\ClinicInsurer::forBusiness(session('user.business_id'))
                    ->where(function ($q) use ($pd) { $q->where('is_active', 1)->orWhere('id', optional($pd)->insurer_id ?: 0); })
                    ->orderBy('name')->get();
            @endphp
            <div class="form-group">
                {!! Form::label('insurer_id', __('lang_v1.insurance_provider') . ':') !!}
                <select name="insurer_id" id="insurer_id" class="form-control">
                    <option value="">@lang('clinic.ins_none')</option>
                    @foreach ($ins_list as $ins)
                        <option value="{{ $ins->id }}" data-pct="{{ is_null($ins->default_pct) ? '' : \App\Utils\ClinicInsurance::pct($ins->default_pct) }}" {{ old('insurer_id', optional($pd)->insurer_id) == $ins->id ? 'selected' : '' }}>{{ $ins->name }}</option>
                    @endforeach
                </select>
                @if ($ins_list->isEmpty())
                    <p class="help-block">@lang('clinic.ins_none_defined')
                        @can('clinic_insurance.manage')<a href="{{ action([\App\Http\Controllers\ClinicInsurerController::class, 'create']) }}" target="_blank">@lang('clinic.ins_add_insurer')</a>@endcan
                    </p>
                @endif
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('insurance_number', __('lang_v1.insurance_number') . ':') !!}
                {!! Form::text('insurance_number', optional($pd)->insurance_number, ['class' => 'form-control', 'placeholder' => __('lang_v1.insurance_number')]) !!}
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('insurance_coverage_pct', __('lang_v1.insurance_coverage_pct') . ':') !!}
                <div class="input-group">
                    {!! Form::text('insurance_coverage_pct', optional($pd)->insurance_coverage_pct, ['class' => 'form-control input_number', 'id' => 'insurance_coverage_pct', 'placeholder' => __('clinic.ins_pct_default_ph')]) !!}
                    <span class="input-group-addon">%</span>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="form-group">
                {!! Form::label('insurance_expiry_date', __('lang_v1.insurance_expiry_date') . ':') !!}
                {!! Form::date('insurance_expiry_date', optional($pd)->insurance_expiry_date ? optional($pd)->insurance_expiry_date->format('Y-m-d') : null, ['class' => 'form-control']) !!}
            </div>
        </div>
    </div>
    </div>
@endcomponent

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var sel = document.getElementById('insurer_id'), pct = document.getElementById('insurance_coverage_pct');
        if (!sel || !pct) { return; }
        var base = pct.getAttribute('placeholder');
        function sync() {
            var d = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].getAttribute('data-pct') : '';
            pct.setAttribute('placeholder', d ? @json(__('clinic.ins_pct_insurer_default')).replace(':pct', d) : base);
        }
        sel.addEventListener('change', sync);
        sync();
    });
</script>

<script>
    // PosInnova: birth date / age switch and the folded sections. Plain JS on the document, so it also
    // works when this form is in the quick-registration dialog (and is set up once).
    if (! window.__pfFormBound) {
        window.__pfFormBound = true;
        document.addEventListener('click', function (e) {
            var sw = e.target.closest && e.target.closest('.pf-dob-switch');
            if (sw) {
                e.preventDefault();
                var box = sw.closest('.pf-dob'), to = sw.getAttribute('data-to');
                box.querySelector('.pf-dob-mode').value = to;
                box.querySelector('.pf-dob-date').style.display = to === 'date' ? '' : 'none';
                box.querySelector('.pf-dob-age').style.display = to === 'age' ? '' : 'none';
                var f = box.querySelector(to === 'age' ? '.pf-age' : 'input[type=date]');
                if (f) { f.focus(); }
                return;
            }
            var fold = e.target.closest && e.target.closest('.pf-fold');
            if (fold) {
                e.preventDefault();
                var form = fold.closest('form') || document;
                var body = form.querySelector('[data-fold-body="' + fold.getAttribute('data-fold') + '"]');
                if (!body) { return; }
                var open = body.style.display === 'none';
                body.style.display = open ? '' : 'none';
                fold.setAttribute('aria-expanded', open ? 'true' : 'false');
                var icon = fold.querySelector('.pf-fold-icon'), hint = fold.querySelector('.pf-fold-hint');
                if (icon) { icon.style.transform = open ? 'rotate(180deg)' : ''; }
                if (hint) { hint.style.display = open ? 'none' : ''; }
            }
        });

        // whose number: "someone else" asks who answers it; a child is pointed at it
        var pfCpSync = function (box, focus) {
            if (! box) { return; }
            var form = box.closest('form') || document;
            var other = !! box.querySelector('.pf-cp-owner[value=other]:checked');
            var fields = box.querySelector('.pf-cp-fields'), name = box.querySelector('.pf-cp-name');
            fields.style.display = other ? '' : 'none';
            if (name) { name.required = other; if (other && focus) { name.focus(); } }
            // the age from the birth date, or the age typed when the date is unknown
            var years = null, mode = form.querySelector('.pf-dob-mode');
            if (mode && mode.value === 'age') {
                var v = parseFloat((form.querySelector('.pf-age') || {}).value), u = (form.querySelector('select[name=age_unit]') || {}).value;
                if (! isNaN(v)) { years = u === 'months' ? v / 12 : v; }
            } else {
                var d = (form.querySelector('input[name=date_of_birth]') || {}).value;
                if (d) { years = (Date.now() - new Date(d + 'T00:00:00').getTime()) / 31557600000; }
            }
            var child = box.querySelector('.pf-cp-child');
            if (child) { child.style.display = (years !== null && years >= 0 && years < 16 && ! other) ? '' : 'none'; }
        };
        document.addEventListener('change', function (e) {
            var t = e.target;
            if (t.classList && t.classList.contains('pf-cp-owner')) { pfCpSync(t.closest('.pf-cp'), true); return; }
            if (t.name === 'date_of_birth' || t.name === 'age_value' || t.name === 'age_unit') {
                var f = t.closest('form'); if (f) { pfCpSync(f.querySelector('.pf-cp'), false); }
            }
        });
        document.addEventListener('input', function (e) {
            if (e.target.name === 'age_value') { var f = e.target.closest('form'); if (f) { pfCpSync(f.querySelector('.pf-cp'), false); } }
        });
        // a form emptied for the next patient (the quick registration dialog)
        document.addEventListener('reset', function (e) {
            var box = e.target.querySelector && e.target.querySelector('.pf-cp');
            if (box) { setTimeout(function () { pfCpSync(box, false); }, 0); }
        }, true);
        var pfCpAll = function () { Array.prototype.forEach.call(document.querySelectorAll('.pf-cp'), function (b) { pfCpSync(b, false); }); };
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pfCpAll); } else { pfCpAll(); }
    }
</script>

{{-- Notes --}}
@component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.additional_notes')])
    <div class="row">
        <div class="col-md-12">
            <div class="form-group">
                {!! Form::textarea('notes', ! empty($pf_quick) ? '' : optional($pd)->notes, ['class' => 'form-control pi-points pi-quiet', 'rows' => 3, 'id' => 'patient_notes', 'placeholder' => __('lang_v1.additional_notes')]) !!}
                @include('clinic.partials.points_js')
            </div>
        </div>
    </div>
@endcomponent

{{-- PosInnova: patient portal PIN, always made by the system. Registering makes the first one (shown once
     and sent to the patient's WhatsApp); on edit, a role with "Set and reset portal PINs" can give a new one.
     A PIN made by the system is temporary: the patient chooses his own at his next sign-in. --}}
@if (empty($pd) || auth()->user()->can('patient.reset_portal_pin'))
@component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.portal_pin')])
    <div id="portal_pin_box">
        @if (empty($pd))
            <p class="help-block" style="margin:0;"><i class="fas fa-magic"></i> @lang('clinic.pin_auto_new')</p>
        @else
            <p style="margin:0 0 6px;"><strong>{{ ! empty($pd->portal_pin) ? ($pd->portal_pin_temporary ? __('clinic.pin_status_temporary') : __('clinic.pin_status_own')) : __('clinic.portal_pin_not_set') }}</strong>
                @if (! empty($pd->portal_locked_until) && \Carbon::parse($pd->portal_locked_until)->isFuture())
                    · {{ __('clinic.portal_locked', ['time' => \Carbon::parse($pd->portal_locked_until)->format('H:i')]) }}
                @endif
            </p>
            <div class="checkbox" style="margin:0;">
                <label><input type="checkbox" name="portal_pin_new" value="1" id="portal_pin_new"> @lang('clinic.pin_give_new')</label>
            </div>
            <p class="help-block" style="margin:4px 0 0;">@lang('clinic.pin_give_new_help')</p>
        @endif
    </div>
@endcomponent
@endif
