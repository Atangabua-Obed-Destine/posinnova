{{--
    PosInnova hospital step 3: the ICD-10 codes of a consultation, and the notifiable disease to tell the district about.
    $dx_rows (App\Utils\ClinicIcd10::forConsultation)
--}}
@if (! empty($dx_rows))
    <div class="dx-show" id="dx_show">
        <strong>@lang('phealth.dx_label'):</strong>
        <ul style="list-style:none;padding:0;margin:4px 0 8px">
            @foreach ($dx_rows as $d)
                <li style="padding:3px 0">
                    <span style="font-family:monospace;font-weight:700;background:#eff8ff;color:#175cd3;border-radius:6px;padding:1px 6px">{{ $d['code'] }}</span>
                    {{ $d['title'] }}
                    @if ($d['primary'] ?? false)<small style="color:#175cd3;font-weight:700;text-transform:uppercase">· @lang('phealth.dx_main')</small>@endif
                    @if ($d['certainty'] === 'suspected')<span class="label label-warning">@lang('phealth.dx_suspected')</span>@endif
                    <small class="text-muted">· {{ $d['new'] ? __('phealth.dx_new_case') : __('phealth.dx_follow_up') }}</small>
                </li>
            @endforeach
        </ul>
        @php $dx_mape = collect($dx_rows)->filter(fn ($d) => ! empty($d['mape'])); @endphp
        @foreach ($dx_mape as $d)
            @php $dx_id = $d['id'] ?? null; @endphp
            <div class="dx-notify {{ $d['immediate'] ? 'is-now' : 'is-week' }}" role="status" data-code="{{ $d['code'] }}"
                 style="border-radius:10px;padding:8px 10px;margin:6px 0;display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;{{ $d['immediate'] ? 'background:#fef3f2;border:1px solid #f04438;color:#912018' : 'background:#fffaeb;border:1px solid #fedf89;color:#7a2e0e' }}">
                <span><i class="fas fa-bullhorn" aria-hidden="true"></i>
                    {{ $d['immediate'] ? __('phealth.dx_mape_now', ['disease' => $d['mape_label']]) : __('phealth.dx_mape_week', ['disease' => $d['mape_label']]) }}</span>
                @if ($d['notified_at'])
                    <small>{{ __('phealth.mape_notified_on', ['date' => \Carbon::parse($d['notified_at'])->format('d/m/Y H:i')]) }}</small>
                @elseif ($d['immediate'] && $dx_id)
                    <form method="POST" action="{{ action([\App\Http\Controllers\ClinicPublicHealthController::class, 'notified'], [$dx_id]) }}" style="margin:0">
                        @csrf
                        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-bg-white tw-border-none" style="color:#b42318">@lang('phealth.mape_mark')</button>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
@endif
