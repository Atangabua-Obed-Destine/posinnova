{{-- one field: $k, $label, $v, $type (text | date | number | area | tel), $max, $need, $help, $pre (of the id), $unit, $hint, $among --}}
@php $fid = ($pre ?? 'r_') . str_replace(['[', ']', '.'], '_', $k); $ty = $type ?? 'text'; @endphp
@php $v = $v ?? null; $val = is_scalar($v ?? null) ? $v : ''; @endphp
<div class="form-group" data-f="{{ $err_on ?? $k }}"><label for="{{ $fid }}">{{ $label }}{{ ! empty($unit) ? ' (' . $unit . ')' : '' }}{{ ! empty($need) ? ' *' : '' }}</label>
    @if ($ty === 'area')<textarea name="{{ $k }}" id="{{ $fid }}" class="form-control" rows="{{ is_int($rows ?? null) ? $rows : 3 }}" maxlength="{{ $max ?? 2000 }}" placeholder="{{ $hint ?? '' }}">{{ $val }}</textarea>
    @else<input type="{{ $ty === 'number' ? 'text' : $ty }}" @if ($ty === 'number') inputmode="decimal" @endif name="{{ $k }}" id="{{ $fid }}" class="form-control" value="{{ $val }}" maxlength="{{ $max ?? ($ty === 'number' ? 9 : 190) }}" placeholder="{{ $hint ?? '' }}" @if ($ty === 'date') style="max-width:190px" {{ ! empty($upto) ? 'max=' . $upto : '' }} @endif @if (! empty($among)) list="{{ $fid }}_l" @endif>@if (! empty($among))<datalist id="{{ $fid }}_l">@foreach ($among as $o)<option value="{{ $o }}">@endforeach</datalist>@endif
    @endif
    @if (! empty($help))<p class="help-block" style="margin-bottom:0">{{ $help }}</p>@endif<div class="err" role="alert"></div></div>
