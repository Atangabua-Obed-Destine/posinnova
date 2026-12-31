{{-- $on: list | follow | slip | one; $c (Campaign) on its own pages, with $page --}}
@php $K = \App\Utils\Campaigns::class; @endphp
<div class="th-bar no-print">
    @if ($K::mayEnter())<a href="{{ url('campaigns') }}" class="btn {{ $on === 'list' ? 'btn-primary' : 'btn-default' }}">@lang('campaign.tab_list')</a>@endif
    @if ($K::mayEnter() || $K::mayHiv())<a href="{{ url('campaigns/follow') }}" class="btn {{ $on === 'follow' ? 'btn-primary' : 'btn-default' }}">@lang('campaign.tab_follow')</a>@endif
    @if ($K::mayReceive())<a href="{{ url('campaigns/slip') }}" class="btn {{ $on === 'slip' ? 'btn-primary' : 'btn-default' }}">@lang('campaign.tab_slip')</a>@endif
    @if ($on === 'list' && $K::mayManage())<span class="push"></span><a href="{{ url('campaigns/new') }}" class="btn btn-success" id="cam_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('campaign.new')</a>@endif
</div>
