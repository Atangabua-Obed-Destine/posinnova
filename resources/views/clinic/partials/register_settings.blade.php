{{-- Clinic settings: the registers. $s --}}
@if (\App\Utils\Registers::available())
@php $V = \App\Utils\Vaccines::class; $rst = \App\User::where('business_id', session('user.business_id'))->where('user_type', 'user')->where('status', 'active')->orderBy('first_name')->get(); @endphp
@component('components.widget', ['class' => 'box-solid', 'title' => __('reg.menu')])
<div class="row" id="rg_settings"><input type="hidden" name="registers_shown" value="1">
    <div class="col-sm-8"><div class="form-group"><label for="hiv_people"><i class="fas fa-lock" aria-hidden="true"></i> @lang('reg.set_hiv')</label>
        <select name="hiv_people[]" id="hiv_people" class="form-control select2" multiple style="width:100%">@foreach ($rst as $o)<option value="{{ $o->id }}" {{ in_array((int) $o->id, array_map('intval', (array) $s['hiv_people']), true) ? 'selected' : '' }}>{{ trim($o->user_full_name) ?: $o->username }}</option>@endforeach</select>
        <p class="help-block">@lang('reg.set_hiv_h')</p></div></div>
    @if (\App\Utils\MindCare::ready())<div class="col-sm-8"><div class="form-group"><label for="mind_people"><i class="fas fa-lock" aria-hidden="true"></i> @lang('mind.set_people')</label>
        <select name="mind_people[]" id="mind_people" class="form-control select2" multiple style="width:100%">@foreach ($rst as $o)<option value="{{ $o->id }}" {{ in_array((int) $o->id, array_map('intval', (array) ($s['mind_people'] ?? [])), true) ? 'selected' : '' }}>{{ trim($o->user_full_name) ?: $o->username }}</option>@endforeach</select>
        <p class="help-block">@lang('mind.set_people_h')</p></div></div>@endif
    <div class="col-sm-4"><div class="form-group"><label for="certificate_fee">@lang('reg.set_fee')</label><input type="text" name="certificate_fee" id="certificate_fee" class="form-control input_number" value="{{ app(\App\Utils\Util::class)->num_f($s['certificate_fee']) }}"><p class="help-block">@lang('reg.set_fee_h')</p></div></div>
    <div class="col-sm-12"><label>@lang('reg.set_calendar')</label><p class="help-block" style="margin-top:0">@lang('reg.set_calendar_h')</p><div class="row">@foreach ($V::CAN_BE_OFF as $k)@php [$vv, $nn] = explode('.', $k); @endphp<div class="col-md-3 col-sm-4 col-xs-6"><div class="checkbox" style="margin:4px 0"><label><input type="checkbox" name="vaccine_on[]" value="{{ $k }}" {{ in_array($k, (array) $s['vaccine_off'], true) ? '' : 'checked' }}> {{ $V::name($vv, $nn) }}</label></div></div>@endforeach</div></div>
    <div class="col-sm-12" style="margin-top:12px"><label>@lang('reg.set_prices')</label><p class="help-block" style="margin-top:0">@lang('reg.set_prices_h')</p><div class="row">@foreach (array_keys($V::COURSES) as $k)<div class="col-md-3 col-sm-4 col-xs-6"><div class="form-group"><label for="vf_{{ $k }}" style="font-weight:400">{{ __('reg.v_' . $k) }}</label><input type="text" name="vaccine_fees[{{ $k }}]" id="vf_{{ $k }}" class="form-control input_number" value="{{ app(\App\Utils\Util::class)->num_f($s['vaccine_fees'][$k] ?? 0) }}"></div></div>@endforeach</div></div>
</div>
@endcomponent
@endif
