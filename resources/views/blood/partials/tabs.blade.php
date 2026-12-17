{{-- $on: board | requests | bags | donors | follow --}}
@php $B = \App\Utils\BloodBank::class; @endphp
<div class="th-bar no-print">
    <a href="{{ url('blood-bank') }}" class="btn {{ $on === 'board' ? 'btn-primary' : 'btn-default' }}">@lang('blood.tab_board')</a>
    <a href="{{ url('blood-bank/requests') }}" class="btn {{ $on === 'requests' ? 'btn-primary' : 'btn-default' }}">@lang('blood.tab_requests')</a>
    @if ($B::mayWork())
        <a href="{{ url('blood-bank/bags') }}" class="btn {{ $on === 'bags' ? 'btn-primary' : 'btn-default' }}">@lang('blood.tab_bags')</a>
        <a href="{{ url('blood-bank/donors') }}" class="btn {{ $on === 'donors' ? 'btn-primary' : 'btn-default' }}">@lang('blood.tab_donors')</a>
    @endif
    @if ($B::mayFollow())<a href="{{ url('blood-bank/follow-up') }}" class="btn {{ $on === 'follow' ? 'btn-primary' : 'btn-default' }}">@lang('theatre.tab_follow')</a>@endif
    <span class="push"></span>
    @if (\App\Utils\BloodCare::mayAsk())<a href="{{ url('blood-bank/ask') }}" class="btn {{ $B::mayWork() ? 'btn-default' : 'btn-success' }}" id="bl_ask"><i class="fas fa-tint" aria-hidden="true"></i> @lang('blood.ask')</a>@endif
    @if ($B::mayWork())
        <a href="{{ url('blood-bank/receive') }}" class="btn btn-default" id="bl_receive"><i class="fas fa-truck" aria-hidden="true"></i> @lang('blood.receive')</a>
        <a href="{{ url('blood-bank/donate') }}" class="btn btn-success" id="bl_donate"><i class="fas fa-plus" aria-hidden="true"></i> @lang('blood.donor_comes')</a>
    @endif
</div>
