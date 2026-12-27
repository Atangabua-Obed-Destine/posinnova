@extends('layouts.app')
@section('title', __('sterile.lists'))

@section('content')
@include('theatre.partials.style')
@include('theatre.instruments.style')
@php $C = \App\Utils\SterileCare::class; [$on, $off] = $sets->partition(fn ($s) => $s->is_active); $names = $procedures->pluck('name', 'id'); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('sterile.lists')</h1></section>
<section class="content th-page" id="st_lists" style="max-width:900px">
    <p><a href="{{ url('theatre/instruments') }}" class="btn btn-default" style="min-height:42px"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('sterile.title')</a></p>

    <div class="th-card" id="st_machines"><h3>@lang('sterile.machines') <span class="go"><button type="button" class="btn {{ $machines->isEmpty() ? 'btn-primary' : 'btn-default' }} btn-sm" data-th-show="mc_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('sterile.machine_add')</button></span></h3>
        @include('theatre.instruments.machine', ['m' => null, 'fid' => 'mc_new'])
        @foreach ($machines as $m)
            <div style="border-top:1px solid #eef2f6;padding-top:10px;margin-top:10px"><b>{{ $m->name }}</b> <span class="mc-mute">{{ collect([__('sterile.k_' . $m->kind), $m->temp ? $m->temp . ' °C' : null, $m->minutes ? $m->minutes . ' min' : null])->filter()->implode(' · ') }}</span>@unless ($m->is_active) <span class="th-tag r">@lang('sterile.off')</span> {{ $m->off_note }}@endunless
                <button type="button" class="btn btn-default btn-sm" style="min-height:40px;margin-left:6px" data-th-show="mc_{{ $m->id }}">@lang('messages.edit')</button>@include('theatre.instruments.machine', ['fid' => 'mc_' . $m->id])</div>
        @endforeach</div>

    <div class="th-card" id="st_sets"><h3>@lang('sterile.sets') <span class="go"><button type="button" class="btn {{ $on->isEmpty() ? 'btn-primary' : 'btn-default' }} btn-sm" data-th-show="is_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('sterile.set_add')</button></span></h3>
        <p class="mc-mute">@lang('sterile.sets_h')</p>
        @include('theatre.instruments.set', ['s' => null, 'fid' => 'is_new'])
        @foreach ($on as $s)
            <div style="border-top:1px solid #eef2f6;padding-top:10px;margin-top:10px"><b><a href="{{ url('theatre/instruments/sets/' . $s->id) }}">{{ $s->name }}</a></b> <span class="mc-mute">{{ collect([$s->pieces ? trans_choice('sterile.n_pieces', $s->pieces, ['n' => $s->pieces]) : null, collect($s->procedure_ids)->map(fn ($i) => $names[$i] ?? null)->filter()->implode(', ')])->filter()->implode(' · ') }}</span>
                <div style="margin-top:6px"><button type="button" class="btn btn-default btn-sm" style="min-height:40px" data-th-show="is_{{ $s->id }}">@lang('messages.edit')</button> <button type="button" class="btn btn-default btn-sm" style="min-height:40px" data-th-post="{{ url('theatre/instruments/sets/' . $s->id . '/off') }}" data-q="{{ __('sterile.off_q', ['set' => $s->name]) }}">@lang('sterile.do_off')</button></div>@include('theatre.instruments.set', ['fid' => 'is_' . $s->id])</div>
        @endforeach
        @if ($off->isNotEmpty())<details style="margin-top:12px"><summary>@lang('sterile.g_off') ({{ $off->count() }})</summary>@foreach ($off as $s)<div style="margin-top:8px">{{ $s->name }} <button type="button" class="btn btn-default btn-sm" data-th-post="{{ url('theatre/instruments/sets/' . $s->id . '/on') }}">@lang('sterile.do_on')</button></div>@endforeach</details>@endif</div>
</section>
@include('theatre.instruments.script')
@include('theatre.partials.js')
@endsection
