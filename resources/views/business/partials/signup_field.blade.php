{{-- One field of the form that creates a business. $n name, $label, and as needed: $type, $hint, $opt (optional), $msg (what is said when it is wrong), $options [value => text], $pick (first empty choice), $value, $attrs [name => value], $class --}}
@php
    $bad = $errors->first($n); $value = $value ?? old($n); $attrs = $attrs ?? [];
    $say = trim((! empty($hint) ? $n.'_h ' : '').$n.'_e');
@endphp
<div class="su-field {{ $class ?? '' }}{{ $bad ? ' bad' : '' }}" data-f="{{ $n }}">
    <label for="{{ $n }}">{{ $label }}@if (! empty($opt)) <small>({{ __('signup.opt') }})</small>@endif</label>
    @if (isset($options))
        <select id="{{ $n }}" name="{{ $n }}" data-msg="{{ $msg ?? '' }}" aria-describedby="{{ $say }}" @foreach ($attrs as $k => $v) {{ $k }}="{{ $v }}" @endforeach>
            @if (! empty($pick))<option value="">{{ $pick }}</option>@endif
            @foreach ($options as $k => $t)<option value="{{ $k }}" @selected((string) $value === (string) $k)>{{ $t }}</option>@endforeach
        </select>
    @else
        <input id="{{ $n }}" name="{{ $n }}" type="{{ $type ?? 'text' }}" value="{{ ($type ?? '') === 'password' ? '' : $value }}" data-msg="{{ $msg ?? '' }}" aria-describedby="{{ $say }}" @foreach ($attrs as $k => $v) {{ $k }}="{{ $v }}" @endforeach>
    @endif
    @if (! empty($hint))<p class="su-hint" id="{{ $n }}_h">{{ $hint }}</p>@endif
    <p class="su-err" id="{{ $n }}_e">{{ $bad }}</p>
</div>
