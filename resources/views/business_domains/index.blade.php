@extends('layouts.app')
@section('title', __('domains.title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('domains.title') }} <small class="tw-text-gray-600">{{ __('domains.lead') }}</small></h1>
</section>
<section class="content">
    <style>
        .dm-wrap { max-width: 1040px; }
        .dm-note { background: #f2f4f7; border-radius: 12px; padding: 12px 14px; font-size: 13px; color: #344054; margin-bottom: 14px; }
        .dm-card { background: #fff; border: 1px solid #eaecf0; border-radius: 14px; padding: 14px 16px; margin-bottom: 12px; }
        .dm-card.dm-has { border-color: #d0d5dd; }
        .dm-top { display: flex; flex-wrap: wrap; gap: 10px 18px; align-items: center; }
        .dm-name { min-width: 220px; flex: 1 1 220px; }
        .dm-name b { font-size: 15px; display: block; }
        .dm-name small { color: #667085; }
        .dm-name a { color: #475467; font-size: 12.5px; word-break: break-all; }
        .dm-form { display: flex; gap: 6px; flex: 2 1 380px; align-items: center; }
        .dm-form .form-control { max-width: 300px; }
        .dm-pill { display: inline-block; border-radius: 999px; padding: 3px 10px; font-size: 12.5px; font-weight: 600; }
        .dm-st-live { background: #ecfdf3; color: #067647; }
        .dm-st-dns { background: #fffaeb; color: #b54708; }
        .dm-st-cert { background: #eff8ff; color: #175cd3; }
        .dm-st-failed { background: #fef3f2; color: #b42318; }
        .dm-help { color: #475467; font-size: 13px; margin: 8px 0 0; }
        .dm-rec { margin-top: 10px; }
        .dm-rec h4 { font-size: 13.5px; font-weight: 700; margin: 0 0 4px; }
        .dm-rec table { width: 100%; font-size: 13px; margin-top: 6px; }
        .dm-rec th { color: #667085; font-weight: 600; padding: 4px 8px; border-bottom: 1px solid #eaecf0; }
        .dm-rec td { padding: 6px 8px; border-bottom: 1px solid #f2f4f7; }
        .dm-rec code { background: #f2f4f7; color: #101828; padding: 1px 6px; border-radius: 6px; }
        .dm-ok { color: #067647; } .dm-bad { color: #b42318; } .dm-wait { color: #b54708; }
    </style>
    <div class="dm-wrap">
        @if (! $on)
            <div class="dm-note" id="dm_off"><i class="fas fa-info-circle"></i> {{ __('domains.off') }}</div>
        @endif
        <div class="dm-note" id="dm_how"><i class="fas fa-globe-africa"></i> {{ __('domains.how') }}
            @if ($ip) <br><b>{{ __('domains.server_ip', ['ip' => $ip]) }}</b>@endif
        </div>

        @foreach ($rows as $r)
            <div class="dm-card {{ $r['domain'] ? 'dm-has' : '' }}" id="dm_{{ $r['id'] }}" data-state="{{ $r['state'] }}">
                <div class="dm-top">
                    <div class="dm-name">
                        <b>{{ $r['name'] }}</b>
                        <small>{{ __('bizlogin.type_'.$r['type']) }}@if (! $r['active']) · {{ __('domains.inactive') }}@endif</small>
                        @if ($r['address'])
                            <br><a href="{{ $r['address'] }}" target="_blank" rel="noopener">{{ __('domains.now_at') }}: {{ preg_replace('#^https?://#', '', rtrim($r['address'], '/')) }}</a>
                        @endif
                    </div>
                    <form method="POST" action="{{ action([\App\Http\Controllers\BusinessDomainController::class, 'save'], [$r['id']]) }}" class="dm-form" autocomplete="off">
                        @csrf
                        <input type="text" class="form-control dm-input" name="domain" id="dm_input_{{ $r['id'] }}" value="{{ $r['domain'] }}" placeholder="{{ __('domains.placeholder') }}" spellcheck="false" autocapitalize="off" aria-label="{{ __('domains.domain') }}">
                        <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-dw-btn-sm tw-text-white dm-save">{{ __('domains.save') }}</button>
                        @if ($r['domain'])
                            <button type="submit" name="domain" value="" class="tw-dw-btn tw-dw-btn-ghost tw-dw-btn-sm dm-remove" onclick="return confirm({{ json_encode(__('domains.remove_confirm')) }});">{{ __('domains.remove') }}</button>
                        @endif
                    </form>
                    @if ($r['state'])
                        <span class="dm-pill dm-st-{{ $r['state'] }}">{{ __('domains.st_'.$r['state']) }}</span>
                        @if (! empty($r['link']))
                            <a href="{{ $r['link'] }}" target="_blank" rel="noopener" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline dm-open"><i class="fas fa-external-link-alt"></i> {{ __('domains.open') }}</a>
                        @endif
                    @endif
                </div>
                @if ($r['domain'])
                    <p class="dm-help">{{ __('domains.st_'.$r['state'].'_help') }}@if ($r['note']) <span class="dm-bad">({{ \Illuminate\Support\Str::limit($r['note'], 160) }})</span>@endif</p>
                    @if ($r['state'] !== 'live')
                        <div class="dm-rec">
                            <h4>{{ __('domains.records') }}</h4>
                            <div class="dm-help" style="margin:0;">{{ __('domains.records_help') }}</div>
                            <table>
                                <tr><th>{{ __('domains.r_type') }}</th><th>{{ __('domains.r_host') }}</th><th>{{ __('domains.r_value') }}</th><th>{{ __('domains.r_now') }}</th></tr>
                                @foreach ($r['records'] as $rec)
                                    <tr class="dm-record" data-name="{{ $rec['name'] }}" data-ok="{{ $rec['ok'] ? 1 : 0 }}">
                                        <td><code>A</code></td>
                                        <td><code>{{ $rec['host'] }}</code> <small class="text-muted">{{ $rec['name'] }}</small>@if ($rec['optional']) <small class="text-muted">· {{ __('domains.r_optional') }}</small>@endif</td>
                                        <td><code>{{ $rec['value'] ?: '?' }}</code></td>
                                        <td>
                                            @if ($rec['ok'])
                                                <span class="dm-ok"><i class="fas fa-check-circle"></i> {{ __('domains.r_ok') }}</span>
                                            @elseif ($rec['now'])
                                                <span class="dm-bad"><i class="fas fa-times-circle"></i> {{ __('domains.r_elsewhere', ['ips' => implode(', ', $rec['now'])]) }}</span>
                                            @else
                                                <span class="dm-wait"><i class="fas fa-hourglass-half"></i> {{ __('domains.r_none') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
</section>
@endsection
