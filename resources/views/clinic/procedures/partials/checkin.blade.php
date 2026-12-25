{{--
    PosInnova: at check-in: a consultation, or a procedure only (no consultation fee; what is ticked goes on the bill now).
    Only for a clinic with procedures on its list. $procedures: ClinicProcedures::offered(); $doctors (for the step number).
    Sends purpose (consult | procedure), proc_ids[].
--}}
@if ($procedures->isNotEmpty())
    @php $cp_only = old('purpose', request('purpose')) === 'procedure'; @endphp
    <div class="ci-step">{{ empty($doctors) ? 2 : 3 }}. @lang('procedures.ci_step')</div>
    <div class="ci-cards" id="ci_purpose" style="margin-bottom:12px">
        <label class="ci-card {{ $cp_only ? '' : 'is-on' }}"><input type="radio" name="purpose" value="consult" @checked(! $cp_only)>
            <div class="ci-title"><i class="fas fa-stethoscope" aria-hidden="true"></i> @lang('procedures.ci_consult')</div><div class="ci-sub">@lang('procedures.ci_consult_sub')</div></label>
        <label class="ci-card {{ $cp_only ? 'is-on' : '' }}"><input type="radio" name="purpose" value="procedure" @checked($cp_only)>
            <div class="ci-title"><i class="fas fa-user-md" aria-hidden="true"></i> @lang('procedures.ci_only')</div><div class="ci-sub">@lang('procedures.ci_only_sub')</div></label>
    </div>
    <fieldset id="ci_procs" @if (! $cp_only) disabled hidden @endif style="min-width:0;margin-bottom:12px">
        <div class="ci-step">{{ empty($doctors) ? 3 : 4 }}. @lang('procedures.ci_which')</div>
        <p class="text-muted" style="margin-bottom:8px">@lang('procedures.ci_which_hint')</p>
        @include('clinic.procedures.partials.pick', ['pk_list' => $procedures])
        @include('clinic.partials.patient_price')
    </fieldset>
    <style>
        #ci_procs[hidden] { display:none !important; }
        /* nobody is consulted: no package, no covered visit, no plan (one that is not paid still blocks the check-in) */
        .ci-only #ci_consult, .ci-only #cover_box, .ci-only #plan_box > :not(.callout-danger) { display:none !important; }
        #ci_purpose .ci-card input:focus-visible ~ .ci-title { text-decoration:underline; }
    </style>
    <script>
    (function () {
        var f = document.getElementById('visit_form'), set = document.getElementById('ci_procs');
        function look() {
            var on = f.querySelector('input[name=purpose]:checked'), only = !! on && on.value === 'procedure';
            f.classList.toggle('ci-only', only); set.disabled = ! only; set.hidden = ! only;
        }
        document.getElementById('ci_purpose').addEventListener('change', look);
        window.addEventListener('pageshow', look);
        look();
        // what this patient already paid and never had done
        document.addEventListener('DOMContentLoaded', function () {
            var seq = 0, $p = $('#visit_patient_id');
            function paid() {
                var mine = ++seq, id = $p.val();
                if (! id) { PkPick.paid([]); return; }
                $.getJSON('{{ url('clinic/procedures/paid') }}/' + encodeURIComponent(id), function (r) { if (mine === seq) { PkPick.paid(r.ids || []); } });
            }
            $p.on('change', paid); paid();
        });
    })();
    </script>
@endif
