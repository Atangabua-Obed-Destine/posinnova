@extends('layouts.app')
@section('title', __('sterile.title'))

@section('content')
@include('theatre.partials.style')
@php
    $C = \App\Utils\SterileCare::class;
    $work = $C::mayWork();
    $keep = $C::mayKeep();
    $none = $sets->isEmpty();
    $all = $sets->flatten(1);
    $todo = $all->filter(fn ($s) => ! in_array($C::state($s->last), ['ready', 'in'], true))->sortBy(fn ($s) => array_search($C::state($s->last), ['bad', 'used', 'spoiled', 'expired', 'new'], true))->values();
    $good = ($sets['ready'] ?? collect())->sortBy(fn ($s) => $s->last->expires_on->toDateString())->values();
    $t = fn ($d) => $d ? $d->format($d->isToday() ? 'H:i' : 'd/m/Y H:i') : '';
    $who = fn ($u) => trim((string) optional($u)->user_full_name);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('sterile.title') <small>@lang('sterile.sub')</small></h1></section>
<section class="content th-page" id="st_board">
    @if (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'instruments'])@endif
    <div class="th-bar">
        @if ($work && ! $none && $machines->where('is_active', true)->isNotEmpty())<a href="{{ url('theatre/instruments/new') }}" class="btn btn-success" id="st_new"><i class="fas fa-fire" aria-hidden="true"></i> @lang('sterile.new_load')</a>@endif
        @if ($keep)<a href="{{ url('theatre/instruments/lists') }}" class="btn btn-default" id="st_lists"><i class="fas fa-list" aria-hidden="true"></i> @lang('sterile.lists')</a>@endif
        @if ($fig['n'])<span class="mc-mute">{{ collect([trans_choice('sterile.fig_n', $fig['n'], ['n' => $fig['n']]), $fig['bad'] ? trans_choice('sterile.fig_bad', $fig['bad'], ['n' => $fig['bad']]) : null, $fig['none'] ? trans_choice('sterile.fig_none', $fig['none'], ['n' => $fig['none']]) : null])->filter()->implode(' · ') }}</span>@endif
    </div>

    @if ($none || $machines->isEmpty())
        <div class="th-card" id="st_start"><h3>@lang('sterile.start')</h3><p>@lang('sterile.start_h')</p>@if ($keep)<p><a class="btn btn-primary" href="{{ url('theatre/instruments/lists') }}">@lang('sterile.start_go')</a></p>@else<p class="mc-mute">@lang('sterile.start_ask')</p>@endif</div>
    @endif

    {{-- a sterilisation that failed: the patients --}}
    @if ($check->isNotEmpty())
        <div class="mc-hd mc-red" id="st_check"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> @lang('sterile.g_check') ({{ $check->count() }})</div><p class="mc-mute">@lang('sterile.g_check_h')</p>
        @foreach ($check as $key => $packs)
            @php
                $p = $packs->first();
                $b = $p->booking;
                $c = $b ? $b->patient : $p->patient;
                $pd = optional($c)->patientDetails;
                $label = ($c ? $c->name : $p->used_for);
                $wa = $c && ! optional($pd)->deceased_at ? \App\Utils\ClinicAppointments::whatsappLink($bid, $c->mobile, __('sterile.wa_come', ['patient' => $c->name, 'hospital' => session('business.name')], optional($pd)->whatsapp_language ?: app()->getLocale())) : null;
            @endphp
            <div class="th-row st-row emergency" id="chk{{ $key }}"><div><b>@if ($c && auth()->user()->can('patient.view'))<a href="{{ url('patients/' . $c->id) }}">{{ $c->name }}</a>@else{{ $label }}@endif</b> <span class="mc-mute">{{ optional($pd)->file_number }}</span>
                    @if ($c && $c->mobile)<a href="tel:{{ preg_replace('/[^\d+]/', '', $c->mobile) }}">{{ $c->mobile }}</a>@endif @if (optional($pd)->deceased_at)<span class="th-tag">@lang('tissue.dead')</span>@endif</div>
                @if ($b)<div class="th-op"><a href="{{ url('theatre/' . $b->id) }}">{{ $b->done_name ?: $b->procedure_name }}</a></div>@elseif ($c)<div class="th-op">{{ $p->used_for }}</div>@endif
                <div class="mc-mute">{{ $p->used_at->format('d/m/Y') }}{{ $b && $b->surgeon ? ' · ' . $who($b->surgeon) : '' }}</div>
                <div>{{ $packs->map(fn ($x) => optional($x->set)->name . ' (' . $x->batch->ref_no . ', ' . mb_strtolower(__('sterile.f_' . $x->batch->fail_reason)) . ($x->batch->fail_note ? ': ' . $x->batch->fail_note : '') . ')')->implode(' · ') }}</div>
                <div class="acts">@if ($C::mayCheck())<button type="button" class="btn btn-success st-w" data-th-open="st_checked" data-url="{{ url('theatre/instruments/packs/' . $p->id . '/check') }}" data-who="{{ $label }}"><i class="fas fa-check" aria-hidden="true"></i> @lang('sterile.do_check')</button>@endif
                    @if ($wa)<a class="btn btn-default" target="_blank" rel="noopener" href="{{ $wa }}"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#15803d"></i> @lang('sterile.do_come')</a>@endif</div></div>
        @endforeach
    @endif

    {{-- the next operations --}}
    @if ($needs)
        <div class="mc-hd" id="st_needs"><i class="fas fa-clock" aria-hidden="true"></i> @lang('sterile.g_needs') ({{ count($needs) }})</div>
        @foreach ($needs as [$b, $miss])
            <a class="th-row urgent" style="border-left-color:#b54708" href="{{ url('theatre/' . $b->id) }}"><div class="h">{{ $b->scheduled_at->format('H:i') }}@unless ($b->scheduled_at->isToday())<div class="mc-mute" style="font-size:12.5px;font-weight:600">{{ $b->scheduled_at->isTomorrow() ? __('sterile.tomorrow') : $b->scheduled_at->format('d/m') }}</div>@endunless</div>
                <div class="m"><div class="th-op">{{ $b->procedure_name }}</div><div class="mc-mute">{{ optional($b->patient)->name }}</div><div class="mc-red" style="font-weight:600">{{ __('sterile.not_ready', ['sets' => implode(', ', $miss)]) }}</div></div></a>
        @endforeach
    @endif

    {{-- in a machine --}}
    @if ($running->isNotEmpty())
        <div class="mc-hd" id="st_running"><i class="fas fa-fire" aria-hidden="true"></i> @lang('sterile.g_running') ({{ $running->count() }})</div>
        @foreach ($running as $l)
            @php $late = $C::late($l); $end = $C::endsAt($l); $away = optional($l->machine)->kind === 'away'; @endphp
            <div class="th-row st-row {{ $late ? 'emergency' : 'run' }}" id="ld{{ $l->id }}"><div class="th-op">{{ optional($l->machine)->name }} <span class="th-sub">{{ $l->ref_no }}</span></div>
                <div>{{ $l->packs->map(fn ($p) => optional($p->set)->name)->implode(', ') }}</div>
                <div class="{{ $late ? 'mc-red' : ($end->isPast() ? 'mc-green' : '') }}" style="font-weight:600">{{ $away ? __('sterile.sent_since', ['time' => $t($l->started_at)]) : ($end->isPast() ? __('sterile.done_since', ['time' => $t($end)]) : __('sterile.until', ['time' => $t($end)])) }}</div>
                <div class="mc-mute">{{ collect([$l->temp ? $l->temp . ' °C' : null, $l->minutes ? $l->minutes . ' min' : null, __('theatre.by_at', ['name' => $who($l->starter), 'time' => $t($l->started_at)]), $l->note])->filter()->implode(' · ') }}</div>
                <div class="acts">@if ($work)<button type="button" class="btn {{ $end->isPast() ? 'btn-success' : 'btn-default' }} st-w" data-th-open="st_finish" data-url="{{ url('theatre/instruments/loads/' . $l->id . '/finish') }}" data-who="{{ optional($l->machine)->name . ' · ' . $l->ref_no }}" data-bath="{{ optional($l->machine)->kind === 'chemical' ? 1 : '' }}"><i class="fas fa-check" aria-hidden="true"></i> {{ __($away ? 'sterile.do_back' : 'sterile.do_finish') }}</button>@endif
                    <a class="btn btn-default" target="_blank" href="{{ url('theatre/instruments/loads/' . $l->id . '/labels') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('sterile.labels')</a>
                    @if ($work)<button type="button" class="btn btn-default" data-th-post="{{ url('theatre/instruments/loads/' . $l->id . '/drop') }}" data-q="{{ __('sterile.drop_q', ['ref' => $l->ref_no]) }}">@lang('sterile.do_drop')</button>@endif</div></div>
        @endforeach
    @endif

    {{-- the sets --}}
    @if ($todo->isNotEmpty())
        <div class="mc-hd" id="st_todo"><i class="fas fa-sync" aria-hidden="true"></i> @lang('sterile.g_todo') ({{ $todo->count() }})</div>
        @foreach ($todo as $s)@php $st = $C::state($s->last); @endphp
            <div class="th-row st-row {{ $st === 'bad' ? 'emergency' : '' }}" id="set{{ $s->id }}"><div class="th-op"><a href="{{ url('theatre/instruments/sets/' . $s->id) }}">{{ $s->name }}</a></div><div class="{{ in_array($st, ['bad', 'expired'], true) ? 'mc-red' : 'mc-mute' }}">{{ $C::line($s) }}</div>
                @if ($s->last && $s->last->found_note)<div class="mc-amber">{{ __('sterile.pieces_n', ['found' => $s->last->found, 'n' => $s->pieces]) }}: {{ $s->last->found_note }}</div>@endif
                <div class="acts">@if ($work && $st === 'expired')<button type="button" class="btn btn-default st-w" data-th-open="st_open" data-url="{{ url('theatre/instruments/sets/' . $s->id . '/open') }}" data-who="{{ $s->name }}">@lang('sterile.do_open')</button>@endif
                    @if ($work && $st === 'used' && $s->last->used_at->gt(now()->subDays(7)) && ! $s->last->checked_at)<button type="button" class="btn btn-default" data-th-post="{{ url('theatre/instruments/packs/' . $s->last->id . '/not-opened') }}" data-q="{{ __('sterile.not_opened_q', ['set' => $s->name]) }}">@lang('sterile.do_not_opened')</button>@endif</div></div>
        @endforeach
    @endif
    @if ($good->isNotEmpty())
        <div class="mc-hd" id="st_ready"><i class="fas fa-check-circle" aria-hidden="true"></i> @lang('sterile.g_ready') ({{ $good->count() }})</div>
        @foreach ($good as $s)@php $soon = $s->last->expires_on->lte(today()->addDays(2)); @endphp
            <div class="th-row st-row ok" id="set{{ $s->id }}"><div class="th-op"><a href="{{ url('theatre/instruments/sets/' . $s->id) }}">{{ $s->name }}</a> <span class="th-sub">{{ $s->last->batch->ref_no }}</span></div><div class="{{ $soon ? 'mc-amber' : 'mc-green' }}" style="font-weight:600">{{ $C::line($s) }}</div>
                @if ($s->last->batch->strip === 'none')<div class="mc-amber">@lang('sterile.no_proof')</div>@endif
                @if ($s->last->found_note)<div class="mc-amber">{{ __('sterile.pieces_n', ['found' => $s->last->found, 'n' => $s->pieces]) }}: {{ $s->last->found_note }}</div>@endif
                @if ($work)<div class="acts"><button type="button" class="btn btn-default st-w" data-th-open="st_open" data-url="{{ url('theatre/instruments/sets/' . $s->id . '/open') }}" data-who="{{ $s->name }}">@lang('sterile.do_open')</button>
                    <button type="button" class="btn btn-default st-w" data-th-open="st_spoil" data-url="{{ url('theatre/instruments/sets/' . $s->id . '/spoil') }}" data-who="{{ $s->name }}">@lang('sterile.do_spoil')</button></div>@endif</div>
        @endforeach
    @endif

    @if ($unsaid->isNotEmpty())
        <details class="th-card" style="margin-top:14px" id="st_unsaid"><summary>@lang('sterile.g_unsaid') ({{ $unsaid->count() }})</summary><p class="mc-mute">@lang('sterile.g_unsaid_h')</p>@foreach ($unsaid as $b)<div style="margin-top:8px"><a href="{{ url('theatre/' . $b->id) }}#th_sterile">{{ $b->done_name ?: $b->procedure_name }}</a>, {{ optional($b->patient)->name }} <span class="mc-mute">{{ $b->started_at->format('d/m H:i') }}</span></div>@endforeach</details>
    @endif

    @if ($loads->isNotEmpty())
        <details class="th-card" style="margin-top:14px" id="st_loads"><summary>@lang('sterile.g_loads') ({{ $loads->count() }})</summary>
            @foreach ($loads as $l)@php $bad = (bool) $l->failed_at; @endphp
                <div class="th-row st-row {{ $bad ? 'emergency' : 'ok' }}" style="margin-top:10px" id="ld{{ $l->id }}"><div class="th-op">{{ $l->ref_no }} <span class="th-sub">{{ optional($l->machine)->name }}</span></div>
                    <div class="{{ $bad ? 'mc-red' : 'mc-green' }}" style="font-weight:600">{{ $bad ? __('sterile.failed', ['why' => __('sterile.f_' . $l->fail_reason)]) . ($l->fail_note ? ': ' . $l->fail_note : '') : __($l->strip === 'none' ? 'sterile.no_proof' : 'sterile.proved') }}</div>
                    <div class="mc-mute">{{ collect([$l->temp ? $l->temp . ' °C' : null, $l->minutes ? $l->minutes . ' min' : null, $l->started_at->format('d/m/Y H:i') . ($l->done_at ? ' – ' . $l->done_at->format('H:i') : ''), $who($l->starter), $l->done_by && $l->done_by !== $l->started_by ? $who($l->finisher) : null, $l->why_anyway, $l->note])->filter()->implode(' · ') }}</div>
                    <ul style="margin:6px 0 0;padding-left:18px">@foreach ($l->packs as $p)<li>{{ optional($p->set)->name }}@if ($p->used_at) <span class="mc-mute">→ {{ $C::usedFor($p) }}, {{ $p->used_at->format('d/m') }}</span>@endif</li>@endforeach</ul>
                    @if ($work)<div class="acts">@if ($C::finishable($l))<button type="button" class="btn btn-default st-w" data-th-open="st_finish" data-url="{{ url('theatre/instruments/loads/' . $l->id . '/finish') }}" data-who="{{ optional($l->machine)->name . ' · ' . $l->ref_no }}" data-bath="{{ optional($l->machine)->kind === 'chemical' ? 1 : '' }}" data-v="{{ json_encode(['end' => $l->fail_reason === 'stopped' ? 'stopped' : 'ok', 'strip' => $l->strip, 'dry' => $l->dry === null ? null : ($l->dry ? 'yes' : 'no'), 'note' => $l->fail_note]) }}">@lang('theatre.do_fix')</button>@endif
                        @if (! $bad)<a class="btn btn-default" target="_blank" href="{{ url('theatre/instruments/loads/' . $l->id . '/labels') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('sterile.labels')</a>
                            <button type="button" class="btn btn-default st-w" data-th-open="st_fail" data-url="{{ url('theatre/instruments/loads/' . $l->id . '/fail') }}" data-who="{{ optional($l->machine)->name . ' · ' . $l->ref_no . ' · ' . $l->started_at->format('d/m/Y') }}" data-max="{{ $l->started_at->toDateString() }}">@lang('sterile.do_fail')</button>
                        @elseif ($C::restorable($l))<button type="button" class="btn btn-default" data-th-post="{{ url('theatre/instruments/loads/' . $l->id . '/restore') }}" data-q="{{ __('sterile.restore_q', ['ref' => $l->ref_no]) }}">@lang('sterile.do_restore')</button>@endif</div>@endif</div>
            @endforeach</details>
    @endif

    @if (\App\Utils\TheatreCosts::mayManage())
        <div class="th-card" style="margin-top:18px"><h3><i class="fas fa-cog" aria-hidden="true"></i> @lang('oppre.habits') <span class="go"><button type="button" class="btn btn-default btn-sm" data-th-show="st_set">@lang('messages.edit')</button></span></h3>
            <p class="mc-mute">{{ trans_choice('sterile.days_is', $C::days($bid), ['n' => $C::days($bid)]) }}</p>
            <form class="th-form" id="st_set" data-url="{{ url('theatre/instruments/settings') }}" style="display:none;margin-top:12px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                <div class="form-group" data-f="sterile_days"><label for="sterile_days">@lang('sterile.days_q')</label><input type="text" inputmode="numeric" name="sterile_days" id="sterile_days" class="form-control" style="max-width:120px" maxlength="3" value="{{ $C::days($bid) }}"><p class="help-block">@lang('sterile.days_h')</p><div class="err" role="alert"></div></div>
                <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button></form></div>
    @endif
</section>
@include('theatre.instruments.windows')
@include('theatre.partials.js')
@endsection
