{{-- sheet: for the patient, the days and the exercises at home | report: for the doctor --}}
@php $F = \App\Utils\PhysioCare::class; $phone = optional(\App\BusinessLocation::where('business_id', $business->id)->first())->mobile ?: str_repeat('.', 30); @endphp
@include('medicine_chart.print_head', ['title' => __('physio.pp_' . $what), 'sub' => today()->format('d/m/Y'), 'back' => url('physio/' . $c->id), 'land' => false])
<div class="bar no-print"><a href="{{ url('physio/' . $c->id . '/paper/' . $what . '?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pb { font-size: 15px; line-height: 1.5; } .pb table td, .pb table th { font-size: 14px; padding: 7px 9px; } .pb h2 { font-size: 17px; margin: 18px 0 6px; } .dy { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; } .dy div { border: 1px solid #6b7280; border-radius: 6px; height: 54px; padding: 4px 8px; font-size: 13px; } .dy .on { background: #f3f4f6; } .ph-sp { width: 110px; height: 30px; }</style>
<div class="pb">
    <table style="margin:10px 0"><tbody>
        <tr><th style="width:30%">@lang('lang_v1.patient')</th><td><b>{{ $p->name }}</b> {{ optional($p->patientDetails)->file_number }}</td></tr>
        <tr><th>@lang('physio.f_parts')</th><td>{{ $F::partWords($c) }}</td></tr>
        @if ($what === 'report')<tr><th>@lang('physio.f_problem')</th><td>{{ $c->problem }}{{ $c->cause ? ' (' . __('physio.c_' . $c->cause) . ')' : '' }}</td></tr>@if ($F::askedBy($c))<tr><th>@lang('physio.asked_h')</th><td>{{ $F::askedBy($c) }}</td></tr>@endif @endif
        @if ($c->goal)<tr><th>@lang('physio.f_goal')</th><td>{{ $c->goal }}</td></tr>@endif
        @if ($what === 'sheet' && $c->careful)<tr><th>@lang('physio.f_careful')</th><td><b>{{ $c->careful }}</b></td></tr>@endif
    </tbody></table>
    @if ($what === 'sheet')
        <h2>{{ __('physio.pp_days') }}{{ $c->per_week ? ' (' . trans_choice('physio.a_week', $c->per_week, ['n' => $c->per_week]) . ')' : '' }}</h2>
        <div class="dy">@for ($i = 0; $i < max($c->planned ?: 10, $list->count()); $i++)<div class="{{ isset($list[$i]) ? 'on' : '' }}">{{ $i + 1 }}<br><b>{{ isset($list[$i]) ? $list[$i]->done_on->format('d/m/Y') . ' ✓' : ($i === $list->count() && $c->next_on ? $c->next_on->format('d/m/Y') : '') }}</b></div>@endfor</div>
        <h2>@lang('physio.f_home')</h2>@if ($c->home)<p style="white-space:pre-line">{{ $c->home }}</p>@else @for ($i = 0; $i < 4; $i++)<p style="border-bottom:1px dotted #6b7280;height:22px"></p>@endfor @endif
        <p><b>@lang('physio.pp_stop')</b></p><p><b>{{ __('dental.phone', ['phone' => $phone]) }}</b></p>
    @else
        <p>{{ __('physio.pp_count', ['n' => $list->count(), 'from' => (optional($list->first())->done_on ?: ($c->started_on ?: today()))->format('d/m/Y'), 'to' => ($c->ended_on ?: today())->format('d/m/Y')]) }}</p>
        @if ($progress)<h2>@lang('physio.h_progress')</h2>@include('physio.progress', ['tb' => ''])@endif
        @php $did = $list->flatMap(fn ($s) => array_filter(explode(',', (string) $s->did)))->countBy()->sortDesc(); $notes = $list->filter(fn ($s) => $s->worry); @endphp
        @if ($did->isNotEmpty())<h2>@lang('physio.pp_did')</h2><p>{{ $did->keys()->map(fn ($d) => __('physio.d_' . $d))->implode(', ') }}</p>@endif
        @if ($notes->isNotEmpty())<h2>@lang('physio.worry')</h2>@foreach ($notes as $s)<p>{{ $s->done_on->format('d/m/Y') }}: {{ $s->worry }}</p>@endforeach @endif
        <h2>@lang('physio.h_result')</h2><p>{{ $c->status === 'ended' ? __('physio.o_' . $c->outcome) . '.' : __('physio.pp_going') }} {{ $c->end_words }}</p>
        @if ($c->home)<h2>@lang('physio.f_home')</h2><p style="white-space:pre-line">{{ $c->home }}</p>@endif
        <p style="margin-top:40px">{{ trim((string) optional($c->therapist)->user_full_name) }}<br>@lang('physio.pp_sign') ................................</p>
    @endif
</div>
</body></html>
