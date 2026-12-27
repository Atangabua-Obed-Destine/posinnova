@extends('layouts.app')
@section('title', __('labour.chart') . ' · ' . optional($w->mother)->name)

@section('content')
@include('maternity.labour.partials.style')
@php
    $P = \App\Utils\Partograph::class;
    $m = $w->mother;
    $pd = optional($m)->patientDetails;
    $start = $P::activeStart($live);
    $last = $live->last();
    $now = array_merge(array_values($last ? $P::signs($last, $start) : []), array_values($P::timers($w, $live)));
    $due = $P::due($w, $live);
    $cx = $live->filter(fn ($c) => $c->dilatation !== null)->last();
    $place = $P::place($cx, $start);
    $alg = \App\Utils\ClinicAllergies::summary($pd);
    $rec = $P::mayRecord(auth()->user());
    $open = $w->status === 'open';
    $age = optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : null;
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ optional($m)->name }}
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('labour.chart') · {{ $w->ref_no }}</small>
    </h1>
</section>
<section class="content">
    <div class="lb-card {{ collect($now)->contains(fn ($s) => $s['level'] === 'danger') ? 'danger' : ($now ? 'warn' : '') }}" id="lbr_head">
        <p class="lb-meta">
            {{ collect([
                $age !== null ? __('vchecks.paper_age', ['n' => $age]) : null,
                optional($pd)->file_number,
                $w->gravida || $w->para !== null ? __('labour.g_p', ['g' => $w->gravida ?? '?', 'p' => $w->para ?? '?']) : null,
                $w->gest_weeks ? __('labour.weeks', ['n' => $w->gest_weeks]) : null,
            ])->filter()->implode(' · ') }}
        </p>
        <p class="lb-meta">
            {{ collect([
                __('labour.f_started_at') . ' ' . $w->started_at->format('d/m H:i'),
                $w->membranes_at ? __('labour.waters_broken', ['time' => $w->membranes_at->format('d/m H:i')]) : __('labour.waters_intact'),
                __('labour.doctor', ['name' => $w->doctor ? trim($w->doctor->user_full_name) : __('labour.doctor_any')]),
            ])->implode(' · ') }}
        </p>
        @if ($w->risks)<p class="lb-meta"><b>{{ __('labour.risks', ['what' => $w->risks]) }}</b></p>@endif
        @if ($alg['list'])
            <p class="lb-bad"><i class="fa fa-exclamation-circle"></i> {{ __('medchart.paper_allergy', ['list' => implode(', ', $alg['list'])]) }}</p>
        @endif
        @if (! $open)
            <p><span class="lb-place">@lang('labour.status_' . $w->status)</span>
                {{ collect([optional($w->ended_at)->format('d/m/Y H:i'), trim(optional($w->endedBy)->user_full_name)])->filter()->implode(' · ') }}
                @if ($w->end_reason) — {{ $w->end_reason }}@endif
                @if ($w->delivery) · <a href="{{ url('deliveries/' . $w->delivery->id) }}">@lang('labour.see_birth')</a>
                    @if (\App\Utils\Postnatal::on($w->business_id)) · <a href="{{ url('postnatal/' . $w->delivery->id) }}" id="lbr_pnc_link">@lang('postnatal.care_after')</a>@endif
                @endif
            </p>
        @endif
        @include('maternity.caesarean.on_labour')
        @if ($cx)
            <p class="lb-meta"><b>{{ __('labour.cervix_v', ['cm' => $P::cm($cx->dilatation)]) }}</b> ({{ $cx->observed_at->format('H:i') }})
                @if ($place)<span class="lb-place {{ $place }}">@lang('labour.place_' . $place)</span>@endif</p>
        @endif
        @if ($now && $open)
            <ul class="lb-signs" id="lbr_now">
                @foreach ($now as $s)<li class="{{ $s['level'] }}"><i class="fa fa-exclamation-triangle"></i> {{ $s['text'] }}</li>@endforeach
            </ul>
        @endif
        @if ($due)
            <span class="lb-due {{ $due['state'] }}" id="lbr_due">
                @if ($due['state'] === 'late'){{ __('labour.due_late', ['min' => $due['min']]) }}@elseif ($due['state'] === 'now')@lang('labour.due_now')@else{{ __('labour.due_later', ['time' => $due['at']->format('H:i'), 'min' => $due['min']]) }}@endif
            </span>
            @if ($due['ve'])
                <span class="lb-due {{ $due['ve']['state'] }}">@if ($due['ve']['state'] === 'late'){{ __('labour.ve_late', ['min' => $due['ve']['min']]) }}@elseif ($due['ve']['state'] === 'now')@lang('labour.ve_now')@else{{ __('labour.ve_later', ['time' => $due['ve']['at']->format('H:i')]) }}@endif</span>
            @endif
        @endif
        <div class="lb-btns">
            @if ($open && $rec)
                <a class="btn btn-primary" id="lbr_check_btn" href="{{ url('labour/' . $w->id . '/check') }}"><i class="fa fa-pencil-alt"></i> @lang('labour.record_check')</a>
                <a class="btn btn-success" id="lbr_birth_btn" href="{{ url('deliveries/create') . '?' . http_build_query(['contact_id' => $w->contact_id, 'antenatal_record_id' => $w->antenatal_record_id, 'labour_watch_id' => $w->id] + (($cs_op = \App\Utils\CaesareanCare::operation($w)) ? ['theatre_booking_id' => $cs_op->id] : [])) }}"><i class="fa fa-baby"></i> @lang('labour.record_birth')</a>
                @if (\App\Utils\CaesareanCare::on($w->business_id) && ! $cs_op && ! \App\Utils\CaesareanCare::live($w->business_id, $w->contact_id))
                    <a class="btn btn-danger" id="lbr_cs_btn" href="{{ url('caesareans/new') . '?labour_watch_id=' . $w->id }}"><i class="fa fa-procedures"></i> @lang('caesar.need')</a>
                @endif
            @endif
            <a class="btn btn-default" id="lbr_print_btn" href="{{ url('labour/' . $w->id . '/print') }}" target="_blank"><i class="fa fa-print"></i> @lang('labour.print')</a>
            <a class="btn btn-default" href="{{ url('labour') }}"><i class="fa fa-arrow-left"></i> @lang('labour.title')</a>
        </div>
    </div>

    <h4>@lang('labour.chart')</h4>
    <p class="text-muted small">@lang('labour.chart_help') @lang('labour.ctx_key')</p>
    <div class="lb-graph" id="lbr_graph">@include('maternity.labour.partials.graph', ['paper' => false])</div>

    <h4 style="margin-top:18px" id="lbr_checks">@lang('labour.checks')</h4>
    @include('maternity.labour.partials.table', ['checks' => $checks, 'newest' => true, 'strike' => $open && $rec])

    @if ($open && $rec)
        <details class="lb-sec" id="lbr_end" style="margin-top:18px" @if (old('how')) open @endif>
            <summary style="cursor:pointer;font-weight:700;padding:4px 0 10px">@lang('labour.end')</summary>
            <p class="text-muted">@lang('labour.end_help')</p>
            <form method="POST" action="{{ url('labour/' . $w->id . '/end') }}" id="lbr_end_form">
                @csrf
                <div class="lb-chips" role="radiogroup" style="margin-bottom:10px">
                    <label class="lb-chip"><input type="radio" name="how" value="referred" @if (old('how') === 'referred') checked @endif><span>@lang('labour.end_referred')</span></label>
                    <label class="lb-chip"><input type="radio" name="how" value="closed" @if (old('how') === 'closed') checked @endif><span>@lang('labour.end_closed')</span></label>
                </div>
                <div class="form-group">
                    <label for="lbr_end_reason">@lang('labour.end_reason')</label>
                    <input type="text" class="form-control" id="lbr_end_reason" name="end_reason" maxlength="255" value="{{ old('end_reason') }}">
                </div>
                <button type="submit" class="btn btn-warning" id="lbr_end_go">@lang('labour.end_go')</button>
            </form>
        </details>
    @endif
</section>
@endsection
