{{-- a patient to look for: $k, $label, $p (Contact), $only (young | women), $help --}}
<div class="form-group" data-f="{{ $k }}"><label for="rf_{{ $k }}">{{ $label }} *</label>
    <select name="{{ $k }}" id="rf_{{ $k }}" class="form-control rg-find" style="width:100%" data-only="{{ $only ?? '' }}">@if (! empty($p))<option value="{{ $p->id }}" selected>{{ $p->name }} {{ optional($p->patientDetails)->file_number ? '(' . $p->patientDetails->file_number . ')' : '' }}</option>@endif</select>
    @if (! empty($help))<p class="help-block" style="margin-bottom:0">{{ $help }}</p>@endif<div class="err" role="alert"></div></div>
