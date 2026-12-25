{{-- PosInnova: in the check-in panel of a visit without a consultation fee: here for a procedure only, or made free. $visit --}}
<div style="min-width:200px" id="visit_purpose">
    @if ($visit->procedureOnly())
        <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold">@lang('procedures.ci_step')</div>
        <div class="tw-font-semibold tw-text-gray-900"><i class="fas fa-user-md" aria-hidden="true"></i> @lang('procedures.only')</div>
        @if ($vp_line = \App\Utils\ClinicProcedures::visitLine((int) $visit->id))<div class="tw-text-sm tw-text-gray-700">{{ $vp_line }}</div>@endif
    @else
        <div class="tw-text-xs tw-uppercase tw-text-gray-500 tw-font-semibold">@lang('visitfee.card_title')</div>
        <div class="tw-font-semibold tw-text-green-700">@lang('visitfee.free')</div>
        <div class="tw-text-sm tw-text-gray-700">{{ $visit->fee_waived_reason }}</div>
    @endif
</div>
