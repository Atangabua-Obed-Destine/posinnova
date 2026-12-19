@extends('layouts.app')
@section('title', __('labour.check_title', ['name' => optional($w->mother)->name]))

@section('content')
@include('maternity.labour.partials.style')
@php
    $last = $live->last();
    $when = old('when', 'now');
    $board = request('return') === 'board' || old('return') === 'board';
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('labour.check_title', ['name' => optional($w->mother)->name]) }}
        <small>{{ $w->ref_no }}</small></h1>
</section>
<section class="content">
    @if ($due)
        <p>
            <span class="lb-due {{ $due['state'] }}">
                @if ($due['state'] === 'late'){{ __('labour.due_late', ['min' => $due['min']]) }}@elseif ($due['state'] === 'now')@lang('labour.due_now')@else{{ __('labour.due_later', ['time' => $due['at']->format('H:i'), 'min' => $due['min']]) }}@endif
            </span>
            <span class="text-muted">{{ __('labour.every', ['n' => $due['every']]) }}</span>
        </p>
    @endif
    <p class="text-muted">@lang('labour.check_help')</p>
    <form method="POST" action="{{ url('labour/' . $w->id . '/check') }}" id="lbr_check_form" autocomplete="off">
        @csrf
        @if ($board)<input type="hidden" name="return" value="board">@endif
        <div class="lb-sec">
            <div class="form-group" style="margin-bottom:8px">
                <label>@lang('labour.when')</label>
                <div class="lb-chips" role="radiogroup">
                    <label class="lb-chip"><input type="radio" name="when" value="now" @if ($when !== 'other') checked @endif><span>@lang('labour.when_now')</span></label>
                    <label class="lb-chip"><input type="radio" name="when" value="other" @if ($when === 'other') checked @endif><span>@lang('labour.when_other')</span></label>
                </div>
            </div>
            <div class="form-group" id="lbr_when_at" @if ($when !== 'other') style="display:none" @endif>
                <input type="datetime-local" class="form-control" style="max-width:260px" name="observed_at" value="{{ old('observed_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(2)->format('Y-m-d\TH:i') }}" aria-label="@lang('labour.when')">
            </div>
        </div>
        @include('maternity.labour.partials.fields', ['last' => $last, 've' => $due['ve'] ?? null])
        @if ($ward && $cupboard)
            @include('maternity.labour.partials.cupboard', ['cbWard' => $ward, 'cbRows' => $cupboard, 'cbInCare' => $inCare, 'cbBid' => $w->business_id,
                'cbTitle' => __('labour.cb_title', ['ward' => $ward->name]), 'cbId' => 'lbr_cupboard', 'cbHelp' => __('labour.cb_help')])
        @endif
        <div class="lb-save">
            <button type="submit" class="btn btn-primary" id="lbr_check_save"><i class="fa fa-check"></i> @lang('labour.save')</button>
            <a href="{{ $board ? url('labour') : url('labour/' . $w->id) }}" class="btn btn-default">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('input[name=when]').on('change', function () { $('#lbr_when_at').toggle(this.value === 'other' && this.checked); });
    @include('maternity.labour.partials.chips_js')
});
</script>
@endsection
