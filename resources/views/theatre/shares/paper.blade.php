@include('medicine_chart.print_head', ['title' => __('opshare.p_title') . ': ' . $who, 'sub' => \App\Utils\StaffShares::monthName($m), 'back' => $back, 'land' => false])
@php $S = \App\Utils\StaffShares::class; @endphp
<div class="bar no-print"><a href="{{ url('theatre/shares/' . $key . '/paper') }}?lang=@lang('theatre.p_other_lang')&amp;month={{ $m->format('Y-m') }}">@lang('theatre.p_lang')</a></div>
<style>.pc td, .pc th { padding: 6px 8px; font-size: 12.5px; } .pc .r { text-align: right; white-space: nowrap; } .pc .t td { font-weight: bold; }</style>
<div class="pc">
    <table><thead><tr><th>@lang('opshare.p_date')</th><th>@lang('opshare.p_patient')</th><th>@lang('opshare.p_operation')</th><th>@lang('opshare.p_role')</th><th class="r">@lang('opshare.p_share')</th><th>@lang('opshare.p_state')</th></tr></thead><tbody>
        @foreach ($list as $s)<tr><td>{{ $s->done_at->format('d/m/Y') }}</td><td>{{ optional(optional($s->booking)->patient)->name }}</td><td>{{ optional($s->booking)->procedure_name }}<br><span class="mute">{{ $S::how($s) }}</span></td><td>{{ __('opshare.role_' . $s->role) }}</td><td class="r">{{ $S::money($s->amount) }}</td>
            <td>{{ collect($S::paidWords($s))->pluck(0)->implode(' · ') ?: __('opshare.state_' . $s->state) }}@if ($s->paid > 0 && $s->left > 0.004) · @lang('opshare.state_due') {{ $S::money($s->left) }}@endif</td></tr>@endforeach
        <tr class="t"><td colspan="4">@lang('opshare.total')</td><td class="r">{{ $S::money($list->sum('amount')) }}</td><td></td></tr>
        <tr class="t"><td colspan="4">@lang('opshare.paid')</td><td class="r">{{ $S::money($list->sum('paid')) }}</td><td></td></tr>
        <tr class="t"><td colspan="4">@lang('opshare.left')</td><td class="r">{{ $S::money($list->sum('left')) }}</td><td></td></tr>
    </tbody></table>
    <table style="margin-top:22px"><tbody><tr><th style="width:50%">@lang('opshare.p_for')</th><th>@lang('opshare.p_received') {{ $who }}</th></tr><tr><td style="height:75px"></td><td></td></tr></tbody></table>
</div>
</body></html>
