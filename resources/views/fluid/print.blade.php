@php
    $F = \App\Utils\FluidBalance::class;
    $p = $a->patient;
    $pd = optional($p)->patientDetails;
    $o = $f['order'];
    $who = [];
    $ini = function ($u) use (&$who) {
        if (! $u) {
            return '';
        }
        $n = trim($u->user_full_name);
        $i = mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice(array_values(array_filter(preg_split('/\s+/', $u->first_name . ' ' . $u->last_name))), 0, 3))));
        while (isset($who[$i]) && $who[$i] !== $n) {
            $i .= "'";
        }
        $who[$i] = $n;

        return $i;
    };
    // hour by hour: what ran in from the bags (counted), and the lines written in that hour
    $hours = [];
    $tt = $f['totals'];
    $blood = $F::blood($a, $f['from'], $f['upto']); // blood from the blood bank, spread over the time it ran
    $tot = ['iv' => 0, 'mouth' => 0, 'tube' => 0, 'in' => 0, 'urine' => 0, 'vomit' => 0, 'more' => 0, 'out' => 0];
    for ($h = $f['from']->copy(); $h->lt($f['to']); $h->addHour()) {
        $end = $h->copy()->addHour();
        $past = $h->lt($f['upto']);
        $r = ['h' => $h->copy(), 'past' => $past, 'iv' => 0, 'mouth' => 0, 'tube' => 0, 'urine' => 0, 'vomit' => 0, 'more' => 0, 'nm' => [], 'by' => [], 'notes' => []];
        if ($past) {
            foreach ($f['drips'] as $d) {
                $r['iv'] += $F::runIn($d, $end->copy()->min($f['upto'])) - $F::runIn($d, $h);
            }
            foreach ($blood as $bl) {
                $x = $bl['start']->copy()->max($h); $y = $bl['end']->copy()->min($end)->min($f['upto']);
                $r['iv'] += $y->gt($x) ? $bl['ml'] * $x->diffInSeconds($y) / max(1, $bl['start']->diffInSeconds($bl['end'])) : 0;
            }
        }
        foreach ($f['entries']->filter(fn ($e) => $e->at->gte($h) && $e->at->lt($end)) as $e) {
            $k = $e->dir === 'in' ? (in_array($e->way, ['iv', 'blood'], true) ? 'iv' : $e->way) : (in_array($e->way, ['urine', 'vomit'], true) ? $e->way : 'more');
            if ($e->amount_ml === null) {
                $r['nm'][] = $k;
            } else {
                $r[$k] += $e->amount_ml;
            }
            if (! in_array($e->way, ['mouth', 'tube', 'iv', 'urine', 'vomit'], true)) {
                $r['notes'][] = __('fluid.w_' . $e->way) . ($e->amount_ml !== null ? ' ' . $e->amount_ml : '');
            }
            if ($e->note) {
                $r['notes'][] = $e->note;
            }
            $r['by'][] = $ini($e->recordedBy);
        }
        foreach (['iv', 'mouth', 'tube', 'urine', 'vomit', 'more'] as $k) {
            $tot[$k] += $r[$k];
        }
        $r['iv'] = (int) round($r['iv']);
        $hours[] = $r;
    }
    $tot['iv'] = $tt['in']['drip'] + $tt['in']['iv'] + $tt['in']['blood']; // the same figure as the day's total
    $tot['in'] = $tot['iv'] + $tot['mouth'] + $tot['tube'];
    $tot['out'] = $tot['urine'] + $tot['vomit'] + $tot['more'];
    $cell = fn ($r, $k) => $r[$k] ? $r[$k] : (in_array($k, $r['nm'], true) ? '✓' : '');
@endphp
@include('medicine_chart.print_head', ['title' => __('fluid.paper_title'), 'land' => false, 'back' => url('admissions/' . $a->id . '?fluid=' . $f['from']->toDateString()) . '#adm_fluid',
    'sub' => __('fluid.day_span', ['from' => $f['from']->format('d/m/Y H:i'), 'to' => $f['to']->format('d/m/Y H:i')])])
    <p style="margin:4px 0"><b style="font-size:14px">{{ optional($p)->name }}</b> · @lang('medchart.paper_file') {{ optional($pd)->file_number ?: '—' }} · {{ collect([optional($pd)->sex, optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->format('d/m/Y') : null, $a->ref_no, optional($a->ward)->name, $a->bed ? __('medchart.bed', ['bed' => $a->bed->bed_number]) : null])->filter()->implode(' · ') }}
        · {{ $f['weight'] ? __('fluid.weight', ['kg' => $f['weight']['kg'] + 0, 'date' => $f['weight']['at']->format('d/m')]) : __('fluid.paper_weight') }}</p>
    @if ($o)
        <p style="margin:4px 0;border:1px solid #6b7280;padding:4px 8px"><b>@lang('fluid.doctor_asks'):</b>
            {{ collect([$o->measure_urine ? ($o->catheter ? __('fluid.o_catheter') : __('fluid.o_measure')) : null, $o->every_hours ? __('fluid.o_every', ['h' => $o->every_hours]) : null,
                $o->max_in_ml ? __('fluid.o_max', ['ml' => $F::ml($o->max_in_ml)]) : null, $o->measure_urine && $f['min_urine'] ? __('fluid.o_min', ['ml' => $f['min_urine'] + 0]) : null, $o->note])->filter()->implode(' · ') }}
            — {{ trim(optional($o->orderedBy)->user_full_name) }}</p>
    @endif
    <table>
        <thead>
            <tr><th rowspan="2" class="c" style="width:52px">@lang('fluid.hour')</th><th colspan="3" class="c">@lang('fluid.in')</th><th colspan="3" class="c">@lang('fluid.out')</th><th rowspan="2">@lang('fluid.paper_notes')</th><th rowspan="2" class="c" style="width:40px">@lang('fluid.paper_by')</th></tr>
            <tr><th class="c">@lang('fluid.paper_iv')</th><th class="c">@lang('fluid.w_mouth')</th><th class="c">@lang('fluid.w_tube')</th><th class="c">@lang('fluid.w_urine')</th><th class="c">@lang('fluid.w_vomit')</th><th class="c">@lang('fluid.paper_more')</th></tr>
        </thead>
        <tbody>
        @foreach ($hours as $r)
            <tr><td class="c"><b>{{ $r['h']->format('H:i') }}</b></td>
                @foreach (['iv', 'mouth', 'tube', 'urine', 'vomit', 'more'] as $k)<td class="c">{{ $cell($r, $k) }}</td>@endforeach
                <td style="font-size:10.5px">{{ implode(' · ', array_unique($r['notes'])) }}</td><td class="c">{{ implode(' ', array_unique(array_filter($r['by']))) }}</td></tr>
        @endforeach
        <tr><th class="c">@lang('fluid.paper_total')</th>@foreach (['iv', 'mouth', 'tube', 'urine', 'vomit', 'more'] as $k)<th class="c">{{ $tot[$k] }}</th>@endforeach<th colspan="2"></th></tr>
        </tbody>
    </table>
    <table style="margin-top:8px"><tr>
        <td><b>@lang('fluid.total_in'):</b> {{ $F::ml($tt['total_in']) }}</td><td><b>@lang('fluid.total_out'):</b> {{ $F::ml($tt['total_out']) }}</td>
        <td><b>@lang('fluid.balance'):</b> {{ ($tt['balance'] > 0 ? '+' : '') . $F::ml($tt['balance']) }}</td></tr></table>
    @if ($tt['not_measured'])<p class="mute">{{ __('fluid.incomplete', ['what' => collect($tt['not_measured'])->map(fn ($n, $k) => trans_choice('fluid.times_' . $k, $n, ['n' => $n]))->implode(', ')]) }}</p>@endif
    @if ($f['drips']->isNotEmpty())
        <p style="margin:10px 0 4px"><b>@lang('fluid.paper_bags')</b></p>
        <table>
            <thead><tr><th>@lang('fluid.fluid')</th><th class="c">@lang('fluid.paper_up')</th><th class="c">@lang('fluid.paper_speed')</th><th class="c">@lang('fluid.paper_down')</th><th class="c">@lang('fluid.paper_ran')</th></tr></thead>
            <tbody>@foreach ($f['drips'] as $d)
                <tr><td>{{ $d->fluid }} {{ $d->volume_ml }} ml{{ $d->added ? ' + ' . $d->added : '' }}</td><td class="c">{{ $d->started_at->format('d/m H:i') }} {{ $ini($d->startedBy) }}</td>
                    <td class="c">{{ collect($d->rates)->map(fn ($x) => \Carbon::parse($x[0])->format('H:i') . ' ' . ((float) $x[1] > 0 ? ((float) $x[1] + 0) . ' ml/h · ' . $F::drops((float) $x[1], $d->drop_factor) . ' gtt' : __('fluid.state_paused')))->implode(' / ') }}</td>
                    <td class="c">{{ $d->stopped_at ? $d->stopped_at->format('d/m H:i') . ' ' . $ini($d->stoppedBy) : '' }}</td>
                    <td class="c">{{ $d->stopped_at ? $d->in_ml . ' ml' : '≈ ' . (int) round($F::runIn($d, $f['upto'])) . ' ml' }}</td></tr>
            @endforeach</tbody>
        </table>
    @endif
    <p class="mute" style="margin-top:8px">@if ($who)<b>@lang('medchart.paper_legend'):</b> {{ collect($who)->map(fn ($n, $i) => $i . ' = ' . $n)->implode(' · ') }} · @endif ✓ = @lang('fluid.paper_tick') · @lang('fluid.paper_iv_help')</p>
    <table style="margin-top:14px"><tr><td style="width:50%;height:56px">@lang('medchart.paper_doctor')</td><td>@lang('medchart.paper_nurse')</td></tr></table>
</body>
</html>
