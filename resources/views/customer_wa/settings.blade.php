@extends('layouts.app')
@section('title', __('custwa.title'))

@section('content')
<style>
    .cw { max-width: 980px; }
    .cw h1 { font-size: 24px; font-weight: 700; margin: 0 0 4px; }
    .cw .cw-lead { color: #4b5563; margin: 0 0 16px; }
    .cw-box { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px 18px; margin-bottom: 16px; }
    .cw-box h2 { font-size: 17px; font-weight: 700; margin: 0 0 12px; }
    .cw-check { display: flex; gap: 10px; align-items: flex-start; padding: 10px 0; border-bottom: 1px dashed #e5e7eb; cursor: pointer; font-weight: normal; width: 100%; }
    .cw-check input { width: 22px; height: 22px; margin-top: 1px; flex: none; }
    .cw-check b { font-size: 15px; }
    .cw-small { color: #6b7280; font-size: 13px; }
    .cw-row { display: flex; gap: 16px; flex-wrap: wrap; margin-top: 12px; }
    .cw-row > div { flex: 1; min-width: 220px; }
    .cw-row label { font-weight: 600; display: block; margin-bottom: 4px; }
    .cw-row select { min-height: 40px; }
    .cw-btn { display: inline-flex; align-items: center; gap: 6px; border-radius: 8px; padding: 9px 16px; font-weight: 700; min-height: 42px; border: 1px solid #d1d5db; background: #fff; color: #111827; text-decoration: none !important; }
    .cw-btn.pri { background: #16a34a; border-color: #16a34a; color: #fff !important; }
    .cw-how { display: flex; gap: 12px; align-items: flex-start; padding: 12px; border-radius: 10px; }
    .cw-how.auto { background: #f0fdf4; border: 1px solid #bbf7d0; }
    .cw-how.link { background: #eff6ff; border: 1px solid #bfdbfe; }
    .cw-how i.big { font-size: 28px; color: #16a34a; }
    .cw-pre { white-space: pre-wrap; background: #ecfdf5; border-radius: 10px; padding: 12px 14px; font-family: inherit; font-size: 14px; border: 1px solid #d1fae5; max-width: 460px; overflow-wrap: anywhere; }
    .cw-tpl { border-top: 1px solid #f3f4f6; padding: 12px 0; }
    .cw-tpl code { font-size: 13px; }
    .cw-tpl .cw-pre { background: #f9fafb; border-color: #e5e7eb; }
    .cw-note { color: #374151; font-size: 13px; background: #f9fafb; border-radius: 8px; padding: 10px 12px; }
</style>

<section class="content cw" id="cw_settings">
    <h1><i class="fab fa-whatsapp" style="color:#16a34a;"></i> {{ __('custwa.title') }}</h1>
    <p class="cw-lead">{{ __('custwa.sub') }}</p>

    <form method="POST" action="{{ url('whatsapp-receipts') }}" class="cw-box" id="cw_form">
        @csrf
        <h2>{{ __('custwa.s_what') }}</h2>
        <label class="cw-check"><input type="checkbox" name="receipt" value="1" id="cw_receipt" {{ $s['receipt'] ? 'checked' : '' }}>
            <span><b>{{ __('custwa.s_receipt') }}</b><br><span class="cw-small">{{ __('custwa.s_receipt_help') }}</span></span></label>
        <label class="cw-check"><input type="checkbox" name="payment" value="1" id="cw_payment" {{ $s['payment'] ? 'checked' : '' }}>
            <span><b>{{ __('custwa.s_payment') }}</b><br><span class="cw-small">{{ __('custwa.s_payment_help') }}</span></span></label>
        <label class="cw-check"><input type="checkbox" name="delivery" value="1" id="cw_delivery" {{ ($s['delivery'] ?? 0) ? 'checked' : '' }}>
            <span><b>{{ __('custwa.s_delivery') }}</b><br><span class="cw-small">{{ __('custwa.s_delivery_help') }}</span></span></label>
        <label class="cw-check" style="border-bottom:0;"><input type="checkbox" name="items" value="1" id="cw_items" {{ $s['items'] ? 'checked' : '' }}>
            <span>{{ __('custwa.s_items') }}</span></label>
        <div class="cw-row">
            <div>
                <label for="cw_scope">{{ __('custwa.s_scope') }}</label>
                <select name="scope" id="cw_scope" class="form-control">
                    <option value="till" {{ $s['scope'] == 'till' ? 'selected' : '' }}>{{ __('custwa.s_scope_till') }}</option>
                    <option value="all" {{ $s['scope'] == 'all' ? 'selected' : '' }}>{{ __('custwa.s_scope_all') }}</option>
                </select>
            </div>
            <div>
                <label for="cw_lang">{{ __('custwa.s_lang') }}</label>
                <select name="lang" id="cw_lang" class="form-control">
                    <option value="fr" {{ $s['lang'] == 'fr' ? 'selected' : '' }}>Français</option>
                    <option value="en" {{ $s['lang'] == 'en' ? 'selected' : '' }}>English</option>
                </select>
            </div>
        </div>
        <p class="cw-small" style="margin:12px 0;">{{ __('custwa.s_who') }}</p>
        <button type="submit" class="cw-btn pri" id="cw_save"><i class="fas fa-check"></i> {{ __('custwa.s_save') }}</button>
    </form>

    <div class="cw-box" id="cw_how">
        <h2>{{ __('custwa.s_how') }}</h2>
        @if ($ready)
            <div class="cw-how auto"><i class="fab fa-whatsapp big"></i><div><b>{{ __('custwa.s_how_auto') }}</b><br><span class="cw-small">{{ __('custwa.s_how_auto_sub') }}</span></div></div>
        @else
            <div class="cw-how link"><i class="fas fa-hand-pointer big" style="color:#2563eb;"></i><div><b>{{ __('custwa.s_how_link') }}</b><br><span class="cw-small">{{ __('custwa.s_how_link_sub') }}</span></div></div>
            @if ($s['receipt'] || $s['payment'])
                <p style="margin:12px 0 0;">{{ __('custwa.s_connect') }} — <a href="{{ url('clinic/whatsapp') }}" id="cw_connect"><b>{{ __('custwa.s_connect_btn') }}</b></a></p>
            @endif
        @endif
        <p class="cw-note" style="margin:12px 0 0;">{{ __('custwa.s_manual') }}</p>
    </div>

    <div class="cw-box" id="cw_preview">
        <h2>{{ __('custwa.s_preview') }}</h2>
        @if ($preview)
            <div class="cw-pre" id="cw_preview_text">{{ $preview }}</div>
        @else
            <p class="cw-small">{{ __('custwa.s_preview_none') }}</p>
        @endif
    </div>

    @if ($acc && $acc->hasCredentials())
        <div class="cw-box" id="cw_tpls">
            <h2>{{ __('custwa.s_tpls') }}</h2>
            <p class="cw-small">{{ __('custwa.s_tpls_sub') }}</p>
            @foreach (\App\Utils\CustomerWhatsApp::KINDS as $kind)
                @php $tn = \App\Utils\CustomerWhatsApp::templateName($business_id, $kind); @endphp
                @foreach (['fr', 'en'] as $lg)
                    @php $st = $acc->templateStatus($tn, $lg); @endphp
                    <div class="cw-tpl">
                        <div><b>{{ __('custwa.s_tpl_name') }}:</b> <code>{{ $tn }}</code> · <b>{{ __('custwa.s_tpl_lang') }}:</b> {{ $lg }} ·
                            <b>{{ __('custwa.s_tpl_status') }}:</b>
                            @if ($st)<span class="label {{ strtoupper($st) == 'APPROVED' ? 'label-success' : (strtoupper($st) == 'REJECTED' ? 'label-danger' : 'label-warning') }}">{{ $st }}</span>
                            @else<span class="text-muted">{{ __('custwa.s_not_sent') }}</span>@endif</div>
                        <div class="cw-row" style="margin-top:6px;">
                            <div><div class="cw-small">{{ __('custwa.s_tpl_text') }}</div><div class="cw-pre">{{ __('custwa.tpl_' . $kind, [], $lg) }}</div></div>
                            <div><div class="cw-small">{{ __('custwa.s_tpl_samples') }}</div>
                                <ol style="padding-left:20px; margin:4px 0; font-size:13px;">
                                    @foreach (\App\Utils\CustomerWhatsApp::sampleParams($business_id, $kind, $lg) as $v)<li>{{ $v }}</li>@endforeach
                                </ol></div>
                        </div>
                    </div>
                @endforeach
            @endforeach
            <form method="POST" action="{{ url('whatsapp-receipts/check') }}" style="margin-top:8px;">@csrf
                <button class="cw-btn" id="cw_check" {{ $acc->waba_id ? '' : 'disabled' }}><i class="fas fa-sync"></i> {{ __('custwa.s_check') }}</button>
                @if ($acc->templates_checked_at)<span class="cw-small">&nbsp;{{ @format_datetime($acc->templates_checked_at) }}</span>@endif
            </form>
        </div>

        <div class="cw-box" id="cw_log">
            <h2>{{ __('custwa.s_log') }}</h2>
            @if ($log->isEmpty())
                <p class="cw-small">{{ __('custwa.s_log_none') }}</p>
            @else
                <div class="table-responsive">
                    <table class="table table-condensed" style="font-size:13px;">
                        <tbody>
                            @foreach ($log as $m)
                                <tr>
                                    <td>{{ @format_datetime($m->created_at) }}</td>
                                    <td>{{ __('custwa.kind_' . $m->kind) }}</td>
                                    <td>{{ optional($m->patient)->name }} <span class="text-muted">+{{ $m->wa_number }}</span></td>
                                    <td><span class="label {{ in_array($m->status, ['delivered', 'read', 'sent']) ? 'label-success' : ($m->status == 'failed' ? 'label-danger' : 'label-default') }}">{{ $m->status }}</span>
                                        @if ($m->status == 'failed' && $m->error_message)<br><span class="text-danger">{{ \Illuminate\Support\Str::limit($m->error_message, 120) }}</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</section>
@endsection
