{{--
    PosInnova labour ward: what a midwife measures at a check. Every field may be left empty. $last: the latest standing
    check (for "Last: …" hints), or null. $ve: the cervix-examination due state, or null.
--}}
@php
    $L = $last ?? null;
    $lastOf = function ($col) use ($L) {
        return $L ? \App\LabourCheck::where('labour_watch_id', $L->labour_watch_id)->whereNull('struck_at')->whereNotNull($col)->orderByDesc('observed_at')->orderByDesc('id')->first() : null;
    };
    $hintCol = function ($col, $fmt = null) use ($lastOf) {
        $c = $lastOf($col);
        if (! $c) {
            return '';
        }
        $v = $fmt ? $fmt($c->$col, $c) : $c->$col;

        return '<span class="lb-last">' . e(__('labour.last_was', ['v' => $v, 'time' => $c->observed_at->format('H:i')])) . '</span>';
    };
    $chips = function ($name, $opts, $bad = []) {
        $h = '<div class="lb-chips" role="radiogroup">';
        foreach ($opts as $v => $label) {
            $h .= '<label class="lb-chip' . (in_array((string) $v, $bad, true) ? ' bad' : '') . '"><input type="radio" name="' . $name . '" value="' . e($v) . '"'
                . ((string) old($name) === (string) $v ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
        }

        return $h . '</div>';
    };
    $cm = fn ($v) => \App\Utils\Partograph::cm($v);
@endphp
<div class="lb-sec">
    <h4><i class="fa fa-heartbeat"></i> @lang('labour.sec_baby')</h4>
    <div class="form-group">
        <label for="lb_fhr">@lang('labour.f_fhr') {!! $hintCol('fhr') !!}</label>
        <input type="number" inputmode="numeric" min="50" max="240" step="1" class="form-control lb-num" id="lb_fhr" name="fhr" value="{{ old('fhr') }}">
    </div>
    <div class="form-group">
        <label>@lang('labour.f_liquor') {!! $hintCol('liquor', fn ($v) => __('labour.liquor_short_' . $v)) !!}</label>
        {!! $chips('liquor', collect(\App\Utils\Partograph::LIQUOR)->mapWithKeys(fn ($k) => [$k => __('labour.liquor_' . $k)])->all(), ['M', 'B']) !!}
    </div>
    <div class="form-group">
        <label>@lang('labour.f_moulding') {!! $hintCol('moulding', fn ($v) => __('labour.moulding_' . $v)) !!}</label>
        {!! $chips('moulding', [0 => '0', 1 => '+', 2 => '++', 3 => '+++'], ['3']) !!}
    </div>
</div>
<div class="lb-sec">
    <h4><i class="fa fa-arrows-v"></i> @lang('labour.sec_cervix')
        @if (! empty($ve))
            <span class="lb-due {{ $ve['state'] }}" style="font-size:12px">
                @if ($ve['state'] === 'late'){{ __('labour.ve_late', ['min' => $ve['min']]) }}@elseif ($ve['state'] === 'now')@lang('labour.ve_now')@else{{ __('labour.ve_later', ['time' => $ve['at']->format('H:i')]) }}@endif
            </span>
        @endif
    </h4>
    <div class="form-group">
        <label for="lb_dil">@lang('labour.f_dilatation') {!! $hintCol('dilatation', fn ($v) => $cm($v) . ' cm') !!}</label>
        <input type="number" inputmode="decimal" min="0" max="10" step="0.5" class="form-control lb-num" id="lb_dil" name="dilatation" value="{{ old('dilatation') }}">
    </div>
    <div class="form-group">
        <label>@lang('labour.f_descent') {!! $hintCol('descent', fn ($v) => $v . '/5') !!}</label>
        {!! $chips('descent', [5 => '5/5', 4 => '4/5', 3 => '3/5', 2 => '2/5', 1 => '1/5', 0 => '0/5']) !!}
        <p class="help-block">@lang('labour.descent_help')</p>
    </div>
</div>
<div class="lb-sec">
    <h4><i class="fa fa-wave-square"></i> @lang('labour.sec_ctx')</h4>
    <div class="form-group">
        <label>@lang('labour.f_contractions') {!! $hintCol('contractions') !!}</label>
        {!! $chips('contractions', [0 => '0', 1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5', 6 => '6', 7 => '7'], ['6', '7']) !!}
    </div>
    <div class="form-group">
        <label>@lang('labour.f_contraction_sec')</label>
        {!! $chips('contraction_sec', [1 => __('labour.sec_1'), 2 => __('labour.sec_2'), 3 => __('labour.sec_3')]) !!}
    </div>
</div>
<div class="lb-sec">
    <h4><i class="fa fa-female"></i> @lang('labour.sec_mother')</h4>
    <div class="row">
        <div class="col-xs-6 col-sm-3 form-group">
            <label for="lb_pulse">@lang('labour.f_pulse')</label>
            <input type="number" inputmode="numeric" min="30" max="220" class="form-control lb-num" id="lb_pulse" name="pulse" value="{{ old('pulse') }}">
            {!! $hintCol('pulse') !!}
        </div>
        <div class="col-xs-6 col-sm-3 form-group">
            <label for="lb_temp">@lang('labour.f_temperature')</label>
            <input type="number" inputmode="decimal" min="33" max="43" step="0.1" class="form-control lb-num" id="lb_temp" name="temperature" value="{{ old('temperature') }}">
            {!! $hintCol('temperature', fn ($v) => $cm($v)) !!}
        </div>
        <div class="col-xs-12 col-sm-6 form-group">
            <label for="lb_sys">@lang('labour.f_bp')</label>
            <div class="lb-bp">
                <input type="number" inputmode="numeric" min="50" max="260" class="form-control lb-num" id="lb_sys" name="bp_systolic" value="{{ old('bp_systolic') }}" aria-label="@lang('labour.f_bp_systolic')">
                <b>/</b>
                <input type="number" inputmode="numeric" min="20" max="180" class="form-control lb-num" id="lb_dia" name="bp_diastolic" value="{{ old('bp_diastolic') }}" aria-label="@lang('labour.f_bp_diastolic')">
            </div>
            {!! $hintCol('bp_systolic', fn ($v, $c) => $v . '/' . $c->bp_diastolic) !!}
        </div>
    </div>
</div>
<div class="lb-sec">
    <h4><i class="fa fa-flask"></i> @lang('labour.sec_urine')</h4>
    <div class="form-group">
        <label>@lang('labour.f_urine_protein')</label>
        {!! $chips('urine_protein', ['0' => '0', '+' => '+', '++' => '++', '+++' => '+++'], ['++', '+++']) !!}
    </div>
    <div class="form-group">
        <label>@lang('labour.f_urine_acetone')</label>
        {!! $chips('urine_acetone', ['0' => '0', '+' => '+', '++' => '++', '+++' => '+++'], ['++', '+++']) !!}
    </div>
    <div class="form-group">
        <label for="lb_uml">@lang('labour.f_urine_ml')</label>
        <input type="number" inputmode="numeric" min="0" max="3000" class="form-control lb-num" id="lb_uml" name="urine_ml" value="{{ old('urine_ml') }}">
    </div>
</div>
<div class="lb-sec">
    <h4><i class="fa fa-syringe"></i> @lang('labour.sec_drugs')</h4>
    <div class="row">
        <div class="col-sm-4 form-group">
            <label for="lb_oxy">@lang('labour.f_oxytocin')</label>
            <input type="text" class="form-control" id="lb_oxy" name="oxytocin" maxlength="40" value="{{ old('oxytocin') }}">
            {!! $hintCol('oxytocin') !!}
        </div>
        <div class="col-sm-8 form-group">
            <label for="lb_drugs">@lang('labour.f_drugs')</label>
            <input type="text" class="form-control" id="lb_drugs" name="drugs" maxlength="191" value="{{ old('drugs') }}">
        </div>
    </div>
    <div class="form-group">
        <label for="lb_note">@lang('labour.f_note')</label>
        <input type="text" class="form-control" id="lb_note" name="note" maxlength="255" value="{{ old('note') }}">
    </div>
</div>
