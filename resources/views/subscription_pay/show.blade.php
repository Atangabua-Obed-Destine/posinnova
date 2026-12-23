@extends('layouts.app')
@section('title', __('subpay.pay_title'))

{{-- PosInnova: the page the payer comes back to: waiting for the phone, paid, not paid, or to look at --}}
@section('content')
<section class="content">
    @include('subscription_pay.partials.css')
    @php
        $sp = \App\Utils\SubscriptionPay::class;
        $d = [$sp, 'date'];
        $retry = $p->package && ! $p->package->trashed()
            ? action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$p->package_id]).($p->coupon_code ? '?code='.urlencode($p->coupon_code) : '')
            : url('subscription');
    @endphp
    <div class="sp-wrap sp-narrow">
        <div class="sp-card sp-result" id="sp_result" data-status="{{ $p->status }}" aria-live="polite">
            @if ($p->status === 'successful')
                <div class="ic"><i class="fas fa-check" aria-hidden="true"></i></div>
                <h1>@lang('subpay.ok_t')</h1>
                <p>@lang('subpay.ok_s', ['plan' => optional($p->package)->name, 'from' => $d(optional($p->subscription)->start_date), 'to' => $d(optional($p->subscription)->end_date)])</p>
                @if ($p->business && $p->business->slug)
                    <div class="sp-note">@lang('subpay.ok_address')<br><b style="word-break:break-all;">{{ route('business.login', $p->business->slug) }}</b></div>
                @endif
            @elseif ($p->isOpen())
                <div class="ic wait"><i class="fas fa-sync-alt sp-spin" aria-hidden="true"></i></div>
                <h1>@lang('subpay.wait_t')</h1>
                <p>@lang('subpay.wait_s')</p>
                <div class="sp-note" id="sp_long" hidden>@lang('subpay.wait_long')</div>
            @elseif ($p->status === 'problem')
                <div class="ic wait"><i class="fas fa-search-dollar" aria-hidden="true"></i></div>
                <h1>@lang('subpay.prob_t')</h1>
                <p>@lang('subpay.prob_s')</p>
            @else
                <div class="ic bad"><i class="fas fa-times" aria-hidden="true"></i></div>
                <h1>@lang($p->status === 'expired' ? 'subpay.late_t' : 'subpay.no_t')</h1>
                <p>@lang($p->status === 'expired' ? 'subpay.late_s' : 'subpay.no_s')</p>
            @endif

            <table class="sp-sum" style="text-align:left;">
                <tr><td>@lang('subpay.sum_plan')</td><td>{{ optional($p->package)->name }}</td></tr>
                <tr><td>@lang($p->status === 'successful' ? 'subpay.r_paid' : 'subpay.sum_total')</td><td>{{ $sp::money($p->received && $p->status !== 'created' ? $p->received : $p->amount) }}</td></tr>
                <tr><td>@lang('subpay.ref')</td><td style="word-break:break-all;">{{ $p->trans_id ?: $p->external_id }}</td></tr>
            </table>
            @if ($p->environment === 'sandbox')<div class="sp-note warn">@lang('subpay.r_test')</div>@endif

            <div class="sp-acts">
                @if ($p->status === 'successful')
                    <a class="sp-btn" id="sp_go" href="{{ url('home') }}">@lang('subpay.ok_go')</a>
                    <a class="sp-btn alt" id="sp_receipt" href="{{ url('subscription/payment/'.$p->external_id.'/receipt') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('subpay.receipt')</a>
                @elseif ($p->isOpen())
                    <a class="sp-btn alt" href="{{ $p->link }}">@lang('subpay.wait_open')</a>
                    <a class="sp-btn alt" href="{{ url('subscription') }}">@lang('subpay.back')</a>
                @else
                    @if ($p->status !== 'problem')<a class="sp-btn" id="sp_again" href="{{ $retry }}">@lang('subpay.again')</a>@endif
                    <a class="sp-btn alt" href="{{ url('subscription') }}">@lang('subpay.mine_title')</a>
                @endif
            </div>
        </div>
    </div>
</section>
@endsection

@section('javascript')
    @if ($p->isOpen())
        <script type="text/javascript">
            $(document).ready(function() {
                // asks every 10 seconds while the phone confirms (Fapshi allows six questions a minute), then more slowly
                var t0 = Date.now();
                function ask() {
                    $.ajax({ url: @json(url('subscription/payment/'.$p->external_id.'/status')), dataType: 'json', global: false })
                        .done(function(r) { if (!r.open) { location.reload(); return; } next(); })
                        .fail(next);
                }
                function next() {
                    var s = (Date.now() - t0) / 1000;
                    if (s > 60) { document.getElementById('sp_long').hidden = false; }
                    if (s < 1800) { setTimeout(ask, s < 240 ? 10000 : 30000); }
                }
                setTimeout(ask, 5000);
            });
        </script>
    @endif
@endsection
