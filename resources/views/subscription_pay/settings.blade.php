@extends('layouts.app')
@section('title', __('subpay.a_title'))

{{-- PosInnova, administrator: the platform's Fapshi account for subscriptions, the fee, and every payment --}}
@section('content')
@include('superadmin::layouts.nav')
<section class="content">
    @include('subscription_pay.partials.css')
    @php
        $sp = \App\Utils\SubscriptionPay::class;
        $C = \App\Http\Controllers\SubscriptionPayController::class;
        $live = $s['on'] && $s['ok_at'] && $francs && $env;
        $chip = ['successful' => '', 'created' => 'grey', 'pending' => 'warn', 'failed' => 'grey', 'expired' => 'grey', 'problem' => 'bad'];
    @endphp
    <div class="sp-wrap">
        <div class="sp-now" style="margin-bottom:14px;">
            <div>
                <h1 style="margin:0;font-size:23px;font-weight:800;">@lang('subpay.a_title')</h1>
                <div class="sp-muted">@lang('subpay.a_lead')</div>
            </div>
            <span class="sp-chip {{ $live ? ($env === 'live' ? '' : 'warn') : 'grey' }}" id="sp_state">@lang($live ? ($env === 'live' ? 'subpay.a_state_live' : 'subpay.a_state_test') : 'subpay.a_state_off')</span>
        </div>

        @if (! $francs)<div class="sp-note bad">@lang('subpay.a_warn_money')</div>@endif
        @if (! $paid_plans)<div class="sp-note warn" id="sp_warn_noplan">@lang('subpay.a_warn_noplan') <a href="{{ action([\Modules\Superadmin\Http\Controllers\PackagesController::class, 'index']) }}"><b>@lang('subpay.a_warn_free_link')</b></a></div>@endif
        @if ($free_plans->isNotEmpty())
            <div class="sp-note warn" id="sp_warn_free">@lang('subpay.a_warn_free', ['names' => $free_plans->map(fn ($p) => '"'.$p->name.'" ('.trans_choice('subpay.for_'.$p->interval, (int) $p->interval_count, ['n' => $p->interval_count]).')')->implode(', ')]) <a href="{{ action([\Modules\Superadmin\Http\Controllers\PackagesController::class, 'index']) }}"><b>@lang('subpay.a_warn_free_link')</b></a></div>
        @endif

        <form method="POST" action="{{ action([$C, 'save']) }}" class="sp-card" id="sp_settings" autocomplete="off">
            @csrf
            <div class="checkbox" style="margin-top:0;"><label style="font-weight:700;"><input type="checkbox" name="on" value="1" {{ $s['on'] ? 'checked' : '' }}> @lang('subpay.a_on')</label></div>
            <h2 style="margin-top:14px;">@lang('subpay.a_keys')</h2>
            <p class="sp-muted">@lang('subpay.a_keys_help')</p>
            <div class="row">
                <div class="col-sm-6"><div class="form-group"><label for="sp_user">@lang('subpay.a_user')</label>
                    <input type="text" class="form-control" id="sp_user" name="api_user" value="{{ $s['api_user'] }}" autocomplete="off"></div></div>
                <div class="col-sm-6"><div class="form-group"><label for="sp_key">@lang('subpay.a_key')</label>
                    <input type="password" class="form-control" id="sp_key" name="api_key" autocomplete="new-password" placeholder="{{ $s['api_key'] !== '' ? __('subpay.a_stored') : 'FAK_…' }}">
                    @if ($s['api_key'] !== '')<label style="font-weight:400;"><input type="checkbox" name="api_key_clear" value="1"> @lang('subpay.a_clear')</label>@endif</div></div>
                <div class="col-sm-6"><div class="form-group"><label for="sp_hook">@lang('subpay.a_webhook')</label>
                    <div class="sp-row"><input type="text" class="form-control" id="sp_hook" readonly value="{{ url('webhook/fapshi-subscription') }}"><button type="button" class="sp-btn alt" id="sp_copy" data-done="@lang('subpay.a_copied')">@lang('subpay.a_copy')</button></div>
                    <p class="help-block">@lang('subpay.a_webhook_help')</p></div></div>
                <div class="col-sm-6"><div class="form-group"><label for="sp_secret">@lang('subpay.a_secret')</label>
                    <input type="password" class="form-control" id="sp_secret" name="webhook_secret" autocomplete="new-password" placeholder="{{ $s['webhook_secret'] !== '' ? __('subpay.a_stored') : '' }}">
                    @if ($s['webhook_secret'] !== '')<label style="font-weight:400;"><input type="checkbox" name="webhook_secret_clear" value="1"> @lang('subpay.a_clear')</label>@endif</div></div>
            </div>
            <h2>@lang('subpay.a_fee')</h2>
            <div class="row">
                <div class="col-xs-6 col-sm-3"><div class="form-group"><label for="sp_pc">@lang('subpay.a_fee_pc')</label><input type="number" min="0" max="20" step="0.01" class="form-control" id="sp_pc" name="fee_percent" value="{{ $s['fee_percent'] }}"></div></div>
                <div class="col-xs-6 col-sm-3"><div class="form-group"><label for="sp_fix">@lang('subpay.a_fee_fix')</label><input type="number" min="0" max="5000" step="1" class="form-control" id="sp_fix" name="fee_fixed" value="{{ $s['fee_fixed'] }}"></div></div>
                <div class="col-sm-6"><p class="help-block" style="margin-top:24px;">@lang('subpay.a_fee_help')</p></div>
            </div>
            <div class="sp-row" style="flex-wrap:wrap;">
                <button type="submit" class="sp-btn">@lang('subpay.a_save')</button>
                @if ($s['api_key'] !== '')<button type="button" class="sp-btn alt" id="sp_test">@lang('subpay.a_test')</button>@endif
            </div>
            <div id="sp_test_out" class="sp-note" hidden role="status"></div>
        </form>

        <div class="sp-card" id="payments">
            <div class="sp-now">
                <h2>@lang('subpay.a_payments')</h2>
                <div class="sp-muted">@lang('subpay.a_received'): <b style="color:#101828;">{{ $sp::money($month['sum']) }}</b> ({{ trans_choice('subpay.a_month_n', $month['n'], ['n' => $month['n']]) }})</div>
            </div>
            <div style="overflow-x:auto;margin-top:10px;"><div class="sp-tabs">
                @foreach (['all', 'paid', 'open', 'problem', 'failed'] as $f)
                    <a href="{{ action([$C, 'settings'], ['show' => $f]) }}#payments" style="text-decoration:none;"><button type="button" tabindex="-1" class="{{ $show === $f ? 'on' : '' }}">@lang('subpay.a_f_'.$f){{ $f === 'problem' && $problems ? ' ('.$problems.')' : '' }}</button></a>
                @endforeach
            </div></div>
            @if ($rows->isEmpty())
                <p class="sp-muted">@lang('subpay.a_none')</p>
            @else
                <table class="sp-table">
                    <thead><tr>@foreach (['date', 'business', 'plan', 'amount', 'status', 'ref'] as $h)<th>@lang('subpay.a_c_'.$h)</th>@endforeach<th></th></tr></thead>
                    <tbody>
                    @foreach ($rows as $p)
                        <tr data-pay="{{ $p->id }}">
                            <td data-l="@lang('subpay.a_c_date')">{{ ($p->paid_at ?: $p->created_at)->format($sp::dateFormat().' H:i') }}</td>
                            <td data-l="@lang('subpay.a_c_business')">@if ($p->quote_id)<a href="{{ action([\App\Http\Controllers\PlanAdminController::class, 'show'], [optional($p->quote)->request_id ?: 0]) }}">{{ optional(optional($p->quote)->request)->name ?: '#'.$p->quote_id }}</a>@else<a href="{{ action([\Modules\Superadmin\Http\Controllers\BusinessController::class, 'show'], [$p->business_id]) }}">{{ optional($p->business)->name ?: '#'.$p->business_id }}</a>@endif</td>
                            <td data-l="@lang('subpay.a_c_plan')">{{ $p->quote_id ? __('plans.quotation').' '.optional($p->quote)->number : optional($p->package)->name }}@if ($p->coupon_code) <span class="sp-chip grey">{{ $p->coupon_code }}</span>@endif</td>
                            <td data-l="@lang('subpay.a_c_amount')"><b style="white-space:nowrap;">{{ $sp::money($p->received ?: $p->amount) }}</b></td>
                            <td data-l="@lang('subpay.a_c_status')"><span><span class="sp-chip {{ $p->handled_at ? 'grey' : $chip[$p->status] ?? 'grey' }}">@lang('subpay.st_'.$p->status)</span>
                                @if ($p->environment === 'sandbox')<span class="sp-chip warn">@lang('subpay.a_test_tag')</span>@endif
                                @if ($p->status === 'problem' && $p->reason)<br><small>{{ $p->reason }}</small>@endif
                                @if ($p->handled_at)<br><small>&#10003; {{ $sp::date($p->handled_at) }}: {{ $p->handled_note }}</small>@endif</span></td>
                            <td data-l="@lang('subpay.a_c_ref')">{{ $p->trans_id }}</td>
                            <td>
                                @if ($p->isOpen())
                                    <form method="POST" action="{{ action([$C, 'check'], [$p->id]) }}">@csrf<button type="submit" class="btn btn-default btn-sm">@lang('subpay.a_check')</button></form>
                                @elseif ($p->status === 'successful' && ! $p->quote_id)
                                    <a class="btn btn-default btn-sm" href="{{ url('subscription/payment/'.$p->external_id.'/receipt') }}">@lang('subpay.receipt')</a>
                                @elseif ($p->status === 'problem' && ! $p->handled_at)
                                    <form method="POST" action="{{ action([$C, 'handled'], [$p->id]) }}" class="sp-row">@csrf<input type="text" name="note" class="form-control input-sm" required maxlength="240" placeholder="@lang('subpay.a_handle_ph')" aria-label="@lang('subpay.a_handle_ph')"><button type="submit" class="btn btn-default btn-sm">@lang('subpay.a_handle')</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
            @endif
        </div>
    </div>
</section>
@endsection

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            $('#sp_copy').on('click', function() {
                var b = $(this), f = document.getElementById('sp_hook');
                f.select();
                (navigator.clipboard ? navigator.clipboard.writeText(f.value) : Promise.reject()).catch(function() { document.execCommand('copy'); });
                b.text(b.data('done'));
            });
            $('#sp_test').on('click', function() {
                var b = $(this).prop('disabled', true), out = $('#sp_test_out');
                $.post(@json(action([\App\Http\Controllers\SubscriptionPayController::class, 'test'])), { _token: $('meta[name=csrf-token]').attr('content') })
                    .done(function(r) { out.prop('hidden', false).attr('class', 'sp-note ' + (r.ok ? 'good' : 'bad')).text(r.msg); })
                    .fail(function() { out.prop('hidden', false).attr('class', 'sp-note bad').text(@json(__('subpay.test_down'))); })
                    .always(function() { b.prop('disabled', false); });
            });
        });
    </script>
@endsection
