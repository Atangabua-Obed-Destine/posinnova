@extends('layouts.app')
@section('title', __('ai.menu').': '.$biz->name)

{{-- PosInnova, superadmin: one business's own AI key, its limits and what it asked (App\Utils\Ai\AiSettings) --}}
@section('content')
@include('superadmin::layouts.nav')
<section class="content">
    @include('subscription_pay.partials.css')
    @php $C = \App\Http\Controllers\AiAssistantController::class; @endphp
    <div class="sp-wrap" style="max-width:760px;">
        <p><a href="{{ action([$C, 'settings']) }}">&larr; @lang('ai.menu')</a></p>
        <form method="POST" action="{{ action([$C, 'saveBusiness'], [$biz->id]) }}" id="ab_form" autocomplete="off">@csrf
            <div class="sp-card">
                <div class="sp-now">
                    <div><h2 style="font-size:21px;">{{ $biz->name }}</h2><div class="sp-muted">@lang('plans.name_'.(\App\Utils\PlanLevel::of($biz->id)))</div></div>
                    @include('ai.partials.state', ['state' => $state])
                </div>
                @if ($state === 'refused')<div class="sp-note bad" id="ab_error">@lang('ai.b_refused_s') <small style="display:block;">{{ $row->check_error }}</small></div>@endif
                @if ($biz_off)<div class="sp-note warn">@lang('ai.b_bizoff')</div>@endif

                <div style="margin-top:14px;">
                    @foreach (['own', 'common', 'off'] as $m)
                        <label class="ab-opt"><input type="radio" name="mode" value="{{ $m }}" @checked($mode === $m)><span><b>@lang('ai.m_'.$m)</b><small>@lang($m === 'common' && ! $common_ready ? 'ai.m_common_none' : 'ai.m_'.$m.'_s')</small></span></label>
                    @endforeach
                </div>
            </div>

            <div class="sp-card" id="ab_own">
                <h2>@lang('ai.b_key_t')</h2>
                <ol class="ab-how">
                    <li>{!! __('ai.how_1', ['link' => '<a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener">aistudio.google.com/apikey</a>']) !!}</li>
                    <li>@lang('ai.how_2', ['name' => $biz->name])</li>
                    <li>@lang('ai.how_3')</li>
                </ol>
                @foreach ($s['providers'] as $p)
                    @php $n = $p['name']; $has = $row && $row->{$n.'_key'}; @endphp
                    @if ($n === 'grok')<details class="sp-fold" @if ($has) open @endif style="margin-top:10px;"><summary>@lang('ai.b_grok')</summary>@endif
                    <div class="form-group" style="margin:10px 0 0;">
                        <label for="ab_{{ $n }}">{{ $p['label'] }}</label>
                        <input type="password" class="form-control" id="ab_{{ $n }}" name="{{ $n }}_key" autocomplete="new-password" spellcheck="false" maxlength="300" placeholder="{{ $has ? __('ai.b_saved', ['hint' => $p['key_hint']]) : __('ai.b_paste') }}">
                        @if ($has)<label style="font-weight:400;margin-top:6px;"><input type="checkbox" name="{{ $n }}_key_clear" value="1"> @lang('ai.s_key_clear')</label>@endif
                    </div>
                    <details class="sp-fold" style="margin-top:6px;"><summary>@lang('ai.b_model')</summary><input type="text" class="form-control" name="{{ $n }}_model" aria-label="@lang('ai.b_model')" maxlength="60" value="{{ $row->{$n.'_model'} ?? '' }}" placeholder="{{ $common[$n] }}"></details>
                    @if ($n === 'grok')</details>@endif
                @endforeach
                <p class="sp-muted" style="margin-top:12px;">@lang('ai.b_free')</p>
            </div>

            <div class="sp-card">
                <h2>@lang('ai.s_limits')</h2>
                <div class="row">
                    <div class="col-xs-6"><label for="ab_u">@lang('ai.s_per_user')</label><input type="number" class="form-control" id="ab_u" name="per_user_daily" min="1" max="500" value="{{ $row->per_user_daily ?? '' }}" placeholder="{{ $platform['per_user_daily'] }}"></div>
                    <div class="col-xs-6"><label for="ab_b">@lang('ai.s_per_business')</label><input type="number" class="form-control" id="ab_b" name="per_business_daily" min="1" max="10000" value="{{ $row->per_business_daily ?? '' }}" placeholder="{{ $platform['per_business_daily'] }}"></div>
                </div>
            </div>

            <button type="submit" class="sp-btn" id="ab_save" style="margin-bottom:16px;">@lang('ai.b_save')</button>
        </form>

        <div class="sp-card" id="ab_usage">
            <h2>@lang('ai.s_usage')</h2>
            <p>@lang('ai.s_today', ['n' => $use['today'], 'ok' => $use['today_ok']]). @lang('ai.s_month', ['n' => $use['month']]).</p>
            @if ($use['errors']->isNotEmpty())<p class="sp-muted"><b>@lang('ai.s_errors')</b>@foreach ($use['errors'] as $x)<br>{{ \Carbon\Carbon::parse($x->created_at)->format('d/m/Y H:i') }}: {{ $x->error }}@endforeach</p>@endif
        </div>
    </div>
</section>
<style>
    .ab-opt { display: flex; gap: 10px; align-items: flex-start; border: 1px solid #d0d5dd; border-radius: 12px; padding: 11px 13px; margin: 0 0 8px; cursor: pointer; font-weight: 400; }
    .ab-opt:has(input:checked) { border-color: #0f766e; background: #f0fdfa; } .ab-opt input { margin-top: 4px; } .ab-opt small { display: block; color: #475467; font-size: 13.5px; }
    .ab-how { margin: 0 0 6px; padding-left: 22px; list-style: decimal; color: #344054; } .ab-how li { padding: 3px 0; }
</style>
@endsection

@section('javascript')
<script>
    $(function () {
        function show() { $('#ab_own').toggle($('input[name=mode]:checked').val() === 'own'); }
        $('input[name=mode]').on('change', show); show();
        // a pasted key means "its own key"
        $('#ab_own input[type=password]').on('input', function () { if (this.value.trim()) { $('input[name=mode][value=own]').prop('checked', true); show(); } });
        $('#ab_form').on('submit', function () { $('#ab_save').prop('disabled', true).text(@json(__('ai.b_saving'))); });
    });
</script>
@endsection
