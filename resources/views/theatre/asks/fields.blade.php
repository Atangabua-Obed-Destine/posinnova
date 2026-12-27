{{-- "This patient needs an operation": the few questions. $pre ('' or 'op': the name of the fields), $id, $procs, $o (values) --}}
@php $fn = fn ($k) => $pre ? $pre . '[' . $k . ']' : $k; @endphp
<div class="row">
    <div class="col-sm-6"><div class="form-group" data-f="procedure_id"><label for="{{ $id }}_p">@lang('theatre.operation') *</label>
        <select name="{{ $fn('procedure_id') }}" id="{{ $id }}_p" class="form-control op-sel"><option value="">{{ $procs->isEmpty() ? __('oppre.not_listed') : __('oppre.choose_op') }}</option>@foreach ($procs as $x)<option value="{{ $x->id }}" {{ (int) ($o['procedure_id'] ?? 0) === (int) $x->id ? 'selected' : '' }}>{{ $x->name }}</option>@endforeach</select>
        <input type="text" name="{{ $fn('name') }}" class="form-control op-name" maxlength="180" style="margin-top:6px" value="{{ empty($o['procedure_id']) ? ($o['name'] ?? '') : '' }}" placeholder="@lang('oppre.other_op')" aria-label="@lang('oppre.other_op')"><div class="err" role="alert"></div></div></div>
    <div class="col-sm-6"><div class="form-group"><label for="{{ $id }}_s">@lang('theatre.side')</label>
        <select name="{{ $fn('side') }}" id="{{ $id }}_s" class="form-control"><option value="">@lang('theatre.not_said')</option>@foreach (\App\Utils\TheatreSafety::SIDES as $k)<option value="{{ $k }}" {{ ($o['side'] ?? '') === $k ? 'selected' : '' }}>{{ __('theatre.side_' . $k) }}</option>@endforeach</select></div></div>
    <div class="col-sm-12"><div class="form-group" data-f="urgency"><label>@lang('theatre.urgency') *</label>
        <div class="mc-ch" style="margin-top:2px">@foreach (\App\Utils\TheatreSafety::URGENCY as $k)<label class="{{ $k === 'emergency' ? 'b' : '' }}"><input type="radio" name="{{ $fn('urgency') }}" value="{{ $k }}" {{ ($o['urgency'] ?? '') === $k ? 'checked' : '' }}><span>{{ __('theatre.urg_' . $k) }}<small style="display:block;font-weight:400">{{ __($k === 'planned' ? 'oppre.urg_planned_h' : 'theatre.urg_' . $k . '_h') }}</small></span></label>@endforeach</div><div class="err" role="alert"></div></div></div>
    <div class="col-sm-12"><div class="form-group" style="margin-bottom:0"><label for="{{ $id }}_n">@lang('oppre.note')</label><textarea name="{{ $fn('note') }}" id="{{ $id }}_n" class="form-control" rows="2" maxlength="900" placeholder="@lang('oppre.note_ph')">{{ $o['note'] ?? '' }}</textarea></div></div>
</div>
