{{-- for the patient: what to do before the operation. $b, $lines --}}
@include('medicine_chart.print_head', ['title' => __('oppre.advice_t'), 'sub' => $b->ref_no, 'back' => url('theatre/' . $b->id), 'land' => false])
<div class="bar no-print"><a href="{{ url('theatre/' . $b->id . '/before/paper?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pb { font-size: 16px; line-height: 1.5; } .pb table td, .pb table th { font-size: 15px; padding: 8px 10px; } .pb li { margin: 11px 0; padding-left: 4px; } .pb .bx { display: inline-block; width: 16px; height: 16px; border: 1.5px solid #111827; vertical-align: -3px; margin-right: 10px; } .pb ul { list-style: none; padding: 0; }</style>
<div class="pb">
    <table style="margin:10px 0"><tbody>
        <tr><th style="width:26%">@lang('lang_v1.patient')</th><td><b>{{ optional($b->patient)->name }}</b> {{ optional(optional($b->patient)->patientDetails)->file_number }}</td></tr>
        <tr><th>@lang('theatre.operation')</th><td><b>{{ $b->procedure_name }}</b>{{ $b->side && $b->side !== 'none' ? ' · ' . __('theatre.side_' . $b->side) : '' }}</td></tr>
        <tr><th>@lang('oppre.p_day')</th><td><b>{{ \App\Utils\SurgeryPlan::at($b->scheduled_at) }}</b></td></tr>
    </tbody></table>
    <ul>@foreach ($lines as $l)<li><span class="bx"></span>{{ $l }}</li>@endforeach</ul>
    <p>{{ __('oppre.p_call', ['phone' => optional(\App\BusinessLocation::where('business_id', $business->id)->first())->mobile ?: str_repeat('.', 30)]) }}</p>
</div>
</body></html>
