@extends('layouts.app')
@section('title', __('opcost.tab'))

@section('content')
@include('theatre.partials.style')
@php
    $C = \App\Utils\TheatreCosts::class;
    $set = fn ($k) => \App\Utils\ClinicSettings::get($bid, $k);
    $row = fn ($b) => ['b' => $b, 'd' => $C::deposit($b)];
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('opcost.tab') <small>@lang('opcost.sub')</small></h1></section>
<section class="content th-page" id="oc_board">
    @if (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'money'])@endif

    @if ($r['held']->isNotEmpty())
        <div class="mc-hd"><i class="fas fa-hand-holding-usd mc-amber" aria-hidden="true"></i> @lang('opcost.held_t') ({{ $r['held']->count() }})</div><p class="mc-mute">@lang('opcost.held_t_h')</p>
        @foreach ($r['held'] as $b)<a class="th-row emergency" href="{{ url('theatre/' . $b->id . '/costs') }}"><div class="m"><div class="th-op">{{ optional($b->patient)->name }}</div><div class="mc-mute">{{ $b->procedure_name }} · {{ $b->scheduled_at->format('d/m/Y') }} · {{ __('lang_v1.theatre_status_' . $b->status) }}</div></div><div class="x"><b class="mc-amber">{{ $C::money($C::held($b)) }}</b></div></a>@endforeach
    @endif
    @if ($r['blank']->isNotEmpty())
        <div class="mc-hd"><i class="fas fa-box-open mc-amber" aria-hidden="true"></i> @lang('opcost.blank_t') ({{ $r['blank']->count() }})</div>
        @foreach ($r['blank'] as $b)<a class="th-row" href="{{ url('theatre/' . $b->id . '/costs') }}#oc_used"><div class="m"><div class="th-op">{{ optional($b->patient)->name }}</div><div class="mc-mute">{{ $b->procedure_name }} · {{ $b->ended_at->format('d/m/Y H:i') }}</div></div><div class="x"><span class="btn btn-default btn-sm">@lang('opcost.used_write')</span></div></a>@endforeach
    @endif

    <div class="mc-hd"><i class="fas fa-calendar-alt" aria-hidden="true"></i> @lang('opcost.next') ({{ $r['next']->count() }})</div>
    @forelse ($r['next'] as $b)
        @php $d = $C::deposit($b); $e = $b->estimates->first(); @endphp
        <a class="th-row {{ $b->urgency === 'emergency' ? 'emergency' : (in_array($d['state'], ['ok', 'agreed'], true) ? 'ok' : '') }}" href="{{ url('theatre/' . $b->id . '/costs') }}">
            <div class="h" style="font-size:16px">{{ $b->scheduled_at->format('d/m') }}<small style="display:block;font-weight:600;font-size:13px">{{ $b->scheduled_at->format('H:i') }}</small></div>
            <div class="m"><div class="th-op">{{ optional($b->patient)->name }} <span class="th-sub">{{ optional(optional($b->patient)->patientDetails)->file_number }}</span></div><div>{{ $b->procedure_name }}@if ($b->urgency !== 'planned') <span class="th-tag {{ $b->urgency }}">{{ __('theatre.urg_' . $b->urgency) }}</span>@endif</div>
                <div>@foreach ($C::badges($b) as [$w, $c])<span class="{{ $c }}" style="font-weight:600;margin-right:12px">{{ $w }}</span>@endforeach</div></div>
            <div class="x">@if ($e)<b>{{ $C::money($e->total) }}</b><div class="mc-mute">@lang('opcost.estimate')</div>@else<span class="mc-amber" style="font-weight:600">@lang('opcost.no_estimate')</span>@endif</div>
        </a>
    @empty
        <div class="th-card mc-mute">@lang('opcost.next_none')</div>
    @endforelse

    @if ($C::mayManage())
        <div class="mc-hd" id="kits"><i class="fas fa-briefcase-medical" aria-hidden="true"></i> @lang('opcost.kits_t')</div><p class="mc-mute">@lang('opcost.kits_h')</p>
        <div class="th-card">
            @forelse ($kits as $p)<div style="display:flex;gap:10px;align-items:center;padding:8px 0;{{ $loop->first ? '' : 'border-top:1px solid #eef2f6' }}"><div style="flex:1 1 auto;min-width:0"><b>{{ $p->name }}</b><div class="{{ ($counts[$p->id] ?? 0) ? 'mc-mute' : 'mc-amber' }}">{{ trans_choice('opcost.kits_n', (int) ($counts[$p->id] ?? 0), ['n' => (int) ($counts[$p->id] ?? 0)]) }}</div></div>
                <a href="{{ url('theatre-procedures/' . $p->id . '/kit') }}" class="btn btn-default btn-sm" style="min-height:38px;display:inline-flex;align-items:center">{{ __(($counts[$p->id] ?? 0) ? 'opcost.kit_change' : 'opcost.kit_write') }}</a></div>
            @empty<p class="mc-mute" style="margin:0">@lang('opcost.kits_none') <a href="{{ url('theatre-procedures') }}">@lang('lang_v1.procedure_catalogue')</a></p>@endforelse
        </div>
        <form class="th-form th-card" id="habits" data-url="{{ url('theatre/money/settings') }}" autocomplete="off">
            <h3>@lang('opcost.habits')</h3><div class="alert alert-danger th-msg" role="alert" style="display:none;margin-top:10px"></div>
            <div style="margin-top:12px"><b>@lang('opcost.habits_mode')</b><div class="mc-ch" style="margin:6px 0 14px">@foreach ($C::MODES as $k)<label><input type="radio" name="theatre_kit_mode" value="{{ $k }}" {{ $set('theatre_kit_mode') === $k ? 'checked' : '' }}>{{ __('opcost.mode_' . $k) }}</label>@endforeach</div></div>
            <div class="row">
                @if ($wards->isNotEmpty())<div class="col-sm-6"><div class="form-group"><label for="hb_w">@lang('opcost.habits_ward')</label><select name="theatre_ward_id" id="hb_w" class="form-control"><option value="">@lang('opcost.habits_ward_no')</option>@foreach ($wards as $w)<option value="{{ $w->id }}" {{ (int) $set('theatre_ward_id') === (int) $w->id ? 'selected' : '' }}>{{ $w->name }}</option>@endforeach</select><p class="help-block">@lang('opcost.habits_ward_h')</p></div></div>@endif
                <div class="col-sm-6"><div class="form-group" data-f="theatre_deposit_pct"><label for="hb_p">@lang('opcost.habits_pct')</label><input type="text" inputmode="decimal" name="theatre_deposit_pct" id="hb_p" class="form-control" maxlength="5" style="max-width:120px" value="{{ (float) $set('theatre_deposit_pct') }}"><div class="err" role="alert"></div></div></div>
            </div>
            <label style="font-weight:600;display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="theatre_deposit_ask" value="1" {{ $set('theatre_deposit_ask') ? 'checked' : '' }} style="width:20px;height:20px;flex:none;margin-top:1px"><span>@lang('opcost.habits_ask')<small style="display:block;font-weight:400" class="mc-mute">@lang('opcost.habits_ask_h')</small></span></label>
            <button type="submit" class="btn btn-success th-save" style="margin-top:12px;min-height:42px">@lang('messages.save')</button>
        </form>
    @endif
</section>
@include('theatre.partials.js')
@endsection
