{{-- which file here is this patient: $r, $files, $likely, $file --}}
@if (! $file)
    @if ($files)<div class="form-group"><label>@lang('refer.f_file') <select name="patient" class="form-control"><option value="new" {{ $likely ? '' : 'selected' }}>{{ __('refer.new_file', ['name' => $r->patient->name]) }}</option>@foreach ($files as $id => $nm)<option value="{{ $id }}" {{ (int) $likely === (int) $id ? 'selected' : '' }}>{{ $nm }}</option>@endforeach</select></label><p class="help-block">@lang('refer.files_h')</p></div>
    @else<input type="hidden" name="patient" value="new"><p class="mc-mute">{{ __('refer.will_make', ['name' => $r->patient->name]) }}</p>@endif
@endif
