@extends('layouts.app')
@section('title', __('edutrustpay.title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('edutrustpay.title')
        <small class="tw-text-gray-600">@lang('edutrustpay.subtitle')</small>
    </h1>
</section>

<section class="content">
    <div class="row">
        <div class="col-md-7">
            @component('components.widget', ['class' => 'box-primary', 'title' => __('edutrustpay.connection')])
                <p style="margin-top:0;">@lang('edutrustpay.intro')</p>

                @if (! $hasLedger)
                    <div class="callout callout-warning"><i class="fas fa-exclamation-triangle"></i> @lang('edutrustpay.no_ledger')</div>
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
                        <label for="etp_ref">@lang('edutrustpay.institution_ref')</label>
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
                            <strong>@lang('edutrustpay.enabled')</strong>
                        </label>
                        <p class="help-block">@lang('edutrustpay.enabled_help')</p>
                    </div>
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="etp_save">@lang('messages.save')</button>
                {!! Form::close() !!}
            @endcomponent
        </div>

        <div class="col-md-5">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('edutrustpay.status')])
                <table class="table table-condensed" style="margin-bottom:10px;">
                    <tr>
                        <th>@lang('edutrustpay.state')</th>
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
                            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-dw-btn-sm tw-text-white" id="etp_send"><i class="fas fa-paper-plane"></i> @lang('edutrustpay.send_now', ['months' => implode(', ', array_map(fn ($m) => \Carbon\Carbon::createFromFormat('!Y-m', $m)->translatedFormat('M Y'), $months))])</button>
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
                                <td>{{ $it->period ? \Carbon\Carbon::createFromFormat('!Y-m', $it->period)->translatedFormat('F Y') : '—' }}</td>
                                <td>{{ $it->kind === 'heartbeat' ? '—' : $it->sequence }}</td>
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
            title: @json(__('edutrustpay.confirm_title')),
            text: @json(__('edutrustpay.confirm_text')),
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
