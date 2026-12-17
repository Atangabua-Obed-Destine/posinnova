@php
    $pd = optional($r->patient)->patientDetails;
    $age = optional($pd)->date_of_birth ? \Carbon\Carbon::parse($pd->date_of_birth)->age : null;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
    $line = collect([optional($pd)->file_number, $age !== null ? __('theatre.p_age', ['n' => $age]) : null, optional($pd)->sex, optional(optional($r->admission)->ward)->name, optional(optional($r->admission)->bed)->bed_number ? __('theatre.bed', ['bed' => $r->admission->bed->bed_number]) : null])->filter()->implode(' · ');
@endphp
@include('medicine_chart.print_head', ['title' => __('blood.slip_title'), 'sub' => $r->ref_no . ' · ' . $r->created_at->format('d/m/Y H:i'), 'back' => url('blood-bank/requests/' . $r->id)])
<p class="no-print" style="text-align:center"><a href="?lang=en">English</a> · <a href="?lang=fr">Français</a></p>
<table>
    <tr><th style="width:32%">@lang('lang_v1.patient')</th><td><b style="font-size:15px">{{ optional($r->patient)->name }}</b><br>{{ $line }}</td></tr>
    <tr><th>@lang('lang_v1.blood_group')</th><td><b style="font-size:15px">{{ $r->patient_group ?: ($facts['group'] ?: '............') }}</b> @if (! $r->patient_group)<span class="mute">@lang('blood.to_confirm')</span>@endif</td></tr>
    <tr><th>@lang('blood.what')</th><td><b>{{ trans_choice('blood.bags', $r->units, ['n' => $r->units]) }}</b> · {{ __('blood.p_' . $r->product) }}{{ $r->ml ? ' · ' . __('blood.give_ml', ['n' => $r->ml]) : '' }}</td></tr>
    <tr><th>@lang('blood.how_soon')</th><td>{{ __('blood.urg_' . $r->urgency) }}{{ $r->urgency === 'planned' ? ' · ' . $r->needed_at->format('d/m/Y H:i') : '' }}</td></tr>
    <tr><th>@lang('blood.why')</th><td>{{ __('blood.re_' . $r->reason) }} {{ $r->reason_note }}{{ $r->hb ? ' · ' . __('blood.hb_is', ['n' => $r->hb + 0]) : '' }}</td></tr>
    <tr><th>@lang('blood.before')</th><td>{{ $facts['reacted']->where('request_id', '!=', $r->id)->isNotEmpty() ? __('blood.bf_reacted') : ($r->before ? __('blood.bf_' . $r->before) : '............') }}</td></tr>
    @if ($r->patient_group)<tr><th>@lang('blood.groups_wanted')</th><td><b>{{ implode(', ', \App\Utils\BloodBank::groupsFor($r->product, $r->patient_group)) }}</b></td></tr>@endif
    <tr><th>@lang('blood.doctor')</th><td>{{ $name($r->by) }}<br><br>@lang('blood.signature'): ..............................</td></tr>
</table>
<h3 style="margin:16px 0 6px">@lang('blood.tube')</h3>
<table><tr><th style="width:32%">@lang('blood.taken_by')</th><td class="box"></td><th style="width:18%">@lang('blood.date_time')</th><td class="box" style="width:22%"></td></tr></table>
<p class="mute">@lang('blood.tube_h')</p>
<p style="margin-top:14px">@lang('blood.slip_elsewhere') {{ $business->name }}.</p>
</body></html>
