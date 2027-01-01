@extends('layouts.app')
@section('title', $p->name . ' · ' . __('physio.menu'))

@section('content')
@include('acts.style')
@php
    $F = \App\Utils\PhysioCare::class; $B = \App\Utils\ActBill::class; $C = \App\Utils\ClinicProcedures::class; $u = url('physio/' . $c->id); $pd = $p->patientDetails; $run = $c->status === 'open'; $tone = ['none' => 'r', 'free' => 'ok', 'due' => 'urgent', 'partial' => 'urgent', 'paid' => 'ok'];
    $actOpts = $acts->mapWithKeys(fn ($a) => [$a->id => $C::displayName($a) . ' · ' . $B::money($a->fee)]); $usual = optional($list->filter(fn ($s) => $s->procedure)->last())->procedure; $usual = $usual ? $usual->clinic_procedure_id : optional($acts->first(fn ($a) => $a->code === 'PHSESS'))->id; $al = \App\Utils\ClinicAllergies::summary($pd);
    $lots = $c->lots->filter(fn ($l) => $B::pay($l->procedure) !== 'none');
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $p->name }} <small>{{ collect([optional($pd)->file_number, optional($pd)->date_of_birth ? \App\Utils\Registers::ageWords(\Carbon\Carbon::parse($pd->date_of_birth)) : null, $p->mobile])->filter()->implode(' · ') }}</small></h1></section>
<section class="content th-page rg-page" id="ph_page">
    <p class="no-print"><a href="{{ url('physio') }}">&larr; @lang('physio.menu')</a>@can('patient.view') · <a href="{{ url('patients/' . $p->id) }}">@lang('dental.the_file')</a>@endcan</p>
    @if ($c->careful)<div class="ac-strip"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <b>@lang('physio.f_careful'):</b> {{ $c->careful }}</div>@endif
    @if ($work)<div class="th-bar no-print">
        @if ($c->status === 'asked')<a class="btn btn-success" href="{{ $u }}/edit" id="ph_begin">@lang('physio.begin')</a><button type="button" class="btn btn-default" data-th-open="w_end">@lang('physio.end')</button>
        @elseif ($run)<button type="button" class="btn btn-success" data-th-open="w_session" id="ph_session"><i class="fas fa-plus" aria-hidden="true"></i> @lang('physio.do_session')</button><button type="button" class="btn btn-primary" data-th-open="w_buy" id="ph_buy">@lang('physio.do_buy')</button>
            <button type="button" class="btn btn-default" data-th-open="w_next">{{ $c->next_on ? __('dental.next_is', ['date' => $c->next_on->format('d/m/Y')]) : __('dental.do_next') }}</button>@if ($c->next_on && ($wa = $F::reminder($c, $clinic)))<a class="btn btn-default" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" style="color:#15803d" aria-hidden="true"></i> @lang('dental.remind')</a>@endif
            <a class="btn btn-default" href="{{ $u }}/edit">@lang('physio.change')</a><button type="button" class="btn btn-default" data-th-open="w_end" id="ph_end">@lang('physio.end')</button>
        @else<button type="button" class="btn btn-default" data-th-post="{{ $u }}/again" data-q="{{ __('physio.again_q') }}">@lang('physio.again')</button>@endif
    </div>@endif
    <div class="th-card" id="ph_what"><h3>{{ $F::partWords($c) }} <span class="th-tag {{ ['asked' => 'urgent', 'open' => 'run', 'ended' => 'ok'][$c->status] }}">{{ __('physio.st_' . $c->status) }}</span>@if ($c->status !== 'asked')<span class="go no-print"><a class="btn btn-default" href="{{ $u }}/paper/sheet" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('physio.paper_sheet')</a><a class="btn btn-default" href="{{ $u }}/paper/report" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('physio.paper_report')</a></span>@endif</h3>
        <dl class="th-facts" style="margin-top:8px"><dt>@lang('physio.f_problem')</dt><dd>{{ $c->problem }}{{ $c->cause ? ' (' . __('physio.c_' . $c->cause) . ')' : '' }}</dd>
            @if ($F::askedBy($c))<dt>@lang('physio.asked_h')</dt><dd>{{ $F::askedBy($c) }}{{ $c->asked_at ? ', ' . $c->asked_at->format('d/m/Y') : '' }}</dd>@endif
            @if ($c->goal)<dt>@lang('physio.f_goal')</dt><dd>{{ $c->goal }}</dd>@endif
            @if ($c->home)<dt>@lang('physio.f_home')</dt><dd style="white-space:pre-line">{{ $c->home }}</dd>@endif
            @if ($c->status === 'ended')<dt>@lang('physio.h_result')</dt><dd><b>{{ __('physio.o_' . $c->outcome) }}</b>, {{ $c->ended_on->format('d/m/Y') }}{{ $c->end_words ? ' · ' . $c->end_words : '' }}</dd>@endif
            @if ($al['text'] !== '' && $al['status'] !== 'none')<dt>@lang('lang_v1.known_allergies')</dt><dd>{{ $al['text'] }}</dd>@endif</dl></div>
    @if ($progress)<div class="th-card rg-tbl" id="ph_progress"><h3>@lang('physio.h_progress')</h3>@include('physio.progress', ['tb' => 'th-tbl'])</div>@endif
    @if ($c->status !== 'asked')<div class="th-card" id="ph_sessions"><h3>{{ __('physio.n_of', ['n' => $list->count(), 'of' => $c->planned ?: '–']) }} @if ($left)<span class="th-tag ok">{{ trans_choice('physio.left', $left, ['n' => $left]) }}</span>@endif</h3>
        @foreach ($lots as $l)@php $lp = $B::pay($l->procedure); @endphp<div class="bl-line"><div class="m">{{ trans_choice('physio.lot', $l->sessions, ['n' => $l->sessions]) }} · {{ $B::money($l->procedure->fee) }} <span class="th-tag {{ $tone[$lp] }}">{{ __('dental.p_' . $lp) }}</span> <span class="mc-mute">{{ $l->created_at->format('d/m/Y') }}</span></div>@if ($work && $lp === 'due' && $list->where('lot_id', $l->id)->isEmpty())<div class="go no-print"><button type="button" class="btn btn-default btn-sm" data-th-open="w_unbuy" data-set="{{ json_encode(['lot' => $l->id]) }}">@lang('physio.unbuy')</button></div>@endif</div>@endforeach
        @forelse ($c->sessions->reverse() as $s)@php $sp = $s->struck_at ? 'none' : $F::pay($s); $num = $s->struck_at ? null : $list->search(fn ($x) => $x->id === $s->id) + 1; @endphp<div class="bl-line {{ $s->struck_at ? 'ac-struck' : '' }}"><div class="m"><b>{{ $num ? $num . '. ' : '' }}{{ $s->done_on->format('d/m/Y') }}</b>
                @if ($s->pain_before !== null)<span class="th-tag">{{ __('physio.pain') }} {{ $s->pain_before }}{{ $s->pain_after !== null ? ' → ' . $s->pain_after : '' }}</span>@endif @if ($s->feels)<span class="th-tag {{ ['better' => 'ok', 'worse' => 'r'][$s->feels] ?? '' }}">{{ __('physio.fl_' . $s->feels) }}</span>@endif @if (! $s->struck_at && ! $s->lot_id)<span class="th-tag {{ $tone[$sp] }}">{{ __('dental.p_' . $sp) }}</span>@elseif (! $s->struck_at && $sp === 'none')<span class="th-tag r">@lang('dental.p_none')</span>@endif
                <div>{{ collect(array_filter(explode(',', (string) $s->did)))->map(fn ($d) => __('physio.d_' . $d))->implode(', ') }}</div>@if ($s->measures)<div>{{ collect($s->measures)->map(fn ($v, $k) => isset($c->measures[$k]) ? $F::measureName($c->measures[$k]) . ' ' . ($v + 0) . ' ' . $c->measures[$k]['u'] : null)->filter()->implode(' · ') }}</div>@endif @if ($s->note)<div style="white-space:pre-line">{{ $s->note }}</div>@endif
                @if ($s->worry)<div style="color:#b42318"><b>@lang('physio.worry'):</b> {{ $s->worry }}{{ $s->worry_seen_at ? ' (' . __('physio.worry_seen', ['date' => $s->worry_seen_at->format('d/m/Y')]) . ')' : '' }}</div>@endif<div class="mc-mute">{{ trim((string) optional($s->by)->user_full_name) }}{{ $s->struck_at ? ' · ' . __('dental.struck') . ' ' . $s->struck_why : '' }}</div></div>
            <div class="go no-print">@if ($work && ! $s->struck_at && $sp === 'none')<button type="button" class="btn btn-primary" data-th-open="w_bill" data-set="{{ json_encode(['session' => $s->id]) }}">@lang('dental.to_bill_1')</button>@endif @if ($work && $F::mayStrike($s))<button type="button" class="btn btn-default" data-th-open="w_strike" data-set="{{ json_encode(['session' => $s->id]) }}">@lang('dental.strike')</button>@endif</div></div>@empty<p class="mc-mute">@lang('physio.no_session')</p>@endforelse
    </div>@endif
</section>
@if ($work)
@php $sel = function ($pre, $label, $need = 1) use ($actOpts, $usual) { $o = ''; foreach ($actOpts as $id => $w) { $o .= '<option value="' . $id . '"' . ((int) $id === (int) $usual ? ' selected' : '') . '>' . e($w) . '</option>'; } return '<div class="form-group" data-f="act"><label for="' . $pre . 'act">' . e($label) . ' *</label><select name="act" id="' . $pre . 'act" class="form-control"><option value="">' . e(__('blood.choose')) . '</option>' . $o . '</select><div class="err" role="alert"></div></div>'; }; $ten = array_combine(range(0, 10), range(0, 10)); @endphp
@if ($run)
@component('blood.partials.win', ['id' => 'w_session', 'title' => __('physio.do_session'), 'url' => $u . '/session', 'save' => __('messages.save'), 'cls' => 'btn-success'])
    @include('registers.partials.f', ['k' => 'done_on', 'label' => __('physio.f_done_on'), 'type' => 'date', 'pre' => 'ps_', 'v' => today()->toDateString(), 'upto' => today()->toDateString()])
    @if ($list->isNotEmpty())@include('registers.partials.chips', ['k' => 'feels', 'q' => __('physio.f_feels'), 'opts' => collect($F::FEELS)->mapWithKeys(fn ($k) => [$k => __('physio.fl_' . $k)])->all(), 'bad' => ['worse'], 'need' => 1])@endif
    <div class="ac-pain">@include('registers.partials.chips', ['k' => 'pain_before', 'q' => __('physio.f_pain_before'), 'help' => __('physio.pain_h'), 'opts' => $ten, 'plain' => 1])</div>
    @include('registers.partials.chips', ['k' => 'did[]', 'err_on' => 'did', 'q' => __('physio.f_did'), 'opts' => collect($F::DID)->mapWithKeys(fn ($k) => [$k => __('physio.d_' . $k)])->all(), 'many' => 1, 'plain' => 1, 'need' => 1])
    @if ($c->measures)<div class="row">@foreach ($c->measures as $id => $m)<div class="col-xs-6">@include('registers.partials.f', ['k' => 'mv[' . $id . ']', 'err_on' => 'mv_' . $id, 'label' => $F::measureName($m), 'unit' => $m['u'], 'type' => 'number', 'pre' => 'ps_'])</div>@endforeach</div>@endif
    <div class="ac-pain">@include('registers.partials.chips', ['k' => 'pain_after', 'q' => __('physio.f_pain_after'), 'opts' => $ten, 'plain' => 1])</div>
    @include('registers.partials.f', ['k' => 'note', 'label' => __('physio.f_note'), 'type' => 'area', 'rows' => 2, 'pre' => 'ps_', 'max' => 1000])
    @include('registers.partials.f', ['k' => 'worry', 'label' => __('physio.f_worry'), 'pre' => 'ps_', 'max' => 300, 'help' => $c->asked_by ? __('physio.f_worry_h', ['who' => $F::askedBy($c)]) : null])
    @include('registers.partials.f', ['k' => 'home', 'label' => __('physio.f_home'), 'type' => 'area', 'rows' => 2, 'pre' => 'ps_', 'max' => 3000, 'v' => $c->home])
    @include('registers.partials.f', ['k' => 'next_on', 'label' => __('physio.f_next'), 'type' => 'date', 'pre' => 'ps_'])
    @if ($left)<p class="th-tag ok">{{ trans_choice('physio.takes_from', $left, ['n' => $left]) }}</p>@else{!! $sel('ps_', __('physio.f_act_session')) !!}@endif
@endcomponent
@component('blood.partials.win', ['id' => 'w_buy', 'title' => __('physio.do_buy'), 'url' => $u . '/buy', 'save' => __('dental.to_bill_1')])
    <p class="mc-mute" style="margin-top:0">@lang('physio.buy_h')</p>{!! $sel('pb_', __('physio.f_act')) !!}@include('registers.partials.f', ['k' => 'n', 'label' => __('physio.f_n'), 'type' => 'number', 'need' => 1, 'pre' => 'pb_', 'max' => 2, 'v' => max(1, ($c->planned ?: 10) - $list->count() - $left)])
    <label class="bl-pick"><input type="checkbox" name="whole" value="1"><span>@lang('physio.f_whole')</span></label>
@endcomponent
@component('blood.partials.win', ['id' => 'w_next', 'title' => __('dental.do_next'), 'url' => $u . '/next', 'save' => __('messages.save')])@include('registers.partials.f', ['k' => 'next_on', 'label' => __('physio.f_next'), 'type' => 'date', 'pre' => 'pn_', 'v' => optional($c->next_on)->toDateString(), 'help' => __('dental.next_h')])@endcomponent
@component('blood.partials.win', ['id' => 'w_unbuy', 'title' => __('physio.unbuy'), 'url' => $u . '/unbuy', 'save' => __('physio.unbuy'), 'cls' => 'btn-danger'])<input type="hidden" name="lot"><p style="margin:0">@lang('physio.unbuy_h')</p>@endcomponent
@endif
@if ($c->status !== 'ended')@component('blood.partials.win', ['id' => 'w_end', 'title' => __('physio.end'), 'url' => $u . '/end', 'save' => __('physio.end')])@include('registers.partials.chips', ['k' => 'outcome', 'q' => __('physio.f_outcome'), 'opts' => collect($F::OUTCOMES)->mapWithKeys(fn ($k) => [$k => __('physio.o_' . $k)])->all(), 'need' => 1])@include('registers.partials.f', ['k' => 'end_words', 'label' => __('physio.f_end_words'), 'type' => 'area', 'pre' => 'pe_', 'max' => 1000, 'hint' => __('physio.f_end_words_x')])@endcomponent @endif
@component('blood.partials.win', ['id' => 'w_strike', 'title' => __('dental.strike'), 'url' => $u . '/strike', 'save' => __('dental.strike'), 'cls' => 'btn-danger'])<input type="hidden" name="session"><p style="margin-top:0">@lang('physio.strike_h')</p>@include('registers.partials.f', ['k' => 'why_strike', 'label' => __('dental.f_why'), 'need' => 1, 'pre' => 'pk_'])@endcomponent
@component('blood.partials.win', ['id' => 'w_bill', 'title' => __('dental.to_bill_1'), 'url' => $u . '/bill', 'save' => __('dental.to_bill_1')])<input type="hidden" name="session">@if ($left)<p style="margin:0">{{ trans_choice('physio.takes_from', $left, ['n' => $left]) }}</p>@else{!! $sel('pl_', __('physio.f_act')) !!}@endif @endcomponent
@endif
@include('acts.js')
@endsection
