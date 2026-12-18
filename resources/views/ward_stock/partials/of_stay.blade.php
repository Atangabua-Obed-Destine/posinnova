{{-- The ward cupboard on a stay ($a): what was used for the patient, what the family owes, and the way to the cupboard. --}}
@php $WS = \App\Utils\WardStock::class; @endphp
@if ($WS::on(session('user.business_id')) && $WS::maySee())
    @php
        $wsm = \App\WardStockMove::valid()->where('admission_id', $a->id)->whereIn('kind', ['use', 'lend'])->with('variation.product')->orderBy('done_at')->get();
        $wsl = $wsm->where('kind', 'lend')->where('owed', '>', 0);
    @endphp
    @if ($wsm->isNotEmpty() || ($a->status === 'active' && $WS::mayUse()))
        <div class="adm-wardstock" id="adm_wardstock" style="margin-top:10px;padding:10px 14px;border-radius:10px;border:1px solid {{ $wsl->isNotEmpty() ? '#d6bbfb' : '#e5e7eb' }};background:{{ $wsl->isNotEmpty() ? '#faf5ff' : '#fff' }};display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center">
            <i class="fas fa-box-open" style="color:#0e7490" aria-hidden="true"></i> <b>@lang('wardstock.stay_box')</b>
            @if ($wsm->isEmpty())
                <span class="text-muted">@lang('wardstock.stay_none')</span>
            @else
                <span>{{ $wsm->groupBy('variation_id')->map(fn ($g) => $WS::qty($g->sum('units')) . ' × ' . $WS::name($g->first()->variation))->implode(', ') }}</span>
                @if ($wsl->isNotEmpty())<span style="color:#6941c6;font-weight:700">@lang('wardstock.stay_owed'): {{ $wsl->map(fn ($l) => $WS::qty($l->owed) . ' × ' . $WS::name($l->variation))->implode(', ') }}</span>@endif
            @endif
            @if ($a->status === 'active' && $WS::mayUse() && $a->ward_id)
                <a href="{{ url('ward-stock?ward=' . $a->ward_id . '&use=' . $a->contact_id) }}" class="btn btn-sm btn-default" style="margin-left:auto" id="adm_ws_use"><i class="fas fa-box-open" aria-hidden="true"></i> @lang('wardstock.b_use')</a>
            @endif
        </div>
    @endif
@endif
