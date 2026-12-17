{{-- When a medicine is given: fixed hours, once, or when needed. Filled in by partials/windows (window "hours" and "add"). --}}
<div class="form-group"><label>@lang('medchart.when')</label>
    <div class="mc-ch" style="margin-top:4px">
        @foreach (['times', 'once', 'prn'] as $k)<label><input type="radio" name="kind" value="{{ $k }}">{{ __('medchart.k_' . $k) }}</label>@endforeach
    </div>
</div>
<div class="mc-k" data-k="times" style="display:none">
    <div class="form-group"><label>@lang('medchart.hours')</label>
        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">
            @foreach (['1', '2', '3', '4', '6', 'night'] as $k)<button type="button" class="btn btn-default btn-sm mc-q" data-q="{{ $k }}" style="min-height:38px">{{ __('medchart.q_' . $k) }}</button>@endforeach
        </div>
        <div class="mc-hours"></div>
        <button type="button" class="btn btn-link mc-addh" style="padding-left:0"><i class="fas fa-plus" aria-hidden="true"></i> @lang('medchart.add_hour')</button>
    </div>
    <div class="form-group"><label>@lang('medchart.first_dose')</label>
        <div class="mc-ch" style="margin-top:4px">
            @foreach (['now', 'round'] as $k)<label><input type="radio" name="first" value="{{ $k }}">{{ __('medchart.f_' . $k) }}</label>@endforeach
        </div>
    </div>
    <div class="row">
        <div class="col-xs-6"><div class="form-group" style="margin-bottom:0"><label style="width:100%">@lang('medchart.which_days')
            <select name="every_days" class="form-control" style="width:100%">@foreach ([1, 2, 3, 7] as $k)<option value="{{ $k }}">{{ __('medchart.d_' . $k) }}</option>@endforeach</select></label></div></div>
        <div class="col-xs-6"><div class="form-group" style="margin-bottom:0"><label style="width:100%">@lang('medchart.for_days')
            <input type="number" name="days" class="form-control" min="1" max="365" inputmode="numeric" style="width:100%"></label><small class="mc-mute mc-dh"></small></div></div>
    </div>
</div>
<div class="mc-k" data-k="prn" style="display:none">
    <div class="form-group" style="margin-bottom:0"><label>@lang('medchart.gap')
        <input type="number" name="gap_hours" class="form-control" min="0.5" max="72" step="0.5" inputmode="decimal" style="max-width:140px"></label></div>
</div>
