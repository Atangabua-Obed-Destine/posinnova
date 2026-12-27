{{-- the oxygen of one patient, for the paper file. $c, $spo2 (oldest first), $business --}}
@php $O = \App\Utils\OxygenCare::class; $pd = optional($c->patient)->patientDetails; $names = \App\User::whereIn('id', collect($spo2)->pluck('by')->filter()->unique())->get()->keyBy('id'); @endphp
@include('medicine_chart.print_head', ['title' => __('oxygen.sheet'), 'sub' => $O::place($c), 'back' => $O::url($c), 'land' => false])
<table style="margin:10px 0"><tbody>
    <tr><th style="width:26%">@lang('lang_v1.patient')</th><td><b>{{ optional($c->patient)->name }}</b> {{ optional($pd)->file_number }}</td></tr>
    <tr><th>@lang('oxygen.blood')</th><td>{{ __('oxygen.target', ['min' => $c->target_min, 'max' => $c->target_max]) }} ({{ __('oxygen.g_' . $c->goal) }}) · {{ __('oxygen.every', ['h' => $c->every_h]) }}</td></tr>
    <tr><th>@lang('oxygen.doctor')</th><td>{{ $c->ordered_by ? trim(optional($c->doctor)->user_full_name) . ' · ' . $c->ordered_at->format('d/m/Y H:i') : __('oxygen.no_order') }}{{ $c->order_note ? ' · ' . $c->order_note : '' }}</td></tr>
    <tr><th>@lang('oxygen.from_until')</th><td>{{ $c->started_at->format('d/m/Y H:i') }} ({{ trim(optional($c->starter)->user_full_name) }}) → {{ $c->ended_at ? $c->ended_at->format('d/m/Y H:i') . ' (' . trim(optional($c->ender)->user_full_name) . '), ' . __('oxygen.end_' . $c->end_why) . ($c->end_note ? ': ' . $c->end_note : '') : __('oxygen.now') }}</td></tr>
</tbody></table>
<table style="margin:12px 0"><thead><tr><th>@lang('oxygen.from_until')</th><th>@lang('oxygen.flow')</th><th>@lang('oxygen.device')</th><th>@lang('oxygen.from')</th><th>@lang('oxygen.set_by')</th></tr></thead><tbody>
    @foreach ($c->flows as $x)<tr><td>{{ $x->from_at->format('d/m H:i') }} → {{ $x->to_at ? $x->to_at->format('d/m H:i') : '' }}</td><td><b>{{ $O::n($x->lpm) }} L/min</b></td><td>{{ __('oxygen.d_' . $x->device) }}</td><td>{{ $O::label($x->source) }}</td><td>{{ trim(optional($x->setter)->user_full_name) }}</td></tr>@endforeach
</tbody></table>
<table><thead><tr><th style="width:24%">@lang('oxygen.time')</th><th>@lang('oxygen.blood')</th><th>@lang('oxygen.flow')</th><th>@lang('oxygen.set_by')</th></tr></thead><tbody>
    @foreach ($spo2 as $x)
        @php $at = $c->flows->last(fn ($f) => $f->from_at->lte($x['at']) && (! $f->to_at || $f->to_at->gte($x['at']))); @endphp
        <tr><td>{{ $x['at']->format('d/m H:i') }}</td><td><b>{{ $x['v'] }} %</b>{{ $x['v'] < $c->target_min ? ' ↓' : '' }}</td><td>{{ $at ? $O::n($at->lpm) . ' L/min' : __('oxygen.no_oxygen') }}</td><td>{{ isset($names[$x['by']]) ? trim($names[$x['by']]->user_full_name) : '' }}</td></tr>
    @endforeach
    @if (! $c->ended_at)@for ($i = 0; $i < 8; $i++)<tr><td class="box"></td><td></td><td></td><td></td></tr>@endfor @endif
</tbody></table>
</body></html>
