@php $util = new \App\Utils\Util(); @endphp
@if ($list->isEmpty())
    <div class="sp-card" style="text-align:center;" id="sp_empty">
        <i class="fas fa-inbox" style="font-size:28px;color:#d0d5dd;"></i>
        <p class="sp-muted" style="margin:8px 0 0;">{{ __('shop.none_'.$tab) }}</p>
    </div>
@else
    <div class="sp-list" id="sp_list">
        @foreach ($list as $o)
            <a class="sp-o" href="{{ url('online-shop/orders/'.$o->id) }}" data-order="{{ $o->id }}">
                <span class="num">#{{ $o->number }}</span>
                <span class="who"><b>{{ $o->customer_name }}</b>
                    <small>{{ $o->phone }} · {{ trans_choice('shop.bub_items', $o->lines_count, ['n' => $o->lines_count]) }} · {{ $o->created_at->diffForHumans() }}@if ($shops->count() > 1) · {{ optional($shops->firstWhere('id', $o->shop_id)?->location)->name }}@endif</small>
                </span>
                <span class="sp-pill {{ $o->status }}">{{ __('shop.st_'.$o->status) }}</span>
                @if ($o->pay_status !== 'unpaid')<span class="sp-pill {{ $o->pay_status }}">{{ __('shop.pay_'.$o->pay_status) }}</span>@endif
                <span class="amt">{{ $util->num_f($o->accepted_at ? $o->total : $o->items_total, true) }}</span>
            </a>
        @endforeach
    </div>
    <div style="margin-top:10px;">{{ $list->links() }}</div>
@endif
