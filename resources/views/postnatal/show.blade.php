@extends('layouts.app')
@section('title', __('postnatal.care_after') . ' · ' . optional($main->mother)->name)

@section('content')
@include('maternity.labour.partials.style')
@php
    $P = \App\Utils\Postnatal::class;
    $m = $main->mother;
    $pd = optional($m)->patientDetails;
    $age = optional($pd)->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : null;
    $rec = $P::mayRecord(auth()->user()) && ! $main->pnc_ended_at;
    $mLive = $P::live($mChecks);
    $mDue = $P::due($main, $main, 'mother', $mLive);
    $mSigns = $mLive->last() ? array_values($P::signs($mLive->last(), $main->delivery_date)) : [];
    $twins = $babies->count() > 1;
    $phone = \App\Utils\Registers::phone($m);
    $open = collect($visits)->first(fn ($v) => in_array($v['state'], ['due', 'missed'], true));
    $openKey = $open ? array_search($open, $visits, true) : null;
    $alg = \App\Utils\ClinicAllergies::summary($pd);
    $dueChip = function ($d) {
        if (! $d) { return ''; }
        $t = \App\Utils\Postnatal::dueText($d);
        return '<span class="lb-due ' . $d['state'] . '">' . e($t) . '</span>';
    };
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ optional($m)->name }}
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('postnatal.care_after')</small></h1>
</section>
<section class="content">
    <div class="lb-card {{ collect($mSigns)->contains(fn ($s) => $s['level'] === 'danger') ? 'danger' : ($mSigns ? 'warn' : '') }}" id="pnc_mother_card">
        <p class="lb-meta">{{ collect([$age !== null ? __('vchecks.paper_age', ['n' => $age]) : null, optional($pd)->file_number, $phone])->filter()->implode(' · ') }}</p>
        <p class="lb-meta">{{ __('postnatal.from_birth', ['ref' => $main->ref_no, 'type' => __('lang_v1.delivery_type_' . $main->delivery_type), 'time' => $main->delivery_date->format('d/m/Y H:i')]) }}
            · <a href="{{ url('deliveries/' . $main->id) }}">@lang('postnatal.see_birth')</a></p>
        @if ($alg['list'])<p class="lb-bad"><i class="fa fa-exclamation-circle"></i> {{ __('medchart.paper_allergy', ['list' => implode(', ', $alg['list'])]) }}</p>@endif
        @if ($main->pnc_ended_at)
            <p><span class="lb-place">{{ __('postnatal.ended', ['time' => $main->pnc_ended_at->format('d/m/Y'), 'reason' => __('postnatal.r_' . $main->pnc_end_reason)]) }}</span> {{ $main->pnc_end_note }}</p>
        @endif
        <h4 style="margin:10px 0 4px">@lang('postnatal.mother') {!! $dueChip($mDue) !!}</h4>
        @if ($mSigns)<ul class="lb-signs">@foreach ($mSigns as $s)<li class="{{ $s['level'] }}"><i class="fa fa-exclamation-triangle"></i> {{ $s['text'] }}</li>@endforeach</ul>@endif
        @php $fpOn = \App\Utils\FamilyPlanning::on($main->business_id) && \App\Utils\FamilyPlanning::mayView(auth()->user()) && $main->mother; @endphp
        @if ($rec || $fpOn)<div class="lb-btns">
            @if ($rec)<a class="btn btn-primary" id="pnc_check_mother" href="{{ url('postnatal/' . $main->id . '/check?who=mother') }}"><i class="fa fa-female"></i> @lang('postnatal.check_mother')</a>@endif
            @if ($fpOn)<a class="btn btn-default" id="pnc_fp" href="{{ url('family-planning/client/' . $main->mother->id) }}"><i class="fa fa-hand-holding-heart"></i> @lang('fp.menu')</a>@endif
        </div>@endif
    </div>

    @foreach ($babies as $i => $b)
        @php
            $bLive = $P::live($b->checks);
            $bw = $b->d->baby_weight ? (float) $b->d->baby_weight : null;
            $bSigns = $bLive->last() ? array_values($P::signs($bLive->last(), $b->d->delivery_date, $bw)) : [];
            $vac = $P::birthVaccines($main->business_id, $b->d->baby_contact_id);
            $name = $b->d->baby ? $b->d->baby->name : __('postnatal.baby_of', ['name' => optional($m)->name]);
        @endphp
        <div class="lb-card {{ collect($bSigns)->contains(fn ($s) => $s['level'] === 'danger') ? 'danger' : ($bSigns ? 'warn' : '') }}" id="pnc_baby_{{ $b->d->id }}">
            <h4 style="margin:0 0 4px">@if ($twins){{ __('postnatal.twin', ['n' => $i + 1]) }} · @endif{{ $name }} {!! $dueChip($P::due($main, $b->d, 'baby', $bLive)) !!}</h4>
            <p class="lb-meta">{{ collect([$b->d->baby_sex === 'M' ? __('lang_v1.male') : ($b->d->baby_sex === 'F' ? __('lang_v1.female') : null), $bw ? $P::kg($bw) . ' kg' : null,
                $b->d->apgar_1min !== null ? 'Apgar ' . $b->d->apgar_1min . '/' . ($b->d->apgar_5min ?? '–') : null])->filter()->implode(' · ') }}</p>
            @if ($bw && $bw < 2.5)<p class="lb-bad"><i class="fa fa-exclamation-circle"></i> {{ __('postnatal.lbw', ['kg' => $P::kg($bw)]) }}</p>@endif
            @if ($bSigns)<ul class="lb-signs">@foreach ($bSigns as $s)<li class="{{ $s['level'] }}"><i class="fa fa-exclamation-triangle"></i> {{ $s['text'] }}</li>@endforeach</ul>@endif
            @if ($vac)
                <p class="lb-meta pnc-vac"><b>@lang('postnatal.vaccines'):</b>
                    @foreach ($vac as $v => $ok)<span class="lb-place {{ $ok ? 'ok' : 'alert' }}">{!! $ok ? '&#10003;' : '&#9675;' !!} {{ $v }}</span> @endforeach
                    @if (in_array(false, $vac, true))<br><small class="text-muted">@lang('postnatal.vacc_hint')</small>@endif
                    @if ($b->d->baby_contact_id && \App\Utils\Registers::on($main->business_id) && \App\Utils\Registers::may('vaccine'))
                        <br><a href="{{ url('registers/vaccines/card/' . $b->d->baby_contact_id) }}">@lang('postnatal.vacc_card')</a>
                    @endif
                </p>
            @endif
            {{-- PosInnova: helped to breathe at birth (App\Utils\NewbornResus): checked every 30 minutes for 6 hours --}}
            @if (! empty($b->d->needed_help) && ($rs = \App\Utils\NewbornResus::forDelivery($b->d->id)))
                <p class="lb-bad pnc-resus"><i class="fa fa-lungs"></i> <a href="{{ url('newborn-resus/' . $rs->id) }}">{{ __('resus.al_title', ['name' => optional($m)->name]) }}</a> · {{ __('resus.o_' . $rs->outcome) }}</p>
            @endif
            <div class="lb-btns">
                @if ($rec)<a class="btn btn-primary pnc-check-baby" href="{{ url('postnatal/' . $main->id . '/check?who=baby&baby=' . $b->d->id) }}"><i class="fa fa-baby"></i> {{ $twins ? __('postnatal.check_twin', ['n' => $i + 1]) : __('postnatal.check_baby') }}</a>@endif
                {{-- PosInnova: the baby's growth chart (App\Utils\ChildGrowth) --}}
                @if ($b->d->baby_contact_id && \App\Utils\ChildGrowth::on($main->business_id) && \App\Utils\ChildGrowth::mayView(auth()->user()))
                    <a class="btn btn-default pnc-growth" href="{{ url('child-growth/child/' . $b->d->baby_contact_id) }}"><i class="fa fa-chart-line"></i> @lang('cgrowth.ch_wfa')</a>
                @endif
            </div>
        </div>
    @endforeach
    @foreach ($births as $bd)
        @if ($bd->baby_outcome && $bd->baby_outcome !== 'alive')
            <p class="text-muted">{{ __('postnatal.still') }} · {{ __('lang_v1.baby_outcome_' . $bd->baby_outcome) }}</p>
        @endif
    @endforeach

    <div class="lb-sec" id="pnc_visits">
        <h4>@lang('postnatal.visits')</h4>
        <ul class="list-unstyled" style="margin:0">
            @foreach ($visits as $k => $v)
                <li style="margin:4px 0"><b>@lang('postnatal.v_' . $k)</b> ({{ $v['due']->format('d/m') }}) ·
                    <span class="lb-place {{ ['done' => 'ok', 'due' => 'alert', 'missed' => 'action', 'upcoming' => '', 'ended' => ''][$v['state']] }}">
                        @switch($v['state'])
                            @case('done') {{ __('postnatal.st_done', ['time' => $v['at']->format('d/m')]) }} @break
                            @case('due') {{ __('postnatal.st_due', ['date' => $v['to']->copy()->subMinute()->format('d/m')]) }} @break
                            @case('missed') @lang('postnatal.st_missed') @break
                            @case('upcoming') {{ __('postnatal.st_upcoming', ['date' => $v['from']->format('d/m')]) }} @break
                            @default @lang('postnatal.st_ended')
                        @endswitch
                    </span></li>
            @endforeach
        </ul>
        @if ($openKey && $phone && ! $main->pnc_ended_at)
            <div class="lb-btns">
                <a class="btn btn-default" href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}"><i class="fa fa-phone"></i> @lang('postnatal.call')</a>
                @if ($wa = \App\Utils\Registers::whatsapp($main->business_id, $phone, $P::message($main, $openKey, optional($business)->name)))
                    <a class="btn btn-success" id="pnc_wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> @lang('postnatal.whatsapp')</a>
                @endif
            </div>
        @endif
    </div>

    <h4 id="pnc_mother" style="margin-top:18px">@lang('postnatal.checks_mother')</h4>
    @include('postnatal.partials.table', ['checks' => $mChecks, 'born' => $main->delivery_date, 'bw' => null, 'strike' => $rec])
    @foreach ($babies as $i => $b)
        <h4 id="pnc_baby" style="margin-top:18px">@lang('postnatal.checks_baby')@if ($twins) · {{ __('postnatal.twin', ['n' => $i + 1]) }}@endif</h4>
        @include('postnatal.partials.table', ['checks' => $b->checks, 'born' => $b->d->delivery_date, 'bw' => $b->d->baby_weight ? (float) $b->d->baby_weight : null, 'strike' => $rec])
    @endforeach

    @if ($rec)
        <details class="lb-sec" id="pnc_end" style="margin-top:18px" @if (old('end_reason')) open @endif>
            <summary style="cursor:pointer;font-weight:700;padding:4px 0 10px">@lang('postnatal.end')</summary>
            <p class="text-muted">@lang('postnatal.end_help')</p>
            <form method="POST" action="{{ url('postnatal/' . $main->id . '/end') }}" id="pnc_end_form">
                @csrf
                <div class="lb-chips" role="radiogroup" style="margin-bottom:10px">
                    @foreach ($P::END as $r)<label class="lb-chip"><input type="radio" name="end_reason" value="{{ $r }}" @if (old('end_reason') === $r) checked @endif><span>@lang('postnatal.r_' . $r)</span></label>@endforeach
                </div>
                <div class="form-group"><label for="pnc_end_note">@lang('postnatal.end_note')</label>
                    <input type="text" class="form-control" id="pnc_end_note" name="end_note" maxlength="255" value="{{ old('end_note') }}"></div>
                <button type="submit" class="btn btn-warning" id="pnc_end_go">@lang('postnatal.end_go')</button>
            </form>
        </details>
    @endif
</section>
@endsection
