{{-- PosInnova: bills still open when a register is closed (App\Utils\OpenBills) --}}
@php $ob_open = \App\Utils\OpenBills::atClose((int) session('user.business_id'), auth()->user(), $location_id ?? null); @endphp
@if ($ob_open)
    @php $ob_u = new \App\Utils\Util(); $ob_sum = array_sum(array_column($ob_open, 'left')); @endphp
    <div class="alert" id="ob_at_close" style="background:#fbefdb;color:#7c3a06;border:0;border-radius:10px;">
        <b><i class="fas fa-receipt" aria-hidden="true"></i> {{ trans_choice('openbills.close_warn', count($ob_open), ['n' => count($ob_open), 'total' => $ob_u->num_f($ob_sum, true)]) }}</b>
        <div>{{ collect($ob_open)->take(8)->map(fn ($b) => $b['title'] . ' ' . $ob_u->num_f($b['left'], true))->implode(' · ') }}{{ count($ob_open) > 8 ? '…' : '' }}</div>
        <div>@lang('openbills.close_h')</div>
    </div>
@endif
