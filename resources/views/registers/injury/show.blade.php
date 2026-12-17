@extends('layouts.app')
@section('title', $c->number)

@section('content')
@include('theatre.partials.style')
@php
    $I = \App\Utils\InjuryCases::class; $R = \App\Utils\Registers::class; $off = (bool) $c->voided_at; $doc = $R::mayCertify();
    $papers = $c->papers; $first = $papers->whereNull('voided_at')->firstWhere('type', 'injury_certificate');
    $row = fn ($k, $v) => trim((string) $v) === '' ? '' : '<dt>' . e(__('reg.' . $k)) . '</dt><dd>' . nl2br(e($v)) . '</dd>';
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('reg.ca_' . $c->cause) }} <small>{{ $c->number }}</small></h1></section>
<section class="content th-page">
    <div class="th-bar no-print"><a href="{{ url('registers/accidents') }}" class="btn btn-default"><i class="fa fa-arrow-left" aria-hidden="true"></i> @lang('reg.back_list')</a><span class="push"></span>
        @if (! $off)<a href="{{ url('registers/accidents/' . $c->id . '/edit') }}" class="btn btn-default">@lang('messages.edit')</a>
            @if ($papers->whereNull('voided_at')->isEmpty())<button type="button" class="btn btn-default" data-th-open="w_void">@lang('reg.cancel_line')</button>@endif @endif</div>
    @if ($off)<div class="th-warn">{{ __('reg.voided') }}: {{ $c->void_reason }}</div>@endif
    @if ($todo)<div class="th-card {{ collect($todo)->contains('hot', true) ? 'warn' : 'now' }}" id="inj_todo"><h3>@lang('reg.to_do')</h3><ul style="margin:8px 0 0;padding-left:20px">@foreach ($todo as $t)<li class="{{ $t['hot'] ? 'mc-red' : '' }}" style="{{ $t['hot'] ? 'font-weight:700' : '' }}">{{ $t['t'] }}</li>@endforeach</ul></div>@endif
    <div class="row"><div class="col-md-5">
        <div class="th-card"><h3><a href="{{ auth()->user()->can('patient.view') ? url('patients/' . $c->contact_id) : '#' }}">{{ optional($c->patient)->name }}</a></h3><p class="mc-mute">{{ $R::line($c->patient) }}</p>
            <dl class="th-facts" style="margin-top:10px">
                {!! $row('f_happened_on', $c->happened_on ? $c->happened_on->format('d/m/Y') . ($c->happened_time ? ', ' . $c->happened_time : '') : __('reg.day_not_known')) . $row('f_happened_where', $c->happened_where) . $row('f_road_role', $c->road_role ? __('reg.ro_' . $c->road_role) : '') . $row('f_road_with', $c->road_with) . $row('f_protected', $c->protected ? __('reg.yn_' . $c->protected) : '') . $row('f_how', $c->how)
                    . $row('f_police', $c->police ? __('reg.yn_' . $c->police) : '') . $row('f_police_unit', $c->police_unit) . $row('requisition', trim(implode(', ', array_filter([$c->requisition_no, optional($c->requisition_on)->format('d/m/Y')])))) !!}
                <dt>@lang('reg.written_by')</dt><dd>{{ trim((string) optional($c->by)->user_full_name) }}, {{ $c->created_at->format('d/m/Y H:i') }}</dd>
            </dl>
            <p style="margin-top:10px">@if ($c->admission_id && auth()->user()->can('admission.view'))<a class="btn btn-default" href="{{ url('admissions/' . $c->admission_id) }}"><i class="fas fa-bed" aria-hidden="true"></i> @lang('reg.the_stay')</a>@endif @if ($c->visit_id && auth()->user()->can('visit.view'))<a class="btn btn-default" href="{{ url('visits/' . $c->visit_id) }}">@lang('reg.the_visit')</a>@endif</p>
        </div>
    </div><div class="col-md-7">
        <div class="th-card" id="inj_papers"><h3>@lang('reg.certificates') @if (! $off && $doc)<span class="go"><a class="btn {{ $first ? 'btn-default' : 'btn-success' }}" id="inj_write" href="{{ url('registers/accidents/' . $c->id . '/certificate?type=injury_certificate') }}">@lang('reg.write_first')</a>@if ($first)<a class="btn btn-default" id="inj_healed" href="{{ url('registers/accidents/' . $c->id . '/certificate?type=healing_certificate') }}">@lang('reg.write_healed')</a>@endif</span>@endif</h3>
            @if (! $doc)<p class="mc-mute">@lang('reg.doctor_writes')</p>@endif
            @forelse ($papers as $d)
                <div class="bl-line"><div class="m" style="{{ $d->voided_at ? 'text-decoration:line-through;opacity:.7' : '' }}"><a href="{{ url('clinic/documents/' . $d->id) }}" target="_blank"><b>{{ $d->number }}</b></a> {{ __('hdocs.t_' . $d->type) }}
                        <div class="mc-mute">{{ $d->issued_at->format('d/m/Y H:i') }} · {{ trim((string) optional($d->issuer)->user_full_name) }}@if (($d->fields['itt'] ?? '') === 'days') · {{ trans_choice('reg.itt_n', $d->fields['itt_days'], ['n' => $d->fields['itt_days']]) }}@endif</div>
                        @if ($d->handed_at)<div class="mc-green">{{ __('reg.handed_line', ['who' => $d->handed_to, 'as' => mb_strtolower(__('reg.ha_' . $d->handed_as)), 'date' => $d->handed_at->format('d/m/Y H:i')]) }}{{ $d->handed_id ? ' · ' . $d->handed_id : '' }}{{ $d->handed_why ? ' · ' . $d->handed_why : '' }}</div>@endif</div>
                    <div class="go">@if ($d->voided_at)<span class="th-tag">@lang('hdocs.voided')</span>@if ($doc && ! $off)<a class="btn btn-default" href="{{ url('registers/accidents/' . $c->id . '/certificate?type=' . $d->type . '&again=' . $d->id) }}">@lang('reg.write_again')</a>@endif
                        @else<a class="btn btn-default" href="{{ url('clinic/documents/' . $d->id . '?print=1') }}" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('medchart.paper_print')</a>@if (! $d->handed_at)<button type="button" class="btn btn-primary" data-th-open="w_hand{{ $d->id }}">@lang('reg.hand_over')</button>@endif @endif</div></div>
            @empty<p class="mc-mute">@lang('reg.no_paper_yet')</p>@endforelse
        </div>
        @if ($care)<div class="th-card" id="inj_care"><h3>@lang('reg.not_to_forget')</h3>
            <form class="th-form" data-url="{{ url('registers/accidents/' . $c->id . '/care') }}" style="margin-top:8px"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                @foreach ($care as $k => $x)
                    @include('registers.partials.chips', ['k' => 'care_' . $k, 'q' => __('reg.care_' . $k), 'v' => $x['v'], 'opts' => ['done' => __('reg.cd_done'), 'no_need' => __('reg.cd_no_need'), 'refused' => __('reg.cd_refused')], 'good' => ['done'], 'bad' => ['refused'],
                        'help' => trim(__('reg.care_' . $k . '_h') . ($x['until'] && ! $x['v'] ? ' ' . __($x['past'] ? 'reg.care_past' : 'reg.care_until', ['when' => $x['until']->format('d/m/Y H:i')]) : '') . ($x['at'] ? ' ' . __('reg.care_by', ['who' => \App\Utils\AuditTrail::userName($x['by']), 'when' => \Carbon\Carbon::parse($x['at'])->format('d/m H:i')]) : ''))])
                @endforeach
                @if (! $off)<button type="submit" class="btn btn-primary th-save">@lang('messages.save')</button>@endif
            </form></div>@endif
    </div></div>
</section>
@if (! $off)
    @component('blood.partials.win', ['id' => 'w_void', 'title' => __('reg.cancel_line'), 'url' => url('registers/accidents/' . $c->id . '/void'), 'save' => __('reg.cancel_line'), 'cls' => 'btn-danger'])
        <p class="mc-mute" style="margin-top:0">@lang('reg.void_h')</p>@include('registers.partials.f', ['k' => 'void_reason', 'label' => __('reg.why'), 'need' => 1, 'pre' => 'v_'])
    @endcomponent
    @foreach ($papers->whereNull('voided_at')->whereNull('handed_at') as $d)
        @component('blood.partials.win', ['id' => 'w_hand' . $d->id, 'title' => __('reg.hand_over') . ' · ' . $d->number, 'url' => url('registers/certificates/' . $d->id . '/handed'), 'save' => __('messages.save'), 'cls' => 'btn-success'])
            <p class="mc-mute" style="margin-top:0">@lang('reg.hand_h')</p>
            @include('registers.partials.chips', ['k' => 'handed_as', 'q' => __('reg.q_handed_as'), 'opts' => collect($I::HANDED)->mapWithKeys(fn ($k) => [$k => __('reg.ha_' . $k)])->all(), 'v' => in_array($d->fields['asked_by'] ?? '', ['police', 'court'], true) ? $d->fields['asked_by'] : (($R::age($c->patient) ?? 99) < 18 ? 'guardian' : 'patient')])
            @include('registers.partials.f', ['k' => 'handed_to', 'label' => __('reg.f_handed_to'), 'need' => 1, 'pre' => 'h' . $d->id, 'v' => ($R::age($c->patient) ?? 99) >= 18 && ! in_array($d->fields['asked_by'] ?? '', ['police', 'court'], true) ? optional($c->patient)->name : ''])
            @include('registers.partials.f', ['k' => 'handed_id', 'label' => __('reg.f_handed_id'), 'pre' => 'h' . $d->id, 'max' => 60, 'hint' => __('reg.ph_id')])
        @endcomponent
    @endforeach
@endif
@include('registers.partials.js')
@endsection
