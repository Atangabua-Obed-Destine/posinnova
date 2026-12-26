{{-- the month looked at: $m, $to (url) --}}
<div class="th-bar">
    <a class="btn btn-default" id="ss_prev" href="{{ url($to) }}?month={{ $m->copy()->subMonth()->format('Y-m') }}" aria-label="@lang('opshare.prev')" title="@lang('opshare.prev')"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
    <b style="font-size:17px" id="ss_month">{{ \Illuminate\Support\Str::ucfirst(\App\Utils\StaffShares::monthName($m)) }}</b>
    @if ($m->lt(now()->startOfMonth()))<a class="btn btn-default" href="{{ url($to) }}?month={{ $m->copy()->addMonth()->format('Y-m') }}" aria-label="@lang('opshare.next')" title="@lang('opshare.next')"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>@endif
</div>
