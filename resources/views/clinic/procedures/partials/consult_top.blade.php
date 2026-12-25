{{--
    PosInnova: at the top of the consultation form: only a procedure today? The short page, without a consultation fee.
    A patient who came for a procedure only: says that no fee was billed. $visit, $c_edit (a consultation being continued)
    A check-in cancelled while the doctor was writing: says so; saving opens the visit again.
--}}
@if ($visit->status === 'cancelled' && empty($c_edit))
    <div class="alert alert-warning" id="ct_cancelled"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('visitfee.top_cancelled', ['name' => optional(\App\User::find($visit->closed_by))->user_full_name ?: '—', 'time' => optional($visit->closed_at)->format('d/m/Y H:i')]) }}</div>
    <input type="hidden" name="visit_reopen" value="1" form="consultation_form">
@endif
@if (\App\Utils\ClinicProcedures::available() && \App\Utils\VisitFee::ready() && \App\Utils\ClinicProcedures::canRecord())
    @if ($visit->procedureOnly())
        @php $ct_cov = $visit->billedAtCheckin() ? null : \App\Utils\VisitFee::covered($visit); @endphp
        <div class="ct-only is-info" id="ct_info"><i class="fas fa-info-circle" aria-hidden="true"></i>
            @if ($visit->fee_transaction_id) @lang('visitfee.only_info_billed')
            @elseif ($visit->billedAtCheckin()) @lang('visitfee.only_info_free')
            @elseif ($ct_cov) {{ __('visitfee.only_info_covered', ['why' => $ct_cov]) }}
            @else @lang('visitfee.only_info') @endif</div>
    @elseif (empty($c_edit) && $visit->queue_status && ! \App\Utils\VisitFee::procedureOnlyBlocker($visit)
        && (\App\Utils\ClinicProcedures::offered((int) $visit->business_id)->isNotEmpty() || \App\Utils\ClinicProcedures::canManage()))
        <div class="ct-only" id="ct_only"><i class="fas fa-user-md" aria-hidden="true"></i> <strong>@lang('visitfee.only_ask')</strong>
            <a href="{{ url('visits/'.$visit->id.'/procedure') }}" class="btn btn-default btn-sm" id="ct_link">@lang('visitfee.only_link')</a></div>
    @endif
    <style>
        .ct-only { display:flex; flex-wrap:wrap; align-items:center; gap:6px 10px; margin-bottom:14px; padding:10px 14px; border-radius:12px; background:#f0f9ff; border:1px solid #b9e6fe; color:#0b4a6f; }
        .ct-only.is-info { display:block; line-height:1.45; }
    </style>
@endif
