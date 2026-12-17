{{-- PosInnova hospital: the medicine chart on the page of a stay. $a (Admission), $chart (App\Utils\MedicineChart::ofStay) --}}
@include('medicine_chart.partials.style')
@php
    $C = \App\Utils\MedicineChart::class;
    $day = $chart['day'];
    $t = fn ($d) => $d ? $d->format($d->isToday() ? 'H:i' : 'd/m H:i') : '';
    $x = fn ($d) => json_encode($C::sheet($a, $d), JSON_UNESCAPED_UNICODE);
    $one = fn ($m, $more = []) => json_encode(['adm' => $a->id, 'm' => $m->id, 'name' => $m->drug_name, 'place' => collect([$m->dose, $m->route])->filter()->implode(' · '), 'kind' => $m->kind === 'unset' ? '' : $m->kind,
        'times' => $m->times ?: [], 'every' => $m->every_days, 'gap' => $m->gap_hours, 'first' => $m->last_given ? 'round' : 'now'] + $more, JSON_UNESCAPED_UNICODE);
    $go = fn ($d) => url('admissions/' . $a->id . '?chart=' . $d->toDateString()) . '#adm_mar';
    $ready_now = collect($chart['times'])->flatMap(fn ($m) => collect($m->doses)->whereIn('state', ['late', 'due'])->map(fn ($d) => ['m' => $m] + $d))->values()->all();
    $hand = $chart['may_give'] || $chart['may_prescribe'];
@endphp
<div class="mc-bar">
    <a class="btn btn-default {{ $day->lte($chart['first']) ? 'disabled' : '' }}" href="{{ $go($day->copy()->subDay()) }}" aria-label="@lang('medchart.day_before')"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
    <b id="mc_day">{{ $day->isToday() ? __('medchart.today') : ($day->isTomorrow() ? __('medchart.tomorrow') : '') }} {{ $day->format('d/m/Y') }}</b>
    <a class="btn btn-default {{ $day->gte($chart['last']) ? 'disabled' : '' }}" href="{{ $go($day->copy()->addDay()) }}" aria-label="@lang('medchart.day_after')"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
    @if (! $chart['is_today'] && $a->status === 'active')<a class="btn btn-default" href="{{ $go(now()) }}">@lang('medchart.today')</a>@endif
    @if ($C::maySee())<a class="btn btn-default mc-push" target="_blank" href="{{ url('nursing/' . $a->id . '/medicines/print?day=' . $day->toDateString()) }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('medchart.print_chart')</a>@endif
    @if ($chart['may_give'])
        @php $who = \Illuminate\Support\Arr::only($C::sheet($a, []), ['adm', 'name', 'place', 'allergy']); @endphp
        <button type="button" class="btn btn-default" id="mc_add_btn" data-mc="add" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-plus" aria-hidden="true"></i> @lang('medchart.add')</button>
    @endif
</div>
<p class="mc-mute">@lang('medchart.from_rx') @if ($chart['may_prescribe'])<a href="{{ url('admissions/' . $a->id . '/round') }}">@lang('medchart.prescribe')</a>@endif</p>

@foreach ($chart['twice'] as $names)<p class="mc-tag a" style="display:block;margin-bottom:10px;padding:8px 12px"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('medchart.twice', ['names' => $names]) }}</p>@endforeach
@if ($chart['may_give'] && count($ready_now) > 1 && $chart['is_today'])
    <button type="button" class="btn btn-success mc-all" style="margin:0 0 12px" data-mc="give" data-pre="1" data-x="{{ $x($ready_now) }}"><i class="fas fa-check-double" aria-hidden="true"></i> {{ __('medchart.give_all', ['n' => count($ready_now)]) }}</button>
@endif

@if ($chart['unset']->isEmpty() && $chart['times']->isEmpty() && $chart['prn']->isEmpty())
    <p class="text-center mc-mute" style="padding:20px 0">@lang('medchart.none_yet')</p>
@endif

@foreach (['unset' => 'to_complete', 'times' => 'fixed', 'prn' => 'when_needed'] as $g => $title)
    @if ($chart[$g]->isNotEmpty())
        <div class="mc-hd">{{ __('medchart.' . $title) }}</div>
        @foreach ($chart[$g] as $m)
            @php $unsigned = $m->by_word && ! $m->confirmed_at; @endphp
            <div class="mc-m {{ $g === 'unset' ? 'warn' : '' }}" data-med="{{ $m->id }}">
                <div class="mc-mh"><strong>{{ $m->drug_name }}</strong> <span>{{ collect([$m->dose, $m->route])->filter()->implode(' · ') }}</span>
                    @if ($hand)
                        <span class="mc-tools">
                            @if ($g === 'prn' && $chart['may_give'])<button type="button" class="btn btn-success btn-sm" data-mc="give" data-pre="1" data-x="{{ $x([['m' => $m]]) }}">@lang('medchart.give')</button>@endif
                            <button type="button" class="btn btn-sm {{ $g === 'unset' ? 'btn-warning' : 'btn-default' }}" data-mc="hours" data-x="{{ $one($m) }}">{{ __($g === 'unset' ? 'medchart.set_hours' : 'medchart.change_hours') }}</button>
                            <button type="button" class="btn btn-sm btn-default" data-mc="stop" data-x="{{ $one($m, $g === 'unset' ? ['reason' => 'not_ward'] : []) }}">@lang('medchart.stop')</button>
                        </span>
                    @endif
                </div>
                <small class="mc-mute">{{ $g === 'unset' ? ($m->frequency ? __('medchart.doctor_wrote', ['text' => $m->frequency]) : __('medchart.no_frequency')) : $C::scheduleText($m) }}{{ $m->ends_at && $m->kind === 'times' ? ' · ' . __('medchart.until', ['date' => $m->ends_at->format('d/m H:i')]) : '' }}{{ $m->orderedBy && ! $unsigned ? ' · ' . __('medchart.by_doctor', ['name' => trim($m->orderedBy->user_full_name)]) : '' }}</small>
                @if ($m->instructions)<div><small><i class="fas fa-info-circle" aria-hidden="true"></i> {{ $m->instructions }}</small></div>@endif
                @if (\App\Utils\FluidBalance::ready() && \App\Utils\FluidBalance::isFluid($m->drug_name . ' ' . $m->dose, $m->route))<div class="fl-on-mc"><small><i class="fas fa-water" aria-hidden="true"></i> <a href="#adm_fluid" onclick="jQuery('.nav-tabs a[href=&quot;#adm_fluid&quot;]').tab('show');return false;">@lang('fluid.on_med_chart')</a></small></div>@endif
                @if ($m->allergy)<div class="mc-red" style="font-weight:700">{{ $m->allergy['message'] }} <span class="mc-mute">{{ $m->allergy_reason ? __('medchart.reason_given', ['why' => $m->allergy_reason]) : '' }}</span></div>@endif
                @if ($s = $C::supply($m))<div class="mc-amber"><small>{{ $s }}</small></div>@endif
                @if ($unsigned)
                    <div class="mc-amber" style="margin-top:4px">{{ __('medchart.by_word', ['name' => trim(optional($m->orderedBy)->user_full_name)]) }}
                        @if ($chart['may_prescribe'])<button type="button" class="btn btn-sm btn-primary" data-mc-post="{{ url('nursing/' . $a->id . '/medicines/' . $m->id . '/confirm') }}">@lang('medchart.sign')</button>@endif</div>
                @endif
                @if ($g === 'prn')
                    <div class="mc-s">@foreach ($m->loose as $r)<span class="mc-x {{ $r->status === 'given' ? 'given' : 'not_given' }}"><b>{{ $r->administered_at->format('H:i') }}</b>{{ $r->status === 'given' ? trim(optional($r->administeredBy)->first_name) : __('medchart.r_' . ($r->reason ?: 'other')) }}</span>@endforeach</div>
                    <small class="mc-mute">{{ $m->last_given ? __('medchart.last_given', ['time' => $t($m->last_given->administered_at)]) : __('medchart.never_given') }}</small>
                @elseif ($g === 'times')
                    @include('medicine_chart.partials.doses')
                @endif
            </div>
        @endforeach
    @endif
@endforeach

@if ($chart['past']->isNotEmpty())
    @php $past_today = $chart['past']->contains(fn ($m) => $m->doses || $m->loose->isNotEmpty()); @endphp
    <details class="mc-more" id="mc_past" {{ $past_today && ! $chart['is_today'] ? 'open' : '' }}><summary>@lang('medchart.past') ({{ $chart['past']->count() }})</summary>
        @foreach ($chart['past'] as $m)
            <div class="mc-m" data-med="{{ $m->id }}" style="background:#f8fafc">
                <div class="mc-mh"><strong>{{ $m->drug_name }}</strong> <span>{{ collect([$m->dose, $m->route])->filter()->implode(' · ') }}</span>
                    @if ($hand && $m->status === 'stopped' && ! $m->replaced_by_id && $m->kind !== 'once')<span class="mc-tools"><button type="button" class="btn btn-sm btn-default" data-mc-post="{{ url('nursing/' . $a->id . '/medicines/' . $m->id . '/resume') }}">@lang('medchart.resume')</button></span>@endif</div>
                <small class="mc-mute">{{ $C::scheduleText($m) }}@if ($m->status === 'stopped') · {{ __('medchart.st_' . ($m->stop_reason ?: 'finished')) }}, {{ optional($m->stopped_at)->format('d/m H:i') }}{{ $m->stoppedBy ? ', ' . trim($m->stoppedBy->user_full_name) : '' }}{{ $m->stop_note ? '. ' . $m->stop_note : '' }}@endif</small>
                @if ($m->doses)@include('medicine_chart.partials.doses')@endif
            </div>
        @endforeach
    </details>
@endif

@if ($chart['records']->isNotEmpty())
    <details class="mc-more" id="mc_records"><summary>@lang('medchart.records') ({{ $chart['records']->whereNull('voided_at')->count() }})</summary>
        <div class="table-responsive"><table class="table table-bordered table-condensed" style="background:#fff">
            <thead><tr><th>@lang('lang_v1.time')</th><th>@lang('medchart.col_due')</th><th>@lang('medchart.drug')</th><th>@lang('lang_v1.status')</th><th>@lang('lang_v1.by')</th><th>@lang('medchart.note')</th><th></th></tr></thead>
            <tbody>
            @foreach ($chart['records'] as $r)
                <tr class="{{ $r->voided_at ? 'mc-void' : '' }}" data-rec="{{ $r->id }}">
                    <td class="x" style="white-space:nowrap">{{ $r->administered_at->format('d/m H:i') }}</td><td class="x">{{ $r->due_at ? $r->due_at->format('H:i') : '' }}</td>
                    <td class="x">{{ $r->drug_name }} <span class="mc-mute">{{ collect([$r->dose, $r->route])->filter()->implode(' · ') }}</span></td>
                    <td><span class="label {{ $r->voided_at ? 'label-default' : (['given' => 'label-success', 'refused' => 'label-danger', 'held' => 'label-warning'][$r->status] ?? 'label-default') }}">{{ __('lang_v1.mar_' . $r->status) }}</span>@if ($r->reason)<br><small>{{ __('medchart.r_' . $r->reason) }}</small>@endif</td>
                    <td>{{ trim(optional($r->administeredBy)->user_full_name) }}@if ($r->checkedBy)<br><small>{{ __('medchart.checked_by', ['name' => trim($r->checkedBy->user_full_name)]) }}</small>@endif</td>
                    <td style="white-space:pre-line">{{ $r->voided_at ? __('medchart.voided_by', ['name' => trim(optional($r->voidedBy)->user_full_name), 'why' => $r->void_reason]) : $r->notes }}</td>
                    <td>@if ($a->status === 'active' && $C::mayVoid($r))<button type="button" class="btn btn-xs btn-default" data-mc="void" data-x="{{ json_encode(['adm' => $a->id, 'r' => $r->id, 'name' => $r->drug_name, 'place' => $r->administered_at->format('d/m H:i')], JSON_UNESCAPED_UNICODE) }}">@lang('medchart.void')</button>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </details>
@endif
@if ($a->status === 'active')@include('medicine_chart.partials.windows')@endif
