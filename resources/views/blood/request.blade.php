@extends('layouts.app')
@section('title', __('blood.request_of', ['name' => optional($r->patient)->name]))

@section('content')
@include('theatre.partials.style')
@php
    $B = \App\Utils\BloodBank::class;
    $C = \App\Utils\BloodCare::class;
    $pd = optional($r->patient)->patientDetails;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
    $t = fn ($d) => $d ? $d->format($d->isToday() ? 'H:i' : 'd/m H:i') : '';
    $open = $r->status === 'open';
    $fresh = $r->patient_group && $r->group_at && $r->group_at->gte(now()->subHours($C::TUBE));
    $cells = in_array($r->product, ['whole', 'red'], true);
    $live = $r->issues->whereNotIn('status', ['bad', 'let_go']);
    $reacted = $facts['reacted']->where('request_id', '!=', $r->id);
    $tried = $r->issues->whereIn('status', ['bad', 'let_go']);
    $want = $r->patient_group ? $B::groupsFor($r->product, $r->patient_group) : [];
    $ready = collect($choices)->filter(fn ($x) => in_array($x['fit'], ['same', 'ok'], true));
    $age = optional($pd)->date_of_birth ? \Carbon\Carbon::parse($pd->date_of_birth)->age : null;
    $sit = $r->status === 'cancelled' ? '' : ($r->status === 'done' ? 'ok' : 'run');
@endphp
<section class="content th-page" id="bl_request">
    <div class="th-card">
        <div class="th-bar" style="margin-bottom:6px">
            @if ($B::mayLook())<a href="{{ url('blood-bank') }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('blood.menu')</a>@endif
            @if ($r->admission && auth()->user()->can('admission.view'))<a href="{{ url('admissions/' . $r->admission_id) }}" class="btn btn-default btn-sm"><i class="fas fa-procedures" aria-hidden="true"></i> @lang('blood.the_stay')</a>@endif
            @if ($r->operation && \App\Utils\TheatreSafety::maySee())<a href="{{ url('theatre/' . $r->theatre_booking_id) }}" class="btn btn-default btn-sm"><i class="fas fa-cut" aria-hidden="true"></i> {{ $r->operation->procedure_name }}</a>@endif
            <a href="{{ url('blood-bank/requests/' . $r->id . '/paper/slip') }}" target="_blank" class="btn btn-default btn-sm push"><i class="fas fa-print" aria-hidden="true"></i> @lang('blood.slip')</a>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center">
            <span class="th-big">{{ optional($r->patient)->name }}</span>
            @if ($r->patient_group)<span class="bl-g" style="font-size:20px">{{ $r->patient_group }}</span>@else<span class="bl-g none">@lang('blood.no_group')</span>@endif
            <span class="th-tag {{ $sit }}">{{ __('blood.rs_' . $r->status) }}</span>
            @if ($open && $r->urgency !== 'planned')<span class="th-tag {{ $r->urgency === 'now' ? 'emergency' : 'urgent' }}">{{ __('blood.urg_' . $r->urgency) }}</span>@endif
        </div>
        <div class="mc-mute">{{ collect([optional($pd)->file_number, $age !== null ? __('theatre.p_age', ['n' => $age]) : null, optional($pd)->sex, $r->admission ? optional($r->admission->ward)->name . ($r->admission->bed ? ', ' . __('theatre.bed', ['bed' => $r->admission->bed->bed_number]) : '') : null])->filter()->implode(' · ') }}</div>
        <div style="margin-top:8px;font-size:16px"><b>{{ trans_choice('blood.bags', $r->units, ['n' => $r->units]) }}</b> · {{ __('blood.p_' . $r->product) }}{{ $r->ml ? ' · ' . __('blood.give_ml', ['n' => $r->ml]) : '' }} · {{ __('blood.re_' . $r->reason) }}{{ $r->reason_note ? ': ' . $r->reason_note : '' }}{{ $r->hb ? ' · ' . __('blood.hb_is', ['n' => $r->hb + 0]) : '' }}</div>
        <div class="mc-mute">{{ __('blood.asked_by', ['name' => $name($r->by), 'time' => $t($r->created_at)]) }}{{ $r->urgency === 'planned' ? ' · ' . __('blood.for_day', ['time' => $r->needed_at->format('d/m H:i')]) : '' }} · {{ $r->ref_no }}</div>
        @if ($reacted->isNotEmpty() || $r->before === 'reacted')<div class="th-warn" style="margin:10px 0 0"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ $reacted->isNotEmpty() ? __('blood.reacted_before', ['date' => $reacted->first()->reaction_at->format('d/m/Y')]) : __('blood.bf_reacted') }}</div>@endif
        @if ($r->status === 'cancelled')<div class="th-warn" style="margin:10px 0 0">{{ __('blood.cancelled_by', ['name' => $name($r->closer), 'time' => $t($r->closed_at)]) }}: {{ __('blood.c_' . $r->cancel_reason) }} {{ $r->cancel_note }}</div>@endif
        @if ($open && ($ask || $work))
            <div class="th-bar" style="margin:10px 0 0">
                <button type="button" class="btn btn-default btn-sm" data-th-open="w_units">@lang('blood.change_units')</button>
                <button type="button" class="btn btn-default btn-sm" data-th-open="w_cancel">@lang('blood.cancel_request')</button>
            </div>
        @elseif ($r->status === 'done' && $ask)<div class="th-bar" style="margin:10px 0 0"><a class="btn btn-default btn-sm" href="{{ url('blood-bank/ask?contact_id=' . $r->contact_id) }}">@lang('blood.ask_more')</a></div>@endif
    </div>

    {{-- 1. the group --}}
    @if ($r->status !== 'cancelled' || $r->patient_group)
    <div class="th-card {{ $work && $open && ! $fresh ? 'now' : '' }}" id="bl_group">
        <h3><span class="th-dot {{ $fresh || ($r->patient_group && ! $open) ? 'ok' : ($open ? 'on' : '') }}">{!! $r->patient_group ? '<i class="fas fa-check" aria-hidden="true"></i>' : '1' !!}</span> @lang('blood.step_group')
            @if ($work && $open)<span class="go"><button type="button" class="btn {{ $fresh ? 'btn-default' : 'btn-primary' }}" data-th-open="w_group">{{ __($r->patient_group ? 'blood.group_again' : 'blood.write_group') }}</button></span>@endif</h3>
        @if ($r->patient_group)<p><span class="bl-g">{{ $r->patient_group }}</span> {{ __('blood.found_by', ['name' => $name($r->grouper), 'time' => $t($r->group_at)]) }}@if ($r->group_why)<br><span class="mc-amber">{{ __('blood.was_other', ['why' => $r->group_why]) }}</span>@endif</p>
            @if ($open && ! $fresh)<p class="mc-red" style="font-weight:600">@lang('blood.e_tube_old')</p>@endif
        @else<p class="mc-mute">{{ $facts['group'] ? __('blood.file_says', ['g' => $facts['group']]) : '' }} @lang('blood.group_help')</p>@endif
    </div>
    @endif

    {{-- 2. the bags --}}
    <div class="th-card {{ $work && $open && $fresh && $c['left'] ? 'now' : '' }}" id="bl_bags">
        <h3><span class="th-dot {{ $live->isNotEmpty() && ! $c['left'] ? 'ok' : ($open && ($fresh || $live->isNotEmpty()) ? 'on' : '') }}">{!! $live->isNotEmpty() && ! $c['left'] ? '<i class="fas fa-check" aria-hidden="true"></i>' : '2' !!}</span> @lang('blood.step_bags')
            <span class="th-sub">{{ __('blood.x_of_y', ['n' => $c['kept'] + $c['out'], 'of' => $r->units]) }}</span>
            @if ($work && $open && $c['left'] && ($fresh || $cells))<span class="go">
                @if ($fresh)<button type="button" class="btn btn-primary" data-th-open="w_match">@lang('blood.choose_bag')</button>
                @else<button type="button" class="btn btn-danger" data-th-open="w_match">@lang('blood.no_time')</button>@endif</span>@endif</h3>
        @if ($open && $c['left'] && $r->patient_group && $work && $ready->isEmpty())
            <div class="bl-do" id="bl_none"><b><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> @lang('blood.none_fits')</b>
                <div>{{ __('blood.look_for', ['groups' => implode(', ', $want)]) }}</div>
                <div class="th-bar" style="margin:8px 0 0"><a class="btn btn-default" href="{{ url('blood-bank/donors?ready=1&group=' . urlencode(implode(',', $want))) }}">@lang('blood.call_donors')</a><a class="btn btn-default" href="{{ url('blood-bank/donate?for=' . $r->contact_id) }}">@lang('blood.family_gives')</a><a class="btn btn-default" href="{{ url('blood-bank/receive?for=' . $r->contact_id . '&request=' . $r->id) }}">@lang('blood.came_from')</a></div></div>
        @elseif ($open && $c['left'] && $work && $ready->isNotEmpty())<p class="mc-mute">{{ trans_choice('blood.n_fit', $ready->count(), ['n' => $ready->count()]) }}</p>@endif
        @if ($live->isEmpty() && ! $work)<p class="mc-mute">{{ $open ? __('blood.bank_is_on_it') : '' }}</p>@endif

        @foreach ($live as $i)
            @php $g = $i->bag; $next = $C::nextReading($i); $warn = $i->status === 'running' ? $C::warning($i) : null; @endphp
            <div class="th-q" id="bag{{ $i->id }}" style="margin-top:10px;{{ $warn || $i->reaction_at ? 'border-color:#b42318;' : ($i->status === 'running' ? 'border:2px solid #0e7490;' : '') }}">
                <div style="display:flex;flex-wrap:wrap;gap:4px 10px;align-items:center">
                    <b style="font-size:17px">@if ($work)<a href="{{ url('blood-bank/bags/' . $g->id) }}">{{ $g->number }}</a>@else{{ $g->number }}@endif</b> <span class="bl-g">{{ $g->blood_group }}</span> <span>{{ $g->volume ? $g->volume . ' ml' : '' }}</span>
                    <span class="mc-mute {{ $g->past ? 'mc-red' : '' }}">{{ __('blood.until', ['date' => $g->expires_on->format('d/m/Y')]) }}</span>
                    <span class="th-tag {{ ['held' => 'ok', 'running' => 'run', 'done' => 'ok', 'stopped' => 'r'][$i->status] ?? '' }}" style="margin-left:auto">{{ __('blood.is_' . $i->status) }}</span>
                </div>
                @if ($i->crossmatch === 'none')<div class="mc-red" style="font-weight:700;margin-top:4px"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ __('blood.w_no_match', ['why' => $i->why_anyway]) }}</div>
                @elseif ($i->why_anyway)<div class="mc-amber" style="margin-top:4px">{{ $B::fitsWhy($g->product, $g->blood_group, $r->patient_group) }} {{ __('blood.because', ['why' => $i->why_anyway]) }}</div>@endif
                <ul class="th-ans">
                    <li><span>{{ __($i->crossmatch === 'none' ? 'blood.l_kept' : ($i->crossmatch === 'na' ? 'blood.l_chosen' : 'blood.l_matched'), ['name' => $name($i->matcher)]) }}</span><b>{{ $t($i->matched_at) }}</b></li>
                    @if ($i->out_at)<li><span>{{ __('blood.l_out', ['name' => $i->taken_by, 'by' => $name($i->giver)]) }}@if ($work && $i->fee > 0 && $i->status !== 'back') · <span class="display_currency" data-currency_symbol="true">{{ $i->fee }}</span>{{ $i->reduced ? ' (' . __('blood.family_gave') . ')' : '' }}@endif</span><b>{{ $t($i->out_at) }}</b></li>@endif
                    @if ($i->status === 'back')<li><span>{{ __('blood.l_back', ['why' => $i->back_why]) }} · {{ __('blood.st_' . $g->status) }}</span><b>{{ $t($i->back_at) }}</b></li>@endif
                    @if ($i->started_at)<li><span>{{ __('blood.l_start', ['name' => $name($i->starter), 'second' => $i->second_id ? $name($i->second) : ($i->second_name ?: __('blood.alone'))]) }}{{ $i->start_why ? ' · ' . $i->start_why : '' }}</span><b>{{ $t($i->started_at) }}</b></li>@endif
                    @if ($i->ended_at)<li><span>{{ __($i->status === 'stopped' ? 'blood.l_stopped' : 'blood.l_end', ['name' => $name($i->ender)]) }}{{ $i->ml !== null ? ', ' . $i->ml . ' ml' : '' }}{{ $i->stop_why ? ' · ' . $i->stop_why : '' }}</span><b>{{ $t($i->ended_at) }}</b></li>@endif
                </ul>
                @if ($i->readings->isNotEmpty())
                    <details {{ $i->status === 'running' ? 'open' : '' }}><summary style="cursor:pointer;color:#0e7490;font-weight:600;padding:6px 0">{{ trans_choice('blood.n_signs', $i->readings->count(), ['n' => $i->readings->count()]) }}</summary>
                        <div class="table-responsive"><table class="th-tbl"><tbody>@foreach ($i->readings as $x)<tr><td style="width:90px"><b>{{ $t($x->taken_at) }}</b></td><td>{{ \App\Utils\WardCare::vitalsLine($x) }}</td><td class="mc-mute">{{ $name($x->by) }} @if ($give && $x->recorded_by == auth()->id() && $x->created_at->gt(now()->subDay()) && $i->status === 'running' && ! $loop->first)<button type="button" class="btn btn-link btn-xs" data-th-post="{{ url('blood-bank/readings/' . $x->id . '/remove') }}" data-q="@lang('theatre.reading_remove_q')">@lang('messages.delete')</button>@endif</td></tr>@endforeach</tbody></table></div></details>
                @endif
                @if ($i->reaction_at)
                    <div class="bl-do"><b><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> @lang('blood.reaction') ({{ __('blood.sev_' . $i->severity) }}), {{ $t($i->reaction_at) }}, {{ $name($i->reporter) }}</b>
                        <div>{{ collect((array) $i->signs)->map(fn ($s) => __('blood.s_' . $s))->implode(', ') }}</div>@if ($i->reaction_done)<div style="white-space:pre-line">{{ $i->reaction_done }}</div>@endif
                        @if ($i->finding)<div style="margin-top:6px"><b>@lang('blood.found'):</b> {{ $i->finding }} <span class="mc-mute">({{ $name($i->finder) }}, {{ $t($i->finding_at) }})</span></div>@elseif ($work)<button type="button" class="btn btn-default btn-sm" style="margin-top:6px" data-th-open="w_find{{ $i->id }}">@lang('blood.write_finding')</button>@else<div class="mc-mute">@lang('blood.bank_looks')</div>@endif
                        <b style="display:block;margin-top:8px">@lang('blood.do_title')</b><ol style="list-style:decimal;padding-left:20px">@foreach (range(1, 5) as $n)<li>{{ __('blood.do_' . $n) }}</li>@endforeach</ol></div>
                @elseif ($warn)<div class="bl-do"><b><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ $warn }}</b><div>@lang('blood.warn_do')</div></div>@endif
                @if ($i->status === 'running')
                    <p class="{{ $next->lte(now()) ? 'mc-red' : 'mc-mute' }}" style="margin:6px 0 0;font-weight:600"><i class="fas fa-clock" aria-hidden="true"></i> {{ __('blood.next_signs', ['time' => $next->format('H:i')]) }}@if ($i->started_at->diffInMinutes(now()) >= $C::LONG) · <span class="mc-red">@lang('blood.too_long')</span>@endif</p>
                @endif
                <div class="th-bar" style="margin:10px 0 0">
                    @if ($work && $i->status === 'held')<button type="button" class="btn btn-success" data-th-open="w_out{{ $i->id }}">@lang('blood.give_out')</button><button type="button" class="btn btn-default" data-th-post="{{ url('blood-bank/issues/' . $i->id . '/let-go') }}" data-q="@lang('blood.let_go_q')">@lang('blood.let_go')</button>@endif
                    @if ($give && $i->status === 'out')<button type="button" class="btn btn-success" data-th-open="w_start{{ $i->id }}">@lang('blood.start')</button>@endif
                    @if ($work && $i->status === 'out')<button type="button" class="btn btn-default" data-th-open="w_back{{ $i->id }}">@lang('blood.it_came_back')</button>@endif
                    @if ($give && $i->status === 'running')
                        <button type="button" class="btn btn-primary" data-th-open="w_read{{ $i->id }}">@lang('blood.write_signs')</button><button type="button" class="btn btn-success" data-th-open="w_end{{ $i->id }}">@lang('blood.end')</button>
                    @endif
                    @if (($give || $work) && $i->started_at && (! $i->ended_at || $i->ended_at->gt(now()->subDays(14))))<button type="button" class="btn {{ $i->status === 'running' ? 'btn-danger' : 'btn-default' }}" data-th-open="w_react{{ $i->id }}">{{ __($i->reaction_at ? 'blood.more_reaction' : 'blood.a_reaction') }}</button>@endif
                </div>
            </div>
        @endforeach
        @if ($tried->isNotEmpty())<details class="mc-more" style="margin:8px 0 0"><summary>{{ trans_choice('blood.n_tried', $tried->count(), ['n' => $tried->count()]) }}</summary>@foreach ($tried as $i)<div class="mc-mute" style="padding:3px 0">{{ $i->bag->number }} ({{ $i->bag->blood_group }}) · {{ __('blood.is_' . $i->status) }} · {{ $t($i->back_at ?: $i->matched_at) }} · {{ $name($i->status === 'bad' ? $i->matcher : $i->returner) }}</div>@endforeach</details>@endif
    </div>
    @if ($live->whereIn('status', ['out', 'running'])->isNotEmpty())<p class="no-print"><a href="{{ url('blood-bank/requests/' . $r->id . '/paper/sheet') }}" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('blood.sheet')</a> <span class="mc-mute">@lang('blood.sheet_h')</span></p>@endif
    @if ($facts['past']->where('request_id', '!=', $r->id)->isNotEmpty())<div class="th-card"><h3>@lang('blood.earlier')</h3>@foreach ($facts['past']->where('request_id', '!=', $r->id)->take(5) as $i)<div style="padding:4px 0"><a href="{{ url('blood-bank/requests/' . $i->request_id) }}">{{ $i->started_at->format('d/m/Y') }}</a> · {{ __('blood.p_' . $i->bag->product) }} {{ $i->bag->blood_group }} @if ($i->reaction_at)<b class="mc-red">· @lang('blood.reaction')</b>@endif</div>@endforeach</div>@endif
</section>

@include('blood.partials.request_windows')
@include('blood.partials.js')
@endsection

@section('javascript')
<script>setInterval(function () { if (! document.hidden && ! document.querySelector('.modal.in')) { location.reload(); } }, 120000);</script>
@endsection
