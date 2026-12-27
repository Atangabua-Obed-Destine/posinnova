@extends('layouts.app')
@section('title', __('labour.title'))

@section('content')
@include('maternity.labour.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('labour.title')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('labour.sub')</small>
    </h1>
</section>
<section class="content" id="lbr_board">
    @if (\App\Utils\Partograph::mayRecord(auth()->user()))
        <p><a class="btn btn-primary btn-lg" href="{{ url('labour/create') }}" id="lbr_start"><i class="fa fa-plus"></i> @lang('labour.start')</a>
            @if (\App\Utils\NewbornResus::on((int) session('user.business_id')))<a class="btn btn-default btn-lg" href="{{ url('newborn-resus') }}" id="lbr_resus_list"><i class="fa fa-baby"></i> @lang('resus.menu')</a>@endif</p>
    @endif
    @if (\App\Utils\CaesareanCare::on((int) session('user.business_id')) && \App\Utils\CaesareanCare::maySee())<p><a class="btn btn-default" href="{{ url('caesareans') }}" id="lbr_cs_list"><i class="fa fa-procedures"></i> @lang('caesar.title')</a></p>@endif
    <p class="text-muted">@lang('labour.board_hint')</p>

    @forelse ($board as $b)
        @php
            $m = $b->w->mother;
            $pd = optional($m)->patientDetails;
            $d = $b->due;
        @endphp
        <div class="lb-card {{ $b->level }}" data-watch="{{ $b->w->id }}">
            <h3><a href="{{ url('labour/' . $b->w->id) }}">{{ optional($m)->name }}</a>
                <small>{{ $b->w->ref_no }}</small></h3>
            <p class="lb-meta">
                {{ collect([
                    $b->w->gravida || $b->w->para !== null ? __('labour.g_p', ['g' => $b->w->gravida ?? '?', 'p' => $b->w->para ?? '?']) : null,
                    $b->w->gest_weeks ? __('labour.weeks', ['n' => $b->w->gest_weeks]) : null,
                    __('labour.in_labour', ['h' => $b->hours]),
                    $b->w->membranes_at ? __('labour.waters_broken', ['time' => $b->w->membranes_at->format('d/m H:i')]) : null,
                ])->filter()->implode(' · ') }}
            </p>
            <p class="lb-meta">
                @if ($b->cx)
                    <b>{{ __('labour.cervix_v', ['cm' => \App\Utils\Partograph::cm($b->cx->dilatation)]) }}</b> ({{ $b->cx->observed_at->format('H:i') }})
                    @if ($b->place)<span class="lb-place {{ $b->place }}">@lang('labour.place_' . $b->place)</span>@endif
                @endif
                @if ($b->fhr) · @lang('labour.ax_fhr') <b>{{ $b->fhr->fhr }}</b> ({{ $b->fhr->observed_at->format('H:i') }})@endif
                @if ($b->w->doctor) · {{ __('labour.doctor', ['name' => trim($b->w->doctor->user_full_name)]) }}@endif
            </p>
            @include('maternity.caesarean.on_labour', ['w' => $b->w, 'short' => true])
            @if ($b->signs)
                <ul class="lb-signs">
                    @foreach ($b->signs as $s)<li class="{{ $s['level'] }}"><i class="fa fa-exclamation-triangle"></i> {{ $s['text'] }}</li>@endforeach
                </ul>
            @endif
            @if ($d)
                <div>
                    <span class="lb-due {{ $d['state'] }}">
                        @if ($d['state'] === 'late'){{ __('labour.due_late', ['min' => $d['min']]) }}@elseif ($d['state'] === 'now')@lang('labour.due_now')@else{{ __('labour.due_later', ['time' => $d['at']->format('H:i'), 'min' => $d['min']]) }}@endif
                    </span>
                    @if ($d['ve'] && $d['ve']['state'] !== 'later')
                        <span class="lb-due {{ $d['ve']['state'] }}">@if ($d['ve']['state'] === 'late'){{ __('labour.ve_late', ['min' => $d['ve']['min']]) }}@else @lang('labour.ve_now')@endif</span>
                    @endif
                </div>
            @endif
            <div class="lb-btns">
                @if (\App\Utils\Partograph::mayRecord(auth()->user()))
                    <a class="btn btn-primary lb-check" href="{{ url('labour/' . $b->w->id . '/check?return=board') }}"><i class="fa fa-pencil-alt"></i> @lang('labour.record_check')</a>
                @endif
                <a class="btn btn-default" href="{{ url('labour/' . $b->w->id) }}"><i class="fa fa-chart-line"></i> @lang('labour.open_chart')</a>
                @if (\App\Utils\NewbornResus::on($b->w->business_id) && \App\Utils\NewbornResus::mayRecord(auth()->user()))
                    <a class="btn btn-danger lb-resus" href="{{ url('newborn-resus/create?mother=' . $b->w->contact_id) }}"><i class="fa fa-baby"></i> @lang('labour.baby_not_breathing')</a>
                @endif
            </div>
        </div>
    @empty
        <div class="lb-card"><p class="lb-meta" id="lbr_none">@lang('labour.none_open')</p></div>
    @endforelse

    @if ($wards->isNotEmpty())
        <details class="lb-sec" id="lbr_settings" style="margin-top:22px">
            <summary style="cursor:pointer;font-weight:700;padding:4px 0 10px">@lang('labour.settings')</summary>
            <form method="POST" action="{{ url('labour/settings') }}">
                @csrf
                <div class="form-group">
                    <label for="lbr_ward">@lang('labour.cupboard')</label>
                    <select name="labour_ward_id" id="lbr_ward" class="form-control" style="max-width:360px">
                        <option value="">@lang('labour.cupboard_none')</option>
                        @foreach ($wards as $wd)<option value="{{ $wd->id }}" @if ($cupboard === $wd->id) selected @endif>{{ $wd->name }}</option>@endforeach
                    </select>
                    <p class="help-block">@lang('labour.cupboard_help')</p>
                </div>
                <button type="submit" class="btn btn-primary" id="lbr_settings_save">@lang('messages.save')</button>
            </form>
        </details>
    @endif

    @if ($recent->count())
        <h4 style="margin-top:22px">@lang('labour.recent')</h4>
        <div class="table-responsive"><table class="table table-condensed lb-tbl">
            @foreach ($recent as $r)
                <tr>
                    <td><a href="{{ url('labour/' . $r->id) }}">{{ optional($r->mother)->name }}</a> <small class="text-muted">{{ $r->ref_no }}</small></td>
                    <td>@lang('labour.status_' . $r->status)</td>
                    <td>{{ optional($r->ended_at)->format('d/m H:i') }}</td>
                    <td>@if ($r->delivery)<a href="{{ url('deliveries/' . $r->delivery->id) }}">@lang('labour.see_birth')</a>@else{{ $r->end_reason }}@endif</td>
                </tr>
            @endforeach
        </table></div>
    @endif
</section>
@endsection
