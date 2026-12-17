{{-- the text of the two certificates, inside clinic/documents/print: $doc, $d (fields), $t, $patient, $pd, $issuer --}}
@php
    $I = \App\Utils\InjuryCases::class; $R = \App\Utils\Registers::class;
    $day = fn ($x) => $x ? \Carbon\Carbon::parse($x)->format('d/m/Y') : '';
    $born = $pd && $pd->date_of_birth ? \Carbon\Carbon::parse($pd->date_of_birth) : null;
    $who = $patient->name . ($pd && $pd->is_unidentified ? ' (' . __('reg.pp_unknown') . ')' : '');
    $para = fn ($k, $x) => trim((string) $x) === '' ? '' : '<p class="sent"><b>' . e(__('reg.' . $k)) . '</b><br>' . nl2br(e($x)) . '</p>';
    $words = class_exists('NumberFormatter') ? new \NumberFormatter(app()->getLocale(), \NumberFormatter::SPELLOUT) : null;
    $inWords = fn ($n) => $words ? $words->format($n) : $n;
@endphp
<p class="sent">{{ __('reg.pp_me', ['doctor' => implode(', ', array_filter([$issuer, $d['doctor_title'] ?? null, ! empty($d['doctor_no']) ? __('reg.order_no', ['no' => $d['doctor_no']]) : null])), 'at' => \Carbon\Carbon::parse($d['examined_at'])->format('d/m/Y, H:i')]) }}
    {{ __('reg.pp_asked_' . (in_array($d['asked_by'] ?? '', ['police', 'court', 'insurer'], true) ? $d['asked_by'] : 'self'), ['ref' => $d['requisition'] ?? '']) }}</p>
<table class="f"><tr><th>{{ __(! empty($d['shown_id']) ? 'reg.pp_name' : 'reg.pp_says_name') }}</th><td><b>{{ $who }}</b></td></tr>
    @if ($born)<tr><th>@lang('reg.pp_born')</th><td>{{ ! empty($pd->dob_estimated) ? __('reg.pp_about', ['n' => $born->diffInYears(\Carbon\Carbon::parse($d['examined_at']))]) : $born->format('d/m/Y') . ' (' . $R::ageWords($born, $d['examined_at']) . ')' }}</td></tr>@endif
    @if ($pd && in_array($pd->sex, ['M', 'F'], true))<tr><th>@lang('reg.pp_sex')</th><td>{{ __('reg.sex_' . $pd->sex) }}</td></tr>@endif
    @if (! empty($d['shown_id']))<tr><th>@lang('reg.f_shown_id')</th><td>{{ $d['shown_id'] }}</td></tr>@endif
    @if (! empty($patient->address_line_1))<tr><th>@lang('reg.pp_home')</th><td>{{ $patient->address_line_1 }}</td></tr>@endif</table>
@if ($t === 'injury_certificate')
    <p class="sent"><b>@lang('reg.pp_said')</b><br>{{ collect([__('reg.ca_' . ($d['cause'] ?? 'other')), ! empty($d['happened_on']) ? __('reg.pp_on', ['date' => $day($d['happened_on'])]) . (! empty($d['happened_time']) ? ', ' . $d['happened_time'] : '') : null, $d['happened_where'] ?? null])->filter()->implode(' · ') }}<br>{!! nl2br(e($d['said'] ?? '')) !!}</p>
    {!! $para('pp_complaints', $d['complaints'] ?? '') !!}
    <p class="sent" style="margin-bottom:4px"><b>@lang('reg.pp_seen')</b></p>
    @if (! empty($d['general']))<p class="sent" style="margin-top:0">{!! nl2br(e($d['general'])) !!}</p>@endif
    @if (! empty($d['injuries']))<ol class="sent" style="margin-top:0;padding-left:22px">@foreach ($d['injuries'] as $x)<li>{{ $I::injuryWords($x) }}</li>@endforeach</ol>@else<p class="sent" style="margin-top:0">@lang('reg.pp_none')</p>@endif
    {!! $para('pp_tests', $d['tests'] ?? '') . $para('pp_care', $d['care'] ?? '') . $para('pp_cannot', $d['cannot'] ?? '') !!}
    <div class="box"><h3>@lang('reg.pp_itt')</h3><p class="sent" style="margin:0">@if (($d['itt'] ?? '') === 'days'){{ trans_choice('reg.pp_itt_days', $d['itt_days'], ['n' => $d['itt_days'], 'words' => $inWords($d['itt_days'])]) }}@elseif (($d['itt'] ?? '') === 'none')@lang('reg.pp_itt_none')@else{{ __('reg.pp_itt_later') }}{{ ! empty($d['itt_again']) ? ' ' . __('reg.pp_itt_again', ['date' => $day($d['itt_again'])]) : '' }}@endif {{ ! empty($d['reserve']) ? __('reg.pp_reserve') : '' }}</p></div>
@else
    <p class="sent">{{ collect([__('reg.ca_' . ($d['cause'] ?? 'other')), ! empty($d['happened_on']) ? __('reg.pp_on', ['date' => $day($d['happened_on'])]) : null, $d['happened_where'] ?? null])->filter()->implode(' · ') }}@if (! empty($d['first_no'])) · {{ __('reg.pp_first', ['no' => $d['first_no'], 'date' => $day($d['first_on'] ?? null)]) }}@endif</p>
    {!! $para('pp_state', $d['state'] ?? '') !!}
    <div class="box"><h3>@lang('reg.pp_end')</h3><p class="sent" style="margin:0">{{ __('reg.pp_' . ($d['healed'] ?? 'not_yet'), ['date' => $day($d['healed_on'] ?? null)]) }}</p>
        @if (! empty($d['marks']))<p class="sent" style="margin:6px 0 0">{!! nl2br(e($d['marks'])) !!}</p>@endif
        @if (isset($d['loss']))<p class="sent" style="margin:6px 0 0">{{ __('reg.pp_loss', ['n' => $d['loss']]) }}</p>@endif
        @if (isset($d['itt_total']))<p class="sent" style="margin:6px 0 0">{{ trans_choice('reg.pp_itt_total', $d['itt_total'], ['n' => $d['itt_total'], 'words' => $inWords($d['itt_total'])]) }}</p>@endif</div>
@endif
<p class="note">@lang('reg.pp_for')</p>
