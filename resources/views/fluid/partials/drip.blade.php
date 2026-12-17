{{-- A bag up on a drip. $r: App\Utils\FluidBalance::dripNow, $who: the patient for the windows (adm, name, place) --}}
@php
    $dd = $r['d'];
    $dx = json_encode($who + ['drip' => $dd->id, 'fluid' => $dd->fluid . ' ' . $dd->volume_ml . ' ml', 'volume' => $dd->volume_ml, 'left' => $r['left'], 'factor' => (int) $dd->drop_factor,
        'ml_h' => $r['ml_h'], 'last_ml_h' => collect($dd->rates)->reverse()->first(fn ($x) => (float) $x[1] > 0)[1] ?? null, 'since' => $dd->started_at->format('Y-m-d H:i')], JSON_UNESCAPED_UNICODE);
@endphp
<div class="fl-drip {{ $r['state'] }}" data-drip="{{ $dd->id }}">
    <div class="fl-dt"><strong><i class="fas fa-prescription-bottle" aria-hidden="true"></i> {{ $dd->fluid }} {{ $dd->volume_ml }} ml</strong>
        @if ($dd->added)<span>+ {{ $dd->added }}</span>@endif
        <span class="fl-st {{ $r['state'] }}">{{ __('fluid.state_' . $r['state']) }}</span></div>
    <div class="fl-rate">
        @if ($r['ml_h'] > 0)
            <span class="big">{{ $r['drops'] }} <small>@lang('fluid.drops_min')</small></span>
            <span>{{ $r['ml_h'] + 0 }} ml/h · {{ __('fluid.set_n', ['n' => $dd->drop_factor]) }}</span>
        @else
            <span class="big" style="color:#374151">0 <small>@lang('fluid.drops_min')</small></span>
        @endif
    </div>
    <div class="fl-bar" role="img" aria-label="{{ __('fluid.run_in', ['in' => $r['in'], 'left' => $r['left']]) }}"><span style="width:{{ $r['pct'] }}%"></span></div>
    <small class="fl-mute">{{ __('fluid.run_in', ['in' => $r['in'], 'left' => $r['left']]) }}
        @if ($r['end']) · <b>{{ __($r['state'] === 'over' ? 'fluid.should_end' : 'fluid.ends', ['time' => $r['end']->format($r['end']->isToday() ? 'H:i' : 'd/m H:i')]) }}</b>@endif
        · {{ __('fluid.up_since', ['time' => $dd->started_at->format($dd->started_at->isToday() ? 'H:i' : 'd/m H:i'), 'name' => trim(optional($dd->startedBy)->first_name)]) }}</small>
    @if ($may_rec)
        <div class="fl-tools">
            <button type="button" class="btn btn-sm {{ in_array($r['state'], ['soon', 'over'], true) ? 'btn-warning' : 'btn-default' }}" data-fl="stop" data-x="{{ $dx }}"><i class="fas fa-check" aria-hidden="true"></i> @lang('fluid.take_down')</button>
            @if ($r['ml_h'] > 0)
                <button type="button" class="btn btn-sm btn-default" data-fl="speed" data-x="{{ $dx }}"><i class="fas fa-tachometer-alt" aria-hidden="true"></i> @lang('fluid.change_speed')</button>
                <button type="button" class="btn btn-sm btn-default" data-fl="speed" data-pause="1" data-x="{{ $dx }}"><i class="fas fa-pause" aria-hidden="true"></i> @lang('fluid.pause')</button>
            @else
                <button type="button" class="btn btn-sm btn-primary" data-fl="speed" data-x="{{ $dx }}"><i class="fas fa-play" aria-hidden="true"></i> @lang('fluid.run_again')</button>
            @endif
        </div>
    @endif
</div>
