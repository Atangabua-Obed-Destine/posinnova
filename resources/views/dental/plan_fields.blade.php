{{-- the treatment planned: $pre, $label, $nd, $actOpts, $prices (may give another price) --}}
<div class="form-group" data-f="act"><label for="{{ $pre }}act">{{ $label }}{{ $nd ? ' *' : '' }}</label><select name="act" id="{{ $pre }}act" class="form-control"><option value="">{{ $nd ? __('blood.choose') : __('dental.no_act') }}</option>@foreach ($actOpts as $id => $w)<option value="{{ $id }}">{{ $w }}</option>@endforeach</select><div class="err" role="alert"></div></div>
@if ($actOpts->isNotEmpty())<div data-if="act={{ $actOpts->keys()->implode('|') }}">
    @include('registers.partials.chips', ['k' => 'step', 'q' => __('dental.q_step'), 'opts' => [1 => __('dental.step_1'), 2 => __('dental.step_2'), 3 => __('dental.step_3')], 'v' => 2, 'plain' => 1])
    @if ($prices)<div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'price', 'label' => __('dental.f_price'), 'type' => 'number', 'max' => 12, 'help' => __('dental.f_price_h')])</div><div class="col-sm-7">@include('registers.partials.f', ['k' => 'price_why', 'label' => __('dental.f_price_why'), 'max' => 190])</div></div>@endif
    @include('registers.partials.f', ['k' => 'plan_note', 'label' => __('dental.f_note'), 'max' => 190])
</div>@endif
