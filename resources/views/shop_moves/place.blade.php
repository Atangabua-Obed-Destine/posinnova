@if (count($places) > 1)
    <label class="sm-lab">{{ $label }}
        <select class="sm-in sm-place">
            @foreach ($places as $id => $name)
                <option value="{{ $id }}" {{ (int) $m->location_id === (int) $id ? 'selected' : '' }}>{{ $name }}</option>
            @endforeach
        </select>
    </label>
@endif
