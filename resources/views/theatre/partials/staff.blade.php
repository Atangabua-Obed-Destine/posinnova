{{-- a list of the staff: $name, $id, $value, $empty --}}
<select name="{{ $name }}" id="{{ $id }}" class="form-control {{ $class ?? '' }}"><option value="">{{ $empty ?? '' }}</option>
    @foreach ($staff as $g => $l)<optgroup label="{{ $g }}">@foreach ($l as $i => $n)<option value="{{ $i }}" {{ (int) ($value ?? 0) === (int) $i ? 'selected' : '' }}>{{ trim($n) }}</option>@endforeach</optgroup>@endforeach
</select>
