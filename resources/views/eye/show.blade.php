@extends('layouts.app')
@section('title', $p->name . ' · ' . __('eye.menu'))

@section('content')
@include('eye.style')
@php $E = \App\Utils\EyeCare::class; $R = \App\Utils\Registers::class; $first = true; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $p->name }} <small>{{ $R::line($p, false) }}</small></h1></section>
<section class="content th-page rg-page" id="ey_page">
    <p class="no-print"><a href="{{ url('eyes') }}">&larr; @lang('eye.menu')</a>@can('patient.view') · <a href="{{ url('patients/' . $p->id) }}">@lang('dental.the_file')</a>@endcan</p>
    @if ($dead)<div class="ac-strip">@lang('reg.e_dead')</div>@elseif ($work)<div class="th-bar no-print"><a class="btn btn-success" href="{{ url('eyes/' . $p->id . '/new') }}" id="ey_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('eye.new')</a></div>@endif
    @forelse ($exams as $x)@php $u = url('eyes/exams/' . $x->id); $w = $x->struck_at ? [] : $E::worries($x->setRelation('patient', $p)); $go = $work && ! $x->struck_at; @endphp
    <div class="th-card {{ collect($w)->contains(fn ($y) => $y[0]) && $first ? 'now' : '' }} {{ $x->struck_at ? 'ac-struck' : '' }}"><h3><b>{{ $x->seen_on->format('d/m/Y') }}</b> <span class="mc-mute">{{ trim((string) optional($x->by)->user_full_name) }}</span>@if (! $x->struck_at)<span class="go no-print">@if ($x->glasses)<a class="btn btn-default" href="{{ $u }}/paper/glasses" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('eye.pp_glasses')</a>@endif<a class="btn btn-default" href="{{ $u }}/paper/sight" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('eye.pp_sight')</a></span>@endif</h3>
        @if ($x->struck_at)<p class="mc-mute">@lang('dental.struck') {{ $x->struck_why }}</p>@else
        @foreach ($w as [$hot, $t])<div style="color:#b42318;font-weight:600">{{ $t }}</div>@endforeach
        <table class="ey-t" style="margin-top:8px"><tr><th></th><th>@lang('eye.eye_r')</th><th>@lang('eye.eye_l')</th></tr>
            @foreach (['va', 'own', 'pin'] as $k)@if ($x->{$k . '_r'} || $x->{$k . '_l'})<tr><th>{{ __('eye.f_' . $k) }}</th><td>{{ $E::sight($x->{$k . '_r'}) }}</td><td>{{ $E::sight($x->{$k . '_l'}) }}</td></tr>@endif @endforeach
            @if ($x->near_r || $x->near_l)<tr><th>@lang('eye.f_near')</th><td>{{ $E::near($x->near_r) }}</td><td>{{ $E::near($x->near_l) }}</td></tr>@endif
            @if ($x->iop_r !== null || $x->iop_l !== null)<tr><th>@lang('eye.f_iop')</th><td>{{ $x->iop_r !== null ? $x->iop_r + 0 . ' mmHg' : '' }}</td><td>{{ $x->iop_l !== null ? $x->iop_l + 0 . ' mmHg' : '' }}</td></tr>@endif
            @if ($x->glasses)<tr><th>@lang('eye.glasses')</th><td><b>{{ $E::lensWords($x, 'r') }}</b></td><td><b>{{ $E::lensWords($x, 'l') }}</b></td></tr>@if ($x->best_r || $x->best_l)<tr><th>@lang('eye.f_best')</th><td>{{ $E::sight($x->best_r) }}</td><td>{{ $E::sight($x->best_l) }}</td></tr>@endif @endif</table>
        @if ($x->glasses)<p style="margin:8px 0 0">{{ collect([__('eye.u_' . $x->for_what), $x->lens ? collect(explode(',', $x->lens))->map(fn ($k) => __('eye.l_' . $k))->implode(', ') : null, $x->pd ? __('eye.pd_is', ['n' => $x->pd + 0]) : null, __('eye.until', ['date' => $x->until_on->format('d/m/Y')])])->filter()->implode(' · ') }}</p>
            <p style="margin:6px 0 0">@if ($x->making)<span class="th-tag {{ ['given' => 'ok', 'ready' => 'run'][$x->making] ?? '' }}">{{ __('eye.mk_' . $x->making) }}</span> {{ collect([$x->making === 'ordered' && $x->due_on ? __('eye.due_is', ['date' => $x->due_on->format('d/m/Y')]) : null, $x->making === 'given' ? $x->given_on->format('d/m/Y') : null, $x->frame, $x->maker, $x->making_note])->filter()->implode(' · ') }}@else<span class="mc-mute">@lang('eye.not_ordered')</span>@endif</p>@endif
        @if ($x->note)<p style="white-space:pre-line;margin:8px 0 0">{{ $x->note }}</p>@endif @if ($x->advice)<p style="white-space:pre-line;margin:8px 0 0"><b>@lang('eye.f_advice')</b> {{ $x->advice }}</p>@endif @if ($x->why)<p class="mc-mute" style="margin:6px 0 0">{{ __('icu.why_is', ['why' => $x->why]) }}</p>@endif
        @if ($go)<div class="th-bar no-print" style="margin:10px 0 0">
            @if ($x->glasses)@if (in_array($x->making, [null, 'dropped'], true) && ! $dead)<button type="button" class="btn btn-primary" data-th-open="w_order{{ $x->id }}">@lang('eye.do_order')</button>@endif
            @if ($x->making === 'ordered')<button type="button" class="btn btn-primary" data-th-post="{{ $u }}/ready" data-q="{{ __('eye.ready_q') }}">@lang('eye.mk_ready')</button>@endif
            @if (in_array($x->making, ['ordered', 'ready'], true))<button type="button" class="btn btn-success" data-th-post="{{ $u }}/given" data-q="{{ __('eye.given_q') }}">@lang('eye.mk_given')</button><button type="button" class="btn btn-default" data-th-open="w_dropped{{ $x->id }}">@lang('eye.do_drop')</button>@endif
            @if ($x->making === 'ready' && ($wa = $E::message($x, $clinic, 'ready')))<a class="btn btn-default" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" style="color:#15803d" aria-hidden="true"></i> @lang('eye.tell')</a>@endif
            @if (in_array($x->making, ['ready', 'given'], true))<button type="button" class="btn btn-default" data-th-post="{{ $u }}/undo" data-q="{{ __('eye.undo_q') }}">@lang('eye.undo')</button>@endif @endif
            @if ($first && ! $dead)<button type="button" class="btn btn-default" data-th-open="w_next{{ $x->id }}">{{ $x->next_on ? __('dental.next_is', ['date' => $x->next_on->format('d/m/Y')]) : __('dental.do_next') }}</button>@endif
            @if ($E::mayStrike($x))<button type="button" class="btn btn-default" data-th-open="w_strike{{ $x->id }}">@lang('dental.strike')</button>@endif</div>@endif
        @php $first = false; @endphp @endif</div>
    @if ($go)
        @if ($x->glasses)@component('blood.partials.win', ['id' => 'w_order' . $x->id, 'title' => __('eye.do_order'), 'url' => $u . '/order', 'save' => __('messages.save')])<p style="margin-top:0">@lang('eye.order_h')</p>@include('registers.partials.f', ['k' => 'frame', 'label' => __('eye.f_frame'), 'type' => 'text', 'max' => 150, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'eo' . $x->id, 'v' => null])@include('registers.partials.f', ['k' => 'maker', 'label' => __('eye.f_maker'), 'type' => 'text', 'max' => 120, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'eo' . $x->id, 'v' => null])@include('registers.partials.f', ['k' => 'due_on', 'label' => __('eye.f_due'), 'type' => 'date', 'max' => 10, 'need' => 0, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'eo' . $x->id, 'v' => null])@endcomponent
        @component('blood.partials.win', ['id' => 'w_dropped' . $x->id, 'title' => __('eye.do_drop'), 'url' => $u . '/dropped', 'save' => __('eye.do_drop')])@include('registers.partials.f', ['k' => 'making_note', 'label' => __('dental.f_why'), 'type' => 'text', 'max' => 190, 'need' => 1, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'ed' . $x->id, 'v' => null])@endcomponent @endif
        @component('blood.partials.win', ['id' => 'w_next' . $x->id, 'title' => __('dental.do_next'), 'url' => $u . '/next', 'save' => __('messages.save')])@include('registers.partials.f', ['k' => 'next_on', 'label' => __('eye.f_next'), 'type' => 'date', 'max' => 10, 'need' => 0, 'help' => __('dental.next_h'), 'hint' => '', 'unit' => null, 'pre' => 'en' . $x->id, 'v' => optional($x->next_on)->toDateString()])@endcomponent
        @component('blood.partials.win', ['id' => 'w_strike' . $x->id, 'title' => __('dental.strike'), 'url' => $u . '/strike', 'save' => __('dental.strike'), 'cls' => 'btn-danger'])@include('registers.partials.f', ['k' => 'why_strike', 'label' => __('dental.f_why'), 'type' => 'text', 'max' => 190, 'need' => 1, 'help' => null, 'hint' => '', 'unit' => null, 'pre' => 'ex' . $x->id, 'v' => null])@endcomponent
    @endif
    @empty<div class="th-card"><p class="mc-mute">@lang('eye.none')</p></div>@endforelse
</section>
@include('acts.js')
@endsection
