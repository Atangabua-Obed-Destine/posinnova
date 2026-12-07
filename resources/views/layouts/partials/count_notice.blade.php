{{-- PosInnova: an inventory count in progress at a branch this user works in (App\Utils\InventoryCountPause).
     A line per count on every page; on the till, public/js/count-watch.js warns when a product being counted is
     added and holds back a paused one unless a manager allows it. Nothing at all when no count is open. --}}
@php
    $pi_counts = collect();
    try {
        if (auth()->check() && session('user.business_id') && request()->segment(1) !== 'customer-display') {
            $pi_counts = \App\Utils\InventoryCountPause::openCounts(auth()->user(), (int) session('user.business_id'));
        }
    } catch (\Throwable $e) {
        $pi_counts = collect();
    }
@endphp
@if ($pi_counts->count())
    @php
        $pi_cn_can_open = auth()->user()->can('inventory_count.view') || auth()->user()->can('inventory_count.create');
        $pi_cn_can_allow = \App\Utils\InventoryCountPause::canAllow(auth()->user());
    @endphp
    <style>
        #pi_count_notice { background: #fff7e6; border-bottom: 1px solid #f0c36d; color: #5a4500; font-size: 13px; padding: 6px 14px; }
        #pi_count_notice .pi-cn-row + .pi-cn-row { margin-top: 4px; }
        #pi_count_notice .pi-cn-row i.fa { margin-right: 4px; }
        #pi_count_notice a, #pi_count_notice button { margin-left: 8px; }
        #pi_count_notice .pi-cn-paused { color: #a14a00; font-weight: 600; }
    </style>
    <div id="pi_count_notice" class="no-print" role="status">
        @foreach ($pi_counts as $c)
            <div class="pi-cn-row" data-loc="{{ (int) $c->location_id }}" data-paused="{{ $c->pause_sales ? 1 : 0 }}">
                <i class="fa fa-clipboard-check"></i>
                @lang('inventory_count.notice_line', [
                    'location' => $c->location,
                    'since' => \Carbon\Carbon::parse($c->started_at)->isToday() ? \Carbon\Carbon::parse($c->started_at)->format('H:i') : \Carbon\Carbon::parse($c->started_at)->format('d/m H:i'),
                    'what' => $c->scope_type && $c->scope_type !== 'all' && $c->scope_label ? $c->scope_label : __('inventory_count.scope_all'),
                    'done' => (int) $c->lines_counted,
                    'total' => (int) $c->lines_total,
                ])
                @if ($c->pause_sales)
                    <span class="pi-cn-paused">@lang('inventory_count.notice_paused')</span>
                @else
                    @lang('inventory_count.notice_tell')
                @endif
                @if ($pi_cn_can_open)
                    <a href="{{ url('inventory-count/'.$c->id) }}">@lang('inventory_count.notice_open')</a>
                @endif
                @if ($c->pause_sales && $pi_cn_can_allow)
                    <button type="button" class="btn btn-xs btn-warning pi-cn-allow" data-loc="{{ (int) $c->location_id }}">
                        <i class="fa fa-unlock"></i> @lang('inventory_count.notice_allow')
                    </button>
                @endif
            </div>
        @endforeach
    </div>
    <script>
        window.PI_COUNT = {!! json_encode([
            'locations' => $pi_counts->pluck('location_id')->map(fn ($x) => (int) $x)->unique()->values(),
            'watch' => url('inventory-count/watch'),
            'paused' => url('inventory-count/paused'),
            'allow' => url('inventory-count/pause/allow'),
            'can_allow' => $pi_cn_can_allow,
            't' => [
                'counting' => __('inventory_count.till_counting'),
                'paused_title' => __('inventory_count.till_paused_title'),
                'paused_text' => __('inventory_count.till_paused_text', ['minutes' => \App\Utils\InventoryCountPause::ALLOW_MINUTES]),
                'remove' => __('inventory_count.till_remove'),
                'allow' => __('inventory_count.till_allow'),
                'manager_user' => __('inventory_count.till_manager_user'),
                'manager_pass' => __('inventory_count.till_manager_pass'),
                'allow_title' => __('inventory_count.notice_allow'),
                'allow_pick' => __('inventory_count.allow_pick'),
                'error' => __('messages.something_went_wrong'),
                'close' => __('messages.close'),
            ],
        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) !!};
    </script>
    <script src="{{ asset('js/count-watch.js?v=' . ($asset_v ?? 1)) }}" defer></script>
@endif
