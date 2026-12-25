{{--
    PosInnova: in the consultation form, the fee billed at check-in: as billed, free, or another price for this patient
    (App\Utils\VisitFee, read by ConsultationController::readFee). Free already: says why. $visit
--}}
@if (\App\Utils\VisitFee::ready())
    @if ($visit->fee_waived_at)
        <p id="cf_fee_waived" style="margin:0"><i class="fas fa-check-circle text-success" aria-hidden="true"></i> {{ __('visitfee.f_waived', ['reason' => $visit->fee_waived_reason]) }}</p>
    @elseif ($cf_b = \App\Utils\VisitFee::bills($visit)->firstWhere('kind', 'checkin'))
        @php $cf_why = \App\Utils\VisitFee::blocker($cf_b->tx); @endphp
        <div id="cf_fee" style="margin-top:4px">
            {{-- the doctor saw this bill: taken off meanwhile at the front desk, he is told (ConsultationController::visitChanged) --}}
            <input type="hidden" name="fee_tx_shown" value="{{ $cf_b->tx->id }}">
            @if ($cf_why)
                <p class="help-block" id="cf_fee_why">{{ $cf_why }}</p>
            @elseif (! \App\Utils\VisitFee::mayChange())
                <p class="help-block" id="cf_fee_right">@lang('visitfee.no_right')</p>
            @else
                @include('clinic.procedures.partials.fee_fields', ['vf_id' => 0, 'vf_mine' => true,
                    'vf_keep' => __('visitfee.f_keep', ['amount' => app(\App\Utils\Util::class)->num_f($cf_b->amount, true)])])
            @endif
        </div>
    @endif
@endif
