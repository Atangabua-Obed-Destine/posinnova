{{-- $on: board | bottles | month --}}
<div class="th-bar no-print">
    <a class="btn {{ $on === 'board' ? 'btn-primary' : 'btn-default' }}" href="{{ url('oxygen') }}"><i class="fas fa-lungs" aria-hidden="true"></i> @lang('oxygen.t_board')</a>
    <a class="btn {{ $on === 'bottles' ? 'btn-primary' : 'btn-default' }}" href="{{ url('oxygen/bottles') }}" id="ox_t_bottles"><i class="fas fa-fire-extinguisher" aria-hidden="true"></i> @lang('oxygen.t_bottles')</a>
    @if (\App\Utils\OxygenCare::mayKeep() || \App\Utils\OxygenCare::mayOrder())<a class="btn {{ $on === 'month' ? 'btn-primary' : 'btn-default' }}" href="{{ url('oxygen/month') }}"><i class="fas fa-chart-bar" aria-hidden="true"></i> @lang('oxygen.t_month')</a>@endif
</div>
