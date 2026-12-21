{{-- PosInnova: one receipt for every bill of a visit (App\Utils\PatientReceipt). Needs $rcpt_visit_id; $rcpt_size optional (sm|xs). --}}
@if (\App\Utils\PatientReceipt::canPrint())
    @php
        $rcpt_url = action([\App\Http\Controllers\ClinicReceiptController::class, 'visit'], [$rcpt_visit_id]);
        $rcpt_size = $rcpt_size ?? 'sm';
    @endphp
    <span class="pr-btns" style="display:inline-flex;gap:0;flex-wrap:nowrap;">
        <a href="{{ $rcpt_url }}?print=1" target="_blank" rel="noopener" class="tw-dw-btn tw-dw-btn-{{ $rcpt_size }} tw-dw-btn-primary tw-text-white pr-visit-receipt"
            title="{{ __('preceipt.btn_visit_help') }}" style="border-top-right-radius:0;border-bottom-right-radius:0;">
            <i class="fas fa-receipt"></i> @lang('preceipt.btn_visit')
        </a>
        <a href="{{ $rcpt_url }}?each=1&amp;print=1" target="_blank" rel="noopener" class="tw-dw-btn tw-dw-btn-{{ $rcpt_size }} tw-dw-btn-outline pr-visit-each"
            title="{{ __('preceipt.btn_each') }}" aria-label="{{ __('preceipt.btn_each') }}" style="border-top-left-radius:0;border-bottom-left-radius:0;">
            <i class="fas fa-copy"></i>
        </a>
    </span>
@endif
