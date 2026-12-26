@include('medicine_chart.print_head', ['title' => __('opcost.p_estimate'), 'sub' => $e->ref_no . ' · ' . $e->created_at->format('d/m/Y'), 'back' => url('theatre/' . $b->id . '/costs'), 'land' => false])
@php
    $C = \App\Utils\TheatreCosts::class;
    $pd = optional($b->patient)->patientDetails;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
@endphp
<div class="bar no-print"><a href="{{ url('theatre/' . $b->id . '/costs/paper/estimate?lang=' . __('theatre.p_other_lang') . '') }}">@lang('theatre.p_lang')</a></div>
<style>.pc { font-size: 14px; } .pc td, .pc th { padding: 7px 9px; font-size: 13.5px; } .pc .r { text-align: right; white-space: nowrap; } .pc .t td { font-weight: bold; } .pc p { margin: 10px 0; }</style>
<div class="pc">
    <table style="margin:8px 0 14px"><tbody>
        <tr><th style="width:26%">@lang('lang_v1.patient')</th><td><b>{{ optional($b->patient)->name }}</b> {{ optional($pd)->file_number }}</td></tr>
        <tr><th>@lang('theatre.operation')</th><td><b>{{ $b->procedure_name }}</b>{{ $b->side && $b->side !== 'none' ? ' · ' . __('theatre.side_' . $b->side) : '' }}</td></tr>
        <tr><th>@lang('opcost.p_planned')</th><td>{{ $b->scheduled_at->format('d/m/Y') }}</td></tr>
    </tbody></table>
    <table><thead><tr><th></th><th class="r" style="width:26%">@lang('opcost.amount')</th></tr></thead><tbody>
        @foreach ($e->lines as $l)<tr><td>{{ $C::lineName($l) }}</td><td class="r">{{ $C::money($l['amount']) }}</td></tr>@endforeach
        <tr class="t"><td>@lang('opcost.total')</td><td class="r">{{ $C::money($e->total) }}</td></tr>
        @if ($e->insurer_total > 0)
            <tr><td>@lang('opcost.insurer_part'): {{ $e->insurer }}</td><td class="r">-{{ $C::money($e->insurer_total) }}</td></tr>
            <tr class="t"><td>@lang('opcost.family_pays')</td><td class="r">{{ $C::money($e->total - $e->insurer_total) }}</td></tr>
        @endif
        @if ($e->kit_total > 0)<tr><td>@lang('opcost.kit_to_buy')</td><td class="r">{{ $C::money($e->kit_total) }}</td></tr>@endif
        @if ($e->deposit > 0)<tr class="t"><td>@lang('opcost.deposit_before')</td><td class="r">{{ $C::money($e->deposit) }}</td></tr>@endif
    </tbody></table>
    @if ($kit['mode'] === 'included')<p>@lang('opcost.kit_in_price')</p>@endif
    @if ($e->note)<p style="white-space:pre-line">{{ $e->note }}</p>@endif
    <p>@lang('opcost.may_change')</p>
    <table style="margin-top:18px"><tbody><tr><th style="width:50%">@lang('opcost.p_made_by')</th><th>@lang('opcost.p_family')</th></tr><tr><td style="height:70px">{{ $name($e->by) }}</td><td></td></tr></tbody></table>
</div>
</body></html>
