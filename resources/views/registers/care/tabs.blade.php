{{-- $program, $on: board | all | tests | baby --}}
@php $hiv = $program !== 'tb'; @endphp
<div class="th-bar no-print">
    @if ($hiv)
        <a href="{{ url('registers/hiv') }}" class="btn {{ $program === 'hiv' && $on === 'board' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_day')</a>
        <a href="{{ url('registers/hiv/tests') }}" class="btn {{ $on === 'tests' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_tests')</a>
        <a href="{{ url('registers/hiv/all') }}" class="btn {{ $program === 'hiv' && $on === 'all' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_people')</a>
        <a href="{{ url('registers/baby') }}" class="btn {{ $program === 'baby' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_babies')</a>
        <a href="{{ url('registers/figures/hiv') }}" class="btn btn-default">@lang('reg.figures')</a>
    @else
        <a href="{{ url('registers/tb') }}" class="btn {{ $on === 'board' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_day')</a>
        <a href="{{ url('registers/tb/all') }}" class="btn {{ $on === 'all' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_people')</a>
        <a href="{{ url('registers/figures/tb') }}" class="btn btn-default">@lang('reg.figures')</a>
    @endif
    <span class="push"></span>
    @if ($on === 'tests')<button type="button" class="btn btn-success" data-th-open="w_test" id="ht_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('reg.test_new')</button>
    @else<a href="{{ url('registers/' . $program . '/new') }}" class="btn btn-success" id="cr_new"><i class="fas fa-plus" aria-hidden="true"></i> {{ __('reg.new_' . $program) }}</a>@endif
</div>
