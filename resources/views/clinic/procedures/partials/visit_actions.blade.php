{{--
    PosInnova: on the visit's page: the procedure to record, "procedure only" instead of a consultation, back to the
    waiting room, and the check-in cancelled after the patient was called in, while nothing is recorded. $visit
--}}
@php
    $va_on = \App\Utils\ClinicProcedures::available() && \App\Utils\VisitFee::ready();
    $va_u = auth()->user();
    $va_rec = $va_on && \App\Utils\ClinicProcedures::canRecord($va_u);
    $va_open = $visit->status === 'open' && in_array($visit->queue_status, ['waiting', 'with_doctor', 'no_show'], true);
    $va_has = $va_on && (\App\Utils\ClinicProcedures::offered((int) $visit->business_id)->isNotEmpty() || \App\Utils\ClinicProcedures::canManage($va_u));
    $va_only = $va_on && $visit->procedureOnly();
    $va_can = $va_on && $va_has && $va_open && ! $va_only && ! \App\Utils\VisitFee::procedureOnlyBlocker($visit);
    $va_free = $va_on && $va_open && $visit->queue_status === 'with_doctor' && ! \App\Utils\VisitFee::recorded($visit);
@endphp
@if ($va_only && $visit->status !== 'cancelled' && $va_rec && ($va_open || $va_has))
    <a href="{{ url('visits/'.$visit->id.'/procedure') }}" class="tw-dw-btn tw-dw-btn-sm {{ $va_open ? 'tw-dw-btn-primary tw-text-white' : 'tw-dw-btn-outline' }}" id="va_record"><i class="fas fa-user-md"></i> {{ $va_open ? __('procedures.record_it') : __('procedures.add_visit') }}</a>
@elseif ($va_only && $va_open && $va_u->can('visit.create'))
    <a href="{{ url('visits/'.$visit->id.'/procedure-only') }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="va_more"><i class="fas fa-plus"></i> @lang('procedures.add_visit')</a>
@elseif ($va_can && ($va_rec || $va_u->can('visit.create')))
    {{-- the doctor records it at once; the front desk (or a clinic that takes the money first) changes the check-in --}}
    <a href="{{ url('visits/'.$visit->id.($va_rec && empty($pay_blocks) ? '/procedure' : '/procedure-only')) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" id="va_only" title="{{ __('procedures.only_btn_help') }}"><i class="fas fa-user-md"></i> @lang('procedures.only')</a>
@endif
@if ($va_free && ($va_u->can('visit.receive_patients') || $va_u->can('visit.create')))
    <form method="POST" action="{{ url('clinic/queue/'.$visit->id.'/uncall') }}" style="display:inline" id="va_uncall">
        @csrf
        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" title="{{ __('visitfee.uncall_help') }}"><i class="fas fa-undo"></i> @lang('visitfee.uncall')</button>
    </form>
@endif
@if ($va_free && $va_u->can('visit.create'))
    <form method="POST" action="{{ action([\App\Http\Controllers\VisitController::class, 'cancel'], [$visit->id]) }}" style="display:inline" class="js-confirm" id="va_cancel" data-confirm="{{ __('visitfee.cancel_ask_in') }}">
        @csrf
        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline tw-dw-btn-error"><i class="fas fa-ban"></i> @lang('clinic.cancel_checkin')</button>
    </form>
@endif
