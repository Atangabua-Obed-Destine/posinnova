{{-- At the discharge: items lent from the ward cupboard and not brought back ($a). --}}
@php $WS = \App\Utils\WardStock::class; @endphp
@if ($WS::on(session('user.business_id')))
    @php $wsl = $WS::loans(session('user.business_id'), null, null, $a->id); @endphp
    @if ($wsl->isNotEmpty())
        <div class="alert" id="dis_ws_loans" style="background:#faf5ff;border:1px solid #d6bbfb;color:#53389e;border-radius:10px">
            <i class="fas fa-box-open" aria-hidden="true"></i> {{ __('wardstock.discharge_loans', ['items' => $wsl->map(fn ($l) => $WS::qty($l->owed) . ' × ' . $WS::name($l->variation))->implode(', ')]) }}
            @if ($WS::mayUse() || auth()->user()->can('admission.discharge'))
                <form method="POST" action="{{ url('ward-stock/stay/' . $a->id . '/bill-loans') }}" style="margin-top:8px" onsubmit="return window.confirm({{ json_encode(__('wardstock.js.confirm_bill_all')) }})">@csrf
                    <button type="submit" class="btn btn-sm" style="background:#6941c6;color:#fff;border:none;min-height:40px"><i class="fas fa-file-invoice" aria-hidden="true"></i> @lang('wardstock.bill_all')</button>
                </form>
            @endif
        </div>
    @endif
@endif
