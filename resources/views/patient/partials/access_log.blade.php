{{--
    PosInnova: who opened this patient's file (App\Utils\PatientAccessLog). For the director and whoever may read the log.
    $contact
--}}
@if (\App\Utils\PatientAccessLog::canRead(auth()->user()))
    @php $pa_rows = \App\Utils\PatientAccessLog::forPatient(session('user.business_id'), $contact->id, 50); @endphp
    <details class="pa-box" id="pa_box">
        <summary><i class="fas fa-user-shield" aria-hidden="true"></i> @lang('paccess.who_opened') <span class="pa-n">({{ $pa_rows->count() >= 50 ? '50+' : $pa_rows->count() }})</span></summary>
        <p class="pa-lead">@lang('paccess.who_opened_lead')</p>
        @if ($pa_rows->isEmpty())
            <p class="text-muted">@lang('paccess.none')</p>
        @else
            <div class="table-responsive">
                <table class="table table-condensed pa-table">
                    <thead><tr><th>@lang('paccess.col_when')</th><th>@lang('paccess.col_who')</th><th>@lang('paccess.col_what')</th><th>@lang('paccess.col_ip')</th></tr></thead>
                    <tbody>
                        @foreach ($pa_rows as $r)
                            @php $pa_url = \App\Utils\PatientAccessLog::url($r->area, $r->subject_id, $r->contact_id); $pa_late = \App\Utils\PatientAccessLog::offHours($r->created_at); @endphp
                            <tr @if ($pa_late) class="pa-late" title="@lang('paccess.tile_off_hours')" @endif>
                                <td>{{ \Carbon::parse($r->created_at)->format('d/m/Y H:i') }}@if ($pa_late) <i class="fas fa-moon" aria-label="@lang('paccess.tile_off_hours')"></i>@endif</td>
                                <td>{{ trim(($r->surname ?? '') . ' ' . ($r->first_name ?? '') . ' ' . ($r->last_name ?? '')) ?: $r->username }}</td>
                                <td>@if ($pa_url)<a href="{{ $pa_url }}">@lang('paccess.area_' . $r->area)</a>@else @lang('paccess.area_' . $r->area) @endif</td>
                                <td><small class="text-muted">{{ $r->ip }}</small></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <a href="{{ action([\App\Http\Controllers\ClinicReportController::class, 'show'], ['file_access']) }}?{{ http_build_query(['period' => 'year', 'q' => $contact->name]) }}">@lang('paccess.see_all')</a>
        @endif
    </details>
    <style>
        .pa-box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 10px 12px; margin: 12px 0; background: #fff; }
        .pa-box summary { cursor: pointer; font-weight: 700; font-size: 15px; }
        .pa-n { color: #667085; font-weight: 500; }
        .pa-lead { color: #475467; margin: 6px 0; }
        .pa-late td { background: #fffaeb; }
    </style>
@endif
