{{-- sheet: 24 hours | blank: to write by hand --}}
@php
    $I = \App\Utils\IntensiveCare::class; $R = \App\Utils\Registers::class; $F = \App\Utils\FluidBalance::class; $blank = $what === 'blank'; $al = \App\Utils\ClinicAllergies::summary($p->patientDetails);
    $rows = $sheet['rows'];
    if ($blank) { $rows = []; foreach (['signs' => ['bp', 'map', 'pulse', 'respiratory_rate', 'spo2', 'temperature', 'blood_sugar', 'pain_score', 'rass', 'coma'], 'air' => array_merge(['mode'], array_keys($I::SETS), array_keys($I::SEEN)), 'pumps' => [], 'fluids' => ['in', 'urine', 'out'], 'care' => ['care']] as $g => $l) { $rows[] = [__('icu.g_' . $g), null]; foreach ($l as $k) { $rows[] = [__('icu.r_' . $k), []]; } if ($g === 'pumps') { foreach ($s->pumps->filter(fn ($x) => $I::runs($x))->pluck('drug')->unique()->pad(3, '') as $d) { $rows[] = [$d !== '' ? $d : "\u{a0}", []]; } } } }
@endphp
@include('medicine_chart.print_head', ['title' => __('icu.pp_title'), 'sub' => $blank ? __('icu.pp_date') : $sheet['from']->format('d/m/Y H:i') . ' → ' . $sheet['to']->format('d/m/Y H:i'), 'back' => url('icu/' . $s->id), 'land' => true])
<div class="bar no-print"><a href="{{ url('icu/' . $s->id . '/paper/' . $what . '?day=' . $sheet['from']->toDateString() . '&lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.ip td, .ip th { padding: 2px 3px; font-size: 10px; text-align: center; } .ip th:first-child { text-align: left; white-space: nowrap; width: 120px; } .ip tr.h th { background: #e5e7eb; text-align: left; } .ip { table-layout: fixed; } .ip td { overflow-wrap: anywhere; } {{ $blank ? '.ip td { height: 15px; }' : '' }}</style>
<p style="margin:4px 0"><b style="font-size:14px">{{ $p->name }}</b> {{ collect([$R::line($p, false), optional($a->ward)->name, optional($a->bed)->bed_number, $s->kg ? ($s->kg + 0) . ' kg' : null, $s->reason])->filter()->implode(' · ') }}</p>
@if ($al['text'] !== '' && $al['status'] !== 'none')<div class="alg">@lang('lang_v1.known_allergies'): {{ $al['text'] }}</div>@endif
<p style="margin:4px 0"><b>@lang('icu.asked'):</b> {{ $order ? __('icu.m_' . $order->mode) . ' ' . $I::sets($order) : '…' }} @if ($s->map_min) · {{ __('icu.r_map') }} ≥ {{ $s->map_min }} @endif @if ($s->spo2_min) · SpO2 ≥ {{ $s->spo2_min }} % @endif {{ $s->goals ? ' · ' . $s->goals : '' }}</p>
<table class="ip"><thead><tr><th></th>@foreach ($sheet['cols'] as $c)<th>{{ $c->format('H') }}h</th>@endforeach</tr></thead><tbody>
@foreach ($rows as [$t, $cells])@if ($cells === null)<tr class="h"><th colspan="25">{{ $t }}</th></tr>@else<tr><th>{{ $t }}</th>@foreach ($sheet['cols'] as $i => $c)<td>{{ $cells[$i] ?? '' }}</td>@endforeach</tr>@endif @endforeach
</tbody></table>
<p style="margin:6px 0">@if (! $blank && $sheet['t']['has'])<b>{{ __('icu.balance', ['in' => $F::ml($sheet['t']['total_in']), 'out' => $F::ml($sheet['t']['total_out']), 'n' => ($sheet['t']['balance'] > 0 ? '+' : '') . $F::ml($sheet['t']['balance'])]) }}</b> · @endif<span class="mute">{{ collect($I::CARE)->map(fn ($k) => __('icu.cs_' . $k) . ' = ' . __('icu.c_' . $k))->implode(' · ') }}</span></p>
@if (! $blank)@foreach ($sheet['hours']->filter(fn ($h) => $h->note) as $h)<div>{{ $h->at->format('H:i') }} {{ $h->note }}</div>@endforeach @endif
<p class="mute" style="margin-top:10px">@lang('icu.pp_sign')</p>
</body></html>
