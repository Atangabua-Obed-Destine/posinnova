{{-- the card given to the mother --}}
@include('medicine_chart.print_head', ['title' => __('reg.card'), 'sub' => optional($file)->card_no ?: '', 'back' => url('registers/vaccines/card/' . $c->id)])
<p class="no-print" style="text-align:center"><a href="?lang=en">English</a> · <a href="?lang=fr">Français</a></p>
@php $V = \App\Utils\Vaccines::class; $R = \App\Utils\Registers::class; $born = $R::born($c); $next = $V::nextDay($plan); @endphp
<table><tbody><tr><th style="width:22%">@lang('reg.person')</th><td><b>{{ $c->name }}</b></td><th style="width:18%">@lang('reg.f_born')</th><td>{{ $born ? $born->format('d/m/Y') : '' }}</td></tr>
    <tr><th>@lang('reg.f_guardian')</th><td>{{ optional($file)->guardian }}</td><th>@lang('reg.number')</th><td>{{ optional($c->patientDetails)->file_number }}</td></tr></tbody></table>
<table style="margin-top:12px"><thead><tr><th>@lang('reg.vaccine')</th><th>@lang('reg.f_given_on')</th><th>@lang('reg.f_batch')</th><th>@lang('reg.to_come_on')</th></tr></thead><tbody>
    @foreach ($plan as $x)@if ($x['state'] !== 'past')<tr><td>{{ $V::name($x['v'], $x['n']) }} <span class="mute">{{ $V::against($x['v']) }}</span></td><td><b>{{ $x['row'] ? $x['row']->given_on->format('d/m/Y') : '' }}</b>{{ $x['row'] && ! $x['row']->here ? ' *' : '' }}</td><td>{{ $x['row'] ? $x['row']->batch_no : '' }}</td><td>{{ ! $x['row'] && $x['on'] && $x['state'] !== 'wait' ? $x['on']->format('d/m/Y') : '' }}</td></tr>@endif @endforeach
</tbody></table>
<p style="font-size:16px;margin-top:14px">@lang('reg.card_come') <b>{{ $next ? ($next->lte(today()) ? __('reg.today') : $next->format('d/m/Y')) : '—' }}</b></p>
<p class="mute">* @lang('reg.elsewhere') · @lang('reg.card_keep')</p>
</body></html>
