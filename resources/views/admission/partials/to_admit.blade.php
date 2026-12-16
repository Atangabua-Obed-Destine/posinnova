{{-- PosInnova: asked by a doctor, in no bed yet ($to_admit, App\Utils\WardCare::toAdmit) --}}
@if ($to_admit->isNotEmpty())
    <div id="to_admit" style="background:#f5f3ff;border:1px solid #c4b5fd;border-left:6px solid #6d28d9;border-radius:12px;padding:12px 16px;margin-bottom:16px">
        <strong style="font-size:16px"><i class="fas fa-procedures" aria-hidden="true"></i> @lang('wardcare.to_admit') ({{ $to_admit->count() }})</strong>
        <p class="text-muted" style="margin:2px 0 8px">@lang('wardcare.to_admit_help')</p>
        @foreach ($to_admit as $ta)
            <div style="display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;background:#fff;border-radius:10px;padding:8px 12px;margin-top:6px">
                <div style="flex:1 1 260px;min-width:0">
                    <b>{!! \App\Utils\WardCare::emergencyMark(optional($ta->visit)->type) !!}{{ optional($ta->patient)->name }}</b>
                    <small class="text-muted">{{ optional(optional($ta->patient)->patientDetails)->file_number }}</small><br>
                    <span>{{ \Illuminate\Support\Str::limit($ta->diagnosis ?: $ta->chief_complaint, 110) }}</span>
                    <small class="text-muted">{{ __('wardcare.asked_by', ['name' => trim(optional($ta->consultedBy)->user_full_name), 'time' => $ta->created_at->format($ta->created_at->isToday() ? 'H:i' : 'd/m H:i')]) }}</small>
                </div>
                @if (\App\Utils\WardCare::knowsBeds(auth()->user()))<a href="{{ \App\Utils\WardCare::admitUrl($ta) }}" class="tw-dw-btn tw-dw-btn-sm tw-text-white tw-border-none" style="background:#6d28d9;min-height:40px"><i class="fas fa-bed" aria-hidden="true"></i> @lang('lang_v1.admit_patient')</a>@endif
            </div>
        @endforeach
    </div>
@endif
