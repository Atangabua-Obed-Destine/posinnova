@include('medicine_chart.print_head', ['title' => __('blood.label'), 'sub' => $g->number, 'back' => url('blood-bank/bags/' . $g->id)])
@php $i = in_array($g->status, ['held', 'out'], true) ? $g->issue : null; @endphp
<div style="border:2px solid #111;border-radius:8px;padding:14px;width:340px;margin:20px auto;text-align:center">
    <div>{{ $business->name }}</div><div style="font-size:22px;font-weight:bold;letter-spacing:1px">{{ $g->number }}</div>
    <div style="font-size:54px;font-weight:bold;line-height:1.15">{{ $g->blood_group ?: '....' }}</div>
    <div>{{ __('blood.p_' . $g->product) }}{{ $g->volume ? ', ' . $g->volume . ' ml' : '' }}</div>
    <div>@if ($g->collected_on){{ __('blood.taken_on', ['date' => $g->collected_on->format('d/m/Y')]) }} · @endif<b>{{ __('blood.until', ['date' => $g->expires_on->format('d/m/Y')]) }}</b></div>
    <div style="margin-top:6px;font-weight:bold">{{ $g->status === 'to_test' ? __('blood.label_wait') : ($g->status === 'thrown' ? __('blood.label_no') : __('blood.label_ok')) }}</div>
    @if ($i)<div style="border-top:1px solid #111;margin-top:8px;padding-top:8px">@lang('blood.kept_for')<br><b style="font-size:16px">{{ optional($i->patient)->name }}</b><br>{{ optional(optional($i->patient)->patientDetails)->file_number }}</div>@endif
    <div class="mute" style="margin-top:6px">@lang('blood.label_cold')</div>
</div>
</body></html>
