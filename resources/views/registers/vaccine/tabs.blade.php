{{-- $on: board | late | all | stock --}}
<div class="th-bar no-print">
    <a href="{{ url('registers/vaccines') }}" class="btn {{ $on === 'board' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_day')</a>
    <a href="{{ url('registers/vaccines/late') }}" class="btn {{ $on === 'late' ? 'btn-primary' : 'btn-default' }}">@lang('reg.did_not_come')</a>
    <a href="{{ url('registers/vaccines/all') }}" class="btn {{ $on === 'all' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_people')</a>
    <a href="{{ url('registers/vaccines/stock') }}" class="btn {{ $on === 'stock' ? 'btn-primary' : 'btn-default' }}">@lang('reg.tab_stock')</a>
    <a href="{{ url('registers/figures/vaccine') }}" class="btn btn-default">@lang('reg.figures')</a>
    <span class="push"></span>
    @if ($on === 'stock')<button type="button" class="btn btn-success" data-th-open="w_batch" id="vb_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('reg.batch_new')</button>
    @else<button type="button" class="btn btn-success" data-th-open="w_newp" id="vp_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('reg.person_new')</button>@endif
</div>
