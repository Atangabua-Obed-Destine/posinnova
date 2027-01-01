{{-- for the patient. plan: what will be done, its price, to agree | advice: after a tooth is taken out --}}
@php $D = \App\Utils\DentalCare::class; $B = \App\Utils\ActBill::class; $phone = optional(\App\BusinessLocation::where('business_id', $business->id)->first())->mobile ?: str_repeat('.', 30); @endphp
@include('medicine_chart.print_head', ['title' => __('dental.pp_' . $what), 'sub' => today()->format('d/m/Y'), 'back' => url('dental/' . $p->id), 'land' => false])
<div class="bar no-print"><a href="{{ url('dental/' . $p->id . '/paper/' . $what . '?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
@include('acts.style')
<style>.pb { font-size: 15px; line-height: 1.5; } .pb table td, .pb table th { font-size: 14px; padding: 7px 9px; } .pb h2 { font-size: 17px; margin: 18px 0 6px; } .pb li { margin: 7px 0; } .pb ul { padding-left: 22px; margin: 6px 0; } .pb .back { border: 2px solid #b42318; border-radius: 8px; padding: 4px 16px 8px; margin-top: 14px; break-inside: avoid; } .pb .back h2 { color: #b42318; margin-top: 10px; } .pb .num { text-align: right; white-space: nowrap; } .tt-wrap { grid-template-columns: 1fr 1fr !important; } .tt-q { grid-auto-flow: column !important; grid-template-columns: none !important; } .tt-q h4 { display: none !important; } .pb svg, .pb svg * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } .sg { display: flex; justify-content: space-between; margin-top: 46px; } .sg div { width: 42%; border-top: 1px solid #111827; padding-top: 4px; }</style>
<div class="pb">
    <p style="margin:10px 0"><b>{{ $p->name }}</b> · {{ optional($p->patientDetails)->file_number }}{{ $p->mobile ? ' · ' . $p->mobile : '' }}</p>
    @if ($what === 'plan')
        @include('dental.chart', ['sets' => $D::sets($p->id, $marks), 'tap' => false])
        <table style="margin-top:16px"><thead><tr><th>#</th><th>@lang('dental.treatment')</th><th>@lang('dental.f_teeth')</th><th class="num">@lang('dental.f_price')</th></tr></thead><tbody>
        @forelse ($items as $i)<tr><td>{{ $loop->iteration }}</td><td>{{ \App\Utils\ClinicProcedures::displayName($i->act) }}{{ $i->note ? ' · ' . $i->note : '' }}@if ($i->step === 1) <b>({{ __('dental.step_1') }})</b>@endif @if (in_array($D::pay($i), ['paid', 'partial'], true)) ({{ __('dental.p_' . $D::pay($i)) }})@endif</td><td>{{ $i->teeth ?: '–' }}</td><td class="num">{{ $B::money($i->price) }}</td></tr>@empty<tr><td colspan="4">@lang('dental.no_plan')</td></tr>@endforelse
        <tr><td colspan="3"><b>@lang('dental.total')</b></td><td class="num"><b>{{ $B::money($items->sum('price')) }}</b></td></tr></tbody></table>
        <p class="mute">@lang('dental.pp_plan_h')</p>
        <div class="sg"><div>@lang('dental.sg_patient')</div><div>@lang('dental.sg_dentist')</div></div>
    @else
        @if ($out)<p>{{ __('dental.pp_out', ['n' => $out]) }}</p>@endif
        <h2>@lang('dental.ad_do')</h2><ul>@foreach (['bite', 'cold', 'soft', 'rinse', 'brush', 'medicine'] as $k)<li>{{ __('dental.ad_' . $k) }}</li>@endforeach</ul>
        <h2>@lang('dental.ad_not')</h2><ul>@foreach (['spit', 'smoke', 'hot', 'aspirin'] as $k)<li>{{ __('dental.ad_' . $k) }}</li>@endforeach</ul>
        <div class="back"><h2>@lang('dental.ad_back')</h2><ul>@foreach (['bleed', 'swell', 'fever', 'pain'] as $k)<li>{{ __('dental.ab_' . $k) }}</li>@endforeach</ul><p style="margin:6px 0"><b>{{ __('dental.phone', ['phone' => $phone]) }}</b></p></div>
        @if ($file->next_on)<p><b>{{ __('dental.next_is', ['date' => $file->next_on->format('d/m/Y')]) }}</b></p>@endif
    @endif
</div>
</body></html>
