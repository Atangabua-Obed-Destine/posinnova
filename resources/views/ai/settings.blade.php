@extends('layouts.app')
@section('title', __('ai.title'))

@section('content')
@include('superadmin::layouts.nav')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('ai.title') }} <small class="tw-text-gray-600">{{ __('ai.lead') }}</small></h1>
</section>
<section class="content">
    <style>
        .ai-card { background: #fff; border: 1px solid #eaecf0; border-radius: 14px; padding: 16px 18px; margin-bottom: 14px; max-width: 980px; }
        .ai-card h3 { margin: 0 0 10px; font-size: 16px; font-weight: 700; }
        .ai-prov { border: 1px solid #eaecf0; border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; }
        .ai-prov h4 { margin: 0 0 8px; font-size: 15px; font-weight: 700; display: flex; justify-content: space-between; align-items: center; }
        .ai-res { margin-top: 6px; font-size: 13px; }
        .ai-res.ok { color: #067647; } .ai-res.bad { color: #b42318; }
        .ai-note { background: #f2f4f7; border-radius: 10px; padding: 10px 12px; font-size: 13px; color: #344054; }
    </style>
    @include('subscription_pay.partials.css')
    <div style="max-width:980px;">@include('ai.partials.businesses')</div>

    <h2 style="font-size:18px;font-weight:700;margin:22px 0 10px;">@lang('ai.g_t')</h2>
    <form method="POST" action="{{ action([\App\Http\Controllers\AiAssistantController::class, 'saveSettings']) }}" id="ai_settings_form" autocomplete="off">
        @csrf
        <div class="ai-card">
            <div class="checkbox"><label><input type="checkbox" name="enabled" value="1" id="ai_enabled" {{ $s['enabled'] ? 'checked' : '' }}> <strong>{{ __('ai.s_enabled') }}</strong></label></div>
            <div class="row">
                <div class="col-sm-4"><div class="form-group"><label for="ai_per_user">{{ __('ai.s_per_user') }}</label>
                    <input type="number" min="1" max="500" class="form-control" name="per_user_daily" id="ai_per_user" value="{{ $s['per_user_daily'] }}"></div></div>
                <div class="col-sm-4"><div class="form-group"><label for="ai_per_business">{{ __('ai.s_per_business') }}</label>
                    <input type="number" min="5" max="10000" class="form-control" name="per_business_daily" id="ai_per_business" value="{{ $s['per_business_daily'] }}"></div></div>
                <div class="col-sm-4"><div class="form-group"><label for="ai_first">{{ __('ai.s_first') }}</label>
                    <select class="form-control" name="first" id="ai_first">
                        @foreach ($s['providers'] as $p)
                            <option value="{{ $p['name'] }}" {{ $loop->first ? 'selected' : '' }}>{{ $p['label'] }}</option>
                        @endforeach
                    </select></div></div>
            </div>
            <div class="form-group" style="max-width:460px;"><label for="ai_new">@lang('ai.g_new')</label>
                <select class="form-control" name="new_businesses" id="ai_new">@foreach (['own', 'common'] as $k)<option value="{{ $k }}" @selected($policy === $k)>@lang('ai.g_new_'.$k)</option>@endforeach</select></div>
            <p class="ai-note"><i class="fas fa-user-shield"></i> {{ __('ai.s_privacy') }}</p>
        </div>

        <div class="ai-card">
            <h3>@lang('ai.g_key')</h3>
            <p class="sp-muted">@lang('ai.g_key_s')</p>
            @foreach ($s['providers'] as $p)
                <div class="ai-prov" id="ai_prov_{{ $p['name'] }}">
                    <h4>{{ $p['label'] }}
                        <button type="button" class="btn btn-default btn-sm ai-test" data-provider="{{ $p['name'] }}" {{ $p['key'] === '' ? 'disabled' : '' }}>{{ __('ai.s_test') }}</button>
                    </h4>
                    <div class="checkbox" style="margin-top:0;"><label><input type="checkbox" name="{{ $p['name'] }}_enabled" value="1" {{ $p['enabled'] ? 'checked' : '' }}> {{ __('ai.s_service_on') }}</label></div>
                    <div class="row">
                        <div class="col-sm-4"><div class="form-group"><label>{{ __('ai.s_model') }}</label>
                            <input type="text" class="form-control" name="{{ $p['name'] }}_model" value="{{ $p['model'] }}"></div></div>
                        <div class="col-sm-8"><div class="form-group"><label>{{ __('ai.s_key') }}</label>
                            <input type="password" class="form-control" name="{{ $p['name'] }}_key" id="ai_key_{{ $p['name'] }}" value="" autocomplete="new-password"
                                placeholder="{{ $p['key'] === '' ? __('ai.s_key_none') : $p['key_hint'] }}">
                            <p class="help-block">{{ $p['key'] === '' ? __('ai.s_key_none') : __('ai.s_key_set', ['hint' => $p['key_hint']]) }} {{ __('ai.s_key_help_' . $p['name']) }}</p>
                            @if ($p['key'] !== '')
                                <label class="tw-font-normal"><input type="checkbox" name="{{ $p['name'] }}_key_clear" value="1"> {{ __('ai.s_key_clear') }}</label>
                            @endif
                        </div></div>
                    </div>
                    <div class="ai-res" id="ai_res_{{ $p['name'] }}" role="status"></div>
                </div>
            @endforeach
            <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="ai_save">{{ __('ai.s_save') }}</button>
        </div>
    </form>

    <div class="ai-card" id="ai_usage">
        <h3>{{ __('ai.s_usage') }}</h3>
        <p>{{ __('ai.s_today', ['n' => $usage['today'], 'ok' => $usage['today_ok']]) }} · {{ __('ai.s_month', ['n' => $usage['month']]) }}</p>
        <div class="row">
            <div class="col-sm-6"><strong>{{ __('ai.s_by_business') }}</strong>
                @forelse ($usage['by_business'] as $r)<div>{{ $r->name ?: '—' }}: {{ $r->n }} ({{ (int) $r->ok }} ✓)</div>@empty<div class="text-muted">{{ __('ai.s_none') }}</div>@endforelse
            </div>
            <div class="col-sm-6"><strong>{{ __('ai.s_by_provider') }}</strong>
                @forelse ($usage['by_provider'] as $r)<div>{{ $r->provider }}: {{ $r->n }} · {{ $r->ms }} ms</div>@empty<div class="text-muted">{{ __('ai.s_none') }}</div>@endforelse
                <strong style="display:block;margin-top:8px;">{{ __('ai.s_errors') }}</strong>
                @forelse ($usage['errors'] as $r)<div class="text-muted small">{{ $r->created_at }} — {{ $r->error }}</div>@empty<div class="text-muted">{{ __('ai.s_none') }}</div>@endforelse
            </div>
        </div>
    </div>
</section>
@endsection

@section('javascript')
<script>
    $(function () {
        $('.ai-test').on('click', function () {
            var b = $(this), p = b.data('provider'), out = $('#ai_res_' + p);
            b.prop('disabled', true).text(@json(__('ai.s_testing')));
            out.removeClass('ok bad').text('');
            $.post(@json(action([\App\Http\Controllers\AiAssistantController::class, 'test'])), {provider: p, _token: $('meta[name="csrf-token"]').attr('content')})
                .done(function (r) { out.addClass(r.ok ? 'ok' : 'bad').text(r.msg); })
                .fail(function () { out.addClass('bad').text(@json(__('ai.err_network'))); })
                .always(function () { b.prop('disabled', false).text(@json(__('ai.s_test'))); });
        });
    });
</script>
@endsection
