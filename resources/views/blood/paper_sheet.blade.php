@php
    $pd = optional($r->patient)->patientDetails;
    $age = optional($pd)->date_of_birth ? \Carbon\Carbon::parse($pd->date_of_birth)->age : null;
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
    $line = collect([optional($pd)->file_number, $age !== null ? __('theatre.p_age', ['n' => $age]) : null, optional($pd)->sex, optional(optional($r->admission)->ward)->name, optional(optional($r->admission)->bed)->bed_number ? __('theatre.bed', ['bed' => $r->admission->bed->bed_number]) : null])->filter()->implode(' · ');
@endphp
@include('medicine_chart.print_head', ['title' => __('blood.sheet'), 'sub' => $r->ref_no, 'back' => url('blood-bank/requests/' . $r->id)])
<p class="no-print" style="text-align:center"><a href="?lang=en">English</a> · <a href="?lang=fr">Français</a></p>
<table><tr><th style="width:22%">@lang('lang_v1.patient')</th><td><b style="font-size:15px">{{ optional($r->patient)->name }}</b> · {{ $line }}</td><th style="width:14%">@lang('blood.group')</th><td style="width:12%"><b style="font-size:16px">{{ $r->patient_group ?: '....' }}</b></td></tr></table>
@php $l = $r->issues->whereIn('status', ['held', 'out', 'running', 'done', 'stopped']); @endphp
@foreach ($l->isEmpty() ? [null] : $l as $i)
<h3 style="margin:14px 0 6px">@lang('blood.the_bag') {{ $i ? $i->bag->number . ' · ' . $i->bag->blood_group . ' · ' . __('blood.until', ['date' => $i->bag->expires_on->format('d/m/Y')]) : '..............................' }}</h3>
@if ($i && $i->crossmatch === 'none')<div class="alg">{{ __('blood.w_no_match', ['why' => $i->why_anyway]) }}</div>@endif
<table><tbody>
    @foreach (\App\Utils\BloodCare::CHECKS as $k)<tr><td>{{ __('blood.ch_' . $k, ['name' => optional($r->patient)->name, 'bag' => $i ? $i->bag->number : '....', 'g' => $i ? $i->bag->blood_group : '....', 'p' => $r->patient_group ?: '....', 'date' => $i ? $i->bag->expires_on->format('d/m/Y') : '....']) }}</td><td class="c" style="width:110px">☐ @lang('messages.yes') &nbsp; ☐ @lang('messages.no')</td></tr>@endforeach
    <tr><td>@lang('blood.two_sign')</td><td class="box" style="width:240px"></td></tr>
</tbody></table>
<table style="margin-top:6px"><thead><tr><th>@lang('blood.when_signs')</th><th>@lang('theatre.time')</th><th>@lang('theatre.v_temperature')</th><th>@lang('theatre.v_pulse')</th><th>@lang('wardcare.bp')</th><th>@lang('theatre.v_respiratory_rate')</th><th>@lang('blood.sign_name')</th></tr></thead><tbody>
    @foreach (['m_before', 'm_15', 'm_1h', 'm_2h', 'm_3h', 'm_end'] as $k)<tr><td>{{ __('blood.' . $k) }}</td>@for ($n = 0; $n < 6; $n++)<td class="box"></td>@endfor</tr>@endforeach
</tbody></table>
@endforeach
<div class="alg" style="margin-top:12px">@lang('blood.do_title')<ol style="margin:4px 0 0;font-weight:normal;color:#111">@foreach (range(1, 5) as $n)<li>{{ __('blood.do_' . $n) }}</li>@endforeach</ol></div>
<p class="mute">@lang('blood.sheet_note')</p>
</body></html>
