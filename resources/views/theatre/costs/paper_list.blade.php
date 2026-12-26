@include('medicine_chart.print_head', ['title' => __('opcost.p_list'), 'sub' => optional($b->patient)->name . ' · ' . $b->ref_no, 'back' => url('theatre/' . $b->id . '/costs'), 'land' => false])
@php
    $C = \App\Utils\TheatreCosts::class;
    $pd = optional($b->patient)->patientDetails;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
@endphp
<div class="bar no-print"><a href="{{ url('theatre/' . $b->id . '/costs/paper/list?lang=' . __('theatre.p_other_lang') . '') }}">@lang('theatre.p_lang')</a></div>
<style>.pc { font-size: 14px; } .pc td, .pc th { padding: 7px 9px; font-size: 13.5px; } .pc .r { text-align: right; white-space: nowrap; } .pc .t td { font-weight: bold; } .pc p { margin: 10px 0; }</style>
<div class="pc">
    <table style="margin:8px 0 14px"><tbody>
        <tr><th style="width:26%">@lang('lang_v1.patient')</th><td><b>{{ optional($b->patient)->name }}</b> {{ optional($pd)->file_number }}</td></tr>
        <tr><th>@lang('theatre.operation')</th><td><b>{{ $b->procedure_name }}</b>{{ $b->side && $b->side !== 'none' ? ' · ' . __('theatre.side_' . $b->side) : '' }}</td></tr>
        <tr><th>@lang('opcost.p_planned')</th><td>{{ $b->scheduled_at->format('d/m/Y') }}</td></tr>
    </tbody></table>
    @if ($kit['mode'] === 'family')<p>{{ __('opcost.p_list_h', ['date' => $b->scheduled_at->format('d/m/Y')]) }}</p>@endif
    <table><thead><tr><th style="width:26px"></th><th style="width:70px">@lang('opcost.how_many')</th><th>@lang('opcost.item')</th><th class="r" style="width:20%">@lang('opcost.price_one')</th><th class="r" style="width:20%">@lang('opcost.line_total')</th></tr></thead><tbody>
        @foreach ($kit['rows'] as $r)<tr><td class="c">@if ($r['state'] !== 'missing')&#10003;@endif</td><td>{{ \App\Utils\WardStock::qty($r['line']->qty) }} {{ $r['unit'] }}</td><td>{{ $r['line']->name }}@if ($r['state'] !== 'missing') <span class="mute">({{ __($r['state'] === 'here' ? 'opcost.p_got' : 'opcost.bought') }})</span>@elseif (! $r['sold']) <span class="mute">({{ __('opcost.not_sold') }})</span>@elseif ($r['stock'] !== null && $r['stock'] <= 0) <span class="mute">({{ __('opcost.no_stock') }})</span>@endif</td><td class="r">{{ $r['price'] !== null ? $C::money($r['price']) : '' }}</td><td class="r">{{ $r['total'] !== null ? $C::money($r['total']) : '' }}</td></tr>@endforeach
        <tr class="t"><td colspan="4">{{ __($kit['unknown'] ? 'opcost.p_total_known' : 'opcost.line_total') }}</td><td class="r">{{ $C::money($kit['total']) }}</td></tr>
    </tbody></table>
</div>
</body></html>
