@extends('layouts.app')
@section('title', __('shop.t_title', ['n' => $o->number]))

@section('content')
@include('shop.admin.partials.styles')
@php
    $util = new \App\Utils\Util();
    $f = fn ($v) => $util->num_f($v, true);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $can_ring = auth()->user()->can('sell.create') && in_array($o->status, ['accepted', 'ready'], true) && ! $o->transaction_id;
    $wa_kind = in_array($o->status, ['accepted', 'ready', 'declined', 'cancelled'], true) ? $o->status : null;
    $extra = $o->payments->where('status', 'mismatched');
@endphp
<section class="content sp" id="sp_order" data-status="{{ $o->status }}">
    <div class="sp-head">
        <div style="display:flex;gap:14px;align-items:center;">
            <div class="sp-big" id="sp_number">#{{ $o->number }}</div>
            <div>
                <h1 style="margin:0;">{{ $o->customer_name }}</h1>
                <p>
                    <a class="sp-tap" href="tel:{{ preg_replace('/[^\d+]/', '', $o->phone) }}">{{ $o->phone }}</a>
                    @if ($o->wa) · <a class="sp-tap" href="https://wa.me/{{ $o->wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> WhatsApp</a>@endif
                    · {{ $o->created_at->format('d/m/Y H:i') }} ({{ $o->created_at->diffForHumans() }})@if ($branch) · {{ $branch }}@endif
                </p>
                <p class="sp-small">@if ($before){{ trans_choice('shop.regular', $before, ['n' => $before]) }}@else{{ __('shop.first_order') }}@endif</p>
            </div>
        </div>
        <div class="sp-acts">
            <span class="sp-pill {{ $o->status }}" id="sp_status">{{ __('shop.st_'.$o->status) }}</span>
            @if ($o->pay_status !== 'unpaid')<span class="sp-pill {{ $o->pay_status }}" id="sp_pay">{{ __('shop.pay_'.$o->pay_status) }}</span>@endif
            <a href="{{ url('online-shop/orders') }}" class="sp-btn sm"><i class="fas fa-arrow-left"></i> {{ __('shop.back_list') }}</a>
        </div>
    </div>

    @if ($o->note)<div class="sp-note blue" id="sp_cnote"><b>{{ __('shop.customer_note') }}:</b> {{ $o->note }}</div>@endif

    @if ($o->pay_status === 'refund_due')
        <div class="sp-note red" id="sp_refund">
            <b>{{ __('shop.refund_title', ['amount' => $f($o->paid_amount), 'phone' => $o->phone]) }}</b>
            <div class="sp-small" style="margin:4px 0 8px;">{{ __('shop.refund_hint') }}</div>
            <form method="POST" action="{{ url('online-shop/orders/'.$o->id.'/refunded') }}" class="sp-acts">
                @csrf
                <input name="ref" class="form-control" style="max-width:260px;height:40px;" placeholder="{{ __('shop.refund_ref') }}" aria-label="{{ __('shop.refund_ref') }}">
                <button class="sp-btn warn" id="sp_refunded_btn">{{ __('shop.refund_done') }}</button>
            </form>
        </div>
    @endif
    @if ($extra->isNotEmpty())
        <div class="sp-note red" id="sp_extra">{{ __('shop.extra_paid', ['amount' => $f($extra->sum('amount')), 'phone' => $o->phone]) }}</div>
    @endif

    @if ($o->status === 'new')
        <form method="POST" action="{{ url('online-shop/orders/'.$o->id.'/accept') }}" class="sp-card" id="sp_accept_form">
            @csrf
            <h2>{{ __('shop.check_shelf') }}</h2>
            <p class="sp-small" style="margin-top:-4px;">{{ __('shop.check_shelf_hint') }}</p>
            <div style="overflow-x:auto;">
            <table class="sp-table" id="sp_lines">
                <thead><tr><th>{{ __('shop.col_item') }}</th><th class="r">{{ __('shop.col_asked') }}</th><th class="r hide-s">{{ __('shop.col_price') }}</th><th class="r">{{ __('shop.col_stock') }}</th><th class="r">{{ __('shop.col_give') }}</th></tr></thead>
                <tbody>
                @foreach ($o->lines as $l)
                    @php
                        $it = $stock[$l->variation_id] ?? null;
                        $have = $it && $it['track_stock'] ? (float) $it['qty_available'] : null;
                        $short = $have !== null && $have < (float) $l->qty;
                        $give = $have !== null ? max(0, min((float) $l->qty, floor($have))) : (float) $l->qty;
                    @endphp
                    <tr class="{{ $short ? ($give <= 0 ? 'zero' : 'short') : '' }}" data-line="{{ $l->id }}">
                        <td><b>{{ $l->name }}</b>@if ($l->unit) <span class="sp-small">({{ $l->unit }})</span>@endif</td>
                        <td class="r">{{ $q($l->qty) }}</td>
                        <td class="r hide-s">{{ $f($l->price) }}</td>
                        <td class="r"><span class="sp-stock {{ $have === null ? 'ok' : ($have <= 0 ? 'out' : ($short ? 'low' : 'ok')) }}">{{ $have === null ? __('shop.stock_untracked') : $q($have) }}</span></td>
                        <td class="r"><input type="number" class="sp-qty" name="given[{{ $l->id }}]" value="{{ $q($give) }}" min="0" max="{{ $q($l->qty) }}" step="any" data-price="{{ (float) $l->price }}" aria-label="{{ __('shop.col_give') }} — {{ $l->name }}"></td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><td colspan="3" class="hide-s"></td><td class="r"><b>{{ __('shop.p_total') }}</b></td><td class="r"><b id="sp_give_total">{{ $f($o->items_total) }}</b></td></tr></tfoot>
            </table>
            </div>
            <div class="sp-field" style="margin-top:12px;">
                <label for="sp_staff_note">{{ __('shop.staff_note') }}</label>
                <input id="sp_staff_note" name="staff_note" class="form-control" maxlength="300" placeholder="{{ __('shop.staff_note_ph') }}">
            </div>
            <div class="sp-acts">
                <button type="submit" class="sp-btn ok big" id="sp_accept_btn"><i class="fas fa-check"></i> {{ __('shop.accept') }}</button>
                <button type="button" class="sp-btn warn" id="sp_decline_open"><i class="fas fa-times"></i> {{ __('shop.decline') }}</button>
            </div>
        </form>
        <form method="POST" action="{{ url('online-shop/orders/'.$o->id.'/decline') }}" class="sp-card" id="sp_decline_form" hidden>
            @csrf
            <h2>{{ __('shop.decline_title') }}</h2>
            <div class="sp-acts" style="margin-bottom:8px;">
                @foreach (['closed', 'none', 'cant'] as $r)
                    <button type="button" class="sp-btn sm sp-reason" data-text="{{ __('shop.reason_'.$r, [], $o->lang) }}">{{ __('shop.reason_'.$r) }}</button>
                @endforeach
            </div>
            <div class="sp-field">
                <label for="sp_reason">{{ __('shop.reason_label') }}</label>
                <input id="sp_reason" name="reason" class="form-control" maxlength="300" required>
                <div class="sp-small">{{ __('shop.reason_hint') }}</div>
            </div>
            <button type="submit" class="sp-btn warn" id="sp_decline_btn">{{ __('shop.decline_send') }}</button>
        </form>
    @else
        <div class="sp-card">
            <h2>{{ __('shop.t_your_order') }}</h2>
            <div style="overflow-x:auto;">
            <table class="sp-table" id="sp_lines">
                <thead><tr><th>{{ __('shop.col_item') }}</th><th class="r">{{ __('shop.col_asked') }}</th><th class="r">{{ __('shop.col_given') }}</th><th class="r">{{ __('shop.col_total') }}</th></tr></thead>
                <tbody>
                @foreach ($o->lines as $l)
                    <tr class="{{ $l->qty_given !== null && (float) $l->qty_given <= 0 ? 'zero' : ($l->qty_given !== null && (float) $l->qty_given < (float) $l->qty ? 'short' : '') }}">
                        <td><b>{{ $l->name }}</b>@if ($l->unit) <span class="sp-small">({{ $l->unit }})</span>@endif</td>
                        <td class="r">{{ $q($l->qty) }}</td>
                        <td class="r">{{ $l->qty_given !== null ? $q($l->qty_given) : '—' }}</td>
                        <td class="r">{{ $f($l->total()) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><td colspan="3" class="r"><b>{{ $o->accepted_at ? __('shop.p_total') : __('shop.t_total_asked') }}</b></td><td class="r"><b>{{ $f($o->accepted_at ? $o->total : $o->items_total) }}</b></td></tr></tfoot>
            </table>
            </div>
            @if ($o->staff_note)<p class="sp-small" style="margin-top:8px;">💬 {{ $o->staff_note }}</p>@endif
            @if (in_array($o->status, ['declined', 'cancelled'], true))
                <div class="sp-note red" style="margin-top:10px;" id="sp_closed_note">
                    {{ $o->cancelled_by_customer ? __('shop.cancelled_by_customer') : __('shop.closed_reason', ['reason' => $o->decline_reason]) }}
                </div>
            @endif
            @if ($o->isPaid())
                <div class="sp-note green" style="margin-top:10px;" id="sp_paid_note">{{ __('shop.paid_note', ['amount' => $f($o->paid_amount), 'medium' => $o->paid_medium ?: 'Mobile Money', 'time' => optional($o->paid_at)->format('d/m H:i')]) }}</div>
            @elseif (in_array($o->status, ['accepted', 'ready'], true))
                <div class="sp-note amber" style="margin-top:10px;" id="sp_unpaid_note">{{ $o->shop && $o->shop->paysOnline() ? __('shop.unpaid_online') : __('shop.unpaid_counter') }}</div>
            @endif
            @if ($sale)
                <p style="margin-top:10px;" id="sp_sale">{{ __('shop.rung_as') }} <a href="{{ url('sells/'.$sale->id) }}" class="btn-modal sp-tap" data-container=".view_modal" data-href="{{ action([\App\Http\Controllers\SellController::class, 'show'], [$sale->id]) }}">{{ $sale->invoice_no }}</a> · {{ optional($o->collected_at)->format('d/m H:i') }}</p>
            @endif
            <div class="sp-acts" style="margin-top:12px;">
                @if ($can_ring)
                    <a href="{{ url('pos/create').'?shop_order='.$o->id }}" class="sp-btn pri big" id="sp_ring_btn"><i class="fas fa-cash-register"></i> {{ __('shop.ring') }}</a>
                @endif
                @if ($o->status === 'accepted')
                    <form method="POST" action="{{ url('online-shop/orders/'.$o->id.'/ready') }}" style="display:inline;">
                        @csrf
                        <button class="sp-btn ok big" id="sp_ready_btn"><i class="fas fa-box"></i> {{ __('shop.mark_ready') }}</button>
                    </form>
                @endif
                @if ($wa_kind && $o->wa)
                    <a href="{{ \App\Utils\Shop::waLink($o, $wa_kind) }}" target="_blank" rel="noopener" class="sp-btn" id="sp_wa_btn"><i class="fab fa-whatsapp" style="color:#067647;"></i> {{ __('shop.tell_wa') }}</a>
                @endif
                @if (in_array($o->status, ['accepted', 'ready'], true))
                    <button type="button" class="sp-btn warn" id="sp_cancel_open">{{ __('shop.cancel_order') }}</button>
                @endif
            </div>
            @if (in_array($o->status, ['accepted', 'ready'], true))
                <form method="POST" action="{{ url('online-shop/orders/'.$o->id.'/cancel') }}" id="sp_cancel_form" hidden style="margin-top:12px;">
                    @csrf
                    <div class="sp-field">
                        <label for="sp_cancel_reason">{{ __('shop.reason_label') }}</label>
                        <input id="sp_cancel_reason" name="reason" class="form-control" maxlength="300" required placeholder="{{ __('shop.cancel_ph') }}">
                        @if ($o->isPaid())<div class="sp-small" style="color:#b42318;">{{ __('shop.cancel_paid_warn', ['amount' => $f($o->paid_amount)]) }}</div>@endif
                    </div>
                    <button class="sp-btn warn" id="sp_cancel_btn">{{ __('shop.cancel_send') }}</button>
                </form>
            @endif
        </div>
    @endif

    @if ($o->payments->isNotEmpty())
        <div class="sp-card">
            <h2>{{ __('shop.payments') }}</h2>
            <table class="sp-table" id="sp_payments">
                <thead><tr><th>{{ __('shop.col_when') }}</th><th class="r">{{ __('shop.col_amount') }}</th><th>{{ __('shop.col_state') }}</th><th class="hide-s">{{ __('shop.col_ref') }}</th></tr></thead>
                <tbody>
                @foreach ($o->payments as $p)
                    <tr><td>{{ $p->created_at->format('d/m H:i') }}</td><td class="r">{{ $f($p->amount) }}</td><td>{{ __('shop.ps_'.$p->status) }}@if ($p->medium) · {{ $p->medium }}@endif</td><td class="hide-s sp-small">{{ $p->trans_id }}@if ($p->environment === 'sandbox') · {{ __('shop.fp_env_sandbox') }}@endif</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection

@section('javascript')
<script>
$(function () {
    function total() {
        var t = 0;
        $('#sp_lines .sp-qty').each(function () { var v = parseFloat(String($(this).val()).replace(',', '.')) || 0; t += Math.round(v * parseFloat($(this).data('price'))); });
        $('#sp_give_total').text(__currency_trans_from_en(t, true));
    }
    $(document).on('input change', '#sp_lines .sp-qty', total);
    if ($('#sp_lines .sp-qty').length) { total(); }
    $('#sp_decline_open').on('click', function () { $('#sp_decline_form').prop('hidden', false); $('#sp_reason').focus(); });
    $('.sp-reason').on('click', function () { $('#sp_reason').val($(this).data('text')).focus(); });
    $('#sp_cancel_open').on('click', function () { $('#sp_cancel_form').prop('hidden', false); $('#sp_cancel_reason').focus(); });
    $('#sp_accept_form').on('submit', function () { $('#sp_accept_btn').prop('disabled', true); });
});
</script>
@endsection
