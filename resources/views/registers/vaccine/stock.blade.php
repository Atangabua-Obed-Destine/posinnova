@extends('layouts.app')
@section('title', __('reg.tab_stock'))

@section('content')
@include('theatre.partials.style')
@php $V = \App\Utils\Vaccines::class; $t = today(); $kinds = array_values(array_unique(array_map([$V, 'bottle'], $V::all()))); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('reg.r_name_vaccine') <small>@lang('reg.tab_stock')</small></h1></section>
<section class="content th-page" id="vac_stock">
    @include('registers.vaccine.tabs', ['on' => 'stock'])
    <p class="mc-mute">@lang('reg.stock_h')</p>
    <div class="th-bar no-print"><a href="?" class="btn btn-sm {{ $old ? 'btn-default' : 'btn-primary' }}">@lang('reg.batch_open')</a><a href="?old=1" class="btn btn-sm {{ $old ? 'btn-primary' : 'btn-default' }}">@lang('reg.batch_done')</a></div>
    @forelse ($list as $k => $l)<div class="th-card"><h3>{{ __('reg.v_' . $k) }} <span class="th-sub">{{ trans_choice('reg.left_n', max(0, $l->sum('left')), ['n' => $l->sum('left')]) }}</span></h3>
        @foreach ($l as $b)@php $past = $b->expires_on->lt($t); @endphp<div class="bl-line"><div class="m"><b>{{ $b->number }}</b> · <span class="{{ $past ? 'mc-red' : ($b->expires_on->lt($t->copy()->addDays(30)) ? 'mc-amber' : '') }}">{{ __($past ? 'reg.batch_past' : 'reg.batch_ends', ['date' => $b->expires_on->format('d/m/Y')]) }}</span>
                <div class="mc-mute">{{ __('reg.batch_line', ['got' => $b->doses, 'date' => $b->received_on->format('d/m/Y'), 'used' => $b->given_count, 'thrown' => $b->thrown]) }} · <b class="{{ $b->left < 0 ? 'mc-red' : '' }}">{{ trans_choice('reg.left_n', max(0, $b->left), ['n' => $b->left]) }}</b>{{ $b->finished_on ? ' · ' . __('reg.finished_on', ['date' => $b->finished_on->format('d/m/Y')]) : '' }}</div></div>
            <div class="go">@if (! $b->finished_on)@if ($b->left > 0)<button type="button" class="btn btn-default" data-th-open="w_throw{{ $b->id }}">@lang('reg.throw')</button>@endif<button type="button" class="btn btn-default" data-th-post="{{ url('registers/vaccines/stock/' . $b->id . '/finish') }}" data-q="{{ __('reg.q_finish', ['no' => $b->number]) }}">@lang('reg.finish')</button>@else<button type="button" class="btn btn-default" data-th-post="{{ url('registers/vaccines/stock/' . $b->id . '/finish') }}" data-q="{{ __('reg.q_open_again', ['no' => $b->number]) }}">@lang('reg.open_again')</button>@endif</div></div>
            @if (! $b->finished_on && $b->left > 0)@component('blood.partials.win', ['id' => 'w_throw' . $b->id, 'title' => __('reg.throw') . ': ' . $b->number, 'url' => url('registers/vaccines/stock/' . $b->id . '/throw'), 'save' => __('messages.save')])@include('registers.partials.f', ['k' => 'doses', 'type' => 'number', 'label' => __('reg.f_thrown'), 'v' => $past ? $b->left : '', 'need' => 1, 'max' => 6, 'pre' => 'th' . $b->id])@include('registers.partials.chips', ['k' => 'why', 'q' => __('reg.why'), 'opts' => collect(['open', 'past', 'warm', 'broken', 'other'])->mapWithKeys(fn ($o) => [$o => __('reg.tw_' . $o)])->all(), 'v' => $past ? 'past' : null, 'need' => 1])@endcomponent @endif
        @endforeach</div>
    @empty<div class="th-card text-center" style="padding:34px"><b>{{ __($old ? 'reg.nothing' : 'reg.no_batch') }}</b>@if (! $old)<p class="mc-mute">@lang('reg.no_batch_h')</p>@endif</div>@endforelse
</section>
@component('blood.partials.win', ['id' => 'w_batch', 'title' => __('reg.batch_new'), 'url' => url('registers/vaccines/stock'), 'save' => __('messages.save'), 'cls' => 'btn-success'])
    <div class="form-group" data-f="vaccine"><label for="ba_vaccine">@lang('reg.vaccine') *</label><select name="vaccine" id="ba_vaccine" class="form-control"><option value="">@lang('blood.choose')</option>@foreach ($kinds as $k)<option value="{{ $k }}">{{ __('reg.v_' . $k) }}</option>@endforeach</select><div class="err" role="alert"></div></div>
    <div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'number', 'label' => __('reg.f_batch'), 'need' => 1, 'max' => 60, 'pre' => 'ba'])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'expires_on', 'type' => 'date', 'label' => __('reg.f_expires_on'), 'need' => 1, 'pre' => 'ba'])</div></div>
    <div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'doses', 'type' => 'number', 'label' => __('reg.f_doses'), 'need' => 1, 'max' => 6, 'pre' => 'ba', 'help' => __('reg.doses_h')])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'received_on', 'type' => 'date', 'label' => __('reg.f_received_on'), 'v' => $t->toDateString(), 'upto' => $t->toDateString(), 'pre' => 'ba'])</div></div>
@endcomponent
@include('registers.partials.js')
@endsection
