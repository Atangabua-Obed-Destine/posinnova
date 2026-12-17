@extends('layouts.app')
@section('title', __('fluid.round_title'))

@section('content')
@include('medicine_chart.partials.style')
@include('fluid.partials.style')
@php
    $F = \App\Utils\FluidBalance::class;
    $may_rec = $F::mayRecord();
    $n_alerts = collect($board)->filter(fn ($p) => $p['alerts'])->count();
    $n_drips = collect($board)->sum(fn ($p) => count($p['running']));
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('fluid.round_title') <small>@lang('fluid.round_sub')</small></h1></section>
<section class="content" id="fl_round">
    @include('medicine_chart.partials.tabs', ['on' => 'fluids'])
    <div class="mc-figs">
        <div><small>@lang('fluid.n_drips')</small><b>{{ $n_drips }}</b></div>
        <div><small>@lang('fluid.n_alerts')</small><b class="{{ $n_alerts ? 'mc-red' : '' }}">{{ $n_alerts }}</b></div>
        <div><small>@lang('fluid.n_patients')</small><b>{{ count($board) }}</b></div>
    </div>
    @forelse ($board as $p)
        @php
            $a = $p['adm']; $pd = optional($a->patient)->patientDetails; $t = $p['today']; $u = $p['urine']; $o = $p['order'];
            $age = \App\Utils\FluidBalance::age($a);
            $who = ['adm' => $a->id, 'name' => (string) optional($a->patient)->name, 'file' => (string) optional($pd)->file_number,
                'place' => trim(optional($a->ward)->name . ($a->bed ? ' · ' . __('medchart.bed', ['bed' => $a->bed->bed_number]) : '')), 'child' => $age !== null && $age < 12];
        @endphp
        <div class="fl-p {{ $p['alerts'] ? 'warn' : '' }}" data-adm="{{ $a->id }}">
            <div class="mc-top"><b class="n">{{ optional($a->patient)->name }}</b> <span class="fl-mute">{{ $who['file'] }} · {{ $who['place'] }}</span>
                <a class="btn btn-default btn-sm go" href="{{ url('admissions/' . $a->id) }}#adm_fluid">@lang('fluid.open_chart')</a></div>
            @foreach ($p['alerts'] as $al)<div class="fl-al {{ in_array($al['k'], ['over', 'low', 'none', 'limit'], true) ? 'r' : 'a' }}" style="margin-top:8px"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span>{{ $al['text'] }}</span></div>@endforeach
            <p style="margin:8px 0">{{ __('fluid.since', ['time' => $p['from']->format('H:i')]) }}
                <b class="in" style="color:#1d4ed8">{{ __('fluid.in_short') }} {{ $F::ml($t['total_in']) }}</b> ·
                <b style="color:#93370d">{{ __('fluid.out_short') }} {{ $F::ml($t['total_out']) }}</b> ·
                <b>{{ __('fluid.balance') }} {{ ($t['balance'] > 0 ? '+' : '') . $F::ml($t['balance']) }}</b>
                @if ($u && $o && $o->measure_urine) · {{ __('fluid.urine_last', ['h' => $F::hours($u['hours'])]) }}: {{ $u['ml'] }} ml @endif
                @if ($p['last'])<br><small class="fl-mute">{{ __('fluid.last_written', ['time' => $p['last']->format($p['last']->isToday() ? 'H:i' : 'd/m H:i')]) }}</small>@endif
                @if ($o && $o->every_hours)<small class="fl-mute"> · {{ __('fluid.o_every', ['h' => $o->every_hours]) }}</small>@endif</p>
            @foreach ($p['running'] as $r)@include('fluid.partials.drip')@endforeach
            @if ($may_rec)
                <div class="fl-quick" style="margin:8px 0 0">
                    <button type="button" class="btn btn-default btn-sm" data-fl="write" data-dir="out" data-way="urine" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-flask" aria-hidden="true"></i> @lang('fluid.q_urine')</button>
                    <button type="button" class="btn btn-default btn-sm" data-fl="write" data-dir="in" data-way="mouth" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-glass-whiskey" aria-hidden="true"></i> @lang('fluid.q_drink')</button>
                    <button type="button" class="btn btn-default btn-sm" data-fl="write" data-dir="" data-way="" data-x="{{ json_encode($who, JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-plus" aria-hidden="true"></i> @lang('fluid.q_other')</button>
                    <button type="button" class="btn btn-default btn-sm" data-fl="start" data-x="{{ json_encode($who + ['fluids' => $F::fluidsOnChart($a), 'factor' => $who['child'] ? 60 : (int) \App\Utils\ClinicSettings::get($a->business_id, 'fluid_drops_ml')], JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-prescription-bottle" aria-hidden="true"></i> @lang('fluid.put_up')</button>
                </div>
            @endif
        </div>
    @empty
        <div class="mc-p quiet text-center" style="padding:30px">@lang('fluid.round_none')</div>
    @endforelse
    <p class="mc-mute"><small>{{ __('fluid.round_help') }} {{ __('medchart.updated', ['time' => now()->format('H:i')]) }}</small></p>
</section>
@include('fluid.partials.windows')
@endsection

@section('javascript')
<script>
// up to date without losing what is being written
setInterval(function () { if (! document.hidden && ! document.querySelector('.modal.in')) { location.reload(); } }, 150000);
</script>
@endsection
