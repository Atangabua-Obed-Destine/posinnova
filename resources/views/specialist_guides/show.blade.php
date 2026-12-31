@extends('layouts.app')
@section('title', $g->name)

@section('content')
@include('theatre.partials.style')
<style>.th-page .go a.btn { display: inline-flex; align-items: center; justify-content: center; }</style>
@php $K = \App\Utils\SpecialistGuides::class; $u = 'specialist-guides/' . $g->id; $link = route('guide.show', $g->slug); $old = $places->filter(fn ($p) => $K::stale($p)); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $g->name }} <small>{{ $g->subtitle }}</small></h1></section>
<section class="content th-page rg-page">
    <p><a href="{{ url('specialist-guides') }}">&larr; @lang('sguide.menu')</a></p>
    <div class="th-card"><h3><span class="th-tag {{ $g->is_public ? 'ok' : '' }}">{{ __($g->is_public ? 'sguide.public' : 'sguide.hidden') }}</span><span class="go"><button type="button" class="btn btn-default" data-th-open="w_set">@lang('sguide.settings')</button></span></h3>
        <p style="overflow-wrap:anywhere;font-size:16px"><a href="{{ $link }}" target="_blank" rel="noopener">{{ $link }}</a></p>
        <p class="mc-mute">{{ __($g->is_public ? 'sguide.public_h' : 'sguide.hidden_h') }}@if ($super && $names) · {{ __('sguide.kept_by', ['who' => $names]) }}@endif</p>
        <div class="th-bar" style="margin-bottom:0"><a class="btn btn-default" href="{{ route('guide.poster', $g->slug) }}" target="_blank" rel="noopener"><i class="fas fa-print" aria-hidden="true"></i> @lang('sguide.poster')</a><a class="btn btn-default" href="https://wa.me/?text={{ rawurlencode($g->name . "\n" . $link) }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> @lang('sguide.share')</a></div></div>
    <div class="th-bar"><button type="button" class="btn btn-primary" data-th-open="w_place" id="sg_add">@lang('sguide.add_place')</button><button type="button" class="btn btn-default" data-th-open="w_import">@lang('sguide.import')</button></div>
    @if ($old->isNotEmpty())<div class="th-warn">{{ trans_choice('sguide.n_stale', $old->count(), ['n' => $old->count(), 'd' => $K::STALE]) }}</div>@endif
    @if ($places->isEmpty())<p class="mc-mute">@lang('sguide.no_place')</p>@endif
    @foreach ($places as $p)
        @php $pu = $u . '/places/' . $p->id; $own = $live[$p->id] ?? []; $has = collect($own)->map(fn ($x) => $x['service'] . $K::plain($x['own']))->all(); @endphp
        <div class="th-card sg-place" id="p{{ $p->id }}"><h3>{{ $p->name }}@if ($p->town) <small>{{ $p->town }}</small>@endif <span class="go"><button type="button" class="btn btn-default" data-th-open="w_p{{ $p->id }}">@lang('messages.edit')</button><a class="btn btn-default" href="{{ url($pu . '/line') }}">@lang('sguide.add_line')</a></span></h3>
            <p class="mc-mute">{{ collect([$p->phone, $p->whatsapp ? 'WhatsApp ' . $p->whatsapp : null, $p->checked_on ? __('sguide.checked_on', ['date' => $p->checked_on->format('d/m/Y')]) : null])->filter()->implode(' · ') }}
                @if ($p->lines->isNotEmpty())<button type="button" class="btn btn-xs {{ $K::stale($p) ? 'btn-warning' : 'btn-default' }}" style="min-height:34px" data-th-post="{{ url($pu . '/checked') }}">@lang('sguide.still_right')</button>@endif</p>
            @foreach ($own as $x)<div class="bl-line"><div class="m"><b>{{ $K::serviceName($x['service'], $x['own']) }}</b> <span class="th-tag ok">@lang('sguide.live')</span><div>{{ $x['doctor'] }} · {{ collect($x['says'])->map(fn ($s) => trim($s['days'] . ' ' . $s['times']))->implode(' · ') }}</div></div></div>@endforeach
            @foreach ($p->lines->sortBy(fn ($l) => $K::plain($K::serviceName($l->service, $l->own_name))) as $l)
                @php $over = in_array($l->service . $K::plain($l->own_name), $has, true); $next = $K::next($l); @endphp
                <div class="bl-line" {!! $over ? 'style="opacity:.75"' : '' !!}><div class="m"><b>{{ $K::serviceName($l->service, $l->own_name) }}</b><div>{{ collect([$K::words($l), $K::times($l->from_time, $l->to_time), $l->phone, $l->note])->filter()->implode(' · ') }}</div>
                        @if ($over)<div class="mc-mute">@lang('sguide.replaced')</div>@elseif ($next)<div class="mc-mute">{{ __('sguide.next', ['date' => \App\Utils\VisitingDays::dayWords($next)]) }}</div>@endif</div>
                    <div class="go"><a class="btn btn-default" href="{{ url($pu . '/line/' . $l->id) }}">@lang('messages.edit')</a><button type="button" class="btn btn-default" data-th-post="{{ url($pu . '/line/' . $l->id . '/remove') }}" data-q="@lang('sguide.q_line')">@lang('messages.delete')</button></div></div>@endforeach
            <details style="margin-top:8px"><summary style="cursor:pointer;color:#0e7490">{{ __($p->business_id ? 'sguide.h_joined' : 'sguide.h_code') }}</summary>
                @if ($p->business_id)<p style="margin:8px 0">{{ __('sguide.joined', ['name' => optional($p->business)->name, 'date' => optional($p->joined_at)->format('d/m/Y')]) }}@if (! $own) <b>@lang('sguide.joined_empty')</b>@endif</p><button type="button" class="btn btn-default" data-th-post="{{ url($pu . '/part') }}" data-q="@lang('sguide.q_part')">@lang('sguide.part')</button>
                @else<p style="margin:8px 0">@lang('sguide.code_h')</p><p style="font-size:22px;font-weight:800;letter-spacing:.12em" class="sg-code">{{ substr($p->code, 0, 4) }}-{{ substr($p->code, 4) }}</p>@endif</details>
            <p style="margin:10px 0 0"><button type="button" class="btn btn-link" style="padding:0;color:#b42318" data-th-post="{{ url($pu . '/remove') }}" data-q="@lang('sguide.q_place')">@lang('sguide.remove_place')</button></p></div>
    @endforeach
    @php $sent = \App\Utils\HospitalReferrals::counts($g); @endphp
    @if ($sent)<div class="th-card" id="sg_sent"><h3>@lang('refer.g_title')</h3><p class="mc-mute">@lang('refer.g_h')</p><div class="rg-tbl"><table class="th-tbl"><thead><tr><th>@lang('sguide.f_service')</th><th>@lang('refer.g_sent')</th><th>@lang('refer.g_came')</th><th>@lang('refer.g_answered')</th></tr></thead><tbody>@foreach ($sent as $nm => $x)<tr><td>{{ $nm }}</td><td>{{ $x[0] }}</td><td>{{ $x[1] }}</td><td>{{ $x[2] }}</td></tr>@endforeach</tbody></table></div></div>@endif
    @if ($super && $places->isEmpty())<button type="button" class="btn btn-default" data-th-post="{{ url($u . '/delete') }}" data-q="@lang('sguide.q_guide')">@lang('sguide.remove_guide')</button>@endif
</section>
@component('blood.partials.win', ['id' => 'w_set', 'title' => __('sguide.settings'), 'url' => url($u), 'save' => __('messages.save')])@include('specialist_guides.settings')@endcomponent
@component('blood.partials.win', ['id' => 'w_place', 'title' => __('sguide.add_place'), 'url' => url($u . '/places'), 'save' => __('messages.save')])@include('specialist_guides.place', ['p' => null])@endcomponent
@foreach ($places as $p)@component('blood.partials.win', ['id' => 'w_p' . $p->id, 'title' => $p->name, 'url' => url($u . '/places/' . $p->id), 'save' => __('messages.save')])@include('specialist_guides.place')@endcomponent @endforeach
@component('blood.partials.win', ['id' => 'w_import', 'title' => __('sguide.import'), 'url' => url($u . '/import'), 'save' => __('sguide.import_go')])
    <p style="margin-top:0">@lang('sguide.import_h')</p><p style="font-weight:700">{{ collect($K::COLUMNS)->map(fn ($c) => __('sguide.c_' . $c))->implode(' | ') }}</p><p class="mc-mute">@lang('sguide.import_x')</p>
    <div class="form-group" data-f="table"><label for="sg_table">@lang('sguide.f_table') *</label><textarea name="table" id="sg_table" rows="9" class="form-control" style="font-family:monospace;white-space:pre;overflow-x:auto" spellcheck="false"></textarea><div class="err" role="alert" style="white-space:pre-line"></div></div>
@endcomponent
@include('registers.partials.js')
@endsection
