{{--
    PosInnova: tells a doctor, once, that procedures done in the room are no longer asked as lab tests.
    Shown on My practice and in the consultation's "Procedures done" box until the doctor has ticked a procedure
    himself once, or pressed "Got it" (kept on this device). Names the clinic's procedures and the old lab
    requests that were moved, so he recognises his own work.
--}}
@php
    $pw_bid = (int) session('user.business_id');
    $pw_me = (int) auth()->id();
    $pw_on = \App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::canRecord()
        && ! \App\PatientProcedure::where('business_id', $pw_bid)->where('done_by', $pw_me)->whereNull('from_lab_request_id')->exists();
    $pw_list = $pw_on ? \App\Utils\ClinicProcedures::offered($pw_bid) : collect();
    $pw_on = $pw_on && $pw_list->isNotEmpty();
    $pw_moved = $pw_on ? \App\PatientProcedure::where('business_id', $pw_bid)->whereNotNull('from_lab_request_id')->get()
        ->map(fn ($p) => \App\Utils\ClinicProcedures::displayName($p))->unique()->sort()->values() : collect();
    $pw_names = $pw_list->map(fn ($p) => \App\Utils\ClinicProcedures::displayName($p))->sort()->values();
@endphp
@if ($pw_on)
<div class="pi-procnew" id="pi_procnew" data-key="pi_procnew_{{ $pw_bid }}_{{ $pw_me }}">
    <style>
        .pi-procnew { border:1px solid #b2ddff; background:#eff8ff; border-radius:12px; padding:12px 14px; margin:0 0 14px; color:#1d2939; }
        .pi-procnew h3 { margin:0 0 6px; font-size:15px; font-weight:700; color:#175cd3; }
        .pi-procnew ol { margin:0 0 8px; padding-left:20px; }
        .pi-procnew li { margin:3px 0; line-height:1.45; }
        .pi-procnew .pn-names { font-weight:600; }
        .pi-procnew .pn-ok { margin-top:4px; }
    </style>
    <h3><i class="fas fa-user-md" aria-hidden="true"></i> @lang('procedures.new_title')</h3>
    <ol>
        <li>@lang('procedures.new_1')</li>
        <li>@lang('procedures.new_2')</li>
        <li>@lang('procedures.new_3') <span class="pn-names">{{ $pw_names->take(12)->implode(', ') }}@if ($pw_names->count() > 12) …@endif</span>.</li>
        @if ($pw_moved->isNotEmpty())
            <li>{{ __('procedures.new_moved', ['names' => $pw_moved->implode(', ')]) }}</li>
        @endif
        <li>@lang(\App\Utils\ClinicProcedures::canManage() ? 'procedures.new_missing_manager' : 'procedures.new_missing')</li>
    </ol>
    <button type="button" class="btn btn-primary btn-sm pn-ok" id="pi_procnew_ok">@lang('procedures.new_ok')</button>
    @if (\App\Utils\ClinicProcedures::canManage())
        <a href="{{ url('clinic/procedures') }}" class="btn btn-default btn-sm pn-ok">@lang('procedures.new_setup')</a>
    @endif
    <script>
        (function () {
            var box = document.getElementById('pi_procnew');
            if (!box) return;
            var key = box.getAttribute('data-key');
            try { if (localStorage.getItem(key) === '1') { box.remove(); return; } } catch (e) {}
            document.getElementById('pi_procnew_ok').addEventListener('click', function () {
                try { localStorage.setItem(key, '1'); } catch (e) {}
                box.remove();
            });
        })();
    </script>
</div>
@endif
