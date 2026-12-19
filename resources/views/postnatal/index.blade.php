@extends('layouts.app')
@section('title', __('postnatal.title'))

@section('content')
@include('maternity.labour.partials.style')
@php
    $P = \App\Utils\Postnatal::class;
    $rec = $P::mayRecord(auth()->user());
    $dueChip = function ($d) {
        if (! $d) { return ''; }
        $t = \App\Utils\Postnatal::dueText($d);
        return '<span class="lb-due ' . $d['state'] . '">' . e($t) . '</span>';
    };
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('postnatal.title')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('postnatal.sub')</small></h1>
</section>
<section class="content" id="pnc_board">
    <p class="text-muted">@lang('postnatal.board_hint')</p>

    <h3 style="font-size:18px;font-weight:700">@lang('postnatal.sec_early')</h3>
    @forelse ($board['early'] as $x)
        @php $twins = count($x->babies) > 1; @endphp
        <div class="lb-card {{ $x->level }}" data-main="{{ $x->main->id }}">
            <h3><a href="{{ url('postnatal/' . $x->main->id) }}">{{ optional($x->main->mother)->name }}</a> <small>{{ __('postnatal.born_ago', ['h' => $x->hours]) }}</small></h3>
            <p class="lb-meta">{{ __('lang_v1.delivery_type_' . $x->main->delivery_type) }} · {{ $x->main->delivery_date->format('d/m H:i') }}</p>
            @if ($x->signs)<ul class="lb-signs">@foreach ($x->signs as $s)<li class="{{ $s['level'] }}"><i class="fa fa-exclamation-triangle"></i> {{ $s['text'] }}</li>@endforeach</ul>@endif
            <div class="lb-btns">
                @if ($rec)
                    <a class="btn btn-primary pnc-m" href="{{ url('postnatal/' . $x->main->id . '/check?who=mother&return=board') }}"><i class="fa fa-female"></i> @lang('postnatal.check_mother')</a>
                    @foreach ($x->babies as $i => $b)
                        <a class="btn btn-primary pnc-b" href="{{ url('postnatal/' . $x->main->id . '/check?who=baby&baby=' . $b->d->id . '&return=board') }}"><i class="fa fa-baby"></i> {{ $twins ? __('postnatal.check_twin', ['n' => $i + 1]) : __('postnatal.check_baby') }}</a>
                    @endforeach
                @endif
                <a class="btn btn-default" href="{{ url('postnatal/' . $x->main->id) }}">@lang('postnatal.open')</a>
            </div>
            <div style="margin-top:6px">
                @if ($x->mother->due)<span class="text-muted">@lang('postnatal.mother'):</span> {!! $dueChip($x->mother->due) !!}@endif
                @foreach ($x->babies as $i => $b)
                    @if ($b->due)<span class="text-muted">{{ $twins ? __('postnatal.twin', ['n' => $i + 1]) : __('postnatal.baby') }}:</span> {!! $dueChip($b->due) !!}@endif
                @endforeach
            </div>
        </div>
    @empty
        <div class="lb-card"><p class="lb-meta">@lang('postnatal.none_early')</p></div>
    @endforelse

    @foreach (['due' => 'sec_due', 'missed' => 'sec_missed'] as $k => $title)
        <div id="pnc_{{ $k }}">
        <h3 style="font-size:18px;font-weight:700;margin-top:22px">@lang('postnatal.' . $title)</h3>
        @forelse ($board[$k] as $x)
            @php
                $m = $x->main->mother;
                $phone = \App\Utils\Registers::phone($m);
                $stage = collect($x->visits)->filter(fn ($v) => $v['state'] === ($k === 'due' ? 'due' : 'missed'))->keys()->last();
                $wa = $phone && $stage ? \App\Utils\Registers::whatsapp($x->main->business_id, $phone, $P::message($x->main, $stage, optional($business)->name)) : null;
            @endphp
            <div class="lb-card {{ $k === 'missed' ? 'warn' : '' }}" data-main="{{ $x->main->id }}">
                <h3><a href="{{ url('postnatal/' . $x->main->id) }}">{{ optional($m)->name }}</a>
                    <small>@if ($stage)@lang('postnatal.v_' . $stage) · {{ $x->visits[$stage]['due']->format('d/m') }}@endif</small></h3>
                <p class="lb-meta">{{ collect([__('postnatal.born_on', ['time' => $x->main->delivery_date->format('d/m/Y')]), $phone])->filter()->implode(' · ') }}</p>
                <div class="lb-btns">
                    @if ($phone)<a class="btn btn-default" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}"><i class="fa fa-phone"></i> @lang('postnatal.call')</a>@endif
                    @if ($wa)<a class="btn btn-success pnc-wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> @lang('postnatal.whatsapp')</a>@endif
                    <a class="btn btn-default" href="{{ url('postnatal/' . $x->main->id) }}">@lang('postnatal.open')</a>
                </div>
            </div>
        @empty
            <div class="lb-card"><p class="lb-meta">@lang('postnatal.none_' . $k)</p></div>
        @endforelse
        </div>
    @endforeach
</section>
@endsection
