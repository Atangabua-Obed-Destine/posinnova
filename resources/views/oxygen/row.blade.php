{{-- one patient on oxygen. $c (OxygenCourse), $s (App\Utils\OxygenCare::state), $board: on the page of all patients --}}
@php
    $O = \App\Utils\OxygenCare::class; $f = $s['flow']; $src = $s['source']; $pd = optional($c->patient)->patientDetails; $red = collect($s['alerts'])->contains('red', true);
    $ox_v = ['who' => trim(optional($c->patient)->name . ' · ' . $O::place($c), ' ·'), 'ward' => (int) optional($c->admission)->ward_id, 'source' => $f->source_id, 'src' => $O::label($src), 'bottle' => $src->kind === 'bottle', 'bar' => $src->kind === 'bottle' ? round($O::gauge($src)) : null,
        'device' => $f->device, 'lpm' => $f->lpm, 'goal' => $c->goal, 'min' => $c->target_min, 'max' => $c->target_max, 'every' => $c->every_h, 'note' => $c->order_note];
    $ox_b = fn ($w) => 'data-th-open="ox_' . $w . '" data-url="' . url('oxygen/courses/' . $c->id . '/' . $w) . '" data-v="' . e(json_encode($ox_v, JSON_UNESCAPED_UNICODE)) . '"';
@endphp
<div class="th-card ox-card {{ $red ? 'warn' : '' }}" id="ox{{ $c->id }}">
    <h3><i class="fas fa-lungs" style="color:{{ $red ? '#b42318' : '#0e7490' }}" aria-hidden="true"></i> @if (! empty($board))<a href="{{ $O::url($c) }}" style="color:#111827">{{ optional($c->patient)->name }}</a> <span class="th-sub">{{ optional($pd)->file_number }} · {{ $O::place($c) }}</span>@else @lang('oxygen.on_oxygen')@endif
        <span class="go"><a class="btn btn-default btn-sm" target="_blank" href="{{ url('oxygen/courses/' . $c->id . '/sheet') }}" title="@lang('oxygen.sheet')" aria-label="@lang('oxygen.sheet')"><i class="fas fa-print" aria-hidden="true"></i></a></span></h3>
    @foreach ($s['alerts'] as $al)<div class="ox-al {{ $al['red'] ? 'r' : 'a' }}"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span>{{ $al['text'] }}</span></div>@endforeach
    <div class="ox-3">
        <div><small>@lang('oxygen.flow')</small><b>{{ $O::n($f->lpm) }} L/min</b><span>{{ __('oxygen.d_' . $f->device) }}</span></div>
        <div><small>{{ $O::label($src) }}</small>@if ($src->kind === 'bottle')<b class="{{ $s['end']->lte(now()->addMinutes($O::warnMin($c->business_id))) ? 'mc-red' : '' }}">{{ $s['end']->lte(now()) ? __('oxygen.should_be_empty') : __('oxygen.ends', ['time' => $O::clock($s['end'])]) }}</b><span>{{ __('oxygen.about_left', ['bar' => round($O::gauge($src)), 'span' => $O::span(now()->diffInMinutes($s['end'], false))]) }}</span>@else<b>@lang('oxygen.no_end')</b><span>{{ $src->max_lpm ? __('oxygen.gives', ['n' => $O::n($src->max_lpm)]) : __('oxygen.k_wall') }}</span>@endif</div>
        <div><small>@lang('oxygen.blood')</small>@if ($s['spo2'])<b class="{{ $s['spo2']['v'] < $c->target_min ? 'mc-red' : '' }}">{{ $s['spo2']['v'] }} %</b><span>{{ $O::clock($s['spo2']['at']) }}{{ $s['spo2']['at']->lt($c->started_at) ? ', ' . __('oxygen.before') : '' }} · {{ __('oxygen.target', ['min' => $c->target_min, 'max' => $c->target_max]) }}</span>@else<b class="mc-amber">—</b><span>{{ __('oxygen.target', ['min' => $c->target_min, 'max' => $c->target_max]) }}</span>@endif</div>
    </div>
    @if ($s['tip'])<p class="ox-tip"><i class="fas fa-lightbulb" aria-hidden="true"></i> {{ $s['tip'] }}</p>@endif
    <p>@if ($c->ordered_by)<i class="fas fa-user-md" aria-hidden="true"></i> {{ __('oxygen.by_doctor', ['name' => trim(optional($c->doctor)->user_full_name), 'goal' => __('oxygen.g_' . $c->goal)]) }}@if ($c->order_note): <b>{{ $c->order_note }}</b>@endif @else<span class="mc-amber"><i class="fas fa-user-md" aria-hidden="true"></i> @lang('oxygen.no_order')</span>@endif
        <span class="mc-mute">· {{ $s['late'] ? __('oxygen.every', ['h' => $c->every_h]) : __('oxygen.next', ['time' => $O::clock($s['due'])]) }}</span></p>
    @if ($O::mayGive())
        <div class="ox-acts"><button type="button" class="btn btn-success ox-w" {!! $ox_b('check') !!}><i class="fas fa-check" aria-hidden="true"></i> @lang('oxygen.do_check')</button>
            <button type="button" class="btn btn-default ox-w" {!! $ox_b('change') !!}><i class="fas fa-exchange-alt" aria-hidden="true"></i> @lang('oxygen.do_change')</button>
            @if ($O::mayOrder())<button type="button" class="btn {{ $c->ordered_by ? 'btn-default' : 'btn-primary' }} ox-w" {!! $ox_b('order') !!}><i class="fas fa-user-md" aria-hidden="true"></i> @lang('oxygen.do_order')</button>@endif
            <button type="button" class="btn btn-default ox-w" {!! $ox_b('stop') !!}><i class="fas fa-stop" aria-hidden="true"></i> @lang('oxygen.do_stop')</button></div>
    @endif
    <details><summary>{{ __('oxygen.since', ['time' => $O::clock($c->started_at), 'span' => $O::span($c->started_at->diffInMinutes(now()))]) }}</summary>@include('oxygen.history')</details>
</div>
