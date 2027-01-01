@extends('layouts.app')
@section('title', __('sickle.menu'))

@section('content')
@include('acts.style')
@php $S = \App\Utils\SickleCare::class; $u = fn ($f) => url('registers/sickle/' . $f->id); $doc = $S::isDoctor(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('sickle.menu')</h1></section>
<section class="content th-page rg-page" id="rs_board">
    @include('registers.sickle.tabs', ['on' => 'board'])
    @if ($crises->isNotEmpty())<div class="th-card now" id="crises"><h3>@lang('sickle.h_crises') <span class="mc-mute">{{ $crises->count() }}</span></h3>@foreach ($crises as $c)@include('acts.row', ['p' => $c->file->patient, 'url' => $u($c->file), 'sub' => $S::words($c->kinds, 'k_') . ' · ' . $c->came_at->format('d/m H:i') . ' · ' . __('sickle.o_' . $c->outcome) . ($c->danger && ! $c->seen_at ? ' · ' . __('sickle.no_doctor') : ''), 'tag' => $c->danger ? ['urgent', $S::words($c->danger, 'dg_')] : null, 'wa' => null, 'call' => 0])@endforeach</div>@endif
    <div class="th-card"><h3>@lang('dental.h_today') <span class="mc-mute">{{ $today->count() }}</span></h3>@forelse ($today as $f)@include('acts.row', ['p' => $f->patient, 'url' => $u($f), 'sub' => $f->number . ' · ' . $S::typeWords($f), 'tag' => null, 'wa' => null, 'call' => 0])@empty<p class="mc-mute">@lang('dental.none_today')</p>@endforelse</div>
    @if ($late->isNotEmpty())<div class="th-card warn" id="late"><h3>@lang('dental.h_missed') <span class="mc-mute">{{ $late->count() }}</span></h3>@foreach ($late as $f)@include('acts.row', ['p' => $f->patient, 'url' => $u($f), 'sub' => __('dental.was_due', ['date' => $f->next_on->format('d/m/Y')]) . ' · ' . $S::typeWords($f), 'tag' => null, 'wa' => $S::reminder($f, $clinic), 'call' => 1])@endforeach</div>@endif
    @if ($enter)<div class="th-card" id="enter"><h3>@lang('sickle.h_enter') <span class="mc-mute">{{ count($enter) }}</span></h3><p class="mc-mute">@lang('sickle.h_enter_h')</p>@foreach ($enter as $x)<div class="bl-line"><div class="m"><b>{{ $x['contact']->name }}</b> <span class="mc-mute">{{ optional($x['contact']->patientDetails)->file_number }}</span><div>{{ __('sickle.by_' . $x['why'], ['date' => $x['on']->format('d/m/Y')]) }}</div></div>
        <div class="go"><button type="button" class="btn btn-default" data-th-open="w_pass" data-set="{{ json_encode(['contact_id' => $x['contact']->id, 'who' => $x['contact']->name]) }}">@lang('sickle.pass')</button><a class="btn btn-primary" href="{{ url('registers/sickle/new?contact_id=' . $x['contact']->id) }}">@lang('sickle.new')</a></div></div>@endforeach</div>@endif
</section>
@component('blood.partials.win', ['id' => 'w_pass', 'title' => __('sickle.pass'), 'url' => url('registers/sickle/pass'), 'save' => __('messages.save')])<input type="hidden" name="contact_id"><p style="margin-top:0"><b data-say="who"></b></p>@include('registers.partials.f', ['k' => 'pass_why', 'label' => __('sickle.f_pass'), 'need' => 1, 'pre' => 'sp_', 'hint' => __('sickle.f_pass_x')])@endcomponent
@include('acts.js')
@endsection
