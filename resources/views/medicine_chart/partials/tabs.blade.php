{{-- $on: now | next | follow | fluids | wardstock --}}
<form method="GET" action="{{ url($on === 'follow' ? 'medicine-round/follow-up' : ($on === 'fluids' ? 'fluid-round' : ($on === 'wardstock' ? 'ward-stock' : 'medicine-round'))) }}" class="mc-bar no-print">
    @if ($on === 'next')<input type="hidden" name="tab" value="next">@endif
    <select name="ward" class="form-control" id="mc_ward" aria-label="@lang('medchart.ward')" title="@lang('medchart.ward_help')" onchange="this.form.submit()">
        <option value="0">@lang('medchart.all_wards')</option>
        @foreach ($wards as $id => $n)@if ($id)<option value="{{ $id }}" {{ (int) $ward_id === (int) $id ? 'selected' : '' }}>{{ $n }}</option>@endif @endforeach
    </select>
    <a href="{{ url('medicine-round') }}" class="btn {{ $on === 'now' ? 'btn-primary' : 'btn-default' }}">@lang('medchart.tab_now')</a>
    <a href="{{ url('medicine-round?tab=next') }}" class="btn {{ $on === 'next' ? 'btn-primary' : 'btn-default' }}">@lang('medchart.tab_next')</a>
    <a href="{{ url('medicine-round/follow-up') }}" class="btn {{ $on === 'follow' ? 'btn-primary' : 'btn-default' }}">@lang('medchart.tab_follow')</a>
    @if (\App\Utils\FluidBalance::ready() && \App\Utils\FluidBalance::maySee())<a href="{{ url('fluid-round') }}" class="btn {{ $on === 'fluids' ? 'btn-primary' : 'btn-default' }}" id="mc_tab_fluids"><i class="fas fa-water" aria-hidden="true"></i> @lang('fluid.tab_round')</a>@endif
    @if (\App\Utils\OxygenCare::on(session('user.business_id')) && \App\Utils\OxygenCare::maySee())<a href="{{ url('oxygen') }}" class="btn btn-default" id="mc_tab_oxygen"><i class="fas fa-lungs" aria-hidden="true"></i> @lang('oxygen.menu')</a>@endif
    @if (\App\Utils\WardStock::on(session('user.business_id')) && \App\Utils\WardStock::maySee())<a href="{{ url('ward-stock') }}" class="btn {{ $on === 'wardstock' ? 'btn-primary' : 'btn-default' }}" id="mc_tab_wardstock"><i class="fas fa-box-open" aria-hidden="true"></i> @lang('wardstock.tab')</a>@endif
    @if (! in_array($on, ['follow', 'fluids', 'wardstock'], true))<a href="{{ url('medicine-round/print') }}" target="_blank" class="btn btn-default mc-push"><i class="fas fa-print" aria-hidden="true"></i> @lang('medchart.print_round')</a>@endif
</form>
