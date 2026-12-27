{{-- for the patient going home: how to look after the wound. $b, $f, $days, $words --}}
@include('medicine_chart.print_head', ['title' => __('wound.p_title'), 'sub' => $b->ref_no, 'back' => url('theatre/' . $b->id), 'land' => false])
<div class="bar no-print"><a href="{{ url('theatre/' . $b->id . '/wound/paper?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pb { font-size: 16px; line-height: 1.5; } .pb table td, .pb table th { font-size: 15px; padding: 8px 10px; } .pb h2 { font-size: 17px; margin: 18px 0 6px; } .pb li { margin: 7px 0; } .pb ul { padding-left: 22px; margin: 6px 0; } .pb .back { border: 2px solid #b42318; border-radius: 8px; padding: 4px 16px 8px; margin-top: 14px; break-inside: avoid; } .pb .back h2 { color: #b42318; margin-top: 10px; }</style>
@php $phone = optional(\App\BusinessLocation::where('business_id', $business->id)->first())->mobile ?: str_repeat('.', 30); @endphp
<div class="pb">
    <table style="margin:10px 0"><tbody>
        <tr><th style="width:26%">@lang('lang_v1.patient')</th><td><b>{{ optional($b->patient)->name }}</b> {{ optional(optional($b->patient)->patientDetails)->file_number }}</td></tr>
        <tr><th>@lang('theatre.operation')</th><td><b>{{ $b->done_name ?: $b->procedure_name }}</b> · {{ \App\Utils\WoundCare::opDay($b)->format('d/m/Y') }}</td></tr>
        @if ($f->stitches_on && ! $f->stitches_out_at)<tr><th>@lang('wound.p_stitches')</th><td><b>{{ $f->stitches_on->format('d/m/Y') }}</b></td></tr>@endif
        @if ($days)<tr><th>@lang('wound.p_calls')</th><td><b>{{ collect($days)->map(fn ($d) => $d->format('d/m/Y'))->implode(', ') }}</b><br>{{ __('wound.p_calls_h', ['phone' => optional($b->patient)->mobile ?: str_repeat('.', 24)]) }}</td></tr>@endif
    </tbody></table>
    <h2>@lang('wound.p_care')</h2>
    <ul>@foreach (['hands', 'dry', 'nothing', 'medicine', 'eat'] as $k)<li>{{ __('wound.p_' . $k) }}</li>@endforeach @foreach ($words as $l)<li>{{ $l }}</li>@endforeach</ul>
    <div class="back"><h2>@lang('wound.p_back')</h2><ul>@foreach (['fluid', 'open', 'red', 'pain', 'fever', 'smell'] as $k)<li>{{ __('wound.ps_' . $k) }}</li>@endforeach</ul>
        <p style="margin:6px 0"><b>{{ __('wound.p_phone', ['phone' => $phone]) }}</b></p></div>
</div>
</body></html>
