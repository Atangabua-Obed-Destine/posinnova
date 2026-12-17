{{-- $on: now | next | follow --}}
<form method="GET" action="{{ url($on === 'follow' ? 'medicine-round/follow-up' : 'medicine-round') }}" class="mc-bar no-print">
    @if ($on === 'next')<input type="hidden" name="tab" value="next">@endif
    <select name="ward" class="form-control" id="mc_ward" aria-label="@lang('medchart.ward')" title="@lang('medchart.ward_help')" onchange="this.form.submit()">
        <option value="0">@lang('medchart.all_wards')</option>
        @foreach ($wards as $id => $n)@if ($id)<option value="{{ $id }}" {{ (int) $ward_id === (int) $id ? 'selected' : '' }}>{{ $n }}</option>@endif @endforeach
    </select>
    <a href="{{ url('medicine-round') }}" class="btn {{ $on === 'now' ? 'btn-primary' : 'btn-default' }}">@lang('medchart.tab_now')</a>
    <a href="{{ url('medicine-round?tab=next') }}" class="btn {{ $on === 'next' ? 'btn-primary' : 'btn-default' }}">@lang('medchart.tab_next')</a>
    <a href="{{ url('medicine-round/follow-up') }}" class="btn {{ $on === 'follow' ? 'btn-primary' : 'btn-default' }}">@lang('medchart.tab_follow')</a>
    @if ($on !== 'follow')<a href="{{ url('medicine-round/print') }}" target="_blank" class="btn btn-default mc-push"><i class="fas fa-print" aria-hidden="true"></i> @lang('medchart.print_round')</a>@endif
</form>
