@extends('layouts.app')
@section('title', $w('title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $w('title') }}
        <small class="tw-text-gray-600">{{ $w('subtitle') }}</small>
    </h1>
</section>

<section class="content">
    <div class="row">
        <div class="col-md-7">
            @component('components.widget', ['class' => 'box-primary', 'title' => __('edutrustpay.connection')])
                <p style="margin-top:0;">{{ $w('intro') }}</p>

                @if (! $hasLedger)
                    <div class="callout callout-warning"><i class="fas fa-exclamation-triangle"></i> {{ $w('no_ledger') }}</div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger" id="etp_errors">
                        @foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach
                    </div>
                @endif

                {!! Form::open(['url' => action([\App\Http\Controllers\EdutrustPayController::class, 'update']), 'method' => 'put', 'id' => 'etp_form', 'autocomplete' => 'off']) !!}
                    <div class="form-group @error('endpoint') has-error @enderror">
                        <label for="etp_endpoint">@lang('edutrustpay.endpoint')</label>
                        <input type="url" class="form-control" id="etp_endpoint" name="endpoint" required
                               value="{{ old('endpoint', $setting->endpoint ?: $defaultEndpoint) }}">
                        <p class="help-block">@lang('edutrustpay.endpoint_help')</p>
                    </div>
                    <div class="form-group @error('institution_ref') has-error @enderror">
                        <label for="etp_ref">{{ $w('institution_ref') }}</label>
                        <input type="text" class="form-control" id="etp_ref" name="institution_ref" required maxlength="64"
                               placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" value="{{ old('institution_ref', $setting->institution_ref) }}">
                    </div>
                    <div class="form-group @error('key_id') has-error @enderror">
                        <label for="etp_key">@lang('edutrustpay.key_id')</label>
                        <input type="text" class="form-control" id="etp_key" name="key_id" required maxlength="120"
                               value="{{ old('key_id', $setting->key_id) }}">
                    </div>
                    <div class="form-group @error('secret') has-error @enderror">
                        <label for="etp_secret">@lang('edutrustpay.secret')</label>
                        <input type="password" class="form-control" id="etp_secret" name="secret" autocomplete="new-password"
                               placeholder="{{ $setting->hasSecret() ? __('edutrustpay.secret_keep', ['hint' => $setting->secretHint()]) : '' }}">
                        <p class="help-block">@lang('edutrustpay.secret_help')</p>
                    </div>
                    <div class="checkbox">
                        <label>
                            <input type="checkbox" name="enabled" value="1" id="etp_enabled" {{ old('enabled', $setting->enabled) ? 'checked' : '' }}>
                            <strong>{{ $w('enabled') }}</strong>
                        </label>
                        <p class="help-block">{{ $w('enabled_help') }}</p>
                    </div>
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="etp_save">@lang('messages.save')</button>
                {!! Form::close() !!}
            @endcomponent
        </div>

        <div class="col-md-5">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('edutrustpay.status')])
                <table class="table table-condensed" style="margin-bottom:10px;">
                    <tr>
                        <th>{{ $w('state') }}</th>
                        <td id="etp_state">
                            @if (! $setting->isConfigured())
                                <span class="label label-default">@lang('edutrustpay.state_not_set')</span>
                            @elseif (! $setting->enabled)
                                <span class="label label-warning">@lang('edutrustpay.state_off')</span>
                            @else
                                <span class="label label-success">@lang('edutrustpay.state_on')</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th>@lang('edutrustpay.last_test')</th>
                        <td>
                            @if ($setting->last_tested_at)
                                <span class="label {{ $setting->last_test_ok ? 'label-success' : 'label-danger' }}">{{ $setting->last_test_ok ? __('edutrustpay.ok') : __('edutrustpay.failed') }}</span>
                                <small class="text-muted">{{ @format_datetime($setting->last_tested_at) }}</small>
                                @if (! $setting->last_test_ok)<br><small>{{ $setting->last_test_message }}</small>@endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th>@lang('edutrustpay.scheduler')</th>
                        <td id="etp_scheduler">
                            <span class="label {{ $scheduler === 'running' ? 'label-success' : 'label-danger' }}">@lang('edutrustpay.scheduler_'.$scheduler)</span>
                            @if ($scheduler !== 'running')<br><small>@lang('edutrustpay.scheduler_help')</small>@endif
                        </td>
                    </tr>
                    @if ($owner && $setting->group_state)
                        <tr>
                            <th>@lang('edutrustpay.shop_day')</th>
                            <td id="etp_shop_day">@if ($setting->trade_sent_at){{ @format_datetime($setting->trade_sent_at) }}@else<span class="text-muted">—</span>@endif</td>
                        </tr>
                        <tr>
                            <th>@lang('edutrustpay.shop_stock')</th>
                            <td id="etp_shop_stock">@if ($setting->stock_sent_at){{ @format_datetime($setting->stock_sent_at) }}@else<span class="text-muted">—</span>@endif</td>
                        </tr>
                        <tr>
                            <th>@lang('edutrustpay.shop_others')</th>
                            <td id="etp_shop_others">
                                @if ($setting->group_state === 'on' && $setting->sisters)
                                    @foreach ($setting->sisters as $s)
                                        <div>{{ \App\Http\Controllers\ShopMoveController::stockWords($s) }}</div>
                                    @endforeach
                                    <a href="{{ url('shop-moves') }}">@lang('shopmoves.menu')</a>
                                @else
                                    <small class="text-muted">@lang('edutrustpay.shop_alone')</small>
                                @endif
                            </td>
                        </tr>
                    @endif
                    <tr>
                        <th>@lang('edutrustpay.waiting')</th>
                        <td>{{ $pending }} @if ($failed) · <span class="text-danger">{{ trans_choice('edutrustpay.failed_n', $failed, ['n' => $failed]) }}</span>@endif</td>
                    </tr>
                </table>

                <p class="text-muted" style="font-size:12px;">@lang('edutrustpay.what_is_sent')</p>

                @if ($setting->isConfigured())
                    <form method="POST" action="{{ action([\App\Http\Controllers\EdutrustPayController::class, 'test']) }}" style="display:inline-block;">
                        @csrf
                        <button type="submit" class="tw-dw-btn tw-dw-btn-outline tw-dw-btn-sm" id="etp_test"><i class="fas fa-plug"></i> @lang('edutrustpay.test')</button>
                    </form>
                    @if ($setting->enabled)
                        <form method="POST" action="{{ action([\App\Http\Controllers\EdutrustPayController::class, 'sendNow']) }}" style="display:inline-block;" id="etp_send_form">
                            @csrf
                            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-dw-btn-sm tw-text-white" id="etp_send" style="height:auto;min-height:2rem;white-space:normal;padding-top:6px;padding-bottom:6px;"><i class="fas fa-paper-plane"></i> {{ $w('send_now', ['months' => implode(', ', array_map(fn ($m) => \Carbon\Carbon::createFromFormat('!Y-m', $m)->translatedFormat('M Y'), $months))]) }}</button>
                        </form>
                    @endif
                    @if ($failed)
                        <form method="POST" action="{{ action([\App\Http\Controllers\EdutrustPayController::class, 'retry']) }}" style="display:inline-block;">
                            @csrf
                            <button type="submit" class="tw-dw-btn tw-dw-btn-warning tw-dw-btn-sm" id="etp_retry"><i class="fas fa-redo"></i> @lang('edutrustpay.retry')</button>
                        </form>
                    @endif
                @endif
            @endcomponent
        </div>
    </div>

    @component('components.widget', ['class' => 'box-solid', 'title' => __('edutrustpay.history')])
        @if ($items->isEmpty())
            <p class="text-muted" style="margin:0;">@lang('edutrustpay.history_empty')</p>
        @else
            <div class="table-responsive">
                <table class="table table-striped table-condensed" id="etp_history">
                    <thead><tr>
                        <th>@lang('edutrustpay.what')</th><th>@lang('edutrustpay.month')</th><th>@lang('edutrustpay.version')</th>
                        <th>@lang('edutrustpay.result')</th><th>@lang('edutrustpay.when')</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($items as $it)
                            <tr>
                                <td>@lang('edutrustpay.kind_'.$it->kind)</td>
                                <td>{{ preg_match('/^\d{4}-\d{2}$/', (string) $it->period) ? \Carbon\Carbon::createFromFormat('!Y-m', $it->period)->translatedFormat('F Y') : '—' }}</td>
                                <td>{{ in_array($it->kind, ['heartbeat', 'trade', 'stock', 'move'], true) ? '—' : $it->sequence }}</td>
                                <td>
                                    @if ($it->status === 'delivered')
                                        <span class="label label-success">@lang('edutrustpay.delivered')</span>
                                    @elseif ($it->status === 'pending')
                                        <span class="label label-info">@lang('edutrustpay.pending')</span>
                                        @if ($it->attempts)<small class="text-muted">@lang('edutrustpay.retrying', ['n' => $it->attempts])</small>@endif
                                    @else
                                        <span class="label label-danger">@lang('edutrustpay.failed')</span>
                                        <small>{{ app(\App\Http\Controllers\EdutrustPayController::class)->why($it) }}</small>
                                    @endif
                                </td>
                                <td><small>{{ @format_datetime($it->delivered_at ?? $it->updated_at) }}</small></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endcomponent

    {{-- PosInnova: the statistics pages the console links to, and who from the health service may open them --}}
    @if(! $owner && \App\Utils\Oversight::available())
    @php
        $ov_bid = (int) session('user.business_id');
        $ov_grants = DB::table('oversight_grants as g')->join('users as u', 'u.id', '=', 'g.user_id')->where('g.business_id', $ov_bid)->whereNull('g.revoked_at')
            ->get(['g.*', 'u.username', 'u.first_name', 'u.last_name']);
        $ov_log = DB::table('oversight_access_log as l')->join('users as u', 'u.id', '=', 'l.user_id')->where('l.business_id', $ov_bid)->orderByDesc('l.id')->limit(20)
            ->get(['l.*', 'u.username', 'u.first_name', 'u.last_name']);
    @endphp
    @component('components.widget', ['class' => 'box-solid', 'title' => __('oversight.grants_title')])
        <p>@lang('oversight.grants_intro')</p>
        <p><strong>@lang('oversight.console_link')</strong> <code id="ov_console_link">{{ url('oversight/'.$ov_bid) }}</code></p>
        <table class="table table-condensed" id="ov_grants">
            <thead><tr><th>@lang('oversight.g_who')</th><th>@lang('oversight.g_sees')</th><th></th></tr></thead>
            <tbody>
            @forelse($ov_grants as $g)
                <tr><td>{{ trim($g->first_name.' '.$g->last_name) }} <small class="text-muted">{{ $g->username }}</small></td>
                    <td>@lang('oversight.tab_statistics')@if($g->see_activity), @lang('oversight.tab_activity')@endif @if($g->see_stock), @lang('oversight.tab_stock')@endif @if($g->see_money), @lang('oversight.tab_money')@endif</td>
                    <td><form method="POST" action="{{ url('diocesan-console/oversight/'.$g->id.'/revoke') }}" onsubmit="return confirm(@json(__('oversight.revoke_confirm')));">@csrf
                        <button class="btn btn-xs btn-default">@lang('oversight.revoke')</button></form></td></tr>
            @empty
                <tr><td colspan="3" class="text-muted">@lang('oversight.no_grants')</td></tr>
            @endforelse
            </tbody>
        </table>
        <form method="POST" action="{{ url('diocesan-console/oversight') }}" id="ov_grant_form" class="form-inline" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
            @csrf
            <input type="text" class="form-control" name="username" required maxlength="40" placeholder="{{ __('oversight.g_username_ph') }}">
            <label style="font-weight:normal"><input type="checkbox" name="scopes[]" value="activity"> @lang('oversight.tab_activity')</label>
            <label style="font-weight:normal"><input type="checkbox" name="scopes[]" value="stock"> @lang('oversight.tab_stock')</label>
            <label style="font-weight:normal"><input type="checkbox" name="scopes[]" value="money"> @lang('oversight.tab_money')</label>
            <button type="submit" class="btn btn-primary btn-sm">@lang('oversight.grant')</button>
        </form>
        <p class="help-block">@lang('oversight.grant_help')</p>
        @if($ov_log->isNotEmpty())
            <details style="margin-top:8px"><summary style="cursor:pointer">@lang('oversight.log_title')</summary>
                <table class="table table-condensed" id="ov_log" style="margin-top:6px">
                    @foreach($ov_log as $l)
                        <tr><td>{{ \Carbon\Carbon::parse($l->created_at)->format('d/m/Y H:i') }}</td><td>{{ trim($l->first_name.' '.$l->last_name) }}</td>
                            <td>@lang('oversight.tab_'.($l->page === 'hospital' ? 'statistics' : $l->page)) {{ $l->subject }}</td>
                            <td>{{ $l->start_date ? \Carbon\Carbon::parse($l->start_date)->format('d/m/Y') : '' }}{{ $l->end_date && $l->end_date !== $l->start_date ? ' – '.\Carbon\Carbon::parse($l->end_date)->format('d/m/Y') : '' }}</td></tr>
                    @endforeach
                </table>
            </details>
        @endif
    @endcomponent
    @endif
</section>
@endsection

@section('javascript')
<script>
    // Switching reporting on sends this business's figures to the diocese: confirm it first.
    var etpWasOn = {{ $setting->enabled ? 'true' : 'false' }}, etpConfirmed = false;
    $('#etp_form').on('submit', function (e) {
        if (etpConfirmed || etpWasOn || ! $('#etp_enabled').is(':checked')) { return; }
        e.preventDefault();
        var form = this;
        swal({
            title: @json($w('confirm_title')),
            text: @json($w('confirm_text')),
            icon: 'warning',
            buttons: [@json(__('messages.cancel')), @json(__('edutrustpay.confirm_yes'))],
        }).then(function (ok) {
            if (ok) { etpConfirmed = true; form.submit(); return; }
            // The site-wide double-submit guard disabled Save: give it back after "Cancel".
            $('#etp_save').prop('disabled', false).removeAttr('disabled');
        });
    });

    // Sending three months can take a moment: say so and stop a second click.
    $('#etp_send_form').on('submit', function () {
        $('#etp_send').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> ').append(document.createTextNode(@json(__('edutrustpay.sending'))));
    });
</script>
@endsection
