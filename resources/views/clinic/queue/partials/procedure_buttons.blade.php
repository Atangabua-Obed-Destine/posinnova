{{--
    PosInnova: in the doctors' queue, for one waiting or called-in patient ($v): "Procedure only" (no consultation: the short
    page; before payment, where the clinic takes the money first, the change of the check-in), and "Back to the waiting room"
    for one called in by mistake or unpaid, while nothing is recorded.
--}}
@php
    static $qb_has = null;
    $qb_has ??= \App\Utils\ClinicProcedures::forVisits((int) $v->business_id);
@endphp
@if ($qb_has && ! $v->procedureOnly() && \App\Utils\ClinicProcedures::canRecord() && ! \App\Utils\VisitFee::procedureOnlyBlocker($v))
    <a href="{{ url('visits/'.$v->id.($v->pay_blocks ? '/procedure-only' : '/procedure')) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline dq-proc" title="{{ __('procedures.only_btn_help') }}"><i class="fas fa-user-md"></i> @lang('procedures.only')</a>
@endif
@if ($v->queue_status == 'with_doctor' && \App\Utils\VisitFee::ready() && ! \App\Utils\VisitFee::recorded($v))
    <form method="POST" action="{{ url('clinic/queue/'.$v->id.'/uncall') }}" class="dq-uncall">
        @csrf
        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline" title="{{ __('visitfee.uncall_help') }}"><i class="fas fa-undo"></i> @lang('visitfee.uncall')</button>
    </form>
@endif
