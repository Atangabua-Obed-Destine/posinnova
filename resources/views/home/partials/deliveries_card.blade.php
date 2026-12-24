{{-- PosInnova: what is left to deliver, late ones first; a delivery person marks "on my way" and "delivered" from the phone.
     Someone who delivers always sees the card; the others only when something is waiting. --}}
@php
    $dv_all = \App\Utils\Deliveries::sees(auth()->user());
    $dv = null;
    if ($dv_all !== null) {
        try {
            $dv = \App\Utils\Deliveries::toDo(auth()->user(), (int) session('user.business_id'), $dv_all ? 5 : 12);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Home deliveries card failed', ['error' => $e->getMessage()]);
        }
    }
    $dv_tu = new \App\Utils\TransactionUtil();
@endphp
@if ($dv && ($dv['total'] || (! $dv_all && auth()->user()->can('access_own_shipping') && ! auth()->user()->can('sell.create') && ! auth()->user()->can('direct_sell.access'))))
<style>
    .dv-card { background: #fff; border: 1px solid #eaecf0; border-radius: 16px; padding: 16px 18px; margin: 16px 0; box-shadow: 0 1px 2px rgba(16,24,40,.05); color: #101828; }
    .dv-head { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
    .dv-title { font-size: 17px; font-weight: 700; margin: 0; }
    .dv-title i { color: #107569; }
    .dv-n { background: #f2f4f7; border-radius: 999px; padding: 2px 10px; font-size: 13px; font-weight: 700; }
    .dv-n.late { background: #fef3f2; color: #b42318; }
    .dv-head a { margin-left: auto; font-size: 13px; font-weight: 600; }
    .dv-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); }
    .dv-row { border: 1px solid #eaecf0; border-radius: 12px; padding: 12px 14px; display: flex; flex-direction: column; gap: 5px; }
    .dv-row.late { border-color: #fecdca; }
    .dv-when { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 13px; font-weight: 700; color: #344054; }
    .dv-tag { border-radius: 999px; padding: 1px 9px; font-size: 12px; font-weight: 700; background: #fef3f2; color: #b42318; }
    .dv-tag.way { background: #eff8ff; color: #175cd3; }
    .dv-who { font-size: 16px; font-weight: 700; }
    .dv-who small { font-weight: 500; color: #475467; font-size: 13px; }
    .dv-txt { font-size: 14px; color: #344054; overflow-wrap: anywhere; }
    .dv-pay { font-size: 14px; font-weight: 700; color: #b54708; }
    .dv-pay.ok { color: #067647; }
    .dv-by { font-size: 12.5px; color: #475467; }
    .dv-btns { display: flex; flex-wrap: wrap; gap: 8px; margin-top: auto; padding-top: 6px; }
    .dv-b { min-height: 44px; padding: 8px 14px; border-radius: 10px; border: 1px solid #d0d5dd; background: #fff; color: #344054; font-size: 14px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 7px; text-decoration: none !important; flex: 1 1 auto; }
    .dv-b:hover { background: #f9fafb; color: #101828; }
    .dv-b.go { background: #107569; border-color: #107569; color: #fff; }
    .dv-b.go:hover { background: #125d56; color: #fff; }
    .dv-b:disabled { opacity: .6; }
    .dv-ask label { font-size: 14px; font-weight: 700; margin: 4px 0; }
    .dv-ask input { width: 100%; min-height: 44px; border: 1px solid #98a2b3; border-radius: 10px; padding: 8px 12px; font-size: 16px; }
    .dv-ask p { font-size: 13px; color: #b54708; margin: 8px 0 0; }
    .dv-none { margin: 4px 0 2px; font-size: 14px; color: #475467; }
    .dv-none strong { display: block; color: #101828; font-size: 15px; }
    @media (max-width: 600px) { .dv-card { padding: 14px; } .dv-list { grid-template-columns: 1fr; } }
</style>
<section class="dv-card no-print" id="home_deliveries" aria-labelledby="dv_title" data-url="{{ url('sells/update-shipping') }}" data-done="{{ __('delivery.done') }}" data-way="{{ __('delivery.done_way') }}" data-fail="{{ __('delivery.fail') }}">
    <div class="dv-head">
        <h2 class="dv-title" id="dv_title"><i class="fas fa-truck" aria-hidden="true"></i> {{ __('delivery.title') }}</h2>
        @if ($dv['total'])
            <span class="dv-n">{{ $dv['total'] }}</span>
        @endif
        @if ($dv['late'])
            <span class="dv-n late">{{ trans_choice('delivery.n_late', $dv['late'], ['n' => $dv['late']]) }}</span>
        @endif
        <a href="{{ url('shipments') }}">{{ __('delivery.all') }} &rarr;</a>
    </div>
    @if (! $dv['total'])
        <p class="dv-none"><strong>{{ __('delivery.none') }}</strong>{{ __('delivery.none_help') }}</p>
    @else
        <ul class="dv-list">
            @foreach ($dv['rows'] as $r)
                <li class="dv-row {{ $r['late'] ? 'late' : '' }}" data-id="{{ $r['id'] }}">
                    <div class="dv-when">
                        <span>{{ \App\Utils\Deliveries::day($r['date']) }}</span>
                        @if ($r['late'])
                            <span class="dv-tag">{{ trans_choice('delivery.late', $r['late'], ['n' => $r['late']]) }}</span>
                        @endif
                        <span class="dv-tag way" @if ($r['status'] !== 'shipped') hidden @endif>{{ __('delivery.way') }}</span>
                    </div>
                    <div class="dv-who">{{ $r['customer'] }} <small>{{ $r['no'] }}</small></div>
                    <div class="dv-txt">{{ $r['address'] !== '' ? $r['address'] : __('delivery.no_address') }}</div>
                    <div class="dv-txt">{{ implode(', ', $r['goods']) }}</div>
                    <div class="dv-pay {{ $r['due'] > 0 ? '' : 'ok' }}">{{ $r['due'] > 0 ? __('delivery.collect', ['v' => $dv_tu->num_f($r['due'], true)]) : __('delivery.paid') }}</div>
                    @if ($dv_all)
                        <div class="dv-by">{{ $r['by'] !== '' ? __('delivery.by', ['name' => $r['by']]) : __('delivery.nobody') }}</div>
                    @endif
                    <div class="dv-btns" data-part="buttons">
                        @if ($r['phone'] !== '')
                            <a class="dv-b" href="tel:{{ $r['phone'] }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ __('delivery.call') }}</a>
                        @endif
                        @if ($r['address'] !== '')
                            <a class="dv-b" target="_blank" rel="noopener noreferrer" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($r['address']) }}"><i class="fas fa-map-marker-alt" aria-hidden="true"></i> {{ __('delivery.map') }}</a>
                        @endif
                        @if ($r['status'] !== 'shipped')
                            <button type="button" class="dv-b" data-do="way">{{ __('delivery.b_way') }}</button>
                        @endif
                        <button type="button" class="dv-b go" data-do="ask"><i class="fas fa-check" aria-hidden="true"></i> {{ __('delivery.b_done') }}</button>
                    </div>
                    <div class="dv-ask" data-part="ask" hidden>
                        <label for="dv_to_{{ $r['id'] }}">{{ __('delivery.who') }}</label>
                        <input type="text" id="dv_to_{{ $r['id'] }}" maxlength="150" autocomplete="off" placeholder="{{ __('delivery.who_ph') }}">
                        @if ($r['due'] > 0)
                            <p>{{ __('delivery.left', ['v' => $dv_tu->num_f($r['due'], true)]) }}</p>
                        @endif
                        <div class="dv-btns">
                            <button type="button" class="dv-b" data-do="back">{{ __('delivery.back') }}</button>
                            <button type="button" class="dv-b go" data-do="done">{{ __('delivery.confirm') }}</button>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
        @if ($dv['total'] > count($dv['rows']))
            <p class="dv-none"><a href="{{ url('shipments') }}">{{ __('delivery.more', ['n' => $dv['total'] - count($dv['rows'])]) }}</a></p>
        @endif
    @endif
</section>
<script src="{{ asset('js/pi-deliveries.js?v=' . @filemtime(public_path('js/pi-deliveries.js'))) }}" defer></script>
@endif
