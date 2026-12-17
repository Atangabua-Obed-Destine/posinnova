{{-- to the centre that goes on with the follow-up --}}
@include('medicine_chart.print_head', ['title' => __('reg.letter'), 'sub' => $c->number . ' · ' . today()->format('d/m/Y'), 'back' => url('registers/' . $program . '/' . $c->id)])
<p class="no-print" style="text-align:center"><a href="?lang=en">English</a> · <a href="?lang=fr">Français</a></p>
@php
    $R = \App\Utils\Registers::class; $F = \App\Utils\CareFollow::class; $d = fn ($k) => $c->d($k); $last = $c->visits->where('kind', 'visit')->first();
    $row = fn ($k, $v) => trim((string) $v) === '' ? '' : '<tr><th style="width:36%">' . e(__('reg.' . $k)) . '</th><td>' . e($v) . '</td></tr>';
    $resw = function ($r) { if ($r->kind === 'vl') { return $r->result === 'und' ? __('reg.und') : number_format($r->value, 0, ',', ' ') . ' cp/ml'; } if ($r->kind === 'cd4') { return $r->value . '/mm³'; } return __('reg.' . ($r->kind === 'sputum' ? 'sp_' : ($r->kind === 'xpert' ? 'xp_' : 'r_')) . $r->result); };
@endphp
<div class="alg">@lang('reg.letter_closed')</div>
<p style="font-size:14px">{{ __('reg.letter_dear', ['to' => $c->to_facility ?: '……………………………………']) }}</p>
<table><tbody>
    {!! $row('person', optional($c->patient)->name . ' · ' . $R::line($c->patient)) . $row('mother', optional($c->mother)->name) . $row('letter_for', __('reg.pg_' . $program)) . $row('f_entered_on', $c->entered_on->format('d/m/Y'))
        . ($program === 'tb' ? $row('q_form', __('reg.fm_' . $d('form')) . ' ' . $d('site')) . $row('q_category', $d('category') ? __('reg.ct_' . $d('category')) : '') . $row('q_hiv', $d('hiv') && $d('hiv') !== 'no' ? __('reg.r_' . $d('hiv')) : __('reg.not_tested')) : '')
        . $row('f_treatment_on', $c->treatment_on ? $c->treatment_on->format('d/m/Y') . ' (' . trans_choice('reg.n_months', max(0, $F::month($c)), ['n' => $F::month($c)]) . ')' : '') . $row('f_regimen', $c->regimen) . ($program === 'hiv' ? $row('q_stage', $d('stage')) . $row('q_state', in_array($d('state'), ['pregnant', 'breast']) ? __('reg.st_' . $d('state')) : '') : '')
        . ($program === 'baby' ? $row('f_syrup_on', $d('syrup_on') ? \Carbon\Carbon::parse($d('syrup_on'))->format('d/m/Y') : '') . $row('q_feeding', $d('feeding') ? __('reg.fd_' . $d('feeding')) : '') : '')
        . ($last ? $row('last_visit', $last->seen_on->format('d/m/Y') . ($last->weight ? ' · ' . (float) $last->weight . ' kg' : '') . ($last->days ? ' · ' . __('reg.medicine_until', ['date' => $last->seen_on->copy()->addDays($last->days)->format('d/m/Y')]) : '')) : '') . $row('f_next_on', optional($c->next_on)->format('d/m/Y')) !!}
</tbody></table>
@if ($c->results->isNotEmpty())<h3 style="margin:14px 0 4px">@lang('reg.results')</h3><table><tbody>@foreach ($c->results->take(12) as $r)<tr><td>{{ $r->done_on->format('d/m/Y') }}</td><td>{{ __('reg.k_' . $r->kind) }}</td><td><b>{{ $resw($r) }}</b></td></tr>@endforeach</tbody></table>@endif
<p style="margin-top:14px">@lang('reg.letter_back')</p>
<table style="margin-top:20px"><tbody><tr><td style="height:70px;width:50%">{{ trim((string) auth()->user()->user_full_name) }}</td><td>@lang('reg.letter_slip')</td></tr></tbody></table>
</body></html>
