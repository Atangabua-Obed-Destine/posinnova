{{-- PosInnova: register an emergency from any page without leaving it (the red "Emergency" button in the header, or F2).
     The same save as Front desk > Emergency (ClinicEmergencyController::store, answered in JSON): triage colour, a known
     patient or one not identified, what happened, the first vitals. Whatever was being typed on the page stays there. --}}
@php $em_levels = \App\Utils\ClinicEmergency::LEVELS; @endphp
<style>
    #pi_em_modal .em-q-tri { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin-bottom: 10px; }
    #pi_em_modal .em-q-tri label { margin: 0; border: 2px solid var(--c); background: var(--b); color: #101828; border-radius: 10px; padding: 9px 4px; text-align: center; font-weight: 700; cursor: pointer; font-size: 13px; }
    #pi_em_modal .em-q-tri input { position: absolute; opacity: 0; }
    #pi_em_modal .em-q-tri label.on { background: var(--c); color: #fff; }
    #pi_em_modal .em-q-who { display: flex; gap: 8px; margin-bottom: 10px; }
    #pi_em_modal .em-q-who label { flex: 1; margin: 0; border: 1px solid #d0d5dd; border-radius: 10px; padding: 9px; text-align: center; cursor: pointer; font-weight: 600; }
    #pi_em_modal .em-q-who label.on { border-color: #d92d20; background: #fef3f2; color: #b42318; }
    #pi_em_modal .em-q-who input { position: absolute; opacity: 0; }
    #pi_em_modal .em-q-vit { display: flex; flex-wrap: wrap; gap: 8px; }
    #pi_em_modal .em-q-vit label { font-weight: 500; font-size: 12px; margin: 0; }
    #pi_em_modal .em-q-vit input { width: 70px; display: block; }
    @media (max-width: 480px) { #pi_em_modal .em-q-tri { grid-template-columns: repeat(2, 1fr); } }
</style>
<div class="modal fade" id="pi_em_modal" tabindex="-1" role="dialog" aria-labelledby="pi_em_title">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="pi_em_form" action="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'store']) }}" method="POST" autocomplete="off">
            @csrf
            <div class="modal-header" style="background:#d92d20;color:#fff;border-radius:6px 6px 0 0;">
                <button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')" style="color:#fff;opacity:.9;">&times;</button>
                <h4 class="modal-title" id="pi_em_title"><i class="fas fa-ambulance"></i> @lang('emergency.quick_title')</h4>
            </div>
            <div class="modal-body">
                <div class="em-q-tri" role="radiogroup" aria-label="@lang('emergency.triage')">
                    @foreach ($em_levels as $l)
                        <label style="--c: {{ \App\Utils\ClinicEmergency::COLOURS[$l] }}; --b: {{ \App\Utils\ClinicEmergency::BG[$l] }};">
                            <input type="radio" name="triage_level" value="{{ $l }}" required> {{ __('emergency.triage_' . $l) }}
                        </label>
                    @endforeach
                </div>
                <div class="em-q-who">
                    <label class="on"><input type="radio" name="who" value="unknown" checked> <i class="fas fa-user-secret"></i> @lang('emergency.unknown')</label>
                    <label><input type="radio" name="who" value="known"> <i class="fas fa-id-card"></i> @lang('emergency.known')</label>
                </div>
                <div id="pi_em_unknown" class="row">
                    <div class="col-xs-6 form-group">
                        <label for="pi_em_sex">@lang('emergency.sex')</label>
                        <select name="sex" id="pi_em_sex" class="form-control">
                            <option value="">—</option>
                            <option value="F">{{ __('emergency.sex_F') }}</option>
                            <option value="M">{{ __('emergency.sex_M') }}</option>
                            <option value="U">{{ __('emergency.sex_U') }}</option>
                        </select>
                    </div>
                    <div class="col-xs-6 form-group">
                        <label for="pi_em_age">@lang('emergency.age')</label>
                        <input type="number" min="0" max="120" name="age" id="pi_em_age" class="form-control" placeholder="@lang('emergency.age_ph')">
                    </div>
                    <div class="col-xs-12 form-group">
                        <label for="pi_em_desc">@lang('emergency.description')</label>
                        <input type="text" name="description" id="pi_em_desc" class="form-control" maxlength="250">
                    </div>
                </div>
                <div id="pi_em_known" class="form-group" style="display:none;">
                    <label for="pi_em_patient">@lang('emergency.find_patient')</label>
                    <select name="contact_id" id="pi_em_patient" class="form-control" style="width:100%"></select>
                </div>
                <div class="form-group">
                    <label for="pi_em_complaint">@lang('emergency.complaint') *</label>
                    <input type="text" name="complaint" id="pi_em_complaint" class="form-control" maxlength="250" required placeholder="@lang('emergency.complaint_ph')">
                </div>
                @include('registers.partials.cause_select', ['id' => 'pi_em_cause'])
                <div class="form-group">
                    <label for="pi_em_arrival">@lang('emergency.arrival')</label>
                    <select name="arrival_mode" id="pi_em_arrival" class="form-control">
                        @foreach (\App\Utils\ClinicEmergency::ARRIVALS as $a)<option value="{{ $a }}">{{ __('emergency.arrival_' . $a) }}</option>@endforeach
                    </select>
                </div>
                <div class="em-q-vit">
                    <label>TA / BP <span style="display:flex;gap:3px;"><input type="number" name="vitals_bp_systolic" min="40" max="300" class="form-control input-sm" aria-label="Systolic"><input type="number" name="vitals_bp_diastolic" min="20" max="200" class="form-control input-sm" aria-label="Diastolic"></span></label>
                    <label>FC / Pulse <input type="number" name="vitals_pulse" min="20" max="250" class="form-control input-sm"></label>
                    <label>SpO2 % <input type="number" name="vitals_spo2" min="40" max="100" class="form-control input-sm"></label>
                    <label>T° <input type="text" inputmode="decimal" name="vitals_temperature" class="form-control input-sm"></label>
                </div>
                @if (\App\Utils\ComaScore::ready())
                    {{-- PosInnova: the coma score at the door, from any page (ComaScore; the same save reads it) --}}
                    <div style="margin-top:10px;">@include('clinic.partials.coma_picker', ['id' => 'pi_em_coma', 'fresh' => true, 'dob' => null])</div>
                @endif
                <div id="pi_em_dup" class="alert alert-warning" style="display:none;margin:10px 0 0;">
                    <strong id="pi_em_dup_msg"></strong> <a id="pi_em_dup_open" href="#" style="font-weight:700;">@lang('emergency.dup_open')</a>
                    <label style="display:block;margin-top:6px;font-weight:600;"><input type="checkbox" name="not_duplicate" value="1"> @lang('emergency.dup_other')</label>
                </div>
                <div id="pi_em_err" class="text-danger" style="margin-top:8px;font-weight:600;"></div>
            </div>
            <div class="modal-footer">
                <a href="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'index']) }}" class="pull-left" style="margin-top:7px;">@lang('emergency.quick_board')</a>
                <button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button>
                <button type="submit" class="btn btn-danger" id="pi_em_save"><i class="fas fa-ambulance"></i> @lang('emergency.quick_save')</button>
            </div>
        </form>
    </div>
</div>
<script>
    (function () {
        function ready(fn) { if (window.jQuery) { jQuery(fn); } else { document.addEventListener('DOMContentLoaded', function () { jQuery(fn); }); } }
        ready(function ($) {
            var $m = $('#pi_em_modal'), $f = $('#pi_em_form');
            if (! $m.length) return;
            $m.appendTo('body');
            function mark($group) { $group.find('label').each(function () { $(this).toggleClass('on', $(this).find('input').is(':checked')); }); }
            $f.on('change', '.em-q-tri input', function () { mark($f.find('.em-q-tri')); });
            $f.on('change', '.em-q-who input', function () {
                mark($f.find('.em-q-who'));
                var unknown = this.value === 'unknown';
                $('#pi_em_unknown').toggle(unknown);
                $('#pi_em_known').toggle(! unknown);
            });
            var s2 = false;
            $m.on('shown.bs.modal', function () {
                if (! s2 && $.fn.select2) {
                    $('#pi_em_patient').select2({
                        dropdownParent: $m,
                        ajax: { url: @json(route('patients.search')), dataType: 'json', delay: 250,
                            data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } },
                        minimumInputLength: 1, width: '100%', placeholder: @json(__('emergency.find_patient')),
                    });
                    s2 = true;
                }
                $f.find('.em-q-tri input').first().trigger('focus');
            });
            function reset() {
                $f[0].reset();
                $('#pi_em_patient').val(null).trigger('change');
                $('#pi_em_dup').hide(); $('#pi_em_err').text('');
                mark($f.find('.em-q-tri')); mark($f.find('.em-q-who'));
                $('#pi_em_unknown').show(); $('#pi_em_known').hide();
                $f.find('.pi-coma').each(function () { this.open = false; if (window.PiComa) { PiComa.update(this); } });
            }
            // a child under 5 (age typed): the Blantyre score first, while nothing is picked yet
            $f.on('input', '#pi_em_age', function () {
                var a = parseInt(this.value, 10), el = $f.find('.pi-coma')[0];
                if (! el || isNaN(a) || $(el).find('input[name^=gcs_g_]:checked, input[name^=gcs_b_]:checked').length) return;
                $(el).find('input[name=gcs_scale][value=' + (a < 5 ? 'blantyre' : 'glasgow') + ']').prop('checked', true);
                if (window.PiComa) { PiComa.update(el); }
            });
            $m.on('hidden.bs.modal', function () { $('#pi_em_err').text(''); });
            $f.on('submit', function (e) {
                e.preventDefault();
                e.stopPropagation();   // common.js would disable the button for good
                $('#pi_em_err').text('');
                if (! $f.find('[name=triage_level]:checked').length) { $('#pi_em_err').text(@json(__('emergency.err_triage'))); return; }
                var $b = $('#pi_em_save').prop('disabled', true);
                $.ajax({ url: $f.attr('action'), type: 'POST', data: $f.serialize(), dataType: 'json', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                    .done(function (r) {
                        if (r.success) {
                            $m.modal('hide');
                            reset();
                            if (window.toastr) {
                                toastr.success(r.msg + ' <a href="' + r.visit + '" style="color:#fff;text-decoration:underline;">' + @json(__('emergency.quick_open')) + '</a>', '', { timeOut: 9000, escapeHtml: false });
                            }
                            $(document).trigger('pi:emergency-registered', [r]);
                        } else if (r.duplicate) {
                            $('#pi_em_dup_msg').text(r.msg);
                            $('#pi_em_dup_open').attr('href', r.url);
                            $('#pi_em_dup').show();
                        } else {
                            $('#pi_em_err').text(r.msg || @json(__('messages.something_went_wrong')));
                        }
                    })
                    .fail(function (x) {
                        $('#pi_em_err').text((x.responseJSON && (x.responseJSON.msg || x.responseJSON.message)) || @json(__('messages.something_went_wrong')));
                    })
                    .always(function () { $b.prop('disabled', false); });
            });
            // F2: the emergency window from anywhere (not while typing in another dialog)
            $(document).on('keydown', function (e) {
                if (e.key === 'F2' && ! $('.modal.in').not($m).length) { e.preventDefault(); $m.modal('show'); }
            });
        });
    })();
</script>
