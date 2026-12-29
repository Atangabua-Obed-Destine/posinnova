@if (count($places) > 1)
    @php $sel = isset($places[(int) $m->location_id]) ? (int) $m->location_id : null; @endphp
    <label class="sm-lab">{{ $label }}
        <select class="sm-in sm-place">
            @if (! $sel)<option value="">{{ __('shopmoves.choose_place') }}</option>@endif
            @foreach ($places as $id => $name)
                <option value="{{ $id }}" {{ $sel === (int) $id ? 'selected' : '' }}>{{ $name }}</option>
            @endforeach
        </select>
    </label>
@endif
