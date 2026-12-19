@extends('layouts.app')
@php
    $babyName = $rec->baby ? $rec->baby->name : __('postnatal.baby_of', ['name' => optional($main->mother)->name]);
    $title = $who === 'mother' ? __('postnatal.check_title_mother', ['name' => optional($main->mother)->name]) : __('postnatal.check_title_baby', ['name' => $babyName]);
    $when = old('when', 'now');
    $board = request('return') === 'board' || old('return') === 'board';
@endphp
@section('title', $title)

@section('content')
@include('maternity.labour.partials.style')
<style>.lb-tick { font-weight: 600; display: flex; align-items: center; gap: 10px; min-height: 40px; } .lb-tick input { width: 22px; height: 22px; margin: 0; }</style>
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $title }}</h1>
    <p class="text-muted" style="margin:4px 0 0">{{ __('postnatal.born_ago', ['h' => (int) floor($rec->delivery_date->diffInMinutes(now()) / 60)]) }} · {{ $rec->delivery_date->format('d/m H:i') }}
        @if ($who === 'baby' && $rec->baby_weight) · {{ \App\Utils\Postnatal::kg($rec->baby_weight) }} kg @endif</p>
</section>
<section class="content">
    @if ($due)
        <p><span class="lb-due {{ $due['state'] }}">
            {{ \App\Utils\Postnatal::dueText($due) }}
        </span> <span class="text-muted">{{ __('postnatal.every', ['n' => $due['every']]) }}</span></p>
    @endif
    @if ($who === 'baby' && $rec->baby_weight && (float) $rec->baby_weight < 2.5)
        <p class="lb-bad"><i class="fa fa-exclamation-circle"></i> {{ __('postnatal.lbw', ['kg' => \App\Utils\Postnatal::kg($rec->baby_weight)]) }}</p>
    @endif
    <p class="text-muted">@lang('postnatal.check_help')</p>
    <form method="POST" action="{{ url('postnatal/' . $main->id . '/check') }}" id="pnc_check_form" autocomplete="off">
        @csrf
        <input type="hidden" name="who" value="{{ $who }}">
        @if ($who === 'baby')<input type="hidden" name="baby" value="{{ $rec->id }}">@endif
        @if ($board)<input type="hidden" name="return" value="board">@endif
        <div class="lb-sec">
            <label>@lang('postnatal.when')</label>
            <div class="lb-chips" role="radiogroup">
                <label class="lb-chip"><input type="radio" name="when" value="now" @if ($when !== 'other') checked @endif><span>@lang('postnatal.when_now')</span></label>
                <label class="lb-chip"><input type="radio" name="when" value="other" @if ($when === 'other') checked @endif><span>@lang('postnatal.when_other')</span></label>
            </div>
            <div id="pnc_when_at" style="margin-top:8px;@if ($when !== 'other') display:none @endif">
                <input type="datetime-local" class="form-control" style="max-width:260px" name="observed_at" value="{{ old('observed_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(2)->format('Y-m-d\TH:i') }}" aria-label="@lang('postnatal.when')">
            </div>
        </div>
        @include('postnatal.partials.fields', ['who' => $who, 'live' => $live, 'given' => $given])
        <div class="lb-save">
            <button type="submit" class="btn btn-primary" id="pnc_save"><i class="fa fa-check"></i> @lang('postnatal.save')</button>
            <a href="{{ $board ? url('postnatal') : url('postnatal/' . $main->id) }}" class="btn btn-default">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('input[name=when]').on('change', function () { $('#pnc_when_at').toggle(this.value === 'other' && this.checked); });
    @include('maternity.labour.partials.chips_js')
});
</script>
@endsection
