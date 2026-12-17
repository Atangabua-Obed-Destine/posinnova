@extends('layouts.app')
@section('title', $c->number)

@section('content')
@include('theatre.partials.style')
@php
    $F = \App\Utils\CareFollow::class; $R = \App\Utils\Registers::class; $open = $c->status === 'open' && ! $c->voided_at; $u = url('registers/' . $program . '/' . $c->id); $t = today()->toDateString();
    $w = fn ($pre, $l) => collect($l)->mapWithKeys(fn ($k) => [$k => __('reg.' . $pre . $k)])->all(); $d = fn ($k) => $c->d($k); $man = $R::sex($c->patient) === 'M';
    $row = fn ($k, $v) => trim((string) $v) === '' ? '' : '<dt>' . e(__('reg.' . $k)) . '</dt><dd>' . e($v) . '</dd>';
    $yn = fn ($v) => $v ? __('reg.yn_' . $v) : '';
    $born = $R::born($c->patient);
    $resw = function ($r) { if ($r->kind === 'vl') { return $r->result === 'und' ? __('reg.und') : number_format($r->value, 0, ',', ' ') . ' cp/ml'; } if ($r->kind === 'cd4') { return $r->value . '/mm³'; } return __('reg.' . ($r->kind === 'sputum' ? 'sp_' : ($r->kind === 'xpert' ? 'xp_' : 'r_')) . $r->result); };
    $badr = fn ($r) => ($r->kind === 'vl' && $r->value >= $F::HIGH) || $r->result === 'res' || (in_array($r->kind, ['sputum', 'pcr', 'final']) && $r->result !== 'neg');
    $last = $c->visits->where('kind', 'visit')->first(); $ph = $R::phone($c->patient) ?: $d('helper_phone');
    $wa = $open && $d('may_call') !== 'no' && $ph ? $R::whatsapp($c->business_id, $ph, __('reg.wa_come', ['name' => $program === 'baby' ? ($d('helper_name') ?: optional($c->mother)->name) : optional($c->patient)->name, 'place' => session('business.name')])) : null;
    $nextdef = $program === 'tb' ? today()->addDays($c->treatment_on && $F::month($c) >= 2 ? 28 : 14) : ($program === 'baby' ? today()->addDays(28) : today()->addDays($last ? 90 : 14));
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ optional($c->patient)->name }} <small>{{ $c->number }} · {{ __('reg.pg_' . $program) }}</small></h1></section>
<section class="content th-page" id="care_file">
    <div class="th-bar no-print"><a href="{{ url('registers/' . $program) }}" class="btn btn-default"><i class="fa fa-arrow-left" aria-hidden="true"></i> @lang('reg.back_list')</a>
        @if ($open)<button type="button" class="btn btn-success" data-th-open="w_visit" id="care_visit"><i class="fas fa-user-check" aria-hidden="true"></i> @lang('reg.came_today')</button><button type="button" class="btn btn-primary" data-th-open="w_result">@lang('reg.write_result')</button>@endif
        <span class="push"></span><a class="btn btn-default" href="{{ $u }}/paper/card" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('reg.card_next')</a><a class="btn btn-default" href="{{ $u }}/paper/letter" target="_blank">@lang('reg.letter')</a>
        @if (! $c->voided_at)<a class="btn btn-default" href="{{ $u }}/edit">@lang('messages.edit')</a>@endif</div>
    @if ($c->voided_at)<div class="th-warn">{{ __('reg.voided') }}: {{ $c->void_reason }}</div>@elseif (! $open)<div class="th-card"><h3>{{ __('reg.end_' . $c->status) }} <span class="th-sub">{{ optional($c->ended_on)->format('d/m/Y') }}{{ $c->to_facility ? ' · ' . $c->to_facility : '' }}{{ $c->end_note ? ' · ' . $c->end_note : '' }}</span><span class="go"><button type="button" class="btn btn-default" data-th-open="w_reopen">@lang('reg.reopen')</button></span></h3></div>@endif
    @if ($due)<div class="th-card {{ $due[0]['hot'] ? 'warn' : 'now' }}" id="care_due"><h3>@lang('reg.to_do')</h3>@foreach ($due as $x)<div class="bl-line"><div class="m {{ $x['hot'] ? 'mc-red' : '' }}" style="{{ $x['hot'] ? 'font-weight:700' : '' }}">{{ $x['t'] }}</div>
        <div class="go">@if ($x['k'] === 'late')@if ($ph && $d('may_call') !== 'no')<a class="btn btn-default" href="tel:{{ preg_replace('/[^\d+]/', '', $ph) }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ $ph }}</a>@elseif ($d('may_call') === 'no')<span class="th-tag urgent">@lang('reg.no_call')</span>@endif @if ($wa)<a class="btn btn-default" href="{{ $wa }}" target="_blank"><i class="fab fa-whatsapp" aria-hidden="true"></i> WhatsApp</a>@endif<button type="button" class="btn btn-primary" data-th-open="w_call">@lang('reg.we_called')</button>
            @elseif (in_array($x['k'], ['vl', 'sputum', 'pcr', 'final', 'hiv']))<button type="button" class="btn btn-default" data-th-open="w_result">@lang('reg.write_result')</button>@elseif ($x['k'] === 'link')<a class="btn btn-primary" href="{{ url('registers/hiv/new?contact_id=' . $c->contact_id) }}">@lang('reg.enter')</a>
            @elseif ($x['k'] === 'people' && ($pp = $c->people->first(fn ($p) => $F::personWaits($c, $p))))<button type="button" class="btn btn-default" data-th-open="w_check{{ $pp->id }}">{{ $pp->name }}: @lang('reg.write_check')</button>@elseif (in_array($x['k'], ['people', 'no_people']))<button type="button" class="btn btn-default" data-th-open="w_person">@lang('reg.person_add')</button>@elseif (in_array($x['k'], ['over', 'failed', 'dead', 'pos']) && $open)<button type="button" class="btn btn-default" data-th-open="w_end">@lang('reg.end_it')</button>@endif</div></div>@endforeach</div>@endif
    <div class="row"><div class="col-md-4">
        <div class="th-card"><p class="mc-mute" style="margin-top:0">{{ $R::line($c->patient) }}</p><dl class="th-facts">
            @if ($c->mother)<dt>@lang('reg.mother')</dt><dd>{{ $c->mother->name }}</dd>@endif
            {!! $row('f_entered_on', $c->entered_on->format('d/m/Y') . ' · ' . __('reg.cm_' . $c->came) . ($c->from_facility ? ' · ' . $c->from_facility : '')) . ($program === 'tb' ? $row('q_form', __('reg.fm_' . $d('form')) . ($d('site') ? ' · ' . $d('site') : '')) . $row('q_category', $d('category') ? __('reg.ct_' . $d('category')) : '') : '')
                . $row('f_treatment_on', $c->treatment_on ? $c->treatment_on->format('d/m/Y') . ' · ' . trans_choice('reg.n_months', max(0, $F::month($c)), ['n' => $F::month($c)]) : '') . $row('f_regimen', $c->regimen) . $row('f_next_on', optional($c->next_on)->format('d/m/Y'))
                . ($program === 'hiv' ? $row('f_confirmed_on', $d('confirmed_on') ? \Carbon\Carbon::parse($d('confirmed_on'))->format('d/m/Y') : '') . $row('q_stage', $d('stage')) . $row('q_state', in_array($d('state'), ['pregnant', 'breast']) ? __('reg.st_' . $d('state')) : '') : '')
                . ($program === 'tb' ? $row('q_hiv', $d('hiv') ? __($d('hiv') === 'no' ? 'reg.not_tested' : 'reg.r_' . $d('hiv')) : '') . $row('q_art', $yn($d('art'))) . $row('q_ctx', $yn($d('ctx'))) . $row('f_near', $d('near')) : '')
                . ($program === 'baby' ? $row('f_syrup_on', $d('syrup_on') ? \Carbon\Carbon::parse($d('syrup_on'))->format('d/m/Y') : '') . $row('q_feeding', $d('feeding') ? __('reg.fd_' . $d('feeding')) : '') . $row('q_mother_treated', $yn($d('mother_treated'))) : '')
                . $row('to_find_them', trim($d('helper_name') . ' ' . $d('helper_phone'))) . $row('q_may_call', $yn($d('may_call'))) !!}</dl>
            @foreach ($babies as $b)<p><a href="{{ url('registers/baby/' . $b->id) }}"><i class="fas fa-baby" aria-hidden="true"></i> {{ optional($b->patient)->name }}</a> <span class="mc-mute">{{ __('reg.end_' . $b->status) }}</span></p>@endforeach
            @if (! $man && $program === 'hiv' && $open)<p><a class="btn btn-default btn-sm" href="{{ url('registers/baby/new?mother=' . $c->contact_id) }}">@lang('reg.new_baby')</a></p>@endif
            @if ($open)<hr style="margin:12px 0;border-top:1px solid #e5e7eb"><p><button type="button" class="btn btn-default" data-th-open="w_end">@lang('reg.end_it')</button> <button type="button" class="btn btn-default" data-th-open="w_void">@lang('reg.cancel_line')</button></p>@endif</div>
    </div><div class="col-md-8">
        @if ($program === 'tb' && ($ctl = $F::controls($c)))<div class="th-card" id="care_ctl"><h3>@lang('reg.controls')</h3><div class="rg-dose">@foreach ($ctl as $m => $x)<span class="{{ $x['done'] ? ($x['done']->result === 'neg' ? 'done' : 'late') : ($x['on']->lt(today()) ? 'late' : ($x['on']->lte(today()->addDays(7)) ? 'due' : '')) }}">{{ __('reg.month_n', ['n' => $m]) }}<b>{{ $x['done'] ? __('reg.sp_' . $x['done']->result) : $x['on']->format('d/m/Y') }}</b></span>@endforeach</div></div>@endif
        <div class="th-card" id="care_results"><h3>@lang('reg.results')@if ($open)<span class="go"><button type="button" class="btn btn-default" data-th-open="w_result"><i class="fas fa-plus" aria-hidden="true"></i> @lang('reg.write_result')</button></span>@endif</h3>
            @forelse ($c->results as $r)<div class="bl-line"><div class="m"><b>{{ __('reg.k_' . $r->kind) }}</b> · {{ $r->done_on->format('d/m/Y') }} · <b class="{{ $badr($r) ? 'mc-red' : 'mc-green' }}">{{ $resw($r) }}</b>@if ($r->kind === 'vl' && $r->result !== 'und') <span class="mc-mute">{{ __($r->value >= $F::HIGH ? 'reg.vl_high' : 'reg.vl_low') }}</span>@endif<div class="mc-mute">{{ $r->lab_line_id ? __('reg.from_lab') : trim((string) optional($r->by)->user_full_name) }}{{ $r->note ? ' · ' . $r->note : '' }}</div></div>
                @if (! $r->lab_line_id && ! $c->voided_at && $r->created_at->gt(now()->subDays(2)))<div class="go"><button type="button" class="btn btn-default btn-sm" data-th-post="{{ $u }}/results/{{ $r->id }}/remove" data-q="@lang('reg.q_remove')">@lang('reg.remove')</button></div>@endif</div>
            @empty<p class="mc-mute">@lang('reg.no_result')</p>@endforelse</div>
        <div class="th-card" id="care_visits"><h3>@lang('reg.visits')</h3>
            @forelse ($c->visits as $vt)<div class="bl-line"><div class="m">@if ($vt->kind === 'call')<i class="fas fa-phone mc-mute" aria-hidden="true"></i> {{ $vt->seen_on->format('d/m/Y') }} · {{ __('reg.hw_' . $vt->d('how')) }}: <b>{{ __('reg.sd_' . $vt->d('said')) }}</b>@else<b>{{ $vt->seen_on->format('d/m/Y') }}</b>{{ $vt->weight ? ' · ' . (float) $vt->weight . ' kg' : '' }}{{ $vt->regimen && $vt->days ? ' · ' . $vt->regimen : '' }}{{ $vt->days ? ' · ' . trans_choice('reg.n_days', $vt->days, ['n' => $vt->days]) : '' }}
                    @foreach (['missed' => ['many' => 'urgent', 'few' => ''], 'tb_signs' => ['yes' => 'r']] as $k => $map)@if (isset($map[$vt->d($k)]))<span class="th-tag {{ $map[$vt->d($k)] }}">{{ $k === 'missed' ? __('reg.missed_tag', ['n' => mb_strtolower(__('reg.ms_' . $vt->d($k)))]) : __('reg.tb_signs_yes') }}</span>@endif @endforeach
                    @if ($vt->d('unwell'))<div>{{ __('reg.f_unwell') }}: {{ $vt->d('unwell') }}</div>@endif @endif
                    <div class="mc-mute">{{ collect([$vt->note, $vt->next_on ? __('reg.next_is', ['date' => $vt->next_on->format('d/m/Y')]) : null, trim((string) optional($vt->by)->user_full_name)])->filter()->implode(' · ') }}</div></div>
                @if (! $c->voided_at && $vt->created_at->gt(now()->subDays(2)))<div class="go"><button type="button" class="btn btn-default btn-sm" data-th-post="{{ $u }}/visits/{{ $vt->id }}/remove" data-q="@lang('reg.q_remove')">@lang('reg.remove')</button></div>@endif</div>
            @empty<p class="mc-mute">@lang('reg.no_visit')</p>@endforelse</div>
        @if ($program !== 'baby')<div class="th-card" id="care_people"><h3>{{ __('reg.people_' . $program) }} @if (! $c->voided_at)<span class="go"><button type="button" class="btn btn-default" data-th-open="w_person"><i class="fas fa-plus" aria-hidden="true"></i> @lang('reg.person_add')</button></span>@endif</h3><p class="mc-mute">{{ __('reg.people_h_' . $program) }}</p>
            @foreach ($c->people as $p)@php $small = $program === 'tb' && $p->age !== null && $p->age < 5; @endphp<div class="bl-line"><div class="m"><b>{{ $p->name }}</b> · {{ __('reg.rl_' . $p->relation) }}{{ $p->age !== null ? ' · ' . __('theatre.p_age', ['n' => $p->age]) : '' }}{{ $p->phone ? ' · ' . $p->phone : '' }}<div>@if ($p->result)<span class="th-tag {{ in_array($p->result, ['pos', 'signs']) ? 'r' : (in_array($p->result, ['neg', 'well', 'finished']) ? 'ok' : 'run') }}">{{ __('reg.ck_' . $p->result) }}</span> <span class="mc-mute">{{ optional($p->checked_on)->format('d/m/Y') }}</span>@else<span class="th-tag urgent">{{ __('reg.to_check_' . $program) }}</span>@endif @if ($small && in_array($p->result, [null, 'well'], true))<b class="mc-red"> @lang('reg.small_child')</b>@endif @if ($p->note)<span class="mc-mute">{{ $p->note }}</span>@endif</div></div>
                @if (! $c->voided_at)<div class="go"><button type="button" class="btn btn-default" data-th-open="w_check{{ $p->id }}">@lang('reg.write_check')</button></div>@endif</div>@endforeach</div>@endif
    </div></div>
</section>
@if ($open)
    @component('blood.partials.win', ['id' => 'w_visit', 'title' => __('reg.came_today'), 'url' => $u . '/visit', 'save' => __('messages.save'), 'cls' => 'btn-success'])
        @include('registers.partials.who', ['p' => $c->patient])
        <div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'seen_on', 'type' => 'date', 'label' => __('reg.f_seen_on'), 'v' => $t, 'upto' => $t, 'pre' => 'vi'])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'weight', 'type' => 'number', 'label' => __('reg.f_weight'), 'unit' => 'kg', 'max' => 5, 'pre' => 'vi', 'hint' => $last && $last->weight ? (float) $last->weight : ''])</div></div>
        @if ($last && $last->days)@include('registers.partials.chips', ['k' => 'missed', 'q' => __('reg.q_missed'), 'opts' => $w('ms_', ['none', 'few', 'many']), 'v' => null, 'good' => ['none'], 'bad' => ['many']])@endif
        @if ($program === 'hiv')@include('registers.partials.chips', ['k' => 'tb_signs', 'q' => __('reg.q_tb_signs'), 'help' => __('reg.q_tb_signs_h'), 'opts' => $w('yn_', ['no', 'yes']), 'v' => null, 'good' => ['no'], 'bad' => ['yes'], 'need' => 1])
            @if (! $man)@include('registers.partials.chips', ['k' => 'state', 'q' => __('reg.q_state'), 'opts' => $w('st_', ['none', 'pregnant', 'breast']), 'v' => $d('state')])@endif
            @include('registers.partials.chips', ['k' => 'ctx', 'q' => __('reg.q_ctx'), 'opts' => $w('yn_', ['yes', 'no']), 'v' => $last ? $last->d('ctx') : null])
            @include('registers.partials.chips', ['k' => 'tpt', 'q' => __('reg.q_tpt'), 'opts' => $w('tp_', ['no', 'runs', 'done']), 'v' => $last ? $last->d('tpt') : null])@endif
        @if ($program === 'baby')@include('registers.partials.chips', ['k' => 'syrup', 'q' => __('reg.q_syrup'), 'opts' => $w('sy_', ['yes', 'no', 'done']), 'v' => $last ? $last->d('syrup') : null])@include('registers.partials.chips', ['k' => 'ctx', 'q' => __('reg.q_ctx'), 'help' => __('reg.ctx_baby'), 'opts' => $w('yn_', ['yes', 'no']), 'v' => $last ? $last->d('ctx') : null])@include('registers.partials.chips', ['k' => 'feeding', 'q' => __('reg.q_feeding'), 'opts' => $w('fd_', ['breast', 'formula', 'mixed', 'stopped']), 'v' => $d('feeding')])@endif
        <div class="row">@if ($program !== 'baby')<div class="col-sm-7">@include('registers.partials.f', ['k' => 'regimen', 'label' => __('reg.f_regimen'), 'v' => $c->regimen, 'max' => 60, 'among' => $F::REGIMENS[$program], 'pre' => 'vi'])</div><div class="col-sm-5">@include('registers.partials.f', ['k' => 'days', 'type' => 'number', 'label' => __('reg.f_days'), 'max' => 3, 'pre' => 'vi', 'hint' => $program === 'hiv' ? '90' : '14'])</div>@endif
            <div class="col-sm-7">@include('registers.partials.f', ['k' => 'next_on', 'type' => 'date', 'label' => __('reg.f_next_on'), 'v' => ($nextdef->isSunday() ? $nextdef->addDay() : $nextdef)->toDateString(), 'need' => 1, 'pre' => 'vi'])</div></div>
        @include('registers.partials.f', ['k' => 'unwell', 'label' => __('reg.f_unwell'), 'max' => 240, 'pre' => 'vi', 'hint' => __('reg.ph_unwell')])@include('registers.partials.f', ['k' => 'note', 'type' => 'area', 'rows' => 2, 'label' => __('reg.f_note'), 'max' => 480, 'pre' => 'vi'])
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_call', 'title' => __('reg.we_called'), 'url' => $u . '/call', 'save' => __('messages.save')])
        @include('registers.partials.who', ['p' => $c->patient])@include('registers.partials.chips', ['k' => 'how', 'q' => __('reg.q_how'), 'opts' => $w('hw_', ['phone', 'message', 'home', 'family']), 'v' => 'phone'])@include('registers.partials.chips', ['k' => 'said', 'q' => __('reg.q_said'), 'opts' => $w('sd_', ['comes', 'no_answer', 'refuses', 'moved', 'died']), 'v' => null])
        <div data-if="said=comes" style="display:none">@include('registers.partials.f', ['k' => 'call_next', 'type' => 'date', 'label' => __('reg.f_call_next'), 'v' => today()->addDay()->toDateString(), 'pre' => 'ca'])</div>@include('registers.partials.f', ['k' => 'note', 'label' => __('reg.f_note'), 'pre' => 'ca'])
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_result', 'title' => __('reg.write_result'), 'url' => $u . '/result', 'save' => __('messages.save')])
        @include('registers.partials.who', ['p' => $c->patient])<p class="mc-mute">@lang('reg.lab_comes')</p>
        @include('registers.partials.chips', ['k' => 'kind', 'q' => __('reg.q_kind'), 'opts' => $w('k_', $F::RESULTS[$program]), 'v' => $F::RESULTS[$program][0]])
        @include('registers.partials.f', ['k' => 'done_on', 'type' => 'date', 'label' => __('reg.f_done_on'), 'v' => $t, 'upto' => $t, 'pre' => 're'])
        @if ($program === 'hiv')<div data-if="kind=vl|cd4">@include('registers.partials.f', ['k' => 'value', 'type' => 'number', 'label' => __('reg.f_value'), 'max' => 9, 'pre' => 're'])</div><div data-if="kind=vl"><label style="font-weight:600"><input type="checkbox" name="undetected" value="1" style="width:20px;height:20px;vertical-align:-5px"> @lang('reg.und')</label></div>
        @elseif ($program === 'tb')<div data-if="kind=sputum">@include('registers.partials.chips', ['k' => 'result', 'q' => __('reg.q_result'), 'opts' => $w('sp_', $F::SPUTUM), 'v' => null, 'good' => ['neg']])</div><div data-if="kind=xpert" style="display:none">@include('registers.partials.chips', ['k' => 'result', 'q' => __('reg.q_result'), 'opts' => $w('xp_', $F::XPERT), 'v' => null, 'good' => ['neg'], 'bad' => ['res']])</div><div data-if="kind=hiv" style="display:none">@include('registers.partials.chips', ['k' => 'result', 'q' => __('reg.q_result'), 'opts' => $w('r_', ['neg', 'pos']), 'v' => null])</div>
        @else @include('registers.partials.chips', ['k' => 'result', 'q' => __('reg.q_result'), 'opts' => $w('r_', ['neg', 'pos']), 'v' => null, 'good' => ['neg'], 'bad' => ['pos']])@endif
        @include('registers.partials.f', ['k' => 'note', 'label' => __('reg.f_note'), 'pre' => 're'])
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_end', 'title' => __('reg.end_it'), 'url' => $u . '/end', 'save' => __('messages.save')])
        @include('registers.partials.who', ['p' => $c->patient])@include('registers.partials.chips', ['k' => 'status', 'q' => __('reg.q_end'), 'help' => $program === 'tb' ? __('reg.end_h_tb') : null, 'opts' => $w('end_', $F::ENDS[$program]), 'v' => $R::dead($c->patient) ? 'died' : null])
        <div data-if="status=transferred" style="display:none">@include('registers.partials.f', ['k' => 'to_facility', 'label' => __('reg.f_to_facility'), 'need' => 1, 'max' => 150, 'pre' => 'en'])</div>@include('registers.partials.f', ['k' => 'ended_on', 'type' => 'date', 'label' => __('reg.f_ended_on'), 'v' => $t, 'upto' => $t, 'pre' => 'en'])@include('registers.partials.f', ['k' => 'end_note', 'label' => __('reg.f_note'), 'max' => 240, 'pre' => 'en'])
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_void', 'title' => __('reg.cancel_line'), 'url' => $u . '/void', 'save' => __('reg.cancel_line'), 'cls' => 'btn-danger'])
        <p class="mc-mute" style="margin-top:0">@lang('reg.void_h')</p>@include('registers.partials.f', ['k' => 'void_reason', 'label' => __('reg.why'), 'need' => 1, 'pre' => 'vo'])
    @endcomponent
@elseif (! $c->voided_at)
    @component('blood.partials.win', ['id' => 'w_reopen', 'title' => __('reg.reopen'), 'url' => $u . '/reopen', 'save' => __('reg.reopen')])
        @include('registers.partials.who', ['p' => $c->patient])@include('registers.partials.f', ['k' => 'next_on', 'type' => 'date', 'label' => __('reg.f_next_on'), 'v' => today()->addDays(14)->toDateString(), 'need' => 1, 'pre' => 'ro'])
    @endcomponent
@endif
@if ($program !== 'baby' && ! $c->voided_at)
    @component('blood.partials.win', ['id' => 'w_person', 'title' => __('reg.person_add'), 'url' => $u . '/person', 'save' => __('messages.save')])
        @include('registers.partials.f', ['k' => 'name', 'label' => __('reg.f_name'), 'need' => 1, 'max' => 150, 'pre' => 'pe'])@include('registers.partials.chips', ['k' => 'relation', 'q' => __('reg.q_relation'), 'opts' => $w('rl_', $F::RELATIONS[$program]), 'v' => null])
        <div class="row"><div class="col-xs-5">@include('registers.partials.chips', ['k' => 'sex', 'q' => __('reg.pp_sex'), 'opts' => $w('sex_', ['M', 'F']), 'v' => null, 'plain' => 1])</div><div class="col-xs-3">@include('registers.partials.f', ['k' => 'age', 'type' => 'number', 'label' => __('reg.f_age'), 'max' => 3, 'pre' => 'pe'])</div><div class="col-xs-4">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('reg.f_phone'), 'max' => 40, 'pre' => 'pe'])</div></div>
        @include('registers.partials.chips', ['k' => 'check', 'q' => __('reg.q_check_' . $program), 'opts' => $w('ck_', $F::CHECKED[$program]), 'v' => null, 'help' => __('reg.check_later')])
    @endcomponent
    @foreach ($c->people as $p)@component('blood.partials.win', ['id' => 'w_check' . $p->id, 'title' => $p->name, 'url' => $u . '/people/' . $p->id . '/check', 'save' => __('messages.save')])
        @include('registers.partials.chips', ['k' => 'check', 'q' => __('reg.q_check_' . $program), 'opts' => $w('ck_', $F::CHECKED[$program]), 'v' => $p->result])@include('registers.partials.f', ['k' => 'checked_on', 'type' => 'date', 'label' => __('reg.f_done_on'), 'v' => $t, 'upto' => $t, 'pre' => 'ch' . $p->id])@include('registers.partials.f', ['k' => 'note', 'label' => __('reg.f_note'), 'v' => $p->note, 'pre' => 'ch' . $p->id])
    @endcomponent @endforeach
@endif
@include('registers.partials.js')
<script>
/* the next appointment follows the days of medicine given, until somebody changes it by hand */
document.addEventListener('DOMContentLoaded', function () {
    var w = document.getElementById('w_visit'), n = w && w.querySelector('[name=days]'), to = w && w.querySelector('[name=next_on]'), from = w && w.querySelector('[name=seen_on]'); if (! n || ! to || ! from) { return; }
    var own = false; to.addEventListener('change', function () { own = true; });
    function follow() {
        var k = parseInt(n.value, 10); if (own || ! k || k < 1 || k > 365 || ! from.value) { return; }
        var p = from.value.split('-'), d = new Date(Date.UTC(+p[0], p[1] - 1, +p[2] + k - (k >= 28 ? 2 : 0))); if (d.getUTCDay() === 0) { d.setUTCDate(d.getUTCDate() - 1); } to.value = d.toISOString().slice(0, 10);
    }
    n.addEventListener('input', follow); from.addEventListener('change', follow);
});
</script>
@endsection
