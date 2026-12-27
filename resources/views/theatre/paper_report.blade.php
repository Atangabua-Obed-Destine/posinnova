@include('medicine_chart.print_head', ['title' => __('theatre.report'), 'sub' => $b->ref_no, 'back' => url('theatre/' . $b->id), 'land' => false])
@php
    $S = \App\Utils\TheatreSafety::class;
    $pd = optional($b->patient)->patientDetails;
    $who = fn ($u) => trim((string) optional($u)->user_full_name);
    $team = $b->team->map(fn ($m) => __('theatre.r_' . $m->role) . ': ' . ($m->user_id ? $who($m->by) : $m->name))->implode(' · ');
@endphp
<style>.rp h2 { font-size: 13px; margin: 14px 0 4px; } .rp p { margin: 0; white-space: pre-line; font-size: 12.5px; line-height: 1.5; }</style>
<div class="rp">
    <table style="margin:8px 0"><tbody>
        <tr><th style="width:24%">@lang('lang_v1.patient')</th><td><b>{{ optional($b->patient)->name }}</b> · {{ collect([optional($pd)->file_number, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null, $facts['blood_group']])->filter()->implode(' · ') }}</td></tr>
        @if ($b->diagnosis)<tr><th>@lang('theatre.diagnosis')</th><td>{{ $b->diagnosis }}</td></tr>@endif
        <tr><th>@lang('theatre.operation')</th><td><b>{{ $b->done_name ?: $b->procedure_name }}{{ $b->side && $b->side !== 'none' ? ' · ' . mb_strtoupper(__('theatre.side_' . $b->side)) : '' }}</b>{{ $b->outcome && $b->outcome !== 'done' ? ' · ' . __('theatre.o_' . $b->outcome) : '' }}</td></tr>
        <tr><th>@lang('theatre.p_start_end')</th><td>{{ optional($b->started_at)->format('d/m/Y H:i') }}{{ $b->ended_at ? ' – ' . $b->ended_at->format('H:i') : '' }}{{ $b->started_at && $b->ended_at ? ' (' . $S::minutes($b->started_at->diffInMinutes($b->ended_at)) . ')' : '' }}{{ $b->room ? ' · ' . $b->room : '' }}</td></tr>
        <tr><th>@lang('theatre.p_team')</th><td>@lang('theatre.surgeon'): <b>{{ $who($b->surgeon) ?: '—' }}</b> · @lang('theatre.anaesthetist'): {{ $who($b->anaesthetist) ?: '—' }}{{ $b->anaesthesia ? ' (' . __('theatre.an_' . $b->anaesthesia) . ')' : '' }}{{ $team ? ' · ' . $team : '' }}</td></tr>
    </tbody></table>
    @foreach (['intraop_notes' => 'found_done', 'complications' => 'complications', 'specimens' => 'specimens', 'postop_notes' => 'after'] as $f => $l)
        @if ($b->{$f})<h2>@lang('theatre.' . $l)</h2><p>{{ $b->{$f} }}</p>@endif
    @endforeach
    @php $rp_st = \App\Utils\SterileCare::of($b); @endphp
    @if ($rp_st->isNotEmpty())<h2>@lang('sterile.title')</h2><p>{{ $rp_st->map(fn ($p) => optional($p->set)->name . ' (' . optional($p->batch)->ref_no . ')')->implode(', ') }}</p>@endif
    @php $rp_pc = \App\Utils\TissueCare::of($b)->whereNull('closed_at'); @endphp
    @if ($rp_pc->isNotEmpty())<h2>@lang('tissue.title')</h2>@foreach ($rp_pc as $pc)<p>{{ $pc->ref_no }} · <b>{{ $pc->piece }}</b> · {{ \App\Utils\TissueCare::paperLine($pc) }}</p>@endforeach @endif
    @if ($b->blood_loss !== null)<h2>@lang('theatre.blood_loss')</h2><p>{{ $b->blood_loss }}</p>@endif
    @php $added = $b->notesAdded->where('kind', 'note'); @endphp
    @if ($added->isNotEmpty())<h2>@lang('theatre.notes')</h2>@foreach ($added as $n)<p>{{ $n->body }} ({{ $who($n->by) }}, {{ $n->created_at->format('d/m/Y H:i') }})</p>@endforeach @endif
    @if ($b->readings->isNotEmpty())
        <h2>@lang('theatre.readings')</h2>
        <table><thead><tr><th>@lang('theatre.time')</th><th>@lang('theatre.v_bp')</th><th>@lang('theatre.v_pulse')</th><th>@lang('theatre.v_spo2')</th><th>@lang('theatre.v_respiratory_rate')</th><th>@lang('theatre.v_temperature')</th><th>@lang('theatre.given')</th></tr></thead><tbody>
            @foreach ($b->readings as $r)<tr><td>{{ $r->taken_at->format('H:i') }}</td><td>{{ $r->bp_systolic ? $r->bp_systolic . '/' . ($r->bp_diastolic ?: '–') : '' }}</td><td>{{ $r->pulse }}</td><td>{{ $r->spo2 }}</td><td>{{ $r->respiratory_rate }}</td><td>{{ $r->temperature ? (float) $r->temperature : '' }}</td><td>{{ $r->given }}</td></tr>@endforeach
        </tbody></table>
    @endif
    <p style="margin-top:34px;text-align:right">@lang('theatre.p_surgeon_sign')<br><b>{{ $who($b->reporter) ?: $who($b->surgeon) }}</b>{{ $b->reported_at ? ', ' . $b->reported_at->format('d/m/Y H:i') : '' }}<br><br>................................................</p>
</div>
</body></html>
