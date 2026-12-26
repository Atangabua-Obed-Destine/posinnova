{{-- PosInnova: on the patient's account: the operations to come, for the cashier ($contact_id) --}}
@php $C = \App\Utils\TheatreCosts::class; $oc_list = $C::ofPatient(session('user.business_id'), $contact_id); @endphp
@if ($oc_list->isNotEmpty())
    <div class="acc-balance" id="acc_operations">
        <div class="lbl">@lang('opcost.pat_ops')</div>
        @foreach ($oc_list as $o)
            @php $od = $C::deposit($o); @endphp
            <div style="border-top:1px solid #eef2f6;padding:9px 0;margin-top:8px">
                <b>{{ $o->procedure_name }}</b> · {{ $o->scheduled_at->format('d/m/Y') }}@if ($o->status === 'cancelled') · <span class="text-muted">@lang('lang_v1.theatre_status_cancelled')</span>@endif
                @if ($C::open($o))
                    <div class="{{ in_array($od['state'], ['part', 'nothing'], true) ? 'text-danger' : 'text-muted' }}">{{ $od['asked'] > 0 ? __('opcost.b_deposit', ['got' => $C::money($od['given']), 'asked' => $C::money($od['asked'])]) : __('opcost.deposit_none') }}</div>
                @elseif ($od['held'] > 0)
                    <div class="text-danger">{{ __('opcost.held_over', ['amount' => $C::money($od['held'])]) }}</div>
                @endif
                <a href="{{ url('theatre/' . $o->id . '/costs') }}" class="btn btn-default btn-sm" style="margin-top:6px;min-height:36px">@lang('opcost.to_costs')</a>
            </div>
        @endforeach
    </div>
@endif
