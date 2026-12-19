{{--
    PosInnova after birth: what is checked on the mother ($who = mother) or a baby ($who = baby). Every field may be left
    empty. $live: the standing checks of this person (hints "Last: …"); $given: birth care already done (baby).
--}}
@php
    $P = \App\Utils\Postnatal::class;
    $L = collect($live ?? []);
    $hint = function ($col, $fmt = null) use ($L) {
        $c = $L->filter(fn ($x) => $x->$col !== null)->last();
        if (! $c) {
            return '';
        }
        $v = $fmt ? $fmt($c->$col, $c) : $c->$col;

        return '<span class="lb-last">' . e(__('postnatal.last_was', ['v' => $v, 'time' => $c->observed_at->format('d/m H:i')])) . '</span>';
    };
    $chips = function ($name, array $opts, array $bad = []) {
        $h = '<div class="lb-chips" role="radiogroup" aria-label="' . e(__('postnatal.f_' . $name)) . '">';
        foreach ($opts as $v) {
            $h .= '<label class="lb-chip' . (in_array((string) $v, $bad, true) ? ' bad' : '') . '"><input type="radio" name="' . $name . '" value="' . e($v) . '"'
                . ((string) old($name) === (string) $v ? ' checked' : '') . '><span>' . e(__('postnatal.o_' . $name . '_' . $v)) . '</span></label>';
        }

        return $h . '</div>';
    };
    $yn = function ($name) {
        $h = '<div class="lb-chips" role="radiogroup" aria-label="' . e(__('postnatal.f_' . $name)) . '">';
        foreach (['0' => __('postnatal.no'), '1' => __('postnatal.yes')] as $v => $t) {
            $h .= '<label class="lb-chip' . ($v === '1' ? ' bad' : '') . '"><input type="radio" name="' . $name . '" value="' . $v . '"' . ((string) old($name) === (string) $v ? ' checked' : '') . '><span>' . e($t) . '</span></label>';
        }

        return $h . '</div>';
    };
    $num = fn ($name, $label, $min, $max, $step = 1, $mode = 'numeric') => '<input type="number" inputmode="' . $mode . '" min="' . $min . '" max="' . $max . '" step="' . $step . '" class="form-control lb-num" id="pnc_' . $name . '" name="' . $name . '" value="' . e(old($name)) . '" aria-label="' . e($label) . '">';
    $kg = fn ($v) => $P::kg($v) . ' kg';
    $deg = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
@endphp
@if ($who === 'mother')
    <div class="lb-sec">
        <h4><i class="fa fa-heartbeat"></i> @lang('postnatal.m_sec_signs')</h4>
        <div class="row">
            <div class="col-xs-12 col-sm-5 form-group">
                <label for="pnc_bp_systolic">@lang('postnatal.f_bp')</label>
                <div class="lb-bp">{!! $num('bp_systolic', __('postnatal.f_bp_systolic'), 50, 260) !!} <b>/</b> {!! $num('bp_diastolic', __('postnatal.f_bp_diastolic'), 20, 180) !!}</div>
                {!! $hint('bp_systolic', fn ($v, $c) => $v . '/' . $c->bp_diastolic) !!}
            </div>
            <div class="col-xs-6 col-sm-3 form-group">
                <label for="pnc_pulse">@lang('postnatal.f_pulse')</label>{!! $num('pulse', __('postnatal.f_pulse'), 30, 220) !!}{!! $hint('pulse') !!}
            </div>
            <div class="col-xs-6 col-sm-3 form-group">
                <label for="pnc_temperature">@lang('postnatal.f_temperature')</label>{!! $num('temperature', __('postnatal.f_temperature'), 33, 43, '0.1', 'decimal') !!}{!! $hint('temperature', $deg) !!}
            </div>
        </div>
    </div>
    <div class="lb-sec">
        <h4><i class="fa fa-tint"></i> @lang('postnatal.m_sec_bleeding')</h4>
        <div class="form-group"><label>@lang('postnatal.f_bleeding') {!! $hint('bleeding', fn ($v) => __('postnatal.o_bleeding_' . $v)) !!}</label>{!! $chips('bleeding', $P::M_CHOICE['bleeding'], ['heavy']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_uterus') {!! $hint('uterus', fn ($v) => __('postnatal.o_uterus_' . $v)) !!}</label>{!! $chips('uterus', $P::M_CHOICE['uterus'], ['soft']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_lochia')</label>{!! $chips('lochia', $P::M_CHOICE['lochia'], ['foul']) !!}</div>
    </div>
    <div class="lb-sec">
        <h4><i class="fa fa-band-aid"></i> @lang('postnatal.m_sec_body')</h4>
        <div class="form-group"><label>@lang('postnatal.f_wound')</label>{!! $chips('wound', $P::M_CHOICE['wound'], ['infected', 'open']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_breasts')</label>{!! $chips('breasts', $P::M_CHOICE['breasts'], ['mastitis']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_urine') {!! $hint('urine', fn ($v) => __('postnatal.o_urine_' . $v)) !!}</label>{!! $chips('urine', $P::M_CHOICE['urine']) !!}</div>
    </div>
    <div class="lb-sec">
        <h4><i class="fa fa-brain"></i> @lang('postnatal.m_sec_mind')</h4>
        <div class="form-group"><label>@lang('postnatal.f_headache')</label>{!! $yn('headache') !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_mood')</label>{!! $chips('mood', $P::M_CHOICE['mood'], ['low', 'very_low']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_calf')</label>{!! $yn('calf') !!}</div>
    </div>
    <div class="lb-sec">
        <h4><i class="fa fa-capsules"></i> @lang('postnatal.m_sec_fp')</h4>
        <div class="form-group"><label>@lang('postnatal.f_fp_method') {!! $hint('fp_method', fn ($v) => __('postnatal.o_fp_method_' . $v)) !!}</label>{!! $chips('fp_method', $P::M_CHOICE['fp_method']) !!}</div>
        <div class="form-group"><label class="lb-tick"><input type="checkbox" name="iron" value="1" @if (old('iron')) checked @endif> @lang('postnatal.f_iron')</label></div>
    </div>
@else
    <div class="lb-sec">
        <h4><i class="fa fa-weight"></i> @lang('postnatal.b_sec_signs')</h4>
        <div class="row">
            <div class="col-xs-6 col-sm-3 form-group">
                <label for="pnc_weight">@lang('postnatal.f_weight')</label>{!! $num('weight', __('postnatal.f_weight'), 0.4, 7000, 'any', 'decimal') !!}{!! $hint('weight', $kg) !!}
            </div>
            <div class="col-xs-6 col-sm-3 form-group">
                <label for="pnc_temperature">@lang('postnatal.f_temperature')</label>{!! $num('temperature', __('postnatal.f_temperature'), 30, 43, '0.1', 'decimal') !!}{!! $hint('temperature', $deg) !!}
            </div>
            <div class="col-xs-6 col-sm-3 form-group">
                <label for="pnc_resp_rate">@lang('postnatal.f_resp_rate')</label>{!! $num('resp_rate', __('postnatal.f_resp_rate'), 10, 140) !!}{!! $hint('resp_rate') !!}
            </div>
            <div class="col-xs-6 col-sm-3 form-group">
                <label for="pnc_pulse">@lang('postnatal.f_b_pulse')</label>{!! $num('pulse', __('postnatal.f_b_pulse'), 50, 250) !!}{!! $hint('pulse') !!}
            </div>
        </div>
    </div>
    <div class="lb-sec">
        <h4><i class="fa fa-baby"></i> @lang('postnatal.b_sec_feed')</h4>
        <div class="form-group"><label>@lang('postnatal.f_feeding') {!! $hint('feeding', fn ($v) => __('postnatal.o_feeding_' . $v)) !!}</label>{!! $chips('feeding', $P::B_CHOICE['feeding'], ['poorly', 'not']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_activity')</label>{!! $chips('activity', $P::B_CHOICE['activity'], ['weak']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_convulsions')</label>{!! $yn('convulsions') !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_indrawing')</label>{!! $yn('indrawing') !!}</div>
    </div>
    <div class="lb-sec">
        <h4><i class="fa fa-eye"></i> @lang('postnatal.b_sec_look')</h4>
        <div class="form-group"><label>@lang('postnatal.f_cord') {!! $hint('cord', fn ($v) => __('postnatal.o_cord_' . $v)) !!}</label>{!! $chips('cord', $P::B_CHOICE['cord'], ['red', 'spreading']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_jaundice') {!! $hint('jaundice', fn ($v) => __('postnatal.o_jaundice_' . $v)) !!}</label>{!! $chips('jaundice', $P::B_CHOICE['jaundice'], ['body', 'palms']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_eyes')</label>{!! $chips('eyes', $P::B_CHOICE['eyes'], ['discharge']) !!}</div>
        <div class="form-group"><label>@lang('postnatal.f_skin')</label>{!! $chips('skin', $P::B_CHOICE['skin'], ['pustules']) !!}</div>
    </div>
    <div class="lb-sec" id="pnc_given">
        <h4><i class="fa fa-check-square"></i> @lang('postnatal.b_sec_given')</h4>
        @if (! empty($given))
            <p class="text-success"><i class="fa fa-check"></i> {{ __('postnatal.given_done', ['list' => collect($given)->map(fn ($g) => __('postnatal.f_' . $g))->implode(', ')]) }}</p>
        @endif
        @foreach ($P::B_GIVEN as $g)
            @if (! in_array($g, $given ?? [], true))
                <div class="form-group" style="margin-bottom:6px"><label class="lb-tick"><input type="checkbox" name="{{ $g }}" value="1" @if (old($g)) checked @endif> @lang('postnatal.f_' . $g)</label></div>
            @endif
        @endforeach
    </div>
@endif
<div class="lb-sec">
    <div class="form-group">
        <label for="pnc_note">@lang('postnatal.f_note')</label>
        <input type="text" class="form-control" id="pnc_note" name="note" maxlength="255" value="{{ old('note') }}">
    </div>
</div>
