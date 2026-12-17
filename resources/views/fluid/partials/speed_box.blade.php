{{-- The speed of a drip: hours (or ml an hour), the giving set, and what it makes in drops. $k: s (put up) | p (change) --}}
<div class="fl-speed" data-k="{{ $k }}">
    <div class="form-group"><label class="fl-hl" for="fl_{{ $k }}_h">@lang('fluid.run_over')</label>
        <div class="fl-amt"><input type="number" inputmode="decimal" min="0.25" max="72" step="0.25" class="form-control" id="fl_{{ $k }}_h" name="hours"> <b>@lang('fluid.hours_unit')</b></div>
        <div class="fl-pick">@foreach ([1, 2, 4, 6, 8, 12, 24] as $h)<button type="button" data-h="{{ $h }}">{{ $h }} h</button>@endforeach</div></div>
    <div class="form-group"><label for="fl_{{ $k }}_r">@lang('fluid.or_ml_h')</label>
        <div class="fl-amt"><input type="number" inputmode="decimal" min="1" max="2000" step="0.5" class="form-control" id="fl_{{ $k }}_r" name="ml_h"> <b>ml/h</b></div></div>
    <div class="form-group"><span class="fl-l">@lang('fluid.giving_set')</span><div class="mc-ch">
        @foreach (\App\Utils\FluidBalance::FACTORS as $fc)<label><input type="radio" name="{{ $k }}_factor" value="{{ $fc }}" {{ $fc === 20 ? 'checked' : '' }} {{ $k === 'p' ? 'disabled' : '' }}>{{ __('fluid.set_' . $fc) }}</label>@endforeach</div></div>
    <div class="fl-calc" aria-live="polite"></div>
</div>
