{{-- $on: day | all | follow --}}
<div class="th-bar no-print">
    <a href="{{ url('theatre') }}" class="btn {{ $on === 'day' ? 'btn-primary' : 'btn-default' }}">@lang('theatre.tab_day')</a>
    <a href="{{ url('theatre/all') }}" class="btn {{ $on === 'all' ? 'btn-primary' : 'btn-default' }}">@lang('theatre.tab_all')</a>
    <a href="{{ url('theatre/follow-up') }}" class="btn {{ $on === 'follow' ? 'btn-primary' : 'btn-default' }}">@lang('theatre.tab_follow')</a>
    @can('theatre.manage_catalogue')<a href="{{ url('theatre-procedures') }}" class="btn btn-default">@lang('lang_v1.procedure_catalogue')</a>@endcan
    @can('theatre.book')<a href="{{ url('theatre/create') }}" class="btn btn-success push" id="th_book"><i class="fas fa-plus" aria-hidden="true"></i> @lang('theatre.book')</a>@endcan
</div>
