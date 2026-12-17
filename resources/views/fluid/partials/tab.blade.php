{{-- PosInnova hospital: the fluid balance chart on the page of a stay. $a (Admission), $fluid (App\Utils\FluidBalance::ofStay) --}}
@include('medicine_chart.partials.style')
@include('fluid.partials.style')
@php
    $F = \App\Utils\FluidBalance::class;
    $f = $fluid;
    $o = $f['order'];
    $tt = $f['totals'];
    $u = $f['urine'];
    $may_rec = $f['may_record'] && $a->status === 'active';
    $pd = optional($a->patient)->patientDetails;
    $child = $f['age'] !== null && $f['age'] < 12;
    $who = ['adm' => $a->id, 'name' => (string) optional($a->patient)->name, 'file' => (string) optional($pd)->file_number,
        'place' => trim(optional($a->ward)->name . ($a->bed ? ' · ' . __('medchart.bed', ['bed' => $a->bed->bed_number]) : '')), 'child' => $child];
    $go = fn ($d) => url('admissions/' . $a->id . '?fluid=' . $d->toDateString()) . '#adm_fluid';
    $span = fn ($from) => __('fluid.day_span', ['from' => $from->format('d/m H:i'), 'to' => $from->copy()->addDay()->format('d/m H:i')]);
    $kg = $f['weight'];
@endphp
<div class="mc-bar">
    <a class="btn btn-default {{ $f['from']->lte($f['first']) ? 'disabled' : '' }}" href="{{ $go($f['from']->copy()->subDay()) }}" aria-label="@lang('fluid.day_before')"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
    <b id="fl_day">{{ $f['is_today'] ? __('fluid.today') : '' }} {{ $span($f['from']) }}</b>
    <a class="btn btn-default {{ $f['from']->gte($f['last']) ? 'disabled' : '' }}" href="{{ $go($f['from']->copy()->addDay()) }}" aria-label="@lang('fluid.day_after')"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
    @if (! $f['is_today'] && $a->status === 'active')<a class="btn btn-default" href="{{ $go(now()) }}">@lang('fluid.today')</a>@endif
    <a class="btn btn-default mc-push" target="_blank" href="{{ url('nursing/' . $a->id . '/fluids/print?day=' . $f['from']->toDateString()) }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('fluid.print')</a>
</div>

@foreach ($f['alerts'] as $al)
    <div class="fl-al {{ in_array($al['k'], ['over', 'low', 'none', 'limit'], true) ? 'r' : 'a' }}"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span>{{ $al['text'] }}</span></div>
@endforeach

{{-- what the doctor asks --}}
<div class="fl-box {{ $o ? 'order' : 'none' }}" id="fl_order_box">
    @if ($o)
        <b><i class="fas fa-user-md" aria-hidden="true"></i> @lang('fluid.doctor_asks')</b>
        <ul style="margin:6px 0 4px;padding-left:20px">
            @if ($o->measure_urine)<li>{{ $o->catheter ? __('fluid.o_catheter') : __('fluid.o_measure') }}</li>@endif
            @if ($o->every_hours)<li>{{ __('fluid.o_every', ['h' => $o->every_hours]) }}</li>@endif
            @if ($o->max_in_ml)<li>{{ __('fluid.o_max', ['ml' => $F::ml($o->max_in_ml)]) }}</li>@endif
            @if ($f['min_urine'] && $o->measure_urine)<li>{{ __($o->min_urine_ml_h ? 'fluid.o_min' : 'fluid.o_min_auto', ['ml' => $f['min_urine'] + 0]) }}</li>@endif
        </ul>
        @if ($o->note)<div style="white-space:pre-line">{{ $o->note }}</div>@endif
        <small class="fl-mute">{{ __('fluid.asked_by', ['name' => trim(optional($o->orderedBy)->user_full_name), 'time' => $o->created_at->format('d/m H:i')]) }}</small>
    @else
        <span class="fl-mute">@lang('fluid.no_order')</span>
    @endif
    @if ($f['may_order'] && $a->status === 'active')
        <div class="fl-tools">
            <button type="button" class="btn btn-sm {{ $o ? 'btn-default' : 'btn-primary' }}" data-fl="order" data-x="{{ json_encode($who + ['o' => $o ? ['measure_urine' => $o->measure_urine, 'catheter' => $o->catheter, 'every_hours' => $o->every_hours, 'max_in_ml' => $o->max_in_ml, 'min_urine_ml_h' => $o->min_urine_ml_h, 'note' => $o->note] : null,
                'auto_min' => $F::minUrine(null, $kg, $f['age']), 'need' => $f['need']], JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-pen" aria-hidden="true"></i> {{ $o ? __('fluid.change_order') : __('fluid.give_order') }}</button>
            @if ($o)<button type="button" class="btn btn-sm btn-default" data-fl-post="{{ url('nursing/' . $a->id . '/fluids/order') }}" data-end="1" data-confirm="@lang('fluid.end_sure')">@lang('fluid.end_order')</button>@endif
        </div>
    @endif
    <div style="margin-top:6px"><small class="fl-mute" id="fl_weight">
        @if ($kg){{ __('fluid.weight', ['kg' => $kg['kg'] + 0, 'date' => $kg['at']->format('d/m')]) }}@if ($f['need']) · {{ __('fluid.need', ['ml' => $F::ml($f['need'])]) }}@endif
        @else<span class="mc-amber">{{ $child ? __('fluid.no_weight_child') : __('fluid.no_weight') }}</span>@endif</small></div>
</div>

{{-- the figures of the day --}}
<div class="fl-figs" id="fl_figs">
    <div><small>@lang('fluid.total_in')</small><b class="in">{{ $F::ml($tt['total_in']) }}</b><i>{{ collect($tt['in'])->filter()->map(fn ($v, $k) => __('fluid.w_' . $k) . ' ' . $v)->implode(' · ') ?: '—' }}</i></div>
    <div><small>@lang('fluid.total_out')</small><b>{{ $F::ml($tt['total_out']) }}</b><i>{{ collect($tt['out'])->filter()->map(fn ($v, $k) => __('fluid.w_' . $k) . ' ' . $v)->implode(' · ') ?: '—' }}</i></div>
    <div class="{{ $tt['balance'] > 0 ? 'pos' : ($tt['balance'] < 0 ? 'neg' : '') }}" id="fl_balance"><small>@lang('fluid.balance')</small><b>{{ ($tt['balance'] > 0 ? '+' : '') . $F::ml($tt['balance']) }}</b>
        <i>{{ $tt['balance'] > 0 ? __('fluid.more_in') : ($tt['balance'] < 0 ? __('fluid.more_out') : '') }}</i></div>
    @if ($u && $f['is_today'])
        <div class="{{ $u['low'] ? 'bad' : '' }}" id="fl_urine"><small>{{ __('fluid.urine_last', ['h' => $F::hours($u['hours'])]) }}</small><b>{{ $u['ml'] }} ml</b>
            <i>{{ $u['ml_h'] !== null ? $u['ml_h'] + 0 . ' ml/h' : '' }}{{ $u['ml_kg_h'] !== null ? ' · ' . ($u['ml_kg_h'] + 0) . ' ml/kg/h' : '' }}{{ $u['min'] ? ' · ' . __('fluid.at_least', ['ml' => $u['min'] + 0]) : '' }}</i></div>
    @endif
</div>
@if ($tt['not_measured'])
    <p class="mc-amber" id="fl_incomplete"><i class="fas fa-info-circle" aria-hidden="true"></i> {{ __('fluid.incomplete', ['what' => collect($tt['not_measured'])->map(fn ($n, $k) => trans_choice('fluid.times_' . $k, $n, ['n' => $n]))->implode(', ')]) }}</p>
@endif
@if ($tt['estimated'] && $tt['has'])<p class="fl-mute"><small>@lang('fluid.about')</small></p>@endif

@if ($may_rec && $f['is_today'])
    <div class="fl-quick">
        <button type="button" class="btn btn-primary" data-fl="start" data-x="{{ json_encode($who + ['fluids' => $f['fluids'], 'factor' => $child ? 60 : (int) \App\Utils\ClinicSettings::get($a->business_id, 'fluid_drops_ml')], JSON_UNESCAPED_UNICODE) }}" id="fl_start_btn"><i class="fas fa-prescription-bottle" aria-hidden="true"></i> @lang('fluid.put_up')</button>
        <button type="button" class="btn btn-default" data-fl="write" data-dir="in" data-way="mouth" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-glass-whiskey" aria-hidden="true"></i> @lang('fluid.q_drink')</button>
        <button type="button" class="btn btn-default" data-fl="write" data-dir="out" data-way="urine" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}" id="fl_urine_btn"><i class="fas fa-flask" aria-hidden="true"></i> @lang('fluid.q_urine')</button>
        <button type="button" class="btn btn-default" data-fl="write" data-dir="out" data-way="vomit" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-head-side-cough" aria-hidden="true"></i> @lang('fluid.q_vomit')</button>
        <button type="button" class="btn btn-default" data-fl="write" data-dir="" data-way="" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}" id="fl_other_btn"><i class="fas fa-plus" aria-hidden="true"></i> @lang('fluid.q_other')</button>
    </div>
@endif

@if ($f['is_today'])
    @foreach ($f['running'] as $r)@include('fluid.partials.drip')@endforeach
    @foreach ($f['blood_running'] as $br)<p class="fl-box"><i class="fas fa-tint" style="color:#b42318" aria-hidden="true"></i> {{ __('fluid.blood_running', ['time' => \Carbon::parse($br->started_at)->format('H:i')]) }}</p>@endforeach
@endif

{{-- the lines of the day --}}
<div class="mc-hd">@lang('fluid.lines')</div>
<div class="table-responsive">
<table class="table table-bordered table-condensed fl-t" id="fl_lines">
    <thead><tr><th style="width:90px">@lang('fluid.time')</th><th>@lang('fluid.in')</th><th>@lang('fluid.out')</th><th>@lang('fluid.by')</th></tr></thead>
    <tbody>
    @forelse ($f['rows'] as $row)
        @if ($row['type'] === 'entry')
            @php $e = $row['e']; $txt = __('fluid.w_' . $e->way) . ($e->amount_ml !== null ? ' ' . $e->amount_ml . ' ml' : ' · ' . __('fluid.not_measured_short')) . ($e->how === 'estimated' ? ' (' . __('fluid.estimated_short') . ')' : ''); @endphp
            <tr>
                <td>{{ $e->at->format('d/m H:i') }}</td>
                <td class="in">{{ $e->dir === 'in' ? $txt : '' }}</td><td class="out">{{ $e->dir === 'out' ? $txt : '' }}</td>
                <td><small>{{ trim(optional($e->recordedBy)->user_full_name) }}{{ $e->note ? ' · ' . $e->note : '' }}</small>
                    @if ($F::mayVoid($e))<button type="button" class="btn btn-xs btn-link" data-fl="void" data-x="{{ json_encode($who + ['kind' => 'entry', 'id' => $e->id, 'what' => $e->at->format('H:i') . ' · ' . $txt], JSON_UNESCAPED_UNICODE) }}">@lang('fluid.cross_out')</button>@endif</td>
            </tr>
        @else
            @php $d = $row['d']; @endphp
            <tr>
                <td>{{ $row['at']->format('d/m H:i') }}</td>
                <td class="in" colspan="2">
                    @if ($row['type'] === 'start'){{ __('fluid.l_start', ['fluid' => $d->fluid . ' ' . $d->volume_ml . ' ml' . ($d->added ? ' + ' . $d->added : ''), 'ml_h' => (float) $d->rates[0][1] + 0, 'drops' => $F::drops((float) $d->rates[0][1], $d->drop_factor)]) }}
                    @elseif ($row['type'] === 'speed'){{ $row['ml_h'] > 0 ? __('fluid.l_speed', ['fluid' => $d->fluid, 'ml_h' => $row['ml_h'] + 0, 'drops' => $F::drops($row['ml_h'], $d->drop_factor)]) : __('fluid.l_pause', ['fluid' => $d->fluid]) }}
                    @else{{ __('fluid.l_stop', ['fluid' => $d->fluid, 'ml' => $d->in_ml, 'why' => __('fluid.s_' . $d->stop_reason)]) }}@endif
                </td>
                <td><small>{{ trim(optional($row['type'] === 'stop' ? $d->stoppedBy : $d->startedBy)->user_full_name) }}{{ $row['type'] === 'start' && $d->note ? ' · ' . $d->note : '' }}</small>
                    @if ($row['type'] === 'start' && $F::mayVoid($d))<button type="button" class="btn btn-xs btn-link" data-fl="void" data-x="{{ json_encode($who + ['kind' => 'drip', 'id' => $d->id, 'what' => $d->started_at->format('H:i') . ' · ' . $d->fluid . ' ' . $d->volume_ml . ' ml'], JSON_UNESCAPED_UNICODE) }}">@lang('fluid.cross_out')</button>@endif</td>
            </tr>
        @endif
    @empty
        <tr><td colspan="4" class="text-center fl-mute">@lang('fluid.nothing_day')</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@php $voided = \App\FluidEntry::where('admission_id', $a->id)->whereNotNull('voided_at')->where('at', '>=', $f['from'])->where('at', '<', $f['to'])->get()
    ->concat(\App\FluidDrip::where('admission_id', $a->id)->whereNotNull('voided_at')->where('started_at', '>=', $f['from'])->where('started_at', '<', $f['to'])->get()); @endphp
@if ($voided->isNotEmpty())
    <details class="mc-more"><summary>{{ trans_choice('fluid.crossed_out', $voided->count(), ['n' => $voided->count()]) }}</summary>
        <table class="table table-condensed fl-t">@foreach ($voided as $v)<tr class="fl-void"><td class="x">{{ ($v->at ?? $v->started_at)->format('d/m H:i') }}</td>
            <td class="x">{{ $v instanceof \App\FluidDrip ? $v->fluid . ' ' . $v->volume_ml . ' ml' : __('fluid.w_' . $v->way) . ($v->amount_ml !== null ? ' ' . $v->amount_ml . ' ml' : '') }}</td><td>{{ $v->void_reason }}</td></tr>@endforeach</table>
    </details>
@endif

@if (count($f['days']) > 1)
    <div class="mc-hd">@lang('fluid.days')</div>
    <div class="table-responsive">
    <table class="table table-bordered table-condensed fl-t" id="fl_days">
        <thead><tr><th>@lang('fluid.day')</th><th>@lang('fluid.total_in')</th><th>@lang('fluid.total_out')</th><th>@lang('fluid.w_urine')</th><th>@lang('fluid.balance')</th></tr></thead>
        <tbody>@foreach ($f['days'] as $d)
            <tr><td><a href="{{ $go($d['from']) }}">{{ $d['from']->format('d/m') }}</a>@if ($d['part']) <small class="fl-mute">@lang('fluid.so_far')</small>@endif</td>
                <td class="in">{{ $F::ml($d['t']['total_in']) }}</td><td class="out">{{ $F::ml($d['t']['total_out']) }}</td>
                <td>{{ $F::ml($d['t']['out']['urine']) }}{{ ! empty($d['t']['not_measured']['urine']) ? ' + ' . trans_choice('fluid.times_urine', $d['t']['not_measured']['urine'], ['n' => $d['t']['not_measured']['urine']]) : '' }}</td>
                <td><b>{{ ($d['t']['balance'] > 0 ? '+' : '') . $F::ml($d['t']['balance']) }}</b></td></tr>
        @endforeach</tbody>
    </table>
    </div>
@endif
<p class="fl-mute"><small>{{ __('fluid.day_help', ['h' => sprintf('%02d:00', $F::dayStarts($a->business_id))]) }}</small></p>
