@include('medicine_chart.print_head', ['title' => __($m->kind === 'refund' ? 'opcost.p_receipt_back' : 'opcost.p_receipt'), 'sub' => $m->created_at->format('d/m/Y H:i'), 'back' => url('theatre/' . $b->id . '/costs'), 'land' => false])
@php
    $C = \App\Utils\TheatreCosts::class;
    $pd = optional($b->patient)->patientDetails;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
@endphp
<div class="bar no-print"><a href="{{ url('theatre/' . $b->id . '/costs/paper/receipt?lang=' . __('theatre.p_other_lang') . '&m=' . $m->id) }}">@lang('theatre.p_lang')</a></div>
<style>.pc { font-size: 14px; } .pc td, .pc th { padding: 7px 9px; font-size: 13.5px; } .pc .r { text-align: right; white-space: nowrap; } .pc .t td { font-weight: bold; } .pc p { margin: 10px 0; }</style>
<div class="pc">
    <table style="margin:8px 0 14px"><tbody>
        <tr><th style="width:26%">@lang('lang_v1.patient')</th><td><b>{{ optional($b->patient)->name }}</b> {{ optional($pd)->file_number }}</td></tr>
        <tr><th>@lang('theatre.operation')</th><td><b>{{ $b->procedure_name }}</b>{{ $b->side && $b->side !== 'none' ? ' · ' . __('theatre.side_' . $b->side) : '' }}</td></tr>
        <tr><th>@lang('opcost.p_planned')</th><td>{{ $b->scheduled_at->format('d/m/Y') }}</td></tr>
        <tr><th>@lang('opcost.p_ref')</th><td>{{ $m->ref }}</td></tr>
        <tr><th>@lang('opcost.method')</th><td>{{ $methods[$m->method] ?? $m->method }}</td></tr>
        @if ($m->note)<tr><th>@lang('opcost.note_short')</th><td>{{ $m->note }}</td></tr>@endif
        <tr class="t"><td>{{ __($m->kind === 'refund' ? 'opcost.m_refund' : 'opcost.m_deposit') }}</td><td style="font-size:19px">{{ $C::money($m->amount) }}</td></tr>
        @if ($m->kind === 'deposit' && $d['asked'] > 0)<tr><th>@lang('opcost.p_so_far')</th><td>{{ $C::money($d['given']) }} / {{ $C::money($d['asked']) }}</td></tr>@endif
    </tbody></table>
    <p>@lang('opcost.p_keep')</p>
    <table style="margin-top:18px"><tbody><tr><th style="width:50%">@lang('opcost.p_by')</th><th>@lang('opcost.p_family')</th></tr><tr><td style="height:70px">{{ $name($m->by) }}</td><td></td></tr></tbody></table>
</div>
</body></html>
