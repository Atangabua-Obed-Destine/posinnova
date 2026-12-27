{{-- One check of an operation. $step, $b, $old (the check already done, to correct), $staff --}}
@php
    $S = \App\Utils\TheatreSafety::class;
    $tell = ['antibiotic' => ['yes' => 't_antibiotic'], 'counts' => ['no' => 't_counts'], 'equipment' => ['problem' => 't_equipment'], 'specimen' => ['yes' => 't_specimen']];
    $total = (float) $b->total_fee;
    $money = fn ($n) => (new \App\Utils\Util())->num_f($n, true);
@endphp
<div class="modal fade th-win mc-win" id="th_{{ $step }}" tabindex="-1" role="dialog" aria-labelledby="th_{{ $step }}_t">
    <div class="modal-dialog" role="document"><form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/check/' . $step) }}">
        @if ($old)<input type="hidden" name="fix" value="1">@endif
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="th_{{ $step }}_t">{{ __('theatre.s_' . $step) }}</h4></div>
        <div class="modal-body">
            @include('theatre.partials.who')
            <p class="mc-mute">{{ __('theatre.h_' . $step) }}</p>
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            @if ($step === 'ready' && ($an_v = $b->anaesthesiaVisits->first()) && ($an_v->orders || $an_v->medicines_note))<div class="th-askbox" style="background:#ecfeff;border-color:#a5f3fc;color:#155e75"><b>@lang('oppre.orders')</b><div style="white-space:pre-line">{{ trim($an_v->orders . "\n" . $an_v->medicines_note) }}</div></div>@endif
            @foreach ($S::items($b, $step) as $item => [$choices, $critical])
                @php $was = $old ? ($old->answers[$item] ?? '') : ''; $words = $old ? ($old->notes[$item] ?? '') : ''; $t = $tell[$item] ?? ($item === 'bleeding' && $step === 'sign_in' ? [] : array_fill_keys(array_intersect($choices, $S::BAD), 't_any')); @endphp
                <div class="th-q" data-f="{{ $item }}" role="radiogroup" aria-labelledby="{{ $step . $item }}q">
                    <div class="q" id="{{ $step . $item }}q">{{ __('theatre.i_' . $step . '_' . $item, ['n' => $b->blood_units]) }}</div>
                    @if ($step === 'ready' && $item === 'kit' && \App\Utils\TheatreCosts::ready() && ($th_miss = \App\Utils\TheatreCosts::kit($b)['missing']))<div class="mc-amber th-kit-miss" style="margin-top:4px">{{ __('opcost.still_missing', ['list' => implode(', ', $th_miss)]) }}</div>@endif
                    @if ($step === 'ready' && $item === 'fasting' && ($an_f = \App\Utils\SurgeryPlan::fasting($b)))<div class="mc-mute" style="margin-top:4px">{{ __('oppre.p_food', ['time' => \App\Utils\SurgeryPlan::at($an_f['food'])]) }} {{ __('oppre.p_water', ['time' => \App\Utils\SurgeryPlan::at($an_f['water'])]) }}</div>@endif
                    @if ($step === 'sign_in' && $item === 'airway' && optional($b->anaesthesiaVisits->first())->difficult)<div class="mc-red" style="margin-top:4px;font-weight:600">@lang('oppre.w_difficult')</div>@endif
                    <div class="mc-ch">
                        @foreach ($choices as $v)<label class="{{ in_array($v, $S::BAD, true) ? 'b' : 'g' }}"><input type="radio" name="a[{{ $item }}]" value="{{ $v }}" {{ $was === $v ? 'checked' : '' }}>{{ __('theatre.a_' . $v) }}</label>@endforeach
                    </div>
                    @if ($t)<input type="text" class="form-control th-words" name="n[{{ $item }}]" maxlength="240" value="{{ $words }}" data-on="{{ json_encode(collect($t)->map(fn ($k) => __('theatre.' . $k))) }}" style="display:none" aria-label="{{ __('theatre.' . reset($t)) }}" @if ($item === 'antibiotic') list="th_abx" @endif>@endif
                    <div class="err" role="alert"></div>
                </div>
            @endforeach

            @if ($step === 'time_out')
                <datalist id="th_abx">@foreach (['Ceftriaxone 1 g', 'Ceftriaxone 2 g', 'Cefazolin 2 g', 'Ampicillin 2 g', 'Amoxicillin-clavulanate 2 g', 'Metronidazole 500 mg', 'Gentamicin 160 mg', 'Clindamycin 600 mg'] as $x)<option value="{{ $x }}">@endforeach</datalist>
                <div class="th-q">
                    <div class="q" style="margin-bottom:8px">@lang('theatre.in_room')</div>
                    <div class="row">
                        <div class="col-sm-6"><div class="form-group"><label for="to_s">@lang('theatre.surgeon')</label>@include('theatre.partials.staff', ['name' => 'surgeon_id', 'id' => 'to_s', 'value' => $b->surgeon_id])</div></div>
                        <div class="col-sm-6"><div class="form-group"><label for="to_a">@lang('theatre.anaesthetist')</label>@include('theatre.partials.staff', ['name' => 'anaesthetist_id', 'id' => 'to_a', 'value' => $b->anaesthetist_id])</div></div>
                        @foreach ($S::ROLES as $r)
                            @php $m = $b->team->firstWhere('role', $r); @endphp
                            <div class="col-sm-6"><div class="form-group"><label for="to_{{ $r }}">{{ __('theatre.r_' . $r) }}</label>@include('theatre.partials.staff', ['name' => "team[$r]", 'id' => 'to_' . $r, 'value' => optional($m)->user_id])
                                <input type="text" class="form-control" name="team[{{ $r }}_name]" maxlength="140" value="{{ optional($m)->name }}" placeholder="@lang('theatre.or_name')" aria-label="{{ __('theatre.r_' . $r) }}: @lang('theatre.or_name')" style="margin-top:6px"></div></div>
                        @endforeach
                        <div class="col-sm-6"><div class="form-group"><label for="to_an">@lang('theatre.anaesthesia')</label><select name="anaesthesia" id="to_an" class="form-control"><option value="">@lang('theatre.not_said')</option>@foreach ($S::ANAESTHESIA as $k)<option value="{{ $k }}" {{ $b->anaesthesia === $k ? 'selected' : '' }}>{{ __('theatre.an_' . $k) }}</option>@endforeach</select></div></div>
                    </div>
                </div>
            @endif

            @if ($step === 'sign_out')
                <div class="th-q" data-f="outcome">
                    <div class="q">@lang('theatre.outcome')</div>
                    <div class="mc-ch">@foreach ($S::OUTCOMES as $k)<label class="{{ $k === 'done' ? 'g' : 'b' }}"><input type="radio" name="outcome" value="{{ $k }}" {{ $old && $b->outcome === $k ? 'checked' : '' }}>{{ __('theatre.o_' . $k) }}</label>@endforeach</div>
                    <div class="err" role="alert"></div>
                    @unless ($b->fee_charged)
                        <p class="mc-mute th-bill-all" style="margin:8px 0 0">{{ $total > 0 ? __('theatre.bill_note', ['amount' => $money($total)]) : __('theatre.bill_none') }}</p>
                        @if ($total > 0)
                            <div class="th-charge" style="display:none;margin-top:10px"><div class="q">@lang('theatre.charge')</div>
                                <div class="mc-ch"><label><input type="radio" name="charge" value="full" checked>{{ __('theatre.charge_full', ['amount' => $money($total)]) }}</label><label><input type="radio" name="charge" value="part">@lang('theatre.charge_part')</label><label><input type="radio" name="charge" value="none">@lang('theatre.charge_none')</label></div>
                                <input type="text" inputmode="numeric" class="form-control th-part" name="charge_amount" placeholder="@lang('theatre.charge_amount')" aria-label="@lang('theatre.charge_amount')" style="display:none;max-width:200px"></div>
                        @endif
                    @endunless
                </div>
                <div class="form-group"><label for="so_loss">@lang('theatre.blood_loss')</label><input type="text" inputmode="numeric" name="blood_loss" id="so_loss" class="form-control" style="max-width:160px" value="{{ $b->blood_loss }}" maxlength="5"></div>
            @endif

            @if ($step === 'recovery')
                <div class="th-q"><div class="q">@lang('theatre.last_signs') <span class="th-sub">@if ($b->admission_id)@lang('theatre.last_signs_h')@endif</span></div>@include('theatre.partials.vitals', ['pre' => 'rc'])</div>
                @if (\App\Utils\ComaScore::ready())
                    {{-- the coma score leaving the recovery room (TheatreSafety::comaWorries) --}}
                    @php $rc_coma = $old && ! empty($old->notes['coma_id']) ? \App\ComaScore::find($old->notes['coma_id']) : null; @endphp
                    <div class="th-q" data-f="gcs"><div class="q">@lang('theatre.coma') <span class="th-sub">@lang('theatre.coma_h')</span></div>
                        @include('clinic.partials.coma_picker', ['id' => 'rc_coma', 'fresh' => true, 'open' => true, 'values' => $rc_coma ? \App\Utils\ComaScore::values($rc_coma) : [], 'dob' => optional(optional($b->patient)->patientDetails)->date_of_birth])
                        <div class="err" role="alert"></div></div>
                @endif
                <div class="row">
                    <div class="col-sm-6"><div class="form-group"><label for="rc_to">@lang('theatre.to')</label><select name="to" id="rc_to" class="form-control">@foreach ($S::GOING as $k)<option value="{{ $k }}" {{ ($old ? ($old->notes['to'] ?? '') : ($b->admission_id ? 'ward' : 'home')) === $k ? 'selected' : '' }}>{{ __('theatre.to_' . $k) }}</option>@endforeach</select></div></div>
                    <div class="col-sm-6"><div class="form-group"><label for="rc_nurse">@lang('theatre.handed_to')</label>@include('theatre.partials.staff', ['name' => 'handed_to', 'id' => 'rc_nurse', 'value' => null])</div></div>
                </div>
            @endif
            @include('theatre.partials.when', ['keep' => $old ? $old->done_at->format('d/m H:i') : null])
            @include('theatre.partials.ask')
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">{{ $step === 'time_out' && ! $old ? __('theatre.start') : __('messages.save') }}</button></div>
    </form></div>
</div>
