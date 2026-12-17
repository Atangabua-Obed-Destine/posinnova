{{-- at the arrival of an emergency: how the person was hurt, in one word ($id) --}}
@if (\App\Utils\Registers::on(session('user.business_id')))
<div class="{{ str_starts_with($id, 'pi_') ? '' : 'col-sm-12' }}"><div class="form-group">
    <label for="{{ $id }}">@lang('reg.q_hurt')</label>
    <select name="injury_cause" id="{{ $id }}" class="form-control">
        <option value="">@lang('reg.not_hurt')</option>
        @foreach (\App\Utils\InjuryCases::CAUSES as $k)<option value="{{ $k }}" @if (old('injury_cause') === $k) selected @endif>{{ __('reg.ca_' . $k) }}</option>@endforeach
    </select>
</div></div>
@endif
