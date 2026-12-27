{{-- $on: day | before | samples | all | follow | money | shares --}}
<div class="th-bar no-print">
    <a href="{{ url('theatre') }}" class="btn {{ $on === 'day' ? 'btn-primary' : 'btn-default' }}">@lang('theatre.tab_day')</a>
    @if (\App\Utils\SurgeryPlan::ready())@php $th_n = \App\Utils\SurgeryPlan::count(session('user.business_id')); @endphp<a href="{{ url('theatre/before') }}" class="btn {{ $on === 'before' ? 'btn-primary' : 'btn-default' }}" id="th_tab_before">@lang('oppre.title')@if ($th_n) <span class="badge" style="background:#b54708;color:#fff">{{ $th_n }}</span>@endif</a>@endif
    @if (\App\Utils\TissueCare::ready())@php $th_pc = \App\Utils\TissueCare::count(session('user.business_id')); @endphp<a href="{{ url('theatre/samples') }}" class="btn {{ $on === 'samples' ? 'btn-primary' : 'btn-default' }}" id="th_tab_samples">@lang('tissue.title')@if ($th_pc) <span class="badge" style="background:#b54708;color:#fff">{{ $th_pc }}</span>@endif</a>@endif
    <a href="{{ url('theatre/all') }}" class="btn {{ $on === 'all' ? 'btn-primary' : 'btn-default' }}">@lang('theatre.tab_all')</a>
    <a href="{{ url('theatre/follow-up') }}" class="btn {{ $on === 'follow' ? 'btn-primary' : 'btn-default' }}">@lang('theatre.tab_follow')</a>
    @if (\App\Utils\TheatreCosts::ready())<a href="{{ url('theatre/money') }}" class="btn {{ $on === 'money' ? 'btn-primary' : 'btn-default' }}" id="th_tab_money">@lang('opcost.tab')</a>@endif
    @if (\App\Utils\StaffShares::ready() && \App\Utils\StaffShares::mayManage())<a href="{{ url('theatre/shares') }}" class="btn {{ $on === 'shares' ? 'btn-primary' : 'btn-default' }}" id="th_tab_shares">@lang('opshare.tab')</a>@elseif (\App\Utils\StaffShares::maySeeOwn(session('user.business_id')))<a href="{{ url('theatre/my-shares') }}" class="btn {{ $on === 'shares' ? 'btn-primary' : 'btn-default' }}" id="th_tab_shares">@lang('opshare.mine')</a>@endif
    @can('theatre.manage_catalogue')<a href="{{ url('theatre-procedures') }}" class="btn btn-default">@lang('lang_v1.procedure_catalogue')</a>@endcan
    @can('theatre.book')<a href="{{ url('theatre/create') }}" class="btn btn-success push" id="th_book"><i class="fas fa-plus" aria-hidden="true"></i> @lang('theatre.book')</a>@endcan
</div>
