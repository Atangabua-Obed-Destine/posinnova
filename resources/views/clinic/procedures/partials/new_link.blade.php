{{-- PosInnova: "Procedure without a consultation": the patient came straight to the doctor (VisitProcedureController::create). --}}
@if (\App\Utils\ClinicProcedures::forVisits((int) session('user.business_id')) && \App\Utils\ClinicProcedures::canRecord())
    <p style="margin:0 0 14px"><a href="{{ url('clinic/procedures/new') }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline pi-proc-new" title="{{ __('procedures.n_btn_help') }}"><i class="fas fa-user-md"></i> @lang('procedures.n_btn')</a></p>
@endif
