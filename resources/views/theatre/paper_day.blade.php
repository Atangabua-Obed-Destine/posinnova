@include('medicine_chart.print_head', ['title' => __('theatre.p_programme'), 'sub' => $day->copy()->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY'), 'back' => url('theatre?day=' . $day->toDateString()), 'land' => true])
@if ($list->isEmpty())
    <p>@lang('theatre.p_none')</p>
@else
<table><thead><tr><th style="width:52px">@lang('theatre.time')</th><th>@lang('theatre.room')</th><th>@lang('lang_v1.patient')</th><th>@lang('theatre.operation')</th><th>@lang('theatre.surgeon')</th><th>@lang('theatre.anaesthesia')</th><th>@lang('theatre.blood_group')</th><th style="width:74px">@lang('theatre.p_start')</th><th style="width:74px">@lang('theatre.p_end')</th><th style="width:150px">@lang('theatre.p_note_col')</th></tr></thead><tbody>
    @foreach ($list as $b)
        @php $pd = optional($b->patient)->patientDetails; $alg = \App\Utils\ClinicAllergies::summary($pd)['list']; @endphp
        <tr><td><b>{{ $b->scheduled_at->format('H:i') }}</b>{{ $b->scheduled_at->isSameDay($day) ? '' : ' (' . $b->scheduled_at->format('d/m') . ')' }}@if ($b->est_minutes)<br>{{ \App\Utils\TheatreSafety::minutes($b->est_minutes) }}@endif</td><td>{{ $b->room }}</td>
            <td><b>{{ optional($b->patient)->name }}</b><br>{{ collect([optional($pd)->file_number, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null, $b->admission_id ? trim(optional(optional($b->admission)->ward)->name . ' ' . optional(optional($b->admission)->bed)->bed_number) : __('theatre.outpatient')])->filter()->implode(' · ') }}@if ($alg)<br><b style="color:#b42318">{{ __('theatre.p_allergy', ['list' => implode(', ', $alg)]) }}</b>@endif</td>
            <td><b>{{ $b->procedure_name }}{{ $b->side && $b->side !== 'none' ? ' · ' . mb_strtoupper(__('theatre.side_' . $b->side)) : '' }}</b>{{ $b->urgency !== 'planned' ? ' · ' . __('theatre.urg_' . $b->urgency) : '' }}@if ($b->diagnosis)<br>{{ $b->diagnosis }}@endif</td>
            <td>{{ trim((string) optional($b->surgeon)->user_full_name) }}</td><td>{{ $b->anaesthesia ? __('theatre.an_' . $b->anaesthesia) : '' }}@if ($b->anaesthetist)<br>{{ trim($b->anaesthetist->user_full_name) }}@endif</td>
            <td>{{ optional($pd)->blood_group }}@if ($b->blood_units)<br><b>{{ __('theatre.i_ready_blood', ['n' => $b->blood_units]) }}</b>@endif</td><td>{{ optional($b->started_at)->format('H:i') }}</td><td>{{ optional($b->ended_at)->format('H:i') }}</td><td>{{ $b->preop_notes ? \Illuminate\Support\Str::limit($b->preop_notes, 90) : '' }}</td></tr>
    @endforeach
</tbody></table>
@endif
</body></html>
