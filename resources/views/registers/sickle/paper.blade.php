{{-- card: to carry always, for any hospital | advice: for the patient and the family --}}
@php $S = \App\Utils\SickleCare::class; $R = \App\Utils\Registers::class; $phone = optional(\App\BusinessLocation::where('business_id', $business->id)->first())->mobile ?: str_repeat('.', 30); $al = \App\Utils\ClinicAllergies::summary($p->patientDetails); $blood = optional($p->patientDetails)->blood_group; $age = $R::age($p); $pen = $al['text'] !== '' && $al['status'] !== 'none'; @endphp
@include('medicine_chart.print_head', ['title' => __('sickle.pp_' . $what . '_t'), 'sub' => today()->format('d/m/Y'), 'back' => url('registers/sickle/' . $f->id), 'land' => false])
<div class="bar no-print"><a href="{{ url('registers/sickle/' . $f->id . '/paper/' . $what . '?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pb { font-size: 15px; line-height: 1.5; } .pb table td, .pb table th { font-size: 14px; padding: 7px 9px; } .pb h2 { font-size: 17px; margin: 16px 0 6px; } .pb li { padding: 2px 0; } .pb .big { border: 2px solid #b42318; border-radius: 8px; padding: 10px 14px; font-size: 17px; font-weight: 700; margin: 10px 0; }</style>
<div class="pb">
    @if ($what === 'card')<div class="big">{{ __('sickle.pc_head', ['type' => $S::typeWords($f)]) }}</div>@endif
    <table style="margin:10px 0"><tbody>
        <tr><th style="width:34%">@lang('lang_v1.patient')</th><td><b>{{ $p->name }}</b> {{ optional($p->patientDetails)->file_number }}{{ $age !== null ? ' · ' . $R::ageWords($R::born($p)) : '' }}</td></tr>
        @if ($what === 'card')
            @if ($blood)<tr><th>@lang('sickle.blood_group')</th><td>{{ $blood }}</td></tr>@endif
            <tr><th>@lang('sickle.when_well')</th><td>{{ collect([$f->usual_hb ? 'Hb ' . ($f->usual_hb + 0) . ' g/dl' : null, $f->usual_spleen !== null ? __('sickle.f_spleen') . ' ' . $f->usual_spleen . ' cm' : null])->filter()->implode(' · ') ?: __('sickle.not_written') }}</td></tr>
            <tr><th>@lang('lang_v1.known_allergies')</th><td><b>{{ $pen ? $al['text'] : ($al['status'] === 'none' ? __('sickle.no_allergy') : __('sickle.not_asked')) }}</b></td></tr>
            @if ($f->had)<tr><th>@lang('sickle.f_had')</th><td>{{ $S::words($f->had, 'h_') }}</td></tr>@endif
            @if ($f->takes)<tr><th>@lang('sickle.f_takes')</th><td>{{ $S::words($f->takes, 'tk_') }}{{ $f->hu_mg ? ' (' . $f->hu_mg . ' mg)' : '' }}</td></tr>@endif
            @if ($f->helps)<tr><th>@lang('sickle.f_helps')</th><td>{{ $f->helps }}</td></tr>@endif
        @elseif ($f->next_on)<tr><th>@lang('sickle.f_next')</th><td><b>{{ $f->next_on->format('d/m/Y') }}</b></td></tr>@endif
    </tbody></table>
    @if ($what === 'card')
        <h2>@lang('sickle.pc_carers')</h2><ul>@foreach (['pain', 'fever', 'air', 'pale', 'blood'] as $k)<li>{{ __('sickle.pc_' . $k) }}</li>@endforeach</ul>
    @else
        <h2>@lang('sickle.pa_day')</h2><ul>@foreach (['drink', 'cold', 'net', 'rest', 'medicine', 'visit'] as $k)<li>{{ __('sickle.pa_' . $k) }}</li>@endforeach</ul>
    @endif
    <h2>@lang('sickle.pa_now')</h2><ul>@foreach (array_merge(['hot', 'chest', 'pale', 'weak', 'pain'], $R::sex($p) === 'F' ? [] : ['priapism'], $age === null || $age < 6 ? ['belly'] : []) as $k)<li><b>{{ __('sickle.pn_' . $k) }}</b></li>@endforeach</ul>
    <p style="margin-top:18px"><b>{{ __('dental.phone', ['phone' => $phone]) }}</b></p>
</div>
</body></html>
